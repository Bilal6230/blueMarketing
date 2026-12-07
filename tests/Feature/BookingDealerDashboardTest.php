<?php
namespace Tests\Feature;

use App\Services\Dashboard\BookingDealerMetrics;
use Illuminate\Support\Facades\{DB,Schema,Blade};
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;

final class BookingDealerDashboardTest extends TestCase
{
    public function test_dashboard_route_is_read_only_and_permission_gated():void
    {
        $route=app('router')->getRoutes()->getByName('booking.financial-dashboard');
        self::assertNotNull($route);
        self::assertSame(['GET','HEAD'],$route->methods());
        foreach(['read booking','view booking report','read dealer','read accounting'] as $permission)
            self::assertContains('permission:'.$permission,$route->gatherMiddleware());
        $menu=file_get_contents(resource_path('views/admin/layouts/sidebar-menu.blade.php'));
        self::assertStringContainsString("route('booking.financial-dashboard')",$menu);
        self::assertNotEmpty(token_get_all(Blade::compileString(file_get_contents(resource_path('views/admin/booking/financial-dashboard.blade.php'))),TOKEN_PARSE));
    }

    public function test_empty_project_has_exact_zero_metrics_and_twelve_months():void
    {
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        Schema::create('projects',function(Blueprint $t){$t->id();$t->boolean('is_active');});
        Schema::create('bookings',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->string('status');$t->string('cancel_status');
            $t->timestamp('cancel_posted_at')->nullable();$t->string('lifecycle_status')->nullable();$t->softDeletes();
        });
        Schema::create('booking_dealer_agreements',function(Blueprint $t){$t->id();$t->integer('booking_id');$t->integer('dealer_id');$t->decimal('agreed_amount',15,2);});
        Schema::create('dealers',function(Blueprint $t){$t->id();$t->integer('project_id');});
        DB::table('projects')->insert([['id'=>1,'is_active'=>1],['id'=>2,'is_active'=>1]]);
        DB::table('bookings')->insert(['project_id'=>2,'status'=>'active','cancel_status'=>'0','lifecycle_status'=>'approved']);
        DB::table('dealers')->insert(['project_id'=>2]);
        $result=app(BookingDealerMetrics::class)->report(1);
        self::assertSame(0,$result['booking_count']);
        self::assertSame(0,$result['dealer_count']);
        self::assertSame(0,$result['booking_incomplete']);
        self::assertSame(0,$result['dealer_incomplete']);
        self::assertCount(10,$result['totals']);
        foreach($result['totals'] as $amount)self::assertSame('0.00',$amount);
        self::assertCount(12,$result['monthly']);
        foreach($result['monthly'] as $row){
            self::assertSame('0.00',$row['sale']);
            self::assertSame('0.00',$row['recovery']);
        }
        self::assertSame(1,DB::table('bookings')->count());
        self::assertSame(1,DB::table('dealers')->count());
    }
}
