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
        $rate = $data['plot_rate'] ?? null;
        $plan = $data['payment_schedule'] ?? null;
        $metadata = $booking->agreement_details ?? [];
        if ($rate !== null && bccomp((string)$rate, (string)$booking->plot_rate, 2) !== 0) {
            abort_unless($actor->can('update booking price'), 403);
            abort_if(($metadata['sale_rate_source'] ?? null) === 'project_current', 409, 'Configured rate corrections require project rate review.');
            abort_if(($metadata['pricing_discount']['type'] ?? 'fixed') !== 'fixed', 409, 'Percentage discount must be reviewed before changing rate.');
            abort_if(DB::table('booking_dealer_agreements')->where('booking_id',$booking->id)->exists(), 409, 'Dealer agreement revision required.');
            abort_if(BookingDetail::where('booking_id',$booking->id)->exists() && $plan === null, 422, 'Provide a replacement payment schedule.');
            try {
                $price = app(BookingPriceCalculator::class)->calculate(
                    (string)$booking->plot_size,(string)$rate,(int)$booking->is_park,(string)$booking->park_facing,
                    (int)$booking->is_corner,(string)$booking->carner_price,(string)$booking->dicount_value,
                    (string)($metadata['other_charges']['amount'] ?? '0')
                );
            } catch (\InvalidArgumentException $e) {
                throw ValidationException::withMessages(['plot_rate'=>$e->getMessage()]);
            }
            abort_if(bccomp(app(DraftAdvance::class)->balance($booking),$price->totalPrice,2)>0,422,'New sale amount is below received advance.');
            $booking->plot_rate = $price->plotRate;
            $booking->total_price = $price->totalPrice;
            $metadata['pricing_discount']['gross'] = $price->grossAmount;
            $metadata['pricing_discount']['effective_rate'] = bcadd(bcadd(bcdiv($price->totalPrice,(string)$booking->plot_size,4),'0.005',4),'0',2);
            $booking->agreement_details = $metadata;
            $booking->save();
        }
        if ($plan !== null) {
            IntegratedPaymentSchedule::reconcile($plan,(string)$booking->total_price,$actor);
            BookingDetail::where('booking_id',$booking->id)->delete();
            app(IntegratedPaymentSchedule::class)->create($booking,$plan);
        }
    }
}
