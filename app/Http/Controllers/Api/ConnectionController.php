<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Connection;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ConnectionController extends Controller
{
    private ?array $upstreamAdjacencyCache = null;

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
            'splitter_output_strengths' => ['nullable', 'array'],
            'splitter_output_strengths.*' => ['nullable', 'numeric', 'min:0', 'max:100'],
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
        $this->assertUpstreamLineageConsistency($aType, $aId, $bType, $bId);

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
        $this->applySplitterOutputStrengths(
            $aType,
            $aId,
            $bType,
            $bId,
            $data['splitter_output_strengths'] ?? null,
        );

        return response()->json(['id' => $connection->id], 201);
    }

    public function destroy(Connection $connection)
    {
        $aType = strtoupper((string) $connection->a_type);
        $aId = (int) $connection->a_id;
        $bType = strtoupper((string) $connection->b_type);
        $bId = (int) $connection->b_id;

        $connection->delete();
        $this->syncSplitterMappingsAfterDelete($aType, $aId, $bType, $bId);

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

    private function assertUpstreamLineageConsistency(
        string $aType,
        int $aId,
        string $bType,
        int $bId
    ): void {
        if ($aType === 'FIBER' && $bType === 'FIBER') {
            $this->assertFiberSpliceLineage($aId, $bId);
            return;
        }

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
        $this->assertSplitterFiberLineage($splitterPortId, $fiberId);
    }

    private function assertFiberSpliceLineage(int $fiberAId, int $fiberBId): void
    {
        $aSet = $this->upstreamOltPortIdsForFiber($fiberAId);
        $bSet = $this->upstreamOltPortIdsForFiber($fiberBId);

        $this->assertUnambiguousUpstream($aSet, 'a_id', 'Fiber');
        $this->assertUnambiguousUpstream($bSet, 'b_id', 'Fiber');

        if (!$aSet || !$bSet) {
            return;
        }

        if ($aSet === $bSet) {
            return;
        }

        throw ValidationException::withMessages([
            'a_id' => 'Splice blocked: fibers resolve to different upstream OLT ports ('
                . $this->formatOltPortSet($aSet) . ' vs ' . $this->formatOltPortSet($bSet) . ').',
        ]);
    }

    private function assertSplitterFiberLineage(int $splitterPortId, int $fiberId): void
    {
        $port = DB::table('splitter_ports')
            ->where('id', $splitterPortId)
            ->select('id', 'splitter_id', 'port_no')
            ->first();
        if (!$port) {
            return;
        }

        $fiberSet = $this->upstreamOltPortIdsForFiber($fiberId);
        $this->assertUnambiguousUpstream($fiberSet, 'a_id', 'Fiber');

        $splitterId = (int) $port->splitter_id;
        $inputPortId = (int) DB::table('splitter_ports')
            ->where('splitter_id', $splitterId)
            ->where('port_no', 0)
            ->value('id');
        if ($inputPortId <= 0) {
            return;
        }

        $isInputPort = (int) $port->port_no === 0;
        $inputFiberId = $isInputPort
            ? $fiberId
            : $this->connectedFiberIdForSplitterPort($inputPortId);
        $inputSet = $inputFiberId
            ? $this->upstreamOltPortIdsForFiber($inputFiberId)
            : [];
        if ($inputSet) {
            $this->assertUnambiguousUpstream($inputSet, 'a_id', 'Splitter input fiber');
        }

        $outputSignatures = [];
        $outputPortIds = DB::table('splitter_ports')
            ->where('splitter_id', $splitterId)
            ->where('port_no', '>', 0)
            ->pluck('id')
            ->all();
        foreach ($outputPortIds as $outputPortId) {
            $outputPortId = (int) $outputPortId;
            $outputFiberId = null;
            if (!$isInputPort && $outputPortId === $splitterPortId) {
                $outputFiberId = $fiberId;
            } else {
                $outputFiberId = $this->connectedFiberIdForSplitterPort($outputPortId);
            }
            if (!$outputFiberId) {
                continue;
            }

            $set = $this->upstreamOltPortIdsForFiber((int) $outputFiberId);
            if (!$set) {
                continue;
            }

            $this->assertUnambiguousUpstream($set, 'a_id', 'Splitter output fiber');
            $outputSignatures[implode(',', $set)] = $set;
        }

        if (count($outputSignatures) > 1) {
            $all = array_map(
                fn(array $set) => $this->formatOltPortSet($set),
                array_values($outputSignatures),
            );
            throw ValidationException::withMessages([
                'a_id' => 'Split blocked: this splitter already has outputs tied to multiple upstream OLT ports ('
                    . implode(' | ', $all) . ').',
            ]);
        }

        if ($outputSignatures && !$inputSet) {
            $outputSet = array_values($outputSignatures)[0];
            throw ValidationException::withMessages([
                'a_id' => 'Split blocked: splitter input must resolve to upstream OLT '
                    . $this->formatOltPortSet($outputSet) . ' before using this branch.',
            ]);
        }

        if (!$outputSignatures || !$inputSet) {
            return;
        }

        $outputSet = array_values($outputSignatures)[0];
        if ($inputSet === $outputSet) {
            return;
        }

        throw ValidationException::withMessages([
            'a_id' => 'Split blocked: branch and splitter input resolve to different upstream OLT ports ('
                . $this->formatOltPortSet($inputSet) . ' vs ' . $this->formatOltPortSet($outputSet) . ').',
        ]);
    }

    private function assertUnambiguousUpstream(
        array $oltPortIds,
        string $field,
        string $context
    ): void {
        if (count($oltPortIds) <= 1) {
            return;
        }

        throw ValidationException::withMessages([
            $field => $context . ' has multiple upstream OLT ports ('
                . $this->formatOltPortSet($oltPortIds) . '). Fix existing links first.',
        ]);
    }

    private function upstreamOltPortIdsForFiber(int $fiberId): array
    {
        if ($fiberId <= 0) {
            return [];
        }

        $adj = $this->buildUpstreamAdjacency();
        $startKey = $this->nodeKey('FIBER', $fiberId);
        $queue = new \SplQueue();
        $queue->enqueue($startKey);
        $visited = [$startKey => true];
        $oltSet = [];

        while (!$queue->isEmpty()) {
            $current = (string) $queue->dequeue();
            [$type, $idRaw] = array_pad(explode(':', $current, 2), 2, null);
            $type = strtoupper((string) $type);
            $id = (int) $idRaw;
            if ($type === 'OLT_PORT' && $id > 0) {
                $oltSet[$id] = true;
                continue;
            }

            foreach (($adj[$current] ?? []) as $nextKey) {
                if (isset($visited[$nextKey])) {
                    continue;
                }
                $visited[$nextKey] = true;
                $queue->enqueue($nextKey);
            }
        }

        $oltPortIds = array_keys($oltSet);
        sort($oltPortIds, SORT_NUMERIC);
        return $oltPortIds;
    }

    private function buildUpstreamAdjacency(): array
    {
        if ($this->upstreamAdjacencyCache !== null) {
            return $this->upstreamAdjacencyCache;
        }

        $adj = [];

        $connections = DB::table('connections')
            ->select('a_type', 'a_id', 'b_type', 'b_id')
            ->get();
        foreach ($connections as $conn) {
            $this->addUpstreamUndirectedEdge(
                $adj,
                strtoupper((string) $conn->a_type),
                (int) $conn->a_id,
                strtoupper((string) $conn->b_type),
                (int) $conn->b_id,
            );
        }

        if (Schema::hasTable('patch_events')) {
            $patches = DB::table('patch_events')
                ->select('from_type', 'from_id', 'to_type', 'to_id')
                ->get();
            foreach ($patches as $patch) {
                $this->addUpstreamUndirectedEdge(
                    $adj,
                    strtoupper((string) $patch->from_type),
                    (int) $patch->from_id,
                    strtoupper((string) $patch->to_type),
                    (int) $patch->to_id,
                );
            }
        }

        if (Schema::hasTable('splice_events')) {
            $splices = DB::table('splice_events')
                ->select('fiber_a_id', 'fiber_b_id')
                ->get();
            foreach ($splices as $splice) {
                $this->addUpstreamUndirectedEdge(
                    $adj,
                    'FIBER',
                    (int) $splice->fiber_a_id,
                    'FIBER',
                    (int) $splice->fiber_b_id,
                );
            }
        }

        $splitterPortLinks = DB::table('splitter_ports as output_ports')
            ->join('splitter_ports as input_ports', function ($join) {
                $join->on('input_ports.splitter_id', '=', 'output_ports.splitter_id')
                    ->where('input_ports.port_no', 0);
            })
            ->where('output_ports.port_no', '>', 0)
            ->select('output_ports.id as output_port_id', 'input_ports.id as input_port_id')
            ->get();
        foreach ($splitterPortLinks as $link) {
            $this->addUpstreamDirectedEdge(
                $adj,
                'SPLITTER_PORT',
                (int) $link->output_port_id,
                'SPLITTER_PORT',
                (int) $link->input_port_id,
            );
        }

        if (Schema::hasTable('splitter_mappings')) {
            $splitterFiberLinks = DB::table('splitter_mappings')
                ->whereNotNull('input_fiber_id')
                ->whereNotNull('output_fiber_id')
                ->select('input_fiber_id', 'output_fiber_id')
                ->get();
            foreach ($splitterFiberLinks as $link) {
                $this->addUpstreamDirectedEdge(
                    $adj,
                    'FIBER',
                    (int) $link->output_fiber_id,
                    'FIBER',
                    (int) $link->input_fiber_id,
                );
            }
        }

        $normalized = [];
        foreach ($adj as $fromKey => $targets) {
            $normalized[$fromKey] = array_keys($targets);
        }

        $this->upstreamAdjacencyCache = $normalized;
        return $normalized;
    }

    private function addUpstreamUndirectedEdge(
        array &$adj,
        string $aType,
        int $aId,
        string $bType,
        int $bId
    ): void {
        $this->addUpstreamDirectedEdge($adj, $aType, $aId, $bType, $bId);
        $this->addUpstreamDirectedEdge($adj, $bType, $bId, $aType, $aId);
    }

    private function addUpstreamDirectedEdge(
        array &$adj,
        string $fromType,
        int $fromId,
        string $toType,
        int $toId
    ): void {
        if ($fromId <= 0 || $toId <= 0) {
            return;
        }

        $fromKey = $this->nodeKey(strtoupper($fromType), $fromId);
        $toKey = $this->nodeKey(strtoupper($toType), $toId);
        if (!isset($adj[$fromKey])) {
            $adj[$fromKey] = [];
        }
        $adj[$fromKey][$toKey] = true;
    }

    private function formatOltPortSet(array $oltPortIds): string
    {
        $ids = array_values(array_unique(array_map(fn($id) => (int) $id, $oltPortIds)));
        sort($ids, SORT_NUMERIC);
        if (!$ids) {
            return 'none';
        }

        $rows = DB::table('olt_ports')
            ->join('olt_boards', 'olt_boards.id', '=', 'olt_ports.olt_board_id')
            ->join('olts', 'olts.id', '=', 'olt_boards.olt_id')
            ->whereIn('olt_ports.id', $ids)
            ->select(
                'olt_ports.id',
                'olt_ports.port_number',
                'olt_boards.slot_number',
                'olts.name as olt_name',
            )
            ->get();

        $labelsById = [];
        foreach ($rows as $row) {
            $labelsById[(int) $row->id] = ($row->olt_name ?: 'OLT')
                . ' S' . ((int) ($row->slot_number ?? 0))
                . ' P' . ((int) ($row->port_number ?? 0));
        }

        $labels = [];
        foreach ($ids as $id) {
            $labels[] = $labelsById[$id] ?? ('OLT_PORT#' . $id);
        }

        return implode(', ', $labels);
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

    private function syncSplitterMappingsAfterDelete(
        string $aType,
        int $aId,
        string $bType,
        int $bId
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
        $port = DB::table('splitter_ports')
            ->where('id', $splitterPortId)
            ->select('splitter_id')
            ->first();
        if (!$port) {
            return;
        }

        $this->refreshSplitterMappings((int) $port->splitter_id);
    }

    private function refreshSplitterMappings(int $splitterId): void
    {
        if ($splitterId <= 0) {
            return;
        }

        $inputPortId = DB::table('splitter_ports')
            ->where('splitter_id', $splitterId)
            ->where('port_no', 0)
            ->value('id');
        if (!$inputPortId) {
            return;
        }

        $outputPortIds = DB::table('splitter_ports')
            ->where('splitter_id', $splitterId)
            ->where('port_no', '>', 0)
            ->pluck('id')
            ->all();
        if (!$outputPortIds) {
            return;
        }

        $inputFiberId = $this->connectedFiberIdForSplitterPort((int) $inputPortId);
        $now = now();

        foreach ($outputPortIds as $outputPortId) {
            $outputFiberId = $this->connectedFiberIdForSplitterPort((int) $outputPortId);
            $this->upsertSplitterMapping(
                $splitterId,
                (int) $inputPortId,
                (int) $outputPortId,
                $inputFiberId,
                $outputFiberId,
                null,
                $now,
            );
        }
    }

    private function connectedFiberIdForSplitterPort(int $splitterPortId): ?int
    {
        if ($splitterPortId <= 0) {
            return null;
        }

        return DB::table('connections')
            ->where(function ($query) use ($splitterPortId) {
                $query->where('a_type', 'SPLITTER_PORT')
                    ->where('a_id', $splitterPortId);
            })
            ->orWhere(function ($query) use ($splitterPortId) {
                $query->where('b_type', 'SPLITTER_PORT')
                    ->where('b_id', $splitterPortId);
            })
            ->get(['a_type', 'a_id', 'b_type', 'b_id'])
            ->map(function ($conn) use ($splitterPortId) {
                if ($conn->a_type === 'SPLITTER_PORT' && (int) $conn->a_id === $splitterPortId) {
                    return $conn->b_type === 'FIBER' ? (int) $conn->b_id : null;
                }
                if ($conn->b_type === 'SPLITTER_PORT' && (int) $conn->b_id === $splitterPortId) {
                    return $conn->a_type === 'FIBER' ? (int) $conn->a_id : null;
                }
                return null;
            })
            ->filter()
            ->first();
    }

    private function resolveSplitterInputPortForOutputStrengths(
        string $aType,
        int $aId,
        string $bType,
        int $bId
    ): ?object {
        $candidates = [];
        if ($aType === 'SPLITTER_PORT') {
            $candidates[] = [
                'port_id' => $aId,
                'peer_type' => $bType,
                'peer_id' => $bId,
            ];
        }
        if ($bType === 'SPLITTER_PORT') {
            $candidates[] = [
                'port_id' => $bId,
                'peer_type' => $aType,
                'peer_id' => $aId,
            ];
        }

        foreach ($candidates as $candidate) {
            $peerType = $candidate['peer_type'];
            if (!in_array($peerType, ['FIBER', 'SPLITTER_PORT'], true)) {
                continue;
            }

            $port = DB::table('splitter_ports')
                ->where('id', (int) $candidate['port_id'])
                ->select('id', 'splitter_id', 'port_no')
                ->first();
            if (!$port || (int) $port->port_no !== 0) {
                continue;
            }

            if ($peerType === 'SPLITTER_PORT') {
                $peerPortNo = DB::table('splitter_ports')
                    ->where('id', (int) $candidate['peer_id'])
                    ->value('port_no');
                if (!is_numeric($peerPortNo) || (int) $peerPortNo <= 0) {
                    continue;
                }
            }

            return $port;
        }

        return null;
    }

    private function applySplitterOutputStrengths(
        string $aType,
        int $aId,
        string $bType,
        int $bId,
        ?array $strengths
    ): void {
        if (!is_array($strengths) || !$strengths) {
            return;
        }

        $port = $this->resolveSplitterInputPortForOutputStrengths(
            $aType,
            $aId,
            $bType,
            $bId,
        );
        if (!$port) {
            return;
        }

        $splitterId = (int) $port->splitter_id;
        $inputPortId = (int) $port->id;
        if ($splitterId <= 0 || $inputPortId <= 0) {
            return;
        }

        $outputPortIds = DB::table('splitter_ports')
            ->where('splitter_id', $splitterId)
            ->where('port_no', '>', 0)
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->filter(fn($id) => $id > 0)
            ->values()
            ->all();
        if (!$outputPortIds) {
            return;
        }

        $allowedPortIds = array_fill_keys($outputPortIds, true);
        $normalized = [];
        foreach ($strengths as $portIdRaw => $percentRaw) {
            $portId = (int) $portIdRaw;
            if ($portId <= 0 || !isset($allowedPortIds[$portId])) {
                continue;
            }
            if (!is_numeric($percentRaw)) {
                continue;
            }
            $percent = (float) $percentRaw;
            if ($percent < 0 || $percent > 100) {
                continue;
            }
            $normalized[$portId] = $this->formatPercentValue($percent);
        }
        if (!$normalized) {
            return;
        }

        $inputFiberId = $this->connectedFiberIdForSplitterPort($inputPortId);
        if (!$inputFiberId) {
            $inputFiberId = $aType === 'FIBER' ? $aId : ($bType === 'FIBER' ? $bId : null);
        }
        $now = now();

        foreach ($normalized as $outputPortId => $percentText) {
            $outputFiberId = $this->connectedFiberIdForSplitterPort((int) $outputPortId);
            $this->upsertSplitterMapping(
                $splitterId,
                $inputPortId,
                (int) $outputPortId,
                $inputFiberId ? (int) $inputFiberId : null,
                $outputFiberId ? (int) $outputFiberId : null,
                'Power: ' . $percentText . '%',
                $now,
            );
        }
    }

    private function formatPercentValue(float $percent): string
    {
        $value = round($percent, 2);
        if (abs($value - round($value)) < 0.00001) {
            return (string) ((int) round($value));
        }

        $text = number_format($value, 2, '.', '');
        return rtrim(rtrim($text, '0'), '.');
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
