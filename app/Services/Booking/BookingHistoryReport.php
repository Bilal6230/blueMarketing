<?php
namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\BookingEditAudit;
use App\Models\JournalVoucher;
use Illuminate\Support\Facades\Schema;

final class BookingHistoryReport
{
    public function detail(Booking $booking): array
    {
        $cancelled=(string)$booking->cancel_status==='1'||$booking->cancel_posted_at!==null;
        $summary=['sale'=>(string)$booking->total_price,'paid'=>null,'outstanding'=>null,'payable'=>null,'refunded'=>null,'remaining'=>null,'warning'=>null];
        $events=[['date'=>(string)$booking->booking_date,'type'=>'Booking recorded','reference'=>(string)($booking->final_booking_number??$booking->id),'amount'=>(string)$booking->total_price,'note'=>'Recorded sale amount']];
        try {
            $receipts=app(BookingRecoveryReport::class)->receipts($booking);
            $summary['paid']=$receipts->reduce(fn($sum,$row)=>bcadd($sum,(string)\App\Services\Finance\FinancialAmountColumns::credit($row,true),2),'0.00');
            if(!$cancelled){
                $summary['current_paid']=app(BookingRecoveryReport::class)->currentReceipts($booking)->reduce(fn($sum,$row)=>bcadd($sum,(string)\App\Services\Finance\FinancialAmountColumns::credit($row,true),2),'0.00');
                $summary['transferred_credit']=app(BookingRecoveryReport::class)->transferredCredit($booking);
                $summary['outstanding']=bcsub(bcsub($summary['sale'],$summary['current_paid'],2),$summary['transferred_credit'],2);
            }
            foreach($receipts as $receipt)$events[]=['date'=>(string)$receipt->date,'type'=>'Counted plot receipt','reference'=>(string)$receipt->reference,'amount'=>(string)\App\Services\Finance\FinancialAmountColumns::credit($receipt,true),'note'=>'Included in received total'];
            if($cancelled && $booking->lifecycle_status==='approved'){
                $state=app(FinalBookingRefund::class)->state($booking);
                foreach(['payable','refunded','remaining'] as $key)$summary[$key]=$state[$key];
            }elseif($booking->lifecycle_status===null){
                $summary['warning']='Legacy receipts use historical attribution rules; cancellation refunds are not independently verified.';
            }
        }catch(\DomainException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface|\Illuminate\Validation\ValidationException $e){
            $summary['warning']='Financial reconciliation required. Unverified balances are unavailable.';
        }
        if($cancelled)$events[]=['date'=>(string)$booking->cancel_posted_at,'type'=>'Cancellation recorded','reference'=>(string)$booking->cancel_type,'amount'=>null,'note'=>(string)$booking->reason];
        if(Schema::hasTable('booking_edit_audits')){
            foreach(BookingEditAudit::where('project_id',$booking->project_id)->where('booking_id',$booking->id)->orderBy('id')->get() as $audit){
                $v=$audit->new_values??[];
                $events[]=['date'=>(string)($v['date']??$audit->created_at),'type'=>ucfirst(str_replace('_',' ',$audit->operation)),'reference'=>(string)($v['reference']??$audit->journal_voucher_id??''),'amount'=>$v['amount']??null,'note'=>(string)$audit->reason.' (recorded audit; not an additional receipt)'];
            }
        }
        foreach(JournalVoucher::where('project_id',$booking->project_id)->where(fn($q)=>$q->where('reference','TRANSFER-'.$booking->id)->orWhere('reference','like','TRANSFER-'.$booking->id.'-%'))->get() as $journal){
            $events[]=['date'=>(string)$journal->date,'type'=>'File transfer journal','reference'=>(string)$journal->reference,'amount'=>(string)$journal->total_debit,'note'=>'Recorded journal: '.$journal->status];
        }
        usort($events,fn($a,$b)=>strcmp($b['date'],$a['date']));
        return ['summary'=>$summary,'events'=>$events];
    }
}
