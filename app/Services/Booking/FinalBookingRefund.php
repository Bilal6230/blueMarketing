<?php
namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\BookingEditAudit;
use App\Models\ProjectHeadSubhead;
use App\Services\Finance\OriginalCustomerWorkflow;
use Illuminate\Support\Facades\DB;

final class FinalBookingRefund
{
    public function state(Booking $booking): array
    {
        abort_unless($booking->lifecycle_status==='approved' && (int)$booking->cancel_status===1,409,'Only cancelled final bookings may be refunded.');
        $project=(int)$booking->project_id;
        $audit=BookingEditAudit::where('project_id',$project)->where('booking_id',$booking->id)->where('operation','final_cancellation')->get();
        abort_unless($audit->count()===1,409,'Cancellation accounting evidence missing or ambiguous.');
        $v=$audit->first()->new_values;
        $summary=CancellationAmounts::calculate($v['sale'],$v['paid'],$v['effect'],$v['adjustment']);
        $payable=$summary['refund_payable'];
        abort_unless($payable===OriginalCustomerWorkflow::money($booking->cancel_net_amount)
            && $payable===$v['refund_payable'],409,'Cancellation payable changed.');
        $accountId=(int)$v['customer_account_id'];
        $account=ProjectHeadSubhead::availableForPosting()->where('project_id',$project)->whereKey($accountId)
            ->where('customer_id',$booking->customer_id)->where('plot_id',$booking->plot_id)->first();
        $journal=DB::table('journal_vouchers')->where('project_id',$project)->where('id',$v['journal_id'])
            ->where('type','SV')->where('reference','like','CANCEL-'.$booking->id.'-%')->whereNull('deleted_at')->first();
        abort_unless($account && $journal,409,'Cancellation account or journal missing.');
        $reversal=CancellationAmounts::reversal($summary);
        $credit=$reversal['customer_credit'];
        $current=BookingCurrentSale::state($booking,true);
        abort_unless((int)$current['journal_id']===(int)$v['original_journal_id']
            && (int)$current['customer_account_id']===$accountId
            && (int)$current['sales_account_id']===(int)$v['sale_account_id'],409,'Original sale changed.');
        $batch=DB::table('finance_posting_batches')->where('project_id',$project)->where('id',$v['batch_id'])->where('voucher_series','SV')->whereNull('reversal_of_batch_id')->first();
        abort_unless($batch && DB::table('finance_posting_journal_sources')->where('posting_batch_id',$batch->id)->where('journal_voucher_id',$journal->id)->exists()
            && !DB::table('finance_posting_batches')->where('reversal_of_batch_id',$batch->id)->exists(),409,'Cancellation posting custody changed.');
        \App\Services\Finance\PostedVoucherLedgerGate::assertLinked($project,(int)$batch->id);
        $expected=[(int)$v['sale_account_id']=>[$reversal['sale_debit'],'0.00'],$accountId=>['0.00',$credit]];
        if($reversal['deduction_credit']!=='0.00')$expected[(int)$v['adjustment_account_id']]=['0.00',$reversal['deduction_credit']];
        if($reversal['profit_debit']!=='0.00')$expected[(int)$v['adjustment_account_id']]=[$reversal['profit_debit'],'0.00'];
        $posted=DB::table('finance_posting_lines')->where('posting_batch_id',$batch->id)->where('is_active',1)->get();
        abort_unless($posted->count()===count($expected) && $posted->pluck('project_head_subhead_id')->unique()->count()===count($expected),409,'Cancellation posting leg count changed.');
        foreach($posted as $line){
            abort_unless(($expected[(int)$line->project_head_subhead_id]??null)===[OriginalCustomerWorkflow::money($line->debit),OriginalCustomerWorkflow::money($line->credit)],409,'Cancellation posting amount or account changed.');
        }
        abort_unless(OriginalCustomerWorkflow::money($journal->total_debit)===$reversal['journal_total'] && OriginalCustomerWorkflow::money($journal->total_credit)===$reversal['journal_total'],409,'Cancellation journal total changed.');
        $creditSource=DB::table('customer_ledger')->where('project_id',$project)->where('id',$v['customer_credit_source_id'])->where('customer_id',$booking->customer_id)->where('plot_id',$booking->plot_id)->where('reference','DA-CANCEL-'.$booking->id)->where('is_active',1)->first();
        abort_unless($creditSource && OriginalCustomerWorkflow::money(\App\Services\Finance\FinancialAmountColumns::debit($creditSource,true))==='0.00' && OriginalCustomerWorkflow::money(\App\Services\Finance\FinancialAmountColumns::credit($creditSource,true))===$credit,409,'Cancellation customer credit changed.');
        $legs=DB::table('ledgers')->where('type','SV')->where('type_id',$journal->id)->where('is_active',1)->get();
        $customer=$legs->where('project_head_subheads_id',$accountId)->values();
        abort_unless($customer->count()===1 && (int)$customer->first()->customer_ledger_id===(int)$v['customer_credit_source_id']
            && OriginalCustomerWorkflow::money(\App\Services\Finance\FinancialAmountColumns::credit($customer->first(),true))===$credit
            && OriginalCustomerWorkflow::money(\App\Services\Finance\FinancialAmountColumns::debit($customer->first(),true))==='0.00'
            && bccomp((string)$legs->sum(fn($leg)=>\App\Services\Finance\FinancialAmountColumns::debit($leg,true)),(string)$legs->sum(fn($leg)=>\App\Services\Finance\FinancialAmountColumns::credit($leg,true)),2)===0,409,'Cancellation reversal does not reconcile.');
        $paid=$current['paid'];
        $currentIds=array_map('intval',$paid['counted_receipt_ids']);$originalIds=array_map('intval',$v['receipt_ids']);
        sort($currentIds);sort($originalIds);
        abort_unless($paid['paid_to_date']===$summary['paid'] && $currentIds===$originalIds && count($paid['excluded_pending_ids'])===0
            && (!isset($v['cash_paid'])||$v['cash_paid']===$current['cash_paid'])
            && (!isset($v['transferred_credit'])||$v['transferred_credit']===$current['transferred_credit']),409,'Original received payments changed.');
        $remaining=$payable;
        $rows=BookingEditAudit::where('project_id',$project)->where('booking_id',$booking->id)->where('operation','final_refund')->orderBy('id')->get();
        foreach($rows as $row){
            $r=$row->new_values;
            $source=DB::table('customer_ledger')->where('project_id',$project)->where('id',$r['source_id'])->where('transaction_type','DR')->where('is_active',1)->first();
            $batch=DB::table('finance_posting_batches')->where('project_id',$project)->where('id',$r['batch_id'])->where('request_key',$r['posting_key'])->first();
            $amount=OriginalCustomerWorkflow::money($r['amount']);
            abort_unless($source && $batch && $source->reference===$r['reference'] && OriginalCustomerWorkflow::money(\App\Services\Finance\FinancialAmountColumns::debit($source,false))===$amount
                && OriginalCustomerWorkflow::money(\App\Services\Finance\FinancialAmountColumns::credit($source,false))==='0.00'
                && DB::table('finance_posting_cash_sources')->where('posting_batch_id',$batch->id)->where('customer_ledger_id',$source->id)->exists()
                && !DB::table('finance_posting_batches')->where('reversal_of_batch_id',$batch->id)->exists(),409,'Refund source changed.');
            \App\Services\Finance\PostedVoucherLedgerGate::assertLinked($project,(int)$batch->id);
            $lines=DB::table('finance_posting_lines')->where('posting_batch_id',$batch->id)->where('is_active',1)->get();
            abort_unless($lines->count()===2 && $lines->contains(fn($l)=>(int)$l->project_head_subhead_id===$accountId && OriginalCustomerWorkflow::money($l->debit)===$amount && OriginalCustomerWorkflow::money($l->credit)==='0.00')
                && $lines->contains(fn($l)=>(int)$l->project_head_subhead_id===(int)$r['cash_id'] && OriginalCustomerWorkflow::money($l->credit)===$amount && OriginalCustomerWorkflow::money($l->debit)==='0.00'),409,'Refund accounting changed.');
            if($r['method']!=='cash'){
                $claim=DB::table('finance_bank_voucher_allocations')->where('project_id',$project)->where('voucher_type','DR')->where('voucher_id',$source->id)->first();
                abort_unless($claim && $claim->source_method===$r['method'] && (int)$claim->source_id===(int)$r['instrument_id']
                    && OriginalCustomerWorkflow::money($claim->amount)===$amount && (int)$source->passing_status===1
                    && !DB::table('finance_bank_voucher_allocation_releases')->where('allocation_id',$claim->id)->exists()
                    && DB::table('finance_bank_settlement_events')->where('project_id',$project)->where('customer_ledger_id',$source->id)->where('posting_batch_id',$batch->id)->where('to_status',1)->exists(),409,'Refund bank allocation changed.');
            }
            $remaining=bcsub($remaining,$amount,2);
            abort_if(bccomp($remaining,'0',2)<0,409,'Refund history exceeds payable.');
        }
        $balance='0.00';
        [$debit,$credit]=array_values(\App\Services\Finance\CanonicalLedgerProjection::expressions());
        foreach(DB::table('ledgers')->where('project_head_subheads_id',$accountId)->where('is_active',1)->selectRaw("$debit AS debit, $credit AS credit")->get() as $line){
            $balance=bcadd($balance,bcsub((string)$line->credit,(string)$line->debit,2),2);
        }
        abort_unless(bccomp($balance,$remaining,2)===0,409,
            bccomp($current['transfer_fee'],'0',2)>0
                ? 'The current buyer has a separate file transfer fee or other unreconciled account balance. Review settlement before cancellation or refund.'
                : 'Customer account credit does not equal remaining refund payable.');
        return ['payable'=>$payable,'remaining'=>$remaining,'refunded'=>bcsub($payable,$remaining,2),'account_id'=>$accountId];
    }

