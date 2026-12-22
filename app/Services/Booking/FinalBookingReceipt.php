<?php
namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\BookingEditAudit;
use App\Models\ProjectHeadSubhead;
use App\Services\Finance\OriginalCustomerWorkflow;
use Illuminate\Support\Facades\DB;

final class FinalBookingReceipt
{
    public function post(Booking $booking,array $data,int $actor): array
    {
        if(DB::transactionLevel()<1)throw new \LogicException('Receipt requires locked transaction.');
        abort_unless($booking->lifecycle_status==='approved' && (int)$booking->cancel_status===0 && $booking->status==='active',409,'Active final booking required.');
        $project=(int)$booking->project_id;
        $amount=OriginalCustomerWorkflow::money($data['amount']);
        abort_if($amount==='0.00',422,'Amount must be positive.');
        abort_if($data['date']<substr((string)$booking->booking_date,0,10),422,'Receipt date cannot precede booking date.');
        $method=$data['method']??'cash';
        $instrumentId=(int)($data['instrument_id']??0);
        abort_unless(in_array($method,['cash','online','cheque'],true) && ($method==='cash'?$instrumentId===0:$instrumentId>0),422,'Select valid payment source.');
        $key='final-receipt-'.hash('sha256',$project.':'.$booking->id.':'.$data['request_key']);
        $previous=BookingEditAudit::where('project_id',$project)->where('booking_id',$booking->id)->where('request_key',$key)->first();
        $paid=app(BookingPaidAmountResolver::class)->resolve($booking,true);
        if($previous){
            $v=$previous->new_values;
            abort_unless($previous->operation==='final_receipt' && $v['amount']===$amount && $v['method']===$method && (int)$v['instrument_id']===$instrumentId && $v['date']===$data['date'] && $previous->reason===$data['reason'] && in_array($v['source_id'],$paid['counted_receipt_ids']),409,'Receipt replay changed.');
            return ['source_id'=>$v['source_id'],'paid'=>$paid['paid_to_date'],'replayed'=>true];
        }
        abort_if($amount==='0.00'||count($paid['excluded_pending_ids'])>0||bccomp(bcadd($paid['paid_to_date'],$amount,2),(string)$booking->total_price,2)>0,422,'Receipt exceeds available outstanding or pending receipts require review.');
        $original=app(BookingSalesAccountingResolver::class)->resolve($booking);
        abort_unless($original->isStructurallyValid() && $original->amountsConsistent,409,'Original sale requires reconciliation.');
        $accountId=(int)$original->data['customer_pivot_id'];
        $receipt=true;$operation='final_receipt';
        $project=(int)$booking->project_id;
        $series='PPR';
        $instrument=null;$bank=null;
        if($method!=='cash'){
            $instrument=app(\App\Services\Finance\VerifiedBankInstrument::class)->inspectLocked($project,$series,$method,$instrumentId,$amount);
            abort_unless($instrument['passing_date']<=$data['date'],422,'Voucher date cannot precede verified clearance.');
            $banks=DB::table('project_bank_accounts')->where('project_id',$project)->when($instrument['verified_bank_account_id']>0,
                    fn($q)=>$q->where('id',$instrument['verified_bank_account_id']),
                    fn($q)=>$q->where('account_mapping_id',$instrument['account_mapping_id']))
                ->where('is_active',1)->lockForUpdate()->get();
            abort_unless($banks->count()===1,409,'Verified instrument requires one active project bank account.');
            $bank=$banks->first();
            // Legacy customer/booking ledger bank_id references banks, not the project profile.
            $legacyBanks=DB::table('banks')->whereRaw('LOWER(TRIM(display_name)) = ?', [mb_strtolower(trim((string)$bank->bank_name))])->lockForUpdate()->get(['id']);
            abort_if($legacyBanks->count()>1,422,'Project bank profile matches multiple bank master records.');
            abort_if(trim((string)$bank->bank_name)==='',422,'Project bank name is required.');
            if ($legacyBanks->isEmpty()) {
                $legacyBankId=DB::table('banks')->insertGetId([
                    'display_name'=>trim((string)$bank->bank_name), 'is_active'=>1,
                    'created_at'=>now(), 'updated_at'=>now(),
                ]);
            } else {
                $legacyBankId=(int)$legacyBanks->first()->id;
                abort_unless(DB::table('banks')->where('id',$legacyBankId)->where('is_active',1)->exists(),422,'Bank master record is inactive.');
            }
            $cashId=(int)$bank->account_mapping_id;
            abort_unless(ProjectHeadSubhead::availableForPosting()->where('project_id',$project)
                ->whereKey($cashId)->exists(),409,'Verified bank account is inactive or unavailable.');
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
            'bank_id'=>$legacyBankId,'passing_date'=>$instrument['passing_date'],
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
        abort_unless($result['posting_batch_id'],409,'Receipt posting missing.');
        \App\Services\Finance\PostedVoucherLedgerGate::assertLinked($project,(int)$result['posting_batch_id']);
        $line=DB::table('finance_posting_lines')->where('posting_batch_id',$result['posting_batch_id'])->where('project_head_subhead_id',$accountId)->where('is_active',1)->first();
        abort_unless($line && $line->legacy_ledger_id,409,'Receipt ledger custody missing.');
        $row=DB::table('customer_ledger')->where('id',$result['source_id'])->first();
        DB::table('booking_vouchers')->insert([
            'booking_id'=>$booking->id,'project_id'=>$project,'customer_id'=>$booking->customer_id,'plot_id'=>$booking->plot_id,
            'customer_ledger_id'=>$row->id,'ledger_id'=>$line->legacy_ledger_id,'voucher_series'=>'PPR','voucher_number'=>$row->type_id,
            'amount'=>$amount,'receipt_date'=>$data['date'],'description'=>$data['reason'],'slip_reference'=>$reference,
            'payment_type'=>$metadata['payment_type'],'is_active'=>1,'is_approve'=>1,'create_by'=>$actor,'created_at'=>now(),'updated_at'=>now(),
        ]+array_intersect_key($metadata,array_flip(['bank_id','t_number','passing_date'])));
        $next=bcadd($paid['paid_to_date'],$amount,2);
        BookingEditAudit::create(['booking_id'=>$booking->id,'project_id'=>$project,'user_id'=>$actor,'operation'=>$operation,'reason'=>$data['reason'],'request_key'=>$key,
            'old_values'=>['paid'=>$paid['paid_to_date']],'new_values'=>['paid'=>$next,'source_id'=>$row->id,'batch_id'=>$result['posting_batch_id'],'amount'=>$amount,'method'=>$method,'instrument_id'=>$instrumentId,'date'=>$data['date'],'cash_id'=>$cashId,'account_id'=>$accountId,'posting_key'=>$postingKey,'reference'=>$reference],
            'old_total'=>$booking->total_price,'new_total'=>$booking->total_price,'delta'=>'0.00']);
        $verified=app(BookingPaidAmountResolver::class)->resolve($booking,true);
        abort_unless($verified['paid_to_date']===$next && in_array((int)$row->id,$verified['counted_receipt_ids']),409,'Receipt reconciliation failed.');
        return ['source_id'=>$row->id,'paid'=>$next,'replayed'=>false];
    }
}
