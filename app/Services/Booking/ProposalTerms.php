<?php
namespace App\Services\Booking;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ProposalTerms
{
    // First increment supports base rate, authorized other charges and discounts.
    // No dealer, signature, receipt or hold data is accepted into the snapshot.
    public static function calculate(array $input,string $size,$actor): array
    {
        $data=Validator::make($input,[
            'plot_rate'=>'required|numeric|gt:0|decimal:0,2|max:99999999.99',
            'other_charges'=>'nullable|numeric|min:0|decimal:0,2|max:99999999.99',
            'other_charges_reason'=>'nullable|string|max:1000',
            'payment_schedule'=>'required|array',
        ])->validate();
        $other=bcadd((string)($data['other_charges']??'0'),'0',2);
        $reason=trim($data['other_charges_reason']??'');
        if(bccomp($other,'0',2)>0){
            abort_unless($actor && $actor->can('update booking price'),403);
            if($reason==='')throw ValidationException::withMessages(['other_charges_reason'=>'Specify additional charges.']);
        }
        $calc=new BookingPriceCalculator();
        try {
            $gross=$calc->calculate($size,(string)$data['plot_rate'],false,'0',false,'0','0',$other);
            $discount=BookingDiscount::resolve($input,$gross->grossAmount,$actor);
            $price=$calc->calculate($size,(string)$data['plot_rate'],false,'0',false,'0',$discount['amount'],$other);
        }catch(\InvalidArgumentException $e){
            throw ValidationException::withMessages(['plot_rate'=>$e->getMessage()]);
        }
        return ['pricing'=>$price->toArray(),'other_charges'=>$other,'other_charges_reason'=>$reason,
            'discount'=>$discount,'payment_schedule'=>IntegratedPaymentSchedule::reconcile($data['payment_schedule'],$price->totalPrice,$actor)];
    }
}
