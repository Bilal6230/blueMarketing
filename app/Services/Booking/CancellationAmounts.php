<?php
namespace App\Services\Booking;

use App\Services\Finance\OriginalCustomerWorkflow;
use Illuminate\Validation\ValidationException;

final class CancellationAmounts
{
    /** Input is fixed currency or a percentage of verified receipts (half-up to paisa). */
    public static function adjustment(string $paid,string $effect,string $method,string $input): string
    {
        $amount=OriginalCustomerWorkflow::money($input);
        if(!in_array($method,['fixed','percentage'],true)
            || ($method==='percentage' && bccomp($amount,'100.00',2)>0)
            || ($effect==='none' && $amount!=='0.00')){
            throw ValidationException::withMessages(['deduction_amount'=>'Enter a valid fixed amount or percentage (0–100).']);
        }
        if($method==='fixed')return $amount;
        return bcadd(bcdiv(bcmul(OriginalCustomerWorkflow::money($paid),$amount,4),'100',4),'0.005',2);
    }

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
            'effect'=>$effect,'adjustment'=>$adjustment,'net_amount'=>match($effect){'charge_customer'=>bcsub($sale,$adjustment,2),'give_profit'=>bcadd($sale,$adjustment,2),default=>$sale},'refund_payable'=>$payable];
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
