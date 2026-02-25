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

        $cableIds = $this->cableIdsForHost($hostType, $hostId);

        if (!$cableIds) {
            return response()->json(['fibers' => []]);
        }

        $fibers = Fiber::query()
            ->whereIn('cable_id', $cableIds)
            ->whereDoesntHave('closures', function ($query) use ($closure) {
                $query->where('closures.id', $closure->id);
            })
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

        $isConnected = $this->cableTouchesHost((int) $fiber->cable_id, $hostType, $hostId);

        if (!$isConnected) {
            throw ValidationException::withMessages([
                'fiber_id' => 'Fiber cable is not connected to this box host',
            ]);
        }

        $closure->fibers()->syncWithoutDetaching([$fiberId]);

        return response()->json(['ok' => true]);
    }

    public function destroy(ManholeClosure $closure, Fiber $fiber)
    {
        $closureFiberIds = $closure->fibers()->pluck('fibers.id')->all();
        $splitterPortIds = DB::table('splitter_ports')
            ->join('splitters', 'splitters.id', '=', 'splitter_ports.splitter_id')
            ->where('splitters.closure_id', $closure->id)
            ->pluck('splitter_ports.id')
            ->all();

        $closure->fibers()->detach($fiber->id);
        $this->deleteClosureFiberConnections(
            $fiber->id,
            $closureFiberIds,
            $splitterPortIds,
        );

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

    private function cableIdsForHost(string $hostType, int $hostId): array
    {
        $endpointCableIds = Cable::query()
            ->where(function ($query) use ($hostType, $hostId) {
                $query->where('a_type', $hostType)->where('a_id', $hostId);
            })
            ->orWhere(function ($query) use ($hostType, $hostId) {
                $query->where('b_type', $hostType)->where('b_id', $hostId);
            })
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->values()
            ->all();

        $segmentCableIds = DB::table('cable_segments')
            ->where(function ($query) use ($hostType, $hostId) {
                $query->where('from_type', $hostType)
                    ->where('from_id', $hostId);
            })
            ->orWhere(function ($query) use ($hostType, $hostId) {
                $query->where('to_type', $hostType)
                    ->where('to_id', $hostId);
            })
            ->pluck('cable_id')
            ->map(fn($id) => (int) $id)
            ->values()
            ->all();

        return array_values(array_unique(array_merge($endpointCableIds, $segmentCableIds)));
    }

    private function cableTouchesHost(int $cableId, string $hostType, int $hostId): bool
    {
        if ($cableId <= 0 || !$hostType || $hostId <= 0) {
            return false;
        }

        $endpointMatch = Cable::query()
            ->where('id', $cableId)
            ->where(function ($query) use ($hostType, $hostId) {
                $query->where(function ($q) use ($hostType, $hostId) {
                    $q->where('a_type', $hostType)
                        ->where('a_id', $hostId);
                })->orWhere(function ($q) use ($hostType, $hostId) {
                    $q->where('b_type', $hostType)
                        ->where('b_id', $hostId);
                });
            })
            ->exists();

        if ($endpointMatch) {
            return true;
        }

        return DB::table('cable_segments')
            ->where('cable_id', $cableId)
            ->where(function ($query) use ($hostType, $hostId) {
                $query->where(function ($q) use ($hostType, $hostId) {
                    $q->where('from_type', $hostType)
                        ->where('from_id', $hostId);
                })->orWhere(function ($q) use ($hostType, $hostId) {
                    $q->where('to_type', $hostType)
                        ->where('to_id', $hostId);
                });
            })
            ->exists();
    }

    private function deleteClosureFiberConnections(
        int $fiberId,
        array $closureFiberIds,
        array $splitterPortIds,
    ): void {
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
            ->where(function ($query) use ($fiberId, $targets) {
                $query->where('a_type', 'FIBER')
                    ->where('a_id', $fiberId)
                    ->where(function ($q) use ($targets) {
                        foreach ($targets as $target) {
                            $q->orWhere(function ($inner) use ($target) {
                                $inner->where('b_type', $target['type'])
                                    ->whereIn('b_id', $target['ids']);
                            });
                        }
                    });
            })
            ->orWhere(function ($query) use ($fiberId, $targets) {
                $query->where('b_type', 'FIBER')
                    ->where('b_id', $fiberId)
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
}
