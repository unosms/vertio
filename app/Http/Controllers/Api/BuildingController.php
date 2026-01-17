<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Building;
use App\Support\Gis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BuildingController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'customers_count' => ['required', 'integer', 'min:1', 'max:100000'],
            'lng'  => ['required', 'numeric'],
            'lat'  => ['required', 'numeric'],
        ]);

        $b = Building::create([
            'name' => $data['name'] ?? null,
            'customers_count' => (int)$data['customers_count'],
        ]);

        DB::statement(
            "UPDATE buildings SET geom = ST_GeomFromText(?, 4326) WHERE id = ?",
            [Gis::pointWkt((float)$data['lng'], (float)$data['lat']), $b->id]
        );

        return response()->json(['id' => $b->id], 201);
    }
}
