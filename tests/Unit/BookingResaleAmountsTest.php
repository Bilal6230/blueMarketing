<?php

namespace Tests\Unit;

use App\Services\Booking\ResaleAmounts;
use PHPUnit\Framework\TestCase;

final class BookingResaleAmountsTest extends TestCase
{
    public function test_profit_is_split_without_increasing_sale_principal(): void
    {
        $split=ResaleAmounts::split('5000000','6000000','300000');
        $this->assertSame(['difference'=>'1000000.00','party_profit'=>'300000.00','resale_profit'=>'700000.00'],$split);
        $this->assertSame($split['difference'],bcadd($split['party_profit'],$split['resale_profit'],2));
    }

    public function test_party_profit_is_capped_at_price_increase(): void
    {
        $this->assertSame(['difference'=>'100.00','party_profit'=>'100.00','resale_profit'=>'0.00'],ResaleAmounts::split('500','600','200'));
    }

    public function test_equal_or_lower_sale_has_no_positive_profit(): void
    {
        $zero=['difference'=>'0.00','party_profit'=>'0.00','resale_profit'=>'0.00'];
        $this->assertSame($zero,ResaleAmounts::split('500','500','20'));
        $this->assertSame($zero,ResaleAmounts::split('500','400','20'));
    }

    public function test_fractional_amounts_remain_exact(): void
    {
        $this->assertSame(['difference'=>'0.03','party_profit'=>'0.01','resale_profit'=>'0.02'],ResaleAmounts::split('500.01','500.04','0.01'));
    }

    public function test_zero_sale_is_rejected(): void
    {
        $this->expectException(\DomainException::class);
        ResaleAmounts::split('0','500','0');
    }
}
