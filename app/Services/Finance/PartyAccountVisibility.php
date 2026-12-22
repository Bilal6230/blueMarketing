<?php

namespace App\Services\Finance;

use App\Models\SubheadAccounting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Generic party definitions are shared masters. Customer/plot-linked parties
 * are project-scoped; never offer or expose a foreign-only identity.
 */
final class PartyAccountVisibility
{
    public function query(int $projectId): Builder
    {
        abort_unless($projectId>0,403,'Select a project first.');
        $linked=DB::table('project_head_subheads as scope_mapping')
            ->selectRaw('1')->whereColumn('scope_mapping.subhead_accounting_id','subhead_accountings.id')
            ->where(fn($q)=>$q->whereNotNull('scope_mapping.customer_id')->orWhereNotNull('scope_mapping.plot_id'));
        return SubheadAccounting::query()->where(function(Builder $query)use($linked,$projectId):void{
            $query->whereNotExists(clone $linked)
                ->orWhereExists((clone $linked)->where('scope_mapping.project_id',$projectId));
        });
    }

    public function assertVisible(int $projectId,int $subheadId): void
    {
        abort_unless($this->query($projectId)->whereKey($subheadId)->exists(),404,'Party account not found in the selected project.');
    }
}
