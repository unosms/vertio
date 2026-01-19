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
use App\Models\Connection;
use App\Models\Fiber;
use App\Models\ManholeClosure;
use App\Models\Splitter;
use App\Models\SplitterPort;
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

        $driver = DB::getDriverName();

        $site = new Site();
        $site->name = 'Central Site';
        $site->type = 'SITE';
        if ($driver === 'pgsql') {
            $site->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt(35.84, 34.43) . "', 4326)");
        } else {
            $site->lng = 35.84;
            $site->lat = 34.43;
        }
        $site->save();

        $pop = new Site();
        $pop->name = 'City POP';
        $pop->type = 'POP';
        if ($driver === 'pgsql') {
            $pop->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt(35.845, 34.435) . "', 4326)");
        } else {
            $pop->lng = 35.845;
            $pop->lat = 34.435;
        }
        $pop->save();

        $manhole = new Manhole();
        $manhole->name = 'MH-1';
        if ($driver === 'pgsql') {
            $manhole->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt(35.842, 34.432) . "', 4326)");
        } else {
            $manhole->lng = 35.842;
            $manhole->lat = 34.432;
        }
        $manhole->save();

        $building = new Building();
        $building->name = 'Building A';
        $building->customers_count = 24;
        if ($driver === 'pgsql') {
            $building->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt(35.838, 34.428) . "', 4326)");
        } else {
            $building->lng = 35.838;
            $building->lat = 34.428;
        }
        $building->save();

        $prov = app(CableProvisioner::class);
        $cable = $prov->createCable([
            'name' => 'Cable-1',
            'fiber_count' => 24,
            'tube_count' => 4,
            'a' => ['type' => 'SITE', 'id' => $site->id],
            'b' => ['type' => 'MANHOLE', 'id' => $manhole->id],
        ], [
            [35.84, 34.43],
            [35.842, 34.432],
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

        $closure = ManholeClosure::create([
            'manhole_id' => $manhole->id,
            'name' => 'Closure-1',
        ]);

        $splitter = Splitter::create([
            'closure_id' => $closure->id,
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

        $feederFiber = Fiber::where('cable_id', $cable->id)
            ->orderBy('fiber_no')
            ->first();
        $dropFiber = Fiber::where('cable_id', $cable->id)
            ->orderBy('fiber_no')
            ->skip(1)
            ->first();
        $odfPort = OdfPort::where('tray_id', $tray->id)
            ->where('port_no', 1)
            ->first();
        $splitterInput = SplitterPort::where('splitter_id', $splitter->id)
            ->where('port_no', 0)
            ->first();
        $splitterOutput = SplitterPort::where('splitter_id', $splitter->id)
            ->where('port_no', 1)
            ->first();

        if ($feederFiber && $odfPort) {
            Connection::create([
                'a_type' => 'ODF_PORT',
                'a_id' => $odfPort->id,
                'b_type' => 'FIBER',
                'b_id' => $feederFiber->id,
                'note' => 'Seed ODF to feeder fiber',
            ]);
        }

        if ($feederFiber && $splitterInput) {
            Connection::create([
                'a_type' => 'SPLITTER_PORT',
                'a_id' => $splitterInput->id,
                'b_type' => 'FIBER',
                'b_id' => $feederFiber->id,
                'note' => 'Seed feeder fiber into splitter',
            ]);
        }

        if ($dropFiber && $splitterOutput) {
            Connection::create([
                'a_type' => 'SPLITTER_PORT',
                'a_id' => $splitterOutput->id,
                'b_type' => 'FIBER',
                'b_id' => $dropFiber->id,
                'note' => 'Seed splitter to drop fiber',
            ]);
        }

        if ($dropFiber) {
            Connection::create([
                'a_type' => 'BUILDING',
                'a_id' => $building->id,
                'b_type' => 'FIBER',
                'b_id' => $dropFiber->id,
                'note' => 'Seed drop fiber to building',
            ]);
        }
    }
}
