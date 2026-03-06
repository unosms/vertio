<?php

namespace Tests\Feature;

use App\Models\Building;
use App\Models\Connection;
use App\Models\Manhole;
use App\Models\ManholeClosure;
use App\Models\Olt;
use App\Models\OltBoard;
use App\Models\OltPort;
use App\Models\Site;
use App\Models\Splitter;
use App\Models\SplitterMapping;
use App\Models\SplitterPort;
use App\Services\CableProvisioner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FiberLineageApiTest extends TestCase
{
    use RefreshDatabase;

    private function seedLineageNetwork(): array
    {
        $site = Site::create([
            'name' => 'Core Site',
            'type' => 'SITE',
            'lng' => 35.0,
            'lat' => 34.0,
        ]);

        $manhole = Manhole::create([
            'name' => 'MH-Lineage',
            'lng' => 35.01,
            'lat' => 34.01,
        ]);

        $building = Building::create([
            'name' => 'Building-Lineage',
            'customers_count' => 1,
            'lng' => 35.02,
            'lat' => 34.02,
        ]);

        $olt = Olt::create([
            'site_id' => $site->id,
            'name' => 'OLT-L',
            'vendor' => 'Vendor',
            'model' => 'Model',
            'status' => 'active',
        ]);
        $board = OltBoard::create([
            'olt_id' => $olt->id,
            'slot_number' => 3,
            'board_type' => 'PON',
            'status' => 'active',
        ]);
        $oltPort = OltPort::create([
            'olt_board_id' => $board->id,
            'port_number' => 7,
            'port_role' => 'PON',
            'status' => 'available',
        ]);

        $closure = ManholeClosure::create([
            'manhole_id' => $manhole->id,
            'name' => 'Lineage Box',
            'type' => 'FCSB',
        ]);

        $splitterOne = Splitter::create([
            'closure_id' => $closure->id,
            'ratio' => '1:8',
            'in_port_label' => 'IN',
        ]);
        $splitterOneInput = SplitterPort::create([
            'splitter_id' => $splitterOne->id,
            'port_no' => 0,
            'status' => 'input',
        ]);
        $splitterOneOutput = SplitterPort::create([
            'splitter_id' => $splitterOne->id,
            'port_no' => 1,
            'status' => 'free',
        ]);

        $splitterTwo = Splitter::create([
            'closure_id' => $closure->id,
            'ratio' => '1:8',
            'in_port_label' => 'IN',
        ]);
        $splitterTwoInput = SplitterPort::create([
            'splitter_id' => $splitterTwo->id,
            'port_no' => 0,
            'status' => 'input',
        ]);
        $splitterTwoOutput = SplitterPort::create([
            'splitter_id' => $splitterTwo->id,
            'port_no' => 1,
            'status' => 'free',
        ]);

        $provisioner = app(CableProvisioner::class);
        $rootCable = $provisioner->createCable([
            'name' => 'CBL-ROOT',
            'fiber_count' => 1,
            'tube_count' => 1,
            'a' => ['type' => 'SITE', 'id' => $site->id],
            'b' => ['type' => 'MANHOLE', 'id' => $manhole->id],
        ], [[35.0, 34.0], [35.01, 34.01]]);
        $levelOneCable = $provisioner->createCable([
            'name' => 'CBL-L1',
            'fiber_count' => 1,
            'tube_count' => 1,
            'a' => ['type' => 'MANHOLE', 'id' => $manhole->id],
            'b' => ['type' => 'BUILDING', 'id' => $building->id],
        ], [[35.01, 34.01], [35.02, 34.02]]);
        $levelTwoCable = $provisioner->createCable([
            'name' => 'CBL-L2',
            'fiber_count' => 1,
            'tube_count' => 1,
            'a' => ['type' => 'MANHOLE', 'id' => $manhole->id],
            'b' => ['type' => 'BUILDING', 'id' => $building->id],
        ], [[35.01, 34.01], [35.021, 34.021]]);
        $leafCable = $provisioner->createCable([
            'name' => 'CBL-LEAF',
            'fiber_count' => 1,
            'tube_count' => 1,
            'a' => ['type' => 'MANHOLE', 'id' => $manhole->id],
            'b' => ['type' => 'BUILDING', 'id' => $building->id],
        ], [[35.01, 34.01], [35.022, 34.022]]);

        $rootFiber = $rootCable->fibers()->firstOrFail();
        $levelOneFiber = $levelOneCable->fibers()->firstOrFail();
        $levelTwoFiber = $levelTwoCable->fibers()->firstOrFail();
        $leafFiber = $leafCable->fibers()->firstOrFail();

        Connection::create([
            'a_type' => 'FIBER',
            'a_id' => $rootFiber->id,
            'b_type' => 'OLT_PORT',
            'b_id' => $oltPort->id,
        ]);
        Connection::create([
            'a_type' => 'FIBER',
            'a_id' => $rootFiber->id,
            'b_type' => 'SPLITTER_PORT',
            'b_id' => $splitterOneInput->id,
        ]);
        Connection::create([
            'a_type' => 'SPLITTER_PORT',
            'a_id' => $splitterOneOutput->id,
            'b_type' => 'FIBER',
            'b_id' => $levelOneFiber->id,
        ]);
        Connection::create([
            'a_type' => 'FIBER',
            'a_id' => $levelOneFiber->id,
            'b_type' => 'SPLITTER_PORT',
            'b_id' => $splitterTwoInput->id,
        ]);
        Connection::create([
            'a_type' => 'SPLITTER_PORT',
            'a_id' => $splitterTwoOutput->id,
            'b_type' => 'FIBER',
            'b_id' => $levelTwoFiber->id,
        ]);
        Connection::create([
            'a_type' => 'FIBER',
            'a_id' => $leafFiber->id,
            'b_type' => 'FIBER',
            'b_id' => $levelTwoFiber->id,
        ]);

        SplitterMapping::create([
            'splitter_id' => $splitterOne->id,
            'input_port_id' => $splitterOneInput->id,
            'output_port_id' => $splitterOneOutput->id,
            'input_fiber_id' => $rootFiber->id,
            'output_fiber_id' => $levelOneFiber->id,
            'status' => 'in_service',
        ]);
        SplitterMapping::create([
            'splitter_id' => $splitterTwo->id,
            'input_port_id' => $splitterTwoInput->id,
            'output_port_id' => $splitterTwoOutput->id,
            'input_fiber_id' => $levelOneFiber->id,
            'output_fiber_id' => $levelTwoFiber->id,
            'status' => 'in_service',
        ]);

        return [
            'root_fiber_id' => (int) $rootFiber->id,
            'level_one_fiber_id' => (int) $levelOneFiber->id,
            'level_two_fiber_id' => (int) $levelTwoFiber->id,
            'leaf_fiber_id' => (int) $leafFiber->id,
            'olt_port_id' => (int) $oltPort->id,
        ];
    }

    public function test_lineage_endpoint_returns_split_hierarchy_and_olt_root(): void
    {
        $ids = $this->seedLineageNetwork();

        $response = $this->getJson('/api/fibers/' . $ids['level_two_fiber_id'] . '/lineage');
        $response->assertOk();

        $response->assertJsonPath('fiber.id', $ids['level_two_fiber_id']);
        $response->assertJsonPath('immediate_split_parent.id', $ids['level_one_fiber_id']);
        $response->assertJsonPath('split_depth', 2);
        $response->assertJsonPath('split_hierarchy.0.output_fiber.id', $ids['level_two_fiber_id']);
        $response->assertJsonPath('split_hierarchy.0.input_fiber.id', $ids['level_one_fiber_id']);
        $response->assertJsonPath('split_hierarchy.1.output_fiber.id', $ids['level_one_fiber_id']);
        $response->assertJsonPath('split_hierarchy.1.input_fiber.id', $ids['root_fiber_id']);
        $response->assertJsonPath('primary_olt_port.id', $ids['olt_port_id']);
        $response->assertJsonPath('primary_olt_port.board_slot', 3);
        $response->assertJsonPath('primary_olt_port.port_number', 7);
    }

    public function test_lineage_for_spliced_continuation_resolves_upstream_split_parent(): void
    {
        $ids = $this->seedLineageNetwork();

        $response = $this->getJson('/api/fibers/' . $ids['leaf_fiber_id'] . '/lineage');
        $response->assertOk();

        $response->assertJsonPath('fiber.id', $ids['leaf_fiber_id']);
        $response->assertJsonPath('immediate_split_parent.id', $ids['level_one_fiber_id']);
        $response->assertJsonPath('split_hierarchy.0.output_fiber.id', $ids['level_two_fiber_id']);
        $response->assertJsonPath('split_hierarchy.0.input_fiber.id', $ids['level_one_fiber_id']);
        $response->assertJsonPath('primary_olt_port.id', $ids['olt_port_id']);
    }
}
