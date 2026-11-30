<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('account_types', 'project_id')) {
            Schema::table('account_types', function (Blueprint $table) {
                $table->unsignedBigInteger('project_id')->nullable()->index();
            });
        }
        // Existing default categories are shared across all projects.
        DB::table('account_types')->whereIn('name', ['Assets','Owner','Recovery','Expense','Amanat Payments'])
            ->update(['project_id' => null, 'status' => 1]);

        if (!Schema::hasTable('project_head_account_types')) {
            Schema::create('project_head_account_types', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('project_id');
                $table->unsignedBigInteger('head_accounting_id');
                $table->unsignedBigInteger('account_type_id')->nullable();
                $table->timestamps();
                $table->unique(['project_id','head_accounting_id'], 'phat_project_head_unique');
                $table->index('account_type_id');
            });
        }
        // Convert the legacy master field to nullable before clearing placeholder IDs.
        if (Schema::hasColumn('head_accountings', 'acct_type')) {
            Schema::table('head_accountings', function (Blueprint $table) {
                $type = Schema::getColumnType('head_accountings', 'acct_type');
                if ($type === 'bigint') $table->bigInteger('acct_type')->nullable()->change();
                else $table->integer('acct_type')->nullable()->change();
            });
        }
        // Legacy "Please Update" and zero are placeholders, never real categories.
        $placeholderIds = DB::table('account_types')
            ->where('name', 'Please Update')->orWhere('id', 0)->pluck('id')->all();
        if (Schema::hasColumn('head_accountings','acct_type')) {
            DB::table('head_accountings')->where(function ($q) use ($placeholderIds) {
                $q->where('acct_type', 0);
                if ($placeholderIds) $q->orWhereIn('acct_type', $placeholderIds);
            })->update(['acct_type' => null]);
        }
        if ($placeholderIds) {
            // Only delete placeholder records once all master references are gone.
            foreach ($placeholderIds as $id) {
                if (!DB::table('head_accountings')->where('acct_type', $id)->exists()) {
                    DB::table('account_types')->where('id', $id)->delete();
                }
            }
        }
    }

    public function down(): void
    {
        // Legacy placeholder removal and pending assignments are intentionally not reversed.
        Schema::dropIfExists('project_head_account_types');
        if (Schema::hasColumn('account_types','project_id')) {
            Schema::table('account_types', fn (Blueprint $table) => $table->dropColumn('project_id'));
        }
    }
};
