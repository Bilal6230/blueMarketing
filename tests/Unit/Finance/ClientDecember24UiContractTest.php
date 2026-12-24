<?php

namespace Tests\Unit\Finance;

use App\Support\PlotLabel;
use Tests\TestCase;

final class ClientDecember24UiContractTest extends TestCase
{
    public function test_plot_prefix_is_not_appended_twice(): void
    {
        self::assertSame('R-201',PlotLabel::display(1,'R-201'));
        self::assertSame('C-201',PlotLabel::display(2,'C-201'));
        self::assertSame('R-201',PlotLabel::display(1,'201'));
        self::assertSame('R-201',PlotLabel::display(1,' R-201 '));
        self::assertSame('C-201',PlotLabel::display(2,'201'));
    }

    public function test_jv_create_edit_and_print_debit_columns_precede_credit(): void
    {
        foreach (['journal_voucher','edit_journal_voucher'] as $filename) {
            $view=file_get_contents(resource_path('views/admin/reports/vouchers/'.$filename.'.blade.php'));
            preg_match_all('/<input[^>]+name="(debit|credit)\[\]"/', $view,$matches);
            self::assertSame(['debit','credit','debit','credit'],$matches[1]);
            self::assertLessThan(strpos($view,'id="totalCredit"'),strpos($view,'id="totalDebit"'));
            self::assertLessThan(strpos($view,'>Credit</th>'),strpos($view,'>Debit</th>'));
        }
        $print=file_get_contents(resource_path('views/admin/reports/vouchers/print_journal_voucher.blade.php'));
        self::assertLessThan(strpos($print,'>Credit</th>'),strpos($print,'>Debit</th>'));
    }

    public function test_only_cdr_retains_create_dialog_and_required_cnic_marker(): void
    {
        $view=file_get_contents(resource_path('views/admin/finance/voucher/cash_voucher.blade.php'));
        self::assertStringContainsString("keepOpen: VOUCHER_TYPE === 'CDR'",$view);
        self::assertStringContainsString('removeTab(tabNumber);',$view);
        $directory=file_get_contents(resource_path('views/admin/finance/voucher/daily_directory.blade.php'));
        self::assertStringContainsString("if(event.data.keepOpen===true && entryMode==='create'){start=0;load();return;}",$directory);
        $users=file_get_contents(resource_path('views/admin/user.blade.php'));
        self::assertStringContainsString('CNIC Number <span class="text-danger">*</span>',$users);
        self::assertMatchesRegularExpression('/name="nic_number"[^>]*required>/', $users);
    }
}
