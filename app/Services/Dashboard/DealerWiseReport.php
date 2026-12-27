<?php
namespace App\Services\Dashboard;

use App\Services\Finance\DealerCommissionLedger;
use App\Models\Dealer;
use Illuminate\Support\Facades\DB;

final class DealerWiseReport
{
    public function report(int $project):array
    {
        return DB::transaction(function()use($project){
            DB::table('projects')->where('id',$project)->where('is_active',1)->lockForUpdate()->firstOrFail();
            $agreements=DB::table('booking_dealer_agreements as a')->join('bookings as b','b.id','=','a.booking_id')
                ->where('b.project_id',$project)->whereNull('b.deleted_at')->where('b.lifecycle_status','approved')
                ->where('b.status','active')->where('b.cancel_status','0')->whereNull('b.cancel_posted_at')
                ->join('dealers as ad',fn($j)=>$j->on('ad.id','=','a.dealer_id')->on('ad.project_id','=','b.project_id'))
                ->select('a.dealer_id','b.id as booking_id','b.total_price','a.agreed_amount')->get()->groupBy('dealer_id');
            // broker_id is the subhead ID, not the dealer ID. Match it via the
            // exact project-account pivot and include finalized legacy bookings.
            $brokers=DB::table('bookings as b')
                ->join('project_head_subheads as p',fn($j)=>$j->on('p.subhead_accounting_id','=','b.broker_id')->on('p.project_id','=','b.project_id'))
                ->join('dealers as d',fn($j)=>$j->on('d.project_head_subhead_id','=','p.id')->on('d.project_id','=','b.project_id'))
                ->where('b.project_id',$project)->whereNull('b.deleted_at')
                ->where(fn($q)=>$q->whereNull('b.lifecycle_status')->orWhere('b.lifecycle_status','approved'))
                ->where('b.status','active')->where('b.cancel_status','0')->whereNull('b.cancel_posted_at')
                ->select('d.id as dealer_id','b.id as booking_id','b.total_price')->get()->groupBy('dealer_id');
            $rows=[];
            foreach(Dealer::query()->where('project_id',$project)->orderBy('id')->get() as $dealer){
                $ledger=app(DealerCommissionLedger::class)->report($project,(int)$dealer->id);
                $a=$agreements->get($dealer->id,collect());
                $b=$brokers->get($dealer->id,collect())->concat($a)->unique('booking_id');
                $rows[]=['id'=>(int)$dealer->id,'code'=>$dealer->code,'name'=>$dealer->name,'status'=>$dealer->is_active?'Active':'Inactive',
                    'bookings'=>$b->count(),'sale'=>$b->reduce(fn($sum,$booking)=>bcadd($sum,(string)$booking->total_price,2),'0.00'),
                    'agreements'=>$a->count(),'agreed'=>$a->reduce(fn($sum,$row)=>bcadd($sum,(string)$row->agreed_amount,2),'0.00'),
                    'complete'=>$ledger['complete'],'difference'=>$ledger['difference'],'issues'=>count($ledger['issues'])]+$ledger['totals'];
            }
            return $rows;
        },3);
    }
}
