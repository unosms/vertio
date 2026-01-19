<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('olt_ports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('olt_board_id')->constrained('olt_boards')->cascadeOnDelete();
            $table->unsignedInteger('port_number');
            $table->string('port_role', 20)->default('PON');
            $table->string('label', 50)->nullable();
            $table->string('status')->default('available');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['olt_board_id', 'port_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('olt_ports');
    }
};
