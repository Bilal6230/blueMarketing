<?php

namespace Tests\Feature;

use App\Support\Crm\PurchaseSummary;
use App\Models\Booking;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class CrmPurchaseSummaryTest extends TestCase
{
    private function fixture(): void
    {
        self::assertSame('sqlite',config('database.default'));
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        Schema::create('bookings',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->integer('customer_id');$t->integer('plot_id');
            $t->decimal('total_price',14,2);$t->date('booking_date');$t->string('status');
            $t->string('cancel_status')->default('0');$t->timestamp('cancel_posted_at')->nullable();
            $t->string('lifecycle_status')->nullable();$t->softDeletes();
        });
        Schema::create('booking_details',function(Blueprint $t){
            $t->id();$t->integer('booking_id');$t->decimal('amount',14,2);$t->softDeletes();
        });
        Schema::create('customer_ledger',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->integer('customer_id');$t->integer('plot_id');
            $t->string('transaction_type');$t->integer('is_active');$t->integer('payment_type');
            $t->integer('passing_status')->nullable();$t->date('date');$t->decimal('amount_in',14,2)->default(0);$t->decimal('amount_out',14,2);
        });
        DB::table('bookings')->insert([
            ['id'=>1,'project_id'=>1,'customer_id'=>9,'plot_id'=>10,'total_price'=>'100.10','booking_date'=>'2026-01-01','status'=>'active'],
            ['id'=>2,'project_id'=>1,'customer_id'=>9,'plot_id'=>11,'total_price'=>'200.20','booking_date'=>'2026-01-01','status'=>'active'],
            ['id'=>3,'project_id'=>2,'customer_id'=>9,'plot_id'=>10,'total_price'=>'999.00','booking_date'=>'2026-01-01','status'=>'active'],
        ]);
        DB::table('booking_details')->insert(['booking_id'=>1,'amount'=>'100.10']);
        foreach([[1,1,10,1,null,30.10],[2,1,10,3,0,10],[3,2,10,1,null,99],[4,1,11,2,1,20.20]] as [$id,$project,$plot,$type,$passing,$amount]){
            DB::table('customer_ledger')->insert(['id'=>$id,'project_id'=>$project,'customer_id'=>9,'plot_id'=>$plot,
                'transaction_type'=>'PPR','is_active'=>1,'payment_type'=>$type,'passing_status'=>$passing,'date'=>'2026-02-01','amount_out'=>$amount]);
        }
    }

    public function test_multiple_purchases_exact_totals_and_no_writes(): void
    {
        $this->fixture();
        $service=app(PurchaseSummary::class);
        $rows=Booking::where('project_id',1)->where('customer_id',9)->get()->map(fn($b)=>$service->row($b,true))->all();
        self::assertSame('30.10',$rows[0]['paid']);
        self::assertSame('70.00',$rows[0]['outstanding']);
        self::assertSame(1,$rows[0]['schedule_count']);
        self::assertSame(['count'=>2,'sale'=>'300.30','paid'=>'50.30','outstanding'=>'250.00','unverified'=>0],$service->totals($rows,true));
        $this->assertDatabaseCount('bookings',3);
        $this->assertDatabaseCount('customer_ledger',4);
    }

    public function test_cancelled_archive_and_ambiguous_legacy_are_not_active_verified_balances(): void
    {
        $this->fixture();
        $service=app(PurchaseSummary::class);
        DB::table('bookings')->where('id',2)->update(['cancel_status'=>'1']);
        $historical=$service->row(Booking::findOrFail(2),true);
        self::assertFalse($historical['active']);
        self::assertNull($historical['outstanding']);
        DB::table('bookings')->insert(['id'=>4,'project_id'=>1,'customer_id'=>9,'plot_id'=>10,'total_price'=>'50.00','booking_date'=>'2025-01-01','status'=>'inactive','deleted_at'=>now()]);
        $row=$service->row(Booking::findOrFail(1),true);
        self::assertNull($row['paid']);
        self::assertNull($service->totals([$row,$historical],true)['outstanding']);
        self::assertSame(1,$service->totals([$row,$historical],true)['count']);
        $restricted=$service->row(Booking::findOrFail(1),false,true,true);
        self::assertNull($restricted['paid']);
        self::assertNull($restricted['history_url']);
        self::assertNull($restricted['print_url']);
    }
}
