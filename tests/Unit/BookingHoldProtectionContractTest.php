<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

final class BookingHoldProtectionContractTest extends TestCase
{
    public function test_manual_hold_and_release_share_plot_lock_and_protect_booking_holds(): void
    {
        $source = file_get_contents(__DIR__.'/../../app/Http/Controllers/PlotController.php');
        $hold = explode('public function show(', explode('public function hold(Request $request)', $source, 2)[1], 2)[0];
        $release = explode('public function inventory(', explode('public function unHold(Request $request)', $source, 2)[1], 2)[0];
        foreach ([$hold, $release] as $method) {
            self::assertStringContainsString('DB::transaction', $method);
            self::assertStringContainsString('getSelectedTown()', $method);
            self::assertStringContainsString('lockForUpdate()', $method);
        }
        self::assertStringContainsString('holdPlots()->exists()', $hold);
        self::assertStringContainsString('booking_id !== null', $release);
    }
}
