<?php

namespace App\Services;

use App\Models\Cable;
use App\Models\Tube;
use App\Models\Fiber;
use App\Support\Gis;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CableProvisioner
{
    private const TUBE_COLORS = [
        'blue',
        'orange',
        'green',
        'brown',
        'slate',
        'white',
        'red',
        'black',
        'yellow',
        'violet',
        'rose',
        'aqua',
    ];

    private const FIBER_COLORS = [
        'blue',
        'orange',
        'green',
        'brown',
        'slate',
        'white',
        'red',
        'black',
        'yellow',
        'violet',
        'rose',
        'aqua',
    ];

    private function colorFor(int $index, array $palette): string
    {
        $count = count($palette);
        if ($count === 0) {
            return 'unknown';
        }
        $offset = ($index - 1) % $count;
        return $palette[$offset];
    }

    /** @param array<int, array{0: float, 1: float}> $route */
    public function createCable(array $payload, array $route): Cable
    {
        $fiberCount = (int)$payload['fiber_count'];
        $tubeCount  = (int)$payload['tube_count'];

        if ($fiberCount < 1) {
            throw ValidationException::withMessages(['fiber_count' => 'fiber_count must be >= 1']);
        }
        if ($tubeCount < 1) {
            throw ValidationException::withMessages(['tube_count' => 'tube_count must be >= 1']);
        }
        if (count($route) < 2) {
            throw ValidationException::withMessages(['route' => 'route must have at least 2 points']);
        }

        return DB::transaction(function () use ($payload, $route, $fiberCount, $tubeCount) {
            $driver = DB::getDriverName();
            $cable = new Cable();
            $cable->name = $payload['name'];
            $cable->fiber_count = $fiberCount;
            $cable->tube_count = $tubeCount;
            $cable->a_type = $payload['a']['type'];
            $cable->a_id = $payload['a']['id'];
            $cable->b_type = $payload['b']['type'];
            $cable->b_id = $payload['b']['id'];
            if ($driver === 'pgsql') {
                $cable->geom = DB::raw("ST_GeomFromText('" . Gis::lineStringWkt($route) . "', 4326)");
            } else {
                $cable->route = json_encode($route, JSON_PRESERVE_ZERO_FRACTION);
            }
            $cable->save();

            // Create tubes
            $tubes = [];
            for ($t = 1; $t <= $tubeCount; $t++) {
                $tubes[$t] = Tube::create([
                    'cable_id' => $cable->id,
                    'tube_no'  => $t,
                    'color' => $this->colorFor($t, self::TUBE_COLORS),
                ]);
            }

            // Create fibers in tube blocks so each tube has a contiguous core range.
            $coresPerTube = (int) ceil($fiberCount / $tubeCount);
            $fiberNo = 1;
            for ($tubeNo = 1; $tubeNo <= $tubeCount; $tubeNo++) {
                for ($core = 1; $core <= $coresPerTube; $core++) {
                    if ($fiberNo > $fiberCount) {
                        break;
                    }
                    Fiber::create([
                        'cable_id' => $cable->id,
                        'tube_id'  => $tubes[$tubeNo]->id,
                        'fiber_no' => $fiberNo,
                        'color' => $this->colorFor($fiberNo, self::FIBER_COLORS),
                        'status' => 'free',
                    ]);
                    $fiberNo++;
                }
            }

            return $cable->fresh(['tubes', 'fibers']);
        });
    }
}
