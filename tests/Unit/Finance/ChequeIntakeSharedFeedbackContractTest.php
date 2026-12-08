<?php

namespace Tests\Unit\Finance;

use PHPUnit\Framework\TestCase;

final class ChequeIntakeSharedFeedbackContractTest extends TestCase
{
    public function test_cheque_intake_uses_shared_confirmation_and_feedback_adapters(): void
    {
        $root = dirname(__DIR__, 3);
        $view = file_get_contents($root.'/resources/views/admin/finance/cheque/intake.blade.php');
        self::assertIsString($view);
        self::assertStringNotContainsString('window.Swal.fire', $view);
        self::assertStringNotContainsString('window.toastr', $view);
        self::assertStringNotContainsString('window.alert(', $view);
        self::assertStringNotContainsString('window.confirm(', $view);
        self::assertStringContainsString('$.blueUiFeedback.confirm(', $view);
        self::assertStringContainsString('$.blueUiFeedback.prompt(', $view);
        self::assertStringContainsString('$.blueUiFeedback.failure(', $view);
        self::assertStringContainsString('$.blueValidationFeedback.showErrors(', $view);
        self::assertStringContainsString("headers:{Accept:'application/json'}", $view);
        self::assertStringContainsString('submit:function(reason){return $.ajax(', $view);
    }

    public function test_shared_prompt_validates_and_marks_its_input(): void
    {
        $root = dirname(__DIR__, 3);
        $feedback = file_get_contents($root.'/public/js/blue-ui-feedback.js');
        $validation = file_get_contents($root.'/public/js/blue-validation-feedback.js');
        self::assertIsString($feedback);
        self::assertIsString($validation);
        self::assertStringContainsString('function prompt(options)', $feedback);
        self::assertStringContainsString('$.blueValidationFeedback.tone()', $feedback);
        self::assertStringContainsString("addClass('is-invalid blue-validation-shake')", $feedback);
        self::assertStringContainsString('preConfirm:options.submit?', $feedback);
        self::assertStringContainsString('showValidationMessage(message)', $feedback);
        self::assertStringContainsString('clearField,showErrors,validate', $validation);
    }
}
