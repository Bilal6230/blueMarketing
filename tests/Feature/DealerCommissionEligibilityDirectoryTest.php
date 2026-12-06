<?php
namespace Tests\Feature;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

final class DealerCommissionEligibilityDirectoryTest extends TestCase
{
    public function test_directory_and_detail_templates_compile():void
    {
        foreach(['dealer-commission-eligibility','partials/dealer-commission-eligibility'] as $name)
            self::assertNotEmpty(token_get_all(Blade::compileString(file_get_contents(resource_path('views/admin/booking/'.$name.'.blade.php'))),TOKEN_PARSE));
    }
    public function test_routes_are_read_only_and_permission_gated():void
    {
        foreach(['index','show'] as $name){
            $route=app('router')->getRoutes()->getByName('booking.dealer-eligibility.'.$name);
            self::assertNotNull($route);
            self::assertSame(['GET','HEAD'],$route->methods());
            self::assertContains('permission:read dealer commission eligibility',$route->gatherMiddleware());
        }
    }
}
