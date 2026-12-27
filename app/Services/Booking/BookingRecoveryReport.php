<?php
namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\CustomerLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-side receipt attribution. Exact booking links win; legacy fallback
 * is restricted to a unique historical sale for the same customer and plot.
 * Never use arbitrary customer-ledger outflows as recovered installments.
 */
final class BookingRecoveryReport
{
    public function receipts(Booking $booking): \Illuminate\Support\Collection
    {
        if($booking->lifecycle_status!==null && $booking->lifecycle_status!=='approved')return collect();
        $query=CustomerLedger::query()->where('project_id',$booking->project_id)
            ->where('plot_id',$booking->plot_id)
            ->where('transaction_type','PPR')->where('is_active',1)
            ->where(function($q){
                $q->where(fn($cash)=>$cash->where('payment_type',1)->whereNull('passing_status'))
                    ->orWhere(fn($bank)=>$bank->whereIn('payment_type',[2,3])->where('passing_status',1));
            });
        if($booking->lifecycle_status==='approved'){
            $ids=app(BookingPaidAmountResolver::class)->resolve($booking, false, true)['counted_receipt_ids'];
            return $query->whereIn('id',$ids)->orderBy('date')->orderBy('id')->get();
        }
        $query->where('customer_id',$booking->customer_id);
        $unique=Booking::lifecycleQuery()->withTrashed()->when(Schema::hasColumn('bookings','lifecycle_status'),fn($query)=>$query->where(function($q){$q->whereNull('lifecycle_status')->orWhere('lifecycle_status','approved');}))->where('project_id',$booking->project_id)->where('customer_id',$booking->customer_id)
            ->where('plot_id',$booking->plot_id)->count()===1;
        if(Schema::hasTable('booking_vouchers')){
            $query->where(function($q)use($booking,$unique){
                $q->whereHas('bookingVoucher',fn($link)=>$link->where('booking_id',$booking->id));
                if($unique)$q->orWhereDoesntHave('bookingVoucher',fn($link)=>$link->whereNotNull('booking_id'));
            });
        }elseif(!$unique){return collect();}
        return $query->whereDate('date','>=',substr((string)$booking->booking_date,0,10))
            ->when($booking->cancel_posted_at !== null,fn($q)=>$q->whereDate('date','<=',substr((string)$booking->cancel_posted_at,0,10)))
            ->orderBy('date')->orderBy('id')->get();
    }

    /** Current owner principal recovery, not historical cash collected from
     * other owners. Mode A leaves prior receipts in historical recovery only. */
    public function currentReceipts(Booking $booking): \Illuminate\Support\Collection
    {
        $history = BookingTransferRecoveryHistory::forCurrentOwner($booking);
        return $this->receipts($booking)->filter(
            fn($receipt) => BookingTransferRecoveryHistory::currentReceipt($booking,$receipt,$history)
        )->values();
    }

    public function transferredCredit(Booking $booking): string
    {
        return $this->transferredCreditEvidence($booking)['amount'];
    }

    /** A shifted amount is current-owner credit, not a fresh cash receipt. */
    public function transferredCreditEvidence(Booking $booking): array
    {
        $history=BookingTransferRecoveryHistory::forCurrentOwner($booking);
        $amount=BookingTransferRecoveryHistory::currentCredit($booking,$history);
        $periods=$history['periods']??[];
        $last=end($periods);
        return ['amount'=>$amount,'date'=>$last['transfer_date']??null];
    }

    public function paid(Booking $booking): string
    {
        return $this->receipts($booking)->reduce(fn($sum,$row)=>bcadd($sum,(string)\App\Services\Finance\FinancialAmountColumns::credit($row,true),2),'0.00');
    }

    /** Outstanding scheduled dues and full booking balance, using the same counted receipts. */
    public static function balances(string $due, string $total, string $paid): array
    {
        $short = bcsub($due, $paid, 2);
        $overall = bcsub($total, $paid, 2);
        return [
            'balance' => bccomp($short, '0', 2) > 0 ? $short : '0.00',
            'overall_balance' => bccomp($overall, '0', 2) > 0 ? $overall : '0.00',
        ];
    }

    public function project(int $project): array
    {
        $sale='0.00';$paid='0.00';$due='0.00';
        foreach(Booking::where('project_id',$project)->where('cancel_status','0')->whereNull('cancel_posted_at')->where('status','active')->cursor() as $booking){
            $received=$this->paid($booking);
            $sale=bcadd($sale,(string)$booking->total_price,2);$paid=bcadd($paid,$received,2);
            $current=$this->currentReceipts($booking)->reduce(fn($sum,$row)=>bcadd($sum,(string)\App\Services\Finance\FinancialAmountColumns::credit($row,true),2),'0.00');
            $outstanding=bcsub(bcsub((string)$booking->total_price,$current,2),$this->transferredCredit($booking),2);
            if(bccomp($outstanding,'0',2)>0)$due=bcadd($due,$outstanding,2);
        }
        return ['sale'=>$sale,'paid'=>$paid,'due'=>$due];
    }
}
