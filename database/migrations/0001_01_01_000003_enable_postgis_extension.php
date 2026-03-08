<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $available = false;
        try {
            $available = DB::table('pg_available_extensions')
                ->where('name', 'postgis')
                ->exists();
        } catch (\Throwable) {
            $available = false;
        }

        if (!$available) {
            return;
        }

        // Geometry columns and ST_* functions used by this app require PostGIS.
        DB::statement('CREATE EXTENSION IF NOT EXISTS postgis');
    }

    public function down(): void
    {
        // Intentionally left as no-op: dropping postgis can break dependent schema/data.
    }
};
