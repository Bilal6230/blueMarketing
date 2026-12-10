<?php
namespace App\Services\Booking;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class BookingDiscount
{
    public static function resolve(array $input,string $gross,$actor): array
    {
        $data=Validator::make($input,[
            'discount_type'=>'nullable|in:fixed,percentage',
            'discount_percentage'=>'nullable|numeric|decimal:0,4|min:0|max:100',
            'discount_value'=>'nullable|numeric|decimal:0,2|min:0|max:99999999.99',
            'discount_reason'=>'nullable|string|max:1000',
        ])->validate();
        $type=$data['discount_type']??'fixed';
        $percent=$type==='percentage'?(string)($data['discount_percentage']??'0'):null;
        $calc=new BookingPriceCalculator();
        $amount=$type==='percentage'
            ?$calc->roundMoneyHalfUp(bcdiv(bcmul($gross,$percent,6),'100',6))
            :bcadd((string)($data['discount_value']??'0'),'0',2);
        if(bccomp($amount,$gross,2)>=0)throw ValidationException::withMessages(['discount_value'=>'Discount must be less than gross sale value.']);
        if($type==='fixed'){
            // Display/persist the equivalent percentage, never use it to
            // recalculate the authoritative fixed monetary discount.
            $percent=bcadd(bcadd(bcdiv(bcmul($amount,'100',4),$gross,5),'0.00005',5),'0',4);
        }
        $reason=trim($data['discount_reason']??'');
        if(bccomp($amount,'0',2)>0){
            abort_unless($actor && $actor->can('update booking price'),403);
            if($reason==='')throw ValidationException::withMessages(['discount_reason'=>'Enter the reason for the approved discount.']);
        }
        return ['type'=>$type,'percentage'=>$percent,'amount'=>$amount,'reason'=>$reason,
            'approved_by'=>bccomp($amount,'0',2)>0?$actor->id:null];
    }
}
