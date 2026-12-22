<?php

namespace App\Services\Booking;

use App\Models\ProjectHeadSubhead;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/** Legacy broker_id is a subhead accounting FK, not a dealer or mapping ID. */
final class BookingBrokerOptions
{
    private function activeDealerMappings(int $project)
    {
        $query=ProjectHeadSubhead::availableForPosting()->where('project_id',$project);
        if(!Schema::hasTable('dealers'))return $query->whereRaw('1=0');
        return $query->whereExists(function($dealer)use($project){
                $dealer->selectRaw('1')->from('dealers')
                    ->whereColumn('dealers.project_head_subhead_id','project_head_subheads.id')
                    ->where('dealers.project_id',$project)->where('dealers.is_active',1);
            });
    }

    public function valid(int $project,int $subhead):bool
    {
        return $this->activeDealerMappings($project)->where('subhead_accounting_id',$subhead)->exists();
    }

    public function options(int $project,?int $current=null):Collection
    {
        $options=$this->activeDealerMappings($project)->with('subheadAccounting')->get()
            ->pluck('subheadAccounting')->filter();
        // Keep the already saved (possibly historical/non-dealer) broker visible
        // on existing bookings, without authorizing it as a new selection.
        if($current!==null&&!$options->contains('id',$current)){
            $saved=ProjectHeadSubhead::query()->where('project_id',$project)
                ->where('subhead_accounting_id',$current)->with('subheadAccounting')->first();
            if($saved?->subheadAccounting)$options->push($saved->subheadAccounting);
        }
        return $options->unique('id')->sortBy('name')->values();
    }
}
