<?php
namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Support\Facades\Blade;

final class Phase10ReportPermissionsTest extends TestCase
{
    public function test_report_menu_has_three_permission_guarded_sections_and_existing_reports(): void
    {
        $menu = file_get_contents(resource_path('views/admin/layouts/sidebar-menu.blade.php'));
        $financial = strpos($menu, 'bm-report-heading">FINANCIAL');
        $sales = strpos($menu, 'bm-report-heading">SALES &amp; BOOKING');
        $crm = strpos($menu, 'bm-report-heading">CRM');
        self::assertNotFalse($financial);
        self::assertNotFalse($sales);
        self::assertNotFalse($crm);
        self::assertLessThan($sales, $financial);
        self::assertLessThan($crm, $sales);
        self::assertStringContainsString("route('report.check')", substr($menu, $financial, $sales - $financial));
        self::assertStringContainsString("route('booking.customer.report.form')", substr($menu, $sales, $crm - $sales));
        self::assertStringContainsString("route('report.users')", substr($menu, $crm));
        self::assertContains('permission:lead report', app('router')->getRoutes()->getByName('report.users')->gatherMiddleware());
        self::assertContains('permission:view booking report', app('router')->getRoutes()->getByName('booking.customer.report.form')->gatherMiddleware());
        self::assertNotEmpty(token_get_all(Blade::compileString($menu), TOKEN_PARSE));
    }

    public function test_all_reports_are_read_only_and_require_their_financial_permissions():void
    {
        $base=['read booking','view booking report','read dealer','read accounting'];
        $reports=[
            'financial-dashboard'=>[],
            'dealer-wise-report'=>[],
            'customer-wise-report'=>[],
            'plot-sale-report'=>[],
            'revision-amendment-report'=>['read dealer agreement revision'],
            'commission-voucher-report'=>['finance cv view'],
            'payment-outstanding-report'=>['finance cv view','finance dr view','finance bop view'],
        ];
        $menu=file_get_contents(resource_path('views/admin/layouts/sidebar-menu.blade.php'));
        foreach($reports as $name=>$extra){
            $route=app('router')->getRoutes()->getByName('booking.'.$name);
            self::assertNotNull($route);
            self::assertSame(['GET','HEAD'],$route->methods());
            foreach(array_merge($base,$extra) as $permission)
                self::assertContains('permission:'.$permission,$route->gatherMiddleware());
            self::assertStringContainsString("route('booking.".$name."')",$menu);
            self::assertNotEmpty(token_get_all(Blade::compileString(file_get_contents(resource_path('views/admin/booking/'.$name.'.blade.php'))),TOKEN_PARSE));
        }
    }
}
