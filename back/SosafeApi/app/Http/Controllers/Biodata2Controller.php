<?php

namespace App\Http\Controllers;

use App\Models\NewBiodata;
use App\Models\MemberComment;  
// use App\Models\Area; 
use App\Models\{Zone, Area, Division};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use App\Support\Audit;

class Biodata2Controller extends Controller
{
    private const MASKED_DOB = '****-**-**';

    /**
     * True only when the authenticated admin guard user is a superadmin.
     * Public routes (officer lookup) have no authenticated user → always masked.
     */
    private function canSeeDob(): bool
    {
        $user = auth()->guard('admin')->user();
        return $user && $user->role === 'superadmin';
    }

    private function maskRecord(array $record): array
    {
        if (!$this->canSeeDob()) {
            $record['dob'] = self::MASKED_DOB;
        }
        return $record;
    }

    private function maskCollection(iterable $records): array
    {
        return collect($records)
            ->map(fn($r) => $this->maskRecord(
                $r instanceof \Illuminate\Database\Eloquent\Model ? $r->toArray() : (array) $r
            ))
            ->all();
    }

    /**
     * Get all records with pagination.
     */
    // public function index(Request $request)
    // {
    //     try {
    //         $biodata = NewBiodata::query()
    //             ->when($request->search, function ($query, $search) {
    //                 $query->where(function ($q) use ($search) {
    //                     $q->where('sname', 'like', "%{$search}%")
    //                       ->orWhere('fname', 'like', "%{$search}%")
    //                       ->orWhere('fno',   'like', "%{$search}%")
    //                       ->orWhere('sno',   'like', "%{$search}%");
    //                 });
    //             })
    //             ->when($request->sort_by, function ($query, $sortBy) use ($request) {
    //                 $query->orderBy($sortBy, $request->sort_direction ?? 'asc');
    //             })
    //             ->paginate(100);

    //         return response()->json([
    //             'data' => $this->maskCollection($biodata->items()),
    //             'meta' => [
    //                 'current_page' => $biodata->currentPage(),
    //                 'last_page'    => $biodata->lastPage(),
    //                 'per_page'     => $biodata->perPage(),
    //                 'total'        => $biodata->total(),
    //             ],
    //         ]);
    //     } catch (\Exception $e) {
    //         return response()->json([
    //             'error'   => 'An error occurred while fetching records.',
    //             'message' => $e->getMessage(),
    //         ], 500);
    //     }
    // }
    // public function index(Request $request)
    // {
    //     try {
    //         $sortable = ['id', 'fno', 'servno', 'sname', 'fname', 'rank', 'sex', 'zone', 'area'];

    //         $biodata = NewBiodata::query()
    //             ->select('new_biodatas.*')
    //             ->addSelect([
    //                 'latest_status' => MemberComment::select('status')
    //                     ->whereColumn('member_comments.fno', 'new_biodatas.fno')
    //                     ->whereNotNull('status')
    //                     ->orderByDesc('id')
    //                     ->limit(1),
    //             ])
    //             ->when($request->search, function ($query, $search) {
    //                 $query->where(function ($q) use ($search) {
    //                     $q->where('sname', 'like', "%{$search}%")
    //                     ->orWhere('fname', 'like', "%{$search}%")
    //                     ->orWhere('fno',   'like', "%{$search}%")
    //                     ->orWhere('sno',   'like', "%{$search}%");
    //                 });
    //             })
    //             ->when(
    //                 in_array($request->sort_by, $sortable, true),
    //                 fn ($query) => $query->orderBy(
    //                     $request->sort_by,
    //                     $request->sort_direction === 'desc' ? 'desc' : 'asc'
    //                 )
    //             )
    //             ->orderBy('id')          // stable order so pages don't repeat or skip rows
    //             ->paginate(100);

