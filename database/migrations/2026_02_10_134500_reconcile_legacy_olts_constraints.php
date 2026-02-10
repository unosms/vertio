<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('olts')) {
            return;
        }

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        if (Schema::hasColumn('olts', 'ip') && !Schema::hasColumn('olts', 'mgmt_ip')) {
            Schema::table('olts', function (Blueprint $table) {
                $table->string('mgmt_ip', 50)->nullable();
            });
        }

        if (Schema::hasColumn('olts', 'ip') && Schema::hasColumn('olts', 'mgmt_ip')) {
            DB::statement('UPDATE olts SET mgmt_ip = COALESCE(mgmt_ip, ip) WHERE ip IS NOT NULL');
        }

        $canonicalColumns = [
            'site_id',
            'name',
            'vendor',
            'model',
            'mgmt_ip',
            'rack',
            'u_position',
            'status',
            'notes',
            'created_at',
            'updated_at',
        ];

        $requiredNoDefault = DB::select(
            "SELECT column_name
             FROM information_schema.columns
             WHERE table_schema = current_schema()
               AND table_name = 'olts'
               AND is_nullable = 'NO'
               AND column_default IS NULL
               AND column_name <> 'id'"
        );

        foreach ($requiredNoDefault as $row) {
            $column = (string) ($row->column_name ?? '');
            if ($column === '' || in_array($column, $canonicalColumns, true)) {
                continue;
            }

            // Legacy columns from older schemas can block inserts if still NOT NULL.
            $safeColumn = str_replace('"', '""', $column);
            DB::statement("ALTER TABLE olts ALTER COLUMN \"{$safeColumn}\" DROP NOT NULL");
        }
    }

    public function down(): void
    {
        // No-op: this migration reconciles legacy schemas to current app expectations.
    }
};
