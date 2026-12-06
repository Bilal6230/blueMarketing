<?php
namespace Tests\Unit;

use App\Services\Booking\DealerCommissionReservation;
use PHPUnit\Framework\TestCase;

final class DealerCommissionReservationTest extends TestCase
{
    public function test_exact_remaining_capacity_is_allowed():void
    {
        DealerCommissionReservation::assertAmount('100000.00','70000.00','30000.00');
        $this->addToAssertionCount(1);
    }
    public function test_one_cent_excess_is_blocked():void
    {
        $this->expectExceptionMessage('CV_COMMISSION_ELIGIBILITY_EXCEEDED');
        DealerCommissionReservation::assertAmount('100000.00','70000.00','30000.01');
    }
    public function test_recovery_drop_blocks_further_commitment():void
    {
        $this->expectExceptionMessage('CV_COMMISSION_ELIGIBILITY_EXCEEDED');
        DealerCommissionReservation::assertAmount('60000.00','70000.00','1.00');
    }
    public function test_replacement_uses_other_commitments_not_original_voucher_twice():void
    {
        DealerCommissionReservation::assertAmount('100000.00','40000.00','60000.00');
        $this->addToAssertionCount(1);
    }
}
