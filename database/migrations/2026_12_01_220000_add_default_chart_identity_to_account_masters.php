<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['account_types','head_accountings','subhead_accountings'] as $tableName) {
            if (!Schema::hasColumn($tableName, 'default_code')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    // Deterministic stable identity even if an editable name is changed.
                    $table->string('default_code', 100)->nullable()->unique();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['account_types','head_accountings','subhead_accountings'] as $tableName) {
            if (Schema::hasColumn($tableName, 'default_code')) {
                Schema::table($tableName, fn (Blueprint $table) => $table->dropColumn('default_code'));
            }
        }
    }
};