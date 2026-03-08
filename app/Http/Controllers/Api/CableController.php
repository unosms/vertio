<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cable;
use App\Models\CableSegment;
use App\Models\Connection;
use App\Models\ManholeClosure;
use App\Services\CableProvisioner;
use App\Services\TraceService;
use App\Support\AssetName;
use App\Support\Gis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class CableController extends Controller
{
    public function path(Request $request, Cable $cable)
    {
        $data = $request->validate([
            'targetType' => ['required', 'string'],
            'targetId' => ['required', 'integer', 'min:1'],
        ]);

        $targetType = strtoupper($data['targetType']);
        $targetId = (int) $data['targetId'];

        $service = app(TraceService::class);
        $startKey = $service->nearestNodeOfTypes(
            'CABLE',
            (int) $cable->id,
            ['SITE', 'ODF']
        );
        if ($startKey) {
            [$startType, $startId] = explode(':', $startKey, 2);
            $startType = strtoupper($startType);
            $startId = (int) $startId;
        } else {
            $startType = 'CABLE';
            $startId = (int) $cable->id;
        }

        $result = $service->pathBetween(
            $startType,
            $startId,
            $targetType,
            $targetId,
            ['SITE', 'ODF', 'TOWER', 'MANHOLE', 'BUILDING']
        );

        return response()->json($result);
    }
    public function show(Cable $cable)
    {
        $cable->load([
            'tubes' => fn($query) => $query->orderBy('tube_no')->with([
                'fibers' => fn($fiberQuery) => $fiberQuery->orderBy('fiber_no'),
            ]),
            'fibers' => fn($query) => $query->orderBy('fiber_no')->with('tube'),
        ]);

        return response()->json([
            'id' => $cable->id,
            'name' => $cable->name,
            'fiber_count' => $cable->fiber_count,
            'tube_count' => $cable->tube_count,
            'cable_type' => $cable->cable_type,
            'a_type' => $cable->a_type,
            'a_id' => $cable->a_id,
            'b_type' => $cable->b_type,
            'b_id' => $cable->b_id,
            'tubes' => $cable->tubes->map(fn($tube) => [
                'id' => $tube->id,
                'tube_no' => $tube->tube_no,
                'color' => $tube->color,
                'core_count' => $tube->fibers->count(),
                'fibers' => $tube->fibers->map(fn($fiber) => [
                    'id' => $fiber->id,
                    'fiber_no' => $fiber->fiber_no,
                    'color' => $fiber->color,
                    'status' => $fiber->status,
                ])->values(),
            ])->values(),
            'fibers' => $cable->fibers->map(fn($fiber) => [
                'id' => $fiber->id,
                'fiber_no' => $fiber->fiber_no,
                'color' => $fiber->color,
                'status' => $fiber->status,
                'tube_id' => $fiber->tube_id,
                'tube_no' => $fiber->tube ? $fiber->tube->tube_no : null,
            ])->values(),
        ]);
    }

    public function store(Request $request, CableProvisioner $prov)
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:255'],
            'creation_mode' => ['nullable', 'in:segment,peeled'],
            'source_cable_id' => ['nullable', 'integer', 'min:1'],
            'fiber_count' => ['required_without:tubes', 'integer', 'min:1', 'max:1728'],
            'tube_count'  => ['required_without:tubes', 'integer', 'min:1', 'max:144'],
            'tubes' => ['nullable', 'array', 'min:1'],
            'tubes.*.tube_no' => ['required_with:tubes', 'integer', 'min:1', 'max:144'],
            'tubes.*.cores' => ['required_with:tubes', 'integer', 'min:1', 'max:1728'],

            'a.type' => ['required', 'in:SITE,MANHOLE,BUILDING,TOWER'],
            'a.id'   => ['required', 'integer', 'min:1'],
            'b.type' => ['required', 'in:SITE,MANHOLE,BUILDING,TOWER'],
            'b.id'   => ['required', 'integer', 'min:1'],

            'route' => ['required', 'array', 'min:2'],
            'route.*' => ['required', 'array', 'size:2'],
            'route.*.0' => ['required', 'numeric'], // lng
            'route.*.1' => ['required', 'numeric'], // lat
        ], [
            'fiber_count.min' => 'fiber_count must be > 0',
            'tube_count.min' => 'tube_count must be > 0',
        ]);

        if (!empty($data['tubes'])) {
            $tubeNumbers = array_map(
                fn($tube) => (int) $tube['tube_no'],
                $data['tubes'],
            );
            $unique = array_unique($tubeNumbers);
            if (count($unique) !== count($tubeNumbers)) {
                throw ValidationException::withMessages([
                    'tubes' => 'Tube numbers must be unique',
                ]);
            }
            $fiberCount = array_sum(
                array_map(fn($tube) => (int) $tube['cores'], $data['tubes']),
            );
            $tubeCount = count($tubeNumbers);
            if ($tubeCount < 1 || $tubeCount > 144) {
                throw ValidationException::withMessages([
                    'tubes' => 'Tube count must be between 1 and 144',
                ]);
            }
            if ($fiberCount < 1 || $fiberCount > 1728) {
                throw ValidationException::withMessages([
                    'tubes' => 'Total fibers must be between 1 and 1728',
                ]);
            }
            $data['fiber_count'] = $fiberCount;
            $data['tube_count'] = $tubeCount;
        }

        $creationMode = strtolower((string) ($data['creation_mode'] ?? 'segment'));
        $sourceCable = null;
        if ($creationMode === 'peeled') {
            $sourceCableId = (int) ($data['source_cable_id'] ?? 0);
            if ($sourceCableId < 1) {
                throw ValidationException::withMessages([
                    'source_cable_id' => 'source_cable_id is required for peeled mode.',
                ]);
            }

            $sourceCable = Cable::query()
                ->whereKey($sourceCableId)
                ->with([
                    'tubes' => fn($query) => $query
                        ->orderBy('tube_no')
                        ->withCount('fibers'),
                ])
                ->first();
            if (!$sourceCable) {
                throw ValidationException::withMessages([
                    'source_cable_id' => 'Selected source cable was not found.',
                ]);
            }

            $startType = strtoupper((string) ($data['a']['type'] ?? ''));
            $startId = (int) ($data['a']['id'] ?? 0);
            $attachedToStart =
                (
                    strtoupper((string) $sourceCable->a_type) === $startType &&
                    (int) $sourceCable->a_id === $startId
                ) ||
                (
                    strtoupper((string) $sourceCable->b_type) === $startType &&
                    (int) $sourceCable->b_id === $startId
                );
            if (!$attachedToStart) {
                throw ValidationException::withMessages([
                    'source_cable_id' => 'Selected source cable must be attached to the start asset.',
                ]);
            }

            $sourceName = trim((string) $sourceCable->name);
            $data['name'] = $sourceName !== '' ? $sourceName : ('CBL-' . $sourceCable->id);
            $sourceTubes = $sourceCable->tubes ?? collect();
            $tubeLayout = $sourceTubes
                ->map(fn($tube) => [
                    'tube_no' => (int) $tube->tube_no,
                    'cores' => (int) ($tube->fibers_count ?? 0),
                ])
                ->filter(fn($tube) => $tube['tube_no'] > 0 && $tube['cores'] > 0)
                ->values()
                ->all();
            if (!$tubeLayout) {
                throw ValidationException::withMessages([
                    'source_cable_id' => 'Selected source cable has no valid tube/core layout.',
                ]);
            }
            $data['tubes'] = $tubeLayout;
            $data['tube_count'] = count($tubeLayout);
            $data['fiber_count'] = array_sum(
                array_map(fn($tube) => (int) $tube['cores'], $tubeLayout),
            );
        } else {
            $providedName = trim((string) ($data['name'] ?? ''));
            $data['name'] = $providedName !== ''
                ? $providedName
                : AssetName::nextUniqueForTable('cables', 'CBL');
        }
        $data['cable_type'] = $creationMode;

        $cable = $prov->createCable($data, $data['route']);
        if ($creationMode === 'peeled' && $sourceCable) {
            $this->autoSplicePeeledCableFibers($sourceCable, $cable);
        }

        return response()->json(['id' => $cable->id], 201);
    }

    private function autoSplicePeeledCableFibers(Cable $sourceCable, Cable $newCable): void
    {
        $source = Cable::query()
            ->whereKey($sourceCable->id)
            ->with([
                'fibers' => fn($query) => $query->orderBy('fiber_no')->with('tube'),
            ])
            ->first();
        $created = Cable::query()
            ->whereKey($newCable->id)
            ->with([
                'fibers' => fn($query) => $query->orderBy('fiber_no')->with('tube'),
            ])
            ->first();
        if (!$source || !$created) {
            return;
        }

        $sourceBySlot = $this->fiberSlotMapByTubeCore($source);
        $destBySlot = $this->fiberSlotMapByTubeCore($created);
        if (!$sourceBySlot || !$destBySlot) {
            return;
        }

        $sourceName = trim((string) $source->name) ?: ('CBL-' . $source->id);
        $createdName = trim((string) $created->name) ?: ('CBL-' . $created->id);
        $note = 'Peeled splice: ' . $sourceName . ' -> ' . $createdName;

        DB::transaction(function () use ($sourceBySlot, $destBySlot, $note) {
            foreach ($sourceBySlot as $slotKey => $sourceFiber) {
                $destFiber = $destBySlot[$slotKey] ?? null;
                if (!$destFiber) {
                    continue;
                }
                $sourceFiberId = (int) ($sourceFiber->id ?? 0);
                $destFiberId = (int) ($destFiber->id ?? 0);
                if (
                    $sourceFiberId <= 0 ||
                    $destFiberId <= 0 ||
                    $sourceFiberId === $destFiberId
                ) {
                    continue;
                }

                $aId = min($sourceFiberId, $destFiberId);
                $bId = max($sourceFiberId, $destFiberId);
                $exists = Connection::query()
                    ->where('a_type', 'FIBER')
                    ->where('a_id', $aId)
                    ->where('b_type', 'FIBER')
                    ->where('b_id', $bId)
                    ->exists();
                if ($exists) {
                    continue;
                }

                Connection::query()->create([
                    'a_type' => 'FIBER',
                    'a_id' => $aId,
                    'b_type' => 'FIBER',
                    'b_id' => $bId,
                    'note' => $note,
                    'color' => $this->fiberColorToHex($sourceFiber->color ?? null),
                ]);
            }
        });
    }

    private function fiberSlotMapByTubeCore(Cable $cable): array
    {
        $grouped = [];
        foreach ($cable->fibers ?? [] as $fiber) {
            $tubeNo = (int) ($fiber->tube?->tube_no ?? 0);
            if ($tubeNo < 1) {
                continue;
            }
            if (!isset($grouped[$tubeNo])) {
                $grouped[$tubeNo] = [];
            }
            $grouped[$tubeNo][] = $fiber;
        }
        if (!$grouped) {
            return [];
        }

        ksort($grouped, SORT_NUMERIC);
        $slots = [];
        foreach ($grouped as $tubeNo => $fibers) {
            usort(
                $fibers,
                fn($a, $b) => (int) ($a->fiber_no ?? 0) <=> (int) ($b->fiber_no ?? 0),
            );
            foreach (array_values($fibers) as $index => $fiber) {
                $coreNo = $index + 1;
                $slots[$tubeNo . ':' . $coreNo] = $fiber;
            }
        }

        return $slots;
    }

    private function fiberColorToHex($color): ?string
    {
        $normalized = strtolower(trim((string) $color));
        if ($normalized === '') {
            return null;
        }
        $map = [
            'blue' => '#2563eb',
            'orange' => '#f97316',
            'green' => '#22c55e',
            'brown' => '#92400e',
            'slate' => '#64748b',
            'white' => '#f8fafc',
            'red' => '#ef4444',
            'black' => '#111827',
            'yellow' => '#facc15',
            'violet' => '#8b5cf6',
            'rose' => '#f43f5e',
            'aqua' => '#06b6d4',
        ];
        return $map[$normalized] ?? '#38bdf8';
    }

    public function extend(Request $request, Cable $cable)
    {
        $data = $request->validate([
            'from.type' => ['required', 'in:SITE,MANHOLE,BUILDING,TOWER'],
            'from.id' => ['required', 'integer', 'min:1'],
            'to.type' => ['required', 'in:SITE,MANHOLE,BUILDING,TOWER'],
            'to.id' => ['required', 'integer', 'min:1'],
            'route' => ['required', 'array', 'min:2'],
            'route.*' => ['required', 'array', 'size:2'],
            'route.*.0' => ['required', 'numeric'],
            'route.*.1' => ['required', 'numeric'],
            'drop' => ['nullable', 'array'],
            'drop.closure_id' => ['nullable', 'integer', 'min:1'],
            'drop.fiber_ids' => ['nullable', 'array'],
            'drop.fiber_ids.*' => ['integer', 'min:1'],
        ]);

        $fromType = strtoupper($data['from']['type']);
        $fromId = (int) $data['from']['id'];
        $toType = strtoupper($data['to']['type']);
        $toId = (int) $data['to']['id'];
        if ($fromType === $toType && $fromId === $toId) {
            throw ValidationException::withMessages([
                'to.id' => 'End asset must be different from start asset.',
            ]);
        }

        $route = $this->normalizeRoutePoints($data['route']);
        if (count($route) < 2) {
            throw ValidationException::withMessages([
                'route' => 'Route must contain at least 2 valid points.',
            ]);
        }

        $drop = is_array($data['drop'] ?? null) ? $data['drop'] : null;
        $dropClosureId = isset($drop['closure_id']) ? (int) $drop['closure_id'] : null;
        $dropFiberIds = collect($drop['fiber_ids'] ?? [])
            ->map(fn($id) => (int) $id)
            ->filter(fn($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        DB::transaction(function () use (
            $cable,
            $fromType,
            $fromId,
            $toType,
            $toId,
            $route,
            $dropClosureId,
            $dropFiberIds,
        ) {
            $lockedCable = Cable::query()
                ->whereKey($cable->id)
                ->lockForUpdate()
                ->firstOrFail();

            $currentEndType = strtoupper((string) $lockedCable->b_type);
            $currentEndId = (int) $lockedCable->b_id;
            if ($currentEndType !== $fromType || $currentEndId !== $fromId) {
                throw ValidationException::withMessages([
                    'from.id' => 'Cable can only be continued from its current endpoint.',
                ]);
            }

            $cableFiberIds = DB::table('fibers')
                ->where('cable_id', $lockedCable->id)
                ->pluck('id')
                ->map(fn($id) => (int) $id)
                ->values()
                ->all();
            if ($dropFiberIds) {
                $matchedFiberIds = array_values(
                    array_intersect($cableFiberIds, $dropFiberIds),
                );
                if (count($matchedFiberIds) !== count($dropFiberIds)) {
                    throw ValidationException::withMessages([
                        'drop.fiber_ids' => 'All dropped fibers must belong to the selected cable.',
                    ]);
                }
            }

            $sourceClosureIds = $this->closureIdsForHost($fromType, $fromId);
            $heldLocalFiberIds = $this->splitterInputFiberIdsForCable(
                $cableFiberIds,
                $sourceClosureIds,
            );
            if ($dropFiberIds && $heldLocalFiberIds) {
                $blockedDropIds = array_values(
                    array_intersect($dropFiberIds, $heldLocalFiberIds),
                );
                if ($blockedDropIds) {
                    throw ValidationException::withMessages([
                        'drop.fiber_ids' => 'Cores feeding a local splitter input are held in this asset and cannot be re-dropped during continuation.',
                    ]);
                }
            }
            if ($dropFiberIds && $sourceClosureIds) {
                $assignedOutsideSource = DB::table('closure_fibers')
                    ->whereIn('fiber_id', $dropFiberIds)
                    ->whereNotIn('closure_id', $sourceClosureIds)
                    ->exists();
                if ($assignedOutsideSource) {
                    throw ValidationException::withMessages([
                        'drop.fiber_ids' => 'One or more selected fibers are assigned outside this asset.',
                    ]);
                }
            }
            $continuedFiberIds = array_values(
                array_diff($cableFiberIds, $dropFiberIds, $heldLocalFiberIds),
            );

            $lastSegment = DB::table('cable_segments')
                ->where('cable_id', $lockedCable->id)
                ->orderByDesc('sequence')
                ->lockForUpdate()
                ->first(['sequence']);
            $maxSequence = (int) ($lastSegment->sequence ?? 0);
            if ($maxSequence < 1) {
                CableSegment::create([
                    'cable_id' => $lockedCable->id,
                    'sequence' => 1,
                    'from_type' => strtoupper((string) $lockedCable->a_type),
                    'from_id' => (int) $lockedCable->a_id,
                    'to_type' => $currentEndType,
                    'to_id' => $currentEndId,
                ]);
                $maxSequence = 1;
            }

            CableSegment::create([
                'cable_id' => $lockedCable->id,
                'sequence' => $maxSequence + 1,
                'from_type' => $fromType,
                'from_id' => $fromId,
                'to_type' => $toType,
                'to_id' => $toId,
            ]);

            if ($dropFiberIds) {
                if (!$dropClosureId) {
                    throw ValidationException::withMessages([
                        'drop.closure_id' => 'closure_id is required when dropping fibers.',
                    ]);
                }

                $closure = ManholeClosure::query()->find($dropClosureId);
                if (!$closure) {
                    throw ValidationException::withMessages([
                        'drop.closure_id' => 'Selected box was not found.',
                    ]);
                }
                if (!$this->closureMatchesHost($closure, $fromType, $fromId)) {
                    throw ValidationException::withMessages([
                        'drop.closure_id' => 'Selected box does not belong to this asset.',
                    ]);
                }

                $now = now();
                foreach ($dropFiberIds as $fiberId) {
                    DB::table('closure_fibers')->updateOrInsert(
                        [
                            'closure_id' => $dropClosureId,
                            'fiber_id' => (int) $fiberId,
                        ],
                        [
                            'created_at' => $now,
                            'updated_at' => $now,
                        ],
                    );
                }
                DB::table('fibers')
                    ->whereIn('id', $dropFiberIds)
                    ->update([
                        'status' => 'dropped',
                        'updated_at' => now(),
                    ]);
            }

            if ($continuedFiberIds) {
                DB::table('fibers')
                    ->whereIn('id', $continuedFiberIds)
                    ->where(function ($query) {
                        $query->whereNull('status')
                            ->orWhereRaw("LOWER(status) IN ('dropped', 'drop', 'dropped_fiber')");
                    })
                    ->update([
                        'status' => 'available',
                        'updated_at' => now(),
                    ]);
            }

            $transitionMeta = [
                'from_type' => $fromType,
                'from_id' => $fromId,
                'to_type' => $toType,
                'to_id' => $toId,
            ];
            if ($dropClosureId && $dropClosureId > 0) {
                $transitionMeta['drop_closure_id'] = $dropClosureId;
            }

            if ($continuedFiberIds) {
                $this->recordFiberLifecycleEvents(
                    $continuedFiberIds,
                    (int) $lockedCable->id,
                    'CONTINUE_PASS_THROUGH',
                    $fromType,
                    $fromId,
                    $transitionMeta,
                    null,
                );
                $this->recordFiberLifecycleEvents(
                    $continuedFiberIds,
                    (int) $lockedCable->id,
                    'CONTINUE_ARRIVED',
                    $toType,
                    $toId,
                    $transitionMeta,
                    null,
                );
            }
            if ($heldLocalFiberIds) {
                $heldLocalMeta = array_merge($transitionMeta, [
                    'reason' => 'LOCAL_SPLITTER_INPUT',
                ]);
                $this->recordFiberLifecycleEvents(
                    $heldLocalFiberIds,
                    (int) $lockedCable->id,
                    'CONTINUE_HELD_LOCAL',
                    $fromType,
                    $fromId,
                    $heldLocalMeta,
                    null,
                );
            }
            if ($dropFiberIds) {
                $this->recordFiberLifecycleEvents(
                    $dropFiberIds,
                    (int) $lockedCable->id,
                    'CONTINUE_DROPPED',
                    $fromType,
                    $fromId,
                    $transitionMeta,
                    $dropClosureId,
                );
            }

            $existingRoute = $this->loadCableRoutePoints($lockedCable);
            $mergedRoute = $this->mergeRoutePoints($existingRoute, $route);

            $lockedCable->b_type = $toType;
            $lockedCable->b_id = $toId;
            if (Gis::usesGeomColumn('cables')) {
                $lockedCable->geom = DB::raw(
                    "ST_GeomFromText('" . Gis::lineStringWkt($mergedRoute) . "', 4326)",
                );
            } else {
                $lockedCable->route = json_encode(
                    $mergedRoute,
                    JSON_PRESERVE_ZERO_FRACTION,
                );
            }
            $lockedCable->save();
        });

        return response()->json(['ok' => true]);
    }

    public function destroy(Cable $cable)
    {
        $fiberIds = $cable->fibers()->pluck('id')->all();
        Connection::deleteForTypeIds('FIBER', $fiberIds);
        $cable->delete();

        return response()->json(['ok' => true]);
    }

    private function closureIdsForHost(string $hostType, int $hostId): array
    {
        if ($hostType === 'TOWER') {
            return DB::table('closures')
                ->where('tower_id', $hostId)
                ->pluck('id')
                ->map(fn($id) => (int) $id)
                ->values()
                ->all();
        }
        if ($hostType === 'MANHOLE') {
            return DB::table('closures')
                ->where('manhole_id', $hostId)
                ->pluck('id')
                ->map(fn($id) => (int) $id)
                ->values()
                ->all();
        }
        if ($hostType === 'BUILDING') {
            return DB::table('closures')
                ->where('building_id', $hostId)
                ->pluck('id')
                ->map(fn($id) => (int) $id)
                ->values()
                ->all();
        }

        return [];
    }

    private function splitterInputFiberIdsForCable(
        array $cableFiberIds,
        array $closureIds
    ): array {
        $fiberIds = array_values(array_unique(array_filter(
            array_map(fn($id) => (int) $id, $cableFiberIds),
            fn($id) => $id > 0,
        )));
        $localClosureIds = array_values(array_unique(array_filter(
            array_map(fn($id) => (int) $id, $closureIds),
            fn($id) => $id > 0,
        )));
        if (!$fiberIds || !$localClosureIds) {
            return [];
        }

        $inputPortIds = DB::table('splitter_ports')
            ->join('splitters', 'splitters.id', '=', 'splitter_ports.splitter_id')
            ->whereIn('splitters.closure_id', $localClosureIds)
            ->where('splitter_ports.port_no', 0)
            ->pluck('splitter_ports.id')
            ->map(fn($id) => (int) $id)
            ->filter(fn($id) => $id > 0)
            ->values()
            ->all();
        if (!$inputPortIds) {
            return [];
        }

        $allowedFiberIds = array_fill_keys($fiberIds, true);
        $allowedPortIds = array_fill_keys($inputPortIds, true);

        return DB::table('connections')
            ->where(function ($query) use ($fiberIds, $inputPortIds) {
                $query
                    ->where(function ($inner) use ($fiberIds, $inputPortIds) {
                        $inner->where('a_type', 'FIBER')
                            ->whereIn('a_id', $fiberIds)
                            ->where('b_type', 'SPLITTER_PORT')
                            ->whereIn('b_id', $inputPortIds);
                    })
                    ->orWhere(function ($inner) use ($fiberIds, $inputPortIds) {
                        $inner->where('b_type', 'FIBER')
                            ->whereIn('b_id', $fiberIds)
                            ->where('a_type', 'SPLITTER_PORT')
                            ->whereIn('a_id', $inputPortIds);
                    });
            })
            ->get(['a_type', 'a_id', 'b_type', 'b_id'])
            ->map(function ($row) use ($allowedFiberIds, $allowedPortIds) {
                $aType = strtoupper((string) $row->a_type);
                $bType = strtoupper((string) $row->b_type);
                $aId = (int) $row->a_id;
                $bId = (int) $row->b_id;

                if (
                    $aType === 'FIBER' &&
                    $bType === 'SPLITTER_PORT' &&
                    isset($allowedFiberIds[$aId]) &&
                    isset($allowedPortIds[$bId])
                ) {
                    return $aId;
                }
                if (
                    $bType === 'FIBER' &&
                    $aType === 'SPLITTER_PORT' &&
                    isset($allowedFiberIds[$bId]) &&
                    isset($allowedPortIds[$aId])
                ) {
                    return $bId;
                }

                return null;
            })
            ->filter(fn($fiberId) => is_int($fiberId) && $fiberId > 0)
            ->unique()
            ->values()
            ->all();
    }

    private function recordFiberLifecycleEvents(
        array $fiberIds,
        int $cableId,
        string $eventType,
        string $assetType,
        int $assetId,
        array $meta = [],
        ?int $closureId = null,
    ): void {
        if (!$fiberIds || !Schema::hasTable('fiber_lifecycle_events')) {
            return;
        }

        $timestamp = now();
        $rows = [];
        $metaJson = $meta ? json_encode($meta) : null;
        foreach ($fiberIds as $fiberId) {
            $id = (int) $fiberId;
            if ($id <= 0) {
                continue;
            }
            $rows[] = [
                'fiber_id' => $id,
                'cable_id' => $cableId,
                'event_type' => strtoupper(trim($eventType)),
                'asset_type' => strtoupper(trim($assetType)),
                'asset_id' => $assetId > 0 ? $assetId : null,
                'closure_id' => ($closureId && $closureId > 0) ? $closureId : null,
                'meta' => $metaJson,
                'occurred_at' => $timestamp,
                'created_at' => $timestamp,
                'updated_at' => $timestamp,
            ];
        }
        if (!$rows) {
            return;
        }

        DB::table('fiber_lifecycle_events')->insert($rows);
    }

    private function normalizeRoutePoints(array $route): array
    {
        $points = [];
        foreach ($route as $pair) {
            if (!is_array($pair) || count($pair) < 2) {
                continue;
            }
            if (!is_numeric($pair[0]) || !is_numeric($pair[1])) {
                continue;
            }
            $points[] = [(float) $pair[0], (float) $pair[1]];
        }

        return $points;
    }

    private function loadCableRoutePoints(Cable $cable): array
    {
        if (!Gis::usesGeomColumn('cables')) {
            $raw = $cable->route;
            if (!$raw) {
                return [];
            }
            $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
            return $this->normalizeRoutePoints(is_array($decoded) ? $decoded : []);
        }

        $geoJson = DB::table('cables')
            ->where('id', $cable->id)
            ->selectRaw('ST_AsGeoJSON(geom) as geo')
            ->value('geo');
        if (!$geoJson) {
            return [];
        }
        $decoded = json_decode((string) $geoJson, true);
        $coords = $decoded['coordinates'] ?? null;
        if (!is_array($coords)) {
            return [];
        }

        return $this->normalizeRoutePoints($coords);
    }

    private function mergeRoutePoints(array $existing, array $extension): array
    {
        if (!$existing) {
            return $extension;
        }

        $merged = $existing;
        foreach ($extension as $index => $point) {
            $last = $merged ? $merged[count($merged) - 1] : null;
            if ($index === 0 && $last && $this->pointsEqual($last, $point)) {
                continue;
            }
            if ($last && $this->pointsEqual($last, $point)) {
                continue;
            }
            $merged[] = $point;
        }

        return $merged;
    }

    private function pointsEqual(array $a, array $b): bool
    {
        return
            abs(((float) $a[0]) - ((float) $b[0])) < 0.0000001 &&
            abs(((float) $a[1]) - ((float) $b[1])) < 0.0000001;
    }

    private function closureMatchesHost(
        ManholeClosure $closure,
        string $hostType,
        int $hostId
    ): bool {
        if ($hostType === 'TOWER') {
            return (int) $closure->tower_id === $hostId;
        }
        if ($hostType === 'MANHOLE') {
            return (int) $closure->manhole_id === $hostId;
        }
        if ($hostType === 'BUILDING') {
            return (int) $closure->building_id === $hostId;
        }

        return false;
    }
}
