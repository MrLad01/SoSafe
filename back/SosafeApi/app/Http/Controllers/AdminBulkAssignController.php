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
            $line   = $i + 1;
            $label  = preg_replace('/\s+/', ' ', trim((string) ($r[1] ?? '')));
            $email  = mb_strtolower(trim((string) ($r[2] ?? '')));
            $pw     = trim((string) ($r[3] ?? ''));
            $fno    = strtoupper(preg_replace('/\s+/', '', (string) ($r[4] ?? '')));
            $status = mb_strtolower(trim((string) ($r[5] ?? '')));

            if (!str_contains($email, '@')) continue;            // header / blank rows
            if ($status !== 'done') { $notDone++; continue; }

            $cands[] = compact('line', 'label', 'email', 'pw', 'fno');
        }

        // ── look up people, areas, zones, existing accounts ──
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

        $existingEmails = DB::table('user_admins')->pluck('email')->map(fn ($e) => mb_strtolower($e))->flip()->all();
        $existingFnos   = DB::table('user_admins')->whereNotNull('fno')->pluck('fno')->map(fn ($f) => strtoupper($f))->flip()->all();

        // ── pass 2: validate and build the plan ──
        $plan = []; $seenEmail = []; $seenFno = [];
        foreach ($cands as $c) {
            ['line' => $line, 'label' => $label, 'email' => $email, 'pw' => $pw, 'fno' => $fno] = $c;

            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { $warnings[] = "Row $line: \"$email\" is not a valid email"; continue; }
            if ($fno === '')                                { $warnings[] = "Row $line: $email has no form number - skipped"; continue; }
            if (!isset($people[$fno]))                      { $warnings[] = "Row $line: form number $fno is not in the personnel database - skipped"; continue; }
            if (isset($existingEmails[$email]))             { $warnings[] = "Row $line: $email already has an account - skipped"; continue; }
            if (isset($existingFnos[$fno]))                 { $warnings[] = "Row $line: $fno is already an admin - skipped"; continue; }
            if (isset($seenEmail[$email]) || isset($seenFno[$fno])) { $warnings[] = "Row $line: duplicate email or form number in the file - skipped"; continue; }
            if (!$gen && strlen($pw) < 8)                   { $warnings[] = "Row $line: password for $email is missing or shorter than 8 characters - skipped"; continue; }

            $matches = $areasByName[$key($label)] ?? [];
            if (count($matches) > 1) { $warnings[] = "Row $line: \"$label\" matches more than one area - skipped"; continue; }

            if (count($matches) === 1) {
                $role = 'area_admin'; $scope = $matches[0]->name; $areaId = (int) $matches[0]->id; $zoneId = null;
            } else {
                // fall back to a zone: "EGBA ZONE" -> zone "EGBA"
                $zm = $zonesByName[$key(preg_replace('/\s+ZONE$/i', '', $label))] ?? [];
                if (count($zm) !== 1) { $warnings[] = "Row $line: no area or zone named \"$label\" - skipped"; continue; }
                $role = 'zonal_admin'; $scope = $zm[0]->name; $areaId = null; $zoneId = (int) $zm[0]->id;
            }

            $person = $people[$fno];
            $seenEmail[$email] = $seenFno[$fno] = true;

            $plan[] = [
                'row' => $line, 'label' => $label, 'email' => $email,
                'fno' => $person->fno,
                'person' => trim(($person->fname ?? '') . ' ' . ($person->sname ?? '')),
                'role' => $role, 'scope' => $scope,
                '_area_id' => $areaId, '_zone_id' => $zoneId, '_pw' => $pw,
            ];
        }

        $passwords = [];

        if (!$dry && $plan) {
            DB::transaction(function () use ($plan, $gen, &$passwords) {
                $now = now();
                foreach ($plan as $p) {
                    $pw = ($gen || $p['_pw'] === '') ? Str::random(12) : $p['_pw'];
                    DB::table('user_admins')->insert([
                        'name'                   => $p['person'],
                        'email'                  => $p['email'],
                        'fno'                    => $p['fno'],
                        'password'               => Hash::make($pw),
                        'role'                   => $p['role'],
                        'area'                   => $p['scope'],
                        'zone_id'                => $p['_zone_id'],
                        'area_id'                => $p['_area_id'],
                        'login_attempt'          => 0,
                        'invalid_login_attempts' => 0,
                        'created_at'             => $now,
                        'updated_at'             => $now,
                    ]);
                    if ($gen || $p['_pw'] === '') $passwords[] = ['email' => $p['email'], 'fno' => $p['fno'], 'password' => $pw];
                }
            });

            Audit::log('admin.bulk_create', 'success', null, [
                'created' => count($plan),
                'emails'  => array_column($plan, 'email'),   // never log passwords
            ]);
        }

        return response()->json([
            'dry_run'        => $dry,
            'created'        => $dry ? 0 : count($plan),
            'plan'           => array_map(fn ($p) => array_diff_key($p, array_flip(['_area_id', '_zone_id', '_pw'])), $plan),
            'not_done'       => $notDone,
            'warnings'       => array_slice($warnings, 0, 200),
            'warnings_total' => count($warnings),
            'passwords'      => $passwords,
        ]);
    }
}