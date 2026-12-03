<?php

namespace Tests\Feature\Finance;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class CommissionVoucherSchemaGateTest extends TestCase
{
    public function test_commission_schema_repair_refuses_non_mysql_connection(): void
    {
        config(['database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        $this->assertSame(1, Artisan::call('finance:repair-commission-status', ['--apply' => true]));
        $this->assertStringContainsString('Refusing:', Artisan::output());
    }
}
