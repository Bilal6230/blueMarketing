<?php

namespace Tests\Unit;

use App\Services\Finance\DefaultChartOfAccountsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DefaultAccountMasterSeederTest extends TestCase
{
    public function test_shared_defaults_seed_without_projects_and_keep_renamed_identity(): void
    {
        // Dedicated in-memory connection; never migrate or clear a configured database.
        config(['database.connections.chart_seed_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);
        $previous = DB::getDefaultConnection();
        DB::setDefaultConnection('chart_seed_test');
        try {
            Schema::create('account_types', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('default_code')->nullable()->unique();
                $table->integer('status');
                $table->unsignedBigInteger('project_id')->nullable();
                $table->timestamps();
            });
            foreach (['head_accountings', 'subhead_accountings'] as $name) {
                Schema::create($name, function (Blueprint $table) use ($name): void {
                    $table->id();
                    $table->string('name');
                    $table->string('default_code')->nullable()->unique();
                    $table->integer('is_active');
                    $table->unsignedBigInteger('create_by');
                    if ($name === 'head_accountings') $table->unsignedBigInteger('acct_type')->nullable();
                    $table->timestamps();
                    $table->softDeletes();
                });
            }
            Schema::create('project_head_account_types', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('project_id');
                $table->unsignedBigInteger('head_accounting_id');
                $table->unsignedBigInteger('account_type_id');
                $table->timestamps();
            });
            Schema::create('project_head_subheads', function (Blueprint $table): void {
                $table->id();
                $table->unsignedBigInteger('project_id');
            });

            $service = app(DefaultChartOfAccountsService::class);
            $service->installMasters(1);
            $this->assertSame(6, DB::table('account_types')->count());
            $this->assertSame(32, DB::table('head_accountings')->count());
            $this->assertSame(16, DB::table('subhead_accountings')->count());
            $this->assertSame(0, DB::table('project_head_account_types')->count());
            $this->assertSame(0, DB::table('project_head_subheads')->count());

            $code = DefaultChartOfAccountsService::defaultCode('head', 'Cash & Bank');
            $id = DB::table('head_accountings')->where('default_code', $code)->value('id');
            $this->assertNotNull($id);
            DB::table('head_accountings')->where('id', $id)->update(['name' => 'Cash and Bank Revised']);
            $service->installMasters(1);
            $this->assertSame(32, DB::table('head_accountings')->count());
            $this->assertSame(16, DB::table('subhead_accountings')->count());
            $this->assertSame('Cash and Bank Revised', DB::table('head_accountings')->where('id', $id)->value('name'));
            $this->assertSame(0, DB::table('project_head_subheads')->count());
        } finally {
            DB::setDefaultConnection($previous);
            DB::purge('chart_seed_test');
        }
    }
}
