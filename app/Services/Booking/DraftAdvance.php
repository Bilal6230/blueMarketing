<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\BookingEditAudit;
use App\Models\ProjectHeadSubhead;
use App\Services\Finance\OriginalCustomerWorkflow;
use Illuminate\Support\Facades\DB;

final class DraftAdvance
{
    // Only posted, source-linked cash movements are counted. Audit rows retain exact custody.
    public function balance(Booking $booking): string
    {
        $net = '0.00';
        $rows = BookingEditAudit::where('booking_id',$booking->id)->where('project_id',$booking->project_id)
            ->whereIn('operation',['draft_receipt','draft_refund'])->orderBy('id')->get();
        foreach ($rows as $row) {
            $v = $row->new_values;
            $source = DB::table('customer_ledger')->where('id',$v['source_id'])->where('project_id',$booking->project_id)->first();
            $batch = DB::table('finance_posting_batches')->where('id',$v['batch_id'])->where('project_id',$booking->project_id)->first();
            $receipt = $row->operation === 'draft_receipt';
            abort_unless($source && $batch && (int)$source->is_active===1 && $source->transaction_type===($receipt?'CR':'DR')
                && $source->reference===$v['reference'] && $batch->request_key===($v['posting_key']??$v['key'])
                && ($batch->archived_at??null)===null
                && DB::table('finance_posting_cash_sources')->where('posting_batch_id',$batch->id)->where('customer_ledger_id',$source->id)->exists()
                && !DB::table('finance_posting_batches')->where('reversal_of_batch_id',$batch->id)->exists(),409,'Advance posting changed; reconcile before proceeding.');
            \App\Services\Finance\PostedVoucherLedgerGate::assertLinked((int)$booking->project_id,(int)$batch->id);
            $amount=OriginalCustomerWorkflow::money($v['amount']);
            if(($v['method']??'cash')!=='cash'){
                $allocation=DB::table('finance_bank_voucher_allocations')->where('project_id',$booking->project_id)
                    ->where('voucher_type',$receipt?'CR':'DR')->where('voucher_id',$source->id)->first();
                $table=$v['method']==='online'?'finance_online_intakes':'finance_cheque_intakes';
                $instrument=DB::table($table)->where('project_id',$booking->project_id)->where('id',$v['instrument_id'])->first();
                $event=DB::table('finance_bank_settlement_events')->where('project_id',$booking->project_id)
                    ->where('customer_ledger_id',$source->id)->where('posting_batch_id',$batch->id)->where('to_status',1)->first();
                abort_unless($allocation && $instrument && $event && (int)$source->passing_status===1
                    && (int)$source->payment_type===($v['method']==='online'?2:3)
                    && $allocation->source_method===$v['method'] && (int)$allocation->source_id===(int)$v['instrument_id']
                    && OriginalCustomerWorkflow::money($allocation->amount)===$amount
                    && (int)$instrument->account_mapping_id===(int)$v['cash_id']
                    && $instrument->status===($v['method']==='online'?'confirmed':'cleared')
                    && ($v['method']==='online'?$instrument->type===($receipt?'receipt':'payment'):$instrument->direction===($receipt?'in':'out'))
                    && !DB::table('finance_bank_voucher_allocation_releases')->where('allocation_id',$allocation->id)->exists(),409,'Verified bank advance custody changed.');
            }
            abort_unless(OriginalCustomerWorkflow::money($source->amount_in)===($receipt?$amount:'0.00')
                && OriginalCustomerWorkflow::money($source->amount_out)===($receipt?'0.00':$amount),409,'Advance amount changed.');
            $legs=DB::table('finance_posting_lines')->where('posting_batch_id',$batch->id)->where('is_active',1)->get();
            abort_unless($legs->count()===2 && $legs->contains(fn($l)=>(int)$l->project_head_subhead_id===(int)$v['liability_id']
                && OriginalCustomerWorkflow::money($l->debit)===($receipt?'0.00':$amount)
                && OriginalCustomerWorkflow::money($l->credit)===($receipt?$amount:'0.00'))
                && $legs->contains(fn($l)=>(int)$l->project_head_subhead_id===(int)$v['cash_id']
                && OriginalCustomerWorkflow::money($l->debit)===($receipt?$amount:'0.00')
                && OriginalCustomerWorkflow::money($l->credit)===($receipt?'0.00':$amount)),409,'Advance allocation changed.');
            $net=$receipt?bcadd($net,$amount,2):bcsub($net,$amount,2);
            abort_if(bccomp($net,'0',2)<0,409,'Advance balance is invalid.');
        }
        return $net;
    }

