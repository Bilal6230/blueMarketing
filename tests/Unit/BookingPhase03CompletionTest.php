<?php
namespace Tests\Unit;
use App\Services\Booking\BookingPriceCalculator;
use App\Services\Booking\IntegratedPaymentSchedule;
use Tests\TestCase;
final class BookingPhase03CompletionTest extends TestCase {
    public function test_other_property_charges_are_included_before_discount(): void {
        $r=(new BookingPriceCalculator())->calculate('3.30','1400000',false,'0',false,'0','236000','100000');
        self::assertSame('4484000.00',$r->totalPrice);
    }
    public function test_exception_requires_explicit_permission_and_reason(): void {
        $actor=new class {public int $id=7;public function can($name){return $name==='approve booking schedule exception';}};
        $data=['advance'=>'90','start_date'=>'2026-12-03','frequency'=>1,'exception_reason'=>'Authorized shortfall'];
        $r=IntegratedPaymentSchedule::reconcile($data,'100.00',$actor);
        self::assertSame('10.00',$r['exception']['difference']);
        self::assertSame(7,$r['exception']['approved_by']);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        IntegratedPaymentSchedule::reconcile($data,'100.00');
    }
}
