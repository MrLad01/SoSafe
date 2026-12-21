<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Rap2hpoutre\FastExcel\FastExcel;

class LocationImportController extends Controller
{
    private const PARENT = ['zones' => null, 'areas' => 'zone_id', 'divisions' => 'area_id'];

    private array $items = [];
    private array $created = ['zones' => 0, 'areas' => 0, 'divisions' => 0];
    private array $renamed = [];
    private array $warnings = [];
    private array $cols = [];
    private array $seen = [];
    private bool $restore = false;

    public function import(Request $request)
    {
        $request->validate([
            'file'    => 'required|file|mimes:xlsx,xls,csv,txt|max:10240',
            'dry_run' => 'nullable|boolean',
            'restore_ids' => 'nullable|boolean'
        ]);

        $dry  = $request->boolean('dry_run');
        $this->restore = $request->boolean('restore_ids');
        if ($this->restore && (DB::table('zones')->exists() || DB::table('areas')->exists() || DB::table('divisions')->exists())) {
            return response()->json(['message' => 'Restore mode only works when zones, areas and divisions are all empty.'], 422);
        }
        $file = $request->file('file');


        // FastExcel needs a real extension on the path
        $ext = strtolower($file->getClientOriginalExtension() ?: 'xlsx');
        $tmp = sys_get_temp_dir() . '/loc_' . uniqid() . '.' . $ext;
        copy($file->getRealPath(), $tmp);

        try {
            $rows = (new FastExcel)->import($tmp)->toArray();
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Could not read the file. Use the Excel exported from the Zones page.'], 422);
        } finally {
            @unlink($tmp);
        }

        // normalise headers: "Zone ID" -> "zone id"
        $rows = array_values(array_map(function ($r) {
            $out = [];
            foreach ($r as $k => $v) {
                $out[mb_strtolower(trim((string) $k))] = is_string($v) ? trim($v) : $v;
            }
            return $out;
        }, $rows));

        if (!$rows || !array_key_exists('zone', $rows[0])) {
            return response()->json(['message' => "The first sheet needs a 'Zone' column. Export from the Zones page and edit that file."], 422);
        }
        if (count($rows) > 5000) {
            return response()->json(['message' => 'Too many rows (max 5,000).'], 422);
        }

        foreach (array_keys(self::PARENT) as $t) {
            $this->items[$t] = DB::table($t)->get()
                ->mapWithKeys(fn ($r) => [(int) $r->id => array_merge((array) $r, ['id' => (int) $r->id])])
                ->all();
        }

        DB::beginTransaction();
        try {
            foreach ($rows as $i => $r) {
                $line = $i + 2; // row 1 is the header

                $zN = $this->name($r['zone'] ?? '');
                $aN = $this->name($r['area'] ?? '');
                $dN = $this->name($r['division'] ?? '');
                $zI = $this->num($r['zone id'] ?? null);
                $aI = $this->num($r['area id'] ?? null);
                $dI = $this->num($r['division id'] ?? null);

                if (!$zN && !$aN && !$dN && !$zI && !$aI && !$dI) continue; // blank row

                $zone = $this->resolve('zones', $zI, $zN, null, $line);
                if (!$zone) {
                    if (!$zI && !$zN) $this->warn($line, 'No zone on this row - skipped');
                    continue;
                }

                if (!$aN && !$aI) {
                    if ($dN || $dI) $this->warn($line, 'Division given without an area - skipped');
                    continue;
                }

                $area = $this->resolve('areas', $aI, $aN, $zone['id'], $line);
                if (!$area || (!$dN && !$dI)) continue;

                $this->resolve('divisions', $dI, $dN, $area['id'], $line);
            }

            $dry ? DB::rollBack() : DB::commit();
            if ($this->restore && !$dry) {
                foreach (['zones', 'areas', 'divisions'] as $t) {
                    DB::statement("SELECT setval(pg_get_serial_sequence('$t','id'), COALESCE((SELECT MAX(id) FROM $t), 1))");
                }
            }
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);
            return response()->json(['message' => 'Import failed and nothing was changed: ' . $e->getMessage()], 500);
        }

        if (!$dry) {
            Audit::log('location.import', 'success', null, [
                'rows'    => count($rows),
                'created' => $this->created,
                'renamed' => array_slice($this->renamed, 0, 100),
            ]);
        }

