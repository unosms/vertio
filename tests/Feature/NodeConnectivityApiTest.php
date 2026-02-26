<?php

namespace Tests\Feature;

use App\Models\Cable;
use App\Models\Manhole;
use App\Models\ManholeClosure;
use App\Models\Tower;
use App\Services\CableProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class NodeConnectivityApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_segmented_splice_trace_works_end_to_end(): void
    {
        $towerA = $this->createTower('TWR-A', 35.11, 34.11);
        $manhole = Manhole::create([
            'name' => 'MAN-1',
            'lng' => 35.12,
            'lat' => 34.12,
        ]);
        $towerB = $this->createTower('TWR-B', 35.13, 34.13);

        $cableA = $this->createCable('CBL-A', [
            'type' => 'TOWER',
            'id' => $towerA->id,
        ], [
            'type' => 'MANHOLE',
            'id' => $manhole->id,
        ]);
        $cableB = $this->createCable('CBL-B', [
            'type' => 'MANHOLE',
            'id' => $manhole->id,
        ], [
            'type' => 'TOWER',
            'id' => $towerB->id,
        ]);

        ManholeClosure::create([
            'name' => 'BX-MH-001',
            'type' => 'FSB',
            'manhole_id' => $manhole->id,
        ]);

        $nodeId = $this->lookupNodeId('MANHOLE', $manhole->id);
        $boxId = (int) $this->getJson("/api/nodes/{$nodeId}/boxes")
            ->assertOk()
            ->json('boxes.0.id');

        $fibers = $this->getJson("/api/nodes/{$nodeId}/fibers")
            ->assertOk()
            ->json('fibers');
        $fiberAId = (int) collect($fibers)->firstWhere('cable_id', (int) $cableA->id)['fiber_id'];
        $fiberBId = (int) collect($fibers)->firstWhere('cable_id', (int) $cableB->id)['fiber_id'];

        $this->postJson('/api/connectivity/connect', [
            'box_id' => $boxId,
            'from_endpoint_type' => 'FIBER',
            'from_endpoint_id' => $fiberAId,
            'to_endpoint_type' => 'FIBER',
            'to_endpoint_id' => $fiberBId,
            'connection_type' => 'SPLICE',
        ])->assertCreated();

        $trace = $this->postJson('/api/trace', [
            'endpoint_type' => 'FIBER',
            'endpoint_id' => $fiberAId,
            'direction' => 'DOWNSTREAM',
        ])->assertOk()->json();

        $found = collect($trace['steps'] ?? [])->contains(function ($step) use ($fiberBId) {
            return strtoupper((string) ($step['to']['type'] ?? '')) === 'FIBER'
                && (int) ($step['to']['id'] ?? 0) === $fiberBId;
        });
        $this->assertTrue($found);
    }

    public function test_drop_splitter_branch_trace_and_tower2_visibility(): void
    {
        $tower1 = $this->createTower('TWR-1', 35.21, 34.21);
        $tower2 = $this->createTower('TWR-2', 35.22, 34.22);

        $feedCable = $this->createCable('CBL-FEED', [
            'type' => 'TOWER',
            'id' => $tower1->id,
        ], [
            'type' => 'TOWER',
            'id' => $tower2->id,
        ]);
        $branchCable = $this->createCable('CBL-BRANCH', [
            'type' => 'TOWER',
            'id' => $tower1->id,
        ], [
            'type' => 'TOWER',
            'id' => $tower2->id,
        ]);

        ManholeClosure::create([
            'name' => 'BX-TWR1-001',
            'type' => 'FSB',
            'tower_id' => $tower1->id,
        ]);

        $tower1NodeId = $this->lookupNodeId('TOWER', $tower1->id);
        $boxId = (int) $this->getJson("/api/nodes/{$tower1NodeId}/boxes")
            ->assertOk()
            ->json('boxes.0.id');

        $this->postJson('/api/splitters', [
            'box_id' => $boxId,
            'ratio' => '1:4',
            'in_port_label' => 'IN',
        ])->assertCreated();

        $boxes = $this->getJson("/api/nodes/{$tower1NodeId}/boxes")
            ->assertOk()
            ->json('boxes');
        $ports = collect($boxes)->flatMap(fn($box) => $box['ports'] ?? []);
        $inputPortId = (int) ($ports->firstWhere('role', 'IN')['id'] ?? 0);
        $outputPortId = (int) ($ports->firstWhere('role', 'OUT')['id'] ?? 0);
        $this->assertGreaterThan(0, $inputPortId);
        $this->assertGreaterThan(0, $outputPortId);

        $tower1Fibers = $this->getJson("/api/nodes/{$tower1NodeId}/fibers")
            ->assertOk()
            ->json('fibers');
        $feedFiberId = (int) collect($tower1Fibers)->firstWhere('cable_id', (int) $feedCable->id)['fiber_id'];
        $branchFiberId = (int) collect($tower1Fibers)->firstWhere('cable_id', (int) $branchCable->id)['fiber_id'];

        $this->postJson('/api/connectivity/connect', [
            'box_id' => $boxId,
            'from_endpoint_type' => 'FIBER',
            'from_endpoint_id' => $feedFiberId,
            'to_endpoint_type' => 'PORT',
            'to_endpoint_id' => $inputPortId,
            'to_endpoint_ref_type' => 'PORT',
            'connection_type' => 'SPLIT',
        ])->assertCreated();

        $this->postJson('/api/connectivity/connect', [
            'box_id' => $boxId,
            'from_endpoint_type' => 'PORT',
            'from_endpoint_id' => $outputPortId,
            'from_endpoint_ref_type' => 'PORT',
            'to_endpoint_type' => 'FIBER',
            'to_endpoint_id' => $branchFiberId,
            'connection_type' => 'SPLIT',
        ])->assertCreated();

        $tower2NodeId = $this->lookupNodeId('TOWER', $tower2->id);
        $tower2Fibers = $this->getJson("/api/nodes/{$tower2NodeId}/fibers")
            ->assertOk()
            ->json('fibers');
        $tower2FiberIds = collect($tower2Fibers)->pluck('fiber_id')->map(fn($id) => (int) $id)->all();
        $this->assertContains($branchFiberId, $tower2FiberIds);

        $trace = $this->postJson('/api/trace', [
            'endpoint_type' => 'FIBER',
            'endpoint_id' => $feedFiberId,
            'direction' => 'DOWNSTREAM',
        ])->assertOk()->json();
        $branchFound = collect($trace['steps'] ?? [])->contains(function ($step) use ($branchFiberId) {
            return strtoupper((string) ($step['to']['type'] ?? '')) === 'FIBER'
                && (int) ($step['to']['id'] ?? 0) === $branchFiberId;
        });
        $this->assertTrue($branchFound);
    }

    public function test_backend_rejects_double_connecting_destination_fiber(): void
    {
        $tower1 = $this->createTower('TWR-D1', 35.31, 34.31);
        $tower2 = $this->createTower('TWR-D2', 35.32, 34.32);

        $cableA = $this->createCable('CBL-DA', [
            'type' => 'TOWER',
            'id' => $tower1->id,
        ], [
            'type' => 'TOWER',
            'id' => $tower2->id,
        ]);
        $cableB = $this->createCable('CBL-DB', [
            'type' => 'TOWER',
            'id' => $tower1->id,
        ], [
            'type' => 'TOWER',
            'id' => $tower2->id,
        ]);
        $cableC = $this->createCable('CBL-DC', [
            'type' => 'TOWER',
            'id' => $tower1->id,
        ], [
            'type' => 'TOWER',
            'id' => $tower2->id,
        ]);

        ManholeClosure::create([
            'name' => 'BX-TWR-D-001',
            'type' => 'FSB',
            'tower_id' => $tower1->id,
        ]);

        $nodeId = $this->lookupNodeId('TOWER', $tower1->id);
        $boxId = (int) $this->getJson("/api/nodes/{$nodeId}/boxes")
            ->assertOk()
            ->json('boxes.0.id');
        $fibers = $this->getJson("/api/nodes/{$nodeId}/fibers")
            ->assertOk()
            ->json('fibers');

        $fiberA = (int) collect($fibers)->firstWhere('cable_id', (int) $cableA->id)['fiber_id'];
        $fiberB = (int) collect($fibers)->firstWhere('cable_id', (int) $cableB->id)['fiber_id'];
        $fiberC = (int) collect($fibers)->firstWhere('cable_id', (int) $cableC->id)['fiber_id'];

        $this->postJson('/api/connectivity/connect', [
            'box_id' => $boxId,
            'from_endpoint_type' => 'FIBER',
            'from_endpoint_id' => $fiberA,
            'to_endpoint_type' => 'FIBER',
            'to_endpoint_id' => $fiberB,
            'connection_type' => 'SPLICE',
        ])->assertCreated();

        $this->postJson('/api/connectivity/connect', [
            'box_id' => $boxId,
            'from_endpoint_type' => 'FIBER',
            'from_endpoint_id' => $fiberC,
            'to_endpoint_type' => 'FIBER',
            'to_endpoint_id' => $fiberB,
            'connection_type' => 'SPLICE',
        ])->assertStatus(422)->assertJsonValidationErrors(['from_endpoint_id']);
    }

    public function test_tower2_node_fibers_show_incoming_cable_immediately(): void
    {
        $tower1 = $this->createTower('TWR-I1', 35.41, 34.41);
        $tower2 = $this->createTower('TWR-I2', 35.42, 34.42);

        $cable = $this->createCable('CBL-IN', [
            'type' => 'TOWER',
            'id' => $tower1->id,
        ], [
            'type' => 'TOWER',
            'id' => $tower2->id,
        ]);

        $tower2NodeId = $this->lookupNodeId('TOWER', $tower2->id);
        $fibers = $this->getJson("/api/nodes/{$tower2NodeId}/fibers")
            ->assertOk()
            ->json('fibers');

        $fiberIds = collect($fibers)->pluck('fiber_id')->map(fn($id) => (int) $id)->all();
        $firstFiberId = (int) $cable->fibers()->orderBy('fiber_no')->value('id');
        $this->assertNotEmpty($fiberIds);
        $this->assertContains($firstFiberId, $fiberIds);
    }

    private function createCable(string $name, array $a, array $b): Cable
    {
        return app(CableProvisioner::class)->createCable([
            'name' => $name,
            'fiber_count' => 6,
            'tube_count' => 2,
            'a' => $a,
            'b' => $b,
        ], [
            [35.1, 34.1],
            [35.2, 34.2],
        ]);
    }

    private function createTower(string $name, float $lng, float $lat): Tower
    {
        return Tower::create([
            'name' => $name,
            'lng' => $lng,
            'lat' => $lat,
        ]);
    }

    private function lookupNodeId(string $type, int $legacyId): int
    {
        return (int) $this->getJson("/api/nodes/lookup/{$type}/{$legacyId}")
            ->assertOk()
            ->json('id');
    }
}

