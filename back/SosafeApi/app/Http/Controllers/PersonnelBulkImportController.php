<?php

namespace App\Http\Controllers;

use App\Support\Audit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Facades\Excel;

class PersonnelBulkImportController extends Controller
{
    private const FNO_PATTERN = '/^[A-Za-z]\d{5,7}[A-Za-z]?$/';
    private const FNO_PREFIX = 'P';

    public function import(Request $request)
    {
        $request->validate([
            'file'       => 'required|file|mimes:xlsx,xls,csv,txt|max:20480',
            'dry_run'    => 'nullable',
            'with_review' => 'nullable',
        ]);

        $dry        = filter_var($request->input('dry_run', true), FILTER_VALIDATE_BOOLEAN);
        $withReview = filter_var($request->input('with_review', false), FILTER_VALIDATE_BOOLEAN);

        // ---- read the sheet -------------------------------------------------
        $sheets = Excel::toArray(new \stdClass, $request->file('file'));
        [$grid, $headerAt, $cols] = $this->findTable($sheets);

        if (!$grid) {
            return response()->json(['message' => 'Could not find a table with SURNAME and FIRST NAME headings.'], 422);
        }

        // ---- index of everybody already in the database ---------------------
        $idx = ['fno' => [], 'nin' => [], 'phone' => [], 'name' => [], 'namedob' => []];
        foreach (DB::table('new_biodatas')->select('id', 'fno', 'sname', 'fname', 'nin', 'phone', 'dob')->orderBy('id')->cursor() as $r) {
            $p = $this->person($r->sname, $r->fname, $r->fno, $r->nin, $r->phone, $r->dob);
            $this->addToIndex($idx, $p, trim("{$r->fname} {$r->sname}") . ($r->fno ? " ({$r->fno})" : ''));
        }

        // ---- scan every row -------------------------------------------------
        $out = [];
        $toInsert = [];
        $dept = null;
        $count = ['rows' => 0, 'new' => 0, 'exists' => 0, 'review' => 0, 'invalid' => 0];

        for ($i = $headerAt + 1; $i < count($grid); $i++) {
            $row = $grid[$i];
            $get = fn ($k) => isset($cols[$k]) ? ($row[$cols[$k]] ?? null) : null;

            $sname = $this->text($get('sname'));
            $fname = $this->text($get('fname'));
            $oname = $this->text($get('oname'));

            if ($sname === '' && $fname === '') {
                // a single text cell on its own = a department heading
                $filled = array_values(array_filter(array_map([$this, 'text'], $row), fn ($v) => $v !== ''));
                if (count($filled) === 1 && !is_numeric($filled[0])) {
                    $dept = $filled[0];
                }
                continue;
            }

            $count['rows']++;
            $line = $i + 1;

            $fnoRaw = $this->text($get('fno'));
            $fno    = preg_match(self::FNO_PATTERN, str_replace(' ', '', $fnoRaw)) ? strtoupper(str_replace(' ', '', $fnoRaw)) : null;

            $ninDigits = preg_replace('/\D/', '', $this->text($get('nin')));
            $nin       = strlen($ninDigits) === 11 ? $ninDigits : null;

            $phone = $this->normPhone($this->text($get('phone')));
            $dob   = $this->parseDate($get('dob'));
            $qual  = $this->text($get('qualification'));

            $notes = [];
            if ($fnoRaw !== '' && !$fno) $notes[] = "'{$fnoRaw}' is not a form number - ignored";
            if ($ninDigits !== '' && !$nin) $notes[] = 'NIN is not 11 digits - ignored';
            if ($this->text($get('dob')) !== '' && !$dob) $notes[] = 'date of birth not understood - ignored';

            $base = [
                'row' => $line, 'dept' => $dept,
                'name' => trim("$fname $sname"), 'fno' => $fno, 'nin' => $nin, 'phone' => $phone,
            ];

            if ($sname === '' || $fname === '') {
                $count['invalid']++;
                $out[] = $base + ['status' => 'invalid', 'reason' => 'Surname or first name is missing', 'matched' => null];
                continue;
            }

            $p = $this->person($sname, $fname, $fno, $nin, $phone, $dob);
            [$status, $reason, $matched] = $this->classify($idx, $p);
            if ($notes) $reason = trim($reason . ' ' . '[' . implode('; ', $notes) . ']');

            $count[$status]++;
            $out[] = $base + ['status' => $status, 'reason' => $reason, 'matched' => $matched];

            if ($status === 'new' || ($status === 'review' && $withReview)) {
                $toInsert[] = [
                    'fno' => $fno, 'sname' => $this->upper($sname), 'fname' => $this->upper($fname),
                    'oname' => $oname !== '' ? $this->upper($oname) : null,
                    'nin' => $nin, 'phone' => $phone, 'dob' => $dob,
                    'qualification' => $qual !== '' ? $qual : null,
                    '_row' => $line,
                ];
            }
            // register it so later rows in the same file are compared against it too
            if ($status === 'new' || $status === 'review') {
                $this->addToIndex($idx, $p, "row {$line} of this file");
            }
        }

        // ---- apply ----------------------------------------------------------
        $created = 0;
        if (!$dry && $toInsert) {
            try {
                DB::transaction(function () use (&$toInsert, &$created) {
                    $counter = DB::table('fno_counters')->where('prefix', self::FNO_PREFIX)->lockForUpdate()->first();
                    if (!$counter) {
                        throw new \RuntimeException('No fno_counters row for prefix ' . self::FNO_PREFIX . '.');
                    }
                    $last  = (int) $counter->last_number;
                    $now   = now();
                    $batch = [];

                    foreach ($toInsert as $t) {
                        unset($t['_row']);
                        $t['fno']        = $t['fno'] ?: self::FNO_PREFIX . str_pad((string) ++$last, 6, '0', STR_PAD_LEFT);
                        $t['source']     = 'bulk_upload';
                        $t['created_at'] = $now;
                        $t['updated_at'] = $now;
                        $batch[] = $t;
                    }

                    foreach (array_chunk($batch, 200) as $chunk) {
                        DB::table('new_biodatas')->insert($chunk);
                    }

                    DB::table('fno_counters')->where('prefix', self::FNO_PREFIX)->update(['last_number' => $last]);
                    $created = count($batch);
                });
            } catch (\Throwable $e) {
                return response()->json(['message' => 'Nothing was added: ' . $e->getMessage()], 500);
            }

            Audit::log('person.bulk_import', 'success', null, $count + ['created' => $created, 'with_review' => $withReview]);
        }

        return response()->json([
            'dry_run' => $dry,
            'summary' => $count,
            'created' => $created,
            'rows'    => array_slice($out, 0, 3000),
            'truncated' => count($out) > 3000,
        ]);
    }

    /**
     * Give a new person a form number the same way "Add Member" does.
     * TODO: wire this to the Add Member generator (paste MemberController::store / fno_counters).
     */
    // private function nextFno(): string
    // {
    //     throw new \RuntimeException('Form-number generator is not connected yet.');
    // }

    // ------------------------------------------------------------------ matching

    private function classify(array $idx, array $p): array
    {
        $names = $p['names'];
        $same  = fn (array $e) => (bool) array_intersect($names, $e['names']);

        if ($p['fno'] && isset($idx['fno'][$p['fno']])) {
            $e = $idx['fno'][$p['fno']];
            return $same($e) ? ['exists', 'Form number already in the database', $e['label']]
                             : ['review', 'Form number belongs to a different name', $e['label']];
        }
        if ($p['nin'] && isset($idx['nin'][$p['nin']])) {
            return ['exists', 'NIN already in the database', $idx['nin'][$p['nin']]['label']];
        }
        if ($p['dob']) {
            foreach ($names as $n) {
                if (isset($idx['namedob'][$n . '|' . $p['dob']])) {
                    return ['exists', 'Same name and date of birth', $idx['namedob'][$n . '|' . $p['dob']]['label']];
                }
            }
        }
        if ($p['phone'] && isset($idx['phone'][$p['phone']])) {
            $e = $idx['phone'][$p['phone']];
            return $same($e) ? ['exists', 'Same phone number and name', $e['label']]
                             : ['review', 'Phone number already used by another name', $e['label']];
        }
        foreach ($names as $n) {
            if (isset($idx['name'][$n])) {
                return ['review', 'Same name already exists - could be a different person', $idx['name'][$n]['label']];
            }
        }
        return ['new', 'Not found - will be added', null];
    }

    private function addToIndex(array &$idx, array $p, string $label): void
    {
        $e = ['label' => $label, 'names' => $p['names']];
        if ($p['fno'])   $idx['fno'][$p['fno']]     ??= $e;
        if ($p['nin'])   $idx['nin'][$p['nin']]     ??= $e;
        if ($p['phone']) $idx['phone'][$p['phone']] ??= $e;
        foreach ($p['names'] as $n) {
            $idx['name'][$n] ??= $e;
            if ($p['dob']) $idx['namedob'][$n . '|' . $p['dob']] ??= $e;
        }
    }

    private function person($sname, $fname, $fno, $nin, $phone, $dob): array
    {
        $s = $this->key($sname);
        $f = $this->key($fname);
        $ninD = preg_replace('/\D/', '', (string) $nin);

        return [
            'fno'   => $fno ? strtoupper(str_replace(' ', '', (string) $fno)) : null,
            'nin'   => strlen($ninD) === 11 ? $ninD : null,
            'phone' => $this->normPhone((string) $phone),
            'dob'   => $dob ? substr((string) $dob, 0, 10) : null,
            'names' => ($s !== '' && $f !== '') ? ["$s|$f", "$f|$s"] : [],   // surname/first name in either order
        ];
    }

    // ------------------------------------------------------------------ reading helpers

    /** Find the sheet and row holding the SURNAME / FIRST NAME headings and map the columns. */
    private function findTable(array $sheets): array
    {
        $aliases = [
            'sname' => ['SURNAME'], 'fname' => ['FIRSTNAME'], 'oname' => ['MIDDLENAME', 'OTHERNAME', 'OTHERNAMES'],
            'fno' => ['FORMNO', 'FORMNUMBER'], 'nin' => ['NIN'], 'dob' => ['DATEOFBIRTH', 'DOB'],
            'qualification' => ['QUALIFICATION'], 'phone' => ['PHONENO', 'PHONE', 'PHONENUMBER'],
        ];

        foreach ($sheets as $grid) {
            foreach (array_slice($grid, 0, 25, true) as $r => $row) {
                $keys = array_map(fn ($c) => $this->key($this->text($c)), $row);
                if (!in_array('SURNAME', $keys, true) || !in_array('FIRSTNAME', $keys, true)) continue;

                $cols = [];
                foreach ($aliases as $field => $names) {
                    foreach ($keys as $c => $k) {
                        if (in_array($k, $names, true)) { $cols[$field] = $c; break; }
                    }
                }
                return [$grid, $r, $cols];
            }
        }
        return [null, 0, []];
    }

    private function text($v): string
    {
        if ($v === null) return '';
        if (is_float($v) || is_int($v)) return sprintf('%.0f', $v);          // long numbers (NIN, phone) without 1.2E+10
        return trim(preg_replace('/\s+/', ' ', (string) $v));
    }

    private function key($s): string { return preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $s)); }
    private function upper($s): string { return mb_strtoupper(trim((string) $s)); }

    private function normPhone(string $s): ?string
    {
        $d = preg_replace('/\D/', '', $s);
        if (strlen($d) === 13 && str_starts_with($d, '234')) $d = '0' . substr($d, 3);
        if (strlen($d) === 10) $d = '0' . $d;                                // Excel dropped the leading zero
        return strlen($d) === 11 ? $d : null;
    }

    private function parseDate($v): ?string
    {
        if ($v === null || $v === '') return null;
        try {
            if (is_numeric($v) && $v > 1000 && $v < 80000) {                  // Excel serial date
                return Carbon::create(1899, 12, 30)->addDays((int) $v)->format('Y-m-d');
            }
            $s = trim((string) $v);
            if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})$#', $s, $m)) {
                return Carbon::createSafe((int) $m[3], (int) $m[2], (int) $m[1])?->format('Y-m-d');   // day/month/year
            }
            if (preg_match('#^\d{4}-\d{2}-\d{2}#', $s)) return substr($s, 0, 10);
        } catch (\Throwable) {}
        return null;
    }
}