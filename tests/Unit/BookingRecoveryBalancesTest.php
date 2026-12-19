<?php
namespace Tests\Unit;

use App\Services\Booking\BookingRecoveryReport;
use PHPUnit\Framework\TestCase;

class BookingRecoveryBalancesTest extends TestCase
{
    public function test_due_and_future_balances_use_same_receipts(): void
    {
        self::assertSame(['balance'=>'500000.00','overall_balance'=>'3500000.00'], BookingRecoveryReport::balances('2000000','5000000','1500000'));
        self::assertSame(['balance'=>'0.00','overall_balance'=>'3000000.00'], BookingRecoveryReport::balances('1000000','5000000','2000000'));
        self::assertSame(['balance'=>'0.00','overall_balance'=>'0.00'], BookingRecoveryReport::balances('5000000','5000000','5100000'));
        self::assertSame(['balance'=>'0.00','overall_balance'=>'5000000.00'], BookingRecoveryReport::balances('0','5000000','0'));
        self::assertSame(['balance'=>'0.01','overall_balance'=>'100.02'], BookingRecoveryReport::balances('10.02','110.03','10.01'));
    }
}
