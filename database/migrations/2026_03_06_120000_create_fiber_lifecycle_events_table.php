<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('fiber_lifecycle_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fiber_id')->constrained('fibers')->cascadeOnDelete();
            $table->foreignId('cable_id')->constrained('cables')->cascadeOnDelete();
            $table->string('event_type', 50);
            $table->string('asset_type', 20)->nullable();
            $table->unsignedBigInteger('asset_id')->nullable();
            $table->unsignedBigInteger('closure_id')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('occurred_at');
            $table->timestamps();

            $table->index(['fiber_id', 'occurred_at'], 'fiber_lifecycle_fiber_time_idx');
            $table->index(['cable_id', 'occurred_at'], 'fiber_lifecycle_cable_time_idx');
            $table->index(['asset_type', 'asset_id'], 'fiber_lifecycle_asset_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fiber_lifecycle_events');
    }
};
