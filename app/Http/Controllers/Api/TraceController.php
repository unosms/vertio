<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Building;
use App\Models\Cable;
use App\Models\Connection;
use App\Models\Fiber;
use App\Models\Manhole;
use App\Models\Site;
use App\Models\Splitter;
use App\Models\SplitterPort;
use App\Models\Tower;
use App\Services\TraceService;
use App\Support\Gis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TraceController extends Controller
{
    private const TRACE_TYPES = [
        'FIBER',
        'CABLE',
        'ODF_PORT',
        'ODF',
        'ONU_PORT',
        'ONU',
        'SPLITTER_PORT',
        'SPLITTER',
        'CLOSURE',
        'BUILDING',
        'MANHOLE',
        'TOWER',
        'SITE',
        'OLT_PORT',
    ];

    private array $neighborCache = [];
    private array $labelCache = [];
    private array $geometryCache = [];

    public function trace(Request $request)
    {
        if ($request->has('startType') || $request->has('startId')) {
            $data = $request->validate([
                'startType' => ['required', 'string'],
                'startId' => ['required', 'integer', 'min:1'],
                'direction' => ['nullable', 'string', Rule::in(['downstream', 'upstream'])],
                'mode' => ['nullable', 'string', Rule::in(['single', 'allBranches', 'allbranches'])],
            ]);

            $service = app(TraceService::class);
            $result = $service->trace(
                strtoupper($data['startType']),
                (int)$data['startId'],
                $data['direction'] ?? 'downstream',
                $data['mode'] ?? 'single',
            );

            return response()->json($result);
        }

        $data = $request->validate([
            'type' => ['required', 'string', Rule::in(self::TRACE_TYPES)],
            'id' => ['required', 'integer', 'min:1'],
        ]);

        $startType = strtoupper($data['type']);
        $startId = (int)$data['id'];
        $startKey = $this->nodeKey($startType, $startId);

        $queue = new \SplQueue();
        $queue->enqueue($startKey);

        $visited = [$startKey => true];
        $prev = [$startKey => null];
        $foundBuilding = null;
        $foundOlt = null;
        $safety = 0;

        while (!$queue->isEmpty()) {
            $key = $queue->dequeue();
            $node = $this->parseKey($key);

            if ($node['type'] === 'BUILDING' && $foundBuilding === null) {
                $foundBuilding = $key;
            }
            if ($node['type'] === 'OLT_PORT' && $foundOlt === null) {
                $foundOlt = $key;
            }

            foreach ($this->neighbors($node['type'], $node['id']) as $neighbor) {
                $neighborKey = $this->nodeKey($neighbor['type'], $neighbor['id']);
                if (isset($visited[$neighborKey])) {
                    continue;
                }
                $visited[$neighborKey] = true;
                $prev[$neighborKey] = $key;
                $queue->enqueue($neighborKey);

                $safety++;
                if ($safety > 2000) {
                    break 2;
                }
            }
        }

        $pathToBuilding = $this->buildPath($prev, $startKey, $foundBuilding);
        $pathToOlt = $this->buildPath($prev, $startKey, $foundOlt);
        $pathKeys = $this->mergePaths($pathToBuilding, $pathToOlt, $startKey);

        $pathKeys = $this->expandCableNodes($pathKeys);
        $pathKeys = $this->expandClosureNodes($pathKeys);

        $visitedKeys = array_keys($visited);
        $graphNodes = array_map(function ($key) {
            $node = $this->parseKey($key);
            return [
                'type' => $node['type'],
                'id' => $node['id'],
                'props' => $this->propsForNode($node['type'], $node['id']),
            ];
        }, $visitedKeys);
        $graphEdges = $this->graphEdgesFromVisited($visitedKeys, $visited);

        $nodes = array_map(function ($key) {
            $node = $this->parseKey($key);
            return [
                'type' => $node['type'],
                'id' => $node['id'],
                'props' => $this->propsForNode($node['type'], $node['id']),
            ];
        }, $pathKeys);

        $cableIds = [];
        foreach ($nodes as $node) {
            if ($node['type'] === 'CABLE') {
                $cableIds[] = $node['id'];
            }
            if ($node['type'] === 'FIBER') {
                $cableId = $this->fiberCableId($node['id']);
                if ($cableId) {
                    $cableIds[] = $cableId;
                }
            }
        }
        $cableIds = array_values(array_unique($cableIds));

        $edges = $this->edgesFromPath($pathKeys);
        $highlight = [
            'cables' => $cableIds,
            'segments_geojson' => $this->cableFeatureCollection($cableIds),
            'points_geojson' => $this->pointsFeatureCollection($nodes),
        ];

        return response()->json([
            'nodes' => $nodes,
            'edges' => $edges,
            'graph' => [
                'nodes' => $graphNodes,
                'edges' => $graphEdges,
            ],
            'start' => [
                'type' => $startType,
                'id' => $startId,
            ],
            'highlight' => $highlight,
            'path' => array_map(function ($node) {
                return [
                    'type' => $node['type'],
                    'id' => $node['id'],
                    'label' => $node['props']['label'] ?? null,
                ];
            }, $nodes),
            'cables' => $cableIds,
        ]);
    }

    public function options()
    {
        $sites = DB::table('sites')->select('id', 'name', 'type')->get()->map(function ($site) {
            $label = $site->name ?: ('Site-' . $site->id);
            if (!empty($site->type) && strtoupper($site->type) !== 'SITE') {
                $label = strtoupper($site->type) . ': ' . $label;
            } else {
                $label = 'Site: ' . $label;
            }
            return ['id' => (int)$site->id, 'label' => $label];
        })->values();

        $buildings = DB::table('buildings')->select('id', 'name')->get()->map(function ($building) {
            $label = $building->name ?: ('Building-' . $building->id);
            return ['id' => (int)$building->id, 'label' => 'Building: ' . $label];
        })->values();

        $closures = DB::table('closures')->select('id', 'name', 'type')->get()->map(function ($closure) {
            $prefix = $closure->type ? strtoupper($closure->type) : 'BOX';
            $label = $closure->name ?: ($prefix . '-' . $closure->id);
            return ['id' => (int)$closure->id, 'label' => 'Box: ' . $label];
        })->values();

        $splitters = DB::table('splitters')->select('id', 'ratio')->get()->map(function ($splitter) {
            return ['id' => (int)$splitter->id, 'label' => 'Splitter ' . $splitter->ratio];
        })->values();

        $fibers = DB::table('fibers')
            ->leftJoin('tubes', 'tubes.id', '=', 'fibers.tube_id')
            ->leftJoin('cables', 'cables.id', '=', 'fibers.cable_id')
            ->select(
                'fibers.id',
                'fibers.cable_id',
                'fibers.fiber_no',
                'fibers.color',
                'tubes.tube_no',
                'cables.name as cable_name'
            )
            ->get()
            ->map(function ($fiber) {
                $tubeLabel = $fiber->tube_no ? ('Tube ' . $fiber->tube_no) : 'Tube -';
                $cableLabel = $fiber->cable_name ?: ('Cable-' . $fiber->cable_id);
                $label = $cableLabel . ' / ' . $tubeLabel . ' / Fiber ' . $fiber->fiber_no;
                return ['id' => (int)$fiber->id, 'label' => $label];
            })->values();

        $odfPorts = DB::table('odf_ports')
            ->join('odf_trays', 'odf_trays.id', '=', 'odf_ports.tray_id')
            ->join('odfs', 'odfs.id', '=', 'odf_trays.odf_id')
            ->select('odf_ports.id', 'odf_ports.port_no', 'odf_trays.tray_no', 'odfs.name as odf_name')
            ->get()
            ->map(function ($port) {
                $label = ($port->odf_name ?: 'ODF') . ' T' . $port->tray_no . ' P' . $port->port_no;
                return ['id' => (int)$port->id, 'label' => 'ODF Port: ' . $label];
            })->values();

        $oltPorts = DB::table('olt_ports')
            ->join('olt_boards', 'olt_boards.id', '=', 'olt_ports.olt_board_id')
            ->join('olts', 'olts.id', '=', 'olt_boards.olt_id')
            ->select('olt_ports.id', 'olt_ports.port_number', 'olt_boards.slot_number', 'olts.name as olt_name')
            ->get()
            ->map(function ($port) {
                $label = ($port->olt_name ?: 'OLT') . ' S' . ($port->slot_number ?? '?') . ' P' . $port->port_number;
                return ['id' => (int)$port->id, 'label' => 'OLT Port: ' . $label];
            })->values();

        $onus = DB::table('onus')
            ->select('id', 'name')
            ->orderBy('id')
            ->get()
            ->map(function ($onu) {
                $label = $onu->name ?: ('ONU-' . $onu->id);
                return ['id' => (int) $onu->id, 'label' => 'ONU: ' . $label];
            })->values();

        $onuPorts = DB::table('onu_ports')
            ->join('onus', 'onus.id', '=', 'onu_ports.onu_id')
            ->select(
                'onu_ports.id',
                'onu_ports.port_number',
                'onu_ports.port_role',
                'onus.name as onu_name'
            )
            ->orderBy('onu_ports.id')
            ->get()
            ->map(function ($port) {
                $role = strtoupper((string) ($port->port_role ?: 'PON'));
                $label = ($port->onu_name ?: 'ONU') . ' P' . $port->port_number;
                if ($role !== '') {
                    $label .= ' (' . $role . ')';
                }
                return ['id' => (int) $port->id, 'label' => 'ONU Port: ' . $label];
            })->values();

        $boxPorts = DB::table('box_ports')
            ->join('closures', 'closures.id', '=', 'box_ports.closure_id')
            ->select('box_ports.id', 'box_ports.port_no', 'closures.name as closure_name')
            ->get()
            ->map(function ($port) {
                $label = ($port->closure_name ?: 'Box') . ' P' . $port->port_no;
                return ['id' => (int)$port->id, 'label' => 'Box Port: ' . $label];
            })->values();

        $terminalPorts = DB::table('terminal_ports')
            ->join('buildings', 'buildings.id', '=', 'terminal_ports.building_id')
            ->select('terminal_ports.id', 'terminal_ports.port_no', 'buildings.name as building_name')
            ->get()
            ->map(function ($port) {
                $label = ($port->building_name ?: 'Building') . ' P' . $port->port_no;
                return ['id' => (int)$port->id, 'label' => 'Terminal Port: ' . $label];
            })->values();

        return response()->json([
            'sites' => $sites,
            'buildings' => $buildings,
            'closures' => $closures,
            'splitters' => $splitters,
            'fibers' => $fibers,
            'odf_ports' => $odfPorts,
            'olt_ports' => $oltPorts,
            'onus' => $onus,
            'onu_ports' => $onuPorts,
            'box_ports' => $boxPorts,
            'terminal_ports' => $terminalPorts,
        ]);
    }

    private function neighbors(string $type, int $id): array
    {
        $key = $this->nodeKey($type, $id);
        if (isset($this->neighborCache[$key])) {
            return $this->neighborCache[$key];
        }

        $neighbors = [];

        $connections = Connection::query()
            ->where(function ($query) use ($type, $id) {
                $query->where('a_type', $type)->where('a_id', $id);
            })
            ->orWhere(function ($query) use ($type, $id) {
                $query->where('b_type', $type)->where('b_id', $id);
            })
            ->get();

        foreach ($connections as $conn) {
            if ($conn->a_type === $type && (int)$conn->a_id === $id) {
                $neighbors[] = ['type' => $conn->b_type, 'id' => (int)$conn->b_id];
            } else {
                $neighbors[] = ['type' => $conn->a_type, 'id' => (int)$conn->a_id];
            }
        }

        if ($type === 'FIBER') {
            $closureIds = $this->fiberClosureIds($id);
            foreach ($closureIds as $closureId) {
                $neighbors[] = ['type' => 'CLOSURE', 'id' => (int)$closureId];
            }
            $fiber = Fiber::find($id);
            if ($fiber && $fiber->cable_id) {
                $neighbors[] = ['type' => 'CABLE', 'id' => (int)$fiber->cable_id];
            }
        }

        if ($type === 'CABLE') {
            $cable = Cable::find($id);
            if ($cable) {
                $neighbors[] = ['type' => $cable->a_type, 'id' => (int)$cable->a_id];
                $neighbors[] = ['type' => $cable->b_type, 'id' => (int)$cable->b_id];

                $fiberIds = Fiber::where('cable_id', $cable->id)->pluck('id');
                foreach ($fiberIds as $fiberId) {
                    $neighbors[] = ['type' => 'FIBER', 'id' => (int)$fiberId];
                }
            }
        }

        if ($type === 'SPLITTER_PORT') {
            $port = SplitterPort::find($id);
            if ($port) {
                $neighbors[] = ['type' => 'SPLITTER', 'id' => (int)$port->splitter_id];
            }
        }

        if ($type === 'SPLITTER') {
            $portIds = SplitterPort::where('splitter_id', $id)->pluck('id');
            foreach ($portIds as $portId) {
                $neighbors[] = ['type' => 'SPLITTER_PORT', 'id' => (int)$portId];
            }
        }

        if ($type === 'ONU_PORT') {
            $onuId = DB::table('onu_ports')
                ->where('id', $id)
                ->value('onu_id');
            if ($onuId) {
                $neighbors[] = ['type' => 'ONU', 'id' => (int) $onuId];
            }
        }

        if ($type === 'ONU') {
            $portIds = DB::table('onu_ports')
                ->where('onu_id', $id)
                ->pluck('id')
                ->all();
            foreach ($portIds as $portId) {
                $neighbors[] = ['type' => 'ONU_PORT', 'id' => (int) $portId];
            }
        }

        if ($type === 'CLOSURE') {
            $fiberIds = $this->closureFiberIds($id);
            foreach ($fiberIds as $fiberId) {
                $neighbors[] = ['type' => 'FIBER', 'id' => (int)$fiberId];
            }
            $splitterIds = $this->closureSplitterIds($id);
            foreach ($splitterIds as $splitterId) {
                $neighbors[] = ['type' => 'SPLITTER', 'id' => (int)$splitterId];
            }
        }

        $neighbors = $this->uniqueNeighbors($neighbors);
        $this->neighborCache[$key] = $neighbors;

        return $neighbors;
    }

    private function uniqueNeighbors(array $neighbors): array
    {
        $seen = [];
        $unique = [];
        foreach ($neighbors as $neighbor) {
            $key = $this->nodeKey($neighbor['type'], $neighbor['id']);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $unique[] = $neighbor;
        }

        return $unique;
    }

    private function buildPath(array $prev, string $startKey, ?string $endKey): array
    {
        if ($endKey === null) {
            return [$startKey];
        }
        $path = [];
        $current = $endKey;
        while ($current !== null && isset($prev[$current])) {
            $path[] = $current;
            $current = $prev[$current];
        }
        if (empty($path)) {
            return [$startKey];
        }
        return array_reverse($path);
    }

    private function mergePaths(array $pathToBuilding, array $pathToOlt, string $startKey): array
    {
        if ($pathToBuilding && $pathToOlt) {
            $left = array_reverse($pathToOlt);
            $right = $pathToBuilding;
            if ($right && $right[0] === $startKey) {
                array_shift($right);
            }
            return array_merge($left, $right);
        }

        if ($pathToBuilding) {
            return $pathToBuilding;
        }

        if ($pathToOlt) {
            return array_reverse($pathToOlt);
        }

        return [$startKey];
    }

    private function nodeKey(string $type, int $id): string
    {
        return $type . ':' . $id;
    }

    private function graphEdgesFromVisited(array $visitedKeys, array $visited): array
    {
        $edges = [];
        $seen = [];
        foreach ($visitedKeys as $key) {
            $node = $this->parseKey($key);
            foreach ($this->neighbors($node['type'], $node['id']) as $neighbor) {
                $neighborKey = $this->nodeKey($neighbor['type'], $neighbor['id']);
                if (!isset($visited[$neighborKey])) {
                    continue;
                }
                $edgeKey = strcmp($key, $neighborKey) <= 0
                    ? $key . '|' . $neighborKey
                    : $neighborKey . '|' . $key;
                if (isset($seen[$edgeKey])) {
                    continue;
                }
                $seen[$edgeKey] = true;
                $meta = $this->connectionMeta(
                    $node['type'],
                    $node['id'],
                    $neighbor['type'],
                    $neighbor['id'],
                );
                $edges[] = [
                    'a' => $node,
                    'b' => $neighbor,
                    'kind' => $this->edgeKind($node['type'], $neighbor['type']),
                    'note' => $meta['note'] ?? null,
                    'percent' => $meta['percent'] ?? null,
                    'color' => $meta['color'] ?? null,
                ];
            }
        }

        return $edges;
    }

    private function expandCableNodes(array $pathKeys): array
    {
        $expanded = [];
        $count = count($pathKeys);
        for ($i = 0; $i < $count; $i++) {
            $key = $pathKeys[$i];
            $expanded[] = $key;
            $node = $this->parseKey($key);
            if ($node['type'] !== 'FIBER') {
                continue;
            }
            $cableId = $this->fiberCableId($node['id']);
            if (!$cableId) {
                continue;
            }
            $cableKey = $this->nodeKey('CABLE', $cableId);
            $nextKey = $pathKeys[$i + 1] ?? null;
            if ($nextKey !== $cableKey) {
                $expanded[] = $cableKey;
            }
        }

        return $expanded;
    }

    private function expandClosureNodes(array $pathKeys): array
    {
        $expanded = [];
        $count = count($pathKeys);
        for ($i = 0; $i < $count; $i++) {
            $key = $pathKeys[$i];
            $expanded[] = $key;
            $node = $this->parseKey($key);
            if ($node['type'] !== 'FIBER') {
                continue;
            }
            $closureIds = $this->fiberClosureIds($node['id']);
            if (!$closureIds) {
                continue;
            }
            foreach ($closureIds as $closureId) {
                $closureKey = $this->nodeKey('CLOSURE', (int)$closureId);
                $nextKey = $pathKeys[$i + 1] ?? null;
                if ($nextKey !== $closureKey) {
                    $expanded[] = $closureKey;
                }
            }
        }

        return $expanded;
    }

    private function parseKey(string $key): array
    {
        [$type, $id] = explode(':', $key, 2);
        return ['type' => $type, 'id' => (int)$id];
    }

    private function labelFor(string $type, int $id): string
    {
        $key = $this->nodeKey($type, $id);
        if (isset($this->labelCache[$key])) {
            return $this->labelCache[$key];
        }

        $label = $type . ' #' . $id;

        switch ($type) {
            case 'SITE':
                $site = Site::find($id);
                if ($site) {
                    $label = 'Site: ' . $site->name;
                }
                break;
            case 'MANHOLE':
                $manhole = Manhole::find($id);
                if ($manhole) {
                    $label = 'Manhole: ' . ($manhole->name ?: 'MH-' . $manhole->id);
                }
                break;
            case 'TOWER':
                $tower = Tower::find($id);
                if ($tower) {
                    $label = 'Tower: ' . ($tower->name ?: 'Tower-' . $tower->id);
                }
                break;
            case 'BUILDING':
                $building = Building::find($id);
                if ($building) {
                    $label = 'Building: ' . ($building->name ?: 'Building-' . $building->id);
                }
                break;
            case 'CABLE':
                $cable = Cable::find($id);
                if ($cable) {
                    $label = 'Cable: ' . $cable->name;
                    $aLabel = $this->labelFor($cable->a_type, (int)$cable->a_id);
                    $bLabel = $this->labelFor($cable->b_type, (int)$cable->b_id);
                    if ($aLabel && $bLabel) {
                        $label .= ' (' . $aLabel . ' -> ' . $bLabel . ')';
                    }
                }
                break;
            case 'FIBER':
                $fiber = DB::table('fibers')
                    ->leftJoin('cables', 'cables.id', '=', 'fibers.cable_id')
                    ->leftJoin('tubes', 'tubes.id', '=', 'fibers.tube_id')
                    ->select('fibers.fiber_no', 'tubes.tube_no', 'cables.name as cable_name')
                    ->where('fibers.id', $id)
                    ->first();
                if ($fiber) {
                    $label = 'Fiber: ' . $fiber->fiber_no;
                    if (!empty($fiber->tube_no)) {
                        $label = 'Tube ' . $fiber->tube_no . ' / ' . $label;
                    }
                    if (!empty($fiber->cable_name)) {
                        $label .= ' (' . $fiber->cable_name . ')';
                    }
                }
                break;
            case 'ODF_PORT':
                $port = DB::table('odf_ports')
                    ->join('odf_trays', 'odf_trays.id', '=', 'odf_ports.tray_id')
                    ->join('odfs', 'odfs.id', '=', 'odf_trays.odf_id')
                    ->leftJoin('sites', 'sites.id', '=', 'odfs.site_id')
                    ->select('odf_ports.port_no', 'odf_trays.tray_no', 'odfs.name as odf_name', 'sites.name as site_name')
                    ->where('odf_ports.id', $id)
                    ->first();
                if ($port) {
                    $label = 'ODF Port: ' . $port->odf_name . ' T' . $port->tray_no . ' P' . $port->port_no;
                    if (!empty($port->site_name)) {
                        $label .= ' (' . $port->site_name . ')';
                    }
                }
                break;
            case 'ONU':
                $onu = DB::table('onus')
                    ->leftJoin('sites', 'sites.id', '=', 'onus.site_id')
                    ->select('onus.name', 'sites.name as site_name')
                    ->where('onus.id', $id)
                    ->first();
                if ($onu) {
                    $label = 'ONU: ' . ($onu->name ?: ('ONU-' . $id));
                    if (!empty($onu->site_name)) {
                        $label .= ' (' . $onu->site_name . ')';
                    }
                }
                break;
            case 'ONU_PORT':
                $port = DB::table('onu_ports')
                    ->join('onus', 'onus.id', '=', 'onu_ports.onu_id')
                    ->leftJoin('sites', 'sites.id', '=', 'onus.site_id')
                    ->select(
                        'onu_ports.port_number',
                        'onu_ports.port_role',
                        'onus.name as onu_name',
                        'sites.name as site_name'
                    )
                    ->where('onu_ports.id', $id)
                    ->first();
                if ($port) {
                    $role = strtoupper((string) ($port->port_role ?: 'PON'));
                    $onuName = $port->onu_name ?: 'ONU';
                    $label = 'ONU Port: ' . $onuName . ' P' . $port->port_number;
                    if ($role !== '') {
                        $label .= ' (' . $role . ')';
                    }
                    if (!empty($port->site_name)) {
                        $label .= ' (' . $port->site_name . ')';
                    }
                }
                break;
            case 'SPLITTER_PORT':
                $port = DB::table('splitter_ports')
                    ->join('splitters', 'splitters.id', '=', 'splitter_ports.splitter_id')
                    ->leftJoin('closures', 'closures.id', '=', 'splitters.closure_id')
                    ->leftJoin('manholes', 'manholes.id', '=', 'closures.manhole_id')
                    ->leftJoin('towers', 'towers.id', '=', 'closures.tower_id')
                    ->leftJoin('buildings', 'buildings.id', '=', 'closures.building_id')
                    ->select(
                        'splitter_ports.port_no',
                        'splitters.ratio',
                        'splitters.in_port_label',
                        'closures.name as closure_name',
                        'manholes.name as manhole_name',
                        'towers.name as tower_name',
                        'buildings.name as building_name'
                    )
                    ->where('splitter_ports.id', $id)
                    ->first();
                if ($port) {
                    if ((int)$port->port_no === 0) {
                        $label = 'Splitter ' . $port->ratio . ' Input: ' . ($port->in_port_label ?: 'IN');
                    } else {
                        $label = 'Splitter ' . $port->ratio . ' Port ' . $port->port_no;
                    }
                    if (!empty($port->closure_name)) {
                        $label .= ' (' . $port->closure_name . ')';
                    } elseif (!empty($port->manhole_name)) {
                        $label .= ' (' . $port->manhole_name . ')';
                    } elseif (!empty($port->tower_name)) {
                        $label .= ' (' . $port->tower_name . ')';
                    } elseif (!empty($port->building_name)) {
                        $label .= ' (' . $port->building_name . ')';
                    }
                }
                break;
            case 'SPLITTER':
                $splitter = Splitter::find($id);
                if ($splitter) {
                    $label = 'Splitter: ' . $splitter->ratio;
                }
                break;
            case 'CLOSURE':
                $closure = DB::table('closures')
                    ->leftJoin('manholes', 'manholes.id', '=', 'closures.manhole_id')
                    ->leftJoin('towers', 'towers.id', '=', 'closures.tower_id')
                    ->leftJoin('buildings', 'buildings.id', '=', 'closures.building_id')
                    ->select(
                        'closures.name',
                        'manholes.name as manhole_name',
                        'towers.name as tower_name',
                        'buildings.name as building_name'
                    )
                    ->where('closures.id', $id)
                    ->first();
                if ($closure) {
                    $prefix = !empty($closure->manhole_name) ? 'Closure' : 'Box';
                    $name = $closure->name ?: $prefix . '-' . $id;
                    $label = $prefix . ': ' . $name;
                    if (!empty($closure->manhole_name)) {
                        $label .= ' (' . $closure->manhole_name . ')';
                    } elseif (!empty($closure->tower_name)) {
                        $label .= ' (' . $closure->tower_name . ')';
                    } elseif (!empty($closure->building_name)) {
                        $label .= ' (' . $closure->building_name . ')';
                    }
                }
                break;
            case 'OLT_PORT':
                $port = DB::table('olt_ports')
                    ->join('olt_boards', 'olt_boards.id', '=', 'olt_ports.olt_board_id')
                    ->join('olts', 'olts.id', '=', 'olt_boards.olt_id')
                    ->leftJoin('sites', 'sites.id', '=', 'olts.site_id')
                    ->select(
                        'olt_ports.port_number',
                        'olt_boards.slot_number',
                        'olts.name as olt_name',
                        'sites.name as site_name'
                    )
                    ->where('olt_ports.id', $id)
                    ->first();
                if ($port) {
                    $oltName = $port->olt_name ?: 'OLT';
                    $label = 'OLT Port: ' . $oltName . ' S' . ($port->slot_number ?? '?') . ' P' . $port->port_number;
                    if (!empty($port->site_name)) {
                        $label .= ' (' . $port->site_name . ')';
                    }
                }
                break;
        }

        $this->labelCache[$key] = $label;

        return $label;
    }

    private function propsForNode(string $type, int $id): array
    {
        $props = ['label' => $this->labelFor($type, $id)];
        $geometry = $this->geometryForNode($type, $id);
        if ($geometry) {
            $props['geometry'] = $geometry;
        }

        return $props;
    }

    private function edgesFromPath(array $pathKeys): array
    {
        $edges = [];
        $count = count($pathKeys);
        for ($i = 0; $i < $count - 1; $i++) {
            $a = $this->parseKey($pathKeys[$i]);
            $b = $this->parseKey($pathKeys[$i + 1]);
            $meta = $this->connectionMeta($a['type'], $a['id'], $b['type'], $b['id']);
            $edges[] = [
                'a' => $a,
                'b' => $b,
                'kind' => $this->edgeKind($a['type'], $b['type']),
                'note' => $meta['note'] ?? null,
                'percent' => $meta['percent'] ?? null,
                'color' => $meta['color'] ?? null,
            ];
        }

        return $edges;
    }

    private function edgeKind(string $aType, string $bType): string
    {
        if ($aType === 'BUILDING' || $bType === 'BUILDING') {
            return 'terminate';
        }
        if ($aType === 'OLT_PORT' || $bType === 'OLT_PORT') {
            return 'terminate';
        }
        if ($aType === 'ONU_PORT' || $bType === 'ONU_PORT') {
            return 'terminate';
        }
        if ($aType === 'CABLE' || $bType === 'CABLE') {
            return 'cable_end';
        }
        if ($this->isPortType($aType) || $this->isPortType($bType)) {
            return 'patch';
        }

        return 'splice';
    }

    private function connectionMeta(string $aType, int $aId, string $bType, int $bId): array
    {
        $connection = Connection::query()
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
            ->first(['note', 'color']);

        if (!$connection) {
            return [];
        }

        $note = $connection->note;
        $percent = null;
        if ($note && preg_match('/(\d+(?:\.\d+)?)\s*%/', $note, $match)) {
            $percent = (float) $match[1];
        }

        return [
            'note' => $note,
            'percent' => $percent,
            'color' => $connection->color,
        ];
    }

    private function isPortType(string $type): bool
    {
        return str_ends_with($type, '_PORT');
    }

    private function geometryForNode(string $type, int $id): ?array
    {
        $key = $this->nodeKey($type, $id);
        if (isset($this->geometryCache[$key])) {
            return $this->geometryCache[$key];
        }

        $geometry = null;
        switch ($type) {
            case 'SITE':
                $geometry = $this->siteGeometry($id);
                break;
            case 'MANHOLE':
                $geometry = $this->manholeGeometry($id);
                break;
            case 'TOWER':
                $geometry = $this->towerGeometry($id);
                break;
            case 'BUILDING':
                $geometry = $this->buildingGeometry($id);
                break;
            case 'CABLE':
                $geometry = $this->cableGeometry($id);
                break;
            case 'FIBER':
                $cableId = $this->fiberCableId($id);
                $geometry = $cableId ? $this->cableGeometry($cableId) : null;
                break;
            case 'ODF_PORT':
                $geometry = $this->odfPortGeometry($id);
                break;
            case 'ONU_PORT':
                $geometry = $this->onuPortGeometry($id);
                break;
            case 'SPLITTER_PORT':
                $geometry = $this->splitterPortGeometry($id);
                break;
            case 'ODF':
                $geometry = $this->odfGeometry($id);
                break;
            case 'ONU':
                $geometry = $this->onuGeometry($id);
                break;
            case 'CLOSURE':
                $geometry = $this->closureGeometry($id);
                break;
            case 'SPLITTER':
                $geometry = $this->splitterGeometry($id);
                break;
            case 'OLT_PORT':
                $geometry = $this->oltPortGeometry($id);
                break;
        }

        $this->geometryCache[$key] = $geometry;

        return $geometry;
    }

    private function pointsFeatureCollection(array $nodes): array
    {
        $features = [];
        $seen = [];
        foreach ($nodes as $node) {
            $geometry = $node['props']['geometry'] ?? null;
            if (!$geometry || ($geometry['type'] ?? null) !== 'Point') {
                continue;
            }
            $key = $this->nodeKey($node['type'], $node['id']);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $features[] = [
                'type' => 'Feature',
                'geometry' => $geometry,
                'properties' => [
                    'type' => $node['type'],
                    'id' => $node['id'],
                    'label' => $node['props']['label'] ?? null,
                ],
            ];
        }

        return [
            'type' => 'FeatureCollection',
            'features' => $features,
        ];
    }

    private function cableFeatureCollection(array $cableIds): array
    {
        if (!$cableIds) {
            return ['type' => 'FeatureCollection', 'features' => []];
        }

        $features = [];
        $driver = DB::getDriverName();
        if ($driver === 'pgsql' && Gis::usesGeomColumn('sites')) {
            $rows = DB::table('cables')
                ->select('id', DB::raw('ST_AsGeoJSON(geom)::json as geo'))
                ->whereIn('id', $cableIds)
                ->get();
            foreach ($rows as $row) {
                $geometry = $this->normalizeGeo($row->geo ?? null);
                if (!$this->isValidGeometry($geometry)) {
                    continue;
                }
                $features[] = [
                    'type' => 'Feature',
                    'geometry' => $geometry,
                    'properties' => ['id' => $row->id],
                ];
            }
        } else {
            $rows = DB::table('cables')
                ->select('id', 'route')
                ->whereIn('id', $cableIds)
                ->get();
            foreach ($rows as $row) {
                $geometry = $this->lineGeometry($row->route);
                if (!$this->isValidGeometry($geometry)) {
                    continue;
                }
                $features[] = [
                    'type' => 'Feature',
                    'geometry' => $geometry,
                    'properties' => ['id' => $row->id],
                ];
            }
        }

        return [
            'type' => 'FeatureCollection',
            'features' => $features,
        ];
    }

    private function siteGeometry(int $id): ?array
    {
        return $this->pointGeometryForTable('sites', $id);
    }

    private function manholeGeometry(int $id): ?array
    {
        return $this->pointGeometryForTable('manholes', $id);
    }

    private function buildingGeometry(int $id): ?array
    {
        return $this->pointGeometryForTable('buildings', $id);
    }

    private function towerGeometry(int $id): ?array
    {
        return $this->pointGeometryForTable('towers', $id);
    }

    private function odfGeometry(int $id): ?array
    {
        $driver = DB::getDriverName();
        $query = DB::table('odfs')
            ->join('sites', 'sites.id', '=', 'odfs.site_id')
            ->where('odfs.id', $id);

        return $this->pointGeometryFromJoin($query, 'sites', $driver);
    }

    private function onuGeometry(int $id): ?array
    {
        $driver = DB::getDriverName();
        $query = DB::table('onus')
            ->join('sites', 'sites.id', '=', 'onus.site_id')
            ->where('onus.id', $id);

        return $this->pointGeometryFromJoin($query, 'sites', $driver);
    }

    private function closureGeometry(int $id): ?array
    {
        $driver = DB::getDriverName();
        $query = DB::table('closures')
            ->leftJoin('manholes', 'manholes.id', '=', 'closures.manhole_id')
            ->leftJoin('towers', 'towers.id', '=', 'closures.tower_id')
            ->leftJoin('buildings', 'buildings.id', '=', 'closures.building_id')
            ->where('closures.id', $id);

        if ($driver === 'pgsql' && Gis::usesGeomColumn('sites')) {
            $row = $query
                ->select(DB::raw("ST_AsGeoJSON(COALESCE(manholes.geom, towers.geom, buildings.geom))::json as geo"))
                ->first();
            $geometry = $this->normalizeGeo($row->geo ?? null);
            return $this->isValidGeometry($geometry) ? $geometry : null;
        }

        $row = $query
            ->select(
                DB::raw('COALESCE(manholes.lng, towers.lng, buildings.lng) as lng'),
                DB::raw('COALESCE(manholes.lat, towers.lat, buildings.lat) as lat'),
            )
            ->first();
        if (!$row) {
            return null;
        }

        return $this->pointGeometry($row->lng ?? null, $row->lat ?? null);
    }

    private function splitterGeometry(int $id): ?array
    {
        $driver = DB::getDriverName();
        $query = DB::table('splitters')
            ->join('closures', 'closures.id', '=', 'splitters.closure_id')
            ->leftJoin('manholes', 'manholes.id', '=', 'closures.manhole_id')
            ->leftJoin('towers', 'towers.id', '=', 'closures.tower_id')
            ->leftJoin('buildings', 'buildings.id', '=', 'closures.building_id')
            ->where('splitters.id', $id);

        if ($driver === 'pgsql' && Gis::usesGeomColumn('sites')) {
            $row = $query
                ->select(DB::raw("ST_AsGeoJSON(COALESCE(manholes.geom, towers.geom, buildings.geom))::json as geo"))
                ->first();
            $geometry = $this->normalizeGeo($row->geo ?? null);
            return $this->isValidGeometry($geometry) ? $geometry : null;
        }

        $row = $query
            ->select(
                DB::raw('COALESCE(manholes.lng, towers.lng, buildings.lng) as lng'),
                DB::raw('COALESCE(manholes.lat, towers.lat, buildings.lat) as lat'),
            )
            ->first();
        if (!$row) {
            return null;
        }

        return $this->pointGeometry($row->lng ?? null, $row->lat ?? null);
    }

    private function odfPortGeometry(int $id): ?array
    {
        $driver = DB::getDriverName();
        $query = DB::table('odf_ports')
            ->join('odf_trays', 'odf_trays.id', '=', 'odf_ports.tray_id')
            ->join('odfs', 'odfs.id', '=', 'odf_trays.odf_id')
            ->join('sites', 'sites.id', '=', 'odfs.site_id')
            ->where('odf_ports.id', $id);

        return $this->pointGeometryFromJoin($query, 'sites', $driver);
    }

    private function onuPortGeometry(int $id): ?array
    {
        $driver = DB::getDriverName();
        $query = DB::table('onu_ports')
            ->join('onus', 'onus.id', '=', 'onu_ports.onu_id')
            ->join('sites', 'sites.id', '=', 'onus.site_id')
            ->where('onu_ports.id', $id);

        return $this->pointGeometryFromJoin($query, 'sites', $driver);
    }

    private function splitterPortGeometry(int $id): ?array
    {
        $driver = DB::getDriverName();
        $query = DB::table('splitter_ports')
            ->join('splitters', 'splitters.id', '=', 'splitter_ports.splitter_id')
            ->join('closures', 'closures.id', '=', 'splitters.closure_id')
            ->leftJoin('manholes', 'manholes.id', '=', 'closures.manhole_id')
            ->leftJoin('towers', 'towers.id', '=', 'closures.tower_id')
            ->leftJoin('buildings', 'buildings.id', '=', 'closures.building_id')
            ->where('splitter_ports.id', $id);

        if ($driver === 'pgsql' && Gis::usesGeomColumn('sites')) {
            $row = $query
                ->select(DB::raw("ST_AsGeoJSON(COALESCE(manholes.geom, towers.geom, buildings.geom))::json as geo"))
                ->first();
            $geometry = $this->normalizeGeo($row->geo ?? null);
            return $this->isValidGeometry($geometry) ? $geometry : null;
        }

        $row = $query
            ->select(
                DB::raw('COALESCE(manholes.lng, towers.lng, buildings.lng) as lng'),
                DB::raw('COALESCE(manholes.lat, towers.lat, buildings.lat) as lat'),
            )
            ->first();
        if (!$row) {
            return null;
        }

        return $this->pointGeometry($row->lng ?? null, $row->lat ?? null);
    }

    private function oltPortGeometry(int $id): ?array
    {
        $driver = DB::getDriverName();
        $query = DB::table('olt_ports')
            ->join('olt_boards', 'olt_boards.id', '=', 'olt_ports.olt_board_id')
            ->join('olts', 'olts.id', '=', 'olt_boards.olt_id')
            ->join('sites', 'sites.id', '=', 'olts.site_id')
            ->where('olt_ports.id', $id);

        return $this->pointGeometryFromJoin($query, 'sites', $driver);
    }

    private function pointGeometryForTable(string $table, int $id): ?array
    {
        $driver = DB::getDriverName();
        $query = DB::table($table)->where('id', $id);

        return $this->pointGeometryFromJoin($query, $table, $driver);
    }

    private function pointGeometryFromJoin($query, string $table, string $driver): ?array
    {
        if ($driver === 'pgsql' && Gis::usesGeomColumn('sites')) {
            $row = $query
                ->select(DB::raw("ST_AsGeoJSON({$table}.geom)::json as geo"))
                ->first();
            $geometry = $this->normalizeGeo($row->geo ?? null);
            return $this->isValidGeometry($geometry) ? $geometry : null;
        }

        $row = $query->select("{$table}.lng", "{$table}.lat")->first();
        if (!$row) {
            return null;
        }

        return $this->pointGeometry($row->lng ?? null, $row->lat ?? null);
    }

    private function cableGeometry(int $id): ?array
    {
        $driver = DB::getDriverName();
        if ($driver === 'pgsql' && Gis::usesGeomColumn('sites')) {
            $row = DB::table('cables')
                ->select(DB::raw('ST_AsGeoJSON(geom)::json as geo'))
                ->where('id', $id)
                ->first();
            $geometry = $this->normalizeGeo($row->geo ?? null);
            return $this->isValidGeometry($geometry) ? $geometry : null;
        }

        $row = DB::table('cables')->select('route')->where('id', $id)->first();
        if (!$row) {
            return null;
        }

        $geometry = $this->lineGeometry($row->route);
        return $this->isValidGeometry($geometry) ? $geometry : null;
    }

    private function pointGeometry($lng, $lat): ?array
    {
        if ($lng === null || $lat === null) {
            return null;
        }
        return [
            'type' => 'Point',
            'coordinates' => [(float)$lng, (float)$lat],
        ];
    }

    private function lineGeometry($route): ?array
    {
        if ($route === null) {
            return null;
        }
        $coords = $route;
        if (is_string($coords)) {
            $decoded = json_decode($coords, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $coords = $decoded;
            }
        }
        if (!is_array($coords) || count($coords) < 2) {
            return null;
        }

        $clean = [];
        foreach ($coords as $pair) {
            if (!is_array($pair) || count($pair) < 2) {
                continue;
            }
            $clean[] = [(float)$pair[0], (float)$pair[1]];
        }
        if (count($clean) < 2) {
            return null;
        }

        return [
            'type' => 'LineString',
            'coordinates' => $clean,
        ];
    }

    private function normalizeGeo($value): ?array
    {
        if ($value === null) {
            return null;
        }
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            return json_last_error() === JSON_ERROR_NONE ? $decoded : null;
        }
        if (is_object($value)) {
            return json_decode(json_encode($value), true);
        }

        return is_array($value) ? $value : null;
    }

    private function isValidGeometry(?array $geometry): bool
    {
        if (!$geometry || !isset($geometry['type'])) {
            return false;
        }
        if ($geometry['type'] === 'GeometryCollection') {
            return isset($geometry['geometries']) && is_array($geometry['geometries']);
        }

        return isset($geometry['coordinates']);
    }

    private function fiberClosureIds(int $fiberId): array
    {
        return DB::table('closure_fibers')
            ->where('fiber_id', $fiberId)
            ->pluck('closure_id')
            ->all();
    }

    private function closureFiberIds(int $closureId): array
    {
        return DB::table('closure_fibers')
            ->where('closure_id', $closureId)
            ->pluck('fiber_id')
            ->all();
    }

    private function closureSplitterIds(int $closureId): array
    {
        return Splitter::where('closure_id', $closureId)->pluck('id')->all();
    }

    private function fiberCableId(int $fiberId): ?int
    {
        $fiber = Fiber::select('cable_id')->find($fiberId);
        if (!$fiber || !$fiber->cable_id) {
            return null;
        }
        return (int)$fiber->cable_id;
    }
}
