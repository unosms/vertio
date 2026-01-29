<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('patch_cords', function (Blueprint $table) {
            $table->id();
            $table->string('label')->nullable();
            $table->decimal('length_m', 8, 2)->nullable();
            $table->string('connector_type', 50)->nullable();
            $table->string('color', 50)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patch_cords');
    }
};
