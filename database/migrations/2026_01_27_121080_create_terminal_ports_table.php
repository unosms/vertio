<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('terminal_ports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('building_id')->constrained('buildings')->cascadeOnDelete();
            $table->unsignedInteger('port_no');
            $table->string('label')->nullable();
            $table->string('status', 30)->default('available');
            $table->timestamps();

            $table->unique(['building_id', 'port_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terminal_ports');
    }
};
