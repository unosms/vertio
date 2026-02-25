<?php

namespace Tests\Feature;

use App\Models\ManholeClosure;
use App\Models\Tower;
use App\Services\CableProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClosureFiberSegmentAssignmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_fiber_options_include_cable_fibers_when_host_is_segment_node(): void
    {
        [, , , , $closure, $fiberId] = $this->seedContinuedTowerCable();

        $response = $this->getJson("/api/closures/{$closure->id}/fiber-options");
        $response->assertOk();

        $fiberIds = collect($response->json('fibers'))
            ->pluck('id')
            ->map(fn($id) => (int) $id)
            ->all();

        $this->assertContains($fiberId, $fiberIds);
    }

    public function test_it_assigns_fiber_to_closure_when_host_is_segment_node(): void
    {
        [, , , , $closure, $fiberId] = $this->seedContinuedTowerCable();

        $this->postJson("/api/closures/{$closure->id}/fibers", [
            'fiber_id' => $fiberId,
        ])->assertOk();

        $this->assertDatabaseHas('closure_fibers', [
            'closure_id' => $closure->id,
            'fiber_id' => $fiberId,
        ]);
    }

    private function seedContinuedTowerCable(): array
    {
        $towerA = Tower::create([
            'name' => 'TWR-SA',
            'lng' => 35.1,
            'lat' => 34.1,
        ]);
        $towerB = Tower::create([
            'name' => 'TWR-SB',
            'lng' => 35.2,
            'lat' => 34.2,
        ]);
        $towerC = Tower::create([
            'name' => 'TWR-SC',
            'lng' => 35.3,
            'lat' => 34.3,
        ]);

        $cable = app(CableProvisioner::class)->createCable([
            'name' => 'CBL-SEG-001',
            'fiber_count' => 6,
            'tube_count' => 2,
            'a' => ['type' => 'TOWER', 'id' => $towerA->id],
            'b' => ['type' => 'TOWER', 'id' => $towerB->id],
        ], [[35.1, 34.1], [35.2, 34.2]]);

        $this->postJson("/api/cables/{$cable->id}/continue", [
            'from' => ['type' => 'TOWER', 'id' => $towerB->id],
            'to' => ['type' => 'TOWER', 'id' => $towerC->id],
            'route' => [[35.2, 34.2], [35.3, 34.3]],
        ])->assertOk();

        $closure = ManholeClosure::create([
            'tower_id' => $towerB->id,
            'name' => 'BX-FSB-SEG',
            'type' => 'FSB',
        ]);

        $fiberId = (int) $cable
            ->fibers()
            ->orderBy('fiber_no')
            ->value('id');

        return [$towerA, $towerB, $towerC, $cable, $closure, $fiberId];
    }
}

