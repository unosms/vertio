<?php

namespace Tests\Feature;

use App\Models\Connection;
use App\Models\ManholeClosure;
use App\Models\Tower;
use App\Services\CableProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TowerCableFibersEndpointTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_incoming_tower_cable_fibers_grouped_by_tube(): void
    {
        $towerA = Tower::create([
            'name' => 'TWR-A',
            'lng' => 35.1,
            'lat' => 34.1,
        ]);
        $towerB = Tower::create([
            'name' => 'TWR-B',
            'lng' => 35.2,
            'lat' => 34.2,
        ]);

        $cable = app(CableProvisioner::class)->createCable([
            'name' => 'CBL-900',
            'fiber_count' => 6,
            'tube_count' => 2,
            'a' => ['type' => 'TOWER', 'id' => $towerA->id],
            'b' => ['type' => 'TOWER', 'id' => $towerB->id],
        ], [[35.1, 34.1], [35.2, 34.2]]);

        $fibers = $cable->fibers()->orderBy('fiber_no')->get()->values();
        $fiber1 = $fibers->get(0);
        $fiber2 = $fibers->get(1);
        $fiber3 = $fibers->get(2);
        $fiber4 = $fibers->get(3);

        Connection::create([
            'a_type' => 'FIBER',
            'a_id' => $fiber1->id,
            'b_type' => 'FIBER',
            'b_id' => $fiber2->id,
        ]);
        DB::table('fibers')
            ->where('id', $fiber3->id)
            ->update(['status' => 'dropped']);
        $closure = ManholeClosure::create([
            'tower_id' => $towerB->id,
            'name' => 'BX-FSB-001',
            'type' => 'FSB',
        ]);
        DB::table('closure_fibers')->insert([
            'closure_id' => $closure->id,
            'fiber_id' => $fiber4->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->getJson(
            "/api/towers/{$towerB->id}/cables/{$cable->id}/fibers",
        );

        $response
            ->assertOk()
            ->assertJsonPath('tower_id', $towerB->id)
            ->assertJsonPath('cable.id', $cable->id)
            ->assertJsonPath('cable.from.id', $towerA->id)
            ->assertJsonPath('cable.to.id', $towerB->id);

        $payload = $response->json();
        $this->assertCount(2, $payload['tubes']);
        $this->assertCount(6, $payload['fibers']);

        $statusByFiberId = [];
        foreach ($payload['fibers'] as $row) {
            $statusByFiberId[(int) $row['fiberId']] = (string) $row['status'];
        }

        $this->assertSame('SPLICED', $statusByFiberId[$fiber1->id]);
        $this->assertSame('DROPPED', $statusByFiberId[$fiber3->id]);
        $this->assertSame('RESERVED', $statusByFiberId[$fiber4->id]);
    }

    public function test_it_rejects_non_incoming_cable_for_tower(): void
    {
        $towerA = Tower::create([
            'name' => 'TWR-A',
            'lng' => 35.1,
            'lat' => 34.1,
        ]);
        $towerB = Tower::create([
            'name' => 'TWR-B',
            'lng' => 35.2,
            'lat' => 34.2,
        ]);

        $cable = app(CableProvisioner::class)->createCable([
            'name' => 'CBL-901',
            'fiber_count' => 6,
            'tube_count' => 2,
            'a' => ['type' => 'TOWER', 'id' => $towerA->id],
            'b' => ['type' => 'TOWER', 'id' => $towerB->id],
        ], [[35.1, 34.1], [35.2, 34.2]]);

        $this
            ->getJson("/api/towers/{$towerA->id}/cables/{$cable->id}/fibers")
            ->assertStatus(404);
    }
}
