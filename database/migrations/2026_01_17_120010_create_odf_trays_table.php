<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('odf_trays', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odf_id')->constrained('odfs')->cascadeOnDelete();
            $table->unsignedInteger('tray_no');
            $table->timestamps();

            $table->unique(['odf_id', 'tray_no']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('odf_trays');
    }
};
