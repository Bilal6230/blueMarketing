<?php
namespace Tests\Feature;

use App\Services\Correspondence\NoticeAudience;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
use Tests\TestCase;

final class NoticeAudienceTest extends TestCase
{
    protected function setUp():void
    {
        parent::setUp();
        $this->assertSame('sqlite',DB::connection()->getDriverName());
        $this->assertSame(':memory:',DB::connection()->getDatabaseName());
        Schema::create('plots',function(Blueprint $t){
            $t->id();$t->unsignedInteger('project_id');$t->string('name');$t->decimal('size');$t->integer('unit');
            $t->boolean('sold');$t->boolean('is_active');$t->softDeletes();
        });
        Schema::create('leads',function(Blueprint $t){
            $t->id();$t->unsignedInteger('project_id');$t->string('first_name');$t->string('last_name')->nullable();
            $t->string('mobile_number')->nullable();$t->string('phone_number')->nullable();$t->boolean('is_active');$t->softDeletes();
        });
        Schema::create('bookings',function(Blueprint $t){
            $t->id();$t->unsignedInteger('project_id');$t->unsignedInteger('customer_id');$t->unsignedInteger('plot_id');
            $t->string('status');$t->string('cancel_status');$t->date('booking_date');$t->softDeletes();
        });
    }
    private function seedAudienceFixture(int $id,array $booking=[],array $plot=[],array $customer=[]):void
    {
        DB::table('plots')->insert($plot+['id'=>$id,'project_id'=>1,'name'=>'A-'.$id,'size'=>5,'unit'=>2,'sold'=>1,'is_active'=>1]);
        DB::table('leads')->insert($customer+['id'=>$id,'project_id'=>1,'first_name'=>'Test','last_name'=>'Customer '.$id,'mobile_number'=>'03000000000','is_active'=>1]);
        DB::table('bookings')->insert($booking+['id'=>$id,'project_id'=>1,'plot_id'=>$id,'customer_id'=>$id,'status'=>'active','cancel_status'=>'0','booking_date'=>'2026-12-01']);
    }
    public function test_audience_excludes_unsold_cancelled_archived_inactive_and_foreign_records():void
    {
        $this->seedAudienceFixture(1);
        $this->seedAudienceFixture(2,[],['sold'=>0]);
        $this->seedAudienceFixture(3,['cancel_status'=>'1']);
        $this->seedAudienceFixture(4,['deleted_at'=>now()]);
        $this->seedAudienceFixture(5,[],['deleted_at'=>now()]);
        $this->seedAudienceFixture(6,[],[],['is_active'=>0]);
        $this->seedAudienceFixture(7,['project_id'=>2],['project_id'=>2],['project_id'=>2]);
        $this->seedAudienceFixture(8,[],['project_id'=>2]);
        $this->seedAudienceFixture(9,[],[],['project_id'=>2]);
        $this->seedAudienceFixture(10,['status'=>'inactive']);
        $this->seedAudienceFixture(11,[],['is_active'=>0]);
        $this->seedAudienceFixture(12,[],[],['deleted_at'=>now()]);
        $this->assertSame([1],(new NoticeAudience)->listing(1,[])->pluck('booking_id')->all());
        $this->assertSame([7],(new NoticeAudience)->listing(2,[])->pluck('booking_id')->all());
    }
    public function test_ambiguous_current_booking_is_excluded():void
    {
        $this->seedAudienceFixture(1);
        DB::table('bookings')->insert(['id'=>2,'project_id'=>1,'plot_id'=>1,'customer_id'=>1,'status'=>'active','cancel_status'=>'0','booking_date'=>'2026-12-01']);
        $this->assertSame(0,(new NoticeAudience)->listing(1,[])->count());
    }
    public function test_selected_general_audience_only_loads_eligible_selected_bookings():void
    {
        $this->seedAudienceFixture(1);
        $this->seedAudienceFixture(2);
        $this->seedAudienceFixture(3,[],['sold'=>0]);
        $this->seedAudienceFixture(4,['project_id'=>2],['project_id'=>2],['project_id'=>2]);
        $service=new \App\Services\Correspondence\NoticeFinancialAudience;
        $rows=$service->read(1,['mode'=>'general','selected_booking_ids'=>[2,3,4]],'2026-12-02');
        $this->assertSame([2],array_column($rows,'booking_id'));
        $this->assertSame('Not required',$rows[0]['evidence_status']);
    }

    public function test_column_filters_sort_and_presentation():void
    {
        $this->seedAudienceFixture(1,[],[],['first_name'=>'Ali','last_name'=>'Khan','mobile_number'=>null,'phone_number'=>'12345']);
        $this->seedAudienceFixture(2,['booking_date'=>'2026-12-02']);
        $service=new NoticeAudience;
        $row=$service->listing(1,['customer_name'=>'Ali Khan','phone'=>'123','from'=>'2026-12-01','to'=>'2026-12-01'])->first();
        $this->assertNotNull($row);
        $this->assertSame('Ali Khan',$service->present($row)['customer_name']);
        $this->assertSame('12345',$service->present($row)['phone']);
        $this->assertSame('5 Marla',$service->present($row)['plot_size']);
        $this->assertSame([2,1],$service->listing(1,['sort'=>'booking_date','direction'=>'desc'])->pluck('booking_id')->all());
        $this->assertSame([1],$service->listing(1,['plot_no'=>'A-1'])->pluck('booking_id')->all());
    }
}