    //         return response()->json([
    //             'data' => $this->maskCollection($biodata->items()),
    //             'meta' => [
    //                 'current_page' => $biodata->currentPage(),
    //                 'last_page'    => $biodata->lastPage(),
    //                 'per_page'     => $biodata->perPage(),
    //                 'total'        => $biodata->total(),
    //             ],
    //         ]);
    //     } catch (\Exception $e) {
    //         return response()->json([
    //             'error'   => 'An error occurred while fetching records.',
    //             'message' => $e->getMessage(),
    //         ], 500);
    //     }
    // }

    public function index(Request $request)
    {
        try {
            $biodata = $this->applySort($this->filteredQuery($request), $request)->paginate(100);

            if ($request->filled('search') || $request->filled('zone') || $request->filled('area') || $request->filled('division')) {
                Audit::log($request->filled('search') ? 'person.search' : 'person.list', 'success', null, array_filter([
                    'search' => $request->search, 'zone' => $request->zone, 'area' => $request->area,
                    'division' => $request->division, 'page' => $request->page, 'results' => $biodata->total(),
                ])); 
            }

            return response()->json([
                'data' => $this->maskCollection($biodata->items()),
                'meta' => [
                    'current_page' => $biodata->currentPage(),
                    'last_page'    => $biodata->lastPage(),
                    'per_page'     => $biodata->perPage(),
                    'total'        => $biodata->total(),
                ],
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'error'   => 'An error occurred while fetching records.',
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Get a single record by ID.
     */
    // public function show($id)
    // {
    //     try {
    //         // $biodata = NewBiodata::findOrFail($id);
    //         $this->findVisible($id);
    //     } catch (ModelNotFoundException) {
    //         return response()->json([
    //             'Status'  => 'Error',
    //             'Message' => "Biodata with ID {$id} not found",
    //         ], 404);
    //     }

    //     return response()->json(['data' => $this->maskRecord($biodata->toArray())]);
    // }

    // public function show($id)
    // {
    //     try {
    //         $biodata = $this->findVisible($id);
    //         return response()->json(['data' => $this->maskRecord($biodata->toArray())]);
    //     } catch (ModelNotFoundException) {
    //         return response()->json([
    //             'Status'  => 'Error',
    //             'Message' => "Biodata with ID {$id} not found",
    //         ], 404);
    //     } catch (\Throwable $e) {
    //         return response()->json([
    //             'error' => $e->getMessage(),
    //             'at'    => basename($e->getFile()) . ':' . $e->getLine(),
    //         ], 500);
    //     }
    // }

    // public function show($id)
    // {
    //     try {
    //         $biodata = $this->findVisible($id);
    //         return response()->json(['data' => $this->maskRecord($biodata->toArray())]);
    //     } catch (ModelNotFoundException) {
    //         return response()->json(['Status' => 'Error', 'Message' => "Biodata with ID {$id} not found"], 404);
    //     }

    //     Audit::log('person.view', 'success', $biodata);
    //     return response()->json(['data' => $this->maskRecord($biodata->toArray())]);
    // }
    public function show($id)
    {
        try {
            $biodata = $this->findVisible($id);
        } catch (ModelNotFoundException) {
            return response()->json(['Status' => 'Error', 'Message' => "Biodata with ID {$id} not found"], 404);
        }

        Audit::log('person.view', 'success', $biodata);
        return response()->json(['data' => $this->maskRecord($biodata->toArray())]);
    }

    // public function update(Request $request, $id)
    // {
    //     try {
    //         // $biodata = NewBiodata::findOrFail($id);
    //         $this->findVisible($id);
    //         return response()->json(['data' => $this->maskRecord($biodata->toArray())]);
    //     } catch (ModelNotFoundException) {
    //         return response()->json([
    //             'Status'  => 'Error',
    //             'Message' => "Biodata with ID {$id} not found",
    //         ], 404);
    //     }

    //     // Fields only superadmin can change
    //     // $restrictedFields = ['fno', 'sname', 'dob', 'nok', 'relation', 'nokno'];
    //     $restrictedFields = ['fno', 'sname', 'dob'];

        
    //     $data = $request->only([
    //         'fno', 'sname', 'fname', 'oname', 'dob',
    //         'address', 'phone', 'nin', 'sex',
    //         'city', 'zone', 'area',
    //         'servno', 'position', 'enlisted',
    //         'rank', 'nok', 'relation', 'nokno',
    //         'qualification',
    //     ]);
            
    //     if ($this->isScoped()) {
    //         $actor = $this->actor();
    //         $ok = $actor->role === 'zonal_admin'
    //             && !empty($data['area'])
    //             && Area::where('id', $data['area'])->where('zone_id', $actor->zone_id)->exists();

    //         if ($ok) {
    //             $data['zone'] = $actor->zone_id;
    //             $data['city'] = null;
    //         } else {
    //             unset($data['zone'], $data['area'], $data['city']);
    //         }
    //     }

    //     // Strip restricted fields if the user is not a superadmin
    //     if (!$this->canSeeDob()) {  
    //         foreach ($restrictedFields as $field) {
    //             unset($data[$field]);
    //         }
    //     }

    //     $biodata->update($data);

    //     return response()->json([
    //         'Status'  => 'Success',
    //         'Message' => 'Record updated successfully',
    //         'data'    => $this->maskRecord($biodata->fresh()->toArray()),
    //     ]);
    // }
    public function update(Request $request, $id)
    {
        try {
            $biodata = $this->findVisible($id);
        } catch (ModelNotFoundException) {
            return response()->json(['Status' => 'Error', 'Message' => "Biodata with ID {$id} not found"], 404);
        }

        $restrictedFields = ['fno', 'sname', 'dob'];

        $data = $request->only([
            'fno', 'sname', 'fname', 'oname', 'dob',
            'address', 'phone', 'nin', 'sex',
            'city', 'zone', 'area',
            'servno', 'position', 'enlisted',
            'rank', 'nok', 'relation', 'nokno',
            'qualification',
        ]);
        $blocked = [];   // fields this user tried to change but isn't allowed to

        if ($this->isScoped()) {
            $actor       = $this->actor();
            $currentArea = $biodata->getOriginal('area');
            $wantArea    = !empty($data['area']) ? $data['area'] : $currentArea;

            // only a zonal admin may move someone to another area, and only inside their own zone
            $areaChanged = (string) $wantArea !== (string) $currentArea;
            $areaAllowed = $areaChanged
                && $actor->role === 'zonal_admin'
                && Area::where('id', $wantArea)->where('zone_id', $actor->zone_id)->exists();

            if ($areaChanged && !$areaAllowed) {
                $blocked[] = 'area';
            }

            $area = $areaAllowed ? $wantArea : $currentArea;
            unset($data['zone'], $data['area']);
            if ($areaAllowed) {
                $data['area'] = $area;
                $data['zone'] = $actor->zone_id;
            }

            // the division must belong to the person's (new) area
            if (array_key_exists('city', $data)) {
                $city  = $data['city'] === '' ? null : $data['city'];
                $valid = $city === null
                    || ($area && Division::where('id', $city)->where('area_id', $area)->exists());

                if ($valid) {
                    $data['city'] = $city;
                } elseif ($areaAllowed) {
                    $data['city'] = null;              // moved to a new area: old division no longer applies
                } else {
                    if ((string) $city !== (string) $biodata->getOriginal('city')) {
                        $blocked[] = 'city';
                    }
                    unset($data['city']);
                }
            } elseif ($areaAllowed) {
                $data['city'] = null;
            }
        }

        if (!$this->canSeeDob()) {
            foreach ($restrictedFields as $field) {
                if ($field !== 'dob' && array_key_exists($field, $data)
                    && (string) $data[$field] !== (string) $biodata->getOriginal($field)) {
                    $blocked[] = $field;
                }
                unset($data[$field]);
            }
        }

        $biodata->fill($data);
        $changes = Audit::nameLocations(Audit::changes($biodata));
        $biodata->save();

        if ($changes || $blocked) {
            Audit::log('person.update', $changes ? 'success' : 'denied', $biodata,
                array_filter(['changes' => $changes, 'blocked_fields' => $blocked]));
        }

        return response()->json([
            'Status'  => 'Success',
            'Message' => 'Record updated successfully',
            'data'    => $this->maskRecord($biodata->fresh()->toArray()),
        ]);
    }

    /**
     * Delete a single record — superadmin only.
     */
    public function destroy($id)
    {
        if (!$this->canSeeDob()) {
            Audit::log('person.delete', 'denied', null, ['person_id' => $id]);
            return response()->json([
                'error' => 'Only superadmins can delete records',
            ], 403);
        }

        // try {
        //     $biodata = NewBiodata::findOrFail($id);
        // } catch (ModelNotFoundException) {
        //     return response()->json([
        //         'Status'  => 'Error',
        //         'Message' => "Biodata with ID {$id} not found",
        //     ], 404);
        // }

        // $biodata->delete();

        // Audit::log('person.delete', 'success', $biodata, ['snapshot' => $biodata->only(['id','fno','sname','fname','oname','zone','area','city','phone','nin'])]);

        // return response()->json([
        //     'Status'  => 'Success',
        //     'Message' => "Record {$id} deleted successfully",
        // ]);

        try {
            $biodata = NewBiodata::findOrFail($id);
        } catch (ModelNotFoundException) {
            return response()->json(['Status' => 'Error', 'Message' => "Biodata with ID {$id} not found"], 404);
        }

        // don't leave an admin login pointing at a person who no longer exists
        if ($biodata->fno && DB::table('user_admins')->whereRaw('upper(fno) = ?', [strtoupper($biodata->fno)])->exists()) {
            Audit::log('person.delete', 'denied', $biodata, ['reason' => 'person is an admin']);
            return response()->json(['message' => 'This person is an admin. Remove their admin account first.'], 409);
        }

        DB::transaction(function () use ($biodata) {
            // comments are linked by form number, not a foreign key, so they would not block the delete;
            // remove them so they don't reattach if the same form number is imported again
            MemberComment::where('fno', $biodata->fno)->delete();
            $biodata->delete();
        });

        Audit::log('person.delete', 'success', $biodata, ['snapshot' => $biodata->only(['id','fno','sname','fname','oname','zone','area','city','phone','nin'])]);

        return response()->json(['Status' => 'Success', 'Message' => "Record {$id} deleted successfully"]);
    }

    /**
     * Get a single record by form number.
     */
    public function findByFormNo($formNo)
    {
        try {
            $biodata = NewBiodata::where('fno', $formNo)->firstOrFail();
        } catch (ModelNotFoundException) {
            return response()->json([
                'Status'  => 'Error',
                'Message' => "Biodata with form number {$formNo} not found",
            ], 404);
        }

        return response()->json(['data' => $this->maskRecord($biodata->toArray())]);
    }

    /**
     * Get a single record by phone number.
     */
    public function findByPhoneNo($phoneNo)
    {
        try {
            $biodata = NewBiodata::where('phone', $phoneNo)->firstOrFail();
        } catch (ModelNotFoundException) {
            return response()->json([
                'Status'  => 'Error',
                'Message' => "Biodata with phone number {$phoneNo} not found",
            ]);
        }

        return response()->json(['data' => $this->maskRecord($biodata->toArray())]);
    }

    private function actor() { return auth()->guard('admin')->user(); }

    private function isScoped(): bool
    {
        return in_array($this->actor()?->role, ['zonal_admin', 'area_admin'], true);
    }

    // private function findVisible($id)
    // {
    //     return NewBiodata::visibleTo($this->actor())->findOrFail($id);   // out of scope = 404
    // }
    private function findVisible($id)
    {
        try {
            return NewBiodata::visibleTo($this->actor())->findOrFail($id);
        } catch (ModelNotFoundException $e) {
            Audit::log('person.access_denied', 'denied', null, ['person_id' => $id, 'route' => request()->path()]);
            throw $e;
        }
    }

    /**
     * Get all records — also used for Excel download.
     * DOB masking applies here too, so non-superadmins get masked DOBs in the export.
     */
    // public function getAllRecords()
    // {
    //     $biodata = NewBiodata::all();

    //     return response()->json([
    //         'data'  => $this->maskCollection($biodata),
    //         'total' => $biodata->count(),
    //     ]);
    // }
    // public function getAllRecords()
    // {
    //     $biodata = NewBiodata::query()
    //         ->select('new_biodatas.*')
    //         ->addSelect(['latest_status' => MemberComment::select('status')
    //             ->whereColumn('member_comments.fno', 'new_biodatas.fno')
    //             ->whereNotNull('status')
    //             ->orderByDesc('id')
    //             ->limit(1)])
    //         // ->visibleTo($this->actor())   // keep this line once you add the zonal/area/divisional admin scope
    //         ->orderBy('id')
    //         ->get();

    //     return response()->json([
    //         'data'  => $this->maskCollection($biodata),
    //         'total' => $biodata->count(),
    //     ]);
    // }

    public function getAllRecords(Request $request)
    {
        $biodata = $this->applySort($this->filteredQuery($request), $request)->get();

        Audit::log('person.export', 'success', null, array_filter(['search' => $request->search, 'zone' => $request->zone, 'area' => $request->area, 'division' => $request->division, 'rows' => $biodata->count()]));

        return response()->json([
            'data'  => $this->maskCollection($biodata),
            'total' => $biodata->count(),
        ]);
    }

    public function importStatus()
    {
        $totalRecords = NewBiodata::count();
        $lastRecord   = NewBiodata::latest()->first();

        return response()->json([
            'total_records'       => $totalRecords,
            'last_record_created' => $lastRecord?->created_at,
        ]);
    }

    public function comments($id)
    {
        // $m = NewBiodata::findOrFail($id);
        $m = $this->findVisible($id);
        return response()->json(MemberComment::where('fno', $m->fno)->latest()->get());
    }

    public function addComment(Request $request, $id)
    {
        $request->validate([
            'body'   => 'required|string|max:2000',
            'status' => 'nullable|in:active,inactive,retired,deceased',
        ]);
        // $m = NewBiodata::findOrFail($id);
        $m = $this->findVisible($id);

        $c = MemberComment::create([
            'fno'    => $m->fno,
            'status' => $request->status,
            'body'   => $request->body,
            'author' => auth()->guard('admin')->user()?->name,
        ]);

        Audit::log('comment.add', 'success', $m, ['status' => $request->status, 'body' => mb_substr($request->body, 0, 200)]);

        return response()->json($c, 201);
    }

    public function bulkAssignArea(Request $request)
    {
        $data = $request->validate([
            'ids'   => 'required|array|min:1|max:5000',
            'ids.*' => 'integer',
            'area'  => 'required|integer|exists:areas,id',
        ]);

        $area = Area::findOrFail($data['area']);

        $actor = $this->actor();
        if ($this->isScoped() && !($actor->role === 'zonal_admin' && (int) $area->zone_id === (int) $actor->zone_id)) {
            Audit::log('person.bulk_area', 'denied', null, ['area' => $area->name, 'requested' => count($data['ids'])]);

            abort(403, 'You cannot assign people to that area.');
        }

        $updated = NewBiodata::visibleTo($actor)->whereIn('id', $data['ids'])->update([
            'area' => $area->id,
            'zone' => $area->zone_id,
            'city' => null,
        ]);

        // $updated = NewBiodata::whereIn('id', $data['ids'])->update([
        //     'area' => $area->id,
        //     'zone' => $area->zone_id,   // zone follows the area
        //     'city' => null,
        // ]);

        Audit::log('person.bulk_area', 'success', null, [
            'area' => $area->name, 'zone_id' => $area->zone_id,
            'requested' => count($data['ids']), 'updated' => $updated,
        ]);

        return response()->json(['updated' => $updated]);
    }

    public function bulkComment(Request $request)
    {
        $data = $request->validate([
            'ids'    => 'required|array|min:1|max:5000',
            'ids.*'  => 'integer',
            'body'   => 'required|string|max:2000',
            'status' => 'nullable|in:active,inactive,retired,deceased',
        ]);

        $author = auth()->guard('admin')->user()?->name;
        $now    = now();

        // $rows = NewBiodata::whereIn('id', $data['ids'])
        $rows = NewBiodata::visibleTo($this->actor())->whereIn('id', $data['ids'])
            ->whereNotNull('fno')
            ->pluck('fno')
            ->map(fn ($fno) => [
                'fno'        => $fno,
                'status'     => $data['status'] ?? null,
                'body'       => $data['body'],
                'author'     => $author,
                'created_at' => $now,
                'updated_at' => $now,
            ])->all();

        foreach (array_chunk($rows, 500) as $batch) {
            MemberComment::insert($batch);
        }

        Audit::log('comment.bulk_add', 'success', null, ['status' => $data['status'] ?? null, 'body' => mb_substr($data['body'], 0, 200), 'requested' => count($data['ids']), 'added' => count($rows)]);

        return response()->json(['added' => count($rows)]);
    }

    /** Shared by the list and the export so both always agree. */
    private function filteredQuery(Request $request)
    {
        $id = fn (string $key) => preg_match('/^(\d+|none)$/', (string) $request->input($key))
            ? $request->input($key) : null;

        $zone = $id('zone');
        $area = $id('area');
        $division = $id('division');

        return NewBiodata::query()
            ->visibleTo($this->actor())     
            ->select('new_biodatas.*')
            ->addSelect(['latest_status' => MemberComment::select('status')
                ->whereColumn('member_comments.fno', 'new_biodatas.fno')
                ->whereNotNull('status')
                ->orderByDesc('id')
                ->limit(1)])
            ->when($request->search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('sname', 'like', "%{$search}%")
                    ->orWhere('fname', 'like', "%{$search}%")
                    ->orWhere('fno',   'like', "%{$search}%")
                    ->orWhere('sno',   'like', "%{$search}%");
                });
            })
            ->when($zone, fn ($query) => $zone === 'none'
                ? $query->whereNull('zone')->whereNull('area')
                : $query->where(fn ($w) => $w
                    ->where('zone', $zone)
                    ->orWhereIn('area', Area::where('zone_id', $zone)->pluck('id'))))
            ->when($area, fn ($query) => $area === 'none'
                ? $query->whereNull('area')
                : $query->where('area', $area))
            ->when($division, fn ($query) => $division === 'none'
                ? $query->whereNull('city')
                : $query->where('city', $division));

            
    }

    private function applySort($query, Request $request)
    {
        $dir = $request->sort_direction === 'desc' ? 'desc' : 'asc';
        $by  = $request->sort_by;

        // zone / area / city are stored as IDs, so sort by the NAME they point to
        $byName = ['zone' => Zone::class, 'area' => Area::class, 'city' => Division::class];

        if (isset($byName[$by])) {
            $table = (new $byName[$by])->getTable();
            $query->orderBy(
                DB::table($table)->select('name')->whereColumn("{$table}.id", "new_biodatas.{$by}"),
                $dir
            );
        } elseif (in_array($by, ['fno', 'servno', 'sname', 'rank', 'sex', 'latest_status'], true)) {
            $query->orderBy($by, $dir);
        }

        return $query->orderBy('id');   // stable paging
    }

    public function locations()
    {
        $u = $this->actor();
        $zones = Zone::query();

        if ($u?->role === 'zonal_admin') {
            $zones->where('id', $u->zone_id)->with('areas.divisions');
        } elseif ($u?->role === 'area_admin') {
            $zones->whereHas('areas', fn ($a) => $a->where('id', $u->area_id))
                ->with(['areas' => fn ($a) => $a->where('id', $u->area_id), 'areas.divisions']);
        } else {
            $zones->with('areas.divisions');
        }

        return response()->json($zones->orderBy('name')->get());
    }

    public function logEvent(Request $request)
    {
        $data = $request->validate([
            'action' => 'required|in:person.edit_open',
            'id'     => 'required|integer',
        ]);
        $m = $this->findVisible($data['id']);
        Audit::log($data['action'], 'success', $m);
        return response()->json(['ok' => true]);
    }

}