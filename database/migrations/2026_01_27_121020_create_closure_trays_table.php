<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('closure_trays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('closure_id')->constrained('closures')->cascadeOnDelete();
            $table->unsignedInteger('tray_no');
            $table->string('label')->nullable();
            $table->timestamps();

            $table->unique(['closure_id', 'tray_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('closure_trays');
    }
};
