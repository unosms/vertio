<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Manhole;
use App\Support\Gis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ManholeController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'lng'  => ['required', 'numeric'],
            'lat'  => ['required', 'numeric'],
        ]);

        $m = Manhole::create(['name' => $data['name'] ?? null]);

        DB::statement(
            "UPDATE manholes SET geom = ST_GeomFromText(?, 4326) WHERE id = ?",
            [Gis::pointWkt((float)$data['lng'], (float)$data['lat']), $m->id]
        );

        return response()->json(['id' => $m->id], 201);
    }
}
