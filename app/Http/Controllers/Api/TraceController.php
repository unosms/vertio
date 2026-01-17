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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TraceController extends Controller
{
    private const TRACE_TYPES = [
        'FIBER',
        'ODF_PORT',
        'SPLITTER_PORT',
        'BUILDING',
        'CABLE',
        'MANHOLE',
        'SITE',
        'OLT_PORT',
        'SPLITTER',
    ];

    private array $neighborCache = [];
    private array $labelCache = [];

    public function trace(Request $request)
    {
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

        $path = array_map(function ($key) {
            $node = $this->parseKey($key);
            return [
                'type' => $node['type'],
                'id' => $node['id'],
                'label' => $this->labelFor($node['type'], $node['id']),
            ];
        }, $pathKeys);

        $cableIds = [];
        foreach ($path as $node) {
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

        return response()->json([
            'path' => $path,
            'cables' => $cableIds,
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
                    ->select('fibers.fiber_no', 'cables.name as cable_name')
                    ->where('fibers.id', $id)
                    ->first();
                if ($fiber) {
                    $label = 'Fiber: ' . $fiber->fiber_no;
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
            case 'SPLITTER_PORT':
                $port = DB::table('splitter_ports')
                    ->join('splitters', 'splitters.id', '=', 'splitter_ports.splitter_id')
                    ->leftJoin('closures', 'closures.id', '=', 'splitters.closure_id')
                    ->leftJoin('manholes', 'manholes.id', '=', 'closures.manhole_id')
                    ->select(
                        'splitter_ports.port_no',
                        'splitters.ratio',
                        'splitters.in_port_label',
                        'closures.name as closure_name',
                        'manholes.name as manhole_name'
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
                    }
                }
                break;
            case 'SPLITTER':
                $splitter = Splitter::find($id);
                if ($splitter) {
                    $label = 'Splitter: ' . $splitter->ratio;
                }
                break;
            case 'OLT_PORT':
                $label = 'OLT Port: ' . $id;
                break;
        }

        $this->labelCache[$key] = $label;

        return $label;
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
