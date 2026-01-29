<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('closure_fibers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('closure_id')
                ->constrained('closures')
                ->cascadeOnDelete();
            $table->foreignId('fiber_id')
                ->constrained('fibers')
                ->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['closure_id', 'fiber_id']);
            $table->unique(['fiber_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('closure_fibers');
    }
};
