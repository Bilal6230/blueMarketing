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
                && $source->reference===$v['reference'] && $batch->request_key===$v['key']
                && ($batch->archived_at??null)===null
                && DB::table('finance_posting_cash_sources')->where('posting_batch_id',$batch->id)->where('customer_ledger_id',$source->id)->exists()
                && !DB::table('finance_posting_batches')->where('reversal_of_batch_id',$batch->id)->exists(),409,'Advance posting changed; reconcile before proceeding.');
            $amount=OriginalCustomerWorkflow::money($v['amount']);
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
        $receipt=$data['kind']==='receipt';
        abort_unless(in_array($booking->lifecycle_status,$receipt?['draft','returned']:['draft','returned','rejected'],true),409,'Advance action not allowed in this status.');
        $amount=OriginalCustomerWorkflow::money($data['amount']);
        abort_if($amount==='0.00',422,'Amount must be positive.');
        $key='draft-'.hash('sha256',$booking->project_id.':'.$booking->id.':'.$data['request_key']);
        $operation=$receipt?'draft_receipt':'draft_refund';
        $previous=BookingEditAudit::where('booking_id',$booking->id)->where('project_id',$booking->project_id)->where('request_key',$key)->first();
        $net=$this->balance($booking);
        if($previous){
            $v=$previous->new_values;
            abort_unless($previous->operation===$operation && $v['amount']===$amount && $v['date']===$data['date'] && $previous->reason===$data['reason'],409,'Request already used with different values.');
            return ['balance'=>$net,'source_id'=>$v['source_id'],'replayed'=>true];
        }
        abort_if($receipt?bccomp(bcadd($net,$amount,2),(string)$booking->total_price,2)>0:bccomp($amount,$net,2)>0,422,'Amount exceeds available balance or sale value.');
        $cash=ProjectHeadSubhead::availableForPosting()->where('project_id',$booking->project_id)
            ->whereNull('customer_id')->whereNull('plot_id')
            ->whereHas('headAccounting',fn($q)=>$q->where('name','Cash & Bank'))
            ->whereHas('subheadAccounting',fn($q)=>$q->where('name','Cash In Hand'))->lockForUpdate()->get();
        abort_unless($cash->count()===1,409,'Configure one active Cash In Hand account.');
        $cashId=(int)$cash->first()->id;$liability=$this->liability($booking);
        $reference='DA-'.substr(hash('sha256',$key),0,24);
        $legs=[
            ['account_id'=>$cashId,'debit'=>$receipt?$amount:'0.00','credit'=>$receipt?'0.00':$amount],
            ['account_id'=>$liability,'debit'=>$receipt?'0.00':$amount,'credit'=>$receipt?$amount:'0.00'],
        ];
        $result=app(OriginalCustomerWorkflow::class)->create((int)$booking->project_id,$receipt?'CR':'DR',$key,[
            'date'=>$data['date'],'amount'=>$amount,'reference'=>$reference,'description'=>$booking->draft_number.' '.$operation.' '.$data['reason'],
            'payment_type'=>1,'request_context'=>['draft_booking_id'=>$booking->id,'operation'=>$operation],
        ],$legs,$actor);
        abort_if($result['replayed']||!$result['posting_batch_id'],409,'Advance source requires reconciliation.');
        $next=$receipt?bcadd($net,$amount,2):bcsub($net,$amount,2);
        BookingEditAudit::create(['booking_id'=>$booking->id,'project_id'=>$booking->project_id,'user_id'=>$actor,
            'operation'=>$operation,'reason'=>$data['reason'],'request_key'=>$key,'old_values'=>['balance'=>$net],
            'new_values'=>['balance'=>$next,'source_id'=>$result['source_id'],'batch_id'=>$result['posting_batch_id'],'amount'=>$amount,
                'cash_id'=>$cashId,'liability_id'=>$liability,'key'=>$key,'reference'=>$reference,'date'=>$data['date']],
            'old_total'=>$booking->total_price,'new_total'=>$booking->total_price,'delta'=>'0.00']);
        return ['balance'=>$next,'source_id'=>$result['source_id'],'replayed'=>false];
    }
}
