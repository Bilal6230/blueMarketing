<?php
namespace App\Services\Booking;

use App\Services\Finance\OriginalCustomerWorkflow;
use Illuminate\Validation\ValidationException;

final class CancellationAmounts
{
    public static function calculate(string $sale,string $paid,string $effect,string $adjustment): array
    {
        $sale=OriginalCustomerWorkflow::money($sale);
        $paid=OriginalCustomerWorkflow::money($paid);
        $adjustment=OriginalCustomerWorkflow::money($adjustment);
        if(!in_array($effect,['none','charge_customer','give_profit'],true)
            || bccomp($sale,'0',2)<=0 || bccomp($paid,$sale,2)>0
            || ($effect==='none' && bccomp($adjustment,'0',2)!==0)
            || ($effect==='charge_customer' && bccomp($adjustment,$paid,2)>0)){
            throw ValidationException::withMessages(['deduction_amount'=>'Review received payments and cancellation adjustment. Deduction cannot exceed verified receipts.']);
        }
        $payable=match($effect){
            'charge_customer'=>bcsub($paid,$adjustment,2),
            'give_profit'=>bcadd($paid,$adjustment,2),
            default=>$paid,
        };
        return ['sale'=>$sale,'paid'=>$paid,'outstanding'=>bcsub($sale,$paid,2),
            'effect'=>$effect,'adjustment'=>$adjustment,'refund_payable'=>$payable];
    }

    public static function reversal(array $summary): array
    {
        $s=self::calculate($summary['sale'],$summary['paid'],$summary['effect'],$summary['adjustment']);
        $deduction=$s['effect']==='charge_customer'?$s['adjustment']:'0.00';
        $profit=$s['effect']==='give_profit'?$s['adjustment']:'0.00';
        return ['sale_debit'=>$s['sale'],'customer_credit'=>bcadd(bcsub($s['sale'],$deduction,2),$profit,2),
            'deduction_credit'=>$deduction,'profit_debit'=>$profit,'journal_total'=>bcadd($s['sale'],$profit,2)];
    }
}
