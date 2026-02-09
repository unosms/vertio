<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Manhole;
use App\Models\ManholeClosure;
use App\Models\Splitter;
use App\Models\SplitterPort;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RadiusSplitterCustomerSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_attaches_customer_to_splitter_output_port(): void
    {
        [$building, $closure, $splitter, $inputPort, $outputPort] = $this->seedBoxWithSplitter();

        $response = $this->postJson('/api/radius/splitter-customers', [
            'assignments' => [[
                'box_id' => $closure->id,
                'splitter_id' => $splitter->id,
                'splitter_port_no' => $outputPort->port_no,
                'customer_external_id' => 'CUST-1001',
                'customer_name' => 'John Doe',
                'customer_username' => 'john.doe',
                'customer_status' => 'active',
            ]],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('ok', true)
            ->assertJsonPath('updated', 1)
            ->assertJsonPath('results.0.box_id', $closure->id)
            ->assertJsonPath('results.0.splitter_id', $splitter->id)
            ->assertJsonPath('results.0.splitter_port_id', $outputPort->id)
            ->assertJsonPath('results.0.customer.name', 'John Doe');

        $this->assertDatabaseHas('splitter_ports', [
            'id' => $outputPort->id,
            'status' => 'used',
            'customer_external_id' => 'CUST-1001',
            'customer_name' => 'John Doe',
            'customer_username' => 'john.doe',
            'customer_status' => 'active',
        ]);

        $buildingResponse = $this->getJson('/api/buildings/' . $building->id);
        $buildingResponse->assertStatus(200);
        $ports = collect($buildingResponse->json('closures.0.splitters.0.ports'));
        $port = $ports->firstWhere('id', $outputPort->id);
        $this->assertNotNull($port);
        $this->assertSame('John Doe', data_get($port, 'customer.name'));
    }

    public function test_it_detaches_customer_from_splitter_output_port(): void
    {
        [, $closure, $splitter, $inputPort, $outputPort] = $this->seedBoxWithSplitter();

        $outputPort->update([
            'status' => 'used',
            'customer_external_id' => 'CUST-1002',
            'customer_name' => 'Jane Doe',
            'customer_username' => 'jane.doe',
            'customer_status' => 'active',
            'customer_assigned_at' => now(),
            'customer_synced_at' => now(),
        ]);

        $response = $this->postJson('/api/radius/splitter-customers', [
            'assignments' => [[
                'action' => 'detach',
                'box_id' => $closure->id,
                'splitter_id' => $splitter->id,
                'splitter_port_id' => $outputPort->id,
            ]],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('updated', 1)
            ->assertJsonPath('results.0.action', 'detach');

        $fresh = SplitterPort::findOrFail($outputPort->id);
        $this->assertSame('free', $fresh->status);
        $this->assertNull($fresh->customer_external_id);
        $this->assertNull($fresh->customer_name);
        $this->assertNull($fresh->customer_username);
        $this->assertNull($fresh->customer_status);
        $this->assertNull($fresh->customer_assigned_at);
        $this->assertNotNull($fresh->customer_synced_at);
    }

    public function test_radius_boxes_endpoint_includes_splitter_customer_assignments(): void
    {
        [, $closure, $splitter, $inputPort, $outputPort] = $this->seedBoxWithSplitter();

        $outputPort->update([
            'status' => 'used',
            'customer_external_id' => 'CUST-1003',
            'customer_name' => 'Samir Ali',
            'customer_status' => 'active',
            'customer_assigned_at' => now(),
            'customer_synced_at' => now(),
        ]);

        $response = $this->getJson('/api/radius/boxes');
        $response->assertStatus(200);

        $boxes = collect($response->json('boxes'));
        $box = $boxes->firstWhere('id', $closure->id);
        $this->assertNotNull($box);
        $this->assertSame(1, data_get($box, 'assigned_customers_count'));

        $splitters = collect(data_get($box, 'splitters', []));
        $splitterNode = $splitters->firstWhere('id', $splitter->id);
        $this->assertNotNull($splitterNode);
        $this->assertSame(1, data_get($splitterNode, 'assigned_customers_count'));

        $ports = collect(data_get($splitterNode, 'ports', []));
        $portNode = $ports->firstWhere('id', $outputPort->id);
        $this->assertNotNull($portNode);
        $this->assertSame('Samir Ali', data_get($portNode, 'customer.name'));
    }

    private function seedBoxWithSplitter(): array
    {
        $building = new Building();
        $building->name = 'Building X';
        $building->customers_count = 16;
        $building->lng = 35.1234;
        $building->lat = 34.5678;
        $building->save();

        $manhole = new Manhole();
        $manhole->name = 'MH-X';
        $manhole->lng = 35.1200;
        $manhole->lat = 34.5600;
        $manhole->save();

        $closure = ManholeClosure::create([
            'manhole_id' => $manhole->id,
            'building_id' => $building->id,
            'name' => 'BX-FCB-001',
            'type' => 'FCB',
        ]);

        $splitter = Splitter::create([
            'closure_id' => $closure->id,
            'ratio' => '1:16',
            'in_port_label' => 'IN',
        ]);

        $inputPort = SplitterPort::create([
            'splitter_id' => $splitter->id,
            'port_no' => 0,
            'status' => 'input',
        ]);

        $outputPort = SplitterPort::create([
            'splitter_id' => $splitter->id,
            'port_no' => 1,
            'status' => 'free',
        ]);

        return [$building, $closure, $splitter, $inputPort, $outputPort];
    }
}
