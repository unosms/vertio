<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\Connection;
use App\Models\Site;
use App\Support\Gis;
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
        ], [
            'lng.required' => 'lng is required',
            'lng.numeric' => 'lng must be numeric',
            'lat.required' => 'lat is required',
            'lat.numeric' => 'lat must be numeric',
        ]);

        $lng = (float)$data['lng'];
        $lat = (float)$data['lat'];

        $site = new Site();
        $site->name = $data['name'];
        $site->type = $data['type'] ?? 'SITE';

        $driver = DB::getDriverName();
        if ($driver === 'pgsql') {
            // SRID 4326 (WGS84), store as PostGIS geometry(Point,4326)
            $site->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt($lng, $lat) . "', 4326)");
        } else {
            $site->lng = $lng;
            $site->lat = $lat;
        }

        $site->save();

        return response()->json([
            'id' => $site->id,
            'ok' => true,
        ]);
    }

    public function show(Site $site)
    {
        $site->load(['odfs.trays.ports']);

        return response()->json([
            'id' => $site->id,
            'name' => $site->name,
            'type' => $site->type,
            'odfs' => $site->odfs->map(function ($odf) {
                return [
                    'id' => $odf->id,
                    'name' => $odf->name,
                    'location_note' => $odf->location_note,
                    'trays' => $odf->trays->map(function ($tray) {
                        return [
                            'id' => $tray->id,
                            'tray_no' => $tray->tray_no,
                            'ports' => $tray->ports->map(fn($port) => [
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

    public function destroy(Site $site)
    {
        $portIds = DB::table('odf_ports')
            ->join('odf_trays', 'odf_trays.id', '=', 'odf_ports.tray_id')
            ->join('odfs', 'odfs.id', '=', 'odf_trays.odf_id')
            ->where('odfs.site_id', $site->id)
            ->pluck('odf_ports.id')
            ->all();

        Connection::deleteForTypeIds('ODF_PORT', $portIds);
        $site->delete();

        return response()->json(['ok' => true]);
    }
}
