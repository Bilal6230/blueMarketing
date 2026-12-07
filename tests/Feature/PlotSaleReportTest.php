<?php
namespace Tests\Feature;
use App\Services\Dashboard\PlotSaleReport;
use Illuminate\Support\Facades\{DB,Schema,Blade};
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;
final class PlotSaleReportTest extends TestCase
{
    public function test_report_is_read_only_and_permission_gated():void
    {
        $route=app('router')->getRoutes()->getByName('booking.plot-sale-report');
        self::assertNotNull($route);
        self::assertSame(['GET','HEAD'],$route->methods());
        foreach(['read booking','view booking report','read dealer','read accounting'] as $permission)
            self::assertContains('permission:'.$permission,$route->gatherMiddleware());
        self::assertNotEmpty(token_get_all(Blade::compileString(file_get_contents(resource_path('views/admin/booking/plot-sale-report.blade.php'))),TOKEN_PARSE));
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
        Schema::create('plots',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('name');$t->integer('type');$t->decimal('size',12,2);$t->boolean('is_active');$t->boolean('sold');$t->softDeletes();});
        Schema::create('hold_plots',function(Blueprint $t){$t->id();$t->integer('plot_id');$t->softDeletes();});
        DB::table('projects')->insert([['id'=>1,'is_active'=>1],['id'=>2,'is_active'=>1]]);
        DB::table('bookings')->insert([
            ['project_id'=>2,'status'=>'active','cancel_status'=>'0','lifecycle_status'=>'approved'],
            ['project_id'=>1,'status'=>'active','cancel_status'=>'0','lifecycle_status'=>'draft'],
            ['project_id'=>1,'status'=>'active','cancel_status'=>'1','lifecycle_status'=>'approved'],
        ]);
        self::assertSame([],app(PlotSaleReport::class)->report(1));
        self::assertSame(3,DB::table('bookings')->count());
        DB::table('plots')->insert([
            ['id'=>1,'project_id'=>1,'name'=>'A-1','type'=>1,'size'=>5,'is_active'=>1,'sold'=>0],
            ['id'=>2,'project_id'=>1,'name'=>'A-2','type'=>1,'size'=>5,'is_active'=>1,'sold'=>0],
            ['id'=>3,'project_id'=>2,'name'=>'Foreign','type'=>1,'size'=>5,'is_active'=>1,'sold'=>0],
            ['id'=>4,'project_id'=>1,'name'=>'A-4','type'=>1,'size'=>5,'is_active'=>1,'sold'=>1],
        ]);
        DB::table('hold_plots')->insert(['plot_id'=>2]);
        $rows=app(PlotSaleReport::class)->report(1);
        self::assertSame([1,2,4],array_column($rows,'id'));
        self::assertSame(['Available','Held','Sold'],array_column($rows,'status'));
        self::assertSame('0.00',$rows[0]['sale']);
        self::assertNotEmpty($rows[2]['issues']);
        self::assertSame(4,DB::table('plots')->count());
    }
}
