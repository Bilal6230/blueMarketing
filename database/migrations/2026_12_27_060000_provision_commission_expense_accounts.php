<?php

use App\Services\Finance\CommissionExpenseAccount;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if(!Schema::hasTable('project_head_account_types') || !Schema::hasTable('project_head_subheads'))return;
        DB::table('projects')->where('is_active',1)
            ->when(Schema::hasColumn('projects','deleted_at'),fn($q)=>$q->whereNull('deleted_at'))
            ->orderBy('id')->each(function($project){
                // Missing, inactive or ambiguous project heads remain unchanged:
                // the project administrator must review the chart configuration.
                app(CommissionExpenseAccount::class)->provision((int)$project->id);
            });
    }

    public function down(): void
    {
        // Forward-only data provisioning: never delete a financial account
        // that may now have vouchers/ledger history.
    }
};
