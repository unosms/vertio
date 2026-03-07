<?php

namespace Tests\Feature;

use App\Models\ManholeClosure;
use App\Models\Tower;
use App\Services\CableProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FiberLifecycleApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_returns_ordered_lifecycle_events_for_continued_fiber(): void
    {
        $ids = $this->seedContinuationWithDrop();

        $payload = $this->getJson("/api/fibers/{$ids['continued_fiber_id']}/lifecycle")
            ->assertOk()
            ->json();

        $this->assertSame($ids['continued_fiber_id'], (int) ($payload['fiber_id'] ?? 0));
        $events = array_values($payload['events'] ?? []);
        $this->assertCount(2, $events);

        $this->assertSame('CONTINUE_PASS_THROUGH', (string) ($events[0]['event_type'] ?? ''));
        $this->assertSame('CONTINUE_ARRIVED', (string) ($events[1]['event_type'] ?? ''));

        $this->assertSame('TOWER', (string) ($events[0]['asset']['type'] ?? ''));
        $this->assertSame($ids['tower_b_id'], (int) ($events[0]['asset']['id'] ?? 0));
        $this->assertSame('TWR-LIFE-API-B', (string) ($events[0]['asset']['name'] ?? ''));
        $this->assertSame('TOWER', (string) ($events[1]['asset']['type'] ?? ''));
        $this->assertSame($ids['tower_c_id'], (int) ($events[1]['asset']['id'] ?? 0));
        $this->assertSame('TWR-LIFE-API-C', (string) ($events[1]['asset']['name'] ?? ''));

        $this->assertSame($ids['cable_id'], (int) ($events[0]['cable']['id'] ?? 0));
        $this->assertSame('CBL-LIFE-API-001', (string) ($events[0]['cable']['name'] ?? ''));
        $this->assertSame($ids['cable_id'], (int) ($events[1]['cable']['id'] ?? 0));

        $this->assertIsArray($events[0]['meta'] ?? null);
        $this->assertSame('TOWER', (string) ($events[0]['meta']['from_type'] ?? ''));
        $this->assertSame($ids['tower_b_id'], (int) ($events[0]['meta']['from_id'] ?? 0));
        $this->assertSame('TOWER', (string) ($events[0]['meta']['to_type'] ?? ''));
        $this->assertSame($ids['tower_c_id'], (int) ($events[0]['meta']['to_id'] ?? 0));
    }

    public function test_it_includes_closure_details_for_dropped_event(): void
    {
        $ids = $this->seedContinuationWithDrop();

        $payload = $this->getJson("/api/fibers/{$ids['dropped_fiber_id']}/lifecycle")
            ->assertOk()
            ->json();

        $this->assertSame($ids['dropped_fiber_id'], (int) ($payload['fiber_id'] ?? 0));
        $events = array_values($payload['events'] ?? []);
        $this->assertCount(1, $events);

        $event = $events[0];
        $this->assertSame('CONTINUE_DROPPED', (string) ($event['event_type'] ?? ''));
        $this->assertSame($ids['drop_closure_id'], (int) ($event['closure']['id'] ?? 0));
        $this->assertSame('BX-LIFE-API-B', (string) ($event['closure']['name'] ?? ''));
        $this->assertSame('TOWER', (string) ($event['asset']['type'] ?? ''));
        $this->assertSame($ids['tower_b_id'], (int) ($event['asset']['id'] ?? 0));
    }

    private function seedContinuationWithDrop(): array
    {
        $towerA = Tower::create([
            'name' => 'TWR-LIFE-API-A',
            'lng' => 35.1,
            'lat' => 34.1,
        ]);
        $towerB = Tower::create([
            'name' => 'TWR-LIFE-API-B',
            'lng' => 35.2,
            'lat' => 34.2,
        ]);
        $towerC = Tower::create([
            'name' => 'TWR-LIFE-API-C',
            'lng' => 35.3,
            'lat' => 34.3,
        ]);

        $cable = app(CableProvisioner::class)->createCable([
            'name' => 'CBL-LIFE-API-001',
            'fiber_count' => 6,
            'tube_count' => 2,
            'a' => ['type' => 'TOWER', 'id' => $towerA->id],
            'b' => ['type' => 'TOWER', 'id' => $towerB->id],
        ], [[35.1, 34.1], [35.2, 34.2]]);

        $dropClosure = ManholeClosure::create([
            'tower_id' => $towerB->id,
            'name' => 'BX-LIFE-API-B',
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

        return [
            'cable_id' => (int) $cable->id,
            'tower_b_id' => (int) $towerB->id,
            'tower_c_id' => (int) $towerC->id,
            'drop_closure_id' => (int) $dropClosure->id,
            'dropped_fiber_id' => $dropFiberId,
            'continued_fiber_id' => $continuedFiberId,
        ];
    }
}
