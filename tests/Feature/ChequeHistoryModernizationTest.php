<?php
namespace Tests\Feature;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;
final class ChequeHistoryModernizationTest extends TestCase
{
    public function test_history_template_compiles_and_preserves_both_history_sources():void
    {
        $view=file_get_contents(resource_path('views/admin/reports/bookings/check_history.blade.php'));
        self::assertNotEmpty(token_get_all(Blade::compileString($view),TOKEN_PARSE));
        foreach(['bm-account-card','bm-account-table-wrap','bmAccountDirectory','bm-account-footer-placeholder','modern-account-directory.js','$checkHistory','$lifecycleEvents','cheque_purpose','chequeHistoryEvents'] as $fragment)
            self::assertStringContainsString($fragment,$view);
    }
}
