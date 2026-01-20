<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Connection;
use App\Models\Odf;
use App\Models\OdfPort;
use App\Models\OdfTray;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class OdfTrayController extends Controller
{
    public function store(Request $request, Odf $odf)
    {
        $data = $request->validate([
            'tray_no' => ['nullable', 'integer', 'min:1', 'max:96'],
            'ports_count' => ['nullable', 'integer', 'min:0', 'max:96'],
            'sort_order' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        $defaultPorts = 12;
        $firstTray = $odf->trays()->withCount('ports')->orderBy('tray_no')->first();
        if ($firstTray) {
            $defaultPorts = (int) $firstTray->ports_count;
        }

        $trayNo = $data['tray_no'] ?? ((int) $odf->trays()->max('tray_no') + 1);
        $portsCount = array_key_exists('ports_count', $data) && $data['ports_count'] !== null
            ? (int) $data['ports_count']
            : $defaultPorts;

        $validated = Validator::make(
            ['tray_no' => $trayNo, 'ports_count' => $portsCount],
            [
                'tray_no' => [
                    'required',
                    'integer',
                    'min:1',
                    'max:96',
                    Rule::unique('odf_trays', 'tray_no')->where(
                        fn ($query) => $query->where('odf_id', $odf->id),
                    ),
                ],
                'ports_count' => ['required', 'integer', 'min:0', 'max:96'],
            ],
        )->validate();

        $tray = DB::transaction(function () use ($odf, $validated) {
            $nextOrder = (int) $odf->trays()->max('sort_order');
            $nextOrder = $nextOrder > 0 ? $nextOrder + 1 : (int) $validated['tray_no'];
            $tray = OdfTray::create([
                'odf_id' => $odf->id,
                'tray_no' => $validated['tray_no'],
                'sort_order' => $nextOrder,
            ]);

            $portsCount = (int) $validated['ports_count'];
            if ($portsCount > 0) {
                for ($portNo = 1; $portNo <= $portsCount; $portNo++) {
                    OdfPort::create([
                        'tray_id' => $tray->id,
                        'port_no' => $portNo,
                        'status' => 'free',
                    ]);
                }
            }

            return $tray;
        });

        return response()->json(['id' => $tray->id], 201);
    }

    public function update(Request $request, OdfTray $tray)
    {
        $data = $request->validate([
            'tray_no' => ['nullable', 'integer', 'min:1', 'max:96'],
            'ports_count' => ['nullable', 'integer', 'min:0', 'max:96'],
            'sort_order' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        DB::transaction(function () use ($tray, $data) {
            $updates = [];

            if (array_key_exists('tray_no', $data)) {
                $trayNo = (int) $data['tray_no'];
                Validator::make(
                    ['tray_no' => $trayNo],
                    [
                        'tray_no' => [
                            'required',
                            'integer',
                            'min:1',
                            'max:96',
                            Rule::unique('odf_trays', 'tray_no')->where(
                                fn ($query) => $query->where('odf_id', $tray->odf_id),
                            )->ignore($tray->id),
                        ],
                    ],
                )->validate();
                $updates['tray_no'] = $trayNo;
            }

            if (array_key_exists('sort_order', $data) && $data['sort_order'] !== null) {
                $updates['sort_order'] = (int) $data['sort_order'];
            }

            if ($updates) {
                $tray->update($updates);
            }

            if (array_key_exists('ports_count', $data) && $data['ports_count'] !== null) {
                $this->syncPorts($tray, (int) $data['ports_count']);
            }
        });

        return response()->json(['ok' => true]);
    }

    public function destroy(OdfTray $tray)
    {
        $portIds = $tray->ports()->pluck('id')->all();
        Connection::deleteForTypeIds('ODF_PORT', $portIds);
        $tray->delete();

        return response()->json(['ok' => true]);
    }

    private function syncPorts(OdfTray $tray, int $portsCount): void
    {
        $portsCount = max(0, $portsCount);

        if ($portsCount > 0) {
            $existingNumbers = $tray->ports()->pluck('port_no')->all();
            $existingSet = array_fill_keys($existingNumbers, true);
            for ($portNo = 1; $portNo <= $portsCount; $portNo++) {
                if (!isset($existingSet[$portNo])) {
                    OdfPort::create([
                        'tray_id' => $tray->id,
                        'port_no' => $portNo,
                        'status' => 'free',
                    ]);
                }
            }
        }

        $deleteIds = $tray->ports()
            ->where('port_no', '>', $portsCount)
            ->pluck('id')
            ->all();

        Connection::deleteForTypeIds('ODF_PORT', $deleteIds);
        if ($deleteIds) {
            OdfPort::whereIn('id', $deleteIds)->delete();
        }
    }
}
