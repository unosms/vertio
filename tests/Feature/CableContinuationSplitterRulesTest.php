<?php

namespace Tests\Feature;

use App\Models\Connection;
use App\Models\ManholeClosure;
use App\Models\Splitter;
use App\Models\SplitterPort;
use App\Models\Tower;
use App\Services\CableProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CableContinuationSplitterRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_splitter_input_core_is_held_local_and_hidden_after_continuation(): void
    {
        $towerA = Tower::create([
            'name' => 'TWR-RULE-A',
            'lng' => 35.1,
            'lat' => 34.1,
        ]);
        $towerB = Tower::create([
            'name' => 'TWR-RULE-B',
            'lng' => 35.2,
            'lat' => 34.2,
        ]);
        $towerC = Tower::create([
            'name' => 'TWR-RULE-C',
            'lng' => 35.3,
            'lat' => 34.3,
        ]);

        $cable = app(CableProvisioner::class)->createCable([
            'name' => 'CBL-RULE-001',
            'fiber_count' => 2,
            'tube_count' => 1,
            'a' => ['type' => 'TOWER', 'id' => $towerA->id],
            'b' => ['type' => 'TOWER', 'id' => $towerB->id],
        ], [[35.1, 34.1], [35.2, 34.2]]);

        $heldFiberId = (int) $cable->fibers()->orderBy('fiber_no')->value('id');
        $passThroughFiberId = (int) $cable->fibers()->orderBy('fiber_no')->skip(1)->value('id');

        $closure = ManholeClosure::create([
            'tower_id' => $towerB->id,
            'name' => 'BX-RULE-B',
            'type' => 'FCSB',
        ]);
        DB::table('closure_fibers')->insert([
            'closure_id' => $closure->id,
            'fiber_id' => $heldFiberId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $splitter = Splitter::create([
            'closure_id' => $closure->id,
            'ratio' => '1:2',
            'in_port_label' => 'IN',
        ]);
        $inputPort = SplitterPort::create([
            'splitter_id' => $splitter->id,
            'port_no' => 0,
            'status' => 'input',
        ]);

        Connection::create([
            'a_type' => 'FIBER',
            'a_id' => $heldFiberId,
            'b_type' => 'SPLITTER_PORT',
            'b_id' => $inputPort->id,
            'note' => 'Feeds local splitter',
            'color' => '#2563eb',
        ]);

        $this->postJson("/api/cables/{$cable->id}/continue", [
            'from' => ['type' => 'TOWER', 'id' => $towerB->id],
            'to' => ['type' => 'TOWER', 'id' => $towerC->id],
            'route' => [[35.2, 34.2], [35.3, 34.3]],
        ])->assertOk();

        $this->assertDatabaseHas('fiber_lifecycle_events', [
            'fiber_id' => $heldFiberId,
            'cable_id' => $cable->id,
            'event_type' => 'CONTINUE_HELD_LOCAL',
            'asset_type' => 'TOWER',
            'asset_id' => $towerB->id,
        ]);
        $this->assertDatabaseMissing('fiber_lifecycle_events', [
            'fiber_id' => $heldFiberId,
            'cable_id' => $cable->id,
            'event_type' => 'CONTINUE_ARRIVED',
            'asset_type' => 'TOWER',
            'asset_id' => $towerC->id,
        ]);
        $this->assertDatabaseHas('fiber_lifecycle_events', [
            'fiber_id' => $passThroughFiberId,
            'cable_id' => $cable->id,
            'event_type' => 'CONTINUE_ARRIVED',
            'asset_type' => 'TOWER',
            'asset_id' => $towerC->id,
        ]);

        $towerResponse = $this->getJson("/api/towers/{$towerC->id}");
        $towerResponse->assertOk();
        $continuedCable = collect($towerResponse->json('cables'))
            ->firstWhere('id', $cable->id);

        $this->assertNotNull($continuedCable);
        $visibleFiberIds = collect($continuedCable['fibers'] ?? [])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        $this->assertNotContains($heldFiberId, $visibleFiberIds);
        $this->assertContains($passThroughFiberId, $visibleFiberIds);

        $fibersResponse = $this->getJson("/api/towers/{$towerC->id}/cables/{$cable->id}/fibers");
        $fibersResponse->assertOk();
        $panelFiberIds = collect($fibersResponse->json('fibers'))
            ->pluck('fiberId')
            ->map(fn ($id) => (int) $id)
            ->all();
        $this->assertNotContains($heldFiberId, $panelFiberIds);
        $this->assertContains($passThroughFiberId, $panelFiberIds);
    }
}
