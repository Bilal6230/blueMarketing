<?php
namespace App\Services\Correspondence;

use App\Services\Finance\FinancialAmountColumns;
use Illuminate\Support\Facades\DB;
use App\Services\Finance\{PostingGateway,PostedVoucherLedgerGate,SourceApprovalReadiness,ExtraChargeBalance};
use App\Models\CustomerLedger;
use DomainException;
final class NoticeEvidenceReader {
 public function groups(int $project,string $today):array {
  $groups=[];foreach((new PostingGateway())->postingLines($project,null,$today) as $line)if($line['source_kind']==='cash')$groups[$line['source_id']][$line['posting_batch_id']][]=$line;
  return $groups;
 }
 public function read(int $project,object $b,string $today,int $days,array $groups):array {
        if (DB::table('bookings')->where('project_id',$project)->where('plot_id',$b->plot_id)->where('cancel_status','0')->where('status','active')->whereNull('deleted_at')->count() !== 1)
            throw new DomainException('AMBIGUOUS_CURRENT_OWNER');
        if ((int)$b->project_id!==$project) throw new DomainException('BOOKING_PROJECT_MISMATCH');
        $schedule = DB::table('booking_details')->where('booking_id',$b->id)->whereNull('deleted_at')->get(['id','due_date','amount'])->map(fn($r)=>(array)$r)->all();
        $receipts = [];
        $links = DB::table('booking_vouchers')->where('booking_id',$b->id)->where('voucher_series','PPR')->get();
        $ids = $links->pluck('customer_ledger_id')->filter()->all();
        if(count($ids)!==count(array_unique($ids)))throw new DomainException('PPR_DUPLICATE_LINK');
        foreach($links as $link){
            if ((int)$link->project_id!==$project || (int)$link->plot_id!==(int)$b->plot_id || !$link->customer_ledger_id)throw new DomainException('PPR_LINK_CONTEXT_MISMATCH');
        }
        $sources=DB::table('customer_ledger')->where('project_id',$project)->where('plot_id',$b->plot_id)
            ->where('transaction_type','PPR')->where(function($q)use($ids,$today){
                $q->whereIn('id',$ids)->orWhere(fn($x)=>$x->where('is_active',1)->whereDate('date','<=',$today));
            })->get();
        if(array_diff($ids,$sources->pluck('id')->all()))throw new DomainException('PPR_CONTEXT_MISMATCH');
        foreach ($sources as $r) {
            if((int)$r->customer_id!==(int)$b->customer_id)throw new DomainException('PPR_CONTEXT_MISMATCH');
            if(substr((string)$r->date,0,10)>$today)continue;
            if(!in_array($r->id,$ids)){
                // Legacy attribution is safe only when no other booking of this customer/plot exists.
                if(DB::table('bookings')->where('project_id',$project)->where('plot_id',$b->plot_id)->where('customer_id',$b->customer_id)->count()!==1
                    ||DB::table('booking_vouchers')->where('customer_ledger_id',$r->id)->where('booking_id','<>',$b->id)->exists())
                    throw new DomainException('UNATTRIBUTED_PPR');
            }
            if(DB::table('booking_vouchers')->where('customer_ledger_id',$r->id)->where('booking_id','<>',$b->id)->exists())throw new DomainException('PPR_CONFLICTING_BOOKING_LINK');
            $batches = $groups[$r->id] ?? [];
            $original = []; $reversal = [];
            foreach ($batches as $batchId=>$legs) {
                PostedVoucherLedgerGate::assertLinked($project,(int)$batchId);
                if ($legs[0]['is_reversal']) $reversal[] = $legs;
                else $original[] = $legs;
            }
            if (count($original)>1 || count($reversal)>1 || ($reversal && !$original)) throw new DomainException('PPR_POSTING_AMBIGUOUS');
            $readiness = (new SourceApprovalReadiness())->inspect($project,'customer',(int)$r->id,'PPR');
            $effective = substr((string)$r->date,0,10);
            if ($original) {
                if ($original[0][0]['voucher_series'] !== 'PPR') throw new DomainException('PPR_POSTING_SERIES_MISMATCH');
                if (bccomp((string)FinancialAmountColumns::debit($r,true),'0',2)!==0) throw new DomainException('PPR_DEBIT_REVIEW_REQUIRED');
                $effective = $original[0][0]['effective_date'];
                $sum = '0.00';
                foreach ($original[0] as $leg) $sum = bcadd($sum,(string)$leg['debit'],2);
                if (bccomp($sum,(string)FinancialAmountColumns::credit($r,true),2)!==0) throw new DomainException('PPR_AMOUNT_MISMATCH');
                $state = $reversal ? 'reversed' : ($readiness['eligible'] ? 'verified' : 'unresolved');
                if(!$reversal && in_array((int)$r->payment_type,[2,3],true) && !empty($r->bank_post_at))$effective=max($effective,substr((string)$r->bank_post_at,0,10));
            } elseif ((int)$r->is_active !== 1) $state = 'unresolved';
            elseif (in_array((int)$r->payment_type,[2,3],true) && in_array((int)$r->passing_status,[2,3],true)) $state = 'rejected';
            elseif (in_array((int)$r->payment_type,[2,3],true) && (int)$r->passing_status===0 && empty($r->bank_post_at)) $state = 'pending';
            else {
                $state=LegacyNoticeReceipt::state($r,$today);
                if($state==='verified' && in_array((int)$r->payment_type,[2,3],true))
                    $effective=max($effective,substr((string)$r->bank_post_at,0,10));
            }
            if (!in_array((int)$r->payment_type,[1,2,3],true)) $state = 'unresolved';
            $receipts[] = ['id'=>$r->id,'amount'=>(string)FinancialAmountColumns::credit($r,true),'effective_date'=>$effective,'state'=>$state];
        }
        $charges = [];
        $chargeLinks = DB::table('finance_extra_charge_sources')->where('booking_id',$b->id)->get();
        if (DB::table('customer_ledger')->where('project_id',$project)->where('plot_id',$b->plot_id)->where('customer_id',$b->customer_id)->where('transaction_type','EC')->where('is_active',1)->whereNotIn('id',$chargeLinks->pluck('customer_ledger_id')->all())->exists())
            throw new DomainException('UNATTRIBUTED_EC');
        $paymentIds=DB::table('finance_extra_charge_payment_sources')->whereIn('charge_customer_ledger_id',$chargeLinks->pluck('customer_ledger_id'))->pluck('customer_ledger_id');
        if(DB::table('customer_ledger')->where('project_id',$project)->where('plot_id',$b->plot_id)->where('customer_id',$b->customer_id)->where('transaction_type','ECP')->where('is_active',1)->whereNotIn('id',$paymentIds)->exists())throw new DomainException('UNATTRIBUTED_ECP');
        foreach ($chargeLinks as $link) {
            $charge = CustomerLedger::findOrFail($link->customer_ledger_id);
            if ((int)$charge->project_id!==$project || (int)$charge->plot_id!==(int)$b->plot_id || (int)$charge->customer_id!==(int)$b->customer_id)
                throw new DomainException('EC_CONTEXT_MISMATCH');
            if ((int)$charge->is_active!==1) throw new DomainException('EC_ARCHIVE_REVIEW_REQUIRED');
            if(substr((string)$charge->date,0,10)>$today)continue;
            if($charge->transaction_type!=='EC'||(int)$charge->is_approve!==1)throw new DomainException('EC_APPROVAL_REVIEW_REQUIRED');
            $balance = (new ExtraChargeBalance())->read($charge);
            $kind=NoticeFineTypes::classify($project,(int)$link->charge_type_id);
            $charges[]=['id'=>$charge->id,'kind'=>$kind,
                'charged'=>bcdiv((string)$balance['charged_cents'],'100',2),'paid'=>bcdiv((string)$balance['paid_cents'],'100',2)];
        }
        $result=(new NoticeBalanceCalculator())->calculate((string)$b->total_price,$schedule,$receipts,$charges,$today,$days);

        return $result;
 }
}
