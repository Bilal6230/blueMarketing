<?php
namespace Tests\Feature;
use App\Services\Dashboard\CustomerWiseReport;
use Illuminate\Support\Facades\{DB,Schema,Blade};
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;
final class CustomerWiseReportTest extends TestCase
{
    public function test_report_is_read_only_and_permission_gated():void
    {
        $route=app('router')->getRoutes()->getByName('booking.customer-wise-report');
        self::assertNotNull($route);
        self::assertSame(['GET','HEAD'],$route->methods());
        foreach(['read booking','view booking report','read dealer','read accounting'] as $permission)
            self::assertContains('permission:'.$permission,$route->gatherMiddleware());
        self::assertNotEmpty(token_get_all(Blade::compileString(file_get_contents(resource_path('views/admin/booking/customer-wise-report.blade.php'))),TOKEN_PARSE));
    }
    public function test_empty_project_excludes_foreign_and_nonfinal_bookings():void
    {
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        Schema::create('projects',function(Blueprint $t){$t->id();$t->boolean('is_active');});
        Schema::create('bookings',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->string('status');$t->string('cancel_status');
            $t->timestamp('cancel_posted_at')->nullable();$t->string('lifecycle_status')->nullable();$t->softDeletes();
        });
        DB::table('projects')->insert([['id'=>1,'is_active'=>1],['id'=>2,'is_active'=>1]]);
        DB::table('bookings')->insert([
            ['project_id'=>2,'status'=>'active','cancel_status'=>'0','lifecycle_status'=>'approved'],
            ['project_id'=>1,'status'=>'active','cancel_status'=>'0','lifecycle_status'=>'draft'],
            ['project_id'=>1,'status'=>'active','cancel_status'=>'1','lifecycle_status'=>'approved'],
        ]);
        self::assertSame([],app(CustomerWiseReport::class)->report(1));
        self::assertSame(3,DB::table('bookings')->count());
    }
}
