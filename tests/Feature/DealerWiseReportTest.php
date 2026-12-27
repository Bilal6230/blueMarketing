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
        Schema::create('bookings',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('broker_id')->nullable();$t->decimal('total_price',15,2)->default(0);$t->string('status');$t->string('cancel_status');$t->timestamp('cancel_posted_at')->nullable();$t->string('lifecycle_status')->nullable();$t->softDeletes();});
        Schema::create('booking_dealer_agreements',function(Blueprint $t){$t->id();$t->integer('booking_id');$t->integer('dealer_id');$t->decimal('agreed_amount',15,2);});
        Schema::create('project_head_subheads',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('subhead_accounting_id');});
        Schema::create('dealers',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('project_head_subhead_id')->default(0);$t->string('name')->default('Test Dealer');$t->boolean('is_active')->default(true);});
        DB::table('projects')->insert([['id'=>1,'is_active'=>1],['id'=>2,'is_active'=>1]]);
        DB::table('dealers')->insert(['project_id'=>2]);
        self::assertSame([],app(DealerWiseReport::class)->report(1));
        self::assertSame(1,DB::table('dealers')->count());
        DB::table('dealers')->insert(['id'=>12,'project_id'=>1,'name'=>'Local inactive dealer','is_active'=>false]);
        self::assertFalse(Schema::hasColumn('dealers','code'));
        $rows=app(DealerWiseReport::class)->report(1);
        self::assertCount(1,$rows);
        self::assertSame('DLR-0000012',$rows[0]['code']);
        self::assertSame('Local inactive dealer',$rows[0]['name']);
        self::assertSame('Inactive',$rows[0]['status']);
        self::assertFalse($rows[0]['complete']);
        DB::table('project_head_subheads')->insert([['id'=>101,'project_id'=>1,'subhead_accounting_id'=>501],['id'=>102,'project_id'=>2,'subhead_accounting_id'=>501]]);
        DB::table('dealers')->where('id',12)->update(['project_head_subhead_id'=>101]);
        DB::table('dealers')->where('project_id',2)->update(['project_head_subhead_id'=>102]);
        $base=['project_id'=>1,'broker_id'=>501,'status'=>'active','cancel_status'=>'0','lifecycle_status'=>'approved','total_price'=>'100.25'];
        foreach([
            ['id'=>1]+$base,
            ['id'=>2,'lifecycle_status'=>null,'total_price'=>'200.50']+$base,
            ['id'=>3,'status'=>'inactive']+$base,
            ['id'=>4,'cancel_status'=>'1']+$base,
            ['id'=>5,'project_id'=>2]+$base,
            ['id'=>6,'lifecycle_status'=>'draft']+$base,
            ['id'=>7,'deleted_at'=>now()]+$base,
            ['id'=>8,'broker_id'=>null]+$base,
        ] as $booking)DB::table('bookings')->insert($booking);
        DB::table('booking_dealer_agreements')->insert([
            ['booking_id'=>1,'dealer_id'=>12,'agreed_amount'=>'10.10'],
            ['booking_id'=>8,'dealer_id'=>12,'agreed_amount'=>'5.25'],
            ['booking_id'=>5,'dealer_id'=>12,'agreed_amount'=>'99.00'],
        ]);
        $row=app(DealerWiseReport::class)->report(1)[0];
        self::assertSame(3,$row['bookings']);
        self::assertSame('401.00',$row['sale']);
        self::assertSame(2,$row['agreements']);
        self::assertSame('15.35',$row['agreed']);
    }
}
