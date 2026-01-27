<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('closure_fibers', function (Blueprint $table) {
            $table->dropUnique('closure_fibers_fiber_id_unique');
        });
    }

    public function down(): void
    {
        Schema::table('closure_fibers', function (Blueprint $table) {
            $table->unique('fiber_id');
        });
    }
};
