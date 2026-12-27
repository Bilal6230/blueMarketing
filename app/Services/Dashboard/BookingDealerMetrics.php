<?php
namespace App\Services\Dashboard;

use App\Models\Booking;
use App\Services\Booking\BookingRecoveryReport;
use App\Services\Finance\DealerCommissionLedger;
use Illuminate\Support\Facades\DB;

final class BookingDealerMetrics
{
    public function report(int $project): array
    {
        return DB::transaction(function()use($project){
            DB::table('projects')->where('id',$project)->where('is_active',1)->lockForUpdate()->firstOrFail();
            $totals=array_fill_keys(['sale','recovery','current_receipts','transferred_credit','customer_excess','customer_due','agreed','approved','paid','outstanding','available','pending','held'],'0.00');
            $issues=[];$bookingIncomplete=0;$dealerIncomplete=0;
            $months=[];$start=now()->startOfMonth()->subMonths(11);
            for($i=0;$i<12;$i++){
                $month=$start->copy()->addMonths($i);
                $months[$month->format('Y-m')]=['label'=>$month->format('M y'),'sale'=>'0.00','recovery'=>'0.00'];
            }
            $seen=[];
            $bookings=Booking::query()->where('project_id',$project)->where('status','active')
                ->where('cancel_status','0')->whereNull('cancel_posted_at');
            $count=(clone $bookings)->count();
            foreach($bookings->lazyById(100) as $booking){
                $sale=bcadd((string)$booking->total_price,'0',2);
                $totals['sale']=bcadd($totals['sale'],$sale,2);
                $month=substr((string)$booking->booking_date,0,7);
                if(isset($months[$month]))$months[$month]['sale']=bcadd($months[$month]['sale'],$sale,2);
                try{
                    $recovery=app(BookingRecoveryReport::class);
                    $receipts=$recovery->currentReceipts($booking);
                    $paid='0.00';
                    foreach($receipts as $receipt){
                        if(isset($seen[$receipt->id]))throw new \DomainException('DUPLICATE_RECEIPT_ATTRIBUTION');
                        $paid=bcadd($paid,(string)\App\Services\Finance\FinancialAmountColumns::credit($receipt,true),2);
                    }
                    $credit=$recovery->transferredCreditEvidence($booking);
                    $recovered=bcadd($paid,$credit['amount'],2);
                    $due=bcsub($sale,$recovered,2);
                    // Do not add a former owner's collections again or label a
                    // transfer adjustment as another cash receipt. Keep both
                    // components explicit and reconcile the current position.
                    foreach($receipts as $receipt){
                        $seen[$receipt->id]=true;
                        $month=substr((string)$receipt->date,0,7);
                        if(isset($months[$month]))$months[$month]['recovery']=bcadd($months[$month]['recovery'],(string)\App\Services\Finance\FinancialAmountColumns::credit($receipt,true),2);
                    }
                    $month=substr((string)$credit['date'],0,7);
                    if(isset($months[$month]))$months[$month]['recovery']=bcadd($months[$month]['recovery'],$credit['amount'],2);
                    $totals['current_receipts']=bcadd($totals['current_receipts'],$paid,2);
                    $totals['transferred_credit']=bcadd($totals['transferred_credit'],$credit['amount'],2);
                    $totals['recovery']=bcadd($totals['recovery'],$recovered,2);
                    if(bccomp($due,'0',2)>0)$totals['customer_due']=bcadd($totals['customer_due'],$due,2);
                    elseif(bccomp($due,'0',2)<0)$totals['customer_excess']=bcsub($totals['customer_excess'],$due,2);
                }catch(\DomainException $e){
                    $bookingIncomplete++;
                    if(count($issues)<100)$issues[]='Booking #'.$booking->id.': '.$e->getMessage();
                }
            }
            $agreements=DB::table('booking_dealer_agreements as a')->join('bookings as b','b.id','=','a.booking_id')
                ->join('dealers as d',fn($j)=>$j->on('d.id','=','a.dealer_id')->on('d.project_id','=','b.project_id'))
                ->where('b.project_id',$project)->whereNull('b.deleted_at')->where('b.lifecycle_status','approved')
                ->where('b.status','active')->where('b.cancel_status','0')->whereNull('b.cancel_posted_at');
            foreach($agreements->get(['a.agreed_amount']) as $agreement)
                $totals['agreed']=bcadd($totals['agreed'],(string)$agreement->agreed_amount,2);
            $dealers=DB::table('dealers')->where('project_id',$project)->orderBy('id')->pluck('id');
            foreach($dealers as $dealer){
                $report=app(DealerCommissionLedger::class)->report($project,(int)$dealer);
                foreach(['approved'=>'credit','paid'=>'posted','outstanding'=>'outstanding','available'=>'available','pending'=>'pending','held'=>'held'] as $key=>$source)
                    $totals[$key]=bcadd($totals[$key],$report['totals'][$source],2);
                if(!$report['complete'])$dealerIncomplete++;
                foreach($report['issues'] as $issue)if(count($issues)<100)$issues[]='Dealer #'.$dealer.': '.$issue;
                if($report['difference']!==null&&bccomp($report['difference'],'0',2)!==0&&count($issues)<100)
                    $issues[]='Dealer #'.$dealer.': other permanent-account net movement PKR '.$report['difference'];
            }
            return ['totals'=>$totals,'booking_count'=>$count,'dealer_count'=>$dealers->count(),
                'booking_incomplete'=>$bookingIncomplete,'dealer_incomplete'=>$dealerIncomplete,'issues'=>$issues,'monthly'=>array_values($months)];
        },3);
    }
}
