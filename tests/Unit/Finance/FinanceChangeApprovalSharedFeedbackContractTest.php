<?php

namespace Tests\Unit\Finance;

use PHPUnit\Framework\TestCase;

final class FinanceChangeApprovalSharedFeedbackContractTest extends TestCase
{
    public function test_finance_change_decisions_use_shared_confirmation_and_update_the_row_without_reload(): void
    {
        $view = file_get_contents(dirname(__DIR__, 3).'/resources/views/admin/pending-approve/finance_approvals_index.blade.php');
        self::assertStringContainsString('$.blueUiFeedback.confirm({icon:\'question\'', $view);
        self::assertStringContainsString("$.blueUiFeedback.notify('success'", $view);
        self::assertStringContainsString('$.blueUiFeedback.failure($(),xhr,', $view);
        self::assertStringContainsString('approvalTable.row($row).remove().draw(false)', $view);
        self::assertStringNotContainsString('window.location.reload()', $view);
        self::assertStringNotContainsString('sweetalert2@11', $view);
        self::assertStringContainsString("$.blueActionMenu.enhance($('#financeApprovalTable tbody td:last-child'))", $view);
    }
}
