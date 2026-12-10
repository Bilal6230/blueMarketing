<?php
namespace Tests\Unit;
use App\Services\Booking\BookingDiscount;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
final class BookingDiscountTest extends TestCase
{
    public function test_percentage_is_calculated_from_gross_not_client_amount(): void
    {
        $actor=new class {public int $id=7;public function can($p){return $p==='update booking price';}};
        $r=BookingDiscount::resolve(['discount_type'=>'percentage','discount_percentage'=>'5','discount_value'=>'1','discount_reason'=>'Approved'],'4620000.00',$actor);
        self::assertSame('231000.00',$r['amount']);
        self::assertSame(7,$r['approved_by']);
    }
    public function test_fixed_discount_derives_percentage_without_trusting_client(): void
    {
        $actor=new class {public int $id=7;public function can($p){return true;}};
        $r=BookingDiscount::resolve(['discount_type'=>'fixed','discount_value'=>'100.00','discount_percentage'=>'99','discount_reason'=>'Approved'],'300.00',$actor);
        self::assertSame('100.00',$r['amount']);
        self::assertSame('33.3333',$r['percentage']);
        self::assertSame('0.0000',BookingDiscount::resolve([],'100.00',null)['percentage']);
    }
    public function test_reason_required_for_nonzero_discount(): void
    {
        $actor=new class {public int $id=7;public function can($p){return true;}};
        $this->expectException(ValidationException::class);
        BookingDiscount::resolve(['discount_value'=>'10'],'100.00',$actor);
    }
    public function test_zero_discount_needs_no_approval(): void
    {
        self::assertNull(BookingDiscount::resolve([],'100.00',null)['approved_by']);
    }
}
