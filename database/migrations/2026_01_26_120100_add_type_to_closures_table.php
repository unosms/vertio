<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('closures', function (Blueprint $table) {
            $table->string('type', 8)->default('FSB')->after('name');
        });

        DB::table('closures')->whereNull('type')->update(['type' => 'FSB']);
    }

    public function down(): void
    {
        Schema::table('closures', function (Blueprint $table) {
            $table->dropColumn('type');
        });
    }
};
