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

        DB::table('fibers')
            ->where('id', $fiber1->id)
            ->update(['status' => 'available']);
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

    public function test_tower_show_marks_segment_incoming_cable(): void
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
        $towerC = Tower::create([
            'name' => 'TWR-C',
            'lng' => 35.3,
            'lat' => 34.3,
        ]);

        $cable = app(CableProvisioner::class)->createCable([
            'name' => 'CBL-902',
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

        $show = $this->getJson("/api/towers/{$towerB->id}")
            ->assertOk()
            ->json();
        $rows = array_values(array_filter(
            $show['cables'] ?? [],
            fn($row) => (int) ($row['id'] ?? 0) === (int) $cable->id,
        ));

        $this->assertNotEmpty($rows);
        $row = $rows[0];
        $this->assertTrue((bool) ($row['incoming_to_tower'] ?? false));
        $this->assertSame('TOWER', (string) ($row['incoming_from_type'] ?? ''));
        $this->assertSame($towerA->id, (int) ($row['incoming_from_id'] ?? 0));
    }

    public function test_it_renders_tubes_and_cores_when_fibers_have_no_tube_id(): void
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
            'name' => 'CBL-903',
            'fiber_count' => 6,
            'tube_count' => 2,
            'a' => ['type' => 'TOWER', 'id' => $towerA->id],
            'b' => ['type' => 'TOWER', 'id' => $towerB->id],
        ], [[35.1, 34.1], [35.2, 34.2]]);

        DB::table('fibers')
            ->where('cable_id', $cable->id)
            ->update(['tube_id' => null]);

        $payload = $this->getJson(
            "/api/towers/{$towerB->id}/cables/{$cable->id}/fibers",
        )
            ->assertOk()
            ->json();

        $this->assertCount(2, $payload['tubes']);
        $this->assertCount(6, $payload['fibers']);
        $this->assertCount(3, $payload['tubes'][0]['cores']);
        $this->assertCount(3, $payload['tubes'][1]['cores']);
    }

    public function test_it_keeps_upstream_spliced_core_visible_for_incoming_tower_view(): void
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
        $towerX = Tower::create([
            'name' => 'TWR-X',
            'lng' => 35.0,
            'lat' => 34.0,
        ]);

        $incomingCable = app(CableProvisioner::class)->createCable([
            'name' => 'CBL-905',
            'fiber_count' => 6,
            'tube_count' => 2,
            'a' => ['type' => 'TOWER', 'id' => $towerA->id],
            'b' => ['type' => 'TOWER', 'id' => $towerB->id],
        ], [[35.1, 34.1], [35.2, 34.2]]);

        $sourceCable = app(CableProvisioner::class)->createCable([
            'name' => 'CBL-906',
            'fiber_count' => 6,
            'tube_count' => 2,
            'a' => ['type' => 'TOWER', 'id' => $towerX->id],
            'b' => ['type' => 'TOWER', 'id' => $towerA->id],
        ], [[35.0, 34.0], [35.1, 34.1]]);

        $incomingFiberId = (int) $incomingCable
            ->fibers()
            ->orderBy('fiber_no')
            ->value('id');
        $sourceFiberId = (int) $sourceCable
            ->fibers()
            ->orderBy('fiber_no')
            ->value('id');

        $upstreamClosure = ManholeClosure::create([
            'tower_id' => $towerA->id,
            'name' => 'BX-FSB-UPSTREAM-SPLICE',
            'type' => 'FSB',
        ]);
        DB::table('closure_fibers')->insert([
            [
                'closure_id' => $upstreamClosure->id,
                'fiber_id' => $incomingFiberId,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'closure_id' => $upstreamClosure->id,
                'fiber_id' => $sourceFiberId,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        Connection::create([
            'a_type' => 'FIBER',
            'a_id' => $incomingFiberId,
            'b_type' => 'FIBER',
            'b_id' => $sourceFiberId,
        ]);

        $payload = $this->getJson(
            "/api/towers/{$towerB->id}/cables/{$incomingCable->id}/fibers",
        )
            ->assertOk()
            ->json();

        $row = collect($payload['fibers'] ?? [])
            ->firstWhere('fiberId', $incomingFiberId);

        $this->assertNotNull($row);
        $this->assertSame('SPLICED', (string) ($row['status'] ?? ''));
    }

    public function test_it_keeps_cores_dropped_in_previous_tower_visible_for_segment_incoming_view(): void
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
        $towerC = Tower::create([
            'name' => 'TWR-C',
            'lng' => 35.3,
            'lat' => 34.3,
        ]);

        $cable = app(CableProvisioner::class)->createCable([
            'name' => 'CBL-904',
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

        $droppedFiberId = (int) $cable
            ->fibers()
            ->orderBy('fiber_no')
            ->value('id');
        $upstreamClosure = ManholeClosure::create([
            'tower_id' => $towerB->id,
            'name' => 'BX-FSB-UPSTREAM',
            'type' => 'FSB',
        ]);
        DB::table('closure_fibers')->insert([
            'closure_id' => $upstreamClosure->id,
            'fiber_id' => $droppedFiberId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('fibers')
            ->where('id', $droppedFiberId)
            ->update(['status' => 'dropped']);

        $payload = $this->getJson(
            "/api/towers/{$towerC->id}/cables/{$cable->id}/fibers",
        )
            ->assertOk()
            ->json();

        $fiberIds = collect($payload['fibers'] ?? [])
            ->pluck('fiberId')
            ->map(fn($id) => (int) $id)
            ->all();

        $this->assertContains($droppedFiberId, $fiberIds);
        $this->assertCount(6, $fiberIds);

        $droppedRow = collect($payload['fibers'] ?? [])
            ->firstWhere('fiberId', $droppedFiberId);
        $this->assertNotNull($droppedRow);
        $this->assertSame('DROPPED', (string) ($droppedRow['status'] ?? ''));
    }
}