    /**
     * Reclassify verified advances without moving cash a second time.
     * The PPR source is a non-cash allocation, backed by liability/receivable legs.
     */
    public function settle(Booking $booking,int $actor): void
    {
        if(DB::transactionLevel()<1)throw new \LogicException('Settlement requires booking transaction.');
        $amount=$this->balance($booking);
        if(bccomp($amount,'0',2)===0)return;
        abort_if(bccomp($amount,(string)$booking->total_price,2)>0,409,'Advance exceeds sale.');
        $project=(int)$booking->project_id;
        $liability=$this->liability($booking);
        $rows=BookingEditAudit::where('booking_id',$booking->id)->where('project_id',$project)
            ->whereIn('operation',['draft_receipt','draft_refund'])->get();
        abort_if($rows->contains(fn($r)=>(int)$r->new_values['liability_id']!==$liability),409,'Advance liability mapping changed.');
        $sale=app(BookingSalesAccountingResolver::class)->resolve($booking);
        abort_unless($sale->isStructurallyValid() && $sale->amountsConsistent,409,'Original sale requires reconciliation.');
        $accounts=ProjectHeadSubhead::availableForPosting()->where('project_id',$project)
            ->whereKey($sale->data['customer_pivot_id'])->where('head_accounting_id',16)->where('plot_id',$booking->plot_id)->where('customer_id',$booking->customer_id)->lockForUpdate()->get();
        abort_unless($accounts->count()===1,409,'Booking receivable account is ambiguous.');
        $reference='DA-SETTLE-'.$booking->id;
        abort_if(BookingEditAudit::where('booking_id',$booking->id)->where('operation','draft_settlement')->exists(),409,'Advance already settled.');
        $date=now()->toDateString();
        $result=app(OriginalCustomerWorkflow::class)->create($project,'PPR','draft-settle-'.hash('sha256',$project.':'.$booking->id),[
            'date'=>$date,'amount'=>$amount,'reference'=>$reference,'description'=>'Non-cash advance allocation '.$booking->draft_number,
            'customer_id'=>$booking->customer_id,'plot_id'=>$booking->plot_id,'payment_type'=>1,
            'request_context'=>['draft_booking_id'=>$booking->id,'operation'=>'draft_settlement'],
        ],[
            ['account_id'=>$liability,'debit'=>$amount,'credit'=>'0.00'],
            ['account_id'=>(int)$accounts->first()->id,'debit'=>'0.00','credit'=>$amount],
        ],$actor);
        abort_if($result['replayed']||!$result['posting_batch_id'],409,'Settlement source conflict.');
        \App\Services\Finance\PostedVoucherLedgerGate::assertLinked($project,(int)$result['posting_batch_id']);
        $source=DB::table('customer_ledger')->where('id',$result['source_id'])->first();
        $receivableLine=DB::table('finance_posting_lines')->where('posting_batch_id',$result['posting_batch_id'])
            ->where('project_head_subhead_id',$accounts->first()->id)->where('is_active',1)->first();
        abort_unless($receivableLine && $receivableLine->legacy_ledger_id,409,'Settlement receivable custody missing.');
        DB::table('booking_vouchers')->insert([
            'booking_id'=>$booking->id,'project_id'=>$project,'customer_id'=>$booking->customer_id,'plot_id'=>$booking->plot_id,
            'customer_ledger_id'=>$source->id,'ledger_id'=>$receivableLine->legacy_ledger_id,'voucher_series'=>'PPR','voucher_number'=>$source->type_id,
            'amount'=>$amount,'receipt_date'=>$date,'description'=>'Non-cash advance allocation','slip_reference'=>$reference,
            'payment_type'=>1,'is_active'=>1,'is_approve'=>1,'create_by'=>$actor,'created_at'=>now(),'updated_at'=>now(),
        ]);
        BookingEditAudit::create(['booking_id'=>$booking->id,'project_id'=>$project,'user_id'=>$actor,
            'operation'=>'draft_settlement','reason'=>'Approval advance allocation','old_values'=>['balance'=>$amount],
            'new_values'=>['balance'=>'0.00','amount'=>$amount,'source_id'=>$source->id,'batch_id'=>$result['posting_batch_id'],'account_id'=>(int)$accounts->first()->id,'liability_id'=>$liability,'reference'=>$reference,'posting_key'=>'draft-settle-'.hash('sha256',$project.':'.$booking->id)],
            'old_total'=>$booking->total_price,'new_total'=>$booking->total_price,'delta'=>'0.00']);
        $verified=app(BookingPaidAmountResolver::class)->resolve($booking,true);
        abort_unless(in_array((int)$source->id,$verified['counted_receipt_ids']) && bccomp($verified['paid_to_date'],$amount,2)===0,409,'Settlement reconciliation failed.');
    }

    public function liability(Booking $booking): int
    {
        $accounts=ProjectHeadSubhead::availableForPosting()->where('project_id',$booking->project_id)
            ->whereNull('customer_id')->whereNull('plot_id')
            ->whereHas('headAccounting',fn($q)=>$q->where('name','Other Payables'))
            ->whereHas('subheadAccounting',fn($q)=>$q->where('name','Booking Advances'))->lockForUpdate()->get();
        abort_unless($accounts->count()===1,409,'Configure one active Other Payables / Booking Advances account for this project.');
        return (int)$accounts->first()->id;
    }

