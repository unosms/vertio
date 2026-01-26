<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->text('description')->nullable()->after('type');
        });
        Schema::table('manholes', function (Blueprint $table) {
            $table->text('description')->nullable()->after('name');
        });
        Schema::table('towers', function (Blueprint $table) {
            $table->text('description')->nullable()->after('name');
        });
        Schema::table('buildings', function (Blueprint $table) {
            $table->text('description')->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn('description');
        });
        Schema::table('manholes', function (Blueprint $table) {
            $table->dropColumn('description');
        });
        Schema::table('towers', function (Blueprint $table) {
            $table->dropColumn('description');
        });
        Schema::table('buildings', function (Blueprint $table) {
            $table->dropColumn('description');
        });
    }
};
