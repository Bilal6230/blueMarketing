<?php

namespace Tests\Unit\Finance;

use PHPUnit\Framework\TestCase;

final class VoucherApprovalSharedFeedbackContractTest extends TestCase
{
    public function test_approval_dashboard_uses_shared_feedback_and_same_page_ajax_refresh(): void
    {
        $view = file_get_contents(dirname(__DIR__, 3).'/resources/views/admin/finance/voucher/approvals.blade.php');
        self::assertStringContainsString("$.blueUiFeedback.confirm({icon:'warning'", $view);
        self::assertStringContainsString("$.blueUiFeedback.notify('success'", $view);
        self::assertStringContainsString('$.blueUiFeedback.failure($form,xhr,message)', $view);
        self::assertStringContainsString('$.blueValidationFeedback.showErrors($form,{reason:validationMessage})', $view);
        self::assertStringContainsString('refreshApprovalPage(window.location.href)', $view);
        self::assertStringNotContainsString('window.location.reload()', $view);
        self::assertStringNotContainsString('sweetalert2@11', $view);
        self::assertStringContainsString("@if(request()->ajax())", $view);
        self::assertStringContainsString("'rowCount'=>10", $view);
    }
}
