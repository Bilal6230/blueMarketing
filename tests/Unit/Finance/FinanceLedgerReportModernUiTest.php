<?php

namespace Tests\Unit\Finance;

use Tests\TestCase;

final class FinanceLedgerReportModernUiTest extends TestCase
{
    public function test_party_head_and_account_type_reports_use_one_shared_table_component(): void
    {
        $party = file_get_contents(resource_path('views/admin/finance/reports/show_ledger_party.blade.php'));
        $head = file_get_contents(resource_path('views/admin/finance/reports/head_ledger.blade.php'));
        $shared = file_get_contents(resource_path('views/admin/finance/reports/partials/modern_ledger_table.blade.php'));
        $js = file_get_contents(public_path('js/finance-report-modern.js'));
        $css = file_get_contents(public_path('css/finance-report-modern.css'));

        $this->assertStringContainsString("modern_ledger_table", $party);
        $this->assertStringContainsString("modern_ledger_table", $head);
        $this->assertStringContainsString('finance-report-modern.js', $party);
        $this->assertStringContainsString('finance-report-modern.js', $head);
        $this->assertStringContainsString('finance-report-modern.css', $party);
        $this->assertStringContainsString('finance-report-modern.css', $head);
        $this->assertStringContainsString('financeReportTable', $shared);
        $this->assertStringContainsString('<th>Debit</th><th>Credit</th>', $shared);
        $this->assertStringContainsString("'total_debit','total_credit'", $js);
        $this->assertStringContainsString('financeReportExports', $shared);
        $this->assertStringNotContainsString('financeReportClear', $shared);
        $this->assertStringContainsString('class="fvr-length"', $shared);
        $this->assertStringContainsString('class="fvr-search"', $shared);
        $this->assertStringContainsString('content-wrapper fvr-report', $shared);
        $this->assertStringContainsString("attachDataTableHeadingFilters(\$table", $js);
        $this->assertStringContainsString("attachDataTablePager('#financeReportTable')", $js);
        $this->assertStringContainsString("bindTableSkeleton('#financeReportTable')", $js);
        $this->assertStringContainsString('url:$root.attr(\'data-endpoint\')', $js);
        $this->assertStringContainsString('d.account_type=$root.attr(\'data-account-type\')', $js);
        $this->assertStringContainsString('max-height:none;overflow:auto', $css);
        $this->assertStringContainsString('sorting_asc::after', $css);
        $this->assertStringContainsString('xhr.dt.fvrReport draw.dt.fvrReport', $js);
        $this->assertStringNotContainsString("id=\"your-datatable-id\"", $party);
        $this->assertStringNotContainsString("id=\"your-datatable-id\"", $head);
    }
}
