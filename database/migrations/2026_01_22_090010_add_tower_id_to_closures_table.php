<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('closures', function (Blueprint $table) {
            $table->foreignId('tower_id')
                ->nullable()
                ->constrained('towers')
                ->cascadeOnDelete()
                ->after('manhole_id');
        });

        $driver = DB::getDriverName();
        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE closures ALTER COLUMN manhole_id DROP NOT NULL');
        } elseif ($driver === 'mysql') {
            DB::statement('ALTER TABLE closures MODIFY manhole_id BIGINT UNSIGNED NULL');
        }
    }

    public function down(): void
    {
        Schema::table('closures', function (Blueprint $table) {
            $table->dropForeign(['tower_id']);
            $table->dropColumn('tower_id');
        });

        $driver = DB::getDriverName();
        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE closures ALTER COLUMN manhole_id SET NOT NULL');
        } elseif ($driver === 'mysql') {
            DB::statement('ALTER TABLE closures MODIFY manhole_id BIGINT UNSIGNED NOT NULL');
        }
    }
};
