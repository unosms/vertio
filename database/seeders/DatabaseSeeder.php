<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\Site;
use App\Models\Manhole;
use App\Models\Building;
use App\Models\Odf;
use App\Models\OdfTray;
use App\Models\OdfPort;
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

        $site = new Site();
        $site->name = 'Central Site';
        $site->type = 'SITE';
        $site->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt(35.84, 34.43) . "', 4326)");
        $site->save();

        $pop = new Site();
        $pop->name = 'City POP';
        $pop->type = 'POP';
        $pop->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt(35.845, 34.435) . "', 4326)");
        $pop->save();

        $manhole = new Manhole();
        $manhole->name = 'MH-1';
        $manhole->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt(35.842, 34.432) . "', 4326)");
        $manhole->save();

        $building = new Building();
        $building->name = 'Building A';
        $building->customers_count = 24;
        $building->geom = DB::raw("ST_GeomFromText('" . Gis::pointWkt(35.838, 34.428) . "', 4326)");
        $building->save();

        $prov = app(CableProvisioner::class);
        $prov->createCable([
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

        $closure = ManholeClosure::create([
            'manhole_id' => $manhole->id,
            'name' => 'Closure-1',
        ]);

        $splitter = Splitter::create([
            'closure_id' => $closure->id,
            'ratio' => '1:8',
            'in_port_label' => 'IN',
        ]);

        for ($portNo = 1; $portNo <= 8; $portNo++) {
            SplitterPort::create([
                'splitter_id' => $splitter->id,
                'port_no' => $portNo,
                'status' => 'free',
            ]);
        }
    }
}
