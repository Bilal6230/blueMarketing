<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\BookingDetail;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DraftCorrection
{
    public function apply(Booking $booking, array $data, $actor): void
    {
        if (DB::transactionLevel() < 1) throw new \LogicException('Draft correction requires transaction.');
        abort_unless(in_array($booking->lifecycle_status, ['draft','returned'], true), 409);
        $plan = !empty($data['replace_schedule']) ? ($data['payment_schedule']??[]) : null;
        $metadata = $booking->agreement_details ?? [];
        $pricing = !empty($data['replace_pricing']);
        if ($pricing) {
            abort_unless($actor->can('update booking price'),403);
            $rate=(string)($data['plot_rate']??$booking->plot_rate);
            abort_if(($metadata['sale_rate_source']??null)==='project_current' && bccomp($rate,(string)$booking->plot_rate,2)!==0,409,'Configured historical rate cannot be overridden.');
            $other=(string)($data['other_charges']??'0');
            $otherReason=trim($data['other_charges_reason']??'');
            if(bccomp($other,'0',2)>0 && $otherReason==='')throw ValidationException::withMessages(['other_charges_reason'=>'Specify the additional property charges.']);
            $calculator=app(BookingPriceCalculator::class);
            try {
                $gross=$calculator->calculate((string)$booking->plot_size,$rate,(int)$booking->is_park,(string)$booking->park_facing,
                    (int)$booking->is_corner,(string)$booking->carner_price,'0',$other);
                $discount=BookingDiscount::resolve($data,$gross->grossAmount,$actor);
                $price=$calculator->calculate((string)$booking->plot_size,$rate,(int)$booking->is_park,(string)$booking->park_facing,
                    (int)$booking->is_corner,(string)$booking->carner_price,$discount['amount'],$other);
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['plot_rate'=>$e->getMessage()]);
            }
            abort_if(bccomp(app(DraftAdvance::class)->balance($booking),$price->totalPrice,2)>0,422,'New sale amount is below received advance.');
            $changed=bccomp($price->totalPrice,(string)$booking->total_price,2)!==0;
            $grossChanged=bccomp($price->grossAmount,bcadd((string)$booking->total_price,(string)$booking->dicount_value,2),2)!==0;
            abort_if($changed && BookingDetail::where('booking_id',$booking->id)->exists() && $plan===null,422,'Provide a replacement payment schedule.');
            abort_if(($changed||$grossChanged) && DB::table('booking_dealer_agreements')->where('booking_id',$booking->id)->exists()
                && empty($data['replace_dealers']),422,'Review and replace dealer agreements when changing commission basis.');
            $booking->plot_rate=$price->plotRate;
            $booking->total_price=$price->totalPrice;
            $booking->dicount_value=$discount['amount'];
            $metadata['other_charges']=['amount'=>bcadd($other,'0',2),'reason'=>$otherReason];
            $metadata['pricing_discount']=$discount+['gross'=>$price->grossAmount,
                'effective_rate'=>$calculator->roundMoneyHalfUp(bcdiv($price->totalPrice,(string)$booking->plot_size,4))];
            $booking->agreement_details=$metadata;
            $booking->save();
        }
        if($plan!==null){
            abort_unless(hash_equals(IntegratedPaymentSchedule::version($booking),$data['schedule_version']??'') || $pricing,409,'Payment schedule changed. Refresh and review.');
            IntegratedPaymentSchedule::assertNoPaymentActivity($booking);
            IntegratedPaymentSchedule::reconcile($plan,(string)$booking->total_price,$actor);
            BookingDetail::where('booking_id',$booking->id)->delete();
            app(IntegratedPaymentSchedule::class)->create($booking,$plan);
        }
    }
}
