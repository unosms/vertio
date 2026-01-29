<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE connections DROP CONSTRAINT IF EXISTS connections_no_self');
        DB::statement("ALTER TABLE connections ADD CONSTRAINT connections_no_self CHECK (NOT (a_type = b_type AND a_id = b_id))");

        DB::statement('DROP INDEX IF EXISTS connections_port_a_unique');
        DB::statement('DROP INDEX IF EXISTS connections_port_b_unique');
        DB::statement("CREATE UNIQUE INDEX connections_port_a_unique ON connections (a_type, a_id) WHERE a_type LIKE '%_PORT'");
        DB::statement("CREATE UNIQUE INDEX connections_port_b_unique ON connections (b_type, b_id) WHERE b_type LIKE '%_PORT'");
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE connections DROP CONSTRAINT IF EXISTS connections_no_self');
        DB::statement('DROP INDEX IF EXISTS connections_port_a_unique');
        DB::statement('DROP INDEX IF EXISTS connections_port_b_unique');
        DB::statement("CREATE UNIQUE INDEX connections_port_a_unique ON connections (a_type, a_id) WHERE a_type IN ('ODF_PORT','SPLITTER_PORT','OLT_PORT')");
        DB::statement("CREATE UNIQUE INDEX connections_port_b_unique ON connections (b_type, b_id) WHERE b_type IN ('ODF_PORT','SPLITTER_PORT','OLT_PORT')");
    }
};
