<?php
namespace Tests\Unit;
use PHPUnit\Framework\TestCase;
final class DealerDefinitionContractTest extends TestCase
{
    public function test_routes_have_independent_permissions_and_no_delete(): void
    {
        $source=file_get_contents(__DIR__.'/../../routes/web.php');
        foreach(['read dealer','create dealer','update dealer','dealer status','dealer link'] as $permission)
            self::assertStringContainsString('permission:'.$permission,$source);
        self::assertStringNotContainsString("name('dealers.destroy')",$source);
    }
    public function test_dealer_identity_and_mapping_are_protected(): void
    {
        $source=file_get_contents(__DIR__.'/../../database/migrations/2026_12_03_123000_create_dealers_table.php');
        foreach(["unique(['project_id','phone_key'])","unique(['project_id','cnic_key'])","unique(['project_id','lead_id'])","foreignId('project_head_subhead_id')->unique()"] as $key)
            self::assertStringContainsString($key,$source);
        $service=file_get_contents(__DIR__.'/../../app/Services/Booking/DealerAccountService.php');
        self::assertStringContainsString('LIABILITIES & PAYABLES',$service);
        self::assertStringContainsString('dealer.commission_group',$service);
        self::assertStringNotContainsString("where('name','Dealers Commissions')",$service);
        self::assertStringContainsString("DefaultChartOfAccountsService::defaultCode('category', 'LIABILITIES & PAYABLES')",$service);
        self::assertStringContainsString("where('default_code',",$service);
        self::assertStringContainsString("whereNull('default_code')",$service);
        self::assertStringNotContainsString("table('account_types')->insert",$service);
        self::assertStringNotContainsString("where('t.name','LIABILITIES & PAYABLES')",$service);
        self::assertStringNotContainsString("where('name','LIABILITIES & PAYABLES')",$service);
        self::assertStringNotContainsString("table('ledgers')->insert",$service);
    }
}
