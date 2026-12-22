<?php

namespace App\Services\Finance;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Display the exact, active acquisition source without treating cost as sale pricing. */
final class PlotPurchaseDirectoryRates
{
    public function forProject(int $projectId): Collection
    {
        if($projectId<1 || !Schema::hasTable('finance_plot_purchase_items') || !Schema::hasTable('finance_plot_purchases')){
            return collect();
        }
        return DB::table('finance_plot_purchase_items as item')
            ->join('finance_plot_purchases as purchase','purchase.id','=','item.purchase_id')
            ->join('plots as plot','plot.id','=','item.legacy_plot_id')
            ->where('purchase.project_id',$projectId)->where('plot.project_id',$projectId)
            ->when(Schema::hasColumn('finance_plot_purchase_items','is_active'),fn($q)=>$q->where('item.is_active',1))
            ->when(Schema::hasColumn('finance_plot_purchases','is_active'),fn($q)=>$q->where('purchase.is_active',1))
            ->when(Schema::hasColumn('finance_plot_purchases','deleted_at'),fn($q)=>$q->whereNull('purchase.deleted_at'))
            ->get(['item.legacy_plot_id','item.unit_rate','item.unit','item.amount'])
            ->groupBy('legacy_plot_id')->filter(fn($rows)=>$rows->count()===1)->map(fn($rows)=>$rows->first());
    }
}
