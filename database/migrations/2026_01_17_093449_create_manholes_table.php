<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $driver = DB::getDriverName();
        $useGeom = $driver === 'pgsql'
            && DB::table('pg_extension')->where('extname', 'postgis')->exists();

        Schema::create('manholes', function (Blueprint $table) use ($useGeom) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();

            if (!$useGeom) {
                $table->double('lng');
                $table->double('lat');
            }
        });

        if ($useGeom) {
            DB::statement("ALTER TABLE manholes ADD COLUMN geom geometry(Point, 4326) NOT NULL");
            DB::statement("CREATE INDEX manholes_geom_idx ON manholes USING GIST (geom)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('manholes');
    }
};
