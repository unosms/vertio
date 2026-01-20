<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('odf_trays', function (Blueprint $table) {
            $table->unsignedInteger('sort_order')->nullable()->after('tray_no');
        });

        Schema::table('olt_boards', function (Blueprint $table) {
            $table->unsignedInteger('sort_order')->nullable()->after('slot_number');
        });

        DB::statement('UPDATE odf_trays SET sort_order = tray_no WHERE sort_order IS NULL');
        DB::statement('UPDATE olt_boards SET sort_order = slot_number WHERE sort_order IS NULL');
    }

    public function down(): void
    {
        Schema::table('odf_trays', function (Blueprint $table) {
            $table->dropColumn('sort_order');
        });

        Schema::table('olt_boards', function (Blueprint $table) {
            $table->dropColumn('sort_order');
        });
    }
};
