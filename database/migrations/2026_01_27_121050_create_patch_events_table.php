<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('patch_events', function (Blueprint $table) {
            $table->id();
            $table->string('from_type');
            $table->unsignedBigInteger('from_id');
            $table->string('to_type');
            $table->unsignedBigInteger('to_id');
            $table->foreignId('patch_cord_id')->nullable()->constrained('patch_cords')->nullOnDelete();
            $table->decimal('length_m', 8, 2)->nullable();
            $table->string('connector_type', 50)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('patched_at')->nullable();
            $table->timestamps();

            $table->index(['from_type', 'from_id']);
            $table->index(['to_type', 'to_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patch_events');
    }
};
