<?php
namespace Tests\Feature;
use App\Services\Dashboard\RevisionAmendmentReport;
use Illuminate\Support\Facades\{DB,Schema,Blade};
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;
final class RevisionAmendmentReportTest extends TestCase
{
    public function test_read_only_route_and_template():void
    {
        $route=app('router')->getRoutes()->getByName('booking.revision-amendment-report');
        self::assertNotNull($route);
        self::assertSame(['GET','HEAD'],$route->methods());
        foreach(['read booking','view booking report','read dealer','read accounting','read dealer agreement revision'] as $permission)
            self::assertContains('permission:'.$permission,$route->gatherMiddleware());
        self::assertNotEmpty(token_get_all(Blade::compileString(file_get_contents(resource_path('views/admin/booking/revision-amendment-report.blade.php'))),TOKEN_PARSE));
    }
    public function test_report_preserves_proposed_amounts_and_excludes_foreign_events():void
    {
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        Schema::create('booking_edit_audits',function(Blueprint $t){
            $t->id();$t->integer('booking_id');$t->integer('project_id');$t->integer('user_id')->nullable();
            $t->string('operation');$t->text('reason')->nullable();$t->json('old_values');$t->json('new_values');
            $t->decimal('old_total',15,2)->nullable();$t->decimal('new_total',15,2)->nullable();
            $t->integer('journal_voucher_id')->nullable();$t->timestamps();
        });
        Schema::create('bookings',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('final_booking_number')->nullable();$t->integer('plot_id');$t->integer('customer_id');$t->json('buyer_snapshot')->nullable();});
        Schema::create('plots',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('name');});
        Schema::create('leads',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('first_name');$t->string('last_name');});
        Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');});
        DB::table('users')->insert(['id'=>7,'name'=>'QA Operator']);
        DB::table('bookings')->insert(['id'=>1,'project_id'=>1,'final_booking_number'=>'BK-1','plot_id'=>1,'customer_id'=>1]);
        DB::table('plots')->insert(['id'=>1,'project_id'=>1,'name'=>'A-1']);
        DB::table('leads')->insert(['id'=>1,'project_id'=>2,'first_name'=>'Foreign','last_name'=>'Customer']);
        $base=['booking_id'=>1,'project_id'=>1,'user_id'=>7,'operation'=>'dealer_agreement_revision_request','reason'=>'Test revision','old_values'=>json_encode(['agreed_amount'=>'100.00']),'new_values'=>json_encode(['agreement_id'=>3,'terms'=>['agreed_amount'=>'150.00']])];
        DB::table('booking_edit_audits')->insert($base);
        DB::table('booking_edit_audits')->insert(array_replace($base,['project_id'=>2]));
        DB::table('booking_edit_audits')->insert(array_replace($base,['operation'=>'dealer_agreement_revision_reject']));
        DB::table('booking_edit_audits')->insert(array_replace($base,['operation'=>'booking_price_amendment','old_total'=>'500.00','new_total'=>'450.00']));
        $rows=app(RevisionAmendmentReport::class)->report(1);
        self::assertCount(3,$rows);
        self::assertSame(['Recorded','Rejected','Requested'],array_column($rows,'status'));
        self::assertSame('-50.00',$rows[0]['delta']);
        self::assertSame('50.00',$rows[1]['delta']);
        self::assertSame('Unavailable',$rows[0]['customer']);
        self::assertSame('A-1',$rows[0]['plot']);
        self::assertSame(4,DB::table('booking_edit_audits')->count());
        self::assertSame('QA Operator',$rows[0]['actor']);
        DB::table('leads')->insert(['id'=>2,'project_id'=>1,'first_name'=>'Current','last_name'=>'Buyer']);
        DB::table('bookings')->where('id',1)->update(['customer_id'=>2,'buyer_snapshot'=>json_encode(['buyer_name'=>'Old Buyer'])]);
        DB::table('booking_edit_audits')->insert(array_replace($base,['operation'=>'dealer_agreement_initial_create','old_values'=>'[]']));
        $rows=app(RevisionAmendmentReport::class)->report(1);
        self::assertSame('Initial agreement',$rows[0]['status']);
        self::assertSame('Current Buyer',$rows[0]['customer']);
        self::assertSame('Commission',$rows[0]['category']);
        self::assertSame('150.00',$rows[0]['after']);

    }
}
