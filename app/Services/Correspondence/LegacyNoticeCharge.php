<?php

namespace App\Services\Correspondence;

use App\Services\Finance\FinancialAmountColumns;
use DomainException;
use Illuminate\Support\Facades\{DB,Schema};

/**
 * Normal ERP EC/ECP documents retain exact legacy references and physical
 * ledger legs, not finance_extra_charge_sources claims. Verify those records
 * without manufacturing typed links or changing posted history.
 */
final class LegacyNoticeCharge
{
    private function legs(object $source, bool $debitFirst): array
    {
        $legs=DB::table('ledgers as l')->leftJoin('project_head_subheads as a','a.id','=','l.project_head_subheads_id')
            ->where('l.customer_ledger_id',$source->id)
            ->get(['l.id','l.type','l.type_id','l.voucher_number','l.reference','l.detail','l.is_active',
                ...FinancialAmountColumns::select('ledgers','l',$debitFirst),'a.id as account_id','a.project_id','a.customer_id','a.plot_id']);
        if($legs->count()!==2 || $legs->unique('account_id')->count()!==2)throw new DomainException('EC_LEGACY_POSTING_MISMATCH');
        $amount=$source->transaction_type==='EC'?FinancialAmountColumns::debit($source,true):FinancialAmountColumns::credit($source,false);
        if(bccomp((string)$amount,'0',2)<=0)throw new DomainException('EC_LEGACY_POSTING_MISMATCH');
        $result=[];
        foreach($legs as $leg) {
            if((int)$leg->is_active!==1 || (int)$leg->project_id!==(int)$source->project_id ||
                $leg->type!==$source->transaction_type || (int)$leg->type_id!==(int)$source->type_id ||
                (int)$leg->voucher_number!==(int)$source->type_id || $leg->reference!==$source->reference)
                throw new DomainException('EC_LEGACY_POSTING_MISMATCH');
            $d=(string)FinancialAmountColumns::debit($leg,$debitFirst);
            $c=(string)FinancialAmountColumns::credit($leg,$debitFirst);
            if(bccomp($d,(string)$amount,2)===0 && bccomp($c,'0',2)===0 && !isset($result['debit']))$result['debit']=$leg;
            elseif(bccomp($c,(string)$amount,2)===0 && bccomp($d,'0',2)===0 && !isset($result['credit']))$result['credit']=$leg;
            else throw new DomainException('EC_LEGACY_POSTING_MISMATCH');
        }
        if(!isset($result['debit'],$result['credit']))throw new DomainException('EC_LEGACY_POSTING_MISMATCH');
        return $result;
    }

    private function transferredType(int $project,object $booking,object $charge,object $oldCredit): int
    {
        if(!Schema::hasTable('booking_transfer_charge_links') || !Schema::hasTable('booking_transfer_settlements'))
            throw new DomainException('UNATTRIBUTED_EC');
        $links=DB::table('booking_transfer_charge_links as c')->join('booking_transfer_settlements as s','s.id','=','c.settlement_id')
            ->where('c.project_id',$project)->where('s.project_id',$project)->where('c.booking_id',$booking->id)
            ->where('s.booking_id',$booking->id)->where('c.new_charge_id',$charge->id)
            ->get(['c.old_charge_id','c.amount','s.old_customer_id','s.new_customer_id','s.transfer_voucher_id','s.transfer_date','c.settlement_id']);
        if($links->count()!==1)throw new DomainException('UNATTRIBUTED_EC');
        $link=$links->first();
        if((int)$link->old_charge_id>=(int)$charge->id || (int)$link->new_customer_id!==(int)$booking->customer_id ||
            (int)$oldCredit->customer_id!==(int)$link->old_customer_id || (int)$oldCredit->plot_id!==(int)$booking->plot_id ||
            bccomp((string)$link->amount,(string)FinancialAmountColumns::debit($charge,true),2)!==0 ||
            $charge->reference!=='EC_TRANSFER#'.$link->old_charge_id.'#'.$link->settlement_id || !DB::table('journal_vouchers')->where('project_id',$project)->where('id',$link->transfer_voucher_id)->where('type','SV')->whereNull('deleted_at')->exists())
            throw new DomainException('UNATTRIBUTED_EC');
        $old=DB::table('customer_ledger')->where('project_id',$project)->where('customer_id',$link->old_customer_id)
            ->where('plot_id',$booking->plot_id)->where('transaction_type','EC')->where('id',$link->old_charge_id)->where('is_active',1)->first();
        if(!$old)throw new DomainException('UNATTRIBUTED_EC');
        $typed=DB::table('finance_extra_charge_sources')->where('customer_ledger_id',$old->id)->where('booking_id',$booking->id)->first();
        if($typed){
            // The credit must cancel exactly the old typed charge's original receivable account.
            $lines=DB::table('finance_posting_cash_sources as s')->join('finance_posting_lines as l','l.posting_batch_id','=','s.posting_batch_id')
                ->join('finance_posting_batches as b','b.id','=','l.posting_batch_id')->where('s.customer_ledger_id',$old->id)
                ->where('b.project_id',$project)->where('l.is_active',1)->where('l.debit','>',0)->where('l.credit',0)->get(['l.project_head_subhead_id']);
            if($lines->count()!==1 || (int)$lines->first()->project_head_subhead_id!==(int)$oldCredit->account_id)
                throw new DomainException('UNATTRIBUTED_EC');
            return (int)$typed->charge_type_id;
        }
        $previous=$this->legs($old,false);
        if((int)$previous['debit']->account_id!==(int)$oldCredit->account_id)
            throw new DomainException('UNATTRIBUTED_EC');
        if(str_starts_with((string)$old->reference,'EC_TRANSFER#')){
            $priorBooking=clone $booking;$priorBooking->customer_id=$link->old_customer_id;
            return $this->transferredType($project,$priorBooking,$old,$previous['credit']);
        }
        if($previous['debit']->detail!==$previous['credit']->detail ||
            !preg_match('/^EC \| ChargeType:([1-9][0-9]*) \| Booking:([1-9][0-9]*) \| /D',(string)$previous['debit']->detail,$m) ||
            (int)$m[2]!==(int)$booking->id)
            throw new DomainException('UNATTRIBUTED_EC');
        return (int)$m[1];
    }

