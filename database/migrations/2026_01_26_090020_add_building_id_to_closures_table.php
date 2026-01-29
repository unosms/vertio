<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('closures', function (Blueprint $table) {
            $table->foreignId('building_id')
                ->nullable()
                ->constrained('buildings')
                ->cascadeOnDelete()
                ->after('tower_id');
        });
    }

    public function down(): void
    {
        Schema::table('closures', function (Blueprint $table) {
            $table->dropForeign(['building_id']);
            $table->dropColumn('building_id');
        });
    }
};
