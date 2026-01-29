<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $driver = DB::getDriverName();

        Schema::create('cables', function (Blueprint $table) use ($driver) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('fiber_count');
            $table->unsignedInteger('tube_count')->default(1);

            $table->string('a_type'); // SITE|MANHOLE|BUILDING
            $table->unsignedBigInteger('a_id');
            $table->string('b_type');
            $table->unsignedBigInteger('b_id');

            $table->timestamps();

            if ($driver !== 'pgsql') {
                $table->text('route');
            }
        });

        if ($driver === 'pgsql') {
            DB::statement("ALTER TABLE cables ADD COLUMN geom geometry(LineString, 4326) NOT NULL");
            DB::statement("CREATE INDEX cables_geom_idx ON cables USING GIST (geom)");
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('cables');
    }
};
