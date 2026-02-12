<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TraceService
{
    private const FLOW_BOTH = 'both';
    private const FLOW_DOWNSTREAM = 'downstream';
    private const FLOW_UPSTREAM = 'upstream';

    private const CACHE_TTL_SECONDS = 30;

    public function trace(string $startType, int $startId, string $direction, string $mode): array
    {
        $startType = strtoupper(trim($startType));
        $direction = strtolower(trim($direction ?: self::FLOW_DOWNSTREAM));
        $mode = strtolower(trim($mode ?: 'single'));

        if (!in_array($direction, [self::FLOW_DOWNSTREAM, self::FLOW_UPSTREAM], true)) {
            throw ValidationException::withMessages([
                'direction' => 'direction must be downstream or upstream',
            ]);
        }
        if (!in_array($mode, ['single', 'allbranches'], true)) {
            throw ValidationException::withMessages([
                'mode' => 'mode must be single or allBranches',
            ]);
        }

        $cacheKey = sprintf('trace_result:%s:%d:%s:%s', $startType, $startId, $direction, $mode);
        return Cache::remember($cacheKey, now()->addSeconds(self::CACHE_TTL_SECONDS), function () use ($startType, $startId, $direction, $mode) {
            $graph = $this->graph();
            $startKey = $this->nodeKey($startType, $startId);

            if (!isset($graph['nodes'][$startKey])) {
                throw ValidationException::withMessages([
                    'startId' => 'Start node not found',
                ]);
            }

            if ($mode === 'single') {
                return $this->traceSingle($graph, $startKey, $direction);
            }

            return $this->traceAllBranches($graph, $startKey, $direction);
        });
    }

    public function pathBetween(
        string $startType,
        int $startId,
        string $endType,
        int $endId,
        array $allowedTypes = []
    ): array {
        $startKey = $this->nodeKey(strtoupper($startType), $startId);
        $endKey = $this->nodeKey(strtoupper($endType), $endId);
        $graph = $this->graph();

        if (!isset($graph['nodes'][$startKey]) || !isset($graph['nodes'][$endKey])) {
            return [
                'path' => [],
                'found' => false,
            ];
        }

        $queue = new \SplQueue();
        $queue->enqueue($startKey);
        $visited = [$startKey => true];
        $prev = [$startKey => null];

        while (!$queue->isEmpty()) {
            $current = $queue->dequeue();
            if ($current === $endKey) {
                break;
            }
            foreach ($graph['adj'][$current] ?? [] as $edgeLink) {
                $neighbor = $edgeLink['neighbor'];
                if (isset($visited[$neighbor])) {
                    continue;
                }
                $visited[$neighbor] = true;
                $prev[$neighbor] = $current;
                $queue->enqueue($neighbor);
            }
        }

        if (!isset($visited[$endKey])) {
            return [
                'path' => [],
                'found' => false,
            ];
        }

        $keys = [];
        $nodeKey = $endKey;
        while ($nodeKey !== null) {
            $keys[] = $nodeKey;
            $nodeKey = $prev[$nodeKey] ?? null;
        }
        $keys = array_reverse($keys);

        $allowed = array_map('strtoupper', $allowedTypes);
        $allowedSet = $allowed ? array_fill_keys($allowed, true) : [];
        $path = [];
        $lastKey = null;
        foreach ($keys as $key) {
            $node = $graph['nodes'][$key] ?? null;
            if (!$node) {
                continue;
            }
            $type = $node['type'] ?? '';
            if ($allowedSet && !isset($allowedSet[$type])) {
                continue;
            }
            if ($lastKey === $key) {
                continue;
            }
            $lastKey = $key;
            $path[] = [
                'type' => $type,
                'id' => (int) ($node['meta']['id'] ?? $this->parseNodeId($key)),
                'label' => $node['label'] ?? ($type . ' #' . $this->parseNodeId($key)),
            ];
        }

        return [
            'path' => $path,
            'found' => true,
        ];
    }

    public function nearestNodeOfTypes(string $startType, int $startId, array $typePriority): ?string
    {
        $startKey = $this->nodeKey(strtoupper($startType), $startId);
        $graph = $this->graph();
        if (!isset($graph['nodes'][$startKey])) {
            return null;
        }

        $priority = array_map('strtoupper', $typePriority);
        $prioritySet = array_fill_keys($priority, true);

        $queue = new \SplQueue();
        $queue->enqueue($startKey);
        $visited = [$startKey => true];
        $depth = [$startKey => 0];
        $foundByType = [];
        $currentDepth = 0;

        while (!$queue->isEmpty()) {
            $current = $queue->dequeue();
            $node = $graph['nodes'][$current] ?? null;
            if (!$node) {
                continue;
            }
            $nodeDepth = $depth[$current] ?? 0;
            if ($nodeDepth > $currentDepth) {
                foreach ($priority as $type) {
                    if (!empty($foundByType[$type])) {
                        return $foundByType[$type];
                    }
                }
                $currentDepth = $nodeDepth;
            }

            $type = $node['type'] ?? '';
            if (isset($prioritySet[$type]) && !isset($foundByType[$type])) {
                $foundByType[$type] = $current;
            }

            foreach ($graph['adj'][$current] ?? [] as $edgeLink) {
                $neighbor = $edgeLink['neighbor'];
                if (isset($visited[$neighbor])) {
                    continue;
                }
                $visited[$neighbor] = true;
                $depth[$neighbor] = $nodeDepth + 1;
                $queue->enqueue($neighbor);
            }
        }

        foreach ($priority as $type) {
            if (!empty($foundByType[$type])) {
                return $foundByType[$type];
            }
        }

        return null;
    }

    private function traceSingle(array $graph, string $startKey, string $direction): array
    {
        $nodes = $graph['nodes'];
        $edges = $graph['edges'];
        $adj = $graph['adj'];

        $pathNodes = [$startKey];
        $pathEdges = [];
        $warnings = [];
        $visited = [$startKey => true];

        $current = $startKey;
        $safety = 0;

        while ($safety < 2000) {
            $safety++;
            if ($this->isTerminalNode($nodes[$current]['type'], $direction)) {
                break;
            }

            $nextOptions = $this->neighborsForDirection($current, $adj, $edges, $direction, $visited);
            if (!$nextOptions) {
                $warnings[] = [
                    'code' => 'broken',
                    'message' => 'Trace stopped: no further connections found.',
                    'node' => $nodes[$current],
                ];
                break;
            }

            if (count($nextOptions) > 1) {
                $warnings[] = [
                    'code' => 'branch',
                    'message' => 'Multiple continuation paths found. Continuing with default branch ordering.',
                    'node' => $nodes[$current],
                    'candidates' => array_map(function ($item) use ($nodes) {
                        return [
                            'edge_id' => $item['edge_id'],
                            'node' => $nodes[$item['neighbor']],
                        ];
                    }, $nextOptions),
                ];
            }

            $choice = $nextOptions[0];
            $pathEdges[] = $choice['edge_id'];
            $current = $choice['neighbor'];
            $pathNodes[] = $current;
            $visited[$current] = true;
        }

        $resultEdges = [];
        $steps = [];
        foreach ($pathEdges as $edgeId) {
            if (!isset($edges[$edgeId])) {
                continue;
            }
            $edge = $edges[$edgeId];
            $resultEdges[] = $edge;
            $steps[] = $this->edgeToStep($edge, $nodes);
        }

        return [
            'nodes' => array_values(array_intersect_key($nodes, array_flip($pathNodes))),
            'edges' => $resultEdges,
            'steps' => $steps,
            'warnings' => $warnings,
        ];
    }

    private function traceAllBranches(array $graph, string $startKey, string $direction): array
    {
        $nodes = $graph['nodes'];
        $edges = $graph['edges'];
        $adj = $graph['adj'];

        $queue = new \SplQueue();
        $queue->enqueue($startKey);
        $visited = [$startKey => true];
        $edgeVisited = [];
        $steps = [];
        $warnings = [];
        $branchCounter = 0;

        while (!$queue->isEmpty()) {
            $current = $queue->dequeue();
            $options = $this->neighborsForDirection($current, $adj, $edges, $direction, []);
            if (!$options) {
                if ($current !== $startKey) {
                    $warnings[] = [
                        'code' => 'broken',
                        'message' => 'Trace stopped: no further connections found.',
                        'node' => $nodes[$current],
                    ];
                }
                continue;
            }

            if (count($options) > 1) {
                $branchCounter++;
            }

            foreach ($options as $option) {
                $edgeId = $option['edge_id'];
                if (isset($edgeVisited[$edgeId])) {
                    continue;
                }
                $edgeVisited[$edgeId] = true;
                $steps[] = $this->edgeToStep($edges[$edgeId], $nodes, $branchCounter ?: null);

                $neighbor = $option['neighbor'];
                if (!isset($visited[$neighbor])) {
                    $visited[$neighbor] = true;
                    $queue->enqueue($neighbor);
                }
            }
        }

        $resultEdges = array_values(array_intersect_key($edges, $edgeVisited));
        $resultNodes = array_values(array_intersect_key($nodes, $visited));

        return [
            'nodes' => $resultNodes,
            'edges' => $resultEdges,
            'steps' => $steps,
            'warnings' => $warnings,
        ];
    }

    private function neighborsForDirection(
        string $nodeKey,
        array $adj,
        array $edges,
        string $direction,
        array $visited
    ): array {
        $options = [];
        foreach ($adj[$nodeKey] ?? [] as $edgeLink) {
            $edge = $edges[$edgeLink['edge_id']] ?? null;
            if (!$edge) {
                continue;
            }
            $neighbor = $edgeLink['neighbor'];
            if ($visited && isset($visited[$neighbor])) {
                continue;
            }
            if (!$this->edgeAllowsDirection($edge, $direction, $nodeKey, $neighbor)) {
                continue;
            }
            $options[] = [
                'edge_id' => $edgeLink['edge_id'],
                'neighbor' => $neighbor,
            ];
        }

        // Prefer continuity/signal edges over containment edges when both exist.
        // This avoids false "branch" stops at device ports (e.g., OLT/ODF/ONU ports).
        if (count($options) > 1) {
            $nonDeviceOptions = array_values(array_filter($options, function ($option) use ($edges) {
                $edge = $edges[$option['edge_id']] ?? null;
                return ($edge['kind'] ?? null) !== 'device_port';
            }));
            if ($nonDeviceOptions) {
                $options = $nonDeviceOptions;
            }
        }

        return $this->sortOptions($options, $edges);
    }

    private function sortOptions(array $options, array $edges): array
    {
        $priority = [
            'patch' => 1,
            'connection' => 2,
            'splice' => 3,
            'split' => 4,
            'fiber_cable' => 5,
            'box_port_fiber' => 5,
            'terminal_port_fiber' => 5,
            'cable_segment' => 6,
            'segment_endpoint' => 7,
            'device_port' => 99,
        ];

        usort($options, function ($a, $b) use ($edges, $priority) {
            $edgeA = $edges[$a['edge_id']] ?? null;
            $edgeB = $edges[$b['edge_id']] ?? null;
            $kindA = strtolower((string) ($edgeA['kind'] ?? ''));
            $kindB = strtolower((string) ($edgeB['kind'] ?? ''));
            $orderA = $priority[$kindA] ?? 50;
            $orderB = $priority[$kindB] ?? 50;
            if ($orderA !== $orderB) {
                return $orderA <=> $orderB;
            }
            $labelA = $edgeA['label'] ?? '';
            $labelB = $edgeB['label'] ?? '';
            return strcmp($labelA, $labelB);
        });

        return $options;
    }

    private function edgeAllowsDirection(array $edge, string $direction, string $fromKey, string $toKey): bool
    {
        if ($edge['flow'] === self::FLOW_BOTH) {
            return true;
        }
        if ($edge['flow'] === $direction) {
            return $edge['source'] === $fromKey && $edge['target'] === $toKey;
        }
        return false;
    }

    private function edgeToStep(array $edge, array $nodes, ?int $branchId = null): array
    {
        return [
            'id' => $edge['id'],
            'kind' => $edge['kind'],
            'label' => $edge['label'],
            'from' => $nodes[$edge['source']] ?? null,
            'to' => $nodes[$edge['target']] ?? null,
            'meta' => $edge['meta'],
            'branch' => $branchId,
        ];
    }

    private function isTerminalNode(string $type, string $direction): bool
    {
        if ($direction === self::FLOW_UPSTREAM) {
            return in_array($type, ['OLT_PORT', 'OLT'], true);
        }

        return in_array($type, ['BUILDING', 'ONU'], true);
    }

    private function graph(): array
    {
        return Cache::remember('trace_graph:v2', now()->addSeconds(self::CACHE_TTL_SECONDS), function () {
            return $this->buildGraph();
        });
    }

    private function buildGraph(): array
    {
        $nodes = [];
        $edges = [];
        $adj = [];
        $edgeCounter = 0;
        $edgeKeys = [];

        $addNode = function (string $type, int $id, string $label, array $meta = []) use (&$nodes) {
            $key = $this->nodeKey($type, $id);
            if (!isset($nodes[$key])) {
                $nodes[$key] = [
                    'id' => $key,
                    'type' => $type,
                    'label' => $label,
                    'meta' => $meta,
                ];
            } else {
                $nodes[$key]['meta'] = array_merge($nodes[$key]['meta'], $meta);
            }
            return $key;
        };

        $addEdge = function (
            string $source,
            string $target,
            string $kind,
            array $meta = [],
            string $flow = self::FLOW_BOTH
        ) use (&$edges, &$adj, &$edgeCounter, &$edgeKeys) {
            $key = $kind . '|' . $source . '|' . $target . '|' . ($meta['id'] ?? '');
            if (isset($edgeKeys[$key])) {
                return $edgeKeys[$key];
            }
            $edgeCounter++;
            $edgeId = 'edge-' . $edgeCounter;
            $edge = [
                'id' => $edgeId,
                'source' => $source,
                'target' => $target,
                'kind' => $kind,
                'label' => $meta['label'] ?? $kind,
                'meta' => $meta,
                'flow' => $flow,
            ];
            $edges[$edgeId] = $edge;
            $edgeKeys[$key] = $edgeId;

            $adj[$source][] = ['edge_id' => $edgeId, 'neighbor' => $target];
            $adj[$target][] = ['edge_id' => $edgeId, 'neighbor' => $source];

            return $edgeId;
        };

        $sites = DB::table('sites')->select('id', 'name', 'type')->get();
        foreach ($sites as $site) {
            $label = 'Site: ' . ($site->name ?: ('Site-' . $site->id));
            if (!empty($site->type) && strtoupper($site->type) !== 'SITE') {
                $label = strtoupper($site->type) . ': ' . ($site->name ?: ('Site-' . $site->id));
            }
            $addNode('SITE', (int)$site->id, $label, [
                'site_name' => $site->name,
                'site_type' => $site->type,
            ]);
        }

        $buildings = DB::table('buildings')->select('id', 'name')->get();
        foreach ($buildings as $building) {
            $addNode('BUILDING', (int)$building->id, 'Building: ' . ($building->name ?: ('Building-' . $building->id)), [
                'building_name' => $building->name,
            ]);
        }

        $manholes = DB::table('manholes')->select('id', 'name')->get();
        foreach ($manholes as $manhole) {
            $addNode('MANHOLE', (int)$manhole->id, 'Manhole: ' . ($manhole->name ?: ('MH-' . $manhole->id)), [
                'manhole_name' => $manhole->name,
            ]);
        }

        $towers = DB::table('towers')->select('id', 'name')->get();
        foreach ($towers as $tower) {
            $addNode('TOWER', (int)$tower->id, 'Tower: ' . ($tower->name ?: ('Tower-' . $tower->id)), [
                'tower_name' => $tower->name,
            ]);
        }

        $closures = DB::table('closures')
            ->select('id', 'name', 'type', 'status', 'manhole_id', 'tower_id', 'building_id')
            ->get()
            ->keyBy('id');
        foreach ($closures as $closure) {
            $prefix = $closure->type ? strtoupper($closure->type) : 'BOX';
            $name = $closure->name ?: ($prefix . '-' . $closure->id);
            $addNode('CLOSURE', (int)$closure->id, 'Box: ' . $name, [
                'closure_name' => $name,
                'closure_type' => $closure->type,
                'status' => $closure->status,
            ]);
        }

        $odfs = DB::table('odfs')->select('id', 'site_id', 'name')->get();
        foreach ($odfs as $odf) {
            $odfKey = $addNode('ODF', (int)$odf->id, 'ODF: ' . ($odf->name ?: ('ODF-' . $odf->id)), [
                'odf_name' => $odf->name,
                'site_id' => $odf->site_id,
            ]);
            if (!empty($odf->site_id)) {
                $siteKey = $this->nodeKey('SITE', (int) $odf->site_id);
                $addEdge($siteKey, $odfKey, 'device_site', [
                    'label' => 'ODF at site',
                    'site_id' => (int) $odf->site_id,
                    'odf_id' => (int) $odf->id,
                ]);
            }
        }

        $odfPorts = DB::table('odf_ports')
            ->join('odf_trays', 'odf_trays.id', '=', 'odf_ports.tray_id')
            ->join('odfs', 'odfs.id', '=', 'odf_trays.odf_id')
            ->select(
                'odf_ports.id',
                'odf_ports.port_no',
                'odf_ports.status',
                'odf_trays.tray_no',
                'odfs.id as odf_id',
                'odfs.name as odf_name'
            )
            ->get();
        foreach ($odfPorts as $port) {
            $label = 'ODF Port: ' . ($port->odf_name ?: 'ODF') . ' T' . $port->tray_no . ' P' . $port->port_no;
            $portKey = $addNode('ODF_PORT', (int)$port->id, $label, [
                'odf_id' => $port->odf_id,
                'odf_name' => $port->odf_name,
                'tray_no' => $port->tray_no,
                'port_no' => $port->port_no,
                'status' => $port->status,
            ]);
            $odfKey = $this->nodeKey('ODF', (int)$port->odf_id);
            $addEdge($odfKey, $portKey, 'device_port', [
                'label' => 'ODF Port',
                'odf_id' => $port->odf_id,
                'port_no' => $port->port_no,
            ]);
        }

        $olts = DB::table('olts')->select('id', 'site_id', 'name')->get();
        foreach ($olts as $olt) {
            $oltKey = $addNode('OLT', (int)$olt->id, 'OLT: ' . ($olt->name ?: ('OLT-' . $olt->id)), [
                'olt_name' => $olt->name,
                'site_id' => $olt->site_id,
            ]);
            if (!empty($olt->site_id)) {
                $siteKey = $this->nodeKey('SITE', (int) $olt->site_id);
                $addEdge($siteKey, $oltKey, 'device_site', [
                    'label' => 'OLT at site',
                    'site_id' => (int) $olt->site_id,
                    'olt_id' => (int) $olt->id,
                ]);
            }
        }

        $oltPorts = DB::table('olt_ports')
            ->join('olt_boards', 'olt_boards.id', '=', 'olt_ports.olt_board_id')
            ->join('olts', 'olts.id', '=', 'olt_boards.olt_id')
            ->select(
                'olt_ports.id',
                'olt_ports.port_number',
                'olt_ports.status',
                'olt_boards.slot_number',
                'olts.id as olt_id',
                'olts.name as olt_name'
            )
            ->get();
        foreach ($oltPorts as $port) {
            $label = 'OLT Port: ' . ($port->olt_name ?: 'OLT') . ' S' . ($port->slot_number ?? '?') . ' P' . $port->port_number;
            $portKey = $addNode('OLT_PORT', (int)$port->id, $label, [
                'olt_id' => $port->olt_id,
                'olt_name' => $port->olt_name,
                'slot_no' => $port->slot_number,
                'port_no' => $port->port_number,
                'status' => $port->status,
            ]);
            $oltKey = $this->nodeKey('OLT', (int)$port->olt_id);
            $addEdge($oltKey, $portKey, 'device_port', [
                'label' => 'OLT Port',
                'olt_id' => $port->olt_id,
                'port_no' => $port->port_number,
            ]);
        }

        $onus = DB::table('onus')->select('id', 'site_id', 'name')->get();
        foreach ($onus as $onu) {
            $onuKey = $addNode('ONU', (int)$onu->id, 'ONU: ' . ($onu->name ?: ('ONU-' . $onu->id)), [
                'onu_name' => $onu->name,
                'site_id' => $onu->site_id,
            ]);
            if (!empty($onu->site_id)) {
                $siteKey = $this->nodeKey('SITE', (int) $onu->site_id);
                $addEdge($siteKey, $onuKey, 'device_site', [
                    'label' => 'ONU at site',
                    'site_id' => (int) $onu->site_id,
                    'onu_id' => (int) $onu->id,
                ]);
            }
        }

        $onuPorts = DB::table('onu_ports')
            ->join('onus', 'onus.id', '=', 'onu_ports.onu_id')
            ->select(
                'onu_ports.id',
                'onu_ports.port_number',
                'onu_ports.port_role',
                'onu_ports.status',
                'onu_ports.label',
                'onus.id as onu_id',
                'onus.name as onu_name'
            )
            ->get();
        foreach ($onuPorts as $port) {
            $portRole = strtoupper((string) ($port->port_role ?: 'PON'));
            $label = 'ONU Port: ' . ($port->onu_name ?: 'ONU') . ' P' . $port->port_number;
            if ($portRole !== '') {
                $label .= ' (' . $portRole . ')';
            }
            $portKey = $addNode('ONU_PORT', (int)$port->id, $label, [
                'onu_id' => $port->onu_id,
                'onu_name' => $port->onu_name,
                'port_no' => $port->port_number,
                'port_role' => $portRole,
                'status' => $port->status,
                'label' => $port->label,
            ]);
            $onuKey = $this->nodeKey('ONU', (int)$port->onu_id);
            $addEdge($onuKey, $portKey, 'device_port', [
                'label' => 'ONU Port',
                'onu_id' => $port->onu_id,
                'port_no' => $port->port_number,
                'port_role' => $portRole,
            ]);
        }

        $cables = DB::table('cables')
            ->select('id', 'name', 'cable_type', 'status', 'a_type', 'a_id', 'b_type', 'b_id')
            ->get()
            ->keyBy('id');
        foreach ($cables as $cable) {
            $addNode('CABLE', (int)$cable->id, 'Cable: ' . ($cable->name ?: ('Cable-' . $cable->id)), [
                'cable_name' => $cable->name,
                'cable_type' => $cable->cable_type,
                'status' => $cable->status,
            ]);
        }

        $tubes = DB::table('tubes')->select('id', 'cable_id', 'tube_no', 'color')->get()->keyBy('id');
        $fibers = DB::table('fibers')
            ->select('id', 'cable_id', 'tube_id', 'fiber_no', 'color', 'status')
            ->get();
        foreach ($fibers as $fiber) {
            $tube = $tubes[$fiber->tube_id] ?? null;
            $cable = $cables[$fiber->cable_id] ?? null;
            $tubeNo = $tube?->tube_no;
            $cableName = $cable?->name ?: ('Cable-' . $fiber->cable_id);
            $label = 'Fiber ' . $fiber->fiber_no;
            if ($tubeNo) {
                $label = 'Tube ' . $tubeNo . ' / ' . $label;
            }
            $addNode('FIBER', (int)$fiber->id, $label . ' (' . $cableName . ')', [
                'fiber_no' => $fiber->fiber_no,
                'fiber_color' => $fiber->color,
                'fiber_status' => $fiber->status,
                'tube_no' => $tubeNo,
                'tube_color' => $tube?->color,
                'cable_id' => $fiber->cable_id,
                'cable_name' => $cableName,
            ]);
        }

        $segments = DB::table('cable_segments')
            ->select('id', 'cable_id', 'sequence', 'from_type', 'from_id', 'to_type', 'to_id', 'length_m', 'notes')
            ->orderBy('cable_id')
            ->orderBy('sequence')
            ->get()
            ->groupBy('cable_id');

        foreach ($cables as $cable) {
            $cableKey = $this->nodeKey('CABLE', (int)$cable->id);
            $rows = $segments[$cable->id] ?? collect();
            if ($rows->isEmpty()) {
                $segmentId = 'virtual-' . $cable->id;
                $segmentKey = $this->nodeKey('CABLE_SEGMENT', (int)$cable->id);
                $addNode('CABLE_SEGMENT', (int)$cable->id, 'Segment 1', [
                    'segment_id' => $segmentId,
                    'sequence' => 1,
                    'cable_id' => $cable->id,
                    'length_m' => null,
                    'notes' => null,
                ]);
                $addEdge($cableKey, $segmentKey, 'cable_segment', [
                    'label' => 'Segment 1',
                    'sequence' => 1,
                    'cable_id' => $cable->id,
                ]);
                $this->connectSegmentEndpoints($addEdge, $segmentKey, $cable->a_type, (int)$cable->a_id, $cable->b_type, (int)$cable->b_id);
                continue;
            }

            foreach ($rows as $segment) {
                $segmentKey = $this->nodeKey('CABLE_SEGMENT', (int)$segment->id);
                $addNode('CABLE_SEGMENT', (int)$segment->id, 'Segment ' . $segment->sequence, [
                    'segment_id' => $segment->id,
                    'sequence' => $segment->sequence,
                    'cable_id' => $segment->cable_id,
                    'length_m' => $segment->length_m,
                    'notes' => $segment->notes,
                ]);
                $addEdge($cableKey, $segmentKey, 'cable_segment', [
                    'label' => 'Segment ' . $segment->sequence,
                    'sequence' => $segment->sequence,
                    'cable_id' => $segment->cable_id,
                    'length_m' => $segment->length_m,
                ]);
                $this->connectSegmentEndpoints(
                    $addEdge,
                    $segmentKey,
                    $segment->from_type,
                    (int)$segment->from_id,
                    $segment->to_type,
                    (int)$segment->to_id
                );
            }
        }

        foreach ($fibers as $fiber) {
            $fiberKey = $this->nodeKey('FIBER', (int)$fiber->id);
            $cableKey = $this->nodeKey('CABLE', (int)$fiber->cable_id);
            $tube = $tubes[$fiber->tube_id] ?? null;
            $meta = [
                'label' => $this->fiberEdgeLabel($fiber, $tube, $cables[$fiber->cable_id] ?? null),
                'cable_id' => $fiber->cable_id,
                'fiber_no' => $fiber->fiber_no,
                'fiber_color' => $fiber->color,
                'tube_no' => $tube?->tube_no,
                'tube_color' => $tube?->color,
            ];
            $addEdge($fiberKey, $cableKey, 'fiber_cable', $meta);
        }

        $splitters = DB::table('splitters')
            ->select('id', 'closure_id', 'ratio', 'in_port_label')
            ->get()
            ->keyBy('id');
        foreach ($splitters as $splitter) {
            $closureName = $closures[$splitter->closure_id]->name ?? null;
            $addNode('SPLITTER', (int)$splitter->id, 'Splitter ' . $splitter->ratio, [
                'splitter_ratio' => $splitter->ratio,
                'closure_id' => $splitter->closure_id,
                'closure_name' => $closureName,
            ]);
        }

        $splitterPorts = DB::table('splitter_ports')
            ->select('id', 'splitter_id', 'port_no', 'status')
            ->get()
            ->keyBy('id');
        foreach ($splitterPorts as $port) {
            $splitter = $splitters[$port->splitter_id] ?? null;
            $portLabel = ((int)$port->port_no === 0) ? 'IN' : 'Port ' . $port->port_no;
            $label = 'Splitter ' . ($splitter?->ratio ?: '') . ' ' . $portLabel;
            $portKey = $addNode('SPLITTER_PORT', (int)$port->id, $label, [
                'splitter_id' => $port->splitter_id,
                'splitter_ratio' => $splitter?->ratio,
                'port_no' => $port->port_no,
                'status' => $port->status,
            ]);
            if ($splitter) {
                $splitterKey = $this->nodeKey('SPLITTER', (int)$splitter->id);
                $addEdge($portKey, $splitterKey, 'splitter_port', [
                    'label' => 'Splitter Port ' . $portLabel,
                    'splitter_id' => $splitter->id,
                    'splitter_ratio' => $splitter->ratio,
                    'port_no' => $port->port_no,
                ]);
            }
        }

        $splitMappings = DB::table('splitter_mappings')
            ->select(
                'id',
                'splitter_id',
                'input_port_id',
                'output_port_id',
                'input_fiber_id',
                'output_fiber_id',
                'status',
                'notes'
            )
            ->get();
        foreach ($splitMappings as $map) {
            $inputKey = $this->nodeKey('SPLITTER_PORT', (int)$map->input_port_id);
            $outputKey = $this->nodeKey('SPLITTER_PORT', (int)$map->output_port_id);
            $splitter = $splitters[$map->splitter_id] ?? null;
            $ratio = $splitter?->ratio;
            $label = $ratio ? ('Split ' . $ratio) : 'Split';
            $meta = [
                'id' => $map->id,
                'label' => $label,
                'splitter_id' => $map->splitter_id,
                'splitter_ratio' => $ratio,
                'input_port_id' => $map->input_port_id,
                'output_port_id' => $map->output_port_id,
                'input_fiber_id' => $map->input_fiber_id,
                'output_fiber_id' => $map->output_fiber_id,
                'status' => $map->status,
                'notes' => $map->notes,
            ];
            $addEdge($inputKey, $outputKey, 'split', $meta, self::FLOW_DOWNSTREAM);
            $addEdge($outputKey, $inputKey, 'split', $meta, self::FLOW_UPSTREAM);

            // If mappings carry fiber continuity, allow tracing directly fiber-to-fiber.
            if (!empty($map->input_fiber_id) && !empty($map->output_fiber_id)) {
                $inputFiberKey = $this->nodeKey('FIBER', (int) $map->input_fiber_id);
                $outputFiberKey = $this->nodeKey('FIBER', (int) $map->output_fiber_id);
                $addEdge($inputFiberKey, $outputFiberKey, 'split', $meta, self::FLOW_DOWNSTREAM);
                $addEdge($outputFiberKey, $inputFiberKey, 'split', $meta, self::FLOW_UPSTREAM);
            }
        }

        $boxPorts = DB::table('box_ports')
            ->select('id', 'closure_id', 'port_no', 'label', 'status')
            ->get();
        foreach ($boxPorts as $port) {
            $label = $port->label ?: ('Box Port ' . $port->port_no);
            $portKey = $addNode('BOX_PORT', (int)$port->id, $label, [
                'closure_id' => $port->closure_id,
                'port_no' => $port->port_no,
                'status' => $port->status,
            ]);
            $closureKey = $this->nodeKey('CLOSURE', (int)$port->closure_id);
            $addEdge($closureKey, $portKey, 'box_port', [
                'label' => 'Box Port ' . $port->port_no,
                'closure_id' => $port->closure_id,
                'port_no' => $port->port_no,
            ]);
        }

        $boxPortFibers = DB::table('box_port_fibers')
            ->select('box_port_id', 'fiber_id', 'status', 'notes')
            ->get();
        foreach ($boxPortFibers as $link) {
            $portKey = $this->nodeKey('BOX_PORT', (int)$link->box_port_id);
            $fiberKey = $this->nodeKey('FIBER', (int)$link->fiber_id);
            $addEdge($portKey, $fiberKey, 'box_port_fiber', [
                'label' => 'Box port splice',
                'status' => $link->status,
                'notes' => $link->notes,
            ]);
        }

        $terminalPorts = DB::table('terminal_ports')
            ->select('id', 'building_id', 'port_no', 'label', 'status')
            ->get();
        foreach ($terminalPorts as $port) {
            $label = $port->label ?: ('Terminal Port ' . $port->port_no);
            $portKey = $addNode('TERMINAL_PORT', (int)$port->id, $label, [
                'building_id' => $port->building_id,
                'port_no' => $port->port_no,
                'status' => $port->status,
            ]);
            $buildingKey = $this->nodeKey('BUILDING', (int)$port->building_id);
            $addEdge($buildingKey, $portKey, 'terminal_port', [
                'label' => 'Terminal Port ' . $port->port_no,
                'building_id' => $port->building_id,
                'port_no' => $port->port_no,
            ]);
        }

        $terminalPortFibers = DB::table('terminal_port_fibers')
            ->select('terminal_port_id', 'fiber_id', 'status', 'notes')
            ->get();
        foreach ($terminalPortFibers as $link) {
            $portKey = $this->nodeKey('TERMINAL_PORT', (int)$link->terminal_port_id);
            $fiberKey = $this->nodeKey('FIBER', (int)$link->fiber_id);
            $addEdge($portKey, $fiberKey, 'terminal_port_fiber', [
                'label' => 'Terminal splice',
                'status' => $link->status,
                'notes' => $link->notes,
            ]);
        }

        $splices = DB::table('splice_events')
            ->leftJoin('closure_trays', 'closure_trays.id', '=', 'splice_events.tray_id')
            ->leftJoin('closures', 'closures.id', '=', 'splice_events.closure_id')
            ->select(
                'splice_events.id',
                'splice_events.closure_id',
                'splice_events.tray_id',
                'splice_events.fiber_a_id',
                'splice_events.fiber_b_id',
                'splice_events.loss_db',
                'splice_events.splice_type',
                'splice_events.notes',
                'closure_trays.tray_no',
                'closures.name as closure_name'
            )
            ->get();
        foreach ($splices as $splice) {
            $spliceLabel = 'Splice';
            if ($splice->loss_db !== null) {
                $spliceLabel .= ' ' . $splice->loss_db . ' dB';
            }
            $spliceKey = $addNode('SPLICE', (int)$splice->id, $spliceLabel, [
                'closure_id' => $splice->closure_id,
                'closure_name' => $splice->closure_name,
                'tray_id' => $splice->tray_id,
                'tray_no' => $splice->tray_no,
                'loss_db' => $splice->loss_db,
                'splice_type' => $splice->splice_type,
                'notes' => $splice->notes,
            ]);
            $fiberA = $this->nodeKey('FIBER', (int)$splice->fiber_a_id);
            $fiberB = $this->nodeKey('FIBER', (int)$splice->fiber_b_id);
            $meta = [
                'label' => $spliceLabel,
                'splice_id' => $splice->id,
                'closure_id' => $splice->closure_id,
                'closure_name' => $splice->closure_name,
                'tray_no' => $splice->tray_no,
                'loss_db' => $splice->loss_db,
                'splice_type' => $splice->splice_type,
                'notes' => $splice->notes,
            ];
            $addEdge($fiberA, $spliceKey, 'splice', $meta);
            $addEdge($fiberB, $spliceKey, 'splice', $meta);
        }

        $patches = DB::table('patch_events')
            ->leftJoin('patch_cords', 'patch_cords.id', '=', 'patch_events.patch_cord_id')
            ->select(
                'patch_events.id',
                'patch_events.from_type',
                'patch_events.from_id',
                'patch_events.to_type',
                'patch_events.to_id',
                'patch_events.length_m',
                'patch_events.connector_type',
                'patch_events.notes',
                'patch_cords.label as cord_label',
                'patch_cords.connector_type as cord_connector',
                'patch_cords.length_m as cord_length'
            )
            ->get();
        foreach ($patches as $patch) {
            $patchLabel = 'Patch';
            if ($patch->connector_type || $patch->cord_connector) {
                $patchLabel .= ' ' . ($patch->connector_type ?: $patch->cord_connector);
            }
            $patchKey = $addNode('PATCH', (int)$patch->id, $patchLabel, [
                'patch_id' => $patch->id,
                'length_m' => $patch->length_m ?: $patch->cord_length,
                'connector_type' => $patch->connector_type ?: $patch->cord_connector,
                'patch_cord' => $patch->cord_label,
                'notes' => $patch->notes,
            ]);

            $fromKey = $this->nodeKey(strtoupper($patch->from_type), (int)$patch->from_id);
            $toKey = $this->nodeKey(strtoupper($patch->to_type), (int)$patch->to_id);
            $meta = [
                'label' => $patchLabel,
                'patch_id' => $patch->id,
                'length_m' => $patch->length_m ?: $patch->cord_length,
                'connector_type' => $patch->connector_type ?: $patch->cord_connector,
                'patch_cord' => $patch->cord_label,
                'notes' => $patch->notes,
            ];
            $addEdge($fromKey, $patchKey, 'patch', $meta);
            $addEdge($toKey, $patchKey, 'patch', $meta);
        }

        $connections = DB::table('connections')
            ->select('id', 'a_type', 'a_id', 'b_type', 'b_id', 'note', 'color')
            ->get();
        foreach ($connections as $conn) {
            $aKey = $this->nodeKey(strtoupper($conn->a_type), (int)$conn->a_id);
            $bKey = $this->nodeKey(strtoupper($conn->b_type), (int)$conn->b_id);
            $label = $conn->note ? 'Connection: ' . $conn->note : 'Connection';
            $addEdge($aKey, $bKey, 'connection', [
                'id' => $conn->id,
                'label' => $label,
                'note' => $conn->note,
                'color' => $conn->color,
            ]);
        }

        return [
            'nodes' => $nodes,
            'edges' => $edges,
            'adj' => $adj,
        ];
    }

    private function connectSegmentEndpoints(
        callable $addEdge,
        string $segmentKey,
        ?string $fromType,
        ?int $fromId,
        ?string $toType,
        ?int $toId
    ): void {
        if ($fromType && $fromId) {
            $fromKey = $this->nodeKey(strtoupper($fromType), (int)$fromId);
            $addEdge($segmentKey, $fromKey, 'segment_endpoint', [
                'label' => 'Cable endpoint',
                'endpoint_type' => strtoupper($fromType),
                'endpoint_id' => $fromId,
            ]);
        }
        if ($toType && $toId) {
            $toKey = $this->nodeKey(strtoupper($toType), (int)$toId);
            $addEdge($segmentKey, $toKey, 'segment_endpoint', [
                'label' => 'Cable endpoint',
                'endpoint_type' => strtoupper($toType),
                'endpoint_id' => $toId,
            ]);
        }
    }

    private function fiberEdgeLabel(object $fiber, ?object $tube, ?object $cable): string
    {
        $tubeLabel = $tube?->tube_no ? 'Tube ' . $tube->tube_no : 'Tube -';
        $fiberLabel = 'F' . $fiber->fiber_no;
        $color = $fiber->color ? ucfirst($fiber->color) : 'Unknown';
        $cableName = $cable?->name ?: ('Cable-' . $fiber->cable_id);

        return $cableName . ' / ' . $tubeLabel . ' / ' . $fiberLabel . ' (' . $color . ')';
    }

    private function nodeKey(string $type, int $id): string
    {
        return strtoupper($type) . ':' . $id;
    }

    private function parseNodeId(string $key): int
    {
        $parts = explode(':', $key, 2);
        return isset($parts[1]) ? (int) $parts[1] : 0;
    }
}
