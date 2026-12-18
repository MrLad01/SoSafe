<?php

namespace App\Http\Controllers;

use App\Models\{Area, Division, NewBiodata, Zone};
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LocationMoveController extends Controller
{
    private function onlySuperadmin(): void
    {
        if (auth()->guard('admin')->user()?->role !== 'superadmin') {
            abort(response()->json(['message' => 'Only a superadmin can reorganise zones, areas and divisions.'], 403));
        }
    }

    public function moveDivision(Request $request, $id)
    {
        $this->onlySuperadmin();

        $data = $request->validate([
            'area_id' => 'required|integer|exists:areas,id',
            'dry_run' => 'sometimes|boolean',
        ]);

        $division = Division::findOrFail($id);
        $target   = Area::findOrFail($data['area_id']);
        $from     = Area::find($division->area_id);
        $zoneName = Zone::find($target->zone_id)?->name;

        if ((int) $division->area_id === (int) $target->id) {
            return response()->json(['message' => "{$division->name} is already in {$target->name}."], 422);
        }
        if (Division::where('area_id', $target->id)->whereRaw('lower(name) = ?', [mb_strtolower($division->name)])->exists()) {
            return response()->json(['message' => "{$target->name} already has a division called {$division->name}."], 422);
        }

        $ids = NewBiodata::where('city', $division->id)->pluck('id');

        if ($request->boolean('dry_run')) {
            return response()->json([
                'dry_run'   => true,
                'personnel' => $ids->count(),
                'summary'   => "{$division->name} moves from " . ($from?->name ?? 'no area') . " to {$target->name} ({$zoneName}). "
                             . "{$ids->count()} personnel under it move with it.",
            ]);
        }

        DB::transaction(function () use ($division, $target) {
            $division->area_id = $target->id;
            $division->save();

            NewBiodata::where('city', $division->id)->update([
                'area' => $target->id,
                'zone' => $target->zone_id,
            ]);
        });

        Audit::log('location.division_move', 'success', null, [
            'division'  => $division->name,
            'from_area' => $from?->name,
            'to_area'   => $target->name,
            'to_zone'   => $zoneName,
            'personnel' => $ids->count(),
            'ids'       => $ids->take(1000)->values()->all(),
        ]);

        return response()->json(['message' => "{$division->name} moved to {$target->name}. {$ids->count()} personnel moved with it."]);
    }

    public function moveArea(Request $request, $id)
    {
        $this->onlySuperadmin();

        $data = $request->validate([
            'zone_id' => 'required|integer|exists:zones,id',
            'dry_run' => 'sometimes|boolean',
        ]);

        $area   = Area::findOrFail($id);
        $target = Zone::findOrFail($data['zone_id']);
        $from   = Zone::find($area->zone_id);

        if ((int) $area->zone_id === (int) $target->id) {
            return response()->json(['message' => "{$area->name} is already in {$target->name}."], 422);
        }
        if (Area::where('zone_id', $target->id)->whereRaw('lower(name) = ?', [mb_strtolower($area->name)])->exists()) {
            return response()->json(['message' => "{$target->name} already has an area called {$area->name}."], 422);
        }

        $divisionIds = Division::where('area_id', $area->id)->pluck('id');
        $ids = NewBiodata::where(fn ($q) => $q->where('area', $area->id)->orWhereIn('city', $divisionIds))->pluck('id');

        if ($request->boolean('dry_run')) {
            return response()->json([
                'dry_run'   => true,
                'personnel' => $ids->count(),
                'divisions' => $divisionIds->count(),
                'summary'   => "{$area->name} moves from " . ($from?->name ?? 'no zone') . " to {$target->name}. "
                             . "{$divisionIds->count()} divisions and {$ids->count()} personnel move with it.",
            ]);
        }

        DB::transaction(function () use ($area, $target, $divisionIds) {
            $area->zone_id = $target->id;
            $area->save();

            NewBiodata::where('area', $area->id)->update(['zone' => $target->id]);

            if ($divisionIds->isNotEmpty()) {
                NewBiodata::whereIn('city', $divisionIds)->update(['area' => $area->id, 'zone' => $target->id]);
            }
        });

        Audit::log('location.area_move', 'success', null, [
            'area'      => $area->name,
            'from_zone' => $from?->name,
            'to_zone'   => $target->name,
            'divisions' => $divisionIds->count(),
            'personnel' => $ids->count(),
            'ids'       => $ids->take(1000)->values()->all(),
        ]);

        return response()->json(['message' => "{$area->name} moved to {$target->name}. {$ids->count()} personnel moved with it."]);
    }
}