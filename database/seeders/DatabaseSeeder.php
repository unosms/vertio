<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Site;
use App\Models\Manhole;
use App\Models\Building;
use App\Models\Odf;
use App\Models\OdfTray;
use App\Models\OdfPort;
use App\Models\Olt;
use App\Models\OltBoard;
use App\Models\OltPort;
use App\Models\PatchCord;
use App\Models\PatchEvent;
use App\Models\Connection;
use App\Models\Fiber;
use App\Models\ManholeClosure;
use App\Models\ClosureTray;
use App\Models\Splitter;
use App\Models\SplitterPort;
use App\Models\SplitterMapping;
use App\Models\BoxPort;
use App\Models\BoxPortFiber;
use App\Models\TerminalPort;
use App\Models\TerminalPortFiber;
use App\Models\SpliceEvent;
use App\Services\CableProvisioner;
use App\Support\Gis;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        if (Site::count() > 0) {
            return;
        }

        $site = new Site();
        $site->name = 'Central Site';
        $site->type = 'SITE';
        if (Gis::usesGeomColumn('sites')) {
            $site->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt(35.84, 34.43) . "', 4326)");
        } else {
            $site->lng = 35.84;
            $site->lat = 34.43;
        }
        $site->save();

        $pop = new Site();
        $pop->name = 'City POP';
        $pop->type = 'POP';
        if (Gis::usesGeomColumn('sites')) {
            $pop->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt(35.845, 34.435) . "', 4326)");
        } else {
            $pop->lng = 35.845;
            $pop->lat = 34.435;
        }
        $pop->save();

        $manhole = new Manhole();
        $manhole->name = 'MH-1';
        if (Gis::usesGeomColumn('manholes')) {
            $manhole->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt(35.842, 34.432) . "', 4326)");
        } else {
            $manhole->lng = 35.842;
            $manhole->lat = 34.432;
        }
        $manhole->save();

        $building = new Building();
        $building->name = 'Building A';
        $building->customers_count = 24;
        if (Gis::usesGeomColumn('buildings')) {
            $building->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt(35.838, 34.428) . "', 4326)");
        } else {
            $building->lng = 35.838;
            $building->lat = 34.428;
        }
        $building->save();

        $prov = app(CableProvisioner::class);
        $feeder = $prov->createCable([
            'name' => 'FEED-001',
            'fiber_count' => 12,
            'tube_count' => 2,
            'cable_type' => 'feeder',
            'a' => ['type' => 'SITE', 'id' => $site->id],
            'b' => ['type' => 'MANHOLE', 'id' => $manhole->id],
        ], [
            [35.84, 34.43],
            [35.842, 34.432],
        ]);

        $distribution = $prov->createCable([
            'name' => 'DIST-101',
            'fiber_count' => 12,
            'tube_count' => 2,
            'cable_type' => 'distribution',
            'a' => ['type' => 'MANHOLE', 'id' => $manhole->id],
            'b' => ['type' => 'BUILDING', 'id' => $building->id],
        ], [
            [35.842, 34.432],
            [35.838, 34.428],
        ]);

        $drop = $prov->createCable([
            'name' => 'DROP-900',
            'fiber_count' => 4,
            'tube_count' => 1,
            'cable_type' => 'drop',
            'a' => ['type' => 'MANHOLE', 'id' => $manhole->id],
            'b' => ['type' => 'BUILDING', 'id' => $building->id],
        ], [
            [35.842, 34.432],
            [35.838, 34.428],
        ]);

        $odf = Odf::create([
            'site_id' => $site->id,
            'name' => 'ODF-1',
            'location_note' => 'Rack A',
        ]);

        $tray = OdfTray::create([
            'odf_id' => $odf->id,
            'tray_no' => 1,
        ]);

        for ($portNo = 1; $portNo <= 12; $portNo++) {
            OdfPort::create([
                'tray_id' => $tray->id,
                'port_no' => $portNo,
                'status' => 'free',
            ]);
        }

        $olt = Olt::create([
            'site_id' => $site->id,
            'name' => 'OLT-1',
            'vendor' => 'FiberHome',
            'model' => 'AN5516-01',
            'mgmt_ip' => '10.0.0.10',
            'rack' => 'Rack B',
            'u_position' => 'U12',
            'status' => 'active',
            'notes' => 'Seed OLT',
        ]);

        $board = OltBoard::create([
            'olt_id' => $olt->id,
            'slot_number' => 1,
            'board_type' => 'PON',
            'status' => 'active',
        ]);

        for ($portNo = 1; $portNo <= 16; $portNo++) {
            OltPort::create([
                'olt_board_id' => $board->id,
                'port_number' => $portNo,
                'port_role' => 'PON',
                'status' => 'available',
            ]);
        }

        $spliceClosure = ManholeClosure::create([
            'manhole_id' => $manhole->id,
            'name' => 'MH-1 Closure',
            'type' => 'FCSB',
        ]);

        $buildingClosure = ManholeClosure::create([
            'building_id' => $building->id,
            'name' => 'Building A Box',
            'type' => 'FCB',
        ]);

        $closureTray = ClosureTray::create([
            'closure_id' => $spliceClosure->id,
            'tray_no' => 1,
            'label' => 'Tray 1',
        ]);

        $splitter = Splitter::create([
            'closure_id' => $spliceClosure->id,
            'ratio' => '1:8',
            'in_port_label' => 'IN',
        ]);

        SplitterPort::create([
            'splitter_id' => $splitter->id,
            'port_no' => 0,
            'status' => 'input',
        ]);

        for ($portNo = 1; $portNo <= 8; $portNo++) {
            SplitterPort::create([
                'splitter_id' => $splitter->id,
                'port_no' => $portNo,
                'status' => 'free',
            ]);
        }

        $feederFiber = Fiber::where('cable_id', $feeder->id)
            ->orderBy('fiber_no')
            ->first();
        $distributionFiber = Fiber::where('cable_id', $distribution->id)
            ->orderBy('fiber_no')
            ->first();
        $dropFiber = Fiber::where('cable_id', $drop->id)
            ->orderBy('fiber_no')
            ->first();
        $odfPort = OdfPort::where('tray_id', $tray->id)
            ->where('port_no', 1)
            ->first();
        $oltPort = OltPort::where('olt_board_id', $board->id)
            ->where('port_number', 1)
            ->first();
        $splitterInput = SplitterPort::where('splitter_id', $splitter->id)
            ->where('port_no', 0)
            ->first();
        $splitterOutput = SplitterPort::where('splitter_id', $splitter->id)
            ->where('port_no', 1)
            ->first();

        $patchCord = PatchCord::create([
            'label' => 'PC-OLT1-ODF1',
            'length_m' => 3.5,
            'connector_type' => 'SC/APC',
        ]);

        if ($oltPort && $odfPort) {
            PatchEvent::create([
                'from_type' => 'OLT_PORT',
                'from_id' => $oltPort->id,
                'to_type' => 'ODF_PORT',
                'to_id' => $odfPort->id,
                'patch_cord_id' => $patchCord->id,
                'connector_type' => 'SC/APC',
                'length_m' => 3.5,
                'notes' => 'OLT1 to ODF1 patch',
            ]);
        }

        if ($feederFiber && $odfPort) {
            Connection::create([
                'a_type' => 'ODF_PORT',
                'a_id' => $odfPort->id,
                'b_type' => 'FIBER',
                'b_id' => $feederFiber->id,
                'note' => 'ODF to feeder fiber',
            ]);
        }

        if ($feederFiber && $distributionFiber) {
            SpliceEvent::create([
                'closure_id' => $spliceClosure->id,
                'tray_id' => $closureTray->id,
                'fiber_a_id' => $feederFiber->id,
                'fiber_b_id' => $distributionFiber->id,
                'loss_db' => 0.02,
                'splice_type' => 'fusion',
                'notes' => 'Feeder to distribution splice',
            ]);
        }

        if ($distributionFiber && $splitterInput) {
            Connection::create([
                'a_type' => 'SPLITTER_PORT',
                'a_id' => $splitterInput->id,
                'b_type' => 'FIBER',
                'b_id' => $distributionFiber->id,
                'note' => 'Distribution fiber into splitter',
            ]);
        }

        if ($dropFiber && $splitterOutput) {
            SplitterMapping::create([
                'splitter_id' => $splitter->id,
                'input_port_id' => $splitterInput->id,
                'output_port_id' => $splitterOutput->id,
                'input_fiber_id' => $distributionFiber?->id,
                'output_fiber_id' => $dropFiber->id,
                'status' => 'in_service',
                'notes' => 'Split to drop fiber',
            ]);
            Connection::create([
                'a_type' => 'SPLITTER_PORT',
                'a_id' => $splitterOutput->id,
                'b_type' => 'FIBER',
                'b_id' => $dropFiber->id,
                'note' => 'Splitter output to drop fiber',
            ]);
        }

        if ($dropFiber) {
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

            Connection::create([
                'a_type' => 'BOX_PORT',
                'a_id' => $boxPort->id,
                'b_type' => 'TERMINAL_PORT',
                'b_id' => $terminalPort->id,
                'note' => 'Box to terminal connection',
            ]);
        }
    }
}
