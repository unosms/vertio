<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('fibers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cable_id')->constrained('cables')->cascadeOnDelete();
            $table->foreignId('tube_id')->nullable()->constrained('tubes')->nullOnDelete();
            $table->unsignedInteger('fiber_no');
            $table->string('color')->nullable();
            $table->timestamps();

            $table->unique(['cable_id', 'fiber_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fibers');
    }
};
