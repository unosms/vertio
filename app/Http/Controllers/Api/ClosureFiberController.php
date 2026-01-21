<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Cable;
use App\Models\Connection;
use App\Models\Fiber;
use App\Models\ManholeClosure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ClosureFiberController extends Controller
{
    public function options(ManholeClosure $closure)
    {
        [$hostType, $hostId] = $this->closureHost($closure);
        if (!$hostType || !$hostId) {
            return response()->json(['fibers' => []]);
        }

        $cableIds = Cable::query()
            ->where(function ($query) use ($hostType, $hostId) {
                $query->where('a_type', $hostType)->where('a_id', $hostId);
            })
            ->orWhere(function ($query) use ($hostType, $hostId) {
                $query->where('b_type', $hostType)->where('b_id', $hostId);
            })
            ->pluck('id')
            ->all();

        if (!$cableIds) {
            return response()->json(['fibers' => []]);
        }

        $fibers = Fiber::query()
            ->whereIn('cable_id', $cableIds)
            ->whereDoesntHave('closures')
            ->with(['tube.cable'])
            ->orderBy('cable_id')
            ->orderBy('tube_id')
            ->orderBy('fiber_no')
            ->get()
            ->map(function ($fiber) {
                return [
                    'id' => $fiber->id,
                    'fiber_no' => $fiber->fiber_no,
                    'color' => $fiber->color,
                    'status' => $fiber->status,
                    'tube_no' => $fiber->tube ? $fiber->tube->tube_no : null,
                    'cable_id' => $fiber->cable_id,
                    'cable_name' => $fiber->tube?->cable?->name,
                ];
            })
            ->values();

        return response()->json(['fibers' => $fibers]);
    }

    public function store(Request $request, ManholeClosure $closure)
    {
        $data = $request->validate([
            'fiber_id' => ['required', 'integer', 'min:1'],
        ]);

        $fiberId = (int) $data['fiber_id'];
        $fiber = Fiber::with('tube.cable')->find($fiberId);
        if (!$fiber) {
            throw ValidationException::withMessages([
                'fiber_id' => 'Fiber not found',
            ]);
        }

        [$hostType, $hostId] = $this->closureHost($closure);
        if (!$hostType || !$hostId) {
            throw ValidationException::withMessages([
                'fiber_id' => 'Closure host is invalid',
            ]);
        }

        $isConnected = Cable::query()
            ->where('id', $fiber->cable_id)
            ->where(function ($query) use ($hostType, $hostId) {
                $query->where('a_type', $hostType)->where('a_id', $hostId)
                    ->orWhere(function ($q) use ($hostType, $hostId) {
                        $q->where('b_type', $hostType)->where('b_id', $hostId);
                    });
            })
            ->exists();

        if (!$isConnected) {
            throw ValidationException::withMessages([
                'fiber_id' => 'Fiber cable is not connected to this box host',
            ]);
        }

        $existing = DB::table('closure_fibers')
            ->where('fiber_id', $fiberId)
            ->value('closure_id');
        if ($existing && (int) $existing !== (int) $closure->id) {
            throw ValidationException::withMessages([
                'fiber_id' => 'Fiber is already assigned to another box',
            ]);
        }

        $closure->fibers()->syncWithoutDetaching([$fiberId]);

        return response()->json(['ok' => true]);
    }

    public function destroy(ManholeClosure $closure, Fiber $fiber)
    {
        $closure->fibers()->detach($fiber->id);
        Connection::deleteForTypeIds('FIBER', [$fiber->id]);

        return response()->json(['ok' => true]);
    }

    private function closureHost(ManholeClosure $closure): array
    {
        if ($closure->tower_id) {
            return ['TOWER', (int) $closure->tower_id];
        }
        if ($closure->manhole_id) {
            return ['MANHOLE', (int) $closure->manhole_id];
        }
        if ($closure->building_id) {
            return ['BUILDING', (int) $closure->building_id];
        }
        return [null, null];
    }
}
