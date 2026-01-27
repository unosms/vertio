<?php

namespace Tests\Feature;

use App\Models\BoxPort;
use App\Models\BoxPortFiber;
use App\Models\Building;
use App\Models\ClosureTray;
use App\Models\Manhole;
use App\Models\ManholeClosure;
use App\Models\Odf;
use App\Models\OdfPort;
use App\Models\OdfTray;
use App\Models\Olt;
use App\Models\OltBoard;
use App\Models\OltPort;
use App\Models\PatchCord;
use App\Models\PatchEvent;
use App\Models\Site;
use App\Models\SpliceEvent;
use App\Models\Splitter;
use App\Models\SplitterMapping;
use App\Models\SplitterPort;
use App\Models\TerminalPort;
use App\Models\TerminalPortFiber;
use App\Services\CableProvisioner;
use App\Services\TraceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TraceServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function seedTraceNetwork(): array
    {
        $site = Site::create([
            'name' => 'Central Site',
            'type' => 'SITE',
            'lng' => 35.0,
            'lat' => 34.0,
        ]);

        $manhole = Manhole::create([
            'name' => 'MH-1',
            'lng' => 35.01,
            'lat' => 34.01,
        ]);

        $building = Building::create([
            'name' => 'Building A',
            'customers_count' => 12,
            'lng' => 35.02,
            'lat' => 34.02,
        ]);

        $odf = Odf::create([
            'site_id' => $site->id,
            'name' => 'ODF-1',
        ]);
        $odfTray = OdfTray::create([
            'odf_id' => $odf->id,
            'tray_no' => 1,
        ]);
        $odfPort = OdfPort::create([
            'tray_id' => $odfTray->id,
            'port_no' => 1,
            'status' => 'free',
        ]);

        $olt = Olt::create([
            'site_id' => $site->id,
            'name' => 'OLT-1',
            'vendor' => 'FiberHome',
            'model' => 'AN5516-01',
            'mgmt_ip' => '10.0.0.10',
            'rack' => 'Rack A',
            'u_position' => 'U10',
            'status' => 'active',
        ]);
        $board = OltBoard::create([
            'olt_id' => $olt->id,
            'slot_number' => 1,
            'board_type' => 'PON',
            'status' => 'active',
        ]);
        $oltPort = OltPort::create([
            'olt_board_id' => $board->id,
            'port_number' => 1,
            'port_role' => 'PON',
            'status' => 'available',
        ]);

        $prov = app(CableProvisioner::class);
        $feeder = $prov->createCable([
            'name' => 'FEED-001',
            'fiber_count' => 12,
            'tube_count' => 2,
            'cable_type' => 'feeder',
            'a' => ['type' => 'SITE', 'id' => $site->id],
            'b' => ['type' => 'MANHOLE', 'id' => $manhole->id],
        ], [[35.0, 34.0], [35.01, 34.01]]);

        $distribution = $prov->createCable([
            'name' => 'DIST-101',
            'fiber_count' => 12,
            'tube_count' => 2,
            'cable_type' => 'distribution',
            'a' => ['type' => 'MANHOLE', 'id' => $manhole->id],
            'b' => ['type' => 'BUILDING', 'id' => $building->id],
        ], [[35.01, 34.01], [35.02, 34.02]]);

        $drop = $prov->createCable([
            'name' => 'DROP-900',
            'fiber_count' => 4,
            'tube_count' => 1,
            'cable_type' => 'drop',
            'a' => ['type' => 'MANHOLE', 'id' => $manhole->id],
            'b' => ['type' => 'BUILDING', 'id' => $building->id],
        ], [[35.01, 34.01], [35.02, 34.02]]);

        $spliceClosure = ManholeClosure::create([
            'manhole_id' => $manhole->id,
            'name' => 'Splice Closure',
            'type' => 'FCSB',
        ]);
        $closureTray = ClosureTray::create([
            'closure_id' => $spliceClosure->id,
            'tray_no' => 1,
            'label' => 'Tray 1',
        ]);

        $buildingClosure = ManholeClosure::create([
            'building_id' => $building->id,
            'name' => 'Building Box',
            'type' => 'FAT',
        ]);

        $splitter = Splitter::create([
            'closure_id' => $spliceClosure->id,
            'ratio' => '1:8',
            'in_port_label' => 'IN',
        ]);
        $splitterInput = SplitterPort::create([
            'splitter_id' => $splitter->id,
            'port_no' => 0,
            'status' => 'input',
        ]);
        $splitterOutput = SplitterPort::create([
            'splitter_id' => $splitter->id,
            'port_no' => 1,
            'status' => 'free',
        ]);

        $feederFiber = $feeder->fibers()->orderBy('fiber_no')->first();
        $distributionFiber = $distribution->fibers()->orderBy('fiber_no')->first();
        $dropFiber = $drop->fibers()->orderBy('fiber_no')->first();

        $patchCord = PatchCord::create([
            'label' => 'PC-1',
            'length_m' => 3.5,
            'connector_type' => 'SC/APC',
        ]);
        PatchEvent::create([
            'from_type' => 'OLT_PORT',
            'from_id' => $oltPort->id,
            'to_type' => 'ODF_PORT',
            'to_id' => $odfPort->id,
            'patch_cord_id' => $patchCord->id,
            'connector_type' => 'SC/APC',
            'length_m' => 3.5,
        ]);

        SpliceEvent::create([
            'closure_id' => $spliceClosure->id,
            'tray_id' => $closureTray->id,
            'fiber_a_id' => $feederFiber->id,
            'fiber_b_id' => $distributionFiber->id,
            'loss_db' => 0.02,
            'splice_type' => 'fusion',
        ]);

        SplitterMapping::create([
            'splitter_id' => $splitter->id,
            'input_port_id' => $splitterInput->id,
            'output_port_id' => $splitterOutput->id,
            'input_fiber_id' => $distributionFiber->id,
            'output_fiber_id' => $dropFiber->id,
            'status' => 'in_service',
        ]);

        $boxPort = BoxPort::create([
            'closure_id' => $buildingClosure->id,
            'port_no' => 1,
            'label' => 'Box Port 1',
            'status' => 'in_service',
        ]);
        BoxPortFiber::create([
            'box_port_id' => $boxPort->id,
            'fiber_id' => $dropFiber->id,
            'status' => 'in_service',
        ]);

        $terminalPort = TerminalPort::create([
            'building_id' => $building->id,
            'port_no' => 1,
            'label' => 'Unit 1',
            'status' => 'active',
        ]);
        TerminalPortFiber::create([
            'terminal_port_id' => $terminalPort->id,
            'fiber_id' => $dropFiber->id,
            'status' => 'in_service',
        ]);

        return [
            'olt_port_id' => $oltPort->id,
            'odf_port_id' => $odfPort->id,
            'feeder_fiber_id' => $feederFiber->id,
            'distribution_fiber_id' => $distributionFiber->id,
            'drop_fiber_id' => $dropFiber->id,
            'splitter_id' => $splitter->id,
            'splitter_output_id' => $splitterOutput->id,
            'building_id' => $building->id,
        ];
    }

    public function test_linear_trace_downstream(): void
    {
        $ids = $this->seedTraceNetwork();
        $service = app(TraceService::class);
        $result = $service->trace('OLT_PORT', $ids['olt_port_id'], 'downstream', 'single');

        $this->assertNotEmpty($result['steps']);
        $kinds = array_map(fn($step) => $step['kind'], $result['steps']);
        $this->assertContains('patch', $kinds);
        $this->assertContains('splice', $kinds);
        $this->assertContains('split', $kinds);
    }

    public function test_splitter_branching_all_branches(): void
    {
        $ids = $this->seedTraceNetwork();
        $service = app(TraceService::class);
        $result = $service->trace('SPLITTER', $ids['splitter_id'], 'downstream', 'allBranches');

        $edgeKinds = array_map(fn($edge) => $edge['kind'], $result['edges']);
        $this->assertContains('split', $edgeKinds);
    }

    public function test_patch_event_is_traced(): void
    {
        $ids = $this->seedTraceNetwork();
        $service = app(TraceService::class);
        $result = $service->trace('ODF_PORT', $ids['odf_port_id'], 'upstream', 'single');

        $kinds = array_map(fn($step) => $step['kind'], $result['steps']);
        $this->assertContains('patch', $kinds);
    }

    public function test_broken_path_warning(): void
    {
        $this->seedTraceNetwork();
        $prov = app(CableProvisioner::class);
        $site = Site::first();
        $manhole = Manhole::first();
        $isolated = $prov->createCable([
            'name' => 'ISOLATED-1',
            'fiber_count' => 1,
            'tube_count' => 1,
            'cable_type' => 'drop',
            'a' => ['type' => 'SITE', 'id' => $site->id],
            'b' => ['type' => 'MANHOLE', 'id' => $manhole->id],
        ], [[35.1, 34.1], [35.11, 34.11]]);
        $fiber = $isolated->fibers()->first();

        $service = app(TraceService::class);
        $result = $service->trace('FIBER', $fiber->id, 'downstream', 'single');

        $warnings = $result['warnings'];
        $this->assertNotEmpty($warnings);
    }

    public function test_loop_protection(): void
    {
        $ids = $this->seedTraceNetwork();
        $service = app(TraceService::class);

        $result = $service->trace('FIBER', $ids['feeder_fiber_id'], 'downstream', 'allBranches');

        $this->assertLessThan(200, count($result['nodes']));
    }
}
