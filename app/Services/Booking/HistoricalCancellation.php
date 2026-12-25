<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\BookingVoucher;
use App\Models\CustomerLedger;
use App\Models\JournalVoucher;
use App\Models\Ledger;
use App\Services\Finance\FinancialAmountColumns;
use App\Services\Finance\OriginalCustomerWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only evidence gate. Never repairs or reassigns historical ledger rows. */
final class HistoricalCancellation
{
    /** A historical unpaid draft was never sold in the ledger. */
    public function genuineUnposted(Booking $booking): bool
    {
        if($booking->lifecycle_status!==null || (int)$booking->cancel_status!==1 || !$booking->cancel_posted_at
            || $booking->cancel_type!=='payment_not_received' || !in_array($booking->cancel_effect,['none','charge_customer'],true)
            || OriginalCustomerWorkflow::money($booking->cancel_adjustment_amount??0)!=='0.00') return false;
        return !JournalVoucher::withTrashed()->where('project_id',$booking->project_id)->where('type','SV')
                ->where(fn($q)=>$q->where('reference','BOOKING-'.$booking->id)->orWhere('reference','like','CANCEL-'.$booking->id.'-%')
                ->orWhere('reference','TRANSFER-'.$booking->id)->orWhere('reference','like','TRANSFER-'.$booking->id.'-%'))->exists()
            && !BookingVoucher::where('booking_id',$booking->id)->exists()
            && !CustomerLedger::query()->where('project_id',$booking->project_id)->where('plot_id',$booking->plot_id)
                ->where('customer_id',$booking->customer_id)->exists()
            && !Ledger::where('reference',$booking->id)->whereHas('projectHeadSubhead',fn($q)=>$q->where('project_id',$booking->project_id))->exists();
    }

