<?php
namespace Tests\Unit;
use PHPUnit\Framework\TestCase;
final class BookingEditorTabsContractTest extends TestCase
{
    public function test_both_editors_share_tabs_and_keep_single_form(): void
    {
        $root=__DIR__.'/../..';
        foreach(['sale','edit'] as $name){
            $view=file_get_contents($root.'/resources/views/admin/booking/'.$name.'.blade.php');
            self::assertStringContainsString("admin.booking.editor-tabs",$view);
            self::assertStringContainsString('bm-booking-tab-content',$view);
            self::assertSame(1,substr_count($view,'<form '));
            self::assertStringContainsString('booking-editor-tabs.js',$view);
        }
    }
    public function test_rate_and_discount_share_live_commission_refresh(): void
    {
        $sale=file_get_contents(__DIR__.'/../../resources/views/admin/booking/sale.blade.php');
        self::assertStringContainsString("$('#plot_size, #plot_rate').on('input change',updateBasePrice)",$sale);
        self::assertStringContainsString("$('#park_facing,#carner_price').on('input change',function()",$sale);
        self::assertStringContainsString("$('#discount_value').on('input change',updateGrandTotal)",$sale);
        self::assertStringContainsString("discount_value/gross*100",$sale);
        self::assertStringContainsString('updateDealerAmounts();',$sale);
        self::assertStringContainsString("'.bm-dealer-row input,.bm-dealer-row select',updateDealerAmounts",$sale);
    }
}
