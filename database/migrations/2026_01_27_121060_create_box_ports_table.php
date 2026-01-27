<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('box_ports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('closure_id')->constrained('closures')->cascadeOnDelete();
            $table->unsignedInteger('port_no');
            $table->string('label')->nullable();
            $table->string('status', 30)->default('available');
            $table->timestamps();

            $table->unique(['closure_id', 'port_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('box_ports');
    }
};
