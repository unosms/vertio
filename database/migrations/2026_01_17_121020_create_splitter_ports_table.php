<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('splitter_ports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('splitter_id')->constrained('splitters')->cascadeOnDelete();
            $table->unsignedInteger('port_no');
            $table->string('status')->default('free');
            $table->timestamps();

            $table->unique(['splitter_id', 'port_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('splitter_ports');
    }
};
