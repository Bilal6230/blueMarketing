<?php

namespace Tests\Unit\Finance;

use PHPUnit\Framework\TestCase;

final class SixVoucherUnifiedPaymentLayoutTest extends TestCase
{
    private function voucherView(): string
    {
        return (string) file_get_contents(__DIR__.'/../../../resources/views/admin/finance/voucher/cash_voucher.blade.php');
    }

    public function test_add_edit_share_six_series_counter_accounts_and_full_width_black_words(): void
    {
        $view = $this->voucherView();
        foreach ([
            "'CR','DR','CCR','CDR','BOR','BOP'",
            'defaultCreateCounterAccount()',
            'preferredCashCounterMappingId',
            'bmRefreshVoucherAmountGate',
            '#voucherForm #voucher_amount_words',
            '#edit-voucher-form #edit_amount_words',
            'grid-column:1 / -1!important',
            'background:#000!important',
            '-webkit-text-fill-color:#fff!important',
            '.voucher-amount-words label',
            '.voucher-edit-words-field label',
        ] as $fragment) {
            self::assertStringContainsString($fragment, $view);
        }
    }

    public function test_payment_method_gates_amount_and_resets_words_without_changing_posting_writer(): void
    {
        $view = $this->voucherView();
        foreach ([
            "prop('disabled',!current)",
            "if(changed && current!==previous)",
            '$amount.val(\'\').trigger(\'input\')',
            "$('#voucher_amount_words').val('')",
            "$('#edit_amount_words').val('')",
            'setValue(String($chosen.val()),true)',
        ] as $fragment) {
            self::assertStringContainsString($fragment, $view);
        }
        self::assertStringContainsString("$('#passed_source_id').val(source.id)", $view);
        self::assertStringContainsString('bm-bank-metadata-fallback', $view);
        self::assertStringContainsString('bm-bank-manual-flow', $view);
    }

    public function test_verified_bank_writer_still_enforces_source_and_project_account_contracts(): void
    {
        $controller = (string) file_get_contents(__DIR__.'/../../../app/Http/Controllers/LedgerController.php');
        $claim = (string) file_get_contents(__DIR__.'/../../../app/Services/Finance/PassedBankVoucherClaim.php');

        self::assertStringContainsString('PassedBankVoucherClaim::class', $controller);
        self::assertStringContainsString('Select a passed Online/Cheque Management record', $controller);
        self::assertStringContainsString('lockForUpdate()', $claim);
        self::assertStringContainsString('Selected bank source has not passed verified management.', $claim);
    }
    public function test_actual_daily_voucher_revision_editor_matches_add_layout_for_all_six_series(): void
    {
        $revision = (string) file_get_contents(__DIR__.'/../../../resources/views/admin/finance/voucher/rejected_cash_revision.blade.php');
        self::assertStringContainsString("['CR','DR','BOR','BOP','CCR','CDR']", $revision);
        self::assertStringContainsString('#cash-revision-form>.fields>.form-group:has(#cr-revise-payment-type){order:7!important}', $revision);
        self::assertStringContainsString('#cash-revision-form>.fields>.form-group:has(#cr-revise-amount){order:8!important}', $revision);
        self::assertStringContainsString('#cash-revision-form>.fields>.cr-revise-words-field{', $revision);
        self::assertStringContainsString('grid-column:1/-1!important', $revision);
        self::assertStringContainsString('#cash-revision-form>.fields>.cr-revise-words-field label{display:none!important}', $revision);
        self::assertStringContainsString('background:#000!important;color:#fff!important;', $revision);
        self::assertStringContainsString('#cash-revision-form>.fields>.form-group:has(#cr-revise-payment-type){display:none!important}', $revision);
        self::assertStringContainsString('#cash-revision-form>.fields>.form-group:has(#cr-revise-amount){order:7!important}', $revision);
        self::assertStringContainsString('#cash-revision-form>.form-group:has(#cr-revise-description){grid-column:1/-1!important;order:11!important}', $revision);
        self::assertStringContainsString('name="amount"', $revision);
        self::assertStringContainsString('id="cash-revision-save"', $revision);
    }

}
