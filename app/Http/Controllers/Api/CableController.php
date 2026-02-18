<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cable;
use App\Models\CableSegment;
use App\Models\Connection;
use App\Models\ManholeClosure;
use App\Services\CableProvisioner;
use App\Services\TraceService;
use App\Support\Gis;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
            'name' => ['required', 'string', 'max:255'],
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

        $cable = $prov->createCable($data, $data['route']);

        return response()->json(['id' => $cable->id], 201);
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
            $sourceClosureFiberIds = $sourceClosureIds
                ? DB::table('closure_fibers')
                    ->whereIn('closure_id', $sourceClosureIds)
                    ->pluck('fiber_id')
                    ->map(fn($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all()
                : [];
            $sourceSplitterPortIds = $sourceClosureIds
                ? DB::table('splitter_ports')
                    ->join('splitters', 'splitters.id', '=', 'splitter_ports.splitter_id')
                    ->whereIn('splitters.closure_id', $sourceClosureIds)
                    ->pluck('splitter_ports.id')
                    ->map(fn($id) => (int) $id)
                    ->unique()
                    ->values()
                    ->all()
                : [];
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
                array_diff($cableFiberIds, $dropFiberIds),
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

            if ($sourceClosureIds && $cableFiberIds) {
                DB::table('closure_fibers')
                    ->whereIn('closure_id', $sourceClosureIds)
                    ->whereIn('fiber_id', $cableFiberIds)
                    ->delete();
            }
            if ($sourceClosureIds && $continuedFiberIds) {
                $this->deleteFiberConnectionsWithinHostScope(
                    $continuedFiberIds,
                    $sourceClosureFiberIds,
                    $sourceSplitterPortIds,
                );
            }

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
                $rows = collect($dropFiberIds)->map(fn($fiberId) => [
                    'closure_id' => $dropClosureId,
                    'fiber_id' => (int) $fiberId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all();
                DB::table('closure_fibers')->insert($rows);
            }

            $existingRoute = $this->loadCableRoutePoints($lockedCable);
            $mergedRoute = $this->mergeRoutePoints($existingRoute, $route);

            $lockedCable->b_type = $toType;
            $lockedCable->b_id = $toId;
            $driver = DB::getDriverName();
            if ($driver === 'pgsql') {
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

    private function deleteFiberConnectionsWithinHostScope(
        array $fiberIds,
        array $closureFiberIds,
        array $splitterPortIds,
    ): void {
        if (!$fiberIds) {
            return;
        }

        $targets = [];
        if ($closureFiberIds) {
            $targets[] = ['type' => 'FIBER', 'ids' => $closureFiberIds];
        }
        if ($splitterPortIds) {
            $targets[] = ['type' => 'SPLITTER_PORT', 'ids' => $splitterPortIds];
        }
        if (!$targets) {
            return;
        }

        Connection::query()
            ->where(function ($query) use ($fiberIds, $targets) {
                $query->where('a_type', 'FIBER')
                    ->whereIn('a_id', $fiberIds)
                    ->where(function ($q) use ($targets) {
                        foreach ($targets as $target) {
                            $q->orWhere(function ($inner) use ($target) {
                                $inner->where('b_type', $target['type'])
                                    ->whereIn('b_id', $target['ids']);
                            });
                        }
                    });
            })
            ->orWhere(function ($query) use ($fiberIds, $targets) {
                $query->where('b_type', 'FIBER')
                    ->whereIn('b_id', $fiberIds)
                    ->where(function ($q) use ($targets) {
                        foreach ($targets as $target) {
                            $q->orWhere(function ($inner) use ($target) {
                                $inner->where('a_type', $target['type'])
                                    ->whereIn('a_id', $target['ids']);
                            });
                        }
                    });
            })
            ->delete();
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
        $driver = DB::getDriverName();
        if ($driver !== 'pgsql') {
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
