<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;

class MapController extends Controller
{
    private function isValidGeometry(?array $geometry): bool
    {
        if (!$geometry || !isset($geometry['type'])) {
            return false;
        }
        if ($geometry['type'] === 'GeometryCollection') {
            return isset($geometry['geometries']) && is_array($geometry['geometries']);
        }

        return isset($geometry['coordinates']);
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

    private function featureCollection(array $rows, callable $properties): array
    {
        $features = [];
        foreach ($rows as $row) {
            $geometry = $this->normalizeGeo($row->geo ?? null);
            if (!$this->isValidGeometry($geometry)) {
                continue;
            }
            $features[] = [
                'type' => 'Feature',
                'geometry' => $geometry,
                'properties' => $properties($row),
            ];
        }

        return [
            'type' => 'FeatureCollection',
            'features' => $features,
        ];
    }

    public function features()
    {
        $sites = DB::select("SELECT id, name, type, ST_AsGeoJSON(geom)::json as geo FROM sites");
        $manholes = DB::select("SELECT id, name, ST_AsGeoJSON(geom)::json as geo FROM manholes");
        $buildings = DB::select("SELECT id, name, customers_count, ST_AsGeoJSON(geom)::json as geo FROM buildings");
        $cables = DB::select("SELECT id, name, fiber_count, tube_count, a_type, a_id, b_type, b_id, ST_AsGeoJSON(geom)::json as geo FROM cables");

        return response()->json([
            'sites' => $this->featureCollection($sites, fn($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'type' => $r->type,
                'kind' => 'SITE',
            ]),
            'manholes' => $this->featureCollection($manholes, fn($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'kind' => 'MANHOLE',
            ]),
            'buildings' => $this->featureCollection($buildings, fn($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'customers_count' => $r->customers_count,
                'kind' => 'BUILDING',
            ]),
            'cables' => $this->featureCollection($cables, fn($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'fiber_count' => $r->fiber_count,
                'tube_count' => $r->tube_count,
                'a_type' => $r->a_type,
                'a_id' => $r->a_id,
                'b_type' => $r->b_type,
                'b_id' => $r->b_id,
                'kind' => 'CABLE',
            ]),
        ]);
    }
}
