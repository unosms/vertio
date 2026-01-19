<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Connection;
use App\Models\Tower;
use App\Support\Gis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TowerController extends Controller
{
    public function show(Tower $tower)
    {
        $tower->load(['closures.splitters.ports']);

        return response()->json([
            'id' => $tower->id,
            'name' => $tower->name,
            'closures' => $tower->closures->map(function ($closure) {
                return [
                    'id' => $closure->id,
                    'name' => $closure->name,
                    'splitters' => $closure->splitters->map(function ($splitter) {
                        return [
                            'id' => $splitter->id,
                            'ratio' => $splitter->ratio,
                            'in_port_label' => $splitter->in_port_label,
                            'ports' => $splitter->ports->map(fn($port) => [
                                'id' => $port->id,
                                'port_no' => $port->port_no,
                                'status' => $port->status,
                            ])->values(),
                        ];
                    })->values(),
                ];
            })->values(),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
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

        $tower = new Tower();
        $tower->name = $data['name'] ?? null;
        $driver = DB::getDriverName();
        if ($driver === 'pgsql') {
            $tower->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt($lng, $lat) . "', 4326)");
        } else {
            $tower->lng = $lng;
            $tower->lat = $lat;
        }
        $tower->save();

        return response()->json(['id' => $tower->id], 201);
    }

    public function destroy(Tower $tower)
    {
        $portIds = DB::table('splitter_ports')
            ->join('splitters', 'splitters.id', '=', 'splitter_ports.splitter_id')
            ->join('closures', 'closures.id', '=', 'splitters.closure_id')
            ->where('closures.tower_id', $tower->id)
            ->pluck('splitter_ports.id')
            ->all();

        Connection::deleteForTypeIds('SPLITTER_PORT', $portIds);
        $tower->delete();

        return response()->json(['ok' => true]);
    }
}
