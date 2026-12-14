<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Division;
use App\Models\NewBiodata;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

use App\Support\Audit;

class MemberController extends Controller
{
    /** N000001, N000002 ... Must be called inside a transaction. */
    private const FNO_PREFIX = 'P';

    private function nextFno(): string
    {
        $row = DB::table('fno_counters')->where('prefix', self::FNO_PREFIX)->lockForUpdate()->first();
        $next = $row->last_number + 1;

        DB::table('fno_counters')->where('prefix', self::FNO_PREFIX)->update(['last_number' => $next]);

        return self::FNO_PREFIX . str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }
    // private function nextFno(): string
    // {
    //     $row = DB::table('fno_counters')->where('prefix', 'P')->lockForUpdate()->first();
    //     $next = $row->last_number + 1;

    //     DB::table('fno_counters')->where('prefix', 'P')->update(['last_number' => $next]);

    //     return 'P' . str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    // }

    public function store(Request $request)
    {
        $request->merge(['sex' => strtoupper((string) $request->sex)]);

        $data = $request->validate([
            'sname'         => 'required|string|max:100',
            'fname'         => 'required|string|max:100',
            'oname'         => 'nullable|string|max:100',
            'sex'           => 'required|in:MALE,FEMALE',
            'dob'           => 'nullable|date|before:-15 years',
            'phone'         => ['nullable', 'regex:/^[0-9+]{10,15}$/'],
            'nin'           => 'nullable|digits:11|unique:new_biodatas,nin',
            'address'       => 'nullable|string|max:500',
            'rank'          => 'nullable|string|max:100',
            'position'      => 'nullable|string|max:150',
            'servno'        => 'nullable|string|max:100',
            'enlisted'      => 'nullable|date|before_or_equal:today',
            'qualification' => 'nullable|string|max:255',
            'area'          => 'nullable|integer|exists:areas,id',
            'city'          => 'nullable|integer|exists:divisions,id',
            'nok'           => 'nullable|string|max:150',
            'relation'      => 'nullable|string|max:100',
            'nokno'         => ['nullable', 'regex:/^[0-9+]{10,15}$/'],
        ]);

        $member = DB::transaction(function () use ($data) {
            $area     = !empty($data['area']) ? Area::find($data['area']) : null;
            $division = !empty($data['city']) ? Division::find($data['city']) : null;

            if ($division && (!$area || (int) $division->area_id !== (int) $area->id)) {
                throw ValidationException::withMessages([
                    'city' => 'That division does not belong to the selected area.',
                ]);
            }

            $up = fn ($v) => ($v === null || $v === '') ? null : mb_strtoupper(trim($v));

            return NewBiodata::create([
                'fno'           => $this->nextFno(),
                'source'        => 'manual',
                'sname'         => $up($data['sname']),
                'fname'         => $up($data['fname']),
                'oname'         => $up($data['oname'] ?? null),
                'sex'           => $data['sex'],
                'dob'           => $data['dob'] ?? null,
                'phone'         => $data['phone'] ?? null,
                'nin'           => $data['nin'] ?? null,
                'address'       => $up($data['address'] ?? null),
                'rank'          => $up($data['rank'] ?? null),
                'position'      => $up($data['position'] ?? null),
                'servno'        => $up($data['servno'] ?? null),
                'enlisted'      => $data['enlisted'] ?? null,
                'qualification' => $up($data['qualification'] ?? null),
                'area'          => $area?->id,
                'zone'          => $area?->zone_id,     // zone follows the area
                'city'          => $division?->id,
                'nok'           => $up($data['nok'] ?? null),
                'relation'      => $up($data['relation'] ?? null),
                'nokno'         => $data['nokno'] ?? null,
            ]);

            
        });
        
        Audit::log('person.create', 'success', $member);


        return response()->json(['message' => 'Member registered', 'data' => $member], 201);
    }
}