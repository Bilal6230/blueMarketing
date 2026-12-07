<?php
namespace Tests\Feature;
use App\Services\Dashboard\PaymentOutstandingReport;
use Illuminate\Support\Facades\{DB,Schema,Blade};
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;
final class PaymentOutstandingReportTest extends TestCase
{
    public function test_report_is_read_only_and_permission_gated():void
    {
        $route=app('router')->getRoutes()->getByName('booking.payment-outstanding-report');
        self::assertNotNull($route);
        self::assertSame(['GET','HEAD'],$route->methods());
        foreach(['read booking','view booking report','read dealer','read accounting','finance cv view','finance dr view','finance bop view'] as $permission)
            self::assertContains('permission:'.$permission,$route->gatherMiddleware());
        self::assertNotEmpty(token_get_all(Blade::compileString(file_get_contents(resource_path('views/admin/booking/payment-outstanding-report.blade.php'))),TOKEN_PARSE));
    }
    public function test_empty_project_excludes_foreign_dealer():void
    {
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        Schema::create('projects',function(Blueprint $t){$t->id();$t->boolean('is_active');});
        Schema::create('bookings',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('status');$t->string('cancel_status');$t->timestamp('cancel_posted_at')->nullable();$t->string('lifecycle_status')->nullable();$t->softDeletes();});
        Schema::create('booking_dealer_agreements',function(Blueprint $t){$t->id();$t->integer('booking_id');$t->integer('dealer_id');$t->decimal('agreed_amount',15,2);});
        Schema::create('dealers',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('project_head_subhead_id')->default(0);$t->string('name')->default('Test Dealer');$t->boolean('is_active')->default(true);});
        DB::table('projects')->insert([['id'=>1,'is_active'=>1],['id'=>2,'is_active'=>1]]);
        DB::table('dealers')->insert(['project_id'=>2]);
        self::assertSame([],app(PaymentOutstandingReport::class)->report(1));
        self::assertSame(1,DB::table('dealers')->count());
        DB::table('dealers')->insert(['id'=>12,'project_id'=>1,'name'=>'Local inactive dealer','is_active'=>false]);
        self::assertFalse(Schema::hasColumn('dealers','code'));
        $rows=app(PaymentOutstandingReport::class)->report(1);
        self::assertCount(1,$rows);
        self::assertSame('DLR-0000012',$rows[0]['code']);
        self::assertSame('Local inactive dealer',$rows[0]['name']);
        self::assertSame('Inactive',$rows[0]['status']);
        self::assertFalse($rows[0]['complete']);
        self::assertSame([], $rows[0]['payments']);
        self::assertSame([], $rows[0]['credits']);
        self::assertSame('0.00', $rows[0]['outstanding']);
        self::assertNotEmpty($rows[0]['issues']);
    }
}
