<?php
namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Support\Facades\Blade;

final class Phase10ReportPermissionsTest extends TestCase
{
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
