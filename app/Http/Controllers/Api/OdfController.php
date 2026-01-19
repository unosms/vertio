<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Connection;
use App\Models\Odf;
use App\Models\OdfPort;
use App\Models\OdfTray;
use App\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OdfController extends Controller
{
    public function store(Request $request, Site $site)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'location_note' => ['nullable', 'string', 'max:255'],
            'trays_count' => ['nullable', 'integer', 'min:1', 'max:96'],
            'ports_per_tray' => ['nullable', 'integer', 'min:1', 'max:96'],
        ], [
            'trays_count.min' => 'trays_count must be > 0',
            'ports_per_tray.min' => 'ports_per_tray must be > 0',
        ]);

        $trayCount = isset($data['trays_count']) ? (int)$data['trays_count'] : 1;
        $portsPerTray = isset($data['ports_per_tray']) ? (int)$data['ports_per_tray'] : 12;

        $odf = DB::transaction(function () use ($site, $data, $trayCount, $portsPerTray) {
            $odf = Odf::create([
                'site_id' => $site->id,
                'name' => $data['name'],
                'location_note' => $data['location_note'] ?? null,
            ]);

            for ($trayNo = 1; $trayNo <= $trayCount; $trayNo++) {
                $tray = OdfTray::create([
                    'odf_id' => $odf->id,
                    'tray_no' => $trayNo,
                ]);

                for ($portNo = 1; $portNo <= $portsPerTray; $portNo++) {
                    OdfPort::create([
                        'tray_id' => $tray->id,
                        'port_no' => $portNo,
                        'status' => 'free',
                    ]);
                }
            }

            return $odf->fresh(['trays.ports']);
        });

        return response()->json(['id' => $odf->id], 201);
    }

    public function destroy(Odf $odf)
    {
        $portIds = DB::table('odf_ports')
            ->join('odf_trays', 'odf_trays.id', '=', 'odf_ports.tray_id')
            ->where('odf_trays.odf_id', $odf->id)
            ->pluck('odf_ports.id')
            ->all();

        Connection::deleteForTypeIds('ODF_PORT', $portIds);
        $odf->delete();

        return response()->json(['ok' => true]);
    }
}
