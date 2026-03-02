<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS connections_port_a_unique');
        DB::statement('DROP INDEX IF EXISTS connections_port_b_unique');

        DB::statement("CREATE UNIQUE INDEX connections_port_a_unique ON connections (a_type, a_id) WHERE a_type LIKE '%_PORT' AND a_type <> 'ODF_PORT'");
        DB::statement("CREATE UNIQUE INDEX connections_port_b_unique ON connections (b_type, b_id) WHERE b_type LIKE '%_PORT' AND b_type <> 'ODF_PORT'");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS connections_port_a_unique');
        DB::statement('DROP INDEX IF EXISTS connections_port_b_unique');

        DB::statement("CREATE UNIQUE INDEX connections_port_a_unique ON connections (a_type, a_id) WHERE a_type LIKE '%_PORT'");
        DB::statement("CREATE UNIQUE INDEX connections_port_b_unique ON connections (b_type, b_id) WHERE b_type LIKE '%_PORT'");
    }
};