    public function assertReconciled(Booking $booking): void
    {
        abort_unless($booking->lifecycle_status===null && (int)$booking->cancel_status===1 && $booking->cancel_posted_at,409,'Historical cancellation is incomplete.');
        $project=(int)$booking->project_id;
        $sale=OriginalCustomerWorkflow::money($booking->total_price);
        abort_unless($sale!=='0.00' && OriginalCustomerWorkflow::money($booking->cancel_sale_amount)===$sale,409,'Historical sale amount changed.');
        $hasTransfer=DB::table('journal_vouchers')->where('project_id',$project)->where('type','SV')
            ->where(fn($q)=>$q->where('reference','TRANSFER-'.$booking->id)->orWhere('reference','like','TRANSFER-'.$booking->id.'-%'))
            ->whereNull('deleted_at')->exists();
        $hasSplit=Schema::hasColumn('booking_edit_audits','operation') && DB::table('booking_edit_audits')
            ->where('project_id',$project)->where('booking_id',$booking->id)->where('operation','resale_sale_split')->exists();
        if($hasTransfer||$hasSplit){
            $current=BookingCurrentSale::state($booking);
            $account=(int)$current['customer_account_id'];
            $saleAccount=(int)$current['sales_account_id'];
        }else{
            // Older installations did not always persist a separate Bo source.
            // Accept the same complete original journal/ledger custody the
            // previous gate accepted, with exact project, party, plot, and
            // amounts, rather than manufacture or require a nonexistent source.
            [$account,$saleAccount]=$this->originalAccounts($booking,$sale);
        }
        $cancel=DB::table('journal_vouchers')->where('project_id',$project)->where('type','SV')
            ->whereIn('reference',in_array($booking->cancel_type,['resale','re_sale'],true)
                ? ['CANCEL-'.$booking->id.'-RE_SALE','CANCEL-'.$booking->id.'-RESALE']
                : ['CANCEL-'.$booking->id.'-'.strtoupper($booking->cancel_type)])->whereNull('deleted_at')->get();
        abort_unless($cancel->count()===1,409,'Historical cancellation journal missing or ambiguous.');
        $journal=$cancel->first();
        $adjustment=OriginalCustomerWorkflow::money($booking->cancel_adjustment_amount??0);
        $expected=match($booking->cancel_effect){
            'give_profit'=>bcadd($sale,$adjustment,2),'charge_customer'=>bcsub($sale,$adjustment,2),'none',null=>$sale,
            default=>throw new \DomainException('Unknown historical cancellation effect.'),
        };
        $details=DB::table('journal_voucher_details')->where('journal_voucher_id',$journal->id)->whereNull('deleted_at')->get();
        $debit='0.00';$credit='0.00';$customerLines=0;$saleLines=0;$others=0;
        $canonical=FinancialAmountColumns::columns('ledgers',true)['debit']==='debit';
        foreach($details as $detail){
            $mapping=DB::table('project_head_subheads')->where('project_id',$project)->where('id',$detail->account_id)->first();
            $lines=DB::table('ledgers')->where('type','SV')->where('type_id',$journal->id)->where('journal_voucher_detail_id',$detail->id)
                ->where('reference',$booking->id)->where('project_head_subheads_id',$detail->account_id)->where('is_active',1)->get();
            abort_unless($mapping && $lines->count()===1,409,'Historical ledger custody invalid.');
            $line=$lines->first();
            $d=OriginalCustomerWorkflow::money($canonical?$detail->debit:$detail->credit);
            $c=OriginalCustomerWorkflow::money($canonical?$detail->credit:$detail->debit);
            abort_unless($d===OriginalCustomerWorkflow::money(FinancialAmountColumns::debit($line,false)) && $c===OriginalCustomerWorkflow::money(FinancialAmountColumns::credit($line,false)),409,'Historical ledger amount changed.');
            $debit=bcadd($debit,$d,2);$credit=bcadd($credit,$c,2);
            if((int)$mapping->id===$account){
                $customerLines++;
                abort_unless($d==='0.00' && $c===$expected,409,'Historical customer reversal invalid.');
            }elseif((int)$mapping->id===$saleAccount){
                $saleLines++;
                abort_unless($d===$sale && $c==='0.00',409,'Historical total sale reversal invalid.');
            }else{
                $others++;
                abort_unless($mapping->customer_id===null && $mapping->plot_id===null
                    && ($booking->cancel_effect==='give_profit'?($d===$adjustment && $c==='0.00'):
                        ($booking->cancel_effect==='charge_customer' && $d==='0.00' && $c===$adjustment)),409,'Historical cancellation adjustment invalid.');
            }
        }
        abort_unless($customerLines===1 && $saleLines===1 && $others===($adjustment==='0.00'?0:1) && $debit===$credit
            && $debit===OriginalCustomerWorkflow::money($journal->total_debit)
            && $credit===OriginalCustomerWorkflow::money($journal->total_credit)
            && DB::table('ledgers')->where('type','SV')->where('type_id',$journal->id)->where('is_active',1)->count()===$details->count(),409,'Historical journal does not reconcile.');
    }
    private function originalAccounts(Booking $booking,string $sale): array
    {
        $project=(int)$booking->project_id;
        $vouchers=DB::table('journal_vouchers')->where('project_id',$project)->where('type','SV')
            ->where('reference','BOOKING-'.$booking->id)->whereNull('deleted_at')->get();
        abort_unless($vouchers->count()===1,409,'Historical original sale journal missing or ambiguous.');
        $voucher=$vouchers->first();
        abort_unless(OriginalCustomerWorkflow::money($voucher->total_debit)===$sale
            && OriginalCustomerWorkflow::money($voucher->total_credit)===$sale,409,'Historical original sale journal total changed.');
        $details=DB::table('journal_voucher_details')->where('journal_voucher_id',$voucher->id)->whereNull('deleted_at')->get();
        abort_unless($details->count()===2 && DB::table('ledgers')->where('type','SV')->where('type_id',$voucher->id)->where('is_active',1)->count()===2,409,'Historical original sale has ambiguous legs.');
        $canonical=FinancialAmountColumns::columns('ledgers',true)['debit']==='debit';
        $account=null;$saleAccount=null;
        foreach($details as $detail){
            $mapping=DB::table('project_head_subheads')->where('project_id',$project)->where('id',$detail->account_id)->first();
            $lines=DB::table('ledgers')->where('type','SV')->where('type_id',$voucher->id)->where('journal_voucher_detail_id',$detail->id)
                ->where('reference',$booking->id)->where('project_head_subheads_id',$detail->account_id)->where('is_active',1)->get();
            abort_unless($mapping && $lines->count()===1,409,'Historical original sale ledger custody invalid.');
            $line=$lines->first();
            $d=OriginalCustomerWorkflow::money($canonical?$detail->debit:$detail->credit);
            $c=OriginalCustomerWorkflow::money($canonical?$detail->credit:$detail->debit);
            abort_unless($d===OriginalCustomerWorkflow::money(FinancialAmountColumns::debit($line,false))
                && $c===OriginalCustomerWorkflow::money(FinancialAmountColumns::credit($line,false)),409,'Historical original sale ledger amount changed.');
            if((int)$mapping->customer_id===(int)$booking->customer_id && (int)$mapping->plot_id===(int)$booking->plot_id){
                abort_unless($account===null && $d===$sale && $c==='0.00',409,'Historical original sale customer leg invalid.');
                $account=(int)$mapping->id;
            }else{
                abort_unless($saleAccount===null && $mapping->customer_id===null && $mapping->plot_id===null && $d==='0.00' && $c===$sale,409,'Historical original sale account leg invalid.');
                $saleAccount=(int)$mapping->id;
            }
        }
        abort_unless($account!==null && $saleAccount!==null && $account!==$saleAccount,409,'Historical original sale identities invalid.');
        return [$account,$saleAccount];
    }

}
