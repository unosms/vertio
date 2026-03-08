<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cable;
use App\Models\Connection;
use App\Models\Manhole;
use App\Services\CableFiberVisibilityService;
use App\Support\AssetName;
use App\Support\Gis;
use App\Support\NodeRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ManholeController extends Controller
{
    public function show(Manhole $manhole)
    {
        $fiberVisibility = app(CableFiberVisibilityService::class);
        $manhole->load(['closures.splitters.ports', 'closures.fibers.tube.cable']);

        $closureIds = $manhole->closures->pluck('id')->all();
        $closureFiberIds = $closureIds
            ? DB::table('closure_fibers')
                ->whereIn('closure_id', $closureIds)
                ->pluck('fiber_id')
                ->all()
            : [];
        $closureCableIds = $manhole->closures
            ->flatMap(fn($closure) => $closure->fibers->pluck('cable_id'))
            ->filter()
            ->unique()
            ->values()
            ->all();
        $endpointCableIds = Cable::query()
            ->where(function ($query) use ($manhole) {
                $query->where('a_type', 'MANHOLE')
                    ->where('a_id', $manhole->id);
            })
            ->orWhere(function ($query) use ($manhole) {
                $query->where('b_type', 'MANHOLE')
                    ->where('b_id', $manhole->id);
            })
            ->pluck('id')
            ->all();
        $segmentCableIds = DB::table('cable_segments')
            ->where(function ($query) use ($manhole) {
                $query->where('from_type', 'MANHOLE')
                    ->where('from_id', $manhole->id);
            })
            ->orWhere(function ($query) use ($manhole) {
                $query->where('to_type', 'MANHOLE')
                    ->where('to_id', $manhole->id);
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
        $outgoingSegmentRows = $allCableIds
            ? DB::table('cable_segments')
                ->whereIn('cable_id', $allCableIds)
                ->where('from_type', 'MANHOLE')
                ->where('from_id', $manhole->id)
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
            'id' => $manhole->id,
            'name' => $manhole->name,
            'description' => $manhole->description,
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
            'cables' => $cables->map(function ($cable) use ($fiberClosureMap, $fiberClosureIdsMap, $fiberVisibility, $manhole, $outgoingSegmentByCable) {
                $visibleFibers = $fiberVisibility->filterFibersForAsset(
                    $cable->fibers,
                    (int) $cable->id,
                    'MANHOLE',
                    (int) $manhole->id,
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

                return [
                    'id' => $cable->id,
                    'name' => $cable->name,
                    'fiber_count' => $cable->fiber_count,
                    'tube_count' => $cable->tube_count,
                    'cable_type' => $cable->cable_type,
                    'a_type' => $cable->a_type,
                    'a_id' => $cable->a_id,
                    'b_type' => $cable->b_type,
                    'b_id' => $cable->b_id,
                    'outgoing_to_type' => $outgoingSegmentByCable[(int) $cable->id]['to_type'] ?? null,
                    'outgoing_to_id' => $outgoingSegmentByCable[(int) $cable->id]['to_id'] ?? null,
                    'fibers' => $fibers,
                ];
            })->values(),
            'closures' => $manhole->closures->map(function ($closure) use ($splitterStrengthByPort) {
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

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255', Rule::unique('manholes', 'name')],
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

        $m = new Manhole();
        $providedName = trim((string) ($data['name'] ?? ''));
        $m->name = $providedName !== ''
            ? $providedName
            : AssetName::nextUniqueForTable('manholes', 'MAN');
        $m->description = $data['description'] ?? null;
        if (Gis::usesGeomColumn('manholes')) {
            $m->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt($lng, $lat) . "', 4326)");
        } else {
            $m->lng = $lng;
            $m->lat = $lat;
        }
        $m->save();
        NodeRegistry::syncLegacyNode(
            'MANHOLE',
            (int) $m->id,
            (string) $m->name,
            $lng,
            $lat,
            ['description' => $m->description],
        );

        return response()->json(['id' => $m->id], 201);
    }

    public function update(Request $request, Manhole $manhole)
    {
        $data = $request->validate([
            'name' => ['sometimes', 'nullable', 'string', 'max:255', Rule::unique('manholes', 'name')->ignore($manhole->id)],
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

        if (Gis::usesGeomColumn('manholes')) {
            $manhole->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt($lng, $lat) . "', 4326)");
        } else {
            $manhole->lng = $lng;
            $manhole->lat = $lat;
        }
        if (array_key_exists('description', $data)) {
            $manhole->description = $data['description'];
        }
        if (array_key_exists('name', $data)) {
            $name = trim((string) ($data['name'] ?? ''));
            if ($name !== '') {
                $manhole->name = $name;
            }
        }

        $manhole->save();
        NodeRegistry::syncLegacyNode(
            'MANHOLE',
            (int) $manhole->id,
            (string) $manhole->name,
            $lng,
            $lat,
            ['description' => $manhole->description],
        );

        return response()->json(['ok' => true]);
    }

    public function destroy(Manhole $manhole)
    {
        Cable::deleteAttachedTo('MANHOLE', $manhole->id);
        $portIds = DB::table('splitter_ports')
            ->join('splitters', 'splitters.id', '=', 'splitter_ports.splitter_id')
            ->join('closures', 'closures.id', '=', 'splitters.closure_id')
            ->where('closures.manhole_id', $manhole->id)
            ->pluck('splitter_ports.id')
            ->all();

        Connection::deleteForTypeIds('SPLITTER_PORT', $portIds);

        $fiberIds = DB::table('closure_fibers')
            ->join('closures', 'closures.id', '=', 'closure_fibers.closure_id')
            ->where('closures.manhole_id', $manhole->id)
            ->pluck('closure_fibers.fiber_id')
            ->all();
        Connection::deleteForTypeIds('FIBER', $fiberIds);
        NodeRegistry::deleteLegacyNode('MANHOLE', (int) $manhole->id);
        $manhole->delete();

        return response()->json(['ok' => true]);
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
