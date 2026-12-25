<?php

namespace Tests\Unit\Finance;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

final class PlotReceiptGlobalVoucherDirectoryTest extends TestCase
{
    private function voucherSource(): string
    {
        return file_get_contents(resource_path('views/admin/finance/voucher/plot_receipt_workspace.blade.php'));
    }

    public function test_plot_receipt_uses_cr_dr_directory_shell_and_original_blue_palette(): void
    {
        $view = $this->voucherSource();
        foreach ([
            'bm-ui bm-voucher-directory',
            '--voucher-accent:#1769e0',
            'pr-heading', 'pr-table-card',
            'id="prFilterForm" class="d-none"',
            '<x-finance.voucher-table-card',
            'class="dv-excel-trigger"',
            'pr-table-wrap', 'pr-footer', 'prHistoryRows',
            'prLength', 'prResetFilters',
        ] as $expected) {
            $this->assertStringContainsString($expected, $view);
        }
        $this->assertStringNotContainsString('pr-hero', $view);
        $this->assertStringNotContainsString('linear-gradient(', $view);
        $this->assertNotFalse(Blade::compileString($view));
    }

    public function test_create_form_and_multi_plot_booking_allocation_are_modal_only(): void
    {
        $view = $this->voucherSource();
        $this->assertStringContainsString("@section('modal')", $view);
        $this->assertStringContainsString('id="plotReceiptCreateModal"', $view);
        $this->assertStringContainsString('data-target="#prOriginalCreateModal"', $view);
        foreach ([
            'id="prNumber"', 'id="prDate"', 'id="prCustomer"',
            'id="prAccount"', 'id="prNarration"', 'id="prBookingRows"',
            'id="prPost"', 'id="prTotal"', 'id="prDetailsModal"',
            'id="prDetailsBody"',
        ] as $field) {
            $this->assertStringContainsString($field, $view);
        }
        $this->assertStringContainsString('rows.length>=1', $view);
        $this->assertStringContainsString('Allocate to one or more active plot bookings', $view);
        $this->assertStringNotContainsString('minimum two', $view);
        $this->assertStringContainsString("receivable_account_id:row.receivable_account_id", $view);
        $this->assertStringContainsString('request_key:pendingKey', $view);
    }

    public function test_history_uses_shared_filters_pagination_and_cr_dr_action_menu(): void
    {
        $view = $this->voucherSource();
        $this->assertStringContainsString('$.blueVoucherColumnFilters.init(', $view);
        $this->assertStringContainsString('$.blueVoucherPagination.render(', $view);
        $this->assertStringContainsString('$.blueActionMenu.enhance(', $view);
        $this->assertStringContainsString('blue-actions-cell', $view);
        $this->assertStringContainsString("$('#prHistoryRows').on('click','.pr-detail'", $view);
        $this->assertStringNotContainsString('$.blueVoucherRegisterActions.enhance(', $view);
        $this->assertStringContainsString('$(function(){', $view);
        $this->assertStringNotContainsString('document.createTextNode', $view);
        $this->assertStringContainsString('loadBookings();loadHistory();', $view);
    }

    public function test_shared_workspace_styling_is_declared_globally_not_copied_into_plot_page(): void
    {
        $global = file_get_contents(public_path('css/blue-design-system.css'));
        $view = $this->voucherSource();
        foreach ([
            '.bm-voucher-workspace .bm-voucher-filter-grid',
            '.bm-voucher-workspace .bm-voucher-table',
            '.bm-voucher-workspace .bm-voucher-table-footer',
            '.bm-voucher-workspace .bm-voucher-page-btn',
        ] as $rule) {
            $this->assertStringContainsString($rule, $global);
        }
        foreach ([
            'bm-voucher-workspace', 'bm-voucher-heading',
            'bm-records-toolbar',
            'bm-voucher-table-scroll', 'bm-voucher-table-footer',
            'bm-voucher-page-btn',
        ] as $class) {
            $this->assertStringContainsString($class, $view);
        }
        $this->assertStringNotContainsString('#plotReceiptApp .pr-filter-row{display:grid', $view);
        $this->assertStringNotContainsString('#plotReceiptApp .pr-table-card{flex:', $view);
    }

    public function test_plot_column_precedes_details_and_uses_shared_filter_rendering(): void
    {
        $view = $this->voucherSource();
        self::assertStringContainsString("'customer'=>'Customer','plot'=>'Plot #','detail'=>'Details'", $view);
        self::assertStringContainsString('customer:row.customer,plot:row.plot,detail:row.narration', $view);
        self::assertStringContainsString('r.number,r.date,r.customer,r.plot,r.narration,r.amount', $view);
        self::assertStringContainsString("text(r.customer),$('<td>').text(r.plot||'—'),$('<td>').text(r.narration)", $view);
        self::assertStringContainsString('colspan:9', $view);
        self::assertStringContainsString('columns:9,directory:true', $view);
    }

    public function test_original_project_scoped_api_and_plot_print_routes_are_preserved(): void
    {
        $view = $this->voucherSource();
        foreach ([
            "route('finance.voucher.plot-receipt.options')",
            "route('finance.voucher.plot-receipt.history')",
            "route('finance.voucher.plot-receipt.post')",
            "url('admin/finance/voucher/plot-receipt')",
            "/plots/'+encodeURIComponent(v.plot_id)+'/print",
        ] as $endpoint) {
            $this->assertStringContainsString($endpoint, $view);
        }
        $this->assertStringNotContainsString("fetch(", $view);
    }
    public function test_verified_bank_source_selects_exact_active_project_posting_mapping(): void
    {
        $view = file_get_contents(dirname(__DIR__, 3).'/resources/views/admin/finance/voucher/plot_receipt_workspace.blade.php');
        self::assertStringContainsString("String(item.funding_account_mapping_id||'')", $view);
        self::assertStringNotContainsString("String(item.account_mapping_id||'')", $view);
        self::assertStringContainsString('String(this.value)===mapping && !this.disabled', $view);
        self::assertStringContainsString('.map(String).includes(mapping)', $view);
        self::assertStringContainsString('prOriginalMapping=mapping', $view);
        self::assertStringContainsString('!==prOriginalMapping', $view);
    }
    public function test_original_receipt_print_uses_linked_customer_ledger_identity(): void
    {
        $view = $this->voucherSource();
        $controller = file_get_contents(app_path('Http/Controllers/Finance/VoucherController.php'));
        $this->assertStringContainsString("'bv.customer_ledger_id'", $controller);
        $this->assertStringContainsString("'print_source_id'=>\$row->customer_ledger_id", $controller);
        $this->assertStringContainsString('encodeURIComponent(r.print_source_id)', $view);
        $this->assertStringNotContainsString('encodeURIComponent(r.legacy_id)', $view);
    }
}
