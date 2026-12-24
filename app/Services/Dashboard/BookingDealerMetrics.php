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
            $totals=array_fill_keys(['sale','recovery','customer_due','agreed','approved','paid','outstanding','available','pending','held'],'0.00');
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
                    $receipts=app(BookingRecoveryReport::class)->receipts($booking);
                    $paid='0.00';
                    foreach($receipts as $receipt){
                        if(isset($seen[$receipt->id]))throw new \DomainException('DUPLICATE_RECEIPT_ATTRIBUTION');
                        $paid=bcadd($paid,(string)\App\Services\Finance\FinancialAmountColumns::credit($receipt,true),2);
                    }
                    foreach($receipts as $receipt){
                        $seen[$receipt->id]=true;
                        $month=substr((string)$receipt->date,0,7);
                        if(isset($months[$month]))$months[$month]['recovery']=bcadd($months[$month]['recovery'],(string)\App\Services\Finance\FinancialAmountColumns::credit($receipt,true),2);
                    }
                    $totals['recovery']=bcadd($totals['recovery'],$paid,2);
                    $current=app(BookingRecoveryReport::class)->currentReceipts($booking)->reduce(fn($sum,$row)=>bcadd($sum,(string)\App\Services\Finance\FinancialAmountColumns::credit($row,true),2),'0.00');
                    $due=bcsub(bcsub($sale,$current,2),app(BookingRecoveryReport::class)->transferredCredit($booking),2);
                    if(bccomp($due,'0',2)>0)$totals['customer_due']=bcadd($totals['customer_due'],$due,2);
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
