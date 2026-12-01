<?php

namespace Tests\Unit\Finance;

use Tests\TestCase;

final class DefaultChartOfAccountsContractTest extends TestCase
{
    public function test_client_pdf_six_categories_twenty_nine_main_heads_and_twelve_children_are_exact(): void
    {
        $config = require base_path('config/default_chart_of_accounts.php');
        self::assertCount(6, $config['categories']);
        self::assertCount(29, $config['heads']);
        self::assertSame(12, array_sum(array_map(
            fn (array $head): int => count($head['children']), $config['heads']
        )));
        self::assertCount(29, array_unique(array_column($config['heads'], 'name')));
        $categories = $config['categories'];
        foreach ($config['heads'] as $head) {
            self::assertContains($head['category'], $categories);
            self::assertNotSame('', trim($head['name']));
            foreach ($head['children'] as $child) self::assertNotSame('', trim($child));
        }
        self::assertContains(
            ['category'=>'ASSETS & RECEIVABLE','name'=>'Cash & Bank','children'=>['Cash In Hand']],
            $config['heads']
        );
        self::assertContains(
            ['category'=>'ASSETS & RECEIVABLE','name'=>'Employes','children'=>[]],
            $config['heads']
        );
        self::assertContains(
            ['category'=>'OPERATING & ADMINISTRATIVE EXPENSES',
                'name'=>'Bank Charges & Non-Recoverable Taxes','children'=>['Bank Charges']],
            $config['heads']
        );
    }

    public function test_no_new_tables_only_stable_identity_columns(): void
    {
        $migration = file_get_contents(database_path(
            'migrations/2026_12_01_220000_add_default_chart_identity_to_account_masters.php'
        ));
        self::assertStringNotContainsString('Schema::create(', $migration);
        foreach (['account_types','head_accountings','subhead_accountings'] as $table) {
            self::assertStringContainsString("'{$table}'", $migration);
        }
        self::assertStringContainsString("'default_code'", $migration);
        self::assertStringContainsString('->nullable()->unique()', $migration);
    }

    public function test_project_creation_uses_one_transaction_and_no_legacy_account_ids(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/ProjectController.php'));
        $source = substr($controller, strpos($controller, 'public function store('),
            strpos($controller, 'private function systemHeadSubheadAccountId') -
            strpos($controller, 'public function store('));
        self::assertStringContainsString('DB::transaction(', $source);
        self::assertStringContainsString('DefaultChartOfAccountsService::class', $source);
        self::assertStringContainsString('installForProject(', $source);
        self::assertStringNotContainsString('whereKey(16)', $source);
        self::assertStringNotContainsString('whereKey(123)', $source);
    }

    public function test_project_install_is_idempotent_and_does_not_touch_ledger_transactions(): void
    {
        $source = file_get_contents(app_path('Services/Finance/DefaultChartOfAccountsService.php'));
        self::assertStringContainsString('lockForUpdate()', $source);
        self::assertStringContainsString('DB::transaction(', $source);
        self::assertStringContainsString("'project_head_account_types'", $source);
        self::assertStringContainsString("'project_head_subheads'", $source);
        self::assertStringContainsString("'default_code'", $source);
        self::assertStringContainsString('defaultCode(', $source);
        self::assertStringContainsString("whereNull('plot_id')->whereNull('customer_id')", $source);
        self::assertStringNotContainsString("DB::table('ledgers')->insert", $source);
        self::assertStringContainsString('if (!$mapped)', $source);
    }

    public function test_existing_project_backfill_supports_project_dry_run_and_safe_rerun(): void
    {
        $command = file_get_contents(app_path('Console/Commands/InstallDefaultChartOfAccounts.php'));
        self::assertStringContainsString('accounts:install-default-chart', $command);
        self::assertStringContainsString('--project=', $command);
        self::assertStringContainsString('--dry-run', $command);
        self::assertStringContainsString('installForProject(', $command);
    }
}
