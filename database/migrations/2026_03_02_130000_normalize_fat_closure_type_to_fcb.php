<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('closures')
            ->whereRaw("UPPER(TRIM(type)) = 'FAT'")
            ->update(['type' => 'FCB']);
    }

    public function down(): void
    {
        // Irreversible normalization of legacy alias FAT to canonical FCB.
    }
};

