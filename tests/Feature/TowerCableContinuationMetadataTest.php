<?php

namespace Tests\Feature;

use App\Models\Tower;
use App\Services\CableProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TowerCableContinuationMetadataTest extends TestCase
{
    use RefreshDatabase;

    public function test_tower_show_exposes_outgoing_segment_for_continued_cable(): void
    {
        $towerA = Tower::create([
            'name' => 'TWR-META-A',
            'lng' => 35.1,
            'lat' => 34.1,
        ]);
        $towerB = Tower::create([
            'name' => 'TWR-META-B',
            'lng' => 35.2,
            'lat' => 34.2,
        ]);
        $towerC = Tower::create([
            'name' => 'TWR-META-C',
            'lng' => 35.3,
            'lat' => 34.3,
        ]);

        $cable = app(CableProvisioner::class)->createCable([
            'name' => 'CBL-META-001',
            'fiber_count' => 2,
            'tube_count' => 1,
            'a' => ['type' => 'TOWER', 'id' => $towerA->id],
            'b' => ['type' => 'TOWER', 'id' => $towerB->id],
        ], [[35.1, 34.1], [35.2, 34.2]]);

        $this->postJson("/api/cables/{$cable->id}/continue", [
            'from' => ['type' => 'TOWER', 'id' => $towerB->id],
            'to' => ['type' => 'TOWER', 'id' => $towerC->id],
            'route' => [[35.2, 34.2], [35.3, 34.3]],
        ])->assertOk();

        $response = $this->getJson("/api/towers/{$towerB->id}");
        $response->assertOk();

        $payload = collect($response->json('cables'))->firstWhere('id', $cable->id);
        $this->assertNotNull($payload);
        $this->assertSame('TOWER', $payload['outgoing_to_type'] ?? null);
        $this->assertSame($towerC->id, $payload['outgoing_to_id'] ?? null);
    }
}
