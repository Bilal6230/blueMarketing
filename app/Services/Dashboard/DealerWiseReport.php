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
                ->groupBy('a.dealer_id')->selectRaw('a.dealer_id, COUNT(*) as agreements, COUNT(DISTINCT b.id) as bookings, SUM(a.agreed_amount) as agreed')->get()->keyBy('dealer_id');
            $rows=[];
            foreach(Dealer::query()->where('project_id',$project)->orderBy('id')->get() as $dealer){
                $ledger=app(DealerCommissionLedger::class)->report($project,(int)$dealer->id);
                $a=$agreements->get($dealer->id);
                $rows[]=['id'=>(int)$dealer->id,'code'=>$dealer->code,'name'=>$dealer->name,'status'=>$dealer->is_active?'Active':'Inactive',
                    'bookings'=>(int)($a->bookings??0),'agreements'=>(int)($a->agreements??0),'agreed'=>bcadd((string)($a->agreed??0),'0',2),
                    'complete'=>$ledger['complete'],'difference'=>$ledger['difference'],'issues'=>count($ledger['issues'])]+$ledger['totals'];
            }
            return $rows;
        },3);
    }
}
