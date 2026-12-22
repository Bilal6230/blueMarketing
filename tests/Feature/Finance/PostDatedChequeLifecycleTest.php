<?php

namespace Tests\Feature\Finance;

use App\Http\Controllers\Finance\ChequeIntakeController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class PostDatedChequeLifecycleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('sqlite', DB::getDefaultConnection());
        self::assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('projects', fn (Blueprint $t) => $t->id());
        Schema::create('finance_cheque_intakes', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('project_id'); $t->string('direction'); $t->string('status');
            $t->date('cheque_date'); $t->date('received_date'); $t->decimal('amount', 18, 2);
            $t->string('bank_name'); $t->string('branch')->nullable(); $t->timestamps();
        });
        Schema::create('finance_cheque_intake_actions', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('cheque_intake_id');
            $t->string('action'); $t->string('from_status'); $t->string('to_status'); $t->date('action_date');
            $t->unsignedBigInteger('bank_account_id')->nullable(); $t->string('bank_name');
            foreach (['branch','collector_name','collector_cnic','remarks','bank_statement_reference','reason','memo_path'] as $field) $t->string($field)->nullable();
            $t->decimal('original_amount',18,2); $t->unsignedBigInteger('actor_id');
            $t->timestamp('verification_confirmed_at')->nullable(); $t->timestamp('created_at')->nullable();
        });
        DB::table('projects')->insert(['id'=>1]);
        DB::table('finance_cheque_intakes')->insert([
            'id'=>1,'project_id'=>1,'direction'=>'out','status'=>'issued',
            'cheque_date'=>'2026-12-28','received_date'=>'2026-12-21','amount'=>'1000.00','bank_name'=>'Bank',
        ]);
    }

    private function invoke(string $method, array $payload)
    {
        $actor = new class extends User {
            public function can($abilities, $arguments = []): bool { return $abilities === 'finance cheque clear'; }
        };
        $actor->forceFill(['id'=>7]);
        $request = Request::create('/admin/finance/cheques/1', 'POST', $payload, ['selected_action'=>'1']);
        $this->app->instance('request', $request);
        $request->setUserResolver(fn () => $actor);
        return app(ChequeIntakeController::class)->{$method}($request, 1);
    }

    private function expectDateValidation(string $method, array $payload): void
    {
        try {
            $this->invoke($method, $payload);
            $this->fail('Premature or future-dated cheque processing succeeded.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('action_date', $e->errors());
        }
    }

    public function test_post_dated_cheque_cannot_enter_clearing_or_be_cleared_early(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-21 12:00:00'));
        foreach (['2026-12-21','2026-12-28'] as $date) {
            $this->expectDateValidation('act',['action'=>'clearing','action_date'=>$date]);
        }
        $this->assertDatabaseHas('finance_cheque_intakes',['id'=>1,'status'=>'issued']);
        $this->assertDatabaseCount('finance_cheque_intake_actions',0);

        // Model an old source prematurely sent to clearing by earlier code.
        DB::table('finance_cheque_intakes')->where('id',1)->update(['status'=>'pending_clearing']);
        DB::table('finance_cheque_intake_actions')->insert([
            'project_id'=>1,'cheque_intake_id'=>1,'action'=>'clearing','from_status'=>'issued',
            'to_status'=>'pending_clearing','action_date'=>'2026-12-21','bank_name'=>'Bank','original_amount'=>'1000.00','actor_id'=>7,
        ]);
        $final=['decision'=>'cleared','bank_statement_verified'=>'1','bank_statement_reference'=>'Verified'];
        foreach (['2026-12-21','2026-12-28'] as $date) {
            $this->expectDateValidation('finalize',$final+['action_date'=>$date]);
        }
        $this->assertDatabaseHas('finance_cheque_intakes',['id'=>1,'status'=>'pending_clearing']);
        $this->assertDatabaseCount('finance_cheque_intake_actions',1);

        $this->travelTo(\Carbon\Carbon::parse('2026-12-28 12:00:00'));
        $this->assertSame(200,$this->invoke('finalize',$final+['action_date'=>'2026-12-28'])->getStatusCode());
        $this->assertDatabaseHas('finance_cheque_intakes',['id'=>1,'status'=>'cleared']);
        $this->assertDatabaseCount('finance_cheque_intake_actions',2);
    }

    public function test_mature_cheque_can_be_submitted_and_outgoing_message_is_correct(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-28 12:00:00'));
        $response=$this->invoke('act',['action'=>'clearing','action_date'=>'2026-12-28']);
        $this->assertSame(200,$response->getStatusCode());
        $this->assertStringContainsString('No bank payment voucher was posted',$response->getData(true)['message']);
        $this->assertDatabaseHas('finance_cheque_intakes',['id'=>1,'status'=>'pending_clearing']);
        $this->assertDatabaseCount('finance_cheque_intake_actions',1);
    }
}
