<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('olt_boards', function (Blueprint $table) {
            $table->id();
            $table->foreignId('olt_id')->constrained('olts')->cascadeOnDelete();
            $table->unsignedInteger('slot_number');
            $table->string('board_type', 20)->default('PON');
            $table->string('model', 50)->nullable();
            $table->string('serial_number', 100)->nullable();
            $table->string('status')->default('active');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['olt_id', 'slot_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('olt_boards');
    }
};
