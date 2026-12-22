<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Services\Finance\OriginalCustomerWorkflow;
use Illuminate\Support\Facades\DB;

/** Read-only evidence gate. Never repairs or reassigns historical ledger rows. */
final class HistoricalCancellation
{
    public function assertReconciled(Booking $booking): void
    {
        abort_unless($booking->lifecycle_status===null && (int)$booking->cancel_status===1 && $booking->cancel_posted_at,409,'Historical cancellation is incomplete.');
        $project=(int)$booking->project_id;
        $sale=OriginalCustomerWorkflow::money($booking->total_price);
        abort_unless($sale!=='0.00' && OriginalCustomerWorkflow::money($booking->cancel_sale_amount)===$sale,409,'Historical sale amount changed.');
        $original=DB::table('journal_vouchers')->where('project_id',$project)->where('type','SV')
            ->where('reference','BOOKING-'.$booking->id)->whereNull('deleted_at')->get();
        $cancel=DB::table('journal_vouchers')->where('project_id',$project)->where('type','SV')
            ->whereIn('reference',in_array($booking->cancel_type,['resale','re_sale'],true)
                ? ['CANCEL-'.$booking->id.'-RE_SALE','CANCEL-'.$booking->id.'-RESALE']
                : ['CANCEL-'.$booking->id.'-'.strtoupper($booking->cancel_type)])->whereNull('deleted_at')->get();
        abort_unless($original->count()===1 && $cancel->count()===1,409,'Historical sale or cancellation journal missing or ambiguous.');
        $account=null;
        foreach([$original->first(),$cancel->first()] as $index=>$journal){
            $details=DB::table('journal_voucher_details')->where('journal_voucher_id',$journal->id)->whereNull('deleted_at')->get();
            $debit='0.00';$credit='0.00';$customerLines=0;$saleLines=0;
            foreach($details as $detail){
                $mapping=DB::table('project_head_subheads')->where('project_id',$project)->where('id',$detail->account_id)->first();
                $lines=DB::table('ledgers')->where('type','SV')->where('type_id',$journal->id)->where('journal_voucher_detail_id',$detail->id)
                    ->where('reference',$booking->id)->where('project_head_subheads_id',$detail->account_id)->where('is_active',1)->get();
                abort_unless($mapping && $lines->count()===1,409,'Historical ledger custody invalid.');
                $line=$lines->first();
                $d=OriginalCustomerWorkflow::money($detail->debit);$c=OriginalCustomerWorkflow::money($detail->credit);
                abort_unless($d===OriginalCustomerWorkflow::money(\App\Services\Finance\FinancialAmountColumns::debit($line,true)) && $c===OriginalCustomerWorkflow::money(\App\Services\Finance\FinancialAmountColumns::credit($line,true)),409,'Historical ledger amount changed.');
                $debit=bcadd($debit,$d,2);$credit=bcadd($credit,$c,2);
                if((int)$mapping->customer_id===(int)$booking->customer_id && (int)$mapping->plot_id===(int)$booking->plot_id){
                    $customerLines++;
                    if($index===0){
                        $account=(int)$mapping->id;
                        abort_unless($d==='0.00' && $c===$sale,409,'Historical customer sale invalid.');
                    }else{
                        $adjustment=OriginalCustomerWorkflow::money($booking->cancel_adjustment_amount??0);
                        $expected=match($booking->cancel_effect){
                            'give_profit'=>bcadd($sale,$adjustment,2),
                            'charge_customer'=>bcsub($sale,$adjustment,2),
                            'none',null=>$sale,
                            default=>throw new \DomainException('Unknown historical cancellation effect.'),
                        };
                        abort_unless((int)$mapping->id===$account && $c==='0.00' && $d===$expected,409,'Historical cancellation customer amount invalid.');
                    }
                }
                if((int)$mapping->head_accounting_id===16 && (int)$mapping->subhead_accounting_id===123){
                    $saleLines++;
                    abort_unless($index===0?($d===$sale && $c==='0.00'):($d==='0.00' && $c===$sale),409,'Historical total sale reversal invalid.');
                }
            }
            abort_unless($customerLines===1 && $saleLines===1 && $debit===$credit && $debit===OriginalCustomerWorkflow::money($journal->total_debit)
                && $credit===OriginalCustomerWorkflow::money($journal->total_credit)
                && DB::table('ledgers')->where('type','SV')->where('type_id',$journal->id)->where('is_active',1)->count()===$details->count(),409,'Historical journal does not reconcile.');
        }
    }
}
