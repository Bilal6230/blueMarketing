<?php
namespace Tests\Unit;
use PHPUnit\Framework\TestCase;
final class UnifiedBookingFormContractTest extends TestCase
{
    public function test_create_and_edit_share_buyer_preview_and_global_project(): void
    {
        $root=__DIR__.'/../..';
        $sale=file_get_contents($root.'/resources/views/admin/booking/sale.blade.php');
        $edit=file_get_contents($root.'/resources/views/admin/booking/edit.blade.php');
        foreach([$sale,$edit] as $view)self::assertStringContainsString("admin.booking.buyer-preview",$view);
        self::assertStringContainsString('type="hidden" name="project_id"',$sale);
        self::assertStringNotContainsString('Select Project',$sale);
        self::assertStringContainsString('booking.buyer-options',$sale);
        self::assertStringContainsString('new TomSelect',$sale);
        self::assertStringContainsString('expected_updated_at',$edit);
    }
    public function test_scoped_buyer_and_plot_guards_are_present(): void
    {
        $root=__DIR__.'/../..';
        $controller=file_get_contents($root.'/app/Http/Controllers/BookingController.php');
        $route=file_get_contents($root.'/routes/web.php');
        self::assertStringContainsString("permission:create booking'])->name('booking.buyer-options')",$route);
        self::assertStringContainsString("where('project_id',\$projectId)->where('is_active',1)",$controller);
        self::assertStringContainsString("Selected plot type does not match inventory",$controller);
        self::assertStringContainsString("holdPlots()->exists()",$controller);
    }
}
