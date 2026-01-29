<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;

class ClosureController extends Controller
{
    private function pointGeometry($lng, $lat): ?array
    {
        if ($lng === null || $lat === null) {
            return null;
        }

        return [
            'type' => 'Point',
            'coordinates' => [(float)$lng, (float)$lat],
        ];
    }

    private function normalizeGeo($value): ?array
    {
        if ($value === null) {
            return null;
        }
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            return json_last_error() === JSON_ERROR_NONE ? $decoded : null;
        }
        if (is_object($value)) {
            return json_decode(json_encode($value), true);
        }

        return is_array($value) ? $value : null;
    }

    public function index()
    {
        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            $rows = DB::select("
                SELECT
                    c.id,
                    c.name,
                    c.type,
                    CASE
                        WHEN c.tower_id IS NOT NULL THEN 'TOWER'
                        WHEN c.manhole_id IS NOT NULL THEN 'MANHOLE'
                        WHEN c.building_id IS NOT NULL THEN 'BUILDING'
                        ELSE NULL
                    END AS parent_type,
                    COALESCE(c.tower_id, c.manhole_id, c.building_id) AS parent_id,
                    COALESCE(t.name, m.name, b.name) AS parent_name,
                    ST_AsGeoJSON(COALESCE(t.geom, m.geom, b.geom))::json AS geo
                FROM closures c
                LEFT JOIN towers t ON t.id = c.tower_id
                LEFT JOIN manholes m ON m.id = c.manhole_id
                LEFT JOIN buildings b ON b.id = c.building_id
            ");

            $payload = collect($rows)->map(function ($row) {
                return [
                    'id' => $row->id,
                    'name' => $row->name,
                    'type' => $row->type,
                    'parent_type' => $row->parent_type,
                    'parent_id' => $row->parent_id,
                    'parent_name' => $row->parent_name,
                    'geo' => $this->normalizeGeo($row->geo),
                ];
            });

            return response()->json($payload);
        }

        $rows = DB::table('closures as c')
            ->leftJoin('towers as t', 't.id', '=', 'c.tower_id')
            ->leftJoin('manholes as m', 'm.id', '=', 'c.manhole_id')
            ->leftJoin('buildings as b', 'b.id', '=', 'c.building_id')
            ->select(
                'c.id',
                'c.name',
                'c.type',
                'c.tower_id',
                'c.manhole_id',
                'c.building_id',
                't.name as tower_name',
                't.lng as tower_lng',
                't.lat as tower_lat',
                'm.name as manhole_name',
                'm.lng as manhole_lng',
                'm.lat as manhole_lat',
                'b.name as building_name',
                'b.lng as building_lng',
                'b.lat as building_lat',
            )
            ->get();

        $payload = $rows->map(function ($row) {
            $parentType = null;
            $parentId = null;
            $parentName = null;
            $geo = null;

            if ($row->tower_id) {
                $parentType = 'TOWER';
                $parentId = $row->tower_id;
                $parentName = $row->tower_name;
                $geo = $this->pointGeometry($row->tower_lng, $row->tower_lat);
            } elseif ($row->manhole_id) {
                $parentType = 'MANHOLE';
                $parentId = $row->manhole_id;
                $parentName = $row->manhole_name;
                $geo = $this->pointGeometry($row->manhole_lng, $row->manhole_lat);
            } elseif ($row->building_id) {
                $parentType = 'BUILDING';
                $parentId = $row->building_id;
                $parentName = $row->building_name;
                $geo = $this->pointGeometry($row->building_lng, $row->building_lat);
            }

            return [
                'id' => $row->id,
                'name' => $row->name,
                'type' => $row->type,
                'parent_type' => $parentType,
                'parent_id' => $parentId,
                'parent_name' => $parentName,
                'geo' => $geo,
            ];
        });

        return response()->json($payload);
    }
}
