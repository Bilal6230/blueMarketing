<?php
namespace Tests\Unit;
use App\Services\Booking\ProjectBookingRates;
use PHPUnit\Framework\TestCase;

final class ProjectBookingRatesTest extends TestCase
{
    public function test_rates_are_scoped_to_plot_type_and_exact_inventory_unit(): void
    {
        $rates=[1=>['unit'=>'2','rate'=>'500000'],2=>['unit'=>'2','rate'=>'1400000']];
        self::assertSame('500000.00',ProjectBookingRates::resolve($rates,1,'2'));
        self::assertSame('1400000.00',ProjectBookingRates::resolve($rates,2,'2'));
        self::assertNull(ProjectBookingRates::resolve($rates,2,'1'));
        self::assertNull(ProjectBookingRates::resolve(null,2,'2'));
        self::assertNull(ProjectBookingRates::resolve($rates,3,'2'));
    }
}
