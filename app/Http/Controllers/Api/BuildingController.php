<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Connection;
use App\Models\Building;
use App\Support\Gis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BuildingController extends Controller
{
    public function show(Building $building)
    {
        return response()->json([
            'id' => $building->id,
            'name' => $building->name,
            'customers_count' => $building->customers_count,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'customers_count' => ['required', 'integer', 'min:1', 'max:100000'],
            'lng'  => ['required', 'numeric'],
            'lat'  => ['required', 'numeric'],
        ], [
            'lng.required' => 'lng is required',
            'lng.numeric' => 'lng must be numeric',
            'lat.required' => 'lat is required',
            'lat.numeric' => 'lat must be numeric',
        ]);

        $lng = (float)$data['lng'];
        $lat = (float)$data['lat'];

        $b = new Building();
        $b->name = $data['name'] ?? null;
        $b->customers_count = (int)$data['customers_count'];
        $driver = DB::getDriverName();
        if ($driver === 'pgsql') {
            $b->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt($lng, $lat) . "', 4326)");
        } else {
            $b->lng = $lng;
            $b->lat = $lat;
        }
        $b->save();

        return response()->json(['id' => $b->id], 201);
    }

    public function destroy(Building $building)
    {
        Connection::deleteForTypeIds('BUILDING', [$building->id]);
        $building->delete();

        return response()->json(['ok' => true]);
    }
}
