<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('onus', function (Blueprint $table) {
            $table->string('serial_number', 120)
                ->nullable()
                ->after('model');
            $table->index('serial_number');
        });
    }

    public function down(): void
    {
        Schema::table('onus', function (Blueprint $table) {
            $table->dropIndex(['serial_number']);
            $table->dropColumn('serial_number');
        });
    }
};
