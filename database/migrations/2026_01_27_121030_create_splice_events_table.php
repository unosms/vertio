<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('splice_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('closure_id')->constrained('closures')->cascadeOnDelete();
            $table->foreignId('tray_id')->nullable()->constrained('closure_trays')->nullOnDelete();
            $table->foreignId('fiber_a_id')->constrained('fibers')->cascadeOnDelete();
            $table->foreignId('fiber_b_id')->constrained('fibers')->cascadeOnDelete();
            $table->decimal('loss_db', 5, 2)->nullable();
            $table->string('splice_type', 20)->default('fusion');
            $table->text('notes')->nullable();
            $table->timestamp('spliced_at')->nullable();
            $table->timestamps();

            $table->index(['fiber_a_id']);
            $table->index(['fiber_b_id']);
            $table->index(['closure_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('splice_events');
    }
};
