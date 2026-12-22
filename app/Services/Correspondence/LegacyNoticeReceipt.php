<?php
namespace App\Services\Correspondence;

use App\Services\Finance\FinancialAmountColumns;

use Illuminate\Support\Facades\DB;

/** Read-only fallback for original ERP receipts without typed posting batches. */
final class LegacyNoticeReceipt
{
    public static function state(object $receipt,string $today):string
    {
        return self::classify($receipt,self::legs((int)$receipt->id),$today);
    }

    public static function legs(int $receiptId):array
    {
        return DB::table('ledgers as l')
            ->leftJoin('project_head_subheads as a','a.id','=','l.project_head_subheads_id')
            ->where('l.customer_ledger_id',$receiptId)->where('l.is_active',1)
            ->get(['l.type',...FinancialAmountColumns::select('ledgers','l',true),'a.project_id','a.customer_id','a.plot_id'])->map(fn($r)=>(array)$r)->all();
    }

    public static function diagnostic(object $r,array $legs,string $today):array
    {
        $state=self::classify($r,$legs,$today);
        $reasons=[];
        if((int)$r->is_active!==1)$reasons[]='INACTIVE_RECEIPT';
        if((int)$r->is_approve!==1)$reasons[]='APPROVAL_MISSING';
        if(!in_array((int)$r->payment_type,[1,2,3],true))$reasons[]='UNSUPPORTED_PAYMENT_METHOD';
        if(in_array((int)$r->payment_type,[2,3],true)&&((int)$r->passing_status!==1||empty($r->bank_post_at)))$reasons[]='BANK_CLEARANCE_MISSING';
        if(count($legs)<2)$reasons[]='PHYSICAL_LEDGER_LEGS_MISSING';
        // Independently inspect physical evidence without treating it as approval.
        $copy=clone $r;$copy->is_approve=1;
        $physical=self::classify($copy,$legs,$today);
        if(count($legs)>=2&&$physical==='unresolved')$reasons[]='PHYSICAL_OR_PAYMENT_CONTEXT_MISMATCH';
        return ['legacy_state'=>$state,'physical_candidate_state'=>$physical,'leg_count'=>count($legs),'reasons'=>$reasons];
    }

    public static function classify(object $r,array $legs,string $today):string
    {
        if((int)$r->is_active!==1 || $r->transaction_type!=='PPR'
            || bccomp((string)FinancialAmountColumns::debit($r,true),'0',2)!==0 || bccomp((string)FinancialAmountColumns::credit($r,true),'0',2)<=0)return 'unresolved';
        $method=(int)$r->payment_type;
        if(!in_array($method,[1,2,3],true))return 'unresolved';
        if(in_array($method,[2,3],true)){
            if((int)$r->passing_status!==1 || empty($r->bank_post_at))return 'unresolved';
            if(substr((string)$r->bank_post_at,0,10)>$today)return 'pending';
        }
        if((int)$r->is_approve!==1)return 'unresolved';
        $debit='0.00';$credit='0.00';$receivable='0.00';
        foreach($legs as $leg){
            if((int)$leg['project_id']!==(int)$r->project_id || $leg['type']!=='PPR')return 'unresolved';
            $d=(string)FinancialAmountColumns::debit((object)$leg,true);$c=(string)FinancialAmountColumns::credit((object)$leg,true);
            if(bccomp($d,'0',2)<0||bccomp($c,'0',2)<0||(bccomp($d,'0',2)>0)===(bccomp($c,'0',2)>0))return 'unresolved';
            $debit=bcadd($debit,$d,2);$credit=bcadd($credit,$c,2);
            if((int)$leg['customer_id']===(int)$r->customer_id&&(int)$leg['plot_id']===(int)$r->plot_id)
                $receivable=bcadd($receivable,bcsub($c,$d,2),2);
        }
        $amount=(string)FinancialAmountColumns::credit($r,true);
        return count($legs)>=2 && bccomp($debit,$amount,2)===0 && bccomp($credit,$amount,2)===0 && bccomp($receivable,$amount,2)===0
            ? 'verified':'unresolved';
    }
}
