<?php

namespace Tests\Unit\Finance;

use PHPUnit\Framework\TestCase;

final class ExtraChargeSharedDirectoryToolsContractTest extends TestCase
{
    public function test_extra_charge_register_uses_semantic_heading_filters_and_shared_exports(): void
    {
        $root = dirname(__DIR__, 3);
        $view = file_get_contents($root.'/resources/views/admin/booking/extra_charge.blade.php');
        $adapter = file_get_contents($root.'/public/js/finance-voucher-header-filters.js');
        $legacyAdapter = file_get_contents($root.'/public/js/finance-voucher-datatable-columns.js');
        self::assertStringContainsString('data-filter="choices">Customer', $view);
        self::assertStringContainsString('data-filter="date" style="width: 60px">Date', $view);
        self::assertStringContainsString('data-filter="choices">Type', $view);
        self::assertStringContainsString('fvd-fit-viewport', $view);
        self::assertStringContainsString('attachDataTableHeadingFilters($extraDirectory', $adapter);
        self::assertStringContainsString("title:'Extra Charge Register'", $adapter);
        self::assertStringContainsString("rows({search:'applied',order:'applied',page:'all'})", $adapter);
        self::assertStringContainsString(".find('.dataTables_filter,.dt-buttons').remove()", $adapter);
        self::assertStringNotContainsString("table:'#example1'", $legacyAdapter);
        $css = file_get_contents($root.'/public/css/finance-voucher-components.css');
        self::assertStringContainsString('.bm-modern-extra.fvd-fit-viewport>.content', $css);
        self::assertStringContainsString('.bm-modern-extra.fvd-fit-viewport .bm-voucher-table-card>.table-responsive', $css);
    }
}
