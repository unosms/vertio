<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cable;
use App\Models\Connection;
use App\Services\CableProvisioner;
use App\Services\TraceService;
use Illuminate\Http\Request;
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

    public function destroy(Cable $cable)
    {
        $fiberIds = $cable->fibers()->pluck('id')->all();
        Connection::deleteForTypeIds('FIBER', $fiberIds);
        $cable->delete();

        return response()->json(['ok' => true]);
    }
}
