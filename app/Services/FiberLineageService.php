<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class FiberLineageService
{
    private ?array $graphCache = null;
    private array $fiberCache = [];
    private array $oltPortCache = [];

    public function describe(int $fiberId, int $maxDepth = 20): array
    {
        $fiberId = (int) $fiberId;
        $maxDepth = max(1, min(50, (int) $maxDepth));

        $fiber = $this->fiberSummary($fiberId);
        if (!$fiber) {
            return [
                'fiber' => null,
                'immediate_split_parent' => null,
                'split_hierarchy' => [],
                'split_depth' => 0,
                'root_fiber' => null,
                'upstream_olt_ports' => [],
                'primary_olt_port' => null,
                'primary_upstream_path' => [
                    'nodes' => [],
                    'edges' => [],
                ],
                'downstream_split_tree' => null,
                'warnings' => ['Fiber not found.'],
            ];
        }

        $graph = $this->buildGraph();
        $startKey = $this->nodeKey('FIBER', $fiberId);
        $search = $this->upstreamSearch($startKey, $graph['adj']);
        $oltPortIds = $search['olt_port_ids'];
        $primaryOltPortId = $oltPortIds[0] ?? null;
        $pathKeys = $primaryOltPortId
            ? $this->reconstructPathKeys($search['prev'], $startKey, $this->nodeKey('OLT_PORT', $primaryOltPortId))
            : [$startKey];

        $splitHierarchy = $this->splitHierarchyFromPath($pathKeys, $graph['edge_meta']);
        $rootFiberId = $this->rootFiberIdFromPath($pathKeys);
        $rootFiber = $rootFiberId ? $this->fiberSummary($rootFiberId) : null;

        $directParentEdges = array_values(array_filter(
            $graph['split_edges'],
            fn(array $edge) => (int) ($edge['output_fiber_id'] ?? 0) === $fiberId,
        ));
        $directParentIds = array_values(array_unique(array_map(
            fn(array $edge) => (int) ($edge['input_fiber_id'] ?? 0),
            array_filter($directParentEdges, fn(array $edge) => (int) ($edge['input_fiber_id'] ?? 0) > 0),
        )));

        $warnings = [];
        if (count($oltPortIds) > 1) {
            $warnings[] = 'Multiple upstream OLT ports were found for this fiber.';
        }
        if (!$oltPortIds) {
            $warnings[] = 'No upstream OLT port found for this fiber.';
        }
        if (count($directParentIds) > 1) {
            $warnings[] = 'Multiple direct split parents were found for this fiber.';
        }

        $immediateParent = null;
        if (count($directParentIds) === 1) {
            $immediateParent = $this->fiberSummary($directParentIds[0]);
        } elseif (!empty($splitHierarchy)) {
            $immediateParent = $splitHierarchy[0]['input_fiber'] ?? null;
        }

        $oltSummaries = $this->oltPortSummaries($oltPortIds);
        $primaryOlt = $primaryOltPortId ? ($oltSummaries[$primaryOltPortId] ?? null) : null;
        $downstreamTree = $this->buildDownstreamSplitTree(
            $fiberId,
            $graph['children_by_input'],
            $maxDepth,
        );

        return [
            'fiber' => $fiber,
            'immediate_split_parent' => $immediateParent,
            'split_hierarchy' => $splitHierarchy,
            'split_depth' => count($splitHierarchy),
            'root_fiber' => $rootFiber,
            'upstream_olt_ports' => array_values(array_map(
                fn(int $id) => $oltSummaries[$id] ?? ['id' => $id],
                $oltPortIds,
            )),
            'primary_olt_port' => $primaryOlt,
            'primary_upstream_path' => [
                'nodes' => $this->pathNodeSummaries($pathKeys),
                'edges' => $this->pathEdgeSummaries($pathKeys, $graph['edge_meta']),
            ],
            'downstream_split_tree' => $downstreamTree,
            'warnings' => $warnings,
        ];
    }

    private function buildGraph(): array
    {
        if ($this->graphCache !== null) {
            return $this->graphCache;
        }

        $adj = [];
        $edgeMeta = [];

        $connections = DB::table('connections')
            ->select('a_type', 'a_id', 'b_type', 'b_id')
            ->get();
        foreach ($connections as $connection) {
            $aType = strtoupper((string) $connection->a_type);
            $aId = (int) $connection->a_id;
            $bType = strtoupper((string) $connection->b_type);
            $bId = (int) $connection->b_id;
            $this->addUndirectedEdge($adj, $edgeMeta, $aType, $aId, $bType, $bId, 'connection');
        }

        if (Schema::hasTable('patch_events')) {
            $patches = DB::table('patch_events')
                ->select('from_type', 'from_id', 'to_type', 'to_id')
                ->get();
            foreach ($patches as $patch) {
                $fromType = strtoupper((string) $patch->from_type);
                $fromId = (int) $patch->from_id;
                $toType = strtoupper((string) $patch->to_type);
                $toId = (int) $patch->to_id;
                $this->addUndirectedEdge($adj, $edgeMeta, $fromType, $fromId, $toType, $toId, 'patch');
            }
        }

        if (Schema::hasTable('splice_events')) {
            $splices = DB::table('splice_events')
                ->select('fiber_a_id', 'fiber_b_id')
                ->get();
            foreach ($splices as $splice) {
                $fiberA = (int) $splice->fiber_a_id;
                $fiberB = (int) $splice->fiber_b_id;
                $this->addUndirectedEdge($adj, $edgeMeta, 'FIBER', $fiberA, 'FIBER', $fiberB, 'splice');
            }
        }

        $splitterPortLinks = DB::table('splitter_ports as output_ports')
            ->join('splitter_ports as input_ports', function ($join) {
                $join->on('input_ports.splitter_id', '=', 'output_ports.splitter_id')
                    ->where('input_ports.port_no', 0);
            })
            ->where('output_ports.port_no', '>', 0)
            ->select(
                'output_ports.id as output_port_id',
                'input_ports.id as input_port_id',
                'output_ports.splitter_id as splitter_id',
            )
            ->get();
        foreach ($splitterPortLinks as $link) {
            $this->addDirectedEdge(
                $adj,
                $edgeMeta,
                'SPLITTER_PORT',
                (int) $link->output_port_id,
                'SPLITTER_PORT',
                (int) $link->input_port_id,
                'splitter_internal',
                ['splitter_id' => (int) $link->splitter_id],
            );
        }

        $splitEdges = $this->splitEdges();
        foreach ($splitEdges as $edge) {
            $outputFiberId = (int) ($edge['output_fiber_id'] ?? 0);
            $inputFiberId = (int) ($edge['input_fiber_id'] ?? 0);
            if ($outputFiberId <= 0 || $inputFiberId <= 0) {
                continue;
            }
            $this->addDirectedEdge(
                $adj,
                $edgeMeta,
                'FIBER',
                $outputFiberId,
                'FIBER',
                $inputFiberId,
                'split',
                [
                    'splitter_id' => (int) ($edge['splitter_id'] ?? 0),
                    'input_port_id' => (int) ($edge['input_port_id'] ?? 0),
                    'output_port_id' => (int) ($edge['output_port_id'] ?? 0),
                    'source' => (string) ($edge['source'] ?? ''),
                ],
            );
        }

        $childrenByInput = [];
        foreach ($splitEdges as $edge) {
            $inputFiberId = (int) ($edge['input_fiber_id'] ?? 0);
            $outputFiberId = (int) ($edge['output_fiber_id'] ?? 0);
            if ($inputFiberId <= 0 || $outputFiberId <= 0) {
                continue;
            }
            if (!isset($childrenByInput[$inputFiberId])) {
                $childrenByInput[$inputFiberId] = [];
            }
            $childrenByInput[$inputFiberId][] = $edge;
        }

        $normalizedAdj = [];
        foreach ($adj as $fromKey => $targets) {
            $normalizedAdj[$fromKey] = array_keys($targets);
        }

        $this->graphCache = [
            'adj' => $normalizedAdj,
            'edge_meta' => $edgeMeta,
            'split_edges' => $splitEdges,
            'children_by_input' => $childrenByInput,
        ];

        return $this->graphCache;
    }

    private function splitEdges(): array
    {
        $edges = [];
        $seen = [];

        if (Schema::hasTable('splitter_mappings')) {
            $rows = DB::table('splitter_mappings')
                ->whereNotNull('input_fiber_id')
                ->whereNotNull('output_fiber_id')
                ->select(
                    'splitter_id',
                    'input_port_id',
                    'output_port_id',
                    'input_fiber_id',
                    'output_fiber_id',
                )
                ->get();
            foreach ($rows as $row) {
                $edge = [
                    'splitter_id' => (int) $row->splitter_id,
                    'input_port_id' => (int) $row->input_port_id,
                    'output_port_id' => (int) $row->output_port_id,
                    'input_fiber_id' => (int) $row->input_fiber_id,
                    'output_fiber_id' => (int) $row->output_fiber_id,
                    'source' => 'splitter_mappings',
                ];
                if ($edge['input_fiber_id'] <= 0 || $edge['output_fiber_id'] <= 0) {
                    continue;
                }
                $key = $edge['splitter_id']
                    . ':'
                    . $edge['input_port_id']
                    . ':'
                    . $edge['output_port_id']
                    . ':'
                    . $edge['input_fiber_id']
                    . ':'
                    . $edge['output_fiber_id'];
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $edges[] = $edge;
            }
        }

        $fallbackEdges = $this->splitEdgesFromLiveConnections();
        foreach ($fallbackEdges as $edge) {
            $key = $edge['splitter_id']
                . ':'
                . $edge['input_port_id']
                . ':'
                . $edge['output_port_id']
                . ':'
                . $edge['input_fiber_id']
                . ':'
                . $edge['output_fiber_id'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $edges[] = $edge;
        }

        return $edges;
    }

    private function splitEdgesFromLiveConnections(): array
    {
        if (!Schema::hasTable('splitter_ports')) {
            return [];
        }

        $ports = DB::table('splitter_ports')
            ->select('id', 'splitter_id', 'port_no')
            ->get();
        if ($ports->isEmpty()) {
            return [];
        }

        $portsBySplitter = [];
        foreach ($ports as $port) {
            $splitterId = (int) $port->splitter_id;
            if ($splitterId <= 0) {
                continue;
            }
            if (!isset($portsBySplitter[$splitterId])) {
                $portsBySplitter[$splitterId] = [];
            }
            $portsBySplitter[$splitterId][] = [
                'id' => (int) $port->id,
                'port_no' => (int) $port->port_no,
            ];
        }

        $connections = DB::table('connections')
            ->where(function ($query) {
                $query->where('a_type', 'SPLITTER_PORT')
                    ->where('b_type', 'FIBER');
            })
            ->orWhere(function ($query) {
                $query->where('b_type', 'SPLITTER_PORT')
                    ->where('a_type', 'FIBER');
            })
            ->get(['a_type', 'a_id', 'b_type', 'b_id']);

        $fiberByPort = [];
        foreach ($connections as $connection) {
            $portId = null;
            $fiberId = null;
            if (
                strtoupper((string) $connection->a_type) === 'SPLITTER_PORT' &&
                strtoupper((string) $connection->b_type) === 'FIBER'
            ) {
                $portId = (int) $connection->a_id;
                $fiberId = (int) $connection->b_id;
            } elseif (
                strtoupper((string) $connection->b_type) === 'SPLITTER_PORT' &&
                strtoupper((string) $connection->a_type) === 'FIBER'
            ) {
                $portId = (int) $connection->b_id;
                $fiberId = (int) $connection->a_id;
            }
            if (!$portId || !$fiberId) {
                continue;
            }
            if (!isset($fiberByPort[$portId])) {
                $fiberByPort[$portId] = $fiberId;
            }
        }

        $edges = [];
        foreach ($portsBySplitter as $splitterId => $splitterPorts) {
            $inputPortId = null;
            $outputPorts = [];
            foreach ($splitterPorts as $port) {
                if ((int) $port['port_no'] === 0) {
                    $inputPortId = (int) $port['id'];
                    continue;
                }
                if ((int) $port['port_no'] > 0) {
                    $outputPorts[] = (int) $port['id'];
                }
            }
            if (!$inputPortId) {
                continue;
            }
            $inputFiberId = (int) ($fiberByPort[$inputPortId] ?? 0);
            if ($inputFiberId <= 0) {
                continue;
            }

            foreach ($outputPorts as $outputPortId) {
                $outputFiberId = (int) ($fiberByPort[$outputPortId] ?? 0);
                if ($outputFiberId <= 0) {
                    continue;
                }
                $edges[] = [
                    'splitter_id' => (int) $splitterId,
                    'input_port_id' => (int) $inputPortId,
                    'output_port_id' => (int) $outputPortId,
                    'input_fiber_id' => $inputFiberId,
                    'output_fiber_id' => $outputFiberId,
                    'source' => 'connections',
                ];
            }
        }

        return $edges;
    }

    private function upstreamSearch(string $startKey, array $adj): array
    {
        $queue = new \SplQueue();
        $queue->enqueue($startKey);

        $visited = [$startKey => true];
        $prev = [$startKey => null];
        $dist = [$startKey => 0];
        $oltSet = [];

        while (!$queue->isEmpty()) {
            $current = (string) $queue->dequeue();
            [$type, $id] = $this->parseNodeKey($current);
            if ($type === 'OLT_PORT' && $id > 0) {
                $oltSet[$id] = true;
                continue;
            }

            foreach (($adj[$current] ?? []) as $nextKey) {
                if (isset($visited[$nextKey])) {
                    continue;
                }
                $visited[$nextKey] = true;
                $prev[$nextKey] = $current;
                $dist[$nextKey] = ((int) ($dist[$current] ?? 0)) + 1;
                $queue->enqueue($nextKey);
            }
        }

        $oltPortIds = array_keys($oltSet);
        sort($oltPortIds, SORT_NUMERIC);

        return [
            'prev' => $prev,
            'dist' => $dist,
            'olt_port_ids' => $oltPortIds,
        ];
    }

    private function reconstructPathKeys(array $prev, string $startKey, string $endKey): array
    {
        if (!isset($prev[$endKey]) && $startKey !== $endKey) {
            return [$startKey];
        }

        $path = [];
        $cursor = $endKey;
        while ($cursor !== null) {
            $path[] = $cursor;
            $cursor = $prev[$cursor] ?? null;
        }
        $path = array_reverse($path);
        if (!$path || $path[0] !== $startKey) {
            return [$startKey];
        }

        return $path;
    }

    private function splitHierarchyFromPath(array $pathKeys, array $edgeMeta): array
    {
        $hierarchy = [];
        $level = 1;
        for ($i = 0; $i < count($pathKeys) - 1; $i++) {
            $fromKey = (string) $pathKeys[$i];
            $toKey = (string) $pathKeys[$i + 1];
            [$fromType, $fromId] = $this->parseNodeKey($fromKey);
            [$toType, $toId] = $this->parseNodeKey($toKey);
            if ($fromType !== 'FIBER' || $toType !== 'FIBER') {
                continue;
            }

            $meta = $edgeMeta[$fromKey . '|' . $toKey] ?? null;
            if (!is_array($meta) || ($meta['kind'] ?? '') !== 'split') {
                continue;
            }

            $hierarchy[] = [
                'level' => $level,
                'output_fiber' => $this->fiberSummary($fromId),
                'input_fiber' => $this->fiberSummary($toId),
                'splitter_id' => $meta['splitter_id'] ?: null,
                'input_port_id' => $meta['input_port_id'] ?: null,
                'output_port_id' => $meta['output_port_id'] ?: null,
                'source' => $meta['source'] ?: null,
            ];
            $level++;
        }

        return $hierarchy;
    }

    private function rootFiberIdFromPath(array $pathKeys): ?int
    {
        for ($i = count($pathKeys) - 1; $i >= 0; $i--) {
            [$type, $id] = $this->parseNodeKey((string) $pathKeys[$i]);
            if ($type === 'FIBER' && $id > 0) {
                return $id;
            }
        }

        return null;
    }

    private function pathNodeSummaries(array $pathKeys): array
    {
        $summaries = [];
        foreach ($pathKeys as $key) {
            [$type, $id] = $this->parseNodeKey((string) $key);
            $summary = [
                'type' => $type,
                'id' => $id,
            ];
            if ($type === 'FIBER') {
                $summary['fiber'] = $this->fiberSummary($id);
            } elseif ($type === 'OLT_PORT') {
                $summary['olt_port'] = $this->oltPortSummaries([$id])[$id] ?? ['id' => $id];
            }
            $summaries[] = $summary;
        }

        return $summaries;
    }

    private function pathEdgeSummaries(array $pathKeys, array $edgeMeta): array
    {
        $edges = [];
        for ($i = 0; $i < count($pathKeys) - 1; $i++) {
            $fromKey = (string) $pathKeys[$i];
            $toKey = (string) $pathKeys[$i + 1];
            $meta = $edgeMeta[$fromKey . '|' . $toKey] ?? [];
            [$fromType, $fromId] = $this->parseNodeKey($fromKey);
            [$toType, $toId] = $this->parseNodeKey($toKey);
            $edges[] = [
                'from' => ['type' => $fromType, 'id' => $fromId],
                'to' => ['type' => $toType, 'id' => $toId],
                'kind' => $meta['kind'] ?? 'unknown',
                'splitter_id' => $meta['splitter_id'] ?? null,
                'input_port_id' => $meta['input_port_id'] ?? null,
                'output_port_id' => $meta['output_port_id'] ?? null,
                'source' => $meta['source'] ?? null,
            ];
        }

        return $edges;
    }

    private function buildDownstreamSplitTree(int $fiberId, array $childrenByInput, int $maxDepth): ?array
    {
        if ($fiberId <= 0) {
            return null;
        }

        $seen = [];
        return $this->buildDownstreamNode($fiberId, $childrenByInput, $maxDepth, 0, $seen);
    }

    private function buildDownstreamNode(
        int $fiberId,
        array $childrenByInput,
        int $maxDepth,
        int $depth,
        array &$seen
    ): array {
        $node = [
            'fiber' => $this->fiberSummary($fiberId),
            'children' => [],
        ];

        if ($depth >= $maxDepth) {
            $node['truncated'] = true;
            return $node;
        }

        if (isset($seen[$fiberId])) {
            $node['cycle'] = true;
            return $node;
        }
        $seen[$fiberId] = true;

        $edges = $childrenByInput[$fiberId] ?? [];
        foreach ($edges as $edge) {
            $childId = (int) ($edge['output_fiber_id'] ?? 0);
            if ($childId <= 0) {
                continue;
            }
            $childNode = $this->buildDownstreamNode(
                $childId,
                $childrenByInput,
                $maxDepth,
                $depth + 1,
                $seen,
            );
            $childNode['via_splitter'] = [
                'splitter_id' => (int) ($edge['splitter_id'] ?? 0) ?: null,
                'input_port_id' => (int) ($edge['input_port_id'] ?? 0) ?: null,
                'output_port_id' => (int) ($edge['output_port_id'] ?? 0) ?: null,
                'source' => (string) ($edge['source'] ?? '') ?: null,
            ];
            $node['children'][] = $childNode;
        }

        unset($seen[$fiberId]);
        return $node;
    }

    private function fiberSummary(int $fiberId): ?array
    {
        if ($fiberId <= 0) {
            return null;
        }

        if (array_key_exists($fiberId, $this->fiberCache)) {
            return $this->fiberCache[$fiberId];
        }

        $row = DB::table('fibers')
            ->leftJoin('cables', 'cables.id', '=', 'fibers.cable_id')
            ->leftJoin('tubes', 'tubes.id', '=', 'fibers.tube_id')
            ->where('fibers.id', $fiberId)
            ->select(
                'fibers.id',
                'fibers.cable_id',
                'fibers.fiber_no',
                'fibers.color',
                'fibers.status',
                'cables.name as cable_name',
                'tubes.tube_no',
                'tubes.color as tube_color',
            )
            ->first();

        if (!$row) {
            $this->fiberCache[$fiberId] = null;
            return null;
        }

        $tubeNo = $row->tube_no !== null ? (int) $row->tube_no : null;
        $fiberNo = $row->fiber_no !== null ? (int) $row->fiber_no : null;
        $cableName = trim((string) ($row->cable_name ?? ''));
        if ($cableName === '') {
            $cableName = 'Cable-' . ((int) $row->cable_id);
        }
        $label = $cableName
            . ' / Tube '
            . ($tubeNo !== null ? $tubeNo : '-')
            . ' / Core '
            . ($fiberNo !== null ? $fiberNo : '-');

        $summary = [
            'id' => (int) $row->id,
            'cable_id' => (int) $row->cable_id,
            'cable_name' => $cableName,
            'tube_no' => $tubeNo,
            'tube_color' => $row->tube_color,
            'fiber_no' => $fiberNo,
            'color' => $row->color,
            'status' => $row->status,
            'label' => $label,
        ];

        $this->fiberCache[$fiberId] = $summary;
        return $summary;
    }

    private function oltPortSummaries(array $oltPortIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map(fn($id) => (int) $id, $oltPortIds),
            fn($id) => $id > 0,
        )));
        if (!$ids) {
            return [];
        }

        $missingIds = array_values(array_filter(
            $ids,
            fn($id) => !array_key_exists($id, $this->oltPortCache),
        ));
        if ($missingIds) {
            $rows = DB::table('olt_ports')
                ->join('olt_boards', 'olt_boards.id', '=', 'olt_ports.olt_board_id')
                ->join('olts', 'olts.id', '=', 'olt_boards.olt_id')
                ->whereIn('olt_ports.id', $missingIds)
                ->select(
                    'olt_ports.id',
                    'olt_ports.olt_board_id',
                    'olt_ports.port_number',
                    'olt_boards.slot_number',
                    'olts.id as olt_id',
                    'olts.name as olt_name',
                )
                ->get();

            foreach ($rows as $row) {
                $this->oltPortCache[(int) $row->id] = [
                    'id' => (int) $row->id,
                    'olt_id' => (int) $row->olt_id,
                    'olt_name' => $row->olt_name,
                    'board_id' => (int) $row->olt_board_id,
                    'board_slot' => (int) $row->slot_number,
                    'port_number' => (int) $row->port_number,
                    'label' => ($row->olt_name ?: 'OLT')
                        . ' S'
                        . ((int) ($row->slot_number ?? 0))
                        . ' P'
                        . ((int) ($row->port_number ?? 0)),
                ];
            }

            foreach ($missingIds as $id) {
                if (!array_key_exists($id, $this->oltPortCache)) {
                    $this->oltPortCache[$id] = null;
                }
            }
        }

        $result = [];
        foreach ($ids as $id) {
            if (isset($this->oltPortCache[$id]) && is_array($this->oltPortCache[$id])) {
                $result[$id] = $this->oltPortCache[$id];
            }
        }

        return $result;
    }

    private function addUndirectedEdge(
        array &$adj,
        array &$edgeMeta,
        string $aType,
        int $aId,
        string $bType,
        int $bId,
        string $kind,
        array $context = []
    ): void {
        $this->addDirectedEdge($adj, $edgeMeta, $aType, $aId, $bType, $bId, $kind, $context);
        $this->addDirectedEdge($adj, $edgeMeta, $bType, $bId, $aType, $aId, $kind, $context);
    }

    private function addDirectedEdge(
        array &$adj,
        array &$edgeMeta,
        string $fromType,
        int $fromId,
        string $toType,
        int $toId,
        string $kind,
        array $context = []
    ): void {
        if ($fromId <= 0 || $toId <= 0) {
            return;
        }

        $fromType = strtoupper($fromType);
        $toType = strtoupper($toType);
        $fromKey = $this->nodeKey($fromType, $fromId);
        $toKey = $this->nodeKey($toType, $toId);
        if (!isset($adj[$fromKey])) {
            $adj[$fromKey] = [];
        }
        $adj[$fromKey][$toKey] = true;

        $metaKey = $fromKey . '|' . $toKey;
        $current = $edgeMeta[$metaKey] ?? null;
        if ($current && $this->edgePriority((string) ($current['kind'] ?? '')) > $this->edgePriority($kind)) {
            return;
        }

        $edgeMeta[$metaKey] = array_merge(['kind' => $kind], $context);
    }

    private function edgePriority(string $kind): int
    {
        return match (strtolower($kind)) {
            'split' => 100,
            'splice' => 90,
            'patch' => 80,
            'connection' => 70,
            'splitter_internal' => 60,
            default => 10,
        };
    }

    private function parseNodeKey(string $key): array
    {
        [$type, $idRaw] = array_pad(explode(':', $key, 2), 2, null);
        return [strtoupper((string) $type), (int) $idRaw];
    }

    private function nodeKey(string $type, int $id): string
    {
        return strtoupper($type) . ':' . $id;
    }
}