    public function refund(Booking $booking,array $data,int $actor): array
    {
        if(DB::transactionLevel()<1)throw new \LogicException('Refund requires locked transaction.');
        $state=$this->state($booking);
        $accountId=$state['account_id'];
        $amount=OriginalCustomerWorkflow::money($data['amount']);
        $method=$data['method']??'cash';
        $instrumentId=(int)($data['instrument_id']??0);
        abort_unless(in_array($method,['cash','online','cheque'],true) && ($method==='cash'?$instrumentId===0:$instrumentId>0),422,'Select a valid payment source.');
        abort_if($data['date']<substr((string)$booking->cancel_posted_at,0,10),422,'Refund date cannot precede cancellation.');
        $key='final-refund-'.hash('sha256',$booking->project_id.':'.$booking->id.':'.$data['request_key']);
        $previous=BookingEditAudit::where('project_id',$booking->project_id)->where('booking_id',$booking->id)->where('request_key',$key)->first();
        if($previous){
            $v=$previous->new_values;
            abort_unless($previous->operation==='final_refund' && $v['amount']===$amount && $v['method']===$method && (int)$v['instrument_id']===$instrumentId && $v['date']===$data['date'] && $previous->reason===$data['reason'],409,'Refund request changed.');
            return $state+['source_id'=>$v['source_id'],'replayed'=>true];
        }
        abort_if($amount==='0.00'||bccomp($amount,$state['remaining'],2)>0,422,'Refund exceeds remaining payable.');
        $receipt=false;$operation='final_refund';
        $project=(int)$booking->project_id;
        $series=$receipt?'CR':'DR';
        $instrument=null;$bank=null;
        if($method!=='cash'){
            $instrument=app(\App\Services\Finance\VerifiedBankInstrument::class)->inspectLocked($project,$series,$method,$instrumentId,$amount);
            abort_unless($instrument['passing_date']<=$data['date'],422,'Voucher date cannot precede verified clearance.');
            $banks=DB::table('project_bank_accounts')->where('project_id',$project)->where('account_mapping_id',$instrument['account_mapping_id'])
                ->where('is_active',1)->lockForUpdate()->get();
            abort_unless($banks->count()===1,409,'Verified instrument requires one active project bank account.');
            $bank=$banks->first();
            $cashId=(int)$instrument['account_mapping_id'];
        } else {
        $cashId=app(\App\Services\Finance\FinancialAccountMapping::class)->bookingCash((int)$booking->project_id,isset($data['cash_account_id'])?(int)$data['cash_account_id']:null);
        }
        $liability=$accountId;
        abort_if($cashId===$liability,409,'Bank and liability accounts must differ.');
        $reference='DA-'.substr(hash('sha256',$key),0,24);
        $legs=[
            ['account_id'=>$cashId,'debit'=>$receipt?$amount:'0.00','credit'=>$receipt?'0.00':$amount],
            ['account_id'=>$liability,'debit'=>$receipt?'0.00':$amount,'credit'=>$receipt?$amount:'0.00'],
        ];
        $metadata=$instrument?[
            'payment_type'=>$method==='online'?2:3,'t_number'=>$instrument['reference'],
            'bank_id'=>(int)$bank->id,'passing_date'=>$instrument['passing_date'],
            'cheque_purpose'=>$method==='cheque'?'Booking advance '.$operation:null,
        ]:['payment_type'=>1];
        $result=app(OriginalCustomerWorkflow::class)->create($project,$series,$key,$metadata+[

            'date'=>$data['date'],'amount'=>$amount,'reference'=>$reference,'customer_id'=>$booking->customer_id,'plot_id'=>$booking->plot_id,'description'=>$booking->final_booking_number.' '.$operation.' '.$data['reason'],
            'request_context'=>['booking_id'=>$booking->id,'operation'=>$operation,'method'=>$method,'instrument_id'=>$instrumentId],
        ],$legs,$actor);
        abort_if($result['replayed'],409,'Advance source requires reconciliation.');
        $postingKey=$key;
        if($instrument){
            // The management instrument has already cleared. Record its exact
            // allocation and use the existing bank settlement writer atomically.
            app(\App\Services\Finance\PassedBankVoucherClaim::class)->claim($project,$method,$instrumentId,$series,
                (int)$result['source_id'],$actor,(float)$amount,(int)$bank->id);
            $postingKey='draft-bank-'.hash('sha256',$key);
            $cleared=app(\App\Services\Finance\OriginalBankWorkflow::class)->settle($project,(int)$result['source_id'],
                1,$postingKey,$instrument['passing_date'],'Verified booking advance '.$booking->final_booking_number,
                $legs,$actor,(int)$bank->id);
            $result['posting_batch_id']=$cleared['posting_batch_id'];
        }
        abort_unless($result['posting_batch_id'],409,'Advance posting missing.');
        $remaining=bcsub($state['remaining'],$amount,2);
        BookingEditAudit::create(['booking_id'=>$booking->id,'project_id'=>$project,'user_id'=>$actor,'operation'=>'final_refund',
            'reason'=>$data['reason'],'request_key'=>$key,'old_values'=>$state,
            'new_values'=>['remaining'=>$remaining,'amount'=>$amount,'source_id'=>$result['source_id'],'batch_id'=>$result['posting_batch_id'],
                'cash_id'=>$cashId,'posting_key'=>$postingKey,'reference'=>$reference,'method'=>$method,'instrument_id'=>$instrumentId,'date'=>$data['date']],
            'old_total'=>$booking->total_price,'new_total'=>$booking->total_price,'delta'=>'0.00']);
        return $this->state($booking)+['source_id'=>$result['source_id'],'replayed'=>false];
    }
}
