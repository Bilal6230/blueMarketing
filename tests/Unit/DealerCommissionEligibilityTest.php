<?php
namespace Tests\Unit;
use App\Services\Booking\DealerCommissionEligibility as Eligibility;
use PHPUnit\Framework\TestCase;

final class DealerCommissionEligibilityTest extends TestCase
{
    public function test_proportional_cap_and_threshold():void
    {
        foreach(['0'=>'0.00','50000'=>'50000.00','100000'=>'100000.00','150000'=>'150000.00','200000'=>'200000.00','300000'=>'200000.00'] as $paid=>$expected){
            self::assertSame($expected,Eligibility::calculate('200000','1000000',(string)$paid,'20')['eligible']);
        }
    }
    public function test_committed_amounts_reduce_capacity_and_excess_is_visible():void
    {
        $r=Eligibility::calculate('200000','1000000','100000','20','40000','20000');
        self::assertSame('40000.00',$r['available']);
        $r=Eligibility::calculate('200000','1000000','50000','20','40000','20000');
        self::assertSame('0.00',$r['available']);
        self::assertSame('10000.00',$r['excess']);
    }
    public function test_fractional_cents_are_never_rounded_up():void
    {
        self::assertSame('0.33',Eligibility::calculate('1.00','3.00','1.00','100')['eligible']);
    }
    public function test_invalid_threshold_fails_closed():void
    {
        $this->expectException(\DomainException::class);
        Eligibility::calculate('100','1000','100','0');
    }
    public function test_invalid_sale_fails_closed():void
    {
        $this->expectException(\DomainException::class);
        Eligibility::calculate('100','0','100','20');
    }
    public function test_negative_recovery_fails_closed():void
    {
        $this->expectException(\DomainException::class);
        Eligibility::calculate('100','1000','-1','20');
    }
}
