<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Connection;
use App\Models\Olt;
use App\Models\OltBoard;
use App\Models\OltPort;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class OltBoardController extends Controller
{
    public function store(Request $request, Olt $olt)
    {
        $data = $request->validate([
            'slot_number' => ['nullable', 'integer', 'min:1', 'max:96'],
            'ports_count' => ['nullable', 'integer', 'min:0', 'max:96'],
            'board_type' => ['nullable', 'string', 'max:20'],
            'model' => ['nullable', 'string', 'max:50'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,maintenance,faulty,retired'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        $defaultPorts = 16;
        $firstBoard = $olt->boards()->withCount('ports')->orderBy('slot_number')->first();
        if ($firstBoard) {
            $defaultPorts = (int) $firstBoard->ports_count;
        }

        $slotNumber = $data['slot_number'] ?? ((int) $olt->boards()->max('slot_number') + 1);
        $portsCount = array_key_exists('ports_count', $data) && $data['ports_count'] !== null
            ? (int) $data['ports_count']
            : $defaultPorts;

        $validated = Validator::make(
            [
                'slot_number' => $slotNumber,
                'ports_count' => $portsCount,
                'board_type' => $data['board_type'] ?? null,
                'model' => $data['model'] ?? null,
                'serial_number' => $data['serial_number'] ?? null,
                'status' => $data['status'] ?? null,
                'notes' => $data['notes'] ?? null,
            ],
            [
                'slot_number' => [
                    'required',
                    'integer',
                    'min:1',
                    'max:96',
                    Rule::unique('olt_boards', 'slot_number')->where(
                        fn ($query) => $query->where('olt_id', $olt->id),
                    ),
                ],
                'ports_count' => ['required', 'integer', 'min:0', 'max:96'],
                'board_type' => ['nullable', 'string', 'max:20'],
                'model' => ['nullable', 'string', 'max:50'],
                'serial_number' => ['nullable', 'string', 'max:100'],
                'status' => ['nullable', 'in:active,maintenance,faulty,retired'],
                'notes' => ['nullable', 'string', 'max:2000'],
            ],
        )->validate();

        $board = DB::transaction(function () use ($olt, $validated) {
            $nextOrder = (int) $olt->boards()->max('sort_order');
            $nextOrder = $nextOrder > 0 ? $nextOrder + 1 : (int) $validated['slot_number'];
            $board = OltBoard::create([
                'olt_id' => $olt->id,
                'slot_number' => $validated['slot_number'],
                'sort_order' => $nextOrder,
                'board_type' => $validated['board_type'] ?? 'PON',
                'model' => $validated['model'] ?? null,
                'serial_number' => $validated['serial_number'] ?? null,
                'status' => $validated['status'] ?? 'active',
                'notes' => $validated['notes'] ?? null,
            ]);

            $portsCount = (int) $validated['ports_count'];
            if ($portsCount > 0) {
                for ($portNo = 1; $portNo <= $portsCount; $portNo++) {
                    OltPort::create([
                        'olt_board_id' => $board->id,
                        'port_number' => $portNo,
                        'port_role' => 'PON',
                        'status' => 'available',
                    ]);
                }
            }

            return $board;
        });

        return response()->json(['id' => $board->id], 201);
    }

    public function update(Request $request, OltBoard $board)
    {
        $data = $request->validate([
            'slot_number' => ['nullable', 'integer', 'min:1', 'max:96'],
            'ports_count' => ['nullable', 'integer', 'min:0', 'max:96'],
            'board_type' => ['nullable', 'string', 'max:20'],
            'model' => ['nullable', 'string', 'max:50'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:active,maintenance,faulty,retired'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['nullable', 'integer', 'min:1', 'max:1000'],
        ]);

        DB::transaction(function () use ($board, $data) {
            $updates = [];

            if (array_key_exists('slot_number', $data)) {
                $slotNumber = (int) $data['slot_number'];
                Validator::make(
                    ['slot_number' => $slotNumber],
                    [
                        'slot_number' => [
                            'required',
                            'integer',
                            'min:1',
                            'max:96',
                            Rule::unique('olt_boards', 'slot_number')->where(
                                fn ($query) => $query->where('olt_id', $board->olt_id),
                            )->ignore($board->id),
                        ],
                    ],
                )->validate();
                $updates['slot_number'] = $slotNumber;
            }

            if (array_key_exists('board_type', $data) && $data['board_type'] !== null) {
                $updates['board_type'] = $data['board_type'];
            }
            if (array_key_exists('model', $data)) {
                $updates['model'] = $data['model'];
            }
            if (array_key_exists('serial_number', $data)) {
                $updates['serial_number'] = $data['serial_number'];
            }
            if (array_key_exists('status', $data) && $data['status'] !== null) {
                $updates['status'] = $data['status'];
            }
            if (array_key_exists('notes', $data)) {
                $updates['notes'] = $data['notes'];
            }
            if (array_key_exists('sort_order', $data) && $data['sort_order'] !== null) {
                $updates['sort_order'] = (int) $data['sort_order'];
            }

            if ($updates) {
                $board->update($updates);
            }

            if (array_key_exists('ports_count', $data) && $data['ports_count'] !== null) {
                $this->syncPorts($board, (int) $data['ports_count']);
            }
        });

        return response()->json(['ok' => true]);
    }

    public function destroy(OltBoard $board)
    {
        $portIds = $board->ports()->pluck('id')->all();
        Connection::deleteForTypeIds('OLT_PORT', $portIds);
        $board->delete();

        return response()->json(['ok' => true]);
    }

    private function syncPorts(OltBoard $board, int $portsCount): void
    {
        $portsCount = max(0, $portsCount);

        if ($portsCount > 0) {
            $existingNumbers = $board->ports()->pluck('port_number')->all();
            $existingSet = array_fill_keys($existingNumbers, true);
            for ($portNo = 1; $portNo <= $portsCount; $portNo++) {
                if (!isset($existingSet[$portNo])) {
                    OltPort::create([
                        'olt_board_id' => $board->id,
                        'port_number' => $portNo,
                        'port_role' => 'PON',
                        'status' => 'available',
                    ]);
                }
            }
        }

        $deleteIds = $board->ports()
            ->where('port_number', '>', $portsCount)
            ->pluck('id')
            ->all();

        Connection::deleteForTypeIds('OLT_PORT', $deleteIds);
        if ($deleteIds) {
            OltPort::whereIn('id', $deleteIds)->delete();
        }
    }
}
