<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        $driver = DB::getDriverName();
        $useGeom = $driver === 'pgsql'
            && DB::table('pg_extension')->where('extname', 'postgis')->exists();

        Schema::create('towers', function (Blueprint $table) use ($useGeom) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();

            if (!$useGeom) {
                $table->double('lng');
                $table->double('lat');
            }
        });

        if ($useGeom) {
            DB::statement("ALTER TABLE towers ADD COLUMN geom geometry(Point, 4326) NOT NULL");
            DB::statement("CREATE INDEX towers_geom_idx ON towers USING GIST (geom)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('towers');
    }
};