    public function read(int $project, object $booking, object $charge, string $today): array
    {
        if((int)$charge->project_id!==$project || (int)$charge->customer_id!==(int)$booking->customer_id ||
            (int)$charge->plot_id!==(int)$booking->plot_id || $charge->transaction_type!=='EC' ||
            bccomp((string)FinancialAmountColumns::credit($charge,true),'0',2)!==0 ||
            DB::table('finance_posting_cash_sources')->where('customer_ledger_id',$charge->id)->exists())
            throw new DomainException('UNATTRIBUTED_EC');
        $legs=$this->legs($charge,false); // native EC used credit-first physical ledger storage
        $party=$legs['debit'];$income=$legs['credit'];
        if((int)$party->customer_id!==(int)$booking->customer_id || (int)$party->plot_id!==(int)$booking->plot_id ||
            $party->detail!==$income->detail)
            throw new DomainException('UNATTRIBUTED_EC');
        if(str_starts_with((string)$charge->reference,'EC_TRANSFER#')){
            $type=$this->transferredType($project,$booking,$charge,$income);
        }else{
            if($income->customer_id!==null || $income->plot_id!==null ||
                !preg_match('/^EC \| ChargeType:([1-9][0-9]*) \| Booking:([1-9][0-9]*) \| /D',(string)$party->detail,$m) ||
                (int)$m[2]!==(int)$booking->id)
                throw new DomainException('UNATTRIBUTED_EC');
            $type=$m[1];
        }

        $paid='0.00';$paymentIds=[];
        $payments=DB::table('customer_ledger')->where('project_id',$project)->where('transaction_type','ECP')
            ->where('reference','like','EC_PAYMENT#'.$charge->id.'#%')->where('is_active',1)->whereDate('date','<=',$today)->get();
        foreach($payments as $payment) {
            if((int)$payment->customer_id!==(int)$charge->customer_id || (int)$payment->plot_id!==(int)$charge->plot_id ||
                !preg_match('/^EC_PAYMENT#'.$charge->id.'#[^#]+$/D',(string)$payment->reference) ||
                bccomp((string)FinancialAmountColumns::debit($payment,false),'0',2)!==0 ||
                DB::table('finance_posting_cash_sources')->where('customer_ledger_id',$payment->id)->exists())
                throw new DomainException('UNATTRIBUTED_ECP');
            $paymentIds[]=$payment->id;
            $method=(int)$payment->payment_type;
            $status=$payment->passing_status;
            if(in_array($method,[2,3],true) && in_array((int)$status,[0,2,3],true)) {
                if(DB::table('ledgers')->where('customer_ledger_id',$payment->id)->where('is_active',1)->exists())
                    throw new DomainException('EC_LEGACY_POSTING_MISMATCH');
                continue;
            }
            if($method===1 ? !($status===null || (int)$status===0) : (!in_array($method,[2,3],true)||(int)$status!==1||empty($payment->bank_post_at)))
                throw new DomainException('EC_LEGACY_POSTING_MISMATCH');
            $paymentLegs=$this->legs($payment,true);
            if((int)$paymentLegs['credit']->account_id!==(int)$party->account_id ||
                $paymentLegs['debit']->customer_id!==null || $paymentLegs['debit']->plot_id!==null)
                throw new DomainException('EC_LEGACY_POSTING_MISMATCH');
            if($method!==1 && substr((string)$payment->bank_post_at,0,10)>$today)continue;
            // Native EC/ECP post immediately with is_approve=0; verified,
            // active ledger custody is the normal writer's settlement proof.
            // A separately pending approval still must not become money.
            if(Schema::hasTable('daily_voucher_approvals') && DB::table('daily_voucher_approvals')
                ->where('project_id',$project)->where('source_table','customer_ledger')->where('source_id',$payment->id)
                ->whereIn('status',['pending','rejected'])->exists())throw new DomainException('EC_APPROVAL_REVIEW_REQUIRED');
            $paid=bcadd($paid,(string)FinancialAmountColumns::credit($payment,false),2);
        }
        if(Schema::hasTable('daily_voucher_approvals') && DB::table('daily_voucher_approvals')
            ->where('project_id',$project)->where('source_table','customer_ledger')->where('source_id',$charge->id)
            ->whereIn('status',['pending','rejected'])->exists())throw new DomainException('EC_APPROVAL_REVIEW_REQUIRED');
        $charged=bcadd((string)FinancialAmountColumns::debit($charge,true),'0',2);
        if(bccomp($paid,$charged,2)>0)throw new DomainException('NOTICE_CHARGE_OVERPAID');
        return ['charge'=>['id'=>$charge->id,'kind'=>NoticeFineTypes::classify($project,(int)$type),'charged'=>$charged,'paid'=>$paid],
            'payment_ids'=>$paymentIds];
    }
}
