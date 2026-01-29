<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Building;
use App\Models\ManholeClosure;
use Illuminate\Http\Request;

class BuildingClosureController extends Controller
{
    public function store(Request $request, Building $building)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'type' => ['nullable', 'in:FSB,FSSB,FCB,FCSB'],
        ]);

        $type = strtoupper($data['type'] ?? 'FSB');
        $name = ManholeClosure::nextNameForType($type);

        $closure = ManholeClosure::create([
            'building_id' => $building->id,
            'name' => $name,
            'type' => $type,
        ]);

        return response()->json(['id' => $closure->id], 201);
    }
}
