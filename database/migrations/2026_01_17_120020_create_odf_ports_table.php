<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('odf_ports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tray_id')->constrained('odf_trays')->cascadeOnDelete();
            $table->unsignedInteger('port_no');
            $table->string('status')->default('free');
            $table->timestamps();

            $table->unique(['tray_id', 'port_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('odf_ports');
    }
};
