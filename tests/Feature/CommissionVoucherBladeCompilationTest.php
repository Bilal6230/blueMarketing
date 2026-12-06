<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

final class CommissionVoucherBladeCompilationTest extends TestCase
{
    public function test_commission_voucher_templates_compile_to_valid_php(): void
    {
        foreach (['commision_voucher', 'edit_commision_voucher', 'commision_index', 'actions', 'partials/commission-booking-selector', 'partials/commission-agreement-summary', 'partials/commission-supporting-documents', 'print_journal_voucher'] as $name) {
            $source = file_get_contents(resource_path('views/admin/reports/vouchers/'.$name.'.blade.php'));
            $compiled = Blade::compileString($source);
            self::assertNotEmpty(token_get_all($compiled, TOKEN_PARSE), $name);
        }
    }
}
