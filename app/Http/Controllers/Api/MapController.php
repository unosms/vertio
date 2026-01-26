<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\DB;

class MapController extends Controller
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

    private function lineGeometry($route): ?array
    {
        if ($route === null) {
            return null;
        }
        $coords = $route;
        if (is_string($coords)) {
            $decoded = json_decode($coords, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $coords = $decoded;
            }
        }
        if (!is_array($coords) || count($coords) < 2) {
            return null;
        }

        $clean = [];
        foreach ($coords as $pair) {
            if (!is_array($pair) || count($pair) < 2) {
                continue;
            }
            $clean[] = [(float)$pair[0], (float)$pair[1]];
        }
        if (count($clean) < 2) {
            return null;
        }

        return [
            'type' => 'LineString',
            'coordinates' => $clean,
        ];
    }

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

    private function featureCollection(iterable $rows, callable $properties): array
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
        $driver = DB::getDriverName();
        $closures = DB::table('closures')
            ->select('id', 'name', 'tower_id', 'manhole_id', 'building_id')
            ->get();
        $towerBoxes = [];
        $manholeBoxes = [];
        $buildingBoxes = [];
        foreach ($closures as $closure) {
            $label = $closure->name ?: 'Box-' . $closure->id;
            if ($closure->tower_id) {
                $towerBoxes[$closure->tower_id][] = $label;
            } elseif ($closure->manhole_id) {
                $manholeBoxes[$closure->manhole_id][] = $label;
            } elseif ($closure->building_id) {
                $buildingBoxes[$closure->building_id][] = $label;
            }
        }
        if ($driver === 'pgsql') {
            $sites = DB::select("SELECT id, name, type, description, ST_AsGeoJSON(geom)::json as geo FROM sites");
            $manholes = DB::select("SELECT id, name, description, ST_AsGeoJSON(geom)::json as geo FROM manholes");
            $towers = DB::select("SELECT id, name, description, ST_AsGeoJSON(geom)::json as geo FROM towers");
            $buildings = DB::select("SELECT id, name, customers_count, description, ST_AsGeoJSON(geom)::json as geo FROM buildings");
            $cables = DB::select("SELECT id, name, fiber_count, tube_count, a_type, a_id, b_type, b_id, ST_AsGeoJSON(geom)::json as geo FROM cables");
        } else {
            $sites = DB::table('sites')->select('id', 'name', 'type', 'description', 'lng', 'lat')->get();
            foreach ($sites as $row) {
                $row->geo = $this->pointGeometry($row->lng, $row->lat);
            }
            $manholes = DB::table('manholes')->select('id', 'name', 'description', 'lng', 'lat')->get();
            foreach ($manholes as $row) {
                $row->geo = $this->pointGeometry($row->lng, $row->lat);
            }
            $towers = DB::table('towers')->select('id', 'name', 'description', 'lng', 'lat')->get();
            foreach ($towers as $row) {
                $row->geo = $this->pointGeometry($row->lng, $row->lat);
            }
            $buildings = DB::table('buildings')->select('id', 'name', 'customers_count', 'description', 'lng', 'lat')->get();
            foreach ($buildings as $row) {
                $row->geo = $this->pointGeometry($row->lng, $row->lat);
            }
            $cables = DB::table('cables')->select('id', 'name', 'fiber_count', 'tube_count', 'a_type', 'a_id', 'b_type', 'b_id', 'route')->get();
            foreach ($cables as $row) {
                $row->geo = $this->lineGeometry($row->route);
            }
        }

        return response()->json([
            'sites' => $this->featureCollection($sites, fn($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'type' => $r->type,
                'description' => $r->description,
                'kind' => 'SITE',
            ]),
            'manholes' => $this->featureCollection($manholes, fn($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'description' => $r->description,
                'closures_count' => count($manholeBoxes[$r->id] ?? []),
                'closures_names' => $manholeBoxes[$r->id] ?? [],
                'kind' => 'MANHOLE',
            ]),
            'towers' => $this->featureCollection($towers, fn($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'description' => $r->description,
                'closures_count' => count($towerBoxes[$r->id] ?? []),
                'closures_names' => $towerBoxes[$r->id] ?? [],
                'kind' => 'TOWER',
            ]),
            'buildings' => $this->featureCollection($buildings, fn($r) => [
                'id' => $r->id,
                'name' => $r->name,
                'customers_count' => $r->customers_count,
                'description' => $r->description,
                'closures_count' => count($buildingBoxes[$r->id] ?? []),
                'closures_names' => $buildingBoxes[$r->id] ?? [],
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