        return response()->json([
            'dry_run'        => $dry,
            'rows'           => count($rows),
            'created'        => $this->created,
            'renamed'        => array_slice($this->renamed, 0, 200),
            'renamed_total'  => count($this->renamed),
            'warnings'       => array_slice($this->warnings, 0, 200),
            'warnings_total' => count($this->warnings),
        ]);
    }

    /** Find / rename / create one zone, area or division. Returns the item or null. */
    private function resolve(string $table, ?int $id, string $name, ?int $parent, int $line): ?array
    {
        $label = ucfirst(rtrim($table, 's'));
        $p     = self::PARENT[$table];

        if ($id) {
            $it = $this->items[$table][$id] ?? null;
            if (!$it) {
                if ($this->restore && $name !== '' && ($p === null || $parent)) {
                    if ($this->sibling($table, $parent, $name)) {
                        $this->warn($line, "$label \"$name\" already exists under a different ID - skipped");
                        return null;
                    }
                    $attrs = ['id' => $id, 'name' => $name] + ($p ? [$p => $parent] : []);
                    DB::table($table)->insert($attrs + $this->stamp($table));
                    $this->items[$table][$id] = $attrs;
                    $this->created[$table]++;
                    return $attrs;
                }
                $this->warn($line, "$label ID $id does not exist - row skipped");
                return null;
            }
            if ($p && $parent && (int) $it[$p] !== $parent) {
                $this->warn($line, "$label \"{$it['name']}\" belongs to a different parent - use the Move button. Row skipped");
                return null;
            }
            $key = "$table:$id";

            // Same ID repeated on other rows (the sheet repeats zone/area names on every row)
            if ($name !== '' && isset($this->seen[$key])) {
                if (!in_array($name, $this->seen[$key], true)) {
                    $this->seen[$key][] = $name;
                    $this->warn($line, "$label ID $id has different names on different rows - the first change was kept");
                }
                return $it;
            }

            if ($name !== '' && $name !== $it['name']) {
                $this->seen[$key] = [$it['name'], $name];

                if ($this->sibling($table, $p ? (int) $it[$p] : null, $name, $id)) {
                    $this->warn($line, "Cannot rename $label \"{$it['name']}\" to \"$name\": that name already exists there");
                } else {
                    DB::table($table)->where('id', $id)->update(['name' => $name] + $this->touch($table));
                    $this->renamed[] = ['type' => strtolower($label), 'id' => $id, 'from' => $it['name'], 'to' => $name];
                    $this->items[$table][$id]['name'] = $name;
                    $it['name'] = $name;
                }
            }
            return $it;
        }

        if ($name === '') return null;

        if ($found = $this->sibling($table, $parent, $name)) {
            return $found;
        }

        $attrs = ['name' => $name] + ($p ? [$p => $parent] : []);
        $newId = DB::table($table)->insertGetId($attrs + $this->stamp($table));
        $it    = $attrs + ['id' => (int) $newId];
        $this->items[$table][(int) $newId] = $it;
        $this->created[$table]++;

        return $it;
    }

    private function sibling(string $table, ?int $parent, string $name, ?int $exceptId = null): ?array
    {
        $p = self::PARENT[$table];
        foreach ($this->items[$table] as $it) {
            if ($exceptId && (int) $it['id'] === $exceptId) continue;
            if ($p && (int) $it[$p] !== (int) $parent) continue;
            if (mb_strtolower($it['name']) === mb_strtolower($name)) return $it;
        }
        return null;
    }

    private function name($v): string { return preg_replace('/\s+/', ' ', trim((string) $v)); }
    private function num($v): ?int    { return is_numeric($v) && (int) $v > 0 ? (int) $v : null; }
    private function warn(int $line, string $msg): void { $this->warnings[] = "Row $line: $msg"; }

    private function hasCol(string $table, string $col): bool
    {
        return $this->cols["$table.$col"] ??= Schema::hasColumn($table, $col);
    }
    private function touch(string $table): array
    {
        return $this->hasCol($table, 'updated_at') ? ['updated_at' => now()] : [];
    }
    private function stamp(string $table): array
    {
        return ($this->hasCol($table, 'created_at') ? ['created_at' => now()] : []) + $this->touch($table);
    }
}