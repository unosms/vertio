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
            $cable = Cable::create([
                'name' => $payload['name'],
                'fiber_count' => $fiberCount,
                'tube_count'  => $tubeCount,
                'a_type' => $payload['a']['type'],
                'a_id'   => $payload['a']['id'],
                'b_type' => $payload['b']['type'],
                'b_id'   => $payload['b']['id'],
            ]);

            DB::statement(
                "UPDATE cables SET geom = ST_GeomFromText(?, 4326) WHERE id = ?",
                [Gis::lineStringWkt($route), $cable->id]
            );

            // Create tubes
            $tubes = [];
            for ($t = 1; $t <= $tubeCount; $t++) {
                $tubes[$t] = Tube::create([
                    'cable_id' => $cable->id,
                    'tube_no'  => $t,
                ]);
            }

            // Create fibers, distribute across tubes
            for ($f = 1; $f <= $fiberCount; $f++) {
                $tubeNo = (($f - 1) % $tubeCount) + 1;
                Fiber::create([
                    'cable_id' => $cable->id,
                    'tube_id'  => $tubes[$tubeNo]->id,
                    'fiber_no' => $f,
                ]);
            }

            return $cable->fresh(['tubes', 'fibers']);
        });
    }
}
