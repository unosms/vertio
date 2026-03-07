<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cable;
use App\Models\Connection;
use App\Services\CableFiberVisibilityService;
use App\Models\Tower;
use App\Support\AssetName;
use App\Support\Gis;
use App\Support\NodeRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class TowerController extends Controller
{
    public function show(Tower $tower)
    {
        $fiberVisibility = app(CableFiberVisibilityService::class);
        $tower->load(['closures.splitters.ports', 'closures.fibers.tube.cable']);

        $closureIds = $tower->closures->pluck('id')->all();
        $closureFiberIds = $closureIds
            ? DB::table('closure_fibers')
                ->whereIn('closure_id', $closureIds)
                ->pluck('fiber_id')
                ->all()
            : [];
        $closureCableIds = $tower->closures
            ->flatMap(fn($closure) => $closure->fibers->pluck('cable_id'))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $endpointCableIds = Cable::query()
            ->where(function ($query) use ($tower) {
                $query->where('a_type', 'TOWER')
                    ->where('a_id', $tower->id);
            })
            ->orWhere(function ($query) use ($tower) {
                $query->where('b_type', 'TOWER')
                    ->where('b_id', $tower->id);
            })
            ->pluck('id')
            ->all();
        $segmentCableIds = DB::table('cable_segments')
            ->where(function ($query) use ($tower) {
                $query->where('from_type', 'TOWER')
                    ->where('from_id', $tower->id);
            })
            ->orWhere(function ($query) use ($tower) {
                $query->where('to_type', 'TOWER')
                    ->where('to_id', $tower->id);
            })
            ->pluck('cable_id')
            ->all();
        $allCableIds = array_values(
            array_unique(
                array_merge($closureCableIds, $endpointCableIds, $segmentCableIds),
            ),
        );
        $cables = $allCableIds
            ? Cable::query()
                ->whereIn('id', $allCableIds)
                ->with([
                    'fibers' => fn($query) => $query
                        ->orderBy('fiber_no')
                        ->with('tube'),
                ])
                ->orderBy('id')
                ->get()
            : collect();
        $cableFiberIds = $cables
            ->flatMap(fn($cable) => $cable->fibers->pluck('id'))
            ->unique()
            ->values()
            ->all();
        $fiberClosureRows = $cableFiberIds
            ? DB::table('closure_fibers')
                ->whereIn('fiber_id', $cableFiberIds)
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->get(['fiber_id', 'closure_id'])
            : collect();
        $fiberClosureMap = [];
        $fiberClosureIdsMap = [];
        foreach ($fiberClosureRows as $row) {
            $fiberId = (int) $row->fiber_id;
            $closureId = (int) $row->closure_id;
            if (!isset($fiberClosureMap[$fiberId])) {
                $fiberClosureMap[$fiberId] = $closureId;
            }
            if (!isset($fiberClosureIdsMap[$fiberId])) {
                $fiberClosureIdsMap[$fiberId] = [];
            }
            if (!in_array($closureId, $fiberClosureIdsMap[$fiberId], true)) {
                $fiberClosureIdsMap[$fiberId][] = $closureId;
            }
        }
        $fiberIds = array_values(
            array_unique(array_merge($closureFiberIds, $cableFiberIds)),
        );
        $splitterPortIds = $closureIds
            ? DB::table('splitter_ports')
                ->join('splitters', 'splitters.id', '=', 'splitter_ports.splitter_id')
                ->whereIn('splitters.closure_id', $closureIds)
                ->pluck('splitter_ports.id')
                ->all()
            : [];
        $splitterStrengthByPort = $this->splitterOutputStrengthByPort($closureIds);

        $connections = [];
        if ($fiberIds || $splitterPortIds) {
            $connections = Connection::query()
                ->where(function ($query) use ($fiberIds, $splitterPortIds) {
                    if ($fiberIds) {
                        $query->orWhere(function ($q) use ($fiberIds) {
                            $q->where('a_type', 'FIBER')
                                ->whereIn('a_id', $fiberIds);
                        })->orWhere(function ($q) use ($fiberIds) {
                            $q->where('b_type', 'FIBER')
                                ->whereIn('b_id', $fiberIds);
                        });
                    }
                    if ($splitterPortIds) {
                        $query->orWhere(function ($q) use ($splitterPortIds) {
                            $q->where('a_type', 'SPLITTER_PORT')
                                ->whereIn('a_id', $splitterPortIds);
                        })->orWhere(function ($q) use ($splitterPortIds) {
                            $q->where('b_type', 'SPLITTER_PORT')
                                ->whereIn('b_id', $splitterPortIds);
                        });
                    }
                })
                ->get(['id', 'a_type', 'a_id', 'b_type', 'b_id', 'note', 'color'])
                ->map(function ($conn) {
                    return [
                        'id' => $conn->id,
                        'a_type' => $conn->a_type,
                        'a_id' => (int) $conn->a_id,
                        'b_type' => $conn->b_type,
                        'b_id' => (int) $conn->b_id,
                        'note' => $conn->note,
                        'color' => $conn->color,
                    ];
                })
                ->values();
        }

        $connectedSplitterPortIds = $connections instanceof \Illuminate\Support\Collection
            ? $connections->flatMap(function ($conn) {
                $ids = [];
                if (($conn['a_type'] ?? null) === 'SPLITTER_PORT') {
                    $ids[] = (int) $conn['a_id'];
                }
                if (($conn['b_type'] ?? null) === 'SPLITTER_PORT') {
                    $ids[] = (int) $conn['b_id'];
                }
                return $ids;
            })->filter()->unique()->values()->all()
            : [];
        $splitterIds = $connectedSplitterPortIds
            ? DB::table('splitter_ports')
                ->whereIn('id', $connectedSplitterPortIds)
                ->pluck('splitter_id')
                ->unique()
                ->values()
                ->all()
            : [];
        $splitterPorts = $splitterIds
            ? DB::table('splitter_ports')
                ->whereIn('splitter_id', $splitterIds)
                ->get([
                    'id',
                    'splitter_id',
                    'port_no',
                    'status',
                    'customer_external_id',
                    'customer_name',
                    'customer_username',
                    'customer_status',
                    'customer_assigned_at',
                    'customer_synced_at',
                ])
            : collect();

        $expandedSplitterPortIds = $splitterPorts
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->values()
            ->all();

        if ($fiberIds || $expandedSplitterPortIds) {
            $connections = Connection::query()
                ->where(function ($query) use ($fiberIds, $expandedSplitterPortIds) {
                    if ($fiberIds) {
                        $query->orWhere(function ($q) use ($fiberIds) {
                            $q->where('a_type', 'FIBER')
                                ->whereIn('a_id', $fiberIds);
                        })->orWhere(function ($q) use ($fiberIds) {
                            $q->where('b_type', 'FIBER')
                                ->whereIn('b_id', $fiberIds);
                        });
                    }
                    if ($expandedSplitterPortIds) {
                        $query->orWhere(function ($q) use ($expandedSplitterPortIds) {
                            $q->where('a_type', 'SPLITTER_PORT')
                                ->whereIn('a_id', $expandedSplitterPortIds);
                        })->orWhere(function ($q) use ($expandedSplitterPortIds) {
                            $q->where('b_type', 'SPLITTER_PORT')
                                ->whereIn('b_id', $expandedSplitterPortIds);
                        });
                    }
                })
                ->get(['id', 'a_type', 'a_id', 'b_type', 'b_id', 'note', 'color'])
                ->map(function ($conn) {
                    return [
                        'id' => $conn->id,
                        'a_type' => $conn->a_type,
                        'a_id' => (int) $conn->a_id,
                        'b_type' => $conn->b_type,
                        'b_id' => (int) $conn->b_id,
                        'note' => $conn->note,
                        'color' => $conn->color,
                    ];
                })
                ->values();
        }

        $incomingSegmentRows = $allCableIds
            ? DB::table('cable_segments')
                ->whereIn('cable_id', $allCableIds)
                ->where('to_type', 'TOWER')
                ->where('to_id', $tower->id)
                ->orderByDesc('sequence')
                ->get(['cable_id', 'from_type', 'from_id', 'sequence'])
            : collect();
        $incomingSegmentByCable = [];
        foreach ($incomingSegmentRows as $row) {
            $cableId = (int) $row->cable_id;
            if ($cableId <= 0 || isset($incomingSegmentByCable[$cableId])) {
                continue;
            }
            $incomingSegmentByCable[$cableId] = [
                'from_type' => strtoupper((string) $row->from_type),
                'from_id' => (int) $row->from_id,
            ];
        }
        $outgoingSegmentRows = $allCableIds
            ? DB::table('cable_segments')
                ->whereIn('cable_id', $allCableIds)
                ->where('from_type', 'TOWER')
                ->where('from_id', $tower->id)
                ->orderByDesc('sequence')
                ->get(['cable_id', 'to_type', 'to_id', 'sequence'])
            : collect();
        $outgoingSegmentByCable = [];
        foreach ($outgoingSegmentRows as $row) {
            $cableId = (int) $row->cable_id;
            if ($cableId <= 0 || isset($outgoingSegmentByCable[$cableId])) {
                continue;
            }
            $outgoingSegmentByCable[$cableId] = [
                'to_type' => strtoupper((string) $row->to_type),
                'to_id' => (int) $row->to_id,
            ];
        }

        return response()->json([
            'id' => $tower->id,
            'name' => $tower->name,
            'description' => $tower->description,
            'connections' => $connections,
            'splitter_ports' => $splitterPorts->map(fn($port) => [
                'id' => (int) $port->id,
                'splitter_id' => (int) $port->splitter_id,
                'port_no' => (int) $port->port_no,
                'status' => $port->status,
                'strength_percent' => $splitterStrengthByPort[(int) $port->id] ?? null,
                'customer' => [
                    'external_id' => $port->customer_external_id,
                    'name' => $port->customer_name,
                    'username' => $port->customer_username,
                    'status' => $port->customer_status,
                    'assigned_at' => $port->customer_assigned_at,
                    'synced_at' => $port->customer_synced_at,
                ],
            ])->values(),
            'cables' => $cables->map(function ($cable) use ($tower, $fiberClosureMap, $fiberClosureIdsMap, $incomingSegmentByCable, $outgoingSegmentByCable, $fiberVisibility) {
                $visibleFibers = $fiberVisibility->filterFibersForAsset(
                    $cable->fibers,
                    (int) $cable->id,
                    'TOWER',
                    (int) $tower->id,
                );
                $fibers = $visibleFibers->map(function ($fiber) use ($cable, $fiberClosureMap, $fiberClosureIdsMap) {
                    return [
                        'id' => $fiber->id,
                        'fiber_no' => $fiber->fiber_no,
                        'color' => $fiber->color,
                        'status' => $fiber->status,
                        'tube_id' => $fiber->tube_id,
                        'tube_no' => $fiber->tube ? $fiber->tube->tube_no : null,
                        'closure_id' => $fiberClosureMap[$fiber->id] ?? null,
                        'closure_ids' => $fiberClosureIdsMap[$fiber->id] ?? [],
                        'cable_id' => $cable->id,
                        'cable_name' => $cable->name,
                    ];
                })->values();
                $incomingSegment = $incomingSegmentByCable[(int) $cable->id] ?? null;
                $isIncomingEndpoint =
                    strtoupper((string) $cable->b_type) === 'TOWER' &&
                    (int) $cable->b_id === (int) $tower->id;
                $incomingToTower = $isIncomingEndpoint || !!$incomingSegment;
                $incomingFromType = $incomingSegment['from_type'] ?? (
                    $isIncomingEndpoint ? strtoupper((string) $cable->a_type) : null
                );
                $incomingFromId = $incomingSegment['from_id'] ?? (
                    $isIncomingEndpoint ? (int) $cable->a_id : null
                );
                $outgoingSegment = $outgoingSegmentByCable[(int) $cable->id] ?? null;

                return [
                    'id' => $cable->id,
                    'name' => $cable->name,
                    'fiber_count' => $cable->fiber_count,
                    'tube_count' => $cable->tube_count,
                    'a_type' => $cable->a_type,
                    'a_id' => $cable->a_id,
                    'b_type' => $cable->b_type,
                    'b_id' => $cable->b_id,
                    'incoming_to_tower' => $incomingToTower,
                    'incoming_from_type' => $incomingFromType,
                    'incoming_from_id' => $incomingFromId,
                    'outgoing_to_type' => $outgoingSegment['to_type'] ?? null,
                    'outgoing_to_id' => $outgoingSegment['to_id'] ?? null,
                    'fibers' => $fibers,
                ];
            })->values(),
            'closures' => $tower->closures->map(function ($closure) use ($splitterStrengthByPort) {
                return [
                    'id' => $closure->id,
                    'name' => $closure->name,
                    'type' => $closure->type,
                    'fibers' => $closure->fibers->map(function ($fiber) {
                        return [
                            'id' => $fiber->id,
                            'fiber_no' => $fiber->fiber_no,
                            'color' => $fiber->color,
                            'status' => $fiber->status,
                            'tube_no' => $fiber->tube ? $fiber->tube->tube_no : null,
                            'cable_id' => $fiber->cable_id,
                            'cable_name' => $fiber->tube?->cable?->name,
                        ];
                    })->values(),
                    'splitters' => $closure->splitters->map(function ($splitter) use ($splitterStrengthByPort) {
                        return [
                            'id' => $splitter->id,
                            'ratio' => $splitter->ratio,
                            'in_port_label' => $splitter->in_port_label,
                            'ports' => $splitter->ports->map(fn($port) => [
                                'id' => $port->id,
                                'port_no' => $port->port_no,
                                'status' => $port->status,
                                'strength_percent' => $splitterStrengthByPort[(int) $port->id] ?? null,
                                'customer' => [
                                    'external_id' => $port->customer_external_id,
                                    'name' => $port->customer_name,
                                    'username' => $port->customer_username,
                                    'status' => $port->customer_status,
                                    'assigned_at' => $port->customer_assigned_at,
                                    'synced_at' => $port->customer_synced_at,
                                ],
                            ])->values(),
                        ];
                    })->values(),
                ];
            })->values(),
        ]);
    }

    public function cableFibers(Tower $tower, Cable $cable)
    {
        $fiberVisibility = app(CableFiberVisibilityService::class);
        $towerId = (int) $tower->id;
        $isIncomingEndpoint =
            strtoupper((string) $cable->b_type) === 'TOWER' &&
            (int) $cable->b_id === $towerId;
        $incomingSegment = DB::table('cable_segments')
            ->where('cable_id', $cable->id)
            ->where('to_type', 'TOWER')
            ->where('to_id', $towerId)
            ->orderByDesc('sequence')
            ->first(['from_type', 'from_id']);
        $isIncomingSegment = !!$incomingSegment;

        if (!$isIncomingEndpoint && !$isIncomingSegment) {
            return response()->json([
                'message' => 'Cable is not incoming to this tower.',
            ], 404);
        }

        $cable->load([
            'tubes' => fn($query) => $query->orderBy('tube_no'),
            'fibers' => fn($query) => $query->orderBy('fiber_no')->with('tube'),
        ]);

        $fibers = $fiberVisibility->filterFibersForAsset(
            $cable->fibers->values(),
            (int) $cable->id,
            'TOWER',
            $towerId,
        );
        $allFiberIds = $fibers
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->filter(fn($id) => $id > 0)
            ->values()
            ->all();

        $towerClosureSet = array_flip(
            DB::table('closures')
                ->where('tower_id', $towerId)
                ->pluck('id')
                ->map(fn($id) => (int) $id)
                ->filter(fn($id) => $id > 0)
                ->values()
                ->all(),
        );

        $closureIdsByFiber = [];
        if ($allFiberIds) {
            $closureRows = DB::table('closure_fibers')
                ->whereIn('fiber_id', $allFiberIds)
                ->get(['fiber_id', 'closure_id']);
            foreach ($closureRows as $row) {
                $fiberId = (int) $row->fiber_id;
                $closureId = (int) $row->closure_id;
                if (!isset($closureIdsByFiber[$fiberId])) {
                    $closureIdsByFiber[$fiberId] = [];
                }
                if (!in_array($closureId, $closureIdsByFiber[$fiberId], true)) {
                    $closureIdsByFiber[$fiberId][] = $closureId;
                }
            }
        }

        $peerTypesByFiber = [];
        if ($allFiberIds) {
            $connectionRows = Connection::query()
                ->where(function ($query) use ($allFiberIds) {
                    $query->where(function ($q) use ($allFiberIds) {
                        $q->where('a_type', 'FIBER')
                            ->whereIn('a_id', $allFiberIds);
                    })->orWhere(function ($q) use ($allFiberIds) {
                        $q->where('b_type', 'FIBER')
                            ->whereIn('b_id', $allFiberIds);
                    });
                })
                ->get(['a_type', 'a_id', 'b_type', 'b_id']);
            foreach ($connectionRows as $row) {
                $aType = strtoupper((string) $row->a_type);
                $bType = strtoupper((string) $row->b_type);
                $aId = (int) $row->a_id;
                $bId = (int) $row->b_id;
                if ($aType === 'FIBER') {
                    if (!isset($peerTypesByFiber[$aId])) {
                        $peerTypesByFiber[$aId] = [];
                    }
                    if ($bType !== '' && !in_array($bType, $peerTypesByFiber[$aId], true)) {
                        $peerTypesByFiber[$aId][] = $bType;
                    }
                }
                if ($bType === 'FIBER') {
                    if (!isset($peerTypesByFiber[$bId])) {
                        $peerTypesByFiber[$bId] = [];
                    }
                    if ($aType !== '' && !in_array($aType, $peerTypesByFiber[$bId], true)) {
                        $peerTypesByFiber[$bId][] = $aType;
                    }
                }
            }
        }

        $fibers = $fibers->filter(function ($fiber) {
            return (int) ($fiber->id ?? 0) > 0;
        })->values();

        $tubeMetaByNo = [];
        foreach ($cable->tubes->sortBy('tube_no')->values() as $tube) {
            $tubeNo = (int) ($tube->tube_no ?? 0);
            if ($tubeNo <= 0 || isset($tubeMetaByNo[$tubeNo])) {
                continue;
            }
            $tubeMetaByNo[$tubeNo] = [
                'color' => (string) ($tube->color ?? ''),
            ];
        }

        $declaredTubeCount = max(
            1,
            (int) ($cable->tube_count ?: (count($tubeMetaByNo) ?: 1)),
        );
        $declaredFiberCount = max(
            1,
            (int) ($cable->fiber_count ?: ($fibers->count() ?: 1)),
        );
        $fallbackCoresPerTube = (int) ceil($declaredFiberCount / $declaredTubeCount);
        $groupedFibersByTubeNo = [];
        foreach ($fibers->values() as $index => $fiber) {
            $tubeNo = (int) ($fiber->tube?->tube_no ?? 0);
            if ($tubeNo <= 0) {
                $fiberNo = (int) ($fiber->fiber_no ?? 0);
                if ($fiberNo <= 0) {
                    $fiberNo = $index + 1;
                }
                $tubeNo = (int) floor(($fiberNo - 1) / max(1, $fallbackCoresPerTube)) + 1;
                $tubeNo = min($declaredTubeCount, max(1, $tubeNo));
            }
            if (!isset($groupedFibersByTubeNo[$tubeNo])) {
                $groupedFibersByTubeNo[$tubeNo] = [];
            }
            $groupedFibersByTubeNo[$tubeNo][] = $fiber;
        }
        foreach ($groupedFibersByTubeNo as $tubeNo => $tubeFibers) {
            usort($tubeFibers, function ($left, $right) {
                return (int) ($left->fiber_no ?? 0) <=> (int) ($right->fiber_no ?? 0);
            });
            $groupedFibersByTubeNo[$tubeNo] = $tubeFibers;
        }
        $tubeNos = array_values(array_unique(array_merge(
            array_keys($tubeMetaByNo),
            array_keys($groupedFibersByTubeNo),
        )));
        sort($tubeNos, SORT_NUMERIC);

        $tubeRows = [];
        $flatRows = [];
        foreach ($tubeNos as $tubeNo) {
            $tubeColor = (string) ($tubeMetaByNo[$tubeNo]['color'] ?? '');
            $tubeFibers = $groupedFibersByTubeNo[$tubeNo] ?? [];
            $coreRows = [];
            foreach (array_values($tubeFibers) as $index => $fiber) {
                $fiberId = (int) ($fiber->id ?? 0);
                $coreIndex = $index + 1;
                $peerTypes = $peerTypesByFiber[$fiberId] ?? [];
                $closureIds = $closureIdsByFiber[$fiberId] ?? [];
                $status = $this->mapFiberDisplayStatus(
                    $fiber->status,
                    $peerTypes,
                    $closureIds,
                    $towerClosureSet,
                );
                $row = [
                    'fiberId' => $fiberId,
                    'fiber_no' => (int) ($fiber->fiber_no ?? 0),
                    'tubeIndex' => $tubeNo,
                    'tube_no' => $tubeNo,
                    'tubeColor' => $tubeColor !== '' ? $tubeColor : null,
                    'coreIndex' => $coreIndex,
                    'core_no' => $coreIndex,
                    'coreColor' => $fiber->color,
                    'color' => $fiber->color,
                    'status' => $status,
                    'isConnected' => count($peerTypes) > 0,
                ];
                $coreRows[] = $row;
                $flatRows[] = $row;
            }
            $tubeRows[] = [
                'tubeIndex' => $tubeNo,
                'tube_no' => $tubeNo,
                'tubeColor' => $tubeColor !== '' ? $tubeColor : null,
                'color' => $tubeColor !== '' ? $tubeColor : null,
                'cores' => $coreRows,
            ];
        }

        $coreCountsByTube = array_map(
            fn($tube) => count($tube['cores'] ?? []),
            $tubeRows,
        );
        $coreCountsByTube = array_values(array_filter(
            $coreCountsByTube,
            fn($count) => is_int($count) && $count > 0,
        ));
        $uniqueCoreCounts = array_values(array_unique($coreCountsByTube));
        $coresPerTube = count($uniqueCoreCounts) === 1
            ? (int) $uniqueCoreCounts[0]
            : null;

        $fromType = $isIncomingEndpoint
            ? strtoupper((string) $cable->a_type)
            : strtoupper((string) ($incomingSegment->from_type ?? $cable->a_type));
        $fromId = $isIncomingEndpoint
            ? (int) $cable->a_id
            : (int) ($incomingSegment->from_id ?? $cable->a_id);

        return response()->json([
            'tower_id' => $towerId,
            'cable' => [
                'id' => (int) $cable->id,
                'name' => $cable->name,
                'fiber_count' => (int) ($cable->fiber_count ?? count($flatRows)),
                'tube_count' => (int) ($cable->tube_count ?? count($tubeRows)),
                'specs' => [
                    'tube_count' => (int) ($cable->tube_count ?? count($tubeRows)),
                    'fiber_count' => (int) ($cable->fiber_count ?? count($flatRows)),
                    'cores_per_tube' => $coresPerTube,
                ],
                'from' => [
                    'type' => $fromType,
                    'id' => $fromId,
                    'name' => $this->resolveAssetNameByType($fromType, $fromId),
                ],
                'to' => [
                    'type' => 'TOWER',
                    'id' => $towerId,
                    'name' => $tower->name,
                ],
            ],
            'tubes' => $tubeRows,
            'fibers' => $flatRows,
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255', Rule::unique('towers', 'name')],
            'description' => ['nullable', 'string', 'max:2000'],
            'lng'  => ['required', 'numeric'],
            'lat'  => ['required', 'numeric'],
        ], [
            'lng.required' => 'lng is required',
            'lng.numeric' => 'lng must be numeric',
            'lat.required' => 'lat is required',
            'lat.numeric' => 'lat must be numeric',
        ]);

        $lng = (float)$data['lng'];
        $lat = (float)$data['lat'];

        $tower = new Tower();
        $providedName = trim((string) ($data['name'] ?? ''));
        $tower->name = $providedName !== ''
            ? $providedName
            : AssetName::nextUniqueForTable('towers', 'TWR');
        $tower->description = $data['description'] ?? null;
        $driver = DB::getDriverName();
        if ($driver === 'pgsql') {
            $tower->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt($lng, $lat) . "', 4326)");
        } else {
            $tower->lng = $lng;
            $tower->lat = $lat;
        }
        $tower->save();
        NodeRegistry::syncLegacyNode(
            'TOWER',
            (int) $tower->id,
            (string) $tower->name,
            $lng,
            $lat,
            ['description' => $tower->description],
        );

        return response()->json(['id' => $tower->id], 201);
    }

    public function update(Request $request, Tower $tower)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:255', Rule::unique('towers', 'name')->ignore($tower->id)],
            'lng'  => ['required', 'numeric'],
            'lat'  => ['required', 'numeric'],
            'description' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ], [
            'lng.required' => 'lng is required',
            'lng.numeric' => 'lng must be numeric',
            'lat.required' => 'lat is required',
            'lat.numeric' => 'lat must be numeric',
        ]);

        $lng = (float)$data['lng'];
        $lat = (float)$data['lat'];

        $driver = DB::getDriverName();
        if ($driver === 'pgsql') {
            $tower->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt($lng, $lat) . "', 4326)");
        } else {
            $tower->lng = $lng;
            $tower->lat = $lat;
        }
        if (array_key_exists('description', $data)) {
            $tower->description = $data['description'];
        }
        if (array_key_exists('name', $data)) {
            $name = trim((string) ($data['name'] ?? ''));
            if ($name !== '') {
                $tower->name = $name;
            }
        }

        $tower->save();
        NodeRegistry::syncLegacyNode(
            'TOWER',
            (int) $tower->id,
            (string) $tower->name,
            $lng,
            $lat,
            ['description' => $tower->description],
        );

        return response()->json(['ok' => true]);
    }

    public function destroy(Tower $tower)
    {
        Cable::deleteAttachedTo('TOWER', $tower->id);
        $portIds = DB::table('splitter_ports')
            ->join('splitters', 'splitters.id', '=', 'splitter_ports.splitter_id')
            ->join('closures', 'closures.id', '=', 'splitters.closure_id')
            ->where('closures.tower_id', $tower->id)
            ->pluck('splitter_ports.id')
            ->all();

        Connection::deleteForTypeIds('SPLITTER_PORT', $portIds);

        $fiberIds = DB::table('closure_fibers')
            ->join('closures', 'closures.id', '=', 'closure_fibers.closure_id')
            ->where('closures.tower_id', $tower->id)
            ->pluck('closure_fibers.fiber_id')
            ->all();
        Connection::deleteForTypeIds('FIBER', $fiberIds);
        NodeRegistry::deleteLegacyNode('TOWER', (int) $tower->id);
        $tower->delete();

        return response()->json(['ok' => true]);
    }

    private function mapFiberDisplayStatus(
        ?string $status,
        array $peerTypes,
        array $closureIds,
        array $towerClosureSet,
    ): string {
        $normalizedStatus = strtoupper(trim((string) $status));

        $hasFiberPeer = false;
        $hasNonFiberPeer = false;
        foreach ($peerTypes as $peerType) {
            $type = strtoupper((string) $peerType);
            if ($type === 'FIBER') {
                $hasFiberPeer = true;
            } elseif ($type !== '') {
                $hasNonFiberPeer = true;
            }
        }
        if ($hasFiberPeer) {
            return 'SPLICED';
        }
        if ($hasNonFiberPeer) {
            if (in_array($normalizedStatus, ['DROPPED', 'DROP', 'DROPPED_FIBER'], true)) {
                return 'DROPPED';
            }
            return 'OCCUPIED';
        }

        if (in_array($normalizedStatus, ['AVAILABLE', 'OCCUPIED', 'DROPPED', 'SPLICED', 'RESERVED'], true)) {
            return $normalizedStatus;
        }
        if (in_array($normalizedStatus, ['DROP', 'DROPPED_FIBER'], true)) {
            return 'DROPPED';
        }
        if (in_array($normalizedStatus, ['USED', 'BUSY'], true)) {
            return 'OCCUPIED';
        }

        $hasClosureAssignment = false;
        $hasTowerClosureAssignment = false;
        foreach ($closureIds as $closureId) {
            $parsedClosureId = (int) $closureId;
            if ($parsedClosureId <= 0) {
                continue;
            }
            $hasClosureAssignment = true;
            if (isset($towerClosureSet[$parsedClosureId])) {
                $hasTowerClosureAssignment = true;
                break;
            }
        }
        if ($hasTowerClosureAssignment) {
            return 'RESERVED';
        }
        if ($hasClosureAssignment) {
            if (in_array($normalizedStatus, ['DROPPED', 'DROP', 'DROPPED_FIBER'], true)) {
                return 'DROPPED';
            }
            return 'AVAILABLE';
        }

        return 'AVAILABLE';
    }

    private function resolveAssetNameByType(string $type, int $id): ?string
    {
        if ($id <= 0) {
            return null;
        }
        $normalizedType = strtoupper(trim($type));
        if ($normalizedType === 'SITE') {
            return DB::table('sites')->where('id', $id)->value('name');
        }
        if ($normalizedType === 'TOWER') {
            return DB::table('towers')->where('id', $id)->value('name');
        }
        if ($normalizedType === 'MANHOLE') {
            return DB::table('manholes')->where('id', $id)->value('name');
        }
        if ($normalizedType === 'BUILDING') {
            return DB::table('buildings')->where('id', $id)->value('name');
        }

        return null;
    }

    private function splitterOutputStrengthByPort(array $closureIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map(fn($id) => (int) $id, $closureIds),
            fn($id) => $id > 0,
        )));
        if (!$ids) {
            return [];
        }

        $rows = DB::table('splitter_mappings')
            ->join('splitters', 'splitters.id', '=', 'splitter_mappings.splitter_id')
            ->whereIn('splitters.closure_id', $ids)
            ->orderByDesc('splitter_mappings.updated_at')
            ->orderByDesc('splitter_mappings.id')
            ->get(['splitter_mappings.output_port_id', 'splitter_mappings.notes']);

        $map = [];
        foreach ($rows as $row) {
            $portId = (int) ($row->output_port_id ?? 0);
            if ($portId <= 0 || isset($map[$portId])) {
                continue;
            }
            $percent = $this->extractStrengthPercent($row->notes ?? null);
            if ($percent === null) {
                continue;
            }
            $map[$portId] = $percent;
        }

        return $map;
    }

    private function extractStrengthPercent(?string $note): ?float
    {
        $text = trim((string) $note);
        if ($text === '') {
            return null;
        }
        if (!preg_match('/(\d+(?:\.\d+)?)\s*%/', $text, $matches)) {
            return null;
        }

        $value = (float) $matches[1];
        if ($value < 0 || $value > 100) {
            return null;
        }

        return $value;
    }
}
