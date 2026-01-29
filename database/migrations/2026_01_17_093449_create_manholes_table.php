<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $driver = DB::getDriverName();

        Schema::create('manholes', function (Blueprint $table) use ($driver) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();

            if ($driver !== 'pgsql') {
                $table->double('lng');
                $table->double('lat');
            }
        });

        if ($driver === 'pgsql') {
            DB::statement("ALTER TABLE manholes ADD COLUMN geom geometry(Point, 4326) NOT NULL");
            DB::statement("CREATE INDEX manholes_geom_idx ON manholes USING GIST (geom)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('manholes');
    }
};
