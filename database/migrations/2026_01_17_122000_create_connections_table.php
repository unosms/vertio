<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('connections', function (Blueprint $table) {
            $table->id();
            $table->string('a_type');
            $table->unsignedBigInteger('a_id');
            $table->string('b_type');
            $table->unsignedBigInteger('b_id');
            $table->text('note')->nullable();
            $table->timestamps();

            $table->index(['a_type', 'a_id']);
            $table->index(['b_type', 'b_id']);
            $table->unique(['a_type', 'a_id', 'b_type', 'b_id']);
        });

        DB::statement("CREATE UNIQUE INDEX connections_port_a_unique ON connections (a_type, a_id) WHERE a_type IN ('ODF_PORT','SPLITTER_PORT','OLT_PORT')");
        DB::statement("CREATE UNIQUE INDEX connections_port_b_unique ON connections (b_type, b_id) WHERE b_type IN ('ODF_PORT','SPLITTER_PORT','OLT_PORT')");
    }

    public function down(): void
    {
        Schema::dropIfExists('connections');
    }
};
