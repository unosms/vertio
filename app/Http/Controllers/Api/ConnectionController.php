<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Connection;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ConnectionController extends Controller
{
    private const PORT_TYPES = ['ODF_PORT', 'SPLITTER_PORT', 'OLT_PORT'];
    private const ALLOWED_TYPES = [
        'FIBER',
        'ODF_PORT',
        'SPLITTER_PORT',
        'BUILDING',
        'OLT_PORT',
    ];

    public function store(Request $request)
    {
        $data = $request->validate([
            'a_type' => ['required', 'string', Rule::in(self::ALLOWED_TYPES)],
            'a_id' => ['required', 'integer', 'min:1'],
            'b_type' => ['required', 'string', Rule::in(self::ALLOWED_TYPES)],
            'b_id' => ['required', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        $aType = strtoupper($data['a_type']);
        $bType = strtoupper($data['b_type']);
        $aId = (int)$data['a_id'];
        $bId = (int)$data['b_id'];

        if ($aType === $bType && $aId === $bId) {
            throw ValidationException::withMessages([
                'a_id' => 'Endpoints must be different',
            ]);
        }

        $aIsPort = in_array($aType, self::PORT_TYPES, true);
        $bIsPort = in_array($bType, self::PORT_TYPES, true);

        if (!$aIsPort && $bIsPort) {
            [$aType, $bType] = [$bType, $aType];
            [$aId, $bId] = [$bId, $aId];
            $aIsPort = true;
            $bIsPort = false;
        }

        if ($aIsPort && $this->portAlreadyConnected($aType, $aId)) {
            throw ValidationException::withMessages([
                'a_id' => 'Port is already connected',
            ]);
        }

        if ($bIsPort && $this->portAlreadyConnected($bType, $bId)) {
            throw ValidationException::withMessages([
                'b_id' => 'Port is already connected',
            ]);
        }

        $connection = Connection::create([
            'a_type' => $aType,
            'a_id' => $aId,
            'b_type' => $bType,
            'b_id' => $bId,
            'note' => $data['note'] ?? null,
        ]);

        return response()->json(['id' => $connection->id], 201);
    }

    private function portAlreadyConnected(string $type, int $id): bool
    {
        return Connection::query()
            ->where(function ($query) use ($type, $id) {
                $query->where('a_type', $type)->where('a_id', $id);
            })
            ->orWhere(function ($query) use ($type, $id) {
                $query->where('b_type', $type)->where('b_id', $id);
            })
            ->exists();
    }
}
