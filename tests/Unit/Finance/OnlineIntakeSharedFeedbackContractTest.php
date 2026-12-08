<?php

namespace Tests\Unit\Finance;

use PHPUnit\Framework\TestCase;

final class OnlineIntakeSharedFeedbackContractTest extends TestCase
{
    public function test_online_intake_uses_shared_action_feedback_and_validation(): void
    {
        $view = file_get_contents(dirname(__DIR__, 3).'/resources/views/admin/finance/online/intake.blade.php');
        self::assertIsString($view);
        self::assertStringNotContainsString('window.Swal.fire', $view);
        self::assertStringNotContainsString('window.toastr', $view);
        self::assertStringNotContainsString('sweetalert2@', $view);
        self::assertStringContainsString('$.blueUiFeedback.confirm(', $view);
        self::assertStringContainsString('$.blueUiFeedback.prompt(', $view);
        self::assertStringContainsString('$.blueUiFeedback.failure(', $view);
        self::assertStringContainsString('$.blueValidationFeedback.showErrors(', $view);
        self::assertStringContainsString("headers:{Accept:'application/json'}", $view);
        self::assertStringContainsString('submit:function(reason){return $.ajax(', $view);
    }
}
