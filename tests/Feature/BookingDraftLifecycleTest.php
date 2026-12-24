<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Plot;
use App\Models\HoldPlot;
use App\Services\Booking\DraftLifecycle;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class BookingDraftLifecycleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        Schema::create('ledger_voucher_counters', function (Blueprint $t) {
            $t->unsignedBigInteger('project_id'); $t->string('voucher_type',16); $t->unsignedBigInteger('last_number')->default(0);
            $t->timestamps(); $t->primary(['project_id','voucher_type']);
        });
        Schema::create('plots', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('project_id'); $t->integer('type');
            $t->decimal('size',10,4); $t->boolean('sold'); $t->boolean('is_active');
            $t->timestamps(); $t->softDeletes();
        });
        Schema::create('bookings', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('plot_id');
            $t->integer('plot_type'); $t->decimal('plot_size',10,4); $t->decimal('total_price',14,2);
            $t->string('lifecycle_status')->nullable(); $t->string('draft_number')->nullable()->unique();
            $t->string('final_booking_number')->nullable()->unique(); $t->timestamps(); $t->softDeletes();
        });
        Schema::create('hold_plots', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('plot_id'); $t->unsignedBigInteger('user_id');
            $t->unsignedBigInteger('booking_id')->nullable()->unique(); $t->text('reason')->nullable();
            $t->timestamps(); $t->softDeletes();
        });
        Schema::create('booking_edit_audits', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('booking_id'); $t->unsignedBigInteger('project_id');
            $t->unsignedBigInteger('user_id'); $t->string('operation'); $t->text('reason')->nullable();
            $t->text('old_values'); $t->text('new_values'); $t->decimal('old_total',14,2);
            $t->decimal('new_total',14,2); $t->decimal('delta',14,2); $t->timestamps();
        });
        DB::table('plots')->insert(['id'=>1,'project_id'=>5,'type'=>1,'size'=>5,'sold'=>0,'is_active'=>1]);
        DB::table('bookings')->insert(['id'=>1,'project_id'=>5,'plot_id'=>1,'plot_type'=>1,'plot_size'=>5,'total_price'=>500000]);
    }

    private function reserve(): void
    {
        DB::transaction(fn()=>app(DraftLifecycle::class)->reserve(Booking::lifecycleQuery()->findOrFail(1),Plot::query()->lockForUpdate()->findOrFail(1),7));
    }

    private function transition(string $action, ?string $reason=null, ?callable $post=null): void
    {
        DB::transaction(fn()=>app(DraftLifecycle::class)->transition(Booking::lifecycleQuery()->lockForUpdate()->findOrFail(1),Plot::query()->lockForUpdate()->findOrFail(1),$action,$reason,7,$post??static function(){throw new \LogicException('Unexpected posting');}));
    }

    public function test_fresh_project_uses_local_serial_independent_of_booking_ids(): void
    {
        DB::table('plots')->insert(['id'=>100,'project_id'=>6,'type'=>1,'size'=>5,'sold'=>0,'is_active'=>1]);
        DB::table('bookings')->insert(['id'=>400,'project_id'=>6,'plot_id'=>100,'plot_type'=>1,'plot_size'=>5,'total_price'=>500000]);
        $this->reserve();
        DB::transaction(fn()=>app(DraftLifecycle::class)->reserve(Booking::lifecycleQuery()->findOrFail(400),Plot::query()->lockForUpdate()->findOrFail(100),7));
        self::assertSame('DRF-6-00000001', Booking::lifecycleQuery()->findOrFail(400)->draft_number);
        DB::transaction(fn()=>app(DraftLifecycle::class)->transition(Booking::lifecycleQuery()->lockForUpdate()->findOrFail(400),Plot::query()->lockForUpdate()->findOrFail(100),'submit',null,7,fn()=>null));
        DB::transaction(fn()=>app(DraftLifecycle::class)->transition(Booking::lifecycleQuery()->lockForUpdate()->findOrFail(400),Plot::query()->lockForUpdate()->findOrFail(100),'approve',null,7,fn()=>DB::table('plots')->where('id',100)->update(['sold'=>1])));
        self::assertSame('BK-6-00000001', Booking::lifecycleQuery()->findOrFail(400)->final_booking_number);
        self::assertSame('DRF-5-00000001', Booking::lifecycleQuery()->findOrFail(1)->draft_number);
    }

    public function test_reserve_submit_return_and_cancel_preserve_hold_until_release(): void
    {
        $this->reserve();
        self::assertSame('DRF-5-00000001',Booking::lifecycleQuery()->findOrFail(1)->draft_number);
        self::assertSame(1,(int)HoldPlot::firstOrFail()->booking_id);
        self::assertFalse((bool)Plot::findOrFail(1)->sold);
        $this->transition('submit');
        $this->transition('return','Correct buyer');
        self::assertSame('returned',Booking::lifecycleQuery()->findOrFail(1)->lifecycle_status);
        self::assertSame(1,HoldPlot::count());
        $this->transition('cancel','Cancelled by customer');
        self::assertSame('cancelled',Booking::lifecycleQuery()->findOrFail(1)->lifecycle_status);
        self::assertSame(0,HoldPlot::count());
        self::assertSame(4,DB::table('booking_edit_audits')->count());
    }

    public function test_unapproved_bookings_are_excluded_from_legacy_model_queries(): void
    {
        self::assertSame(1, Booking::count());
        $this->reserve();
        self::assertSame(0, Booking::count());
        self::assertSame(1, Booking::lifecycleQuery()->count());
        $this->transition('submit');
        self::assertSame(0, Booking::count());
        $this->transition('approve',null,fn()=>DB::table('plots')->where('id',1)->update(['sold'=>1]));
        self::assertSame(1, Booking::count());
    }

    public function test_reject_preserves_hold(): void
    {
        $this->reserve();
        $this->transition('submit');
        $this->transition('reject','Not accepted');
        self::assertSame('rejected',Booking::lifecycleQuery()->findOrFail(1)->lifecycle_status);
        self::assertSame(1,HoldPlot::count());
        self::assertFalse((bool)Plot::findOrFail(1)->sold);
    }

    public function test_approval_calls_posting_once_and_releases_hold(): void
    {
        $this->reserve();
        $this->transition('submit');
        $calls=0;
        $this->transition('approve',null,function()use(&$calls){$calls++; DB::table('plots')->where('id',1)->update(['sold'=>1]);});
        self::assertSame(1,$calls);
        self::assertSame('approved',Booking::lifecycleQuery()->findOrFail(1)->lifecycle_status);
        self::assertSame('BK-5-00000001',Booking::lifecycleQuery()->findOrFail(1)->final_booking_number);
        self::assertSame(0,HoldPlot::count());
        self::assertTrue((bool)Plot::findOrFail(1)->sold);
        $this->expectException(HttpException::class);
        $this->transition('approve');
    }

    public function test_failed_posting_rolls_back_plot_and_preserves_submitted_draft(): void
    {
        $this->reserve();
        $this->transition('submit');
        try {
            $this->transition('approve',null,function(){DB::table('plots')->where('id',1)->update(['sold'=>1]); throw new \RuntimeException('Posting failure');});
            self::fail('Expected failure');
        } catch (\RuntimeException $e) {
            self::assertSame('Posting failure',$e->getMessage());
        }
        self::assertSame('submitted',Booking::lifecycleQuery()->findOrFail(1)->lifecycle_status);
        self::assertNull(Booking::lifecycleQuery()->findOrFail(1)->final_booking_number);
        self::assertSame(1,HoldPlot::count());
        self::assertFalse((bool)Plot::findOrFail(1)->sold);
        self::assertSame(2,DB::table('booking_edit_audits')->count());
    }

    public function test_draft_cannot_be_approved_without_submission(): void
    {
        $this->reserve();
        $this->expectException(HttpException::class);
        $this->transition('approve');
    }

    public function test_second_booking_cannot_take_existing_plot_hold(): void
    {
        $this->reserve();
        DB::table('bookings')->insert(['id'=>2,'project_id'=>5,'plot_id'=>1,'plot_type'=>1,'plot_size'=>5,'total_price'=>500000]);
        try {
            DB::transaction(fn()=>app(DraftLifecycle::class)->reserve(Booking::lifecycleQuery()->findOrFail(2),Plot::query()->lockForUpdate()->findOrFail(1),8));
            self::fail('Duplicate reservation must be rejected.');
        } catch (HttpException $e) {
            self::assertSame(409,$e->getStatusCode());
        }
        self::assertNull(Booking::lifecycleQuery()->findOrFail(2)->lifecycle_status);
        self::assertSame(1,HoldPlot::count());
        self::assertSame(1,(int)HoldPlot::firstOrFail()->booking_id);
        self::assertSame(1,DB::table('booking_edit_audits')->count());
    }

    public function test_foreign_project_booking_cannot_reserve_plot(): void
    {
        DB::table('bookings')->where('id',1)->update(['project_id'=>9]);
        try {
            $this->reserve();
            self::fail('Foreign project reservation must be rejected.');
        } catch (HttpException $e) {
            self::assertSame(409,$e->getStatusCode());
        }
        self::assertSame(0,HoldPlot::count());
        self::assertSame(0,DB::table('booking_edit_audits')->count());
        self::assertNull(Booking::lifecycleQuery()->findOrFail(1)->lifecycle_status);
    }

    public function test_stale_approval_cannot_post_after_return_and_cancel(): void
    {
        $this->reserve();
        $this->transition('submit');
        $this->transition('return','Correction');
        $this->transition('cancel','Withdrawn');
        try {
            $this->transition('approve',null,static function(){self::fail('Stale approval reached posting.');});
            self::fail('Stale approval must be rejected.');
        } catch (HttpException $e) {
            self::assertSame(409,$e->getStatusCode());
        }
        self::assertSame('cancelled',Booking::lifecycleQuery()->findOrFail(1)->lifecycle_status);
        self::assertSame(0,HoldPlot::count());
        self::assertFalse((bool)Plot::findOrFail(1)->sold);
        self::assertSame(4,DB::table('booking_edit_audits')->count());
    }

    public function test_pending_instrument_reservation_is_project_scoped_and_release_rolls_back(): void
    {
        $this->reserve();
        $record=['booking_id'=>1,'project_id'=>5,'user_id'=>7,'operation'=>'draft_bank_link',
            'old_values'=>null,'new_values'=>['method'=>'online','instrument_id'=>9,'status'=>'pending'],
            'old_total'=>'500000.00','new_total'=>'500000.00','delta'=>'0.00'];
        $record['old_values']=[];
        \App\Models\BookingEditAudit::create($record);
        \App\Services\Booking\PendingDraftInstrument::assertAvailable(5,'online',9,1);
        \App\Services\Booking\PendingDraftInstrument::assertAvailable(6,'online',9);
        try {
            \App\Services\Booking\PendingDraftInstrument::assertAvailable(5,'online',9,2);
            self::fail('Foreign draft must not consume reservation.');
        } catch (\DomainException $e) {
            self::assertSame('Bank instrument is reserved for a draft booking.',$e->getMessage());
        }
        try {
            DB::transaction(function()use($record){
                \App\Models\BookingEditAudit::create(array_replace($record,['operation'=>'draft_bank_release']));
                self::assertSame([],\App\Services\Booking\PendingDraftInstrument::open(5));
                throw new \RuntimeException('Simulated posting failure');
            });
        } catch (\RuntimeException $e) {
            self::assertSame('Simulated posting failure',$e->getMessage());
        }
        self::assertSame(1,\App\Services\Booking\PendingDraftInstrument::open(5)['online:9']['booking_id']);
        self::assertSame([],\App\Services\Booking\PendingDraftInstrument::open(6));
    }

    public function test_review_version_rejects_returned_and_resubmitted_draft(): void
    {
        $this->reserve();
        $this->transition('submit');
        $version=DraftLifecycle::editVersion(Booking::lifecycleQuery()->findOrFail(1));
        $this->transition('return','Revise terms');
        $this->transition('submit');
        try {
            DB::transaction(function()use($version){
                $booking=Booking::lifecycleQuery()->lockForUpdate()->findOrFail(1);
                DraftLifecycle::assertReviewVersion($booking,$version);
                self::fail('Stale review accepted.');
            });
            self::fail('Expected conflict.');
        } catch(HttpException $e){self::assertSame(409,$e->getStatusCode());}
        $booking=Booking::lifecycleQuery()->findOrFail(1);
        self::assertSame('submitted',$booking->lifecycle_status);
        self::assertNull($booking->final_booking_number);
        self::assertSame(1,HoldPlot::count());
        DraftLifecycle::assertReviewVersion($booking,DraftLifecycle::editVersion($booking));
    }
}
