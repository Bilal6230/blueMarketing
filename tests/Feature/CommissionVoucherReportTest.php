<?php
namespace Tests\Feature;
use App\Services\Dashboard\CommissionVoucherReport;
use Illuminate\Support\Facades\{DB,Schema,Blade};
use Illuminate\Database\Schema\Blueprint;
use Tests\TestCase;
final class CommissionVoucherReportTest extends TestCase
{
    public function test_report_route_is_read_only_and_permission_gated():void
    {
        $route=app('router')->getRoutes()->getByName('booking.commission-voucher-report');
        self::assertNotNull($route);
        self::assertSame(['GET','HEAD'],$route->methods());
        foreach(['read booking','view booking report','read dealer','read accounting','finance cv view'] as $permission)
            self::assertContains('permission:'.$permission,$route->gatherMiddleware());
        self::assertNotEmpty(token_get_all(Blade::compileString(file_get_contents(resource_path('views/admin/booking/commission-voucher-report.blade.php'))),TOKEN_PARSE));
    }
    public function test_inactive_vouchers_remain_visible_without_counting_foreign_or_unverified_credits():void
    {
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        Schema::create('projects',function(Blueprint $t){$t->id();$t->boolean('is_active');});
        Schema::create('commision_vouchers',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('voucher_number');$t->string('status');$t->date('date');$t->string('reference')->nullable();$t->text('description')->nullable();$t->decimal('total_debit',15,2);$t->softDeletes();});
        Schema::create('commision_voucher_details',function(Blueprint $t){$t->id();$t->integer('commision_voucher_id');});
        Schema::create('daily_voucher_approvals',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('source_table');$t->integer('source_id');$t->string('voucher_type');$t->string('status');});
        Schema::create('finance_posting_commission_sources',function(Blueprint $t){$t->integer('commision_voucher_id');$t->integer('posting_batch_id');});
        Schema::create('ledgers',function(Blueprint $t){$t->id();$t->string('type');$t->integer('type_id');$t->boolean('is_active');});
        DB::table('projects')->insert([['id'=>1,'is_active'=>1],['id'=>2,'is_active'=>1]]);
        $base=['project_id'=>1,'voucher_number'=>'1','status'=>'rejected','date'=>'2026-12-07','total_debit'=>'100.00','deleted_at'=>null];
        DB::table('commision_vouchers')->insert([$base,array_replace($base,['voucher_number'=>'2','status'=>'draft','deleted_at'=>now()]),array_replace($base,['voucher_number'=>'3','project_id'=>2]),array_replace($base,['voucher_number'=>'4'])]);
        DB::table('ledgers')->insert(['type'=>'CV','type_id'=>4,'is_active'=>1]);
        $rows=collect(app(CommissionVoucherReport::class)->report(1))->keyBy('id');
        self::assertCount(3,$rows);
        self::assertSame('Rejected',$rows[1]['status']);
        self::assertSame('Withdrawn',$rows[2]['status']);
        self::assertSame('Review required',$rows[4]['status']);
        self::assertNotEmpty($rows[4]['issues']);
        foreach($rows as $row){self::assertSame('0.00',$row['verified']);self::assertSame('0.00',$row['reserved']);}
        self::assertSame(4,DB::table('commision_vouchers')->count());
    }
}
