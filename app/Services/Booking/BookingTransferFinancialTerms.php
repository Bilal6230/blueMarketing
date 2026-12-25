<?php

namespace App\Services\Booking;

use Illuminate\Validation\ValidationException;

/** Exact prior-owner profit for a combined file-transfer voucher. */
final class BookingTransferFinancialTerms
{
    public static function profit(string $method, string $value, ?string $received): string
    {
        $fail=static function(string $message): never{
            throw ValidationException::withMessages(['customer_profit_value'=>$message]);
        };
        if(!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D',$value)) $fail('Enter a valid profit amount or percentage.');
        if($method==='none'){
            if(bccomp($value,'0',2)!==0) $fail('Choose fixed amount or percentage to give customer profit.');
            return '0.00';
        }
        if($method==='percentage'){
            if(bccomp($value,'100',2)>0) $fail('Customer profit percentage must be between 0 and 100.');
            if($received===null) $fail('Verified receipts are unavailable. Reconcile the previous customer balance before using a percentage.');
            $value=bcdiv(bcmul($received,$value,4),'100',6);
            $value=(new BookingPriceCalculator())->roundMoneyHalfUp($value);
        }elseif($method!=='fixed') $fail('Choose a valid profit method.');
        $profit=bcadd($value,'0',2);
        if(bccomp($profit,'99999999.99',2)>0) $fail('Customer profit exceeds the supported monetary amount.');
        return $profit;
    }
}
