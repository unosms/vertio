<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('terminal_port_fibers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('terminal_port_id')->constrained('terminal_ports')->cascadeOnDelete();
            $table->foreignId('fiber_id')->constrained('fibers')->cascadeOnDelete();
            $table->string('status', 30)->default('in_service');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['terminal_port_id']);
            $table->index(['fiber_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('terminal_port_fibers');
    }
};
