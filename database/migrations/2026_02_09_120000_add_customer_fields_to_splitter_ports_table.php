<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('splitter_ports', function (Blueprint $table) {
            $table->string('customer_external_id', 120)
                ->nullable()
                ->after('status');
            $table->string('customer_name', 255)
                ->nullable()
                ->after('customer_external_id');
            $table->string('customer_username', 120)
                ->nullable()
                ->after('customer_name');
            $table->string('customer_status', 30)
                ->nullable()
                ->after('customer_username');
            $table->timestamp('customer_assigned_at')
                ->nullable()
                ->after('customer_status');
            $table->timestamp('customer_synced_at')
                ->nullable()
                ->after('customer_assigned_at');

            $table->index('customer_external_id');
        });
    }

    public function down(): void
    {
        Schema::table('splitter_ports', function (Blueprint $table) {
            $table->dropIndex(['customer_external_id']);
            $table->dropColumn([
                'customer_external_id',
                'customer_name',
                'customer_username',
                'customer_status',
                'customer_assigned_at',
                'customer_synced_at',
            ]);
        });
    }
};
