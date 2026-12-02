<?php

namespace Tests\Unit\Finance;

use PHPUnit\Framework\TestCase;

final class FourVoucherBankMetadataLayoutTest extends TestCase
{
    public function test_four_voucher_forms_hide_redundant_bank_and_show_source_balance_beside_amount(): void
    {
        $view = (string) file_get_contents(__DIR__.'/../../../resources/views/admin/finance/voucher/cash_voucher.blade.php');
        self::assertStringContainsString("'CR','DR','BOR','BOP'", $view);
        self::assertStringContainsString('.bank-source-balance-slot{', $view);
        self::assertStringContainsString('order:9!important;grid-column:span 1!important', $view);
        self::assertStringContainsString('.bank_group:has(#bank_id)', $view);
        self::assertStringContainsString('display:none!important', $view);
        self::assertStringNotContainsString('Verified source bank could not be matched to the bank list.', $view);
        self::assertStringContainsString("$('#bank_id').val('');", $view);
        self::assertStringContainsString('Available after this voucher:', $view);
        self::assertStringContainsString('selectedPassedRemainingCents', $view);
    }

    public function test_frontend_bank_requirement_is_not_used_for_four_vouchers(): void
    {
        $view = (string) file_get_contents(__DIR__.'/../../../resources/views/admin/finance/voucher/cash_voucher.blade.php');
        self::assertStringContainsString("!in_array(\$displaySeries ?? '', ['CR','DR','BOR','BOP']", $view);
        self::assertStringContainsString('!@json(in_array($displaySeries', $view);
    }

    public function test_blade_json_directives_use_precomputed_flags_without_nested_function_calls(): void
    {
        $view = (string) file_get_contents(__DIR__.'/../../../resources/views/admin/finance/voucher/cash_voucher.blade.php');
        self::assertStringContainsString('$hideRedundantBankFields = $supportsPassedSources;', $view);
        self::assertStringContainsString('@json($hideRedundantBankFields)', $view);
        self::assertStringNotContainsString('@json(in_array(', $view);
    }

    public function test_verified_source_requires_confirmation_reference_date_and_amount_not_manual_bank(): void
    {
        $claim = (string) file_get_contents(__DIR__.'/../../../app/Services/Finance/PassedBankVoucherClaim.php');
        $controller = (string) file_get_contents(__DIR__.'/../../../app/Http/Controllers/LedgerController.php');
        self::assertStringNotContainsString('Select a valid voucher bank.', $claim);
        self::assertStringContainsString('sourceNumber!==trim($number)', $claim);
        self::assertStringContainsString('substr($verifiedDate,0,10)!==substr($passingDate,0,10)', $claim);
        self::assertStringContainsString('$requestCents>$remainingCents', $claim);
        self::assertStringContainsString("!in_array((string) \$request->input('display_series'), ['CR','DR','BOR','BOP']", $controller);
        self::assertStringContainsString('PassedBankVoucherClaim::class', $controller);
    }
}
