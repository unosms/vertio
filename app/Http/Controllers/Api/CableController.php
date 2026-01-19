<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cable;
use App\Models\Connection;
use App\Services\CableProvisioner;
use Illuminate\Http\Request;

class CableController extends Controller
{
    public function show(Cable $cable)
    {
        $cable->load(['fibers' => fn($query) => $query->orderBy('fiber_no')]);

        return response()->json([
            'id' => $cable->id,
            'name' => $cable->name,
            'fiber_count' => $cable->fiber_count,
            'tube_count' => $cable->tube_count,
            'a_type' => $cable->a_type,
            'a_id' => $cable->a_id,
            'b_type' => $cable->b_type,
            'b_id' => $cable->b_id,
            'fibers' => $cable->fibers->map(fn($fiber) => [
                'id' => $fiber->id,
                'fiber_no' => $fiber->fiber_no,
                'color' => $fiber->color,
                'status' => $fiber->status,
                'tube_id' => $fiber->tube_id,
            ])->values(),
        ]);
    }

    public function store(Request $request, CableProvisioner $prov)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'fiber_count' => ['required', 'integer', 'min:1', 'max:1728'],
            'tube_count'  => ['required', 'integer', 'min:1', 'max:144'],

            'a.type' => ['required', 'in:SITE,MANHOLE,BUILDING,TOWER'],
            'a.id'   => ['required', 'integer', 'min:1'],
            'b.type' => ['required', 'in:SITE,MANHOLE,BUILDING,TOWER'],
            'b.id'   => ['required', 'integer', 'min:1'],

            'route' => ['required', 'array', 'min:2'],
            'route.*' => ['required', 'array', 'size:2'],
            'route.*.0' => ['required', 'numeric'], // lng
            'route.*.1' => ['required', 'numeric'], // lat
        ], [
            'fiber_count.min' => 'fiber_count must be > 0',
            'tube_count.min' => 'tube_count must be > 0',
        ]);

        $cable = $prov->createCable($data, $data['route']);

        return response()->json(['id' => $cable->id], 201);
    }

    public function destroy(Cable $cable)
    {
        $fiberIds = $cable->fibers()->pluck('id')->all();
        Connection::deleteForTypeIds('FIBER', $fiberIds);
        $cable->delete();

        return response()->json(['ok' => true]);
    }
}
