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
    private const FNO_PREFIX  = 'P';

    /** Ranks and titles that appear inside names. Add any you see in the Review list. */
    private const TITLES = [
        'COMDR', 'CDR', 'COMMANDER', 'CSC', 'DSC', 'ASC', 'SSC', 'SC', 'CC', 'DCC', 'DC', 'ADC', 'ACC',
        'OPS', 'INT', 'ADMIN', 'TRAINING', 'DEPUTY', 'ASST', 'ASSISTANT',
        'DR', 'MR', 'MRS', 'MISS', 'MS', 'ALH', 'ALHAJI', 'ALHAJA', 'HAJIA', 'CHIEF', 'PRINCE', 'PRINCESS',
        'HON', 'ENGR', 'ARCH', 'BARR', 'PASTOR', 'PROF', 'REV', 'EVANG', 'APOSTLE', 'SIR', 'MADAM',
    ];

    private array $people = [];     // everyone known: database + earlier rows of this file
    private array $tokIndex = [];   // name word => [person ids]
    private array $tokList = [];    // distinct name words
    private array $near = [];       // name word => similar name words (cache)
    private array $byFno = [], $byNin = [], $byPhone = [];

    public function import(Request $request)
    {
        $request->validate([
            'file'        => 'required|file|mimes:xlsx,xls,csv,txt|max:20480',
            'dry_run'     => 'nullable',
            'with_review' => 'nullable',
            'add_rows'   => 'nullable|array',
            'add_rows.*' => 'integer',
        ]);

        $dry        = filter_var($request->input('dry_run', true), FILTER_VALIDATE_BOOLEAN);
        $withReview = filter_var($request->input('with_review', false), 
        FILTER_VALIDATE_BOOLEAN);
        $addRows = array_map('intval', (array) $request->input('add_rows', []));

        $sheets = Excel::toArray(new \stdClass, $request->file('file'));
        [$grid, $headerAt, $cols] = $this->findTable($sheets);

        if (!$grid) {
            return response()->json(['message' => 'Could not find a table with SURNAME and FIRST NAME headings.'], 422);
        }

        // everybody already in the database
        $this->people = $this->tokIndex = $this->tokList = $this->near = [];
        $this->byFno = $this->byNin = $this->byPhone = [];

        foreach (DB::table('new_biodatas')->select('id', 'fno', 'sname', 'fname', 'oname', 'nin', 'phone', 'dob')->orderBy('id')->cursor() as $r) {
            $p = $this->person($r->sname, $r->fname, $r->oname, $r->fno, $r->nin, $r->phone, $r->dob);
            $this->register($p, trim("{$r->fname} {$r->sname} {$r->oname}") . ($r->fno ? " ({$r->fno})" : ''));
        }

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

            $base = ['row' => $line, 'dept' => $dept, 'name' => trim("$fname $sname"), 'fno' => $fno, 'nin' => $nin, 'phone' => $phone];

            if ($sname === '' || $fname === '') {
                $count['invalid']++;
                $out[] = $base + ['status' => 'invalid', 'reason' => 'Surname or first name is missing', 'matched' => null];
                continue;
            }

            $p = $this->person($sname, $fname, $oname, $fno, $nin, $phone, $dob);
            [$status, $reason, $matched] = $this->classify($p);
            if ($notes) $reason = trim($reason . ' [' . implode('; ', $notes) . ']');

            $count[$status]++;
            $out[] = $base + ['status' => $status, 'reason' => $reason, 'matched' => $matched];

            if ($status === 'new' || ($status === 'review' && ($withReview || in_array($line, $addRows, true)))) {
                $toInsert[] = [
                    'fno'   => $fno,
                    'sname' => $this->upper($this->stripTitles($sname)) ?: $this->upper($sname),
                    'fname' => $this->upper($fname),
                    'oname' => $oname !== '' ? $this->upper($oname) : null,
                    'nin'   => $nin, 'phone' => $phone, 'dob' => $dob,
                    'qualification' => $qual !== '' ? $this->upper($qual) : null,
                ];
            }
            if ($status === 'new' || $status === 'review') {
                $this->register($p, "row {$line} of this file");   // later rows are compared with this one too
            }
        }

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
            'dry_run'   => $dry,
            'summary'   => $count,
            'created'   => $created,
            'rows'      => array_slice($out, 0, 3000),
            'truncated' => count($out) > 3000,
        ]);
    }

    // ------------------------------------------------------------------ matching

    private function classify(array $p): array
    {
        if ($p['fno'] && isset($this->byFno[$p['fno']])) {
            $q = $this->people[$this->byFno[$p['fno']]];
            return $this->nameMatch($p['tokens'], $q['tokens'])
                ? ['exists', 'Form number already in the database', $q['label']]
                : ['review', 'Form number belongs to a different name', $q['label']];
        }
        if ($p['nin'] && isset($this->byNin[$p['nin']])) {
            return ['exists', 'NIN already in the database', $this->people[$this->byNin[$p['nin']]]['label']];
        }

        $best = null;
        foreach ($this->candidates($p['tokens']) as $id) {
            $q = $this->people[$id];
            if (!$this->nameMatch($p['tokens'], $q['tokens'])) continue;

            if ($p['dob'] && $p['dob'] === $q['dob'])     return ['exists', 'Same person: similar name and same date of birth', $q['label']];
            if ($p['phone'] && $p['phone'] === $q['phone']) return ['exists', 'Same person: similar name and same phone number', $q['label']];
            $best ??= $q;
        }
        if ($best) {
            return ['review', 'Similar name already exists - probably the same person', $best['label']];
        }

        if ($p['phone'] && isset($this->byPhone[$p['phone']])) {
            return ['review', 'Phone number already used by another name', $this->people[$this->byPhone[$p['phone']][0]]['label']];
        }
        return ['new', 'Not found - will be added', null];
    }

    /** Two names match when every word of one (at least 2 words) has a similar word in the other. */
    private function nameMatch(array $a, array $b): bool
    {
        return $this->covers($a, $b) || $this->covers($b, $a);
    }

    private function covers(array $x, array $y): bool
    {
        if (count($x) < 2) return false;
        foreach ($x as $t) {
            $found = false;
            foreach ($y as $u) {
                if ($this->tokEq($t, $u)) { $found = true; break; }
            }
            if (!$found) return false;
        }
        return true;
    }

    private function tokEq(string $x, string $y): bool
    {
        if ($x === $y) return true;
        $lx = strlen($x); $ly = strlen($y); $m = min($lx, $ly);
        if ($m >= 4 && (str_contains($x, $y) || str_contains($y, $x))) return true;      // SOJI / OLUSOJI
        if ($m >= 6 && abs($lx - $ly) <= 1 && levenshtein($x, $y) <= 1) return true;     // ADEKUJO / ADEKUNJO
        return false;
    }

    /** Known people who share at least one similar name word. */
    private function candidates(array $tokens): array
    {
        $ids = [];
        foreach ($tokens as $t) {
            foreach ($this->nearTokens($t) as $d) {
                foreach ($this->tokIndex[$d] as $id) {
                    $ids[$id] = ($ids[$id] ?? 0) + 1;
                }
            }
        }
        arsort($ids);
        return array_slice(array_keys($ids), 0, 300);
    }

    private function nearTokens(string $t): array
    {
        if (!isset($this->near[$t])) {
            $this->near[$t] = [];
            foreach ($this->tokList as $d) {
                if ($this->tokEq($t, $d)) $this->near[$t][] = $d;
            }
        }
        return $this->near[$t];
    }

    private function register(array $p, string $label): void
    {
        $id = count($this->people);
        $this->people[] = $p + ['label' => $label];

        if ($p['fno'])   $this->byFno[$p['fno']]     ??= $id;
        if ($p['nin'])   $this->byNin[$p['nin']]     ??= $id;
        if ($p['phone']) $this->byPhone[$p['phone']][] = $id;

        foreach ($p['tokens'] as $t) {
            if (!isset($this->tokIndex[$t])) {
                $this->tokIndex[$t] = [];
                $this->tokList[] = $t;
                foreach ($this->near as $k => $list) {                 // keep the similarity cache current
                    if ($this->tokEq($k, $t)) $this->near[$k][] = $t;
                }
            }
            $this->tokIndex[$t][] = $id;
        }
    }

    private function person($sname, $fname, $oname, $fno, $nin, $phone, $dob): array
    {
        $ninD = preg_replace('/\D/', '', (string) $nin);
        return [
            'fno'    => $fno ? strtoupper(str_replace(' ', '', (string) $fno)) : null,
            'nin'    => strlen($ninD) === 11 ? $ninD : null,
            'phone'  => $this->normPhone((string) $phone),
            'dob'    => $dob ? substr((string) $dob, 0, 10) : null,
            'tokens' => $this->tokens($sname, $fname, $oname),
        ];
    }

    /** Name words in capitals, without titles, ranks or one-letter initials. */
    private function tokens(...$parts): array
    {
        $out = [];
        foreach ($parts as $s) {
            foreach (preg_split('/[^A-Z0-9]+/', strtoupper((string) $s), -1, PREG_SPLIT_NO_EMPTY) as $t) {
                if (strlen($t) < 2 || in_array($t, self::TITLES, true)) continue;
                $out[$t] = true;
            }
        }
        return array_keys($out);
    }

    private function stripTitles(string $s): string
    {
        $words = preg_split('/\s+/', trim($s), -1, PREG_SPLIT_NO_EMPTY);
        $kept  = array_filter($words, fn ($w) => !in_array(strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $w)), self::TITLES, true));
        return implode(' ', $kept);
    }

    // ------------------------------------------------------------------ reading helpers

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
        if (is_float($v) || is_int($v)) return sprintf('%.0f', $v);
        return trim(preg_replace('/\s+/', ' ', (string) $v));
    }

    private function key($s): string { return preg_replace('/[^A-Z0-9]/', '', strtoupper((string) $s)); }
    private function upper($s): string { return mb_strtoupper(trim((string) $s)); }

    private function normPhone(string $s): ?string
    {
        $d = preg_replace('/\D/', '', $s);
        if (strlen($d) === 13 && str_starts_with($d, '234')) $d = '0' . substr($d, 3);
        if (strlen($d) === 10) $d = '0' . $d;
        return strlen($d) === 11 ? $d : null;
    }

    private function parseDate($v): ?string
    {
        if ($v === null || $v === '') return null;
        try {
            if (is_numeric($v) && $v > 1000 && $v < 80000) {
                return Carbon::create(1899, 12, 30)->addDays((int) $v)->format('Y-m-d');
            }
            $s = trim((string) $v);
            if (preg_match('#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})$#', $s, $m)) {
                return Carbon::createSafe((int) $m[3], (int) $m[2], (int) $m[1])?->format('Y-m-d');
            }
            if (preg_match('#^\d{4}-\d{2}-\d{2}#', $s)) return substr($s, 0, 10);
        } catch (\Throwable) {}
        return null;
    }
}