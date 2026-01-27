<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('cables', function (Blueprint $table) {
            $table->string('cable_type', 20)->default('feeder')->after('tube_count');
            $table->string('status', 30)->default('in_service')->after('cable_type');
            $table->string('owner', 100)->nullable()->after('status');
            $table->string('tenant', 100)->nullable()->after('owner');
        });

        Schema::table('closures', function (Blueprint $table) {
            $table->string('status', 30)->default('in_service')->after('type');
            $table->string('owner', 100)->nullable()->after('status');
            $table->string('tenant', 100)->nullable()->after('owner');
        });
    }

    public function down(): void
    {
        Schema::table('closures', function (Blueprint $table) {
            $table->dropColumn(['status', 'owner', 'tenant']);
        });

        Schema::table('cables', function (Blueprint $table) {
            $table->dropColumn(['cable_type', 'status', 'owner', 'tenant']);
        });
    }
};
