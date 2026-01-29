<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('odfs', function (Blueprint $table) {
            $table->string('rack', 50)->nullable();
            $table->string('u_position', 20)->nullable();
            $table->unsignedInteger('capacity_ports')->default(0);
            $table->text('notes')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('odfs', function (Blueprint $table) {
            $table->dropColumn(['rack', 'u_position', 'capacity_ports', 'notes']);
        });
    }
};
