<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('olts')) {
            return;
        }

        $missing = [
            'site_id' => !Schema::hasColumn('olts', 'site_id'),
            'vendor' => !Schema::hasColumn('olts', 'vendor'),
            'model' => !Schema::hasColumn('olts', 'model'),
            'mgmt_ip' => !Schema::hasColumn('olts', 'mgmt_ip'),
            'rack' => !Schema::hasColumn('olts', 'rack'),
            'u_position' => !Schema::hasColumn('olts', 'u_position'),
            'status' => !Schema::hasColumn('olts', 'status'),
            'notes' => !Schema::hasColumn('olts', 'notes'),
            'created_at' => !Schema::hasColumn('olts', 'created_at'),
            'updated_at' => !Schema::hasColumn('olts', 'updated_at'),
        ];

        if (!array_filter($missing)) {
            return;
        }

        Schema::table('olts', function (Blueprint $table) use ($missing) {
            if ($missing['site_id']) {
                $table->unsignedBigInteger('site_id')->nullable()->index();
            }
            if ($missing['vendor']) {
                $table->string('vendor', 50)->nullable();
            }
            if ($missing['model']) {
                $table->string('model', 50)->nullable();
            }
            if ($missing['mgmt_ip']) {
                $table->string('mgmt_ip', 50)->nullable();
            }
            if ($missing['rack']) {
                $table->string('rack', 50)->nullable();
            }
            if ($missing['u_position']) {
                $table->string('u_position', 20)->nullable();
            }
            if ($missing['status']) {
                $table->string('status')->default('active');
            }
            if ($missing['notes']) {
                $table->text('notes')->nullable();
            }

            if ($missing['created_at'] && $missing['updated_at']) {
                $table->timestamps();
            } elseif ($missing['created_at']) {
                $table->timestamp('created_at')->nullable();
            } elseif ($missing['updated_at']) {
                $table->timestamp('updated_at')->nullable();
            }
        });

        if (Schema::hasColumn('olts', 'status')) {
            DB::table('olts')
                ->whereNull('status')
                ->update(['status' => 'active']);
        }
    }

    public function down(): void
    {
        // No-op: reconciliation migration for environments with pre-existing schema.
    }
};
