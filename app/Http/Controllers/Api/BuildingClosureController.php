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
            'name' => ['required', 'string', 'max:255'],
        ]);

        $closure = ManholeClosure::create([
            'building_id' => $building->id,
            'name' => $data['name'],
        ]);

        return response()->json(['id' => $closure->id], 201);
    }
}
