<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql' || !Schema::hasTable('olts')) {
            return;
        }

        $nullableColumns = [
            'vendor',
            'model',
            'mgmt_ip',
            'rack',
            'u_position',
            'notes',
            // Legacy column in some deployments.
            'ip',
        ];

        foreach ($nullableColumns as $column) {
            if (!Schema::hasColumn('olts', $column)) {
                continue;
            }
            $safe = str_replace('"', '""', $column);
            DB::statement("ALTER TABLE olts ALTER COLUMN \"{$safe}\" DROP NOT NULL");
        }
    }

    public function down(): void
    {
        // No-op: keeps legacy environments compatible with nullable OLT metadata.
    }
};