    public function movement(Booking $booking,array $data,int $actor): array
    {
        if(DB::transactionLevel()<1)throw new \LogicException('Advance requires locked booking transaction.');
        abort_unless(in_array($data['kind'],['receipt','refund'],true),422,'Invalid advance movement.');
        $receipt=$data['kind']==='receipt';
        abort_unless(in_array($booking->lifecycle_status,$receipt?['draft','returned']:['draft','returned','rejected'],true),409,'Advance action not allowed in this status.');
        $amount=OriginalCustomerWorkflow::money($data['amount']);
        abort_if($amount==='0.00',422,'Amount must be positive.');
        $key='draft-'.hash('sha256',$booking->project_id.':'.$booking->id.':'.$data['request_key']);
        $operation=$receipt?'draft_receipt':'draft_refund';
        $method=$data['method']??'cash';
        $instrumentId=(int)($data['instrument_id']??0);
        abort_unless(in_array($method,['cash','online','cheque'],true) && ($method==='cash'?$instrumentId===0:$instrumentId>0),422,'Select a valid payment source.');
        $previous=BookingEditAudit::where('booking_id',$booking->id)->where('project_id',$booking->project_id)->where('request_key',$key)->first();
        $net=$this->balance($booking);
        if($previous){
            $v=$previous->new_values;
            abort_unless($previous->operation===$operation && $v['amount']===$amount && $v['date']===$data['date'] && $previous->reason===$data['reason'] && ($v['method']??'cash')===$method && (int)($v['instrument_id']??0)===$instrumentId,409,'Request already used with different values.');
            return ['balance'=>$net,'source_id'=>$v['source_id'],'replayed'=>true];
        }
        abort_if($receipt?bccomp(bcadd($net,$amount,2),(string)$booking->total_price,2)>0:bccomp($amount,$net,2)>0,422,'Amount exceeds available balance or sale value.');
        $project=(int)$booking->project_id;
        $series=$receipt?'CR':'DR';
        $instrument=null;$bank=null;
        if($method!=='cash'){
            if($receipt) PendingDraftInstrument::consume($booking,$method,$instrumentId,$actor,$amount);
            $instrument=app(\App\Services\Finance\VerifiedBankInstrument::class)->inspectLocked($project,$series,$method,$instrumentId,$amount);
            abort_unless($instrument['passing_date']<=$data['date'],422,'Voucher date cannot precede verified clearance.');
            $banks=DB::table('project_bank_accounts')->where('project_id',$project)->where('account_mapping_id',$instrument['account_mapping_id'])
                ->where('is_active',1)->lockForUpdate()->get();
            abort_unless($banks->count()===1,409,'Verified instrument requires one active project bank account.');
            $bank=$banks->first();
            $cashId=(int)$instrument['account_mapping_id'];
        } else {
        $cash=ProjectHeadSubhead::availableForPosting()->where('project_id',$booking->project_id)
            ->whereNull('customer_id')->whereNull('plot_id')
            ->whereHas('headAccounting',fn($q)=>$q->where('name','Cash & Bank'))
            ->whereHas('subheadAccounting',fn($q)=>$q->where('name','Cash In Hand'))->lockForUpdate()->get();
        abort_unless($cash->count()===1,409,'Configure one active Cash In Hand account.');
        $cashId=(int)$cash->first()->id;
        }
        $liability=$this->liability($booking);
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

            'date'=>$data['date'],'amount'=>$amount,'reference'=>$reference,'description'=>$booking->draft_number.' '.$operation.' '.$data['reason'],
            'request_context'=>['draft_booking_id'=>$booking->id,'operation'=>$operation,'method'=>$method,'instrument_id'=>$instrumentId],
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
                1,$postingKey,$instrument['passing_date'],'Verified booking advance '.$booking->draft_number,
                $legs,$actor,(int)$bank->id);
            $result['posting_batch_id']=$cleared['posting_batch_id'];
        }
        abort_unless($result['posting_batch_id'],409,'Advance posting missing.');
        $next=$receipt?bcadd($net,$amount,2):bcsub($net,$amount,2);
        BookingEditAudit::create(['booking_id'=>$booking->id,'project_id'=>$booking->project_id,'user_id'=>$actor,
            'operation'=>$operation,'reason'=>$data['reason'],'request_key'=>$key,'old_values'=>['balance'=>$net],
            'new_values'=>['balance'=>$next,'source_id'=>$result['source_id'],'batch_id'=>$result['posting_batch_id'],'amount'=>$amount,
                'cash_id'=>$cashId,'liability_id'=>$liability,'key'=>$key,'posting_key'=>$postingKey,'reference'=>$reference,'date'=>$data['date'],'method'=>$method,'instrument_id'=>$instrumentId],
            'old_total'=>$booking->total_price,'new_total'=>$booking->total_price,'delta'=>'0.00']);
        abort_unless($this->balance($booking)===$next,409,'Advance balance reconciliation failed.');
        return ['balance'=>$next,'source_id'=>$result['source_id'],'replayed'=>false];
    }
}
