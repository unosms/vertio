<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Connection;
use App\Models\Onu;
use App\Models\OnuPort;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class OnuPortController extends Controller
{
    public function store(Request $request, Onu $onu)
    {
        $data = $request->validate([
            'port_number' => ['nullable', 'integer', 'min:1', 'max:4096'],
            'port_role' => ['nullable', 'string', 'max:20'],
            'label' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $portNumber = $data['port_number'] ?? ((int) $onu->ports()->max('port_number') + 1);

        $validated = Validator::make(
            ['port_number' => $portNumber],
            [
                'port_number' => [
                    'required',
                    'integer',
                    'min:1',
                    'max:4096',
                    Rule::unique('onu_ports', 'port_number')->where(
                        fn($query) => $query->where('onu_id', $onu->id),
                    ),
                ],
            ],
        )->validate();

        $port = OnuPort::create([
            'onu_id' => $onu->id,
            'port_number' => (int) $validated['port_number'],
            'port_role' => $data['port_role'] ?? 'PON',
            'label' => $data['label'] ?? null,
            'status' => $data['status'] ?? 'available',
            'notes' => $data['notes'] ?? null,
        ]);

        return response()->json(['id' => $port->id], 201);
    }

    public function update(Request $request, OnuPort $port)
    {
        $data = $request->validate([
            'port_number' => ['nullable', 'integer', 'min:1', 'max:4096'],
            'port_role' => ['nullable', 'string', 'max:20'],
            'label' => ['nullable', 'string', 'max:50'],
            'status' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        if (array_key_exists('port_number', $data)) {
            Validator::make(
                ['port_number' => (int) $data['port_number']],
                [
                    'port_number' => [
                        'required',
                        'integer',
                        'min:1',
                        'max:4096',
                        Rule::unique('onu_ports', 'port_number')->where(
                            fn($query) => $query->where('onu_id', $port->onu_id),
                        )->ignore($port->id),
                    ],
                ],
            )->validate();
        }

        $port->fill($data);
        $port->save();

        return response()->json(['ok' => true]);
    }

    public function destroy(OnuPort $port)
    {
        Connection::deleteForTypeIds('ONU_PORT', [$port->id]);
        $port->delete();

        return response()->json(['ok' => true]);
    }
}
