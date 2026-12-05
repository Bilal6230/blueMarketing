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
}
