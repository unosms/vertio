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
            'rack' => ['nullable', 'string', 'max:50'],
            'u_position' => ['nullable', 'string', 'max:20'],
            'capacity_ports' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'panels_count' => ['nullable', 'integer', 'min:0', 'max:96'],
            'ports_per_panel' => ['nullable', 'integer', 'min:0', 'max:96'],
            'trays_count' => ['nullable', 'integer', 'min:0', 'max:96'],
            'ports_per_tray' => ['nullable', 'integer', 'min:0', 'max:96'],
        ], [
            'panels_count.min' => 'panels_count must be >= 0',
            'ports_per_panel.min' => 'ports_per_panel must be >= 0',
            'trays_count.min' => 'trays_count must be >= 0',
            'ports_per_tray.min' => 'ports_per_tray must be >= 0',
        ]);

        $trayCount = (int)($data['panels_count'] ?? $data['trays_count'] ?? 1);
        $portsPerTray = (int)($data['ports_per_panel'] ?? $data['ports_per_tray'] ?? 12);
        $trayCount = max(0, $trayCount);
        $portsPerTray = max(0, $portsPerTray);

        $locationNote = $data['location_note'] ?? null;
        if ($locationNote === null) {
            $parts = array_filter([
                $data['rack'] ?? null,
                $data['u_position'] ?? null,
            ], fn($part) => $part !== null && $part !== '');
            if ($parts) {
                $locationNote = trim(implode(' ', $parts));
            }
        }

        $odf = DB::transaction(function () use ($site, $data, $trayCount, $portsPerTray, $locationNote) {
            $odf = Odf::create([
                'site_id' => $site->id,
                'name' => $data['name'],
                'location_note' => $locationNote,
                'rack' => $data['rack'] ?? null,
                'u_position' => $data['u_position'] ?? null,
                'capacity_ports' => (int)($data['capacity_ports'] ?? 0),
                'notes' => $data['notes'] ?? null,
            ]);

            if ($trayCount > 0) {
                for ($trayNo = 1; $trayNo <= $trayCount; $trayNo++) {
                    $tray = OdfTray::create([
                        'odf_id' => $odf->id,
                        'tray_no' => $trayNo,
                    ]);

                    if ($portsPerTray > 0) {
                        for ($portNo = 1; $portNo <= $portsPerTray; $portNo++) {
                            OdfPort::create([
                                'tray_id' => $tray->id,
                                'port_no' => $portNo,
                                'status' => 'free',
                            ]);
                        }
                    }
                }
            }

            return $odf->fresh(['trays.ports']);
        });

        return response()->json(['id' => $odf->id], 201);
    }

    public function update(Request $request, Odf $odf)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'location_note' => ['nullable', 'string', 'max:255'],
            'rack' => ['nullable', 'string', 'max:50'],
            'u_position' => ['nullable', 'string', 'max:20'],
            'capacity_ports' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $shouldUpdateLocation = array_key_exists('location_note', $data)
            || array_key_exists('rack', $data)
            || array_key_exists('u_position', $data);

        if ($shouldUpdateLocation) {
            $locationNote = $data['location_note'] ?? null;
            if ($locationNote === null) {
                $parts = array_filter([
                    $data['rack'] ?? $odf->rack,
                    $data['u_position'] ?? $odf->u_position,
                ], fn($part) => $part !== null && $part !== '');
                if ($parts) {
                    $locationNote = trim(implode(' ', $parts));
                }
            }
            $data['location_note'] = $locationNote;
        }

        $odf->fill($data);
        $odf->save();

        return response()->json(['ok' => true]);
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
