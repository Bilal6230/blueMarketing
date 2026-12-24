<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('journal_vouchers','transfer_settlement')) {
            Schema::table('journal_vouchers',fn(Blueprint $t)=>$t->json('transfer_settlement')->nullable());
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('journal_vouchers','transfer_settlement')) {
            if (DB::table('journal_vouchers')->whereNotNull('transfer_settlement')->exists()) {
                throw new \RuntimeException('Transfer settlement evidence exists; a reviewed rollback is required.');
            }
            Schema::table('journal_vouchers',fn(Blueprint $t)=>$t->dropColumn('transfer_settlement'));
        }
    }
};
