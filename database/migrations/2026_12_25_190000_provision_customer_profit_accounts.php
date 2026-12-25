<?php

use App\Services\Booking\BookingSalesAccounts;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('projects','financial_account_mappings') || !Schema::hasTable('project_head_account_types')) return;
        // Only provision heads already linked to this project; no chart or
        // ledger history is changed, and no table/column is created.
        DB::table('projects')->when(Schema::hasColumn('projects','deleted_at'),fn($q)=>$q->whereNull('deleted_at'))->when(Schema::hasColumn('projects','is_active'),fn($q)=>$q->where('is_active',1))->orderBy('id')->each(function($project){
            $heads=DB::table('project_head_account_types as t')->join('head_accountings as h','h.id','=','t.head_accounting_id')
                ->where('t.project_id',$project->id)->where('h.is_active',1)
                ->when(Schema::hasColumn('head_accountings','deleted_at'),fn($q)=>$q->whereNull('h.deleted_at'))
                ->when(Schema::hasColumn('project_head_account_types','deleted_at'),fn($q)=>$q->whereNull('t.deleted_at'))
                ->where(function($q){
                    $q->whereIn('h.name',['Residential Plot Sales','Commercial Plot Sales']);
                    if(Schema::hasColumn('head_accountings','default_code'))$q->orWhereIn('h.default_code',array_map(
                        fn($name)=>\App\Services\Finance\DefaultChartOfAccountsService::defaultCode('head',$name),['Residential Plot Sales','Commercial Plot Sales']));
                })->pluck('h.id')->unique();
            foreach($heads as $head)BookingSalesAccounts::ensure((int)$project->id,(int)$head);
        });
    }

    public function down(): void
    {
        // Forward-only data provisioning. Deleting accounts could invalidate
        // a previously posted cancellation/resale, even if deployment rolls back.
    }
};
