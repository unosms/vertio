<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Connection;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;

class ConnectionController extends Controller
{
    private const ALLOWED_TYPES = [
        'SITE',
        'MANHOLE',
        'BUILDING',
        'TOWER',
        'CABLE',
        'FIBER',
        'ODF',
        'ODF_PORT',
        'CLOSURE',
        'SPLITTER',
        'SPLITTER_PORT',
        'OLT_PORT',
        'ONU_PORT',
        'BOX_PORT',
        'TERMINAL_PORT',
        'CUSTOMER',
    ];

    public function store(Request $request)
    {
        $data = $request->validate([
            'a_type' => ['required_without:a', 'string', Rule::in(self::ALLOWED_TYPES)],
            'a_id' => ['required_without:a', 'integer', 'min:1'],
            'b_type' => ['required_without:b', 'string', Rule::in(self::ALLOWED_TYPES)],
            'b_id' => ['required_without:b', 'integer', 'min:1'],
            'a' => ['required_without:a_type', 'array'],
            'a.type' => ['required_with:a', 'string', Rule::in(self::ALLOWED_TYPES)],
            'a.id' => ['required_with:a', 'integer', 'min:1'],
            'b' => ['required_without:b_type', 'array'],
            'b.type' => ['required_with:b', 'string', Rule::in(self::ALLOWED_TYPES)],
            'b.id' => ['required_with:b', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:2000'],
            'color' => ['nullable', 'string', 'max:20', 'regex:/^#(?:[0-9a-fA-F]{3}){1,2}$/'],
        ]);

        $aType = strtoupper($data['a']['type'] ?? $data['a_type']);
        $bType = strtoupper($data['b']['type'] ?? $data['b_type']);
        $aId = (int)($data['a']['id'] ?? $data['a_id']);
        $bId = (int)($data['b']['id'] ?? $data['b_id']);

        if ($aType === $bType && $aId === $bId) {
            throw ValidationException::withMessages([
                'a_id' => 'Endpoints must be different',
            ]);
        }

        [$aType, $aId, $bType, $bId] = $this->canonicalize(
            $aType,
            $aId,
            $bType,
            $bId,
        );

        $this->assertFiberConnectionScope($aType, $aId, $bType, $bId);

        if ($this->isConnectableType($aType) && $this->portAlreadyConnected($aType, $aId, $bType)) {
            throw ValidationException::withMessages([
                'a_id' => 'Port is already connected',
            ]);
        }

        if ($this->isConnectableType($bType) && $this->portAlreadyConnected($bType, $bId, $aType)) {
            throw ValidationException::withMessages([
                'b_id' => 'Port is already connected',
            ]);
        }

        $exists = Connection::query()
            ->where(function ($query) use ($aType, $aId, $bType, $bId) {
                $query->where('a_type', $aType)
                    ->where('a_id', $aId)
                    ->where('b_type', $bType)
                    ->where('b_id', $bId);
            })
            ->orWhere(function ($query) use ($aType, $aId, $bType, $bId) {
                $query->where('a_type', $bType)
                    ->where('a_id', $bId)
                    ->where('b_type', $aType)
                    ->where('b_id', $aId);
            })
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'a_id' => 'Connection already exists',
            ]);
        }

        $connection = Connection::create([
            'a_type' => $aType,
            'a_id' => $aId,
            'b_type' => $bType,
            'b_id' => $bId,
            'note' => $data['note'] ?? null,
            'color' => $data['color'] ?? null,
        ]);

        $this->syncSplitterMappings($aType, $aId, $bType, $bId, $data['note'] ?? null);

        return response()->json(['id' => $connection->id], 201);
    }

    public function destroy(Connection $connection)
    {
        $connection->delete();

        return response()->json(['ok' => true]);
    }

    private function canonicalize(
        string $aType,
        int $aId,
        string $bType,
        int $bId
    ): array {
        $aKey = $this->nodeKey($aType, $aId);
        $bKey = $this->nodeKey($bType, $bId);
        if (strcmp($aKey, $bKey) <= 0) {
            return [$aType, $aId, $bType, $bId];
        }

        return [$bType, $bId, $aType, $aId];
    }

    private function nodeKey(string $type, int $id): string
    {
        return $type . ':' . $id;
    }

    private function isPortType(string $type): bool
    {
        return str_ends_with($type, '_PORT');
    }

    private function portAlreadyConnected(
        string $type,
        int $id,
        ?string $otherType = null
    ): bool
    {
        if (!$this->isConnectableType($type)) {
            return false;
        }

        $query = Connection::query()
            ->where(function ($query) use ($type, $id) {
                $query->where('a_type', $type)->where('a_id', $id);
            })
            ->orWhere(function ($query) use ($type, $id) {
                $query->where('b_type', $type)->where('b_id', $id);
            });

        if ($type === 'FIBER') {
            $connections = $query->get(['a_type', 'a_id', 'b_type', 'b_id']);
            if ($connections->isEmpty()) {
                return false;
            }
            $odfCount = 0;
            foreach ($connections as $connection) {
                $matchesA = $connection->a_type === $type && (int)$connection->a_id === $id;
                $other = $matchesA ? $connection->b_type : $connection->a_type;
                if ($other === 'ODF_PORT') {
                    $odfCount++;
                } else {
                    continue;
                }
            }
            $total = $connections->count();
            if (!$otherType) {
                return $total >= 2;
            }
            if ($total >= 2) {
                return true;
            }
            if ($otherType === 'ODF_PORT') {
                return $odfCount >= 1;
            }
            return false;
        }

        if ($type !== 'ODF_PORT' || !$otherType) {
            return $query->exists();
        }

        $connections = $query->get(['a_type', 'a_id', 'b_type', 'b_id']);
        if ($connections->isEmpty()) {
            return false;
        }

        $allowedOtherTypes = ['OLT_PORT', 'ONU_PORT', 'FIBER'];
        if (!in_array($otherType, $allowedOtherTypes, true)) {
            return true;
        }

        if ($connections->count() >= 2) {
            return true;
        }

        foreach ($connections as $connection) {
            $matchesA = $connection->a_type === $type && (int)$connection->a_id === $id;
            $other = $matchesA ? $connection->b_type : $connection->a_type;
            if ($other === $otherType) {
                return true;
            }
        }

        return false;
    }

    private function isConnectableType(string $type): bool
    {
        return $type === 'FIBER' || $this->isPortType($type);
    }

    private function assertFiberConnectionScope(
        string $aType,
        int $aId,
        string $bType,
        int $bId
    ): void {
        $hasFiber = $aType === 'FIBER' || $bType === 'FIBER';
        if (!$hasFiber) {
            return;
        }

        $isFiberOdf =
            ($aType === 'FIBER' && $bType === 'ODF_PORT') ||
            ($bType === 'FIBER' && $aType === 'ODF_PORT');
        if ($isFiberOdf) {
            $fiberId = $aType === 'FIBER' ? $aId : $bId;
            $odfPortId = $aType === 'ODF_PORT' ? $aId : $bId;
            if ($this->fiberClosureIds($fiberId)) {
                throw ValidationException::withMessages([
                    'a_id' => 'Fibers assigned to a box cannot connect to ODF ports',
                ]);
            }
            $siteId = $this->odfPortSiteId($odfPortId);
            $cableSiteIds = $this->fiberCableSiteIds($fiberId);
            if (!$siteId || !in_array($siteId, $cableSiteIds, true)) {
                throw ValidationException::withMessages([
                    'a_id' => 'Fiber must belong to a cable connected to this site',
                ]);
            }
            return;
        }

        $isFiberOlt =
            ($aType === 'FIBER' && $bType === 'OLT_PORT') ||
            ($bType === 'FIBER' && $aType === 'OLT_PORT');
        if ($isFiberOlt) {
            $fiberId = $aType === 'FIBER' ? $aId : $bId;
            $oltPortId = $aType === 'OLT_PORT' ? $aId : $bId;
            if ($this->fiberClosureIds($fiberId)) {
                throw ValidationException::withMessages([
                    'a_id' => 'Fibers assigned to a box cannot connect to OLT ports',
                ]);
            }
            $siteId = $this->oltPortSiteId($oltPortId);
            $cableSiteIds = $this->fiberCableSiteIds($fiberId);
            if (!$siteId || !in_array($siteId, $cableSiteIds, true)) {
                throw ValidationException::withMessages([
                    'a_id' => 'Fiber must belong to a cable connected to this site',
                ]);
            }
            return;
        }

        $isFiberOnu =
            ($aType === 'FIBER' && $bType === 'ONU_PORT') ||
            ($bType === 'FIBER' && $aType === 'ONU_PORT');
        if ($isFiberOnu) {
            $fiberId = $aType === 'FIBER' ? $aId : $bId;
            $onuPortId = $aType === 'ONU_PORT' ? $aId : $bId;
            if ($this->fiberClosureIds($fiberId)) {
                throw ValidationException::withMessages([
                    'a_id' => 'Fibers assigned to a box cannot connect to ONU ports',
                ]);
            }
            $siteId = $this->onuPortSiteId($onuPortId);
            $cableSiteIds = $this->fiberCableSiteIds($fiberId);
            if (!$siteId || !in_array($siteId, $cableSiteIds, true)) {
                throw ValidationException::withMessages([
                    'a_id' => 'Fiber must belong to a cable connected to this site',
                ]);
            }
            return;
        }

        $allowedPair = ($aType === 'FIBER' && in_array($bType, ['FIBER', 'SPLITTER_PORT', 'ONU_PORT'], true))
            || ($bType === 'FIBER' && in_array($aType, ['FIBER', 'SPLITTER_PORT', 'ONU_PORT'], true));
        if (!$allowedPair) {
            throw ValidationException::withMessages([
                'a_id' => 'Fibers can only connect to fibers, splitter ports, ONU ports, or ODF/OLT ports',
            ]);
        }

        $closureSets = [];
        if ($aType === 'FIBER') {
            $closureSets[] = $this->fiberClosureIds($aId);
        }
        if ($bType === 'FIBER') {
            $closureSets[] = $this->fiberClosureIds($bId);
        }
        if ($aType === 'SPLITTER_PORT') {
            $closureSets[] = [$this->splitterPortClosureId($aId)];
        }
        if ($bType === 'SPLITTER_PORT') {
            $closureSets[] = [$this->splitterPortClosureId($bId)];
        }

        $intersection = null;
        foreach ($closureSets as $set) {
            $set = array_values(array_filter($set, fn($id) => $id !== null));
            if (!$set) {
                throw ValidationException::withMessages([
                    'a_id' => 'Assign the fiber to a box before splicing',
                ]);
            }
            if ($intersection === null) {
                $intersection = $set;
                continue;
            }
            $intersection = array_values(array_intersect($intersection, $set));
        }

        if (!$intersection) {
            throw ValidationException::withMessages([
                'a_id' => 'Fibers and splitter ports must be in the same box',
            ]);
        }
    }

    private function fiberClosureIds(int $fiberId): array
    {
        return DB::table('closure_fibers')
            ->where('fiber_id', $fiberId)
            ->pluck('closure_id')
            ->all();
    }

    private function splitterPortClosureId(int $portId): ?int
    {
        return DB::table('splitter_ports')
            ->join('splitters', 'splitters.id', '=', 'splitter_ports.splitter_id')
            ->where('splitter_ports.id', $portId)
            ->value('splitters.closure_id');
    }

    private function syncSplitterMappings(
        string $aType,
        int $aId,
        string $bType,
        int $bId,
        ?string $note
    ): void {
        if (
            !(
                ($aType === 'SPLITTER_PORT' && $bType === 'FIBER') ||
                ($bType === 'SPLITTER_PORT' && $aType === 'FIBER')
            )
        ) {
            return;
        }

        $splitterPortId = $aType === 'SPLITTER_PORT' ? $aId : $bId;
        $fiberId = $aType === 'FIBER' ? $aId : $bId;

        $port = DB::table('splitter_ports')
            ->where('id', $splitterPortId)
            ->select('id', 'splitter_id', 'port_no')
            ->first();
        if (!$port) {
            return;
        }

        $inputPortId = DB::table('splitter_ports')
            ->where('splitter_id', $port->splitter_id)
            ->where('port_no', 0)
            ->value('id');
        if (!$inputPortId) {
            return;
        }

        $inputFiberId = DB::table('connections')
            ->where(function ($query) use ($inputPortId) {
                $query->where('a_type', 'SPLITTER_PORT')
                    ->where('a_id', $inputPortId);
            })
            ->orWhere(function ($query) use ($inputPortId) {
                $query->where('b_type', 'SPLITTER_PORT')
                    ->where('b_id', $inputPortId);
            })
            ->get(['a_type', 'a_id', 'b_type', 'b_id'])
            ->map(function ($conn) use ($inputPortId) {
                if ($conn->a_type === 'SPLITTER_PORT' && (int) $conn->a_id === $inputPortId) {
                    return $conn->b_type === 'FIBER' ? (int) $conn->b_id : null;
                }
                if ($conn->b_type === 'SPLITTER_PORT' && (int) $conn->b_id === $inputPortId) {
                    return $conn->a_type === 'FIBER' ? (int) $conn->a_id : null;
                }
                return null;
            })
            ->filter()
            ->first();

        $now = now();

        if ((int) $port->port_no === 0) {
            $outputPorts = DB::table('splitter_ports')
                ->where('splitter_id', $port->splitter_id)
                ->where('port_no', '>', 0)
                ->pluck('id')
                ->all();
            foreach ($outputPorts as $outputPortId) {
                $outputFiberId = DB::table('connections')
                    ->where(function ($query) use ($outputPortId) {
                        $query->where('a_type', 'SPLITTER_PORT')
                            ->where('a_id', $outputPortId);
                    })
                    ->orWhere(function ($query) use ($outputPortId) {
                        $query->where('b_type', 'SPLITTER_PORT')
                            ->where('b_id', $outputPortId);
                    })
                    ->get(['a_type', 'a_id', 'b_type', 'b_id'])
                    ->map(function ($conn) use ($outputPortId) {
                        if ($conn->a_type === 'SPLITTER_PORT' && (int) $conn->a_id === $outputPortId) {
                            return $conn->b_type === 'FIBER' ? (int) $conn->b_id : null;
                        }
                        if ($conn->b_type === 'SPLITTER_PORT' && (int) $conn->b_id === $outputPortId) {
                            return $conn->a_type === 'FIBER' ? (int) $conn->a_id : null;
                        }
                        return null;
                    })
                    ->filter()
                    ->first();

                $this->upsertSplitterMapping(
                    $port->splitter_id,
                    $inputPortId,
                    $outputPortId,
                    $inputFiberId,
                    $outputFiberId,
                    null,
                    $now,
                );
            }
            return;
        }

        $this->upsertSplitterMapping(
            $port->splitter_id,
            $inputPortId,
            (int) $port->id,
            $inputFiberId,
            $fiberId,
            $note,
            $now,
        );
    }

    private function upsertSplitterMapping(
        int $splitterId,
        int $inputPortId,
        int $outputPortId,
        ?int $inputFiberId,
        ?int $outputFiberId,
        ?string $note,
        $now
    ): void {
        $query = DB::table('splitter_mappings')
            ->where('splitter_id', $splitterId)
            ->where('input_port_id', $inputPortId)
            ->where('output_port_id', $outputPortId);
        $existing = $query->first(['id', 'notes']);
        $update = [
            'input_fiber_id' => $inputFiberId,
            'output_fiber_id' => $outputFiberId,
            'updated_at' => $now,
        ];
        if ($note !== null) {
            $update['notes'] = $note;
        }

        if ($existing) {
            $query->update($update);
            return;
        }

        $insert = array_merge($update, [
            'splitter_id' => $splitterId,
            'input_port_id' => $inputPortId,
            'output_port_id' => $outputPortId,
            'created_at' => $now,
            'notes' => $note,
        ]);
        DB::table('splitter_mappings')->insert($insert);
    }

    private function odfPortSiteId(int $portId): ?int
    {
        return DB::table('odf_ports')
            ->join('odf_trays', 'odf_trays.id', '=', 'odf_ports.tray_id')
            ->join('odfs', 'odfs.id', '=', 'odf_trays.odf_id')
            ->where('odf_ports.id', $portId)
            ->value('odfs.site_id');
    }

    private function oltPortSiteId(int $portId): ?int
    {
        return DB::table('olt_ports')
            ->join('olt_boards', 'olt_boards.id', '=', 'olt_ports.olt_board_id')
            ->join('olts', 'olts.id', '=', 'olt_boards.olt_id')
            ->where('olt_ports.id', $portId)
            ->value('olts.site_id');
    }

    private function onuPortSiteId(int $portId): ?int
    {
        return DB::table('onu_ports')
            ->join('onus', 'onus.id', '=', 'onu_ports.onu_id')
            ->where('onu_ports.id', $portId)
            ->value('onus.site_id');
    }

    private function fiberCableSiteIds(int $fiberId): array
    {
        $row = DB::table('fibers')
            ->join('cables', 'cables.id', '=', 'fibers.cable_id')
            ->where('fibers.id', $fiberId)
            ->select('cables.a_type', 'cables.a_id', 'cables.b_type', 'cables.b_id')
            ->first();
        if (!$row) {
            return [];
        }

        $siteIds = [];
        if (strtoupper($row->a_type) === 'SITE') {
            $siteIds[] = (int)$row->a_id;
        }
        if (strtoupper($row->b_type) === 'SITE') {
            $siteIds[] = (int)$row->b_id;
        }

        return $siteIds;
    }
}
