<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Facades\Excel;

class AdminBulkAssignController extends Controller
{
    private const SCOPED = ['area_admin', 'zonal_admin'];

    public function import(Request $request)
    {
        $request->validate([
            'file'               => 'required|file|mimes:xlsx,xls,csv,txt|max:10240',
            'dry_run'            => 'nullable|boolean',
            'generate_passwords' => 'nullable|boolean',
        ]);

        $dry = $request->boolean('dry_run');
        $gen = $request->boolean('generate_passwords');

        try {
            $sheets = Excel::toArray(new \stdClass, $request->file('file'));
        } catch (\Throwable $e) {
            return response()->json(['message' => 'Could not read the file.'], 422);
        }

        // the sheet that has email addresses in column C
        $rows = null;
        foreach ($sheets as $sheet) {
            foreach ($sheet as $r) {
                if (str_contains((string) ($r[2] ?? ''), '@')) { $rows = $sheet; break 2; }
            }
        }
        if (!$rows) {
            return response()->json(['message' => 'No sheet found with email addresses in column C.'], 422);
        }

        $key = fn ($s) => mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $s)));

        // ── pass 1: read the "done" rows ──
        $cands = []; $notDone = 0; $warnings = [];
        foreach ($rows as $i => $r) {
            $line  = $i + 1;
            $cells = array_map(fn ($c) => trim((string) $c), array_values($r));

            $label = preg_replace('/\s+/', ' ', $cells[1] ?? '');
            $email = mb_strtolower($cells[2] ?? '');
            $pw    = $cells[3] ?? '';
            $rest  = array_slice($cells, 4);

            if (!str_contains($email, '@')) continue;            // header / blank rows

            if (!in_array('done', array_map('mb_strtolower', $rest), true)) { $notDone++; continue; }

            $fno = '';
            foreach ($rest as $c) {
                if (preg_match('/^[A-Za-z]\d{5,7}[A-Za-z]?$/', $c)) { $fno = strtoupper($c); break; }
            }

            $cands[] = compact('line', 'label', 'email', 'pw', 'fno');
        }

        // ── lookups ──
        $people = [];
        $fnos = array_values(array_unique(array_filter(array_column($cands, 'fno'))));
        foreach (array_chunk($fnos, 500) as $chunk) {
            foreach (DB::table('new_biodatas')->whereIn(DB::raw('upper(fno)'), $chunk)->get(['id', 'fno', 'fname', 'sname']) as $p) {
                $people[strtoupper($p->fno)] = $p;
            }
        }

        $areasByName = [];
        foreach (DB::table('areas')->get() as $a) $areasByName[$key($a->name)][] = $a;
        $zonesByName = [];
        foreach (DB::table('zones')->get() as $z) $zonesByName[$key($z->name)][] = $z;

        $byEmail = []; $byFno = [];
        foreach (DB::table('user_admins')->get(['id', 'email', 'fno', 'role', 'zone_id', 'area_id']) as $a) {
            $byEmail[mb_strtolower($a->email)] = $a;
            if ($a->fno) $byFno[strtoupper($a->fno)] = $a;
        }

        // ── pass 2: validate and decide create / reassign / update scope ──
        $plan = []; $seenEmail = []; $seenFno = []; $unchanged = 0;
        foreach ($cands as $c) {
            ['line' => $line, 'label' => $label, 'email' => $email, 'pw' => $pw, 'fno' => $fno] = $c;

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $warnings[] = "Row $line: \"$email\" is not a valid email"; continue; }
            if ($fno === '')                                { $warnings[] = "Row $line: $email has no form number - skipped"; continue; }
            if (!isset($people[$fno]))                      { $warnings[] = "Row $line: form number $fno is not in the personnel database - skipped"; continue; }
            if (isset($seenEmail[$email]) || isset($seenFno[$fno])) { $warnings[] = "Row $line: duplicate email or form number in the file - skipped"; continue; }

            $matches = $areasByName[$key($label)] ?? [];
            if (count($matches) > 1) { $warnings[] = "Row $line: \"$label\" matches more than one area - skipped"; continue; }

            if (count($matches) === 1) {
                $role = 'area_admin'; $scope = $matches[0]->name; $areaId = (int) $matches[0]->id; $zoneId = null;
            } else {
                $zm = $zonesByName[$key(preg_replace('/\s+ZONE$/i', '', $label))] ?? [];
                if (count($zm) !== 1) { $warnings[] = "Row $line: no area or zone named \"$label\" - skipped"; continue; }
                $role = 'zonal_admin'; $scope = $zm[0]->name; $areaId = null; $zoneId = (int) $zm[0]->id;
            }

            $acct  = $byEmail[$email] ?? null;
            $other = $byFno[$fno] ?? null;

            if ($other && (!$acct || (int) $other->id !== (int) $acct->id)) {
                $warnings[] = "Row $line: $fno is already an admin on another account ({$other->email}) - skipped";
                continue;
            }

            $previous = null; $id = null;
            if (!$acct) {
                $action = 'create';
            } else {
                if (!in_array($acct->role, self::SCOPED, true)) {
                    $warnings[] = "Row $line: $email is not an area/zonal admin account - skipped";
                    continue;
                }
                $samePerson = $acct->fno && strtoupper($acct->fno) === $fno;
                $sameScope  = $acct->role === $role
                    && (int) $acct->zone_id === (int) $zoneId
                    && (int) $acct->area_id === (int) $areaId;

                if ($samePerson && $sameScope) { $unchanged++; $seenEmail[$email] = $seenFno[$fno] = true; continue; }

                $action   = $samePerson ? 'update_scope' : 'reassign';
                $previous = $acct->fno;
                $id       = (int) $acct->id;
            }

            if (in_array($action, ['create', 'reassign'], true) && !$gen && strlen($pw) < 8) {
                $warnings[] = "Row $line: password for $email is missing or shorter than 8 characters - skipped";
                continue;
            }

            $person = $people[$fno];
            $seenEmail[$email] = $seenFno[$fno] = true;

            $plan[] = [
                'row' => $line, 'label' => $label, 'email' => $email,
                'fno' => $person->fno,
                'person' => trim(($person->fname ?? '') . ' ' . ($person->sname ?? '')),
                'role' => $role, 'scope' => $scope,
                'action' => $action, 'previous_fno' => $previous,
                '_id' => $id, '_area_id' => $areaId, '_zone_id' => $zoneId, '_pw' => $pw,
            ];
        }

        $passwords = [];

        if (!$dry && $plan) {
            DB::transaction(function () use ($plan, $gen, &$passwords) {
                $now = now();
                foreach ($plan as $p) {
                    $base = [
                        'name'       => $p['person'],
                        'fno'        => $p['fno'],
                        'role'       => $p['role'],
                        'area'       => $p['scope'],
                        'zone_id'    => $p['_zone_id'],
                        'area_id'    => $p['_area_id'],
                        'updated_at' => $now,
                    ];

                    if ($p['action'] === 'update_scope') {
                        DB::table('user_admins')->where('id', $p['_id'])->update($base);
                        continue;
                    }

                    $generated = $gen || $p['_pw'] === '';
                    $pw  = $generated ? Str::random(12) : $p['_pw'];
                    $row = $base + [
                        'password'               => Hash::make($pw),
                        'login_attempt'          => 0,
                        'invalid_login_attempts' => 0,
                    ];

                    if ($p['action'] === 'create') {
                        DB::table('user_admins')->insert($row + ['email' => $p['email'], 'created_at' => $now]);
                    } else {
                        DB::table('user_admins')->where('id', $p['_id'])->update($row);
                    }

                    if ($generated) $passwords[] = ['email' => $p['email'], 'fno' => $p['fno'], 'password' => $pw];
                }
            });

            $by = fn ($a) => array_values(array_filter($plan, fn ($p) => $p['action'] === $a));
            Audit::log('admin.bulk_assign', 'success', null, [
                'created'      => count($by('create')),
                'reassigned'   => array_map(fn ($p) => ['email' => $p['email'], 'from' => $p['previous_fno'], 'to' => $p['fno']], $by('reassign')),
                'scope_changed'=> array_column($by('update_scope'), 'email'),
                'emails'       => array_column($plan, 'email'),     // never log passwords
            ]);
        }

        $count = fn ($a) => count(array_filter($plan, fn ($p) => $p['action'] === $a));

        return response()->json([
            'dry_run'        => $dry,
            'created'        => $dry ? 0 : $count('create'),
            'plan'           => array_map(fn ($p) => array_diff_key($p, array_flip(['_id', '_area_id', '_zone_id', '_pw'])), $plan),
            'unchanged'      => $unchanged,
            'not_done'       => $notDone,
            'warnings'       => array_slice($warnings, 0, 200),
            'warnings_total' => count($warnings),
            'passwords'      => $passwords,
        ]);
    }
}