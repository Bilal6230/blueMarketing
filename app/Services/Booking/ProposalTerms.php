<?php
namespace App\Services\Booking;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class ProposalTerms
{
    // Shared booking calculator, configured/manual property charges and authorized discounts.
    // No dealer, signature, receipt or hold data is accepted into the snapshot.
    public static function calculate(array $input,string $size,$actor,?array $rates=null): array
    {
        $data=Validator::make($input,[
            'is_park'=>'nullable|boolean','is_corner'=>'nullable|boolean',
            'park_facing'=>'nullable|numeric|min:0|decimal:0,2|max:99999999.99',
            'carner_price'=>'nullable|numeric|min:0|decimal:0,2|max:99999999.99',
            'plot_rate'=>'required|numeric|gt:0|decimal:0,2|max:99999999.99',
            'other_charges'=>'nullable|numeric|min:0|decimal:0,2|max:99999999.99',
            'other_charges_reason'=>'nullable|string|max:1000',
            'payment_schedule'=>'required|array',
            'proposal_terms'=>'nullable|string|max:2000',
        ])->validate();
        $other=bcadd((string)($data['other_charges']??'0'),'0',2);
        $reason=trim($data['other_charges_reason']??'');
        if(bccomp($other,'0',2)>0){
            abort_unless($actor && $actor->can('update booking price'),403);
            if($reason==='')throw ValidationException::withMessages(['other_charges_reason'=>'Specify additional charges.']);
        }
        $calc=new BookingPriceCalculator();
        try {
            $park=(bool)($data['is_park']??false);
            $corner=(bool)($data['is_corner']??false);
            $base=$calc->calculate($size,(string)$data['plot_rate'],false,'0',false,'0','0')->totalPrice;
            $charge=fn($key,$manual)=>$rates===null?bcadd((string)($data[$manual]??'0'),'0',2):
                $calc->roundMoneyHalfUp(bcdiv(bcmul($base,$rates[$key],6),'100',4));
            $facing=$park?$charge('facing','park_facing'):'0.00';
            $cornerPrice=$corner?$charge('corner','carner_price'):'0.00';
            $gross=$calc->calculate($size,(string)$data['plot_rate'],$park,$facing,$corner,$cornerPrice,'0',$other);
            $discount=BookingDiscount::resolve($input,$gross->grossAmount,$actor);
            $price=$calc->calculate($size,(string)$data['plot_rate'],$park,$facing,$corner,$cornerPrice,$discount['amount'],$other);
        }catch(\InvalidArgumentException $e){
            throw ValidationException::withMessages(['plot_rate'=>$e->getMessage()]);
        }
        return ['charge_flags'=>['is_park'=>$park,'is_corner'=>$corner],'pricing'=>$price->toArray(),'other_charges'=>$other,'other_charges_reason'=>$reason,
            'discount'=>$discount,'proposal_terms'=>trim($data['proposal_terms']??''),'payment_schedule'=>IntegratedPaymentSchedule::reconcile($data['payment_schedule'],$price->totalPrice,$actor)];
    }
}
