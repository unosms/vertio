<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Site;
use App\Support\Gis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SiteController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['nullable', 'string', 'max:50'],
            'lng'  => ['required', 'numeric'],
            'lat'  => ['required', 'numeric'],
        ]);

        $site = Site::create([
            'name' => $data['name'],
            'type' => $data['type'] ?? 'SITE',
        ]);

        DB::statement(
            "UPDATE sites SET geom = ST_GeomFromText(?, 4326) WHERE id = ?",
            [Gis::pointWkt((float)$data['lng'], (float)$data['lat']), $site->id]
        );

        return response()->json(['id' => $site->id], 201);
    }
}
