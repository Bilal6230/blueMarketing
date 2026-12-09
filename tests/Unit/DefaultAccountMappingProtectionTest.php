<?php

namespace Tests\Unit;

use App\Services\Finance\AccountMappingHistoryGuard;
use App\Services\Finance\DefaultChartOfAccountsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DefaultAccountMappingProtectionTest extends TestCase
{
    public function test_default_pairs_are_protected_but_custom_pairs_remain_available(): void
    {
        config(['database.connections.default_mapping_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
        ]]);
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('default_mapping_test');
        try {
            foreach (['head_accountings', 'subhead_accountings'] as $tableName) {
                Schema::create($tableName, function (Blueprint $table): void {
                    $table->id();
                    $table->string('name');
                    $table->string('default_code')->nullable();
                });
            }
            Schema::create('project_head_subheads', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('project_id');
                $table->unsignedBigInteger('head_accounting_id');
                $table->unsignedBigInteger('subhead_accounting_id');
                $table->unsignedBigInteger('plot_id')->nullable();
                $table->unsignedBigInteger('customer_id')->nullable();
            });
            $head = DB::table('head_accountings')->insertGetId([
                'name' => 'Renamed cash head',
                'default_code' => DefaultChartOfAccountsService::defaultCode('head', 'Cash & Bank'),
            ]);
            $child = DB::table('subhead_accountings')->insertGetId([
                'name' => 'Renamed cash child',
                'default_code' => DefaultChartOfAccountsService::defaultCode('child', 'Cash In Hand'),
            ]);
            $custom = DB::table('subhead_accountings')->insertGetId([
                'name' => 'Custom bank', 'default_code' => null,
            ]);
            $guard = app(AccountMappingHistoryGuard::class);
            foreach ([1, 2] as $projectId) {
                $id = DB::table('project_head_subheads')->insertGetId([
                    'project_id' => $projectId, 'head_accounting_id' => $head,
                    'subhead_accounting_id' => $child,
                ]);
                try {
                    $guard->assertUnused($id);
                    $this->fail('Default pair must be protected.');
                } catch (\DomainException $e) {
                    $this->assertSame('DEFAULT_ACCOUNT_MAPPING_PROTECTED', $e->getMessage());
                }
            }
            $id = DB::table('project_head_subheads')->insertGetId([
                'project_id' => 1, 'head_accounting_id' => $head,
                'subhead_accounting_id' => $custom,
            ]);
            $guard->assertUnused($id);
            $this->assertSame(3, DB::table('project_head_subheads')->count());
        } finally {
            DB::setDefaultConnection($previous);
            DB::purge('default_mapping_test');
        }
    }
}
