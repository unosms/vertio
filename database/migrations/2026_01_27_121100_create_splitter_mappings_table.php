<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('splitter_mappings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('splitter_id')->constrained('splitters')->cascadeOnDelete();
            $table->foreignId('input_port_id')->constrained('splitter_ports')->cascadeOnDelete();
            $table->foreignId('output_port_id')->constrained('splitter_ports')->cascadeOnDelete();
            $table->foreignId('input_fiber_id')->nullable()->constrained('fibers')->nullOnDelete();
            $table->foreignId('output_fiber_id')->nullable()->constrained('fibers')->nullOnDelete();
            $table->string('status', 30)->default('in_service');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['splitter_id', 'input_port_id', 'output_port_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('splitter_mappings');
    }
};
