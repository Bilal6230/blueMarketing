<?php
namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

final class DealerCommissionLedgerDirectoryTest extends TestCase
{
    public function test_dealer_history_is_read_only_and_permission_gated():void
    {
        $route=app('router')->getRoutes()->getByName('dealers.history');
        self::assertNotNull($route);
        self::assertSame(['GET','HEAD'],$route->methods());
        self::assertContains('permission:read dealer',$route->gatherMiddleware());
        self::assertContains('permission:read accounting',$route->gatherMiddleware());
    }

    public function test_dealer_ledger_templates_compile():void
    {
        foreach(['index','history','history-content'] as $name){
            $source=file_get_contents(resource_path('views/admin/dealers/'.$name.'.blade.php'));
            self::assertNotEmpty(token_get_all(Blade::compileString($source),TOKEN_PARSE));
        }
    }
}
