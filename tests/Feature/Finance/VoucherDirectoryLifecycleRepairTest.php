<?php

namespace Tests\Feature\Finance;

use App\Http\Controllers\Finance\OnlineIntakeController;
use App\Models\DraftLedger;
use App\Models\User;
use App\Services\Finance\ProjectVoucherDisplay;
use App\Services\Finance\VoucherAvailability;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class VoucherDirectoryLifecycleRepairTest extends TestCase
{
    public function test_inactive_unposted_draft_visible_but_archived_or_inactive_non_draft_not_visible(): void
    {
        Schema::create('draft_ledgers',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('project_id');$t->boolean('is_active');$t->string('status');$t->softDeletes();
        });
        DB::table('draft_ledgers')->insert([
            ['id'=>1,'project_id'=>1,'is_active'=>0,'status'=>'draft','deleted_at'=>null],
            ['id'=>2,'project_id'=>1,'is_active'=>1,'status'=>'draft','deleted_at'=>null],
            ['id'=>3,'project_id'=>1,'is_active'=>0,'status'=>'draft','deleted_at'=>now()],
            ['id'=>4,'project_id'=>1,'is_active'=>0,'status'=>'posted','deleted_at'=>null],
            ['id'=>5,'project_id'=>2,'is_active'=>0,'status'=>'draft','deleted_at'=>null],
        ]);
        self::assertSame([1,2],DraftLedger::query()->where('project_id',1)->visibleDrafts()->orderBy('id')->pluck('id')->all());
    }

    public function test_online_pending_rejection_is_terminal_and_preserves_evidence(): void
    {
        Schema::create('projects',fn(Blueprint $t)=>$t->id());
        DB::table('projects')->insert(['id'=>1]);
        Schema::create('finance_online_intakes',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('project_id');$t->string('status');$t->decimal('amount',15,2);$t->string('type');$t->timestamps();
        });
        Schema::create('finance_online_confirmation_events',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('project_id');$t->unsignedBigInteger('online_intake_id');$t->string('from_status');
            $t->string('to_status');$t->date('verification_date');$t->string('statement_reference');$t->text('remarks');
            $t->decimal('original_amount',15,2);$t->string('transaction_type');$t->unsignedBigInteger('actor_id');$t->timestamp('confirmed_at');$t->timestamps();
            $t->unique(['project_id','online_intake_id']);
        });
        DB::table('finance_online_intakes')->insert(['id'=>7,'project_id'=>1,'status'=>'pending','amount'=>'123.45','type'=>'receipt']);
        $actor=new class extends User {
            public function can($abilities,$arguments=[]):bool{return $abilities==='finance online reject';}
        };
        $actor->forceFill(['id'=>42]);
        $request=Request::create('/admin/finance/online-transactions/7/reject','POST',['reason'=>'Payment not verified'],['selected_action'=>'1']);
        $this->app->instance('request',$request);$request->setUserResolver(fn()=>$actor);
        $response=app(OnlineIntakeController::class)->reject($request,7);
        self::assertSame(200,$response->getStatusCode());
        $this->assertDatabaseHas('finance_online_intakes',['id'=>7,'status'=>'rejected','amount'=>123.45]);
        $this->assertDatabaseHas('finance_online_confirmation_events',['online_intake_id'=>7,'from_status'=>'pending','to_status'=>'rejected','remarks'=>'Payment not verified','actor_id'=>42]);
        try { app(OnlineIntakeController::class)->reject($request,7);self::fail('Rejection replay succeeded'); }
        catch(ValidationException $e){self::assertArrayHasKey('status',$e->errors());}
        self::assertSame(1,DB::table('finance_online_confirmation_events')->count());
    }

    public function test_voucher_labels_agree():void
    {
        foreach(['CR'=>'Credit Voucher','CCR'=>'Cash Receive Voucher','CDR'=>'Cash Payment Voucher'] as $series=>$label){
            self::assertSame($label,ProjectVoucherDisplay::label($series));
            self::assertSame($label,VoucherAvailability::FAMILIES[$series]);
        }
    }
}
