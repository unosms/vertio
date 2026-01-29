<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('tubes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cable_id')->constrained('cables')->cascadeOnDelete();
            $table->unsignedInteger('tube_no');
            $table->string('color')->nullable();
            $table->timestamps();

            $table->unique(['cable_id', 'tube_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tubes');
    }
};
