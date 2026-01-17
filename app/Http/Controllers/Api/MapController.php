<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;

class MapController extends Controller
{
    public function features()
    {
        $sites = DB::select("SELECT id, name, type, ST_AsGeoJSON(geom)::json as geo FROM sites");
        $manholes = DB::select("SELECT id, name, ST_AsGeoJSON(geom)::json as geo FROM manholes");
        $buildings = DB::select("SELECT id, name, customers_count, ST_AsGeoJSON(geom)::json as geo FROM buildings");
        $cables = DB::select("SELECT id, name, fiber_count, tube_count, a_type, a_id, b_type, b_id, ST_AsGeoJSON(geom)::json as geo FROM cables");

        return response()->json([
            'sites' => [
                'type' => 'FeatureCollection',
                'features' => array_map(fn($r) => [
                    'type' => 'Feature',
                    'geometry' => $r->geo,
                    'properties' => [
                        'id' => $r->id,
                        'name' => $r->name,
                        'type' => $r->type,
                        'kind' => 'SITE',
                    ],
                ], $sites),
            ],
            'manholes' => [
                'type' => 'FeatureCollection',
                'features' => array_map(fn($r) => [
                    'type' => 'Feature',
                    'geometry' => $r->geo,
                    'properties' => [
                        'id' => $r->id,
                        'name' => $r->name,
                        'kind' => 'MANHOLE',
                    ],
                ], $manholes),
            ],
            'buildings' => [
                'type' => 'FeatureCollection',
                'features' => array_map(fn($r) => [
                    'type' => 'Feature',
                    'geometry' => $r->geo,
                    'properties' => [
                        'id' => $r->id,
                        'name' => $r->name,
                        'customers_count' => $r->customers_count,
                        'kind' => 'BUILDING',
                    ],
                ], $buildings),
            ],
            'cables' => [
                'type' => 'FeatureCollection',
                'features' => array_map(fn($r) => [
                    'type' => 'Feature',
                    'geometry' => $r->geo,
                    'properties' => [
                        'id' => $r->id,
                        'name' => $r->name,
                        'fiber_count' => $r->fiber_count,
                        'tube_count' => $r->tube_count,
                        'a_type' => $r->a_type,
                        'a_id' => $r->a_id,
                        'b_type' => $r->b_type,
                        'b_id' => $r->b_id,
                        'kind' => 'CABLE',
                    ],
                ], $cables),
            ],
        ]);
    }
}
