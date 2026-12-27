<?php

namespace Tests\Feature\Finance;

use App\Models\{User, Permission};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema, Gate};
use Tests\TestCase;

class OriginalVoucherWorkflowHttpTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withCredentials();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::dropAllTables();
        DB::statement('PRAGMA foreign_keys = ON');
        Schema::create('users', function (Blueprint $t): void {
            $t->id(); $t->integer('project_id'); $t->integer('status_id'); $t->timestamps();
        });
        Schema::create('projects', function (Blueprint $t): void { $t->id(); $t->integer('is_active'); $t->json('financial_account_mappings')->nullable(); });
        foreach (['stock_entries', 'stock_bills', 'booking_vouchers', 'labour_ledgers'] as $name) {
            Schema::create($name, fn (Blueprint $t) => $t->id());
        }
        foreach (['roles', 'permissions'] as $name) {
            Schema::create($name, function (Blueprint $t): void { $t->id(); $t->string('name'); $t->string('guard_name'); $t->timestamps(); });
        }
        foreach (['model_has_permissions' => 'permission_id', 'model_has_roles' => 'role_id'] as $name => $key) {
            Schema::create($name, function (Blueprint $t) use ($key): void { $t->unsignedBigInteger($key); $t->string('model_type'); $t->unsignedBigInteger('model_id'); $t->softDeletes(); });
        }
        Schema::create('role_has_permissions', function (Blueprint $t): void { $t->unsignedBigInteger('role_id'); $t->unsignedBigInteger('permission_id'); $t->softDeletes(); });
        Schema::create('head_accountings', function (Blueprint $t): void { $t->id(); $t->string('name'); $t->integer('acct_type'); $t->integer('is_active')->default(1); });
        Schema::create('subhead_accountings', function (Blueprint $t): void { $t->id(); $t->string('name'); $t->integer('is_active')->default(1); });
        Schema::create('project_head_subheads', function (Blueprint $t): void { $t->id(); $t->integer('project_id'); $t->integer('head_accounting_id'); $t->integer('subhead_accounting_id')->nullable(); $t->unsignedBigInteger('customer_id')->nullable(); $t->unsignedBigInteger('plot_id')->nullable(); $t->timestamps(); });
        Schema::create('ledgers', function (Blueprint $t): void {
            $t->id(); $t->string('type'); $t->integer('voucher_number')->nullable(); $t->integer('project_head_subheads_id'); $t->integer('customer_ledger_id')->nullable();
            $t->integer('type_id')->nullable();
        });
        Schema::create('journal_vouchers', function (Blueprint $t): void {
            $t->id(); $t->integer('project_id'); $t->string('type'); $t->integer('voucher_number');
            $t->date('date'); $t->string('reference')->nullable(); $t->text('description')->nullable();
            $t->decimal('total_debit', 15, 2); $t->decimal('total_credit', 15, 2);
            $t->unsignedBigInteger('created_by')->nullable(); $t->timestamps(); $t->softDeletes();
        });
        foreach (['journal_voucher_details' => 'journal_voucher_id', 'commision_voucher_details' => 'commision_voucher_id'] as $name => $fk) {
            Schema::create($name, function (Blueprint $t) use ($fk): void {
                $t->id(); $t->unsignedBigInteger($fk); $t->unsignedBigInteger('account_id');
                $t->decimal('debit', 15, 2); $t->decimal('credit', 15, 2); $t->text('description')->nullable();
                $t->unsignedBigInteger('created_by')->nullable(); $t->timestamps(); $t->softDeletes();
            });
        }
        Schema::table('ledgers', function (Blueprint $t): void {
            $t->foreignId('journal_voucher_detail_id')->nullable()->constrained('journal_voucher_details')->restrictOnDelete();
            $t->foreignId('commision_voucher_detail_id')->nullable()->constrained('commision_voucher_details')->restrictOnDelete();
            $t->decimal('amount_in',15,2)->default(0); $t->decimal('amount_out',15,2)->default(0);
            $t->string('reference')->nullable(); $t->text('detail')->nullable(); $t->date('date')->nullable();
            $t->string('status')->nullable(); $t->boolean('is_active')->default(true);
            $t->unsignedBigInteger('create_by')->nullable(); $t->unsignedBigInteger('update_by')->nullable(); $t->timestamps();
        });
        Schema::create('commision_vouchers', function (Blueprint $t): void {
            $t->id(); $t->integer('project_id'); $t->string('voucher_number'); $t->date('date'); $t->string('status');
            $t->string('reference')->nullable(); $t->text('description')->nullable(); $t->integer('created_by')->nullable();
            $t->decimal('total_debit', 15, 2); $t->decimal('total_credit', 15, 2); $t->timestamps(); $t->softDeletes();
        });
        Schema::create('customer_ledger', function (Blueprint $t): void {
            $t->id(); $t->integer('project_id'); $t->string('transaction_type'); $t->integer('type_id'); $t->date('date');
            $t->decimal('amount_in', 15, 2); $t->decimal('amount_out', 15, 2); $t->integer('is_approve'); $t->integer('is_active'); $t->timestamps();
        });
        (require base_path('database/finance_legacy_migrations/2026_10_30_000100_create_finance_finance_posting_core.php'))->up();
        (require base_path('database/finance_legacy_migrations/2026_10_31_000110_create_finance_commission_detail_links.php'))->up();
        (require base_path('database/old_migration/2026_10_27_000001_create_financial_source_identity_tables.php'))->up();
        $this->assertSame('typed',app(\App\Services\Finance\FinancePostingSchemaGate::class)->mode());
        DB::table('projects')->insert([['id' => 1, 'is_active' => 1], ['id' => 2, 'is_active' => 1]]);
        DB::table('head_accountings')->insert([['id' => 10, 'name' => 'Cash', 'acct_type' => 1], ['id' => 20, 'name' => 'Party', 'acct_type' => 2]]);
        DB::table('subhead_accountings')->insert([['id' => 100, 'name' => 'Cash account'], ['id' => 200, 'name' => 'Party account']]);
        DB::table('users')->insert(['id' => 1, 'project_id' => 1, 'status_id' => 1]);
        DB::table('project_head_subheads')->insert([
            ['id' => 101, 'project_id' => 1, 'head_accounting_id' => 10],
            ['id' => 102, 'project_id' => 1, 'head_accounting_id' => 20],
            ['id' => 201, 'project_id' => 2, 'head_accounting_id' => 10],
        ]);
        DB::table('project_head_subheads')->where('id', 101)->update(['subhead_accounting_id' => 100]);
        DB::table('project_head_subheads')->where('id', 102)->update(['subhead_accounting_id' => 200]);
        DB::table('project_head_subheads')->where('id', 201)->update(['subhead_accounting_id' => 100]);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        DB::table('projects')->where('id',1)->update(['financial_account_mappings'=>json_encode([
            'extra_charge.receivable'=>102,'extra_charge.income'=>101,'extra_charge.cash'=>101,'extra_charge.bank'=>101,'labour.payable'=>102,'stock.inventory'=>101,'booking.receivable'=>102,'booking.sales'=>101,
        ])]);
        $user = User::findOrFail(1);
        foreach (['create jv', 'can approve', 'finance jv create', 'create labour', 'stock entries create', 'finance cv create', 'finance cv approve', 'finance cr approve', 'finance dr approve', 'finance ppr approve', 'finance ppr reject', 'finance extra-charge approve', 'finance ecp approve'] as $name) {
            $user->givePermissionTo(Permission::create(['name' => $name, 'guard_name' => 'web']));
        }
        $this->actingAs($user);
        config(['finance.v2_pilot_api_enabled' => true, 'finance.v2_pilot_write_enabled' => true]);
        Gate::define('finance-post', fn ($user) => true);
    }

    public function test_retest_cv_row_approves_saved_draft_with_granular_permission_and_posts_once(): void
    {
        $user=User::findOrFail(1);
        $user->givePermissionTo(Permission::findOrCreate('finance cv view','web'));
        $user->revokePermissionTo('can approve');
        $this->actingAs($user);
        $payload=$this->journal();$payload['voucher_number']='CV-0000001';
        $id=$this->withCookie('selected_action','1')->postJson(route('commision.voucher.store',[],false),$payload)->assertCreated()->json('voucher_id');
        $directory=route('commision.voucher.index',[],false);
        $row=$this->withHeader('X-Requested-With','XMLHttpRequest')->getJson($directory)->assertOk()->json('data.0');
        self::assertSame('Draft',$row['approval_status']);
        self::assertStringContainsString('cv-approve-draft',$row['actions']);
        $key=['request_key'=>'finance-cv-retest-approval-01'];
        $this->postJson(route('commision.voucher.approve',[$id],false),$key)->assertOk();
        $this->assertDatabaseHas('commision_vouchers',['id'=>$id,'status'=>'approved']);
        $this->assertDatabaseCount('finance_posting_batches',1);
        $this->postJson(route('commision.voucher.approve',[$id],false),$key)->assertOk();
        $this->assertDatabaseCount('finance_posting_batches',1);
        $row=$this->getJson($directory)->assertOk()->json('data.0');
        self::assertStringNotContainsString('cv-approve-draft',$row['actions']);
    }

    public function test_retest_online_receiving_bank_identity_is_project_scoped_and_preserves_party_mapping(): void
    {
        $this->workflowSchema();
        // Distinct bank profile from the customer's head/child account.
        DB::table('project_bank_accounts')->insert([
            'id'=>2,'project_id'=>2,'account_mapping_id'=>201,'bank_name'=>'Test Bank','account_title'=>'Other project','is_active'=>1,
        ]);
        Schema::create('finance_online_intakes',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('project_id');$t->string('reference');$t->string('reference_key');
            $t->date('transaction_date');$t->decimal('amount',18,2);$t->string('type');
            foreach(['sending_bank','sending_account','receiving_bank','receiving_account','sender_name','receiver_name','purpose'] as $col)$t->string($col);
            $t->unsignedBigInteger('account_mapping_id');$t->string('proof_path')->nullable();$t->string('status');$t->unsignedBigInteger('created_by');$t->timestamps();
        });
        $user=User::findOrFail(1);$user->givePermissionTo(Permission::findOrCreate('finance online create','web'));
        $this->actingAs($user);
        $data=['reference'=>'RETEST-ONLINE-1','transaction_date'=>'2026-12-26','amount'=>'500.00','type'=>'receipt',
            'sending_bank'=>'Other Bank','sending_account'=>'Customer account','sender_name'=>'Customer',
            'receiving_bank'=>'Wrong free text','receiving_account'=>'Untrusted text','receiver_name'=>'Company',
            'head_accounting_id'=>20,'subhead_accounting_id'=>200,'purpose'=>'Test payment'];
        $url=route('finance.online.store',[],false);
        $this->withCookie('selected_action','1')->postJson($url,$data)->assertUnprocessable()->assertJsonValidationErrors('receiving_bank_profile_id');
        $this->postJson($url,$data+['receiving_bank_profile_id'=>2])->assertUnprocessable()->assertJsonValidationErrors('receiving_bank_profile_id');
        $id=$this->postJson($url,$data+['receiving_bank_profile_id'=>1])->assertCreated()->json('data.id');
        $row=DB::table('finance_online_intakes')->find($id);
        self::assertSame('Test Bank',$row->receiving_bank);
        self::assertSame(102,(int)$row->account_mapping_id);
        self::assertSame([1,101],\App\Services\Finance\OnlineReceivingBank::identity($row->receiving_account));
        self::assertSame(101,(int)app(\App\Services\Finance\PprBankProfile::class)->resolve(1,'online',$id)->account_mapping_id);
        DB::table('project_bank_accounts')->where('id',1)->update(['is_active'=>0]);
        $this->expectException(\DomainException::class);
        app(\App\Services\Finance\PprBankProfile::class)->resolve(1,'online',$id);
    }

    public function test_retest_ppr_workspace_uses_only_active_configured_bank_and_cash_accounts(): void
    {
        $this->workflowSchema();
        DB::table('head_accountings')->insert(['id'=>30,'name'=>'Bank Charges & Non-Recoverable Taxes','acct_type'=>6]);
        DB::table('subhead_accountings')->insert(['id'=>300,'name'=>'Bank Charges']);
        DB::table('project_head_subheads')->insert(['id'=>103,'project_id'=>1,'head_accounting_id'=>30,'subhead_accounting_id'=>300]);
        $user=User::findOrFail(1);$user->givePermissionTo(Permission::findOrCreate('finance plot-receipt view','web'));$this->actingAs($user);
        $request=\Illuminate\Http\Request::create('/admin/finance/voucher/plot-receipt','GET');
        $request->cookies->set('selected_action','1');$this->app->instance('request',$request);
        Gate::define('finance-read',fn()=>true);
        $view=app(\App\Http\Controllers\Finance\VoucherController::class)->plotReceiptWorkspace();
        self::assertSame([101],$view->getData()['accounts']->pluck('id')->all());
        self::assertSame([101],$view->getData()['activeCashCounterIds']);
        self::assertSame([101],$view->getData()['activeBankCounterIds']);
    }

    private function journal(): array
    {
        return ['idempotency_key' => 'ORIGINAL-JV-CREATE-0001', 'voucher_number' => 'JV-1',
            'date' => '2026-10-31', 'description' => 'Original browser JV', 'reference' => 'REF',
            'accounts' => [10, 20], 'sub_accounts' => [101, 102], 'debit' => ['30.00', '0'], 'credit' => ['0', '30.00']];
    }

    private function workflowSchema(): void
    {
        Schema::create('labour_attendances', fn (Blueprint $t) => $t->id());
        Schema::create('bookings', fn (Blueprint $t) => $t->id());
        Schema::create('charge_types', function (Blueprint $t) {$t->id();$t->json('project_ids')->nullable();});
        Schema::table('customer_ledger', function (Blueprint $t): void {
            $t->string('reference')->nullable(); $t->text('description')->nullable(); $t->string('cheque_purpose')->nullable();
            $t->integer('customer_id')->nullable(); $t->integer('plot_id')->nullable();
            $t->integer('payment_type')->nullable()->default(1); $t->string('t_number')->nullable(); $t->integer('bank_id')->nullable();
            $t->unsignedBigInteger('custom_payment_method_id')->nullable();
            $t->date('passing_date')->nullable(); $t->integer('passing_status')->nullable();
            $t->dateTime('bank_post_at')->nullable(); $t->text('note')->nullable(); $t->json('check_history')->nullable();
        });
        Schema::create('project_custom_payment_methods', function (Blueprint $t): void {
            $t->id(); $t->integer('project_id'); $t->string('name'); $t->unsignedTinyInteger('base_method_code'); $t->integer('is_active')->default(1);
        });
        Schema::create('project_voucher_display_settings', function (Blueprint $t): void {
            $t->id(); $t->integer('project_id'); $t->string('series'); $t->string('prefix');
        });
        Schema::create('project_voucher_fiscal_sequences', function (Blueprint $t): void {
            $t->id(); $t->integer('project_id'); $t->string('series'); $t->integer('financial_year'); $t->integer('last_number'); $t->timestamps();
        });
        Schema::create('project_voucher_display_numbers', function (Blueprint $t): void {
            $t->id(); $t->integer('project_id'); $t->string('source_kind'); $t->integer('source_id');
            $t->string('series'); $t->integer('financial_year'); $t->string('display_number'); $t->timestamp('created_at');
        });
        Schema::create('project_bank_accounts', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('account_mapping_id');
            $t->string('bank_name'); $t->string('account_title'); $t->boolean('is_active')->default(true);
            $t->unique(['id', 'project_id']);
        });
        (require base_path('database/workflow_migrations/2026_10_31_000010_create_original_workflow_custody.php'))->up();
        (require base_path('database/old_migration/2026_11_05_000004_add_bank_account_to_settlement_events.php'))->up();
        (require base_path('database/finance_legacy_migrations/2026_11_05_000200_create_finance_bank_transfer_sources.php'))->up();
        Schema::create('project_cash_accounts', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('account_mapping_id'); $t->boolean('is_active')->default(true);
        });
        DB::table('project_cash_accounts')->insert(['project_id'=>1,'account_mapping_id'=>101,'is_active'=>1]);
        DB::table('project_bank_accounts')->insert(['id' => 1, 'project_id' => 1, 'account_mapping_id' => 101,
            'bank_name' => 'Test Bank', 'account_title' => 'Project account', 'is_active' => 1]);
        $user = User::findOrFail(1);
        foreach (['create voucher', 'pass cheque', 'finance cr create', 'finance cr view', 'finance cr print', 'finance dr create', 'finance ppr create', 'finance extra-charge create', 'finance ecp create', 'finance cheque clear', 'finance online confirm'] as $name) {
            $user->givePermissionTo(Permission::create(['name' => $name, 'guard_name' => 'web']));
        }
        $this->actingAs($user);
    }

    private function cashInput(int $paymentType = 1): array
    {
        $input = ['request_key' => 'ORIGINAL-CASH-CREATION-001', 'voucher' => 'CR-1', 'voucher_number' => 'CR-1',
            'date' => '2026-10-31', 'amount' => '30.00', 'detail' => 'Original cash source', 'payment_type' => $paymentType,
            'accounts_id' => 10, 'subaccounts_id' => 100, 'acct_type' => 1, 'counter_account_id' => 102, 'cheque_purpose' => 'Test payment'];
        if ($paymentType === 1) { $input['posting_lines'] = $this->approval()['posting_lines']; }
        else { $input += ['t_number' => 'CHEQUE-1', 'bank_id' => 1, 'passing_date' => '2026-11-01']; }
        return $input;
    }

    public function test_original_cash_creation_is_atomic_and_replays_the_same_typed_source(): void
    {
        $this->workflowSchema();
        $url = route('ledger.store', [], false); $input = $this->cashInput();
        $id = $this->withCookie('selected_action', '1')->postJson($url, $input)->assertOk()->json('customer_ledger_id');
        $this->assertNotNull($id);
        $before=DB::table('customer_ledger')->where('id',$id)->first();
        $legs=DB::table('ledgers')->where('customer_ledger_id',$id)->orderBy('id')->get()->toArray();
        $this->assertNotEmpty($legs);
        $this->withCookie('selected_action', '1')->postJson($url, $input)->assertStatus(409);
        $input['amount'] = '31.00';
        $this->withCookie('selected_action', '1')->postJson($url, $input)->assertStatus(409);
        $this->assertDatabaseCount('customer_ledger', 1);
        $this->assertEquals($before,DB::table('customer_ledger')->where('id',$id)->first());
        $this->assertEquals($legs,DB::table('ledgers')->where('customer_ledger_id',$id)->orderBy('id')->get()->toArray());
    }

    public function test_project_custom_payment_method_is_saved_with_its_existing_base_behavior(): void
    {
        $this->workflowSchema();
        DB::table('project_custom_payment_methods')->insert([
            'id' => 7, 'project_id' => 1, 'name' => 'Bank Transfer', 'base_method_code' => 2, 'is_active' => 1,
        ]);
        $input = $this->cashInput(2);
        $input['custom_payment_method_id'] = 7;
        $url = route('ledger.store', [], false);
        $response = $this->withCookie('selected_action', '1')->postJson($url, $input)
            ->assertOk()->assertJsonPath('voucher_display', 'CR-1');
        $id = $response->json('customer_ledger_id');
        $this->withCookie('selected_action', '1')->postJson($url, $input)
            ->assertStatus(409);
        $this->assertNotNull($id);
        $this->assertDatabaseCount('customer_ledger',1);
        $this->assertDatabaseHas('customer_ledger', [
            'id' => $id, 'project_id' => 1, 'payment_type' => 2, 'custom_payment_method_id' => 7,
            'passing_status' => 0,
        ]);
        $this->assertDatabaseHas('project_voucher_display_numbers', [
            'project_id' => 1, 'source_kind' => 'customer_ledger', 'source_id' => $id,
            'series' => 'CR', 'financial_year' => 2026, 'display_number' => 'CR-1',
        ]);
        // CR/DR/CCR/CDR retain the customer_ledger.type_id visible identity.
        // They must not consume an unrelated configurable fiscal sequence.
        $this->assertDatabaseMissing('project_voucher_fiscal_sequences', [
            'project_id' => 1, 'series' => 'CR', 'financial_year' => 2026,
        ]);
    }

    private function typedPendingBank(): int
    {
        $input=$this->cashInput(2);
        $result=(new \App\Services\Finance\OriginalCustomerWorkflow())->create(1,'CR',$input['request_key'],
            \App\Services\Finance\OriginalVoucherInput::source($input),[],1);
        $this->assertTrue($result['pending_bank']);
        return $result['source_id'];
    }

    private function typedSettle(int $id,array $payload): array
    {
        return (new \App\Services\Finance\OriginalBankWorkflow())->settle(1,$id,$payload['passing_status'],
            $payload['request_key'],$payload['bank_post_at']??'',$payload['note'],$payload['posting_lines']??[],1,$payload['bank_account_id']??null);
    }

    private function assertTypedSettlementConflict(int $id,array $payload): void
    {
        try {
            $this->typedSettle($id,$payload);
            $this->fail('Invalid bank settlement must be rejected');
        } catch (\DomainException $e) {
            $this->assertNotEmpty($e->getMessage());
        }
    }

    public function test_pending_bank_source_posts_only_on_clearance_date_and_replays_without_duplicate(): void
    {
        $this->workflowSchema();
        $id = $this->typedPendingBank();
        $this->assertDatabaseCount('finance_posting_batches', 0);
        $payload = ['request_key' => 'ORIGINAL-BANK-CLEARANCE-001', 'passing_status' => 1, 'bank_post_at' => '2026-11-02',
            'note' => 'Bank statement verified', 'bank_account_id' => 1, 'posting_lines' => $this->approval()['posting_lines']];
        $url = route('finance.voucher.pending_bank_payments.status', ['customerLedger' => $id], false);
        $this->assertSame('BANK_CLEARANCE_REQUIRED', (new \App\Services\Finance\SourceApprovalReadiness())->inspect(1, 'cash', $id)['reason_code']);
        foreach ([1, 2] as $_) { $this->typedSettle($id,$payload); }
        $this->assertTrue((new \App\Services\Finance\SourceApprovalReadiness())->inspect(1, 'cash', $id)['eligible']);
        $this->assertDatabaseHas('finance_posting_batches', ['effective_date' => '2026-11-02']);
        $bankLine = DB::table('finance_posting_lines')
            ->where('posting_batch_id', DB::table('finance_posting_batches')->value('id'))
            ->where('project_head_subhead_id', 101)->first();
        $this->assertSame('30.00', number_format((float) $bankLine->debit, 2, '.', ''));
        $this->assertSame('0.00', number_format((float) $bankLine->credit, 2, '.', ''));
        $this->assertDatabaseHas('finance_bank_settlement_events', ['bank_account_id' => 1, 'customer_ledger_id' => $id]);
        $this->assertDatabaseHas('finance_bank_transfer_sources', [
            'posting_batch_id' => DB::table('finance_posting_batches')->value('id'),
            'project_id' => 1, 'bank_account_id' => 1, 'linked_customer_ledger_id' => $id,
            'transfer_kind' => 'receipt', 'amount' => '30.00', 'narration' => 'Bank statement verified',
        ]);
        $this->assertDatabaseHas('customer_ledger', ['id' => $id, 'date' => '2026-10-31', 'passing_status' => 1]);
        $this->assertDatabaseCount('finance_posting_batches', 1);
        $payload['bank_post_at'] = '2026-11-03';
        $this->assertTypedSettlementConflict($id,$payload);
    }

    public function test_failed_clearance_keeps_source_pending_and_memo_never_posts_money(): void
    {
        $this->workflowSchema();
        $id = $this->typedPendingBank();
        $url = route('finance.voucher.pending_bank_payments.status', ['customerLedger' => $id], false);
        $payload = ['request_key' => 'ORIGINAL-BANK-FAILURE-001', 'passing_status' => 1, 'bank_post_at' => '2026-11-02',
            'note' => 'Bank statement verified', 'bank_account_id' => 1, 'posting_lines' => $this->approval()['posting_lines']];
        $payload['posting_lines'][1]['account_id'] = 201;
        $this->assertTypedSettlementConflict($id,$payload);
        $this->assertDatabaseHas('customer_ledger', ['id' => $id, 'passing_status' => 0, 'is_approve' => 0]);
        $this->typedSettle($id,[
            'request_key' => 'ORIGINAL-BANK-REJECTION-01', 'passing_status' => 2, 'note' => 'Cheque returned',
        ]);
        $this->assertDatabaseHas('customer_ledger', ['id' => $id, 'passing_status' => 2, 'is_active' => 1]);
        $this->assertDatabaseCount('finance_posting_batches', 0);
        $this->assertDatabaseCount('ledgers', 0);
    }

    public function test_bank_memo_can_later_pass_with_append_only_audit_and_old_retry_never_undoes_it(): void
    {
        $this->workflowSchema();
        $id = $this->typedPendingBank();
        $url = route('finance.voucher.pending_bank_payments.status', ['customerLedger' => $id], false);
        $memo = ['request_key' => 'BANK-MEMO-EVENT-0000001', 'passing_status' => 2, 'note' => 'Memo received'];
        $this->typedSettle($id,$memo);
        $this->typedSettle($id,[
            'request_key' => 'BANK-MEMO-PASS-00000001', 'passing_status' => 1, 'note' => 'Re-presented and cleared',
            'bank_post_at' => '2026-11-02', 'bank_account_id' => 1, 'posting_lines' => $this->approval()['posting_lines'],
        ]);
        $this->assertSame(1,$this->typedSettle($id,$memo)['current_status']);
        $this->assertDatabaseHas('customer_ledger', ['id' => $id, 'passing_status' => 1]);
        $this->assertDatabaseHas('finance_bank_settlement_events', ['from_status' => 0, 'to_status' => 2, 'note' => 'Memo received']);
        $this->assertDatabaseHas('finance_bank_settlement_events', ['from_status' => 2, 'to_status' => 1, 'note' => 'Re-presented and cleared']);
        $this->assertDatabaseCount('finance_bank_settlement_events', 2);
        $this->assertDatabaseCount('finance_posting_batches', 1);
    }

    public function test_original_cash_out_clearance_settles_existing_receipt_instead_of_creating_a_second_source(): void
    {
        $this->workflowSchema();
        Schema::table('booking_vouchers',fn(Blueprint $t)=>$t->unsignedBigInteger('customer_ledger_id')->nullable());
        $url = route('ledger.store', [], false);
        $id = $this->withCookie('selected_action', '1')->postJson($url, $this->cashInput(2))->assertOk()->json('customer_ledger_id');
        $input = $this->cashInput(2); $input['voucher'] = $input['voucher_number'] = 'CP-1';
        $input['selected_pending_payment_id'] = $id;
        $input['pending_status'] = 1; $input['passing_date'] = '2026-11-02';
        $this->withCookie('selected_action', '1')->postJson($url, $input)->assertOk()->assertJsonPath('flow_type','pending_payment_status_updated');
        $this->assertDatabaseCount('customer_ledger', 1);
        $this->assertDatabaseHas('customer_ledger',['id'=>$id,'passing_status'=>1]);
        $this->assertDatabaseHas('ledgers',['customer_ledger_id'=>$id,'type'=>'DR','reference'=>'CASH_OUT_CLEARANCE#'.$id,'amount_out'=>30,'date'=>'2026-11-02']);
        $this->withCookie('selected_action', '1')->postJson($url, $input)->assertStatus(422);
        $this->assertSame(1,DB::table('ledgers')->where('reference','CASH_OUT_CLEARANCE#'.$id)->count());
    }

    public function test_pending_source_money_tampering_is_refused_before_clearance(): void
    {
        $this->workflowSchema();
        $id = $this->typedPendingBank();
        DB::table('customer_ledger')->where('id', $id)->update(['amount_in' => '99.00']);
        $this->assertTypedSettlementConflict($id,[
            'request_key' => 'TAMPERED-BANK-CLEARANCE-001', 'passing_status' => 1, 'bank_post_at' => '2026-11-02',
            'note' => 'Forged source value', 'bank_account_id' => 1, 'posting_lines' => $this->approval()['posting_lines'],
        ]);
        $this->assertDatabaseCount('finance_posting_batches', 0);
        $this->assertDatabaseHas('customer_ledger', ['id' => $id, 'passing_status' => 0]);
    }

    public function test_workflow_custody_migration_is_repeatable_and_unposted_source_cannot_be_physically_removed(): void
    {
        $this->workflowSchema();
        (require base_path('database/workflow_migrations/2026_10_31_000010_create_original_workflow_custody.php'))->up();
        $id = $this->typedPendingBank();
        $this->assertDatabaseCount('finance_posting_batches', 0);
        try {
            DB::table('customer_ledger')->where('id', $id)->delete();
            $this->fail('Unposted source custody FK must prevent physical deletion');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertDatabaseHas('customer_ledger', ['id' => $id]);
            $this->assertDatabaseHas('finance_original_customer_requests', ['customer_ledger_id' => $id]);
        }
    }

    private function payrollSchema(): void
    {
        $this->workflowSchema();
        Schema::create('labours', function (Blueprint $t): void { $t->id(); $t->integer('project_id'); $t->softDeletes(); });
        Schema::table('labour_ledgers', function (Blueprint $t): void {
            $t->integer('project_id'); $t->integer('labour_id'); $t->decimal('amount', 15, 2);
            $t->date('date'); $t->unsignedBigInteger('contractor_id')->nullable(); $t->text('details'); $t->timestamps();
            $t->foreignId('customer_ledger_id')->nullable()->constrained('customer_ledger')->restrictOnDelete(); $t->boolean('is_active')->default(true); $t->softDeletes();
        });
        DB::table('labours')->insert([['id' => 1, 'project_id' => 1], ['id' => 2, 'project_id' => 1], ['id' => 3, 'project_id' => 2]]);
    }

    private function payrollInput(): array
    {
        return ['request_key' => 'ORIGINAL-PAYROLL-PAYMENT-01', 'date' => '2026-10-31', 'week' => '2026-W44',
            'labours' => [['id' => 1, 'amount' => '10.00'], ['id' => 2, 'amount' => '20.00']],
            'posting_lines' => $this->approval()['posting_lines']];
    }

    private function typedPayroll(array $input): array
    {
        return (new \App\Services\Finance\OriginalPayrollWorkflow())->pay(1,$input['request_key'],$input['date'],
            $input['week'],$input['labours'],$input['posting_lines'],1);
    }

    public function test_typed_payroll_keeps_exact_member_fks_and_replays_once_with_balanced_legs(): void
    {
        $this->payrollSchema(); $url = route('labours.payment', [], false); $input = $this->payrollInput();
        $first=$this->typedPayroll($input);
        $this->assertFalse($first['replayed']);
        $second=$this->typedPayroll($input);
        $this->assertTrue($second['replayed']);
        $this->assertSame($first['source_id'],$second['source_id']);
        $this->assertDatabaseCount('labour_ledgers', 2);
        $this->assertDatabaseCount('finance_labour_payment_members', 2);
        $this->assertDatabaseCount('finance_posting_batches', 1);
        $this->assertDatabaseCount('customer_ledger', 1);
        $legs=DB::table('ledgers')->where('customer_ledger_id',$first['source_id'])->get();
        $this->assertCount(2,$legs);
        $this->assertEquals(30,$legs->sum('amount_in'));
        $this->assertEquals(30,$legs->sum('amount_out'));
        $input['labours'][0]['amount'] = '15.00'; $input['labours'][1]['amount'] = '15.00';
        try {
            $this->typedPayroll($input);
            $this->fail('Invalid payroll must not post');
        } catch (\DomainException $e) {
            $this->assertNotEmpty($e->getMessage());
        }
        $this->assertDatabaseCount('labour_ledgers', 2);
    }

    public function test_payroll_foreign_worker_and_late_failure_leave_no_partial_payment(): void
    {
        $this->payrollSchema(); $url = route('labours.payment', [], false); $input = $this->payrollInput();
        $input['labours'][0]['id'] = 3;
        try {
            $this->typedPayroll($input);
            $this->fail('Invalid payroll must not post');
        } catch (\DomainException $e) {
            $this->assertNotEmpty($e->getMessage());
        }
        $this->assertDatabaseCount('customer_ledger', 0);
        DB::unprepared("CREATE TRIGGER reject_member BEFORE INSERT ON finance_labour_payment_members BEGIN SELECT RAISE(ABORT, 'synthetic failure'); END");
        $this->withoutExceptionHandling();
        try {
            $this->typedPayroll($this->payrollInput());
            $this->fail('Membership insert must fail');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertDatabaseCount('customer_ledger', 0);
            $this->assertDatabaseCount('labour_ledgers', 0);
            $this->assertDatabaseCount('finance_original_customer_requests', 0);
            $this->assertDatabaseCount('finance_posting_batches', 0);
        }
    }

    private function reportSchema(): void
    {
        $this->workflowSchema();
        Schema::table('users', function (Blueprint $t): void { $t->string('name')->default('Synthetic operator'); });
        Schema::table('projects', function (Blueprint $t): void { $t->string('project')->default('Synthetic project'); });
        Schema::create('account_types', function (Blueprint $t): void { $t->id(); $t->string('name'); $t->integer('status')->default(1); });
        DB::table('account_types')->insert([['id' => 1, 'name' => 'Assets'], ['id' => 2, 'name' => 'Liabilities']]);
        DB::table('project_head_subheads')->where('id', 102)->update(['subhead_accounting_id' => 200]);
        $user = User::findOrFail(1);
        $user->givePermissionTo(Permission::create(['name' => 'master report', 'guard_name' => 'web']));
        $this->actingAs($user);
        Gate::define('finance-read', fn ($user) => true);
    }

    private function attendanceSchema(): void
    {
        $this->payrollSchema();
        Schema::create('sites', function (Blueprint $t): void { $t->id(); $t->integer('project_id'); $t->string('site_name'); $t->integer('subhead_accounting_id'); });
        DB::table('sites')->insert(['id' => 9, 'project_id' => 1, 'site_name' => 'Synthetic site', 'subhead_accounting_id' => 102]);
        Schema::table('labour_attendances', function (Blueprint $t): void {
            $t->integer('project_id'); $t->integer('site_id'); $t->integer('labour_id'); $t->date('date');
            $t->string('status'); $t->decimal('amount', 15, 2); $t->string('voucher_status')->default('pending');
        });
        DB::table('labour_attendances')->insert([
            ['id' => 1, 'project_id' => 1, 'site_id' => 9, 'labour_id' => 1, 'date' => '2026-10-30', 'status' => 'present', 'amount' => 10],
            ['id' => 2, 'project_id' => 1, 'site_id' => 9, 'labour_id' => 2, 'date' => '2026-10-31', 'status' => 'present', 'amount' => 20],
        ]);
    }

    private function attendanceInput(): array
    {
        return ['request_key' => 'ORIGINAL-ATTENDANCE-JV-001', 'date' => '2026-10-31', 'site_id' => 9,
            'start_date' => '2026-10-01', 'end_date' => '2026-10-31', 'attendance_ids' => '1,2',
            'amount' => '30.00', 'posting_lines' => $this->approval()['posting_lines']];
    }

    private function typedAttendance(array $input): int
    {
        return (new \App\Services\Finance\OriginalAttendanceWorkflow())->post(1,$input,
            array_map('intval',explode(',',$input['attendance_ids'])),1);
    }

    private function assertTypedAttendanceConflict(array $input): void
    {
        try {
            $this->typedAttendance($input);
            $this->fail('Conflicting attendance must not post');
        } catch (\DomainException $e) {
            $this->assertNotEmpty($e->getMessage());
        }
    }

    public function test_typed_attendance_jv_is_exactly_linked_and_replays_without_reusing_attendance(): void
    {
        $this->attendanceSchema(); $url = route('labours.create.voucher', [], false); $input = $this->attendanceInput();
        $id=$this->typedAttendance($input);
        $this->assertSame($id,$this->typedAttendance($input));
        $this->assertDatabaseCount('finance_labour_attendance_journals', 2);
        $this->assertDatabaseHas('finance_labour_attendance_journals', ['labour_attendance_id' => 1, 'journal_voucher_id' => $id]);
        $this->assertDatabaseHas('labour_attendances', ['id' => 2, 'voucher_status' => 'created']);
        $this->assertDatabaseCount('journal_vouchers', 1);
        $this->assertDatabaseCount('finance_posting_batches', 1);
        $legs=DB::table('ledgers')->where('type','JV')->where('type_id',$id)->get();
        $this->assertCount(2,$legs);
        $this->assertEquals(30,$legs->sum('amount_in'));
        $this->assertEquals(30,$legs->sum('amount_out'));
        $input['request_key'] = 'ORIGINAL-ATTENDANCE-OTHER-01';
        $this->assertTypedAttendanceConflict($input);
        $this->assertDatabaseCount('journal_vouchers', 1);
    }

    public function test_attendance_forged_total_and_legacy_claim_never_create_another_journal(): void
    {
        $this->attendanceSchema(); $url = route('labours.create.voucher', [], false); $input = $this->attendanceInput();
        $input['amount'] = '31.00';
        $this->assertTypedAttendanceConflict($input);
        $this->assertDatabaseCount('journal_vouchers', 0);
        DB::table('labour_attendances')->where('id', 1)->update(['voucher_status' => 'created']);
        $this->assertTypedAttendanceConflict($this->attendanceInput());
        $this->assertDatabaseCount('finance_labour_attendance_journals', 0);
        $this->assertDatabaseCount('finance_posting_batches', 0);
    }

    private function bookingDepositSchema(): void
    {
        $this->workflowSchema();
        Schema::create('leads', function (Blueprint $t): void { $t->id(); $t->integer('project_id'); });
        Schema::create('plots', function (Blueprint $t): void { $t->id(); $t->integer('project_id'); $t->softDeletes(); });
        Schema::table('bookings', function (Blueprint $t): void {
            $t->integer('project_id'); $t->integer('customer_id'); $t->integer('plot_id');
            $t->string('status'); $t->string('cancel_status'); $t->softDeletes();
        });
        Schema::table('booking_vouchers', function (Blueprint $t): void {
            foreach (['booking_id', 'project_id', 'customer_id', 'plot_id', 'customer_ledger_id', 'voucher_number', 'create_by', 'update_by'] as $name) { $t->integer($name); }
            $t->integer('ledger_id')->nullable(); $t->string('voucher_series'); $t->decimal('amount', 15, 2);
            $t->date('receipt_date'); $t->text('description'); $t->string('slip_reference');
            $t->integer('payment_type'); $t->integer('is_active'); $t->integer('is_approve');
            $t->integer('bank_id')->nullable(); $t->string('t_number')->nullable(); $t->date('passing_date')->nullable(); $t->timestamps();
        });
        DB::table('leads')->insert(['id' => 11, 'project_id' => 1]);
        DB::table('plots')->insert(['id' => 12, 'project_id' => 1]);
        DB::table('project_head_subheads')->insert(['id'=>103,'project_id'=>1,'head_accounting_id'=>20,'subhead_accounting_id'=>200,'customer_id'=>11,'plot_id'=>12]);
        DB::table('bookings')->insert(['id' => 13, 'project_id' => 1, 'customer_id' => 11, 'plot_id' => 12, 'status' => 'active', 'cancel_status' => '0']);
        DB::table('charge_types')->insert(['id' => 5,'project_ids'=>json_encode([1])]);
        DB::table('subhead_accountings')->insert(['id'=>300,'name'=>'Extra charge income']);
        DB::table('project_head_subheads')->insert(['id'=>104,'project_id'=>1,'head_accounting_id'=>20,'subhead_accounting_id'=>300]);
        $mappings=json_decode(DB::table('projects')->where('id',1)->value('financial_account_mappings'),true);
        $mappings['extra_charge.income']=104;
        DB::table('projects')->where('id',1)->update(['financial_account_mappings'=>json_encode($mappings)]);
        $user = User::findOrFail(1);
        $user->givePermissionTo(Permission::create(['name' => 'create plot', 'guard_name' => 'web']));
        $this->actingAs($user);
    }

    private function depositInput(string $action = 'deposit', string $amount = '30.00'): array
    {
        return ['request_key' => 'BOOKING-SOURCE-CREATE-'.$action, 'action' => $action, 'date' => '2026-10-31',
            'customer_id' => 11, 'plot_id' => 12, 'booking_id' => 13, 'counter_account_id' => 101, 'amount' => $amount, 'reference' => 'RECEIPT-'.$action,
            'detail' => 'Verified booking source', 'payment_type' => 1,
            'posting_lines' => [['account_id' => 101, 'debit' => $amount, 'credit' => '0'], ['account_id' => 102, 'debit' => '0', 'credit' => $amount]]];
    }

    public function test_original_booking_receipt_creation_has_one_source_and_one_receipt_on_retry(): void
    {
        $this->bookingDepositSchema(); $url = route('booking.customer.deposit', [], false); $input = $this->depositInput();
        $this->withCookie('selected_action', '1')->postJson($url, $input)->assertOk();
        $source = DB::table('customer_ledger')->where('transaction_type','PPR')->first();
        $this->assertNotNull($source);
        $voucher = DB::table('booking_vouchers')->where('customer_ledger_id',$source->id)->first();
        $this->assertNotNull($voucher);
        $this->assertSame(13,(int)$voucher->booking_id);
        $this->assertSame(0,(int)$voucher->is_approve);
        $legs = DB::table('ledgers')->where('customer_ledger_id',$source->id)->orderBy('id')->get();
        $this->assertCount(2,$legs);
        $this->assertEquals(30,$legs->sum('amount_in'));
        $this->assertEquals(30,$legs->sum('amount_out'));
        $this->assertTrue($legs->contains(fn($leg)=>(int)$leg->id===(int)$voucher->ledger_id && (int)$leg->project_head_subheads_id===103));
        $this->assertDatabaseHas('project_voucher_display_numbers', [
            'project_id' => 1, 'source_kind' => 'customer_ledger', 'source_id' => $source->id,
            'series' => 'PPR', 'financial_year' => 2026, 'display_number' => 'PPR-1',
        ]);
        $input['request_key'] = 'BOOKING-DUPLICATE-REFERENCE-01';
        $this->withCookie('selected_action', '1')->postJson($url, $input)->assertOk();
        $this->assertDatabaseCount('customer_ledger', 1);
        $this->assertDatabaseCount('booking_vouchers', 1);
        $this->assertDatabaseCount('project_voucher_display_numbers', 1);
        $this->assertDatabaseCount('finance_posting_batches', 0);
        $this->assertEquals($legs->toArray(),DB::table('ledgers')->orderBy('id')->get()->toArray());
        $input['amount']='31.00';
        $this->withCookie('selected_action', '1')->postJson($url, $input)->assertRedirect()->assertSessionHasErrors('msg');
        $this->assertDatabaseCount('customer_ledger', 1);
        $this->assertEquals($legs->toArray(),DB::table('ledgers')->orderBy('id')->get()->toArray());
    }

    public function test_booking_bank_receipt_rejects_unverified_instrument_without_posting(): void
    {
        $this->bookingDepositSchema(); $input = $this->depositInput(); $input['payment_type'] = 2;
        $input += ['t_number' => 'BOOKING-CHEQUE', 'bank_id' => 1, 'passing_date' => '2026-11-01']; unset($input['posting_lines']);
        $this->withCookie('selected_action', '1')->postJson(route('booking.customer.deposit', [], false), $input)
            ->assertRedirect()->assertSessionHasErrors('msg');
        $this->assertStringContainsString('PPR_VERIFIED_BANK_SOURCE_REQUIRED',session('errors')->first('msg'));
        $this->assertDatabaseCount('customer_ledger',0);
        $this->assertDatabaseCount('booking_vouchers',0);
        $this->assertDatabaseCount('ledgers',0);
        $this->assertDatabaseCount('finance_posting_batches',0);
    }

    public function test_extra_charge_and_payment_use_real_fks_and_prevent_overpayment(): void
    {
        $this->bookingDepositSchema(); $url = route('booking.customer.deposit', [], false);
        $charge = $this->depositInput('extra_charge'); $charge['payment_type'] = 0; $charge['charge_type_id'] = 5;
        $this->withCookie('selected_action', '1')->postJson($url, $charge)->assertOk();
        $source=\App\Models\CustomerLedger::where('transaction_type','EC')->firstOrFail();
        $this->assertSame(11,(int)$source->customer_id);
        $this->assertSame(12,(int)$source->plot_id);
        $payment = $this->depositInput('extra_charge_payment', '20.00'); $payment['extra_charge_id'] = $source->id;
        $this->withCookie('selected_action', '1')->postJson($url, $payment)->assertOk();
        $receipt=\App\Models\CustomerLedger::where('transaction_type','ECP')->firstOrFail();
        $this->assertStringStartsWith('EC_PAYMENT#'.$source->id.'#',$receipt->reference);
        $this->assertSame(1,(int)$receipt->project_id);
        $legs=DB::table('ledgers')->where('customer_ledger_id',$receipt->id)->orderBy('id')->get();
        $this->assertCount(2,$legs);
        $this->assertEquals(20,$legs->sum('amount_in'));
        $this->assertEquals(20,$legs->sum('amount_out'));
        $balance = (new \App\Services\Finance\ExtraChargeBankSettlement())->balances($source);
        $this->assertSame(1000, $balance['available_cents']); $this->assertSame(2000, $balance['paid_cents']);
        $this->withCookie('selected_action','1')->postJson($url,$payment)->assertRedirect()->assertSessionHasErrors('msg');
        $over=$payment; $over['amount']='15.00'; $over['reference']='OVERPAYMENT';
        $this->withCookie('selected_action','1')->postJson($url,$over)->assertRedirect()->assertSessionHasErrors('msg');
        $this->assertDatabaseCount('customer_ledger',2);
        $this->assertEquals($legs->all(),DB::table('ledgers')->where('customer_ledger_id',$receipt->id)->orderBy('id')->get()->all());
    }

    public function test_existing_extra_charge_form_identity_and_clearance_action_keep_pending_reservation(): void
    {
        $this->bookingDepositSchema(); $url = route('booking.customer.deposit', [], false);
        $charge = $this->depositInput('extra_charge'); $charge['payment_type'] = 0; $charge['charge_type_id'] = 5;
        $this->withCookie('selected_action', '1')->postJson($url, $charge)->assertOk();
        $source=\App\Models\CustomerLedger::where('transaction_type','EC')->firstOrFail();
        $payment = $this->depositInput('extra_charge_payment', '20.00');
        $payment['extra_charge_id'] = $source->id; $payment['payment_type'] = 2;
        $payment += ['t_number' => 'ECP-CHEQUE', 'bank_id' => 1, 'passing_date' => '2026-11-01']; unset($payment['posting_lines']);
        $this->withCookie('selected_action', '1')->postJson($url, $payment)->assertOk();
        $receipt=\App\Models\CustomerLedger::where('transaction_type','ECP')->firstOrFail();
        $this->assertSame(0,(int)$receipt->passing_status);
        $this->assertSame(0,DB::table('ledgers')->where('customer_ledger_id',$receipt->id)->count());
        $balance = (new \App\Services\Finance\ExtraChargeBankSettlement())->balances($source);
        $this->assertSame(2000, $balance['pending_cents']); $this->assertSame(1000, $balance['available_cents']);
        $clear=$payment; $clear['action']='extra_charge_clearance'; $clear['extra_charge_payment_id']=$receipt->id;
        $clear['passing_status']=1; $clear['bank_post_at']='2026-11-02';
        $this->withCookie('selected_action', '1')->postJson($url,$clear)->assertOk();
        $balance = (new \App\Services\Finance\ExtraChargeBankSettlement())->balances($source);
        $this->assertSame(2000, $balance['paid_cents']); $this->assertSame(0, $balance['pending_cents']);
        $legs=DB::table('ledgers')->where('customer_ledger_id',$receipt->id)->get();
        $this->assertCount(2,$legs);
        $this->assertEquals(20,$legs->sum('amount_in'));
        $this->assertEquals(20,$legs->sum('amount_out'));
    }

    public function test_posting_form_renders_accounts_and_retry_identity_only_when_writes_are_enabled(): void
    {
        $this->reportSchema();
        $accounts = \App\Models\ProjectHeadSubhead::with(['headAccounting', 'subheadAccounting'])->where('project_id', 1)->get();
        $html = view('admin.finance.voucher.typed_posting_fields', ['postingAccounts' => $accounts, 'includePostingDate' => true])->render();
        $this->assertStringNotContainsString('name="request_key"', $html);
        $this->assertStringNotContainsString('name="posting_lines[0][account_id]"', $html);
        $this->assertFalse(\App\Services\Finance\FinanceWorkflowAccess::selected());
        config(['finance.v2_pilot_write_enabled' => false]);
        $this->assertStringNotContainsString('data-original-posting-fields', view('admin.finance.voucher.typed_posting_fields')->render());
    }

    public function test_canonical_physical_schema_receipt_and_report_use_real_debit_credit(): void
    {
        $this->reportSchema();
        Schema::create('draft_ledgers',function(Blueprint $t){$t->id();$t->decimal('amount_in',15,2)->default(0);$t->decimal('amount_out',15,2)->default(0);});
        (require database_path('pending-migrations/2026_12_22_230000_rename_financial_direction_columns.php'))->up();
        $id=$this->withCookie('selected_action','1')->postJson(route('ledger.store',[],false),array_replace($this->cashInput(),['accounts_id'=>20,'subaccounts_id'=>200,'acct_type'=>2,'counter_account_id'=>101]))->assertOk()->json('customer_ledger_id');
        $this->assertDatabaseHas('customer_ledger',['id'=>$id,'debit'=>0,'credit'=>30]);
        // Receipt increases funding (debit) and credits the selected party.
        $this->assertDatabaseHas('ledgers',['customer_ledger_id'=>$id,'project_head_subheads_id'=>101,'debit'=>30,'credit'=>0]);
        $this->assertDatabaseHas('ledgers',['customer_ledger_id'=>$id,'project_head_subheads_id'=>102,'debit'=>0,'credit'=>30]);
        $rows=collect($this->withCookie('selected_action','1')->getJson(route('fetch-data-url',[],false).'?draw=1&length=100')
            ->assertOk()->assertJsonCount(2,'data')->json('data'));
        $this->assertEquals(30,$rows->sum('debit'));
        $this->assertEquals(30,$rows->sum('credit'));
        $this->assertArrayNotHasKey('amount_in',$rows->first());
        $this->assertArrayNotHasKey('amount_out',$rows->first());
    }

    public function test_normal_erp_ledger_and_group_reports_include_each_physical_leg_once(): void
    {
        $this->reportSchema();
        $id=$this->withCookie('selected_action','1')->postJson(route('ledger.store',[],false),$this->cashInput())->assertOk()->json('customer_ledger_id');
        $this->assertNotNull($id);
        $ids=DB::table('ledgers')->where('customer_ledger_id',$id)->pluck('id')->all();
        $other=DB::table('ledgers')->insertGetId(['type'=>'JV','voucher_number'=>999,'project_head_subheads_id'=>101,'date'=>'2026-10-31']);
        DB::table('ledgers')->insert(['type'=>'JV','voucher_number'=>998,'project_head_subheads_id'=>201,'date'=>'2026-10-31']);
        $response=$this->withCookie('selected_action','1')->getJson(route('fetch-data-url',[],false).'?draw=1&length=100')
            ->assertOk()->assertJsonPath('scope','normal_erp_unified')->assertJsonCount(3,'data');
        $rows=collect($response->json('data'));
        $this->assertEqualsCanonicalizing(array_merge($ids,[$other]),$rows->pluck('id')->all());
        $this->assertEquals(30,$rows->sum('debit'));
        $this->assertEquals(30,$rows->sum('credit'));
        foreach ([['fetch-data_by_party',[]],['fetch_data_by_head',['account_type'=>'account']]] as [$route,$input]) {
            $group=$this->withCookie('selected_action','1')->postJson(route($route,[],false),$input+['length'=>100])->assertOk()->assertJsonCount(2,'data');
            $this->assertEquals(30,collect($group->json('data'))->sum('total_debit'));
            $this->assertEquals(30,collect($group->json('data'))->sum('total_credit'));
        }
    }

    public function test_cash_list_counts_documents_once_and_print_uses_project_scoped_source_identity(): void
    {
        $this->reportSchema();
        Schema::create('pending_updates',function(Blueprint $t):void {
            $t->id(); $t->string('table_name'); $t->unsignedBigInteger('record_id'); $t->string('status');
            $t->text('old_values')->nullable(); $t->text('new_values')->nullable(); $t->unsignedBigInteger('submitted_by')->nullable(); $t->timestamps();
        });
        $input=$this->cashInput(); $input['detail']='<script>alert(1)</script>';
        $result=(new \App\Services\Finance\OriginalCustomerWorkflow())->create(1,'CR',$input['request_key'],
            \App\Services\Finance\OriginalVoucherInput::source($input),$input['posting_lines'],1);
        $id=$result['source_id'];
        $url=route('voucher.cash_in.data',[],false).'?series=CR&length=100';
        $response=$this->withCookie('selected_action','1')->getJson($url)->assertOk()
            ->assertJsonPath('recordsTotal',1)->assertJsonCount(1,'data')->assertJsonPath('data.0.voucher_number','CR-1');
        $this->assertContains($response->json('data.0.id'),DB::table('ledgers')->where('customer_ledger_id',$id)->pluck('id')->all());
        $print=route('finance.voucher.source.print',['customerLedger'=>$id],false);
        $this->withCookie('selected_action','1')->get($print)->assertOk()->assertSee('CR-1')->assertSee('<script>alert(1)</script>');
        $this->withCookie('selected_action','2')->getJson($print)->assertNotFound();
    }

    public function test_original_ledger_report_validates_range_and_refuses_missing_typed_source(): void
    {
        $this->reportSchema();
        $input=$this->cashInput();
        $result=(new \App\Services\Finance\OriginalCustomerWorkflow())->create(1,'CR',$input['request_key'],
            \App\Services\Finance\OriginalVoucherInput::source($input),$input['posting_lines'],1);
        $url=route('fetch-data-url',[],false);
        $this->withCookie('selected_action','1')->getJson($url.'?end_date=2026-10-30')->assertOk()->assertJsonCount(0,'data');
        $this->withCookie('selected_action','1')->getJson($url.'?start_date=2026-11-01&end_date=2026-10-01')->assertStatus(422);
        $this->withCookie('selected_action','1')->getJson($url)->assertOk()->assertJsonCount(2,'data');
        DB::table('finance_posting_cash_sources')->where('posting_batch_id',$result['posting_batch_id'])->delete();
        try {
            (new \App\Services\Finance\OriginalLedgerReport())->rows(1,null,null);
            $this->fail('Missing typed custody must not be reported as valid');
        } catch (\DomainException $e) {
            $this->assertNotEmpty($e->getMessage());
        }
    }

    public function test_original_jv_http_route_creates_balanced_linked_ledger_and_replays_once(): void
    {
        $url = route('journal.voucher.store', [], false);
        $this->withCookie('selected_action', '1')->post($url, $this->journal())->assertRedirect(route('journal.voucher.index'));
        $this->withCookie('selected_action', '1')->post($url, $this->journal())->assertRedirect(route('journal.voucher.index'));
        $this->assertDatabaseCount('journal_vouchers', 1);
        $this->assertDatabaseCount('journal_voucher_details', 2);
        $id=DB::table('journal_vouchers')->value('id');
        $legs=DB::table('ledgers')->where('type','JV')->where('type_id',$id)->orderBy('id')->get();
        $this->assertCount(2,$legs);
        $this->assertEquals(30,$legs->sum('amount_in'));
        $this->assertEquals(30,$legs->sum('amount_out'));
        $this->assertEqualsCanonicalizing([101,102],$legs->pluck('project_head_subheads_id')->map(fn($id)=>(int)$id)->all());
        $this->assertDatabaseCount('finance_posting_batches',0);
        $changed = $this->journal(); $changed['reference'] = 'DIFFERENT';
        $this->withCookie('selected_action', '1')->postJson($url, $changed)->assertStatus(409);
        $this->assertDatabaseCount('journal_vouchers', 1);
        $this->assertEquals($legs->all(),DB::table('ledgers')->where('type','JV')->where('type_id',$id)->orderBy('id')->get()->all());
    }

    public function test_jv_gate_and_missing_key_cannot_write_or_fall_back_to_legacy_ledger(): void
    {
        $user=User::findOrFail(1);
        $user->revokePermissionTo('finance jv create');
        $this->actingAs($user->fresh());
        $this->withCookie('selected_action', '1')->postJson(route('journal.voucher.store', [], false), $this->journal())->assertForbidden();
        $user->givePermissionTo('finance jv create');
        $this->actingAs($user->fresh());
        $input = $this->journal(); unset($input['idempotency_key']);
        $this->withCookie('selected_action', '1')->postJson(route('journal.voucher.store', [], false), $input)->assertUnprocessable()->assertJsonValidationErrors('idempotency_key');
        $this->assertDatabaseCount('journal_vouchers', 0);
        $this->assertDatabaseCount('ledgers', 0);
    }

    public function test_original_jv_archive_route_preserves_source_and_retires_linked_ledger(): void
    {
        $user = User::findOrFail(1);
        $user->givePermissionTo(Permission::create(['name' => 'finance jv delete', 'guard_name' => 'web']));
        $this->actingAs($user);
        $this->withCookie('selected_action', '1')->post(route('journal.voucher.store', [], false), $this->journal())->assertRedirect();
        $id = DB::table('journal_vouchers')->value('id');
        $this->withCookie('selected_action', '1')->delete(route('journal.voucher.delete', $id, false), [
            'request_key' => 'ORIGINAL-JV-REVERSAL-001', 'effective_date' => '2026-10-31', 'reason' => 'Verified correction',
        ])->assertRedirect(route('journal.voucher.index'));
        $this->assertNotNull(DB::table('journal_vouchers')->where('id',$id)->value('deleted_at'));
        $this->assertDatabaseCount('journal_voucher_details',2);
        $legs=DB::table('ledgers')->where('type','JV')->where('type_id',$id);
        $this->assertSame(2,(clone $legs)->count());
        $this->assertSame(0,(clone $legs)->where('is_active',1)->count());
        $this->assertEquals((clone $legs)->sum('amount_in'),(clone $legs)->sum('amount_out'));
    }

    public function test_retired_pilot_toggle_does_not_disable_normal_erp_authorized_writes(): void
    {
        config(['finance.v2_pilot_write_enabled' => false]);
        $this->assertFalse(\App\Services\Finance\FinanceWorkflowAccess::selected());
        $this->source();
        $this->withCookie('selected_action', '1')->postJson(route('journal.voucher.store', [], false), $this->journal())->assertOk();
        $this->withCookie('selected_action', '1')->postJson(route('booking.customer.approve', [], false), $this->approval())->assertOk();
        $this->assertDatabaseCount('journal_vouchers', 1);
        $this->assertDatabaseHas('customer_ledger', ['id' => 42, 'is_approve' => 1]);
        $legs=DB::table('ledgers')->where('type','JV')->get();
        $this->assertCount(2,$legs);
        $this->assertEquals(30,$legs->sum('amount_in'));
        $this->assertEquals(30,$legs->sum('amount_out'));
        $this->assertDatabaseCount('finance_posting_batches',0);
    }

    public function test_original_commission_approval_posts_draft_and_replays(): void
    {
        DB::table('commision_vouchers')->insert(['id' => 41, 'project_id' => 1, 'voucher_number' => 'CV-41',
            'date' => '2026-10-31', 'status' => 'draft', 'total_debit' => '30.00', 'total_credit' => '30.00']);
        DB::table('commision_voucher_details')->insert([
            ['commision_voucher_id' => 41, 'account_id' => 101, 'debit' => 30, 'credit' => 0],
            ['commision_voucher_id' => 41, 'account_id' => 102, 'debit' => 0, 'credit' => 30],
        ]);
        $url = route('commision.voucher.approve', ['id' => 41], false);
        foreach ([1, 2] as $_) {
            $this->withCookie('selected_action', '1')->post($url, ['request_key' => 'ORIGINAL-CV-APPROVAL-0001'])
                ->assertRedirect(route('commision.voucher.index'));
        }
        $this->assertDatabaseHas('commision_vouchers', ['id' => 41, 'status' => 'approved']);
        $this->assertDatabaseCount('finance_posting_batches', 1);
        $this->assertDatabaseCount('finance_commission_line_sources', 2);
    }

    public function test_original_commission_create_preserves_header_metadata_before_approval(): void
    {
        $payload = $this->journal(); $payload['voucher_number'] = 'CV-NEW-42';
        $this->withCookie('selected_action', '1')->post(route('commision.voucher.store', [], false), $payload)->assertRedirect();
        $this->assertDatabaseHas('commision_vouchers', [
            'voucher_number' => '1', 'reference' => 'REF', 'description' => 'Original browser JV', 'status' => 'draft',
        ]);
        $this->assertDatabaseCount('finance_posting_batches', 0);
    }

    public function test_commission_form_preview_cannot_override_canonical_number_allocation(): void
    {
        $payload = $this->journal(); $payload['voucher_number'] = 'CV-0000042';
        $url = route('commision.voucher.store', [], false);
        $this->withCookie('selected_action', '1')->post($url, $payload)->assertRedirect();
        $this->assertDatabaseHas('commision_vouchers', ['voucher_number' => '1', 'status' => 'draft']);
        $this->withCookie('selected_action', '1')->postJson($url, $payload)->assertCreated();
        $this->assertDatabaseHas('commision_vouchers',['voucher_number'=>'2','status'=>'draft']);
        $this->assertDatabaseCount('commision_vouchers', 2);
        $this->assertDatabaseCount('finance_posting_batches',0);
    }

    public function test_commission_number_preview_preserves_archived_numbers_and_prints_correct_source_kind(): void
    {
        DB::table('commision_vouchers')->insert(['id' => 41, 'project_id' => 1, 'voucher_number' => 'CV-0000041',
            'date' => '2026-10-31', 'status' => 'draft', 'total_debit' => '30.00', 'total_credit' => '30.00', 'deleted_at' => now()]);
        $this->assertSame(42, \App\Services\Finance\CommissionVoucherNumber::next(1));
        $this->assertSame(1, \App\Services\Finance\CommissionVoucherNumber::next(2));
        $voucher = new \App\Models\CommisionVoucher([
            'voucher_number' => 'CV-0000041', 'date' => '2026-10-31', 'total_debit' => 30, 'total_credit' => 30,
        ]);
        $voucher->setRelation('details', collect());
        $html = view('admin.reports.vouchers.print_journal_voucher', ['voucher' => $voucher, 'sourceVoucherType' => 'CV'])->render();
        $this->assertStringContainsString('General Commission Voucher', $html);
        $this->assertStringContainsString('CV-0000041', $html);
        $this->assertStringNotContainsString('JV-0000041', $html);
        $this->assertStringNotContainsString('CV-CV-', $html);
    }

    public function test_commission_listing_actions_never_open_journal_with_the_same_numeric_id(): void
    {
        $user = User::findOrFail(1);
        foreach (['finance cv edit', 'finance cv print'] as $name) {
            $user->givePermissionTo(Permission::create(['name' => $name, 'guard_name' => 'web']));
        }
        $this->actingAs($user);
        $voucher = new \App\Models\CommisionVoucher(); $voucher->id = 41;
        $html = view('admin.reports.vouchers.actions', compact('voucher'))->render();
        $this->assertStringContainsString(route('commision.voucher.edit', 41), $html);
        $this->assertStringContainsString(route('commision.voucher.print', 41), $html);
        $this->assertStringNotContainsString(route('journal.voucher.edit', 41), $html);
        $this->assertStringNotContainsString(route('journal.voucher.print', 41), $html);
    }

    public function test_commission_approval_failure_preserves_draft_and_default_off_is_blocked(): void
    {
        DB::table('commision_vouchers')->insert(['id' => 41, 'project_id' => 1, 'voucher_number' => 'CV-41',
            'date' => '2026-10-31', 'status' => 'draft', 'total_debit' => '30.00', 'total_credit' => '30.00']);
        DB::table('commision_voucher_details')->insert([
            ['commision_voucher_id' => 41, 'account_id' => 101, 'debit' => 30, 'credit' => 0],
            ['commision_voucher_id' => 41, 'account_id' => 201, 'debit' => 0, 'credit' => 30],
        ]);
        $url = route('commision.voucher.approve', ['id' => 41], false);
        $payload = ['request_key' => 'ORIGINAL-CV-FAILURE-0001'];
        $this->withCookie('selected_action', '1')->postJson($url, $payload)->assertStatus(409);
        $this->assertDatabaseHas('commision_vouchers', ['id' => 41, 'status' => 'draft']);
        config(['finance.v2_pilot_write_enabled' => false]);
        $this->withCookie('selected_action', '1')->postJson($url, $payload)->assertStatus(409);
        $this->assertDatabaseCount('finance_posting_batches', 0);
    }

    public function test_commission_approval_keeps_unrelated_jv_identity_unchanged(): void
    {
        DB::table('commision_vouchers')->insert(['id' => 41, 'project_id' => 1, 'voucher_number' => 'CV-41',
            'date' => '2026-10-31', 'status' => 'draft', 'total_debit' => '30.00', 'total_credit' => '30.00']);
        DB::table('commision_voucher_details')->insert([
            ['commision_voucher_id' => 41, 'account_id' => 101, 'debit' => 30, 'credit' => 0],
            ['commision_voucher_id' => 41, 'account_id' => 102, 'debit' => 0, 'credit' => 30],
        ]);
        DB::table('ledgers')->insert(['type' => 'JV', 'type_id' => 41, 'voucher_number' => 99, 'project_head_subheads_id' => 101]);
        $this->withCookie('selected_action', '1')->postJson(route('commision.voucher.approve', ['id' => 41], false),
            ['request_key' => 'ORIGINAL-CV-COLLISION-001'])->assertOk();
        $this->assertDatabaseHas('commision_vouchers', ['id' => 41, 'status' => 'approved']);
        $this->assertDatabaseHas('ledgers', ['type' => 'JV', 'type_id' => 41, 'voucher_number' => 99]);
        $this->assertDatabaseCount('finance_posting_batches', 1);
        $this->assertDatabaseCount('finance_commission_line_sources', 2);
    }

    public function test_ledger_insert_failure_rolls_back_new_original_jv_header_and_details(): void
    {
        DB::unprepared("CREATE TRIGGER reject_posting BEFORE INSERT ON ledgers BEGIN SELECT RAISE(ABORT, 'synthetic failure'); END");
        $this->withoutExceptionHandling();
        try {
            $this->withCookie('selected_action', '1')->post(route('journal.voucher.store', [], false), $this->journal());
            $this->fail('Posting insert must fail');
        } catch (\Illuminate\Database\QueryException $e) {
            $this->assertDatabaseCount('journal_vouchers', 0);
            $this->assertDatabaseCount('journal_voucher_details', 0);
            $this->assertDatabaseCount('finance_posting_batches', 0);
            $this->assertSame(0, DB::connection()->transactionLevel());
        }
    }

    public function test_archived_account_cannot_be_used_to_approve_customer_voucher(): void
    {
        Schema::table('project_head_subheads', function (Blueprint $t): void { $t->softDeletes(); });
        DB::table('project_head_subheads')->where('id', 102)->update(['deleted_at' => now()]);
        $this->source();
        $input=$this->approval();
        try {
            (new \App\Services\Finance\CustomerApprovalWorkflow())->approveAndPost(1,42,$input['request_key'],$input['posting_lines'],1);
            $this->fail('Archived posting account must be refused');
        } catch (\DomainException $e) {
            $this->assertNotEmpty($e->getMessage());
        }
        $this->assertDatabaseHas('customer_ledger', ['id' => 42, 'is_approve' => 0]);
        $this->assertDatabaseCount('finance_posting_batches', 0);
    }

    private function source(): void
    {
        DB::table('customer_ledger')->insert(['id' => 42, 'project_id' => 1, 'transaction_type' => 'PPR',
            'type_id' => 7, 'date' => '2026-10-31', 'amount_in' => '30.00', 'amount_out' => '0.00', 'is_approve' => 0, 'is_active' => 1]);
    }

    private function approval(): array
    {
        return ['id' => 42, 'is_approve' => 1, 'request_key' => 'ORIGINAL-PPR-APPROVE-001', 'posting_lines' => [
            ['account_id' => 101, 'debit' => '30.00', 'credit' => '0'],
            ['account_id' => 102, 'debit' => '0', 'credit' => '30.00'],
        ]];
    }

    public static function customerSeries(): array
    {
        return [['CR'], ['CP'], ['PPR'], ['EC'], ['ECP']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('customerSeries')]
    public function test_normal_erp_booking_approval_does_not_create_additional_postings(string $series): void
    {
        $this->source();
        DB::table('customer_ledger')->where('id', 42)->update([
            'transaction_type' => $series,
            'amount_in' => in_array($series, ['CP', 'EC'], true) ? '0.00' : '30.00',
            'amount_out' => in_array($series, ['CP', 'EC'], true) ? '30.00' : '0.00',
        ]);
        foreach ([1, 2] as $_) {
            $this->withCookie('selected_action', '1')->post(route('booking.customer.approve', [], false), $this->approval())->assertRedirect();
        }
        $this->assertDatabaseHas('customer_ledger', ['id' => 42, 'is_approve' => 1]);
        $this->assertDatabaseCount('finance_posting_cash_sources', 0);
        $this->assertDatabaseCount('finance_posting_batches', 0);
        $this->assertDatabaseCount('ledgers', 0);
    }

    public function test_customer_approval_never_double_posts_a_legacy_linked_source(): void
    {
        $this->source();
        DB::table('ledgers')->insert(['type' => 'PPR', 'voucher_number' => 7, 'project_head_subheads_id' => 101, 'customer_ledger_id' => 42]);
        $this->withCookie('selected_action', '1')->postJson(route('booking.customer.approve', [], false), $this->approval())->assertOk();
        $this->assertDatabaseHas('customer_ledger', ['id' => 42, 'is_approve' => 1]);
        $this->assertDatabaseCount('finance_posting_batches', 0);
        $this->assertDatabaseCount('ledgers', 1);
    }

    public function test_typed_posting_rejects_foreign_account_and_http_approval_refuses_wrong_project(): void
    {
        $this->source(); $input = $this->approval(); $input['posting_lines'][1]['account_id'] = 201;
        try {
            (new \App\Services\Finance\CustomerApprovalWorkflow())->approveAndPost(1,42,$input['request_key'],$input['posting_lines'],1);
            $this->fail('Foreign project posting account must be refused');
        } catch (\DomainException $e) {
            $this->assertNotEmpty($e->getMessage());
        }
        $this->assertDatabaseHas('customer_ledger', ['id' => 42, 'is_approve' => 0]);
        $this->withCookie('selected_action', '2')->postJson(route('booking.customer.approve', [], false), $this->approval())->assertNotFound();
        $this->assertDatabaseCount('finance_posting_batches', 0);
        $this->assertDatabaseCount('ledgers',0);
    }

    public function test_legacy_booking_approval_is_project_scoped_and_cannot_revoke_posted_source(): void
    {
        config(['finance.v2_pilot_api_enabled' => false, 'finance.v2_pilot_write_enabled' => false]);
        $this->source();
        $url = route('booking.customer.approve', [], false);
        $this->withCookie('selected_action', '2')->postJson($url, ['id' => 42, 'is_approve' => 1])->assertNotFound();
        DB::table('ledgers')->insert(['type' => 'PPR', 'voucher_number' => 7, 'project_head_subheads_id' => 101, 'customer_ledger_id' => 42]);
        $this->withCookie('selected_action', '1')->postJson($url, ['id' => 42, 'is_approve' => 0])->assertStatus(409);
        $this->assertDatabaseCount('ledgers', 1);
    }

    private function stockSources(): void
    {
        Schema::table('stock_entries', function (Blueprint $t): void {
            $t->date('entry_date'); $t->string('slip_no'); $t->string('flow'); $t->integer('party_id');
            $t->timestamp('billed_at')->nullable(); $t->softDeletes();
            $t->string('vehicle_no')->nullable(); $t->string('driver_name')->nullable(); $t->text('reason')->nullable();
            $t->integer('created_by')->nullable(); $t->integer('updated_by')->nullable(); $t->timestamps();
        });
        Schema::table('stock_bills', function (Blueprint $t): void {
            $t->date('bill_date'); $t->string('bill_no'); $t->string('type'); $t->integer('party_id');
            $t->integer('entry_id')->nullable(); $t->bigInteger('total_minor'); $t->softDeletes();
        });
        foreach (['stock_entry_lines' => 'entry_id', 'stock_bill_lines' => 'bill_id'] as $name => $fk) {
            Schema::create($name, function (Blueprint $t) use ($fk): void {
                $t->id(); $t->integer($fk); $t->integer('item_id'); $t->decimal('qty', 12, 3);
                $t->bigInteger('rate_minor'); $t->bigInteger('amount_minor');
                $t->timestamps();
            });
        }
        Schema::table('stock_entries', fn (Blueprint $t) => $t->unsignedBigInteger('project_id')->nullable());
        Schema::table('stock_bills', fn (Blueprint $t) => $t->unsignedBigInteger('project_id')->nullable());
        Schema::table('stock_entry_lines', fn (Blueprint $t) => $t->unsignedBigInteger('project_id')->nullable());
        Schema::table('stock_bill_lines', fn (Blueprint $t) => $t->unsignedBigInteger('project_id')->nullable());
        (require base_path('database/finance_legacy_migrations/2026_10_31_000120_create_finance_stock_project_approvals.php'))->up();
        DB::table('stock_entries')->insert(['id' => 70, 'project_id' => 1, 'entry_date' => '2026-10-31', 'slip_no' => '70', 'flow' => 'IN', 'party_id' => 1]);
        DB::table('stock_bills')->insert(['id' => 80, 'project_id' => 1, 'bill_date' => '2026-10-31', 'bill_no' => '80', 'type' => 'purchase', 'party_id' => 1, 'total_minor' => 3000]);
        DB::table('stock_entry_lines')->insert(['project_id' => 1, 'entry_id' => 70, 'item_id' => 1, 'qty' => '1.000', 'rate_minor' => 3000, 'amount_minor' => 3000]);
        DB::table('stock_bill_lines')->insert(['project_id' => 1, 'bill_id' => 80, 'item_id' => 1, 'qty' => '1.000', 'rate_minor' => 3000, 'amount_minor' => 3000]);
        Gate::define('approve-v2-stock-finance', fn ($user) => true);
    }

    private function inventorySchema(): void
    {
        $this->stockSources();
        Schema::table('customer_ledger',function(Blueprint $t):void {
            $t->string('reference')->nullable(); $t->text('description')->nullable();
            $t->unsignedBigInteger('customer_id')->nullable(); $t->unsignedBigInteger('plot_id')->nullable();
            $t->integer('payment_type')->nullable();
        });
        Schema::create('stock_items', function (Blueprint $t): void { $t->id(); $t->string('name'); $t->string('unit'); $t->unsignedBigInteger('default_rate_minor')->default(0); $t->boolean('is_active')->default(1); $t->softDeletes(); $t->timestamps(); });
        Schema::create('stock_parties', function (Blueprint $t): void { $t->id(); $t->string('name'); $t->string('type'); $t->boolean('is_active')->default(1); $t->softDeletes(); $t->timestamps(); });
        Schema::create('ledger_voucher_counters', function (Blueprint $t) {
            $t->unsignedBigInteger('project_id'); $t->string('voucher_type',16); $t->unsignedBigInteger('last_number')->default(0);
            $t->timestamps(); $t->primary(['project_id','voucher_type']);
        });
        Schema::create('stock_counters', function (Blueprint $t): void { $t->string('key')->primary(); $t->integer('next_number'); $t->timestamps(); });
        Schema::create('stock_item_balances', function (Blueprint $t): void { $t->integer('item_id')->primary(); $t->decimal('on_hand_qty', 18, 3); $t->timestamps(); });
        Schema::create('stock_project_item_balances', function (Blueprint $t): void { $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('item_id'); $t->decimal('on_hand_qty', 18, 3)->default(0); $t->timestamps(); $t->primary(['project_id', 'item_id']); });
        Schema::create('stock_party_project_accounts', function (Blueprint $t): void { $t->id(); $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('stock_party_id'); $t->unsignedBigInteger('project_head_subhead_id'); $t->timestamps(); });
        Schema::create('stock_project_item_definitions', function (Blueprint $t): void { $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('item_id'); $t->string('name'); $t->string('unit'); $t->unsignedBigInteger('default_rate_minor')->default(0); $t->boolean('is_active')->default(1); $t->softDeletes(); $t->timestamps(); $t->primary(['project_id', 'item_id']); });
        Schema::create('stock_movements', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('project_id')->nullable(); $t->date('movement_date'); $t->string('direction'); $t->integer('item_id'); $t->decimal('qty', 18, 3);
            $t->integer('rate_minor'); $t->integer('amount_minor'); $t->string('source_type'); $t->integer('source_id');
            $t->integer('source_line_id'); $t->integer('party_id'); $t->integer('created_by'); $t->timestamps();
        });
        DB::table('stock_items')->insert(['id' => 1, 'name' => 'Cement', 'unit' => 'bag']);
        DB::table('stock_parties')->insert(['id' => 1, 'name' => 'Supplier', 'type' => 'Supplier']);
        DB::table('stock_party_project_accounts')->insert(['project_id' => 1, 'stock_party_id' => 1, 'project_head_subhead_id' => 102]);
        DB::table('stock_project_item_definitions')->insert(['project_id' => 1, 'item_id' => 1, 'name' => 'Cement', 'unit' => 'bag', 'default_rate_minor' => 0, 'is_active' => 1]);
    }

    public function test_normal_stock_create_posts_balanced_legs_and_refuses_second_posting(): void
    {
        $this->inventorySchema();
        $data = ['date' => '2026-10-31', 'party_id' => 1, 'flow' => 'IN', 'lines' => [['item_id' => 1, 'qty' => '1.000', 'rate' => 3000]]];
        $id = $this->withCookie('selected_action', '1')->postJson(route('stocks.entries.store', [], false), $data)
            ->assertOk()->assertJsonPath('message', 'Entry saved.')->json('data.id');
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseCount('finance_posting_batches', 0);
        $legs=DB::table('ledgers')->where('reference','STOCK-ENTRY:'.$id)->orderBy('id')->get();
        $this->assertCount(2,$legs);
        $this->assertEquals(3000,$legs->sum('amount_in'));
        $this->assertEquals(3000,$legs->sum('amount_out'));
        $payload = ['request_key' => 'ORIGINAL-STOCK-CREATED-001', 'evidence_reference' => 'OWNER-DOC-CREATED-2026', 'posting_lines' => $this->approval()['posting_lines']];
        $this->assertSame('2026-10-31', (new \App\Services\Finance\StockSourceSnapshot())->read('stock_entry', $id, 1)['date']);
        $this->withCookie('selected_action', '1')->postJson(route('stocks.finance.approve', ['kind' => 'stock_entry', 'id' => $id], false), $payload)->assertStatus(409);
        $this->assertDatabaseCount('finance_posting_batches',0);
        $this->assertEquals($legs->all(),DB::table('ledgers')->where('reference','STOCK-ENTRY:'.$id)->orderBy('id')->get()->all());
    }

    public function test_original_stock_create_cannot_use_archived_item_or_party(): void
    {
        $this->inventorySchema();
        $data = ['date' => '2026-10-31', 'party_id' => 1, 'flow' => 'IN', 'lines' => [['item_id' => 1, 'qty' => '1.000', 'rate' => 3000]]];
        DB::table('stock_items')->where('id', 1)->update(['deleted_at' => now()]);
        $this->withCookie('selected_action', '1')->postJson(route('stocks.entries.store', [], false), $data)->assertStatus(422);
        DB::table('stock_items')->where('id', 1)->update(['deleted_at' => null]);
        DB::table('stock_parties')->where('id', 1)->update(['deleted_at' => now()]);
        $this->withCookie('selected_action', '1')->postJson(route('stocks.entries.store', [], false), $data)->assertStatus(422);
        $this->assertDatabaseCount('stock_entries', 1);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_mobile_stock_create_uses_project_mapping_and_refuses_duplicate_finance_posting(): void
    {
        $this->inventorySchema();
        Schema::table('projects', function (Blueprint $t): void { $t->string('project')->default('Synthetic project'); });
        $user = User::findOrFail(1);
        $user->givePermissionTo(Permission::create(['name' => 'create stock', 'guard_name' => 'web']));
        \Laravel\Sanctum\Sanctum::actingAs($user, ['mobile:employee']);
        $data = ['project_id' => 1, 'date' => '2026-10-31', 'party_id' => 1, 'lines' => [['item_id' => 1, 'qty' => '1.000', 'rate' => 3000]]];
        $response=$this->postJson('/api/v1/mobile/stock/entries/in', $data);
        $this->assertSame(200,$response->getStatusCode(),$response->getContent());
        $id=$response->json('data.id');
        $this->assertNotNull($id);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseHas('stock_movements',['project_id'=>1,'source_id'=>$id,'rate_minor'=>300000,'amount_minor'=>300000]);
        $this->assertDatabaseCount('finance_posting_batches', 0);
        $legs=DB::table('ledgers')->where('reference','STOCK-ENTRY:'.$id)->orderBy('id')->get();
        $this->assertCount(2,$legs);
        $this->assertEquals(3000,$legs->sum('amount_in'));
        $this->assertEquals(3000,$legs->sum('amount_out'));
        $this->assertDatabaseHas('ledgers',['reference'=>'STOCK-ENTRY:'.$id,'project_head_subheads_id'=>101,'amount_in'=>3000,'amount_out'=>0]);
        $this->assertDatabaseHas('ledgers',['reference'=>'STOCK-ENTRY:'.$id,'project_head_subheads_id'=>102,'amount_in'=>0,'amount_out'=>3000]);
        $payload = ['project_id' => 1, 'request_key' => 'MOBILE-STOCK-APPROVAL-001',
            'evidence_reference' => 'OWNER-MOBILE-DOC-2026', 'posting_lines' => $this->approval()['posting_lines']];
        $this->postJson('/api/v1/mobile/stock/finance/stock_entry/'.$id.'/approve', $payload)->assertStatus(409);
        $this->assertDatabaseCount('finance_posting_batches',0);
        $this->assertEquals($legs->all(),DB::table('ledgers')->where('reference','STOCK-ENTRY:'.$id)->orderBy('id')->get()->all());
    }

    public function test_original_stock_entry_and_bill_approval_post_exact_source_and_replay(): void
    {
        $this->stockSources();
        foreach (['stock_entry' => 70, 'stock_bill' => 80] as $kind => $id) {
            $payload = ['request_key' => 'ORIGINAL-STOCK-APPROVE-'.$id, 'evidence_reference' => 'OWNER-DOC-2026-'.$id,
                'posting_lines' => $this->approval()['posting_lines']];
            $url = route('stocks.finance.approve', ['kind' => $kind, 'id' => $id], false);
            $first = $this->withCookie('selected_action', '1')->postJson($url, $payload)->assertOk()->json('posting_batch_id');
            $this->withCookie('selected_action', '1')->postJson($url, $payload)->assertOk()->assertJsonPath('posting_batch_id', $first);
        }
        $this->assertDatabaseCount('finance_posting_batches', 2);
        $this->assertDatabaseHas('finance_posting_stock_entry_sources', ['stock_entry_id' => 70]);
        $this->assertDatabaseHas('finance_posting_stock_bill_sources', ['stock_bill_id' => 80]);
        $legs=DB::table('ledgers')->orderBy('id')->get();
        $this->assertCount(4,$legs);
        $this->assertEquals($legs->sum('amount_in'),$legs->sum('amount_out'));
        $this->assertGreaterThan(0,$legs->sum('amount_in'));
    }

    public function test_failed_stock_post_rolls_back_source_approval_and_gate_remains_mandatory(): void
    {
        $this->stockSources();
        $payload = ['request_key' => 'ORIGINAL-STOCK-FAILURE-001', 'evidence_reference' => 'OWNER-DOC-2026-FAILURE',
            'posting_lines' => $this->approval()['posting_lines']];
        $payload['posting_lines'][1]['account_id'] = 201;
        $url = route('stocks.finance.approve', ['kind' => 'stock_entry', 'id' => 70], false);
        $this->withCookie('selected_action', '1')->postJson($url, $payload)->assertStatus(409);
        $this->assertDatabaseCount('finance_stock_entry_project_approvals', 0);
        $this->assertDatabaseCount('finance_posting_batches', 0);
        $user=User::findOrFail(1);
        $user->revokePermissionTo('can approve');
        $this->actingAs($user->fresh());
        $this->withCookie('selected_action', '1')->postJson($url, $payload)->assertForbidden();
        $this->assertDatabaseCount('finance_stock_entry_project_approvals', 0);
    }

    public function test_original_stock_approval_refuses_existing_legacy_financial_posting(): void
    {
        $this->stockSources();
        DB::table('ledgers')->insert(['type' => 'JV', 'voucher_number' => 7, 'project_head_subheads_id' => 101, 'reference' => 'STOCK-ENTRY:70']);
        $payload = ['request_key' => 'ORIGINAL-STOCK-LEGACY-001', 'evidence_reference' => 'OWNER-DOC-2026-LEGACY',
            'posting_lines' => $this->approval()['posting_lines']];
        $url = route('stocks.finance.approve', ['kind' => 'stock_entry', 'id' => 70], false);
        $this->withCookie('selected_action', '1')->postJson($url, $payload)->assertStatus(409);
        $this->assertDatabaseCount('ledgers', 1);
        $this->assertDatabaseCount('finance_posting_batches', 0);
    }
    public function test_local_normal_erp_is_default_without_flag_and_does_not_expose_isolated_database(): void
    {
        // The testing database is SQLite in-memory; no finance tables are
        // migrated or written by these configuration-boundary assertions.
        config([
            'app.env' => 'local',
            'finance.normal_erp_mode' => false, // Deprecated toggle must not be required.
            'finance.v2_pilot_api_enabled' => true,
            'finance.v2_pilot_write_enabled' => true,
        ]);
        $this->assertTrue(\App\Services\Finance\FinanceWorkflowAccess::normalErpMode());
        $this->assertFalse(\App\Services\Finance\FinanceWorkflowAccess::selected());
        $this->assertTrue(\App\Services\Finance\FinanceWorkflowAccess::enabled());
        $this->assertNull(app(\App\Services\Finance\DailyVoucherApprovalWorkflow::class)->policy(1,'JV'));
        $this->assertFalse(app(\App\Services\Finance\DailyVoucherApprovalWorkflow::class)
            ->submitIfRequired(1,'JV','journal_vouchers',1,1));

        // Retired pilot flags do not select a separate writer. Keep the
        // actual connection in memory throughout this configuration test.
        config(['finance.v2_pilot_api_enabled'=>false,'finance.v2_pilot_write_enabled'=>false]);
        $this->assertTrue(\App\Services\Finance\FinanceWorkflowAccess::normalErpMode());
        $this->assertFalse(\App\Services\Finance\FinanceWorkflowAccess::selected());
        $this->assertTrue(\App\Services\Finance\FinanceWorkflowAccess::enabled());
        $this->assertSame(':memory:',DB::connection()->getDatabaseName());
    }

}
