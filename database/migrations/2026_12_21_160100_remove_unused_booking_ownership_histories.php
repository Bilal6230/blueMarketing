<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('booking_ownership_histories')) return;
        if (DB::table('booking_ownership_histories')->exists()) {
            throw new \RuntimeException('Ownership history table is not empty; preserve records before removal.');
        }
        Schema::drop('booking_ownership_histories');
    }

    public function down(): void
    {
        // Intentionally do not recreate obsolete storage.
    }
};
