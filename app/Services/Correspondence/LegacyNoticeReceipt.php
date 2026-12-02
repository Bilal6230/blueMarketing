<?php
namespace App\Services\Correspondence;

use Illuminate\Support\Facades\DB;

/** Read-only fallback for original ERP receipts without typed posting batches. */
final class LegacyNoticeReceipt
{
    public static function state(object $receipt,string $today):string
    {
        $legs=DB::table('ledgers as l')
            ->leftJoin('project_head_subheads as a','a.id','=','l.project_head_subheads_id')
            ->where('l.customer_ledger_id',$receipt->id)->where('l.is_active',1)
            ->get(['l.type','l.amount_in','l.amount_out','a.project_id','a.customer_id','a.plot_id'])->map(fn($r)=>(array)$r)->all();
        return self::classify($receipt,$legs,$today);
    }

    public static function classify(object $r,array $legs,string $today):string
    {
        if((int)$r->is_active!==1 || $r->transaction_type!=='PPR'
            || bccomp((string)$r->amount_in,'0',2)!==0 || bccomp((string)$r->amount_out,'0',2)<=0)return 'unresolved';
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
            $d=(string)$leg['amount_in'];$c=(string)$leg['amount_out'];
            if(bccomp($d,'0',2)<0||bccomp($c,'0',2)<0||(bccomp($d,'0',2)>0)===(bccomp($c,'0',2)>0))return 'unresolved';
            $debit=bcadd($debit,$d,2);$credit=bcadd($credit,$c,2);
            if((int)$leg['customer_id']===(int)$r->customer_id&&(int)$leg['plot_id']===(int)$r->plot_id)
                $receivable=bcadd($receivable,bcsub($c,$d,2),2);
        }
        $amount=(string)$r->amount_out;
        return count($legs)>=2 && bccomp($debit,$amount,2)===0 && bccomp($credit,$amount,2)===0 && bccomp($receivable,$amount,2)===0
            ? 'verified':'unresolved';
    }
}
