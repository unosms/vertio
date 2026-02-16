<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Connection;
use App\Models\Onu;
use App\Models\OnuPort;
use App\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OnuController extends Controller
{
    public function store(Request $request, Site $site)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'vendor' => ['nullable', 'string', 'max:50'],
            'model' => ['nullable', 'string', 'max:50'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'mgmt_ip' => ['nullable', 'string', 'max:50'],
            'rack' => ['nullable', 'string', 'max:50'],
            'u_position' => ['nullable', 'string', 'max:20'],
            'status' => ['nullable', 'in:active,maintenance,faulty,retired'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'ports_count' => ['nullable', 'integer', 'min:0', 'max:256'],
        ]);

        $portsCount = (int) ($data['ports_count'] ?? 0);

        $onu = DB::transaction(function () use ($site, $data, $portsCount) {
            $onu = Onu::create([
                'site_id' => $site->id,
                'name' => $data['name'],
                'vendor' => $data['vendor'] ?? null,
                'model' => $data['model'] ?? null,
                'serial_number' => $data['serial_number'] ?? null,
                'mgmt_ip' => $data['mgmt_ip'] ?? null,
                'rack' => $data['rack'] ?? null,
                'u_position' => $data['u_position'] ?? null,
                'status' => $data['status'] ?? 'active',
                'notes' => $data['notes'] ?? null,
            ]);

            if ($portsCount > 0) {
                for ($port = 1; $port <= $portsCount; $port++) {
                    OnuPort::create([
                        'onu_id' => $onu->id,
                        'port_number' => $port,
                        'port_role' => 'PON',
                        'status' => 'available',
                    ]);
                }
            }

            return $onu;
        });

        return response()->json(['id' => $onu->id], 201);
    }

    public function update(Request $request, Onu $onu)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'vendor' => ['nullable', 'string', 'max:50'],
            'model' => ['nullable', 'string', 'max:50'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'mgmt_ip' => ['nullable', 'string', 'max:50'],
            'rack' => ['nullable', 'string', 'max:50'],
            'u_position' => ['nullable', 'string', 'max:20'],
            'status' => ['nullable', 'in:active,maintenance,faulty,retired'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $onu->fill($data);
        $onu->save();

        return response()->json(['ok' => true]);
    }

    public function destroy(Onu $onu)
    {
        $portIds = OnuPort::where('onu_id', $onu->id)
            ->pluck('id')
            ->all();

        Connection::deleteForTypeIds('ONU_PORT', $portIds);
        $onu->delete();

        return response()->json(['ok' => true]);
    }
}
