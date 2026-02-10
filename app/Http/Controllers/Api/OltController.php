<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Connection;
use App\Models\Olt;
use App\Models\OltBoard;
use App\Models\OltPort;
use App\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OltController extends Controller
{
    public function store(Request $request, Site $site)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'vendor' => ['nullable', 'string', 'max:50'],
            'model' => ['nullable', 'string', 'max:50'],
            'mgmt_ip' => ['nullable', 'string', 'max:50'],
            'rack' => ['nullable', 'string', 'max:50'],
            'u_position' => ['nullable', 'string', 'max:20'],
            'status' => ['nullable', 'in:active,maintenance,faulty,retired'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'boards_count' => ['nullable', 'integer', 'min:0', 'max:96'],
            'ports_per_board' => ['nullable', 'integer', 'min:0', 'max:96'],
        ]);

        $boardsCount = (int)($data['boards_count'] ?? 0);
        $portsPerBoard = (int)($data['ports_per_board'] ?? 0);

        $olt = DB::transaction(function () use ($site, $data, $boardsCount, $portsPerBoard) {
            $payload = [
                'site_id' => $site->id,
                'name' => $data['name'],
                'vendor' => $data['vendor'] ?? null,
                'model' => $data['model'] ?? null,
                'mgmt_ip' => $data['mgmt_ip'] ?? null,
                'rack' => $data['rack'] ?? null,
                'u_position' => $data['u_position'] ?? null,
                'status' => $data['status'] ?? 'active',
                'notes' => $data['notes'] ?? null,
            ];

            // Backward compatibility: some older deployments still have legacy "ip" column.
            if (Schema::hasColumn('olts', 'ip')) {
                $payload['ip'] = $data['mgmt_ip'] ?? null;
            }

            $olt = Olt::create($payload);

            if ($boardsCount > 0) {
                for ($slot = 1; $slot <= $boardsCount; $slot++) {
                    $board = OltBoard::create([
                        'olt_id' => $olt->id,
                        'slot_number' => $slot,
                        'board_type' => 'PON',
                        'status' => 'active',
                    ]);

                    if ($portsPerBoard > 0) {
                        for ($port = 1; $port <= $portsPerBoard; $port++) {
                            OltPort::create([
                                'olt_board_id' => $board->id,
                                'port_number' => $port,
                                'port_role' => 'PON',
                                'status' => 'available',
                            ]);
                        }
                    }
                }
            }

            return $olt;
        });

        return response()->json(['id' => $olt->id], 201);
    }

    public function update(Request $request, Olt $olt)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'vendor' => ['nullable', 'string', 'max:50'],
            'model' => ['nullable', 'string', 'max:50'],
            'mgmt_ip' => ['nullable', 'string', 'max:50'],
            'rack' => ['nullable', 'string', 'max:50'],
            'u_position' => ['nullable', 'string', 'max:20'],
            'status' => ['nullable', 'in:active,maintenance,faulty,retired'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $olt->fill($data);
        if (Schema::hasColumn('olts', 'ip') && array_key_exists('mgmt_ip', $data)) {
            $olt->ip = $data['mgmt_ip'];
        }
        $olt->save();

        return response()->json(['ok' => true]);
    }

    public function destroy(Olt $olt)
    {
        $boardIds = OltBoard::where('olt_id', $olt->id)
            ->pluck('id')
            ->all();

        $portIds = $boardIds
            ? OltPort::whereIn('olt_board_id', $boardIds)->pluck('id')->all()
            : [];

        Connection::deleteForTypeIds('OLT_PORT', $portIds);
        $olt->delete();

        return response()->json(['ok' => true]);
    }
}
