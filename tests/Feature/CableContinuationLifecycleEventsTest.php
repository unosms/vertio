<?php

namespace Tests\Feature;

use App\Models\ManholeClosure;
use App\Models\Tower;
use App\Services\CableProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CableContinuationLifecycleEventsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_records_core_lifecycle_events_when_continuing_a_cable(): void
    {
        $towerA = Tower::create([
            'name' => 'TWR-LIFE-A',
            'lng' => 35.1,
            'lat' => 34.1,
        ]);
        $towerB = Tower::create([
            'name' => 'TWR-LIFE-B',
            'lng' => 35.2,
            'lat' => 34.2,
        ]);
        $towerC = Tower::create([
            'name' => 'TWR-LIFE-C',
            'lng' => 35.3,
            'lat' => 34.3,
        ]);

        $cable = app(CableProvisioner::class)->createCable([
            'name' => 'CBL-LIFE-001',
            'fiber_count' => 6,
            'tube_count' => 2,
            'a' => ['type' => 'TOWER', 'id' => $towerA->id],
            'b' => ['type' => 'TOWER', 'id' => $towerB->id],
        ], [[35.1, 34.1], [35.2, 34.2]]);

        $dropClosure = ManholeClosure::create([
            'tower_id' => $towerB->id,
            'name' => 'BX-LIFE-B',
            'type' => 'FSB',
        ]);
        $dropFiberId = (int) $cable->fibers()->orderBy('fiber_no')->value('id');
        $continuedFiberId = (int) $cable->fibers()->orderBy('fiber_no')->skip(1)->value('id');

        $this->postJson("/api/cables/{$cable->id}/continue", [
            'from' => ['type' => 'TOWER', 'id' => $towerB->id],
            'to' => ['type' => 'TOWER', 'id' => $towerC->id],
            'route' => [[35.2, 34.2], [35.3, 34.3]],
            'drop' => [
                'closure_id' => $dropClosure->id,
                'fiber_ids' => [$dropFiberId],
            ],
        ])->assertOk();

        $this->assertDatabaseHas('fiber_lifecycle_events', [
            'fiber_id' => $dropFiberId,
            'cable_id' => $cable->id,
            'event_type' => 'CONTINUE_DROPPED',
            'asset_type' => 'TOWER',
            'asset_id' => $towerB->id,
            'closure_id' => $dropClosure->id,
        ]);

        $this->assertDatabaseHas('fiber_lifecycle_events', [
            'fiber_id' => $continuedFiberId,
            'cable_id' => $cable->id,
            'event_type' => 'CONTINUE_PASS_THROUGH',
            'asset_type' => 'TOWER',
            'asset_id' => $towerB->id,
        ]);

        $this->assertDatabaseHas('fiber_lifecycle_events', [
            'fiber_id' => $continuedFiberId,
            'cable_id' => $cable->id,
            'event_type' => 'CONTINUE_ARRIVED',
            'asset_type' => 'TOWER',
            'asset_id' => $towerC->id,
        ]);

        $count = DB::table('fiber_lifecycle_events')
            ->where('cable_id', $cable->id)
            ->count();
        $this->assertSame(11, $count);
    }
}
