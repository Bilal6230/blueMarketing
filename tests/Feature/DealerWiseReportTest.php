<?php
namespace Tests\Feature;
use App\Services\Dashboard\DealerWiseReport;
use Illuminate\Support\Facades\{DB,Schema,Blade};
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;
final class DealerWiseReportTest extends TestCase
{
    public function test_report_is_read_only_and_permission_gated():void
    {
        $route=app('router')->getRoutes()->getByName('booking.dealer-wise-report');
        self::assertNotNull($route);
        self::assertSame(['GET','HEAD'],$route->methods());
        foreach(['read booking','view booking report','read dealer','read accounting'] as $permission)
            self::assertContains('permission:'.$permission,$route->gatherMiddleware());
        self::assertNotEmpty(token_get_all(Blade::compileString(file_get_contents(resource_path('views/admin/booking/dealer-wise-report.blade.php'))),TOKEN_PARSE));
    }
    public function test_empty_project_excludes_foreign_dealer():void
    {
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        Schema::create('projects',function(Blueprint $t){$t->id();$t->boolean('is_active');});
        Schema::create('bookings',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('status');$t->string('cancel_status');$t->timestamp('cancel_posted_at')->nullable();$t->string('lifecycle_status')->nullable();$t->softDeletes();});
        Schema::create('booking_dealer_agreements',function(Blueprint $t){$t->id();$t->integer('booking_id');$t->integer('dealer_id');$t->decimal('agreed_amount',15,2);});
        Schema::create('dealers',function(Blueprint $t){$t->id();$t->integer('project_id');});
        DB::table('projects')->insert([['id'=>1,'is_active'=>1],['id'=>2,'is_active'=>1]]);
        DB::table('dealers')->insert(['project_id'=>2]);
        self::assertSame([],app(DealerWiseReport::class)->report(1));
        self::assertSame(1,DB::table('dealers')->count());
    }
}
