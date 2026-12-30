<?php
namespace Tests\Feature\Finance;
use App\Models\{User,Permission,EmployeeTask};
use App\Services\Attendance\{PayrollSheet,ProjectPayrollPolicy,LeaveRequests,TaskFineEvidence};
use App\Services\Finance\PayrollSalaryJournal;
use App\Http\Controllers\EmployeePayrollPreviewController;
use Carbon\CarbonImmutable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema,Gate,Artisan};
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;
final class PayrollSalaryWorkflowTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withCredentials();
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::dropAllTables();
        DB::statement('PRAGMA foreign_keys = ON');
        Schema::create('users', function (Blueprint $t): void {
            $t->id(); $t->integer('project_id'); $t->integer('status_id'); $t->string('name')->nullable();$t->softDeletes();$t->timestamps();
        });
        Schema::create('projects', function (Blueprint $t): void { $t->id(); $t->integer('is_active'); $t->json('financial_account_mappings')->nullable();$t->softDeletes(); });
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
            $t->unsignedBigInteger('created_by')->nullable();$t->unsignedBigInteger('updated_by')->nullable();$t->string('status')->default('pending'); $t->timestamps(); $t->softDeletes();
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
        $this->salarySchema();

    }

    private function salarySchema():void
    {
        Schema::create('settings',function(Blueprint $t){$t->id();$t->string('key')->unique();$t->string('name');$t->string('type');$t->string('category');$t->text('value');$t->softDeletes();$t->timestamps();});
        Schema::create('pending_updates',function(Blueprint $t){$t->id();$t->string('table_name');$t->integer('record_id');$t->json('old_values');$t->json('new_values');$t->string('status');$t->integer('submitted_by');$t->integer('approved_by')->nullable();$t->text('remarks')->nullable();$t->timestamps();});
        Schema::create('punches',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('employee_profile_id')->nullable();$t->integer('user_id')->nullable();$t->dateTime('punch_in');$t->dateTime('punch_out')->nullable();});
        foreach(['2026_11_03_000009_create_employee_definition_and_employment_tables','2026_11_03_000010_create_employee_attendance_snapshot_tables','2026_11_03_000018_add_explicit_payroll_preview_policies','2026_11_03_000019_create_employee_payroll_snapshot_tables','2026_11_02_000001_create_employee_tasks_table','2026_11_05_000001_create_daily_voucher_approval_workflow_tables']as $file)
            (require database_path('old_migration/'.$file.'.php'))->up();
        Schema::table('employee_profiles',function(Blueprint $t){$t->string('name')->nullable();$t->boolean('is_active')->default(true);});
        Schema::table('employee_tasks',function(Blueprint $t){$t->integer('employee_profile_id')->nullable();$t->json('execution_history')->nullable();});
        Schema::create('account_types',function(Blueprint $t){$t->id();$t->string('name');$t->integer('status')->default(1);});
        Schema::create('project_head_account_types',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('head_accounting_id');$t->integer('account_type_id');});
        DB::table('account_types')->insert([['id'=>1,'name'=>'OPERATING & ADMINISTRATIVE EXPENSES'],['id'=>2,'name'=>'LIABILITIES & PAYABLES'],['id'=>3,'name'=>'SALES & OTHER INCOME']]);
        DB::table('head_accountings')->insert(['id'=>30,'name'=>'Salary deductions','acct_type'=>3]);
        DB::table('subhead_accountings')->insert(['id'=>300,'name'=>'Deduction account']);
        DB::table('project_head_subheads')->insert(['id'=>103,'project_id'=>1,'head_accounting_id'=>30,'subhead_accounting_id'=>300]);
        DB::table('project_head_account_types')->insert([
            ['project_id'=>1,'head_accounting_id'=>10,'account_type_id'=>1],
            ['project_id'=>1,'head_accounting_id'=>20,'account_type_id'=>2],
            ['project_id'=>1,'head_accounting_id'=>30,'account_type_id'=>3],
        ]);
        DB::table('projects')->where('id',1)->update(['financial_account_mappings'=>json_encode([
            'payroll.salary_expense'=>101,'payroll.salary_payable'=>102,'payroll.deduction_credit'=>103,
        ])]);
        DB::table('users')->insert([['id'=>2,'project_id'=>1,'status_id'=>1,'name'=>'Independent reviewer'],['id'=>3,'project_id'=>1,'status_id'=>1,'name'=>'Employee'],['id'=>4,'project_id'=>2,'status_id'=>1,'name'=>'Other project']]);
        DB::table('users')->where('id',1)->update(['name'=>'Preparer']);
        $admin=\Spatie\Permission\Models\Role::findOrCreate('admin','web');
        User::find(1)->assignRole($admin);
        foreach([1=>['read payroll','create payroll','approve payroll','read setting','update setting','finance jv view','finance jv create','finance jv approve','finance jv reject','finance jv delete','finance jv edit','read attendance','update attendance'],
            2=>['read payroll','approve payroll','finance jv view','finance jv create','finance jv approve','finance jv reject','finance jv delete','finance jv edit','read attendance','update attendance'],
            3=>['read attendance'],4=>['read attendance','update attendance','read payroll','approve payroll','finance jv view','finance jv create','finance jv approve']]as $id=>$permissions){
            $user=User::find($id);foreach($permissions as $permission)$user->givePermissionTo(Permission::findOrCreate($permission,'web'));
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        DB::table('employee_profiles')->insert(['id'=>10,'project_id'=>1,'user_id'=>3,'name'=>'Employee','employee_code'=>'EMP-10','joining_date'=>'2026-11-01']);
        DB::table('employee_employment_revisions')->insert(['id'=>10,'project_id'=>1,'employee_profile_id'=>10,'effective_from'=>'2026-11-01',
            'basic_salary'=>'50000.00','salary_status'=>'active','salary_proration_method'=>'calendar_days','weekly_off_days'=>'[]',
            'duty_start'=>'09:00:00','duty_end'=>'17:00:00','reason'=>'Test employment terms']);
        DB::table('daily_voucher_approval_policies')->insert(['project_id'=>1,'voucher_type'=>'JV','approval_required'=>1,'approver_user_id'=>2,'updated_by'=>1]);
        config(['broadcasting.default'=>'null']);
    }
    private function prepare():object
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-01 09:00:00',config('app.timezone')));
        $this->actingAs(User::find(1))->withCookie('selected_action','1')->postJson(route('employee-payroll.project-policy.save',[],false),[
            'project_id'=>1,'effective_from'=>'2026-11-01','auto_prepare'=>1,'reason'=>'Confirmed project rules','late_method'=>'per_minute','late_amount'=>'10.00',
            'early_method'=>'fixed','early_amount'=>'300.00','task_method'=>'fixed','task_amount'=>'500.00','absence_method'=>'fixed','absence_amount'=>'1000.00',
        ])->assertOk();
        $this->actingAs(User::find(3))->postJson(route('employee-leave.store',[],false),[
            'from'=>'2026-11-04','to'=>'2026-11-04','kind'=>'full_day','reason'=>'Test leave',
        ])->assertRedirect();
        $leaveId=DB::table('pending_updates')->where('table_name',LeaveRequests::TYPE)->value('id');
        $employee=User::find(3);$employee->givePermissionTo(Permission::findOrCreate('update attendance','web'));
        $this->actingAs($employee)->postJson(route('employee-leave.decide',$leaveId,false),['decision'=>'approved','reason'=>'Self approve'])->assertForbidden();
        $employee->revokePermissionTo('update attendance');
        $this->actingAs(User::find(3))->postJson(route('employee-leave.store',[],false),[
            'from'=>'2026-11-04','to'=>'2026-11-05','kind'=>'full_day','reason'=>'Overlapping leave',
        ])->assertUnprocessable();
        $this->actingAs(User::find(2))->postJson(route('employee-leave.decide',$leaveId,false),['decision'=>'approved','reason'=>'Confirmed'])->assertRedirect();
        $this->assertDatabaseHas('pending_updates',['id'=>$leaveId,'status'=>'approved','approved_by'=>2]);
        for($day=1;$day<=30;$day++){
            $date=sprintf('2026-11-%02d',$day);
            DB::table('employee_attendance_records')->insert(['project_id'=>1,'employee_profile_id'=>10,'user_id'=>3,'work_date'=>$date,
                'snapshot_batch_id'=>'test','status'=>match($day){3=>'absent',4=>'leave',default=>'present'},
                'punch_in'=>in_array($day,[3,4])?null:$date.($day===2?' 09:20:00':' 09:00:00'),
                'punch_out'=>in_array($day,[3,4])?null:$date.($day===2?' 16:50:00':' 17:00:00'),'reviewed_by'=>2,'reviewed_at'=>$date.' 18:00:00']);
        }
        DB::table('employee_tasks')->insert(['id'=>30,'project_id'=>1,'assigned_to'=>3,'employee_profile_id'=>10,'created_by'=>1,'title'=>'Task due in November','due_date'=>'2026-11-05','status'=>'pending']);
        $this->travelTo(CarbonImmutable::parse('2026-11-06 10:00:00',config('app.timezone')));
        $task=EmployeeTask::find(30);
        TaskFineEvidence::capture($task,1);$task->due_date='2026-12-05';$task->save();
        $this->assertCount(1,$task->execution_history);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 03:00:00',config('app.timezone')));
        $this->assertSame(0,Artisan::call('payroll:prepare-month'));
        $this->assertSame(0,Artisan::call('payroll:prepare-month'));
        $this->assertDatabaseCount('employee_payroll_runs',1);
        $this->assertDatabaseCount('journal_vouchers',0);
        $run=DB::table('employee_payroll_runs')->first();
        $item=json_decode(DB::table('employee_payroll_run_items')->value('snapshot_data'),true);
        self::assertSame(5000000,$item['gross']);self::assertSame(100000,$item['attendance_deductions']);self::assertSame(20000,$item['late_fine']);
        self::assertSame(30000,$item['early_departure_deduction']);self::assertSame(50000,$item['task_fine']);
        self::assertSame(4800000,$item['net']);self::assertTrue($item['ready'],json_encode($item['flags']));
        self::assertSame(30,$item['source_task_fines'][0]['task_id']);
        self::assertCount(0,TaskFineEvidence::month(1,CarbonImmutable::parse('2026-12-01'),CarbonImmutable::parse('2026-12-31'),ProjectPayrollPolicy::versions(1)));
        return $run;
    }
    public function test_employee_can_request_own_leave_without_attendance_access():void
    {
        $employee=User::find(3);
        $employee->revokePermissionTo('read attendance');
        $employee->givePermissionTo(Permission::findOrCreate('request employee leave','web'));
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($employee)->withCookie('selected_action','1');
        $this->get(route('employee-leave.index'))->assertOk()->assertViewHas('canRequest',true)->assertViewHas('canReview',false);
        $this->postJson(route('employee-leave.store',[],false),['from'=>'2026-12-15','to'=>'2026-12-15','kind'=>'full_day','reason'=>'Own leave'])->assertRedirect();
        $id=DB::table('pending_updates')->where('table_name',LeaveRequests::TYPE)->value('id');
        $this->postJson(route('employee-leave.decide',$id,false),['decision'=>'approved','reason'=>'Self'])->assertForbidden();
        $this->get(route('employee-attendance.index'))->assertForbidden();
        $this->actingAs(User::find(2))->postJson(route('employee-leave.decide',$id,false),['decision'=>'approved','reason'=>'Reviewed'])->assertRedirect();
        $this->assertDatabaseHas('pending_updates',['id'=>$id,'status'=>'approved','approved_by'=>2]);
    }

    public function test_scheduler_rework_and_approved_salary_journal_exact_three_legs_no_payment():void
    {
        $run=$this->prepare();
        $this->actingAs(User::find(1))->postJson(route('employee-payroll.rework',$run->id,false),[
            'employee_profile_id'=>10,'expected_snapshot'=>$run->snapshot_hash,'reason'=>'Reviewed deductions',
            'attendance_deductions'=>'4000.00','late_fine'=>'200.00','early_departure_deduction'=>'300.00','task_fine'=>'500.00','other_deductions'=>'0.00',
        ])->assertRedirect();
        $latest=DB::table('employee_payroll_runs')->orderByDesc('id')->first();
        $this->assertDatabaseHas('employee_payroll_runs',['id'=>$run->id,'status'=>'superseded']);
        $this->assertDatabaseHas('employee_payroll_run_items',['payroll_run_id'=>$run->id,'net_amount'=>48000]);
        $this->assertDatabaseHas('employee_payroll_run_items',['payroll_run_id'=>$latest->id,'net_amount'=>45000]);
        $this->actingAs(User::find(1))->postJson(route('employee-payroll.approve',$latest->id,false),['expected_snapshot'=>$latest->snapshot_hash])->assertForbidden();
        $this->actingAs(User::find(2))->postJson(route('employee-payroll.approve',$run->id,false),['expected_snapshot'=>$run->snapshot_hash])->assertStatus(409);
        DB::table('projects')->where('id',1)->update(['financial_account_mappings'=>json_encode(['payroll.salary_expense'=>101,'payroll.salary_payable'=>102])]);
        $this->actingAs(User::find(2))->postJson(route('employee-payroll.approve',$latest->id,false),['expected_snapshot'=>$latest->snapshot_hash])->assertStatus(409);
        $this->assertDatabaseCount('journal_vouchers',0);
        $this->assertDatabaseHas('employee_payroll_runs',['id'=>$latest->id,'status'=>'pending_approval']);
        DB::table('projects')->where('id',1)->update(['financial_account_mappings'=>json_encode(['payroll.salary_expense'=>101,'payroll.salary_payable'=>102,'payroll.deduction_credit'=>103])]);
        $this->postJson(route('employee-payroll.approve',$latest->id,false),['expected_snapshot'=>$latest->snapshot_hash])->assertRedirect();
        $journal=DB::table('journal_vouchers')->first();
        $this->assertDatabaseHas('journal_vouchers',['id'=>$journal->id,'type'=>'JV','status'=>'approved','total_debit'=>50000,'total_credit'=>50000]);
        $this->assertDatabaseHas('journal_voucher_details',['journal_voucher_id'=>$journal->id,'account_id'=>101,'debit'=>50000,'credit'=>0]);
        $this->assertDatabaseHas('journal_voucher_details',['journal_voucher_id'=>$journal->id,'account_id'=>102,'debit'=>0,'credit'=>45000]);
        $this->assertDatabaseHas('journal_voucher_details',['journal_voucher_id'=>$journal->id,'account_id'=>103,'debit'=>0,'credit'=>5000]);
        $this->assertDatabaseCount('finance_posting_lines',3);$this->assertDatabaseCount('ledgers',3);
        $this->assertDatabaseCount('customer_ledger',0);
        $this->assertDatabaseHas('daily_voucher_approvals',['source_id'=>$journal->id,'voucher_type'=>'JV','status'=>'approved','decided_by'=>2]);
        self::assertSame((int)$journal->id,PayrollSalaryJournal::linkedId(1,(int)$latest->id));
        $this->postJson(route('employee-payroll.approve',$latest->id,false),['expected_snapshot'=>$latest->snapshot_hash])->assertRedirect();
        $this->assertDatabaseCount('journal_vouchers',1);$this->assertDatabaseCount('finance_posting_batches',1);
        $this->deleteJson(route('journal.voucher.delete',$journal->id,false))->assertStatus(409);
        $this->getJson(route('journal.voucher.edit',$journal->id,false))->assertStatus(409);
        try{(new \App\Services\Finance\VoucherLifecycleService())->reverse(1,'journal',(int)$journal->id,'salary-reversal-test-key','2026-12-01','Test blocked reversal',2);self::fail('Salary reversal not protected');}catch(\DomainException $e){self::assertStringContainsString('approved salary sheet',$e->getMessage());}
        $this->assertDatabaseCount('finance_posting_batches',1);
        try{\App\Services\Booking\DraftAdvanceProtection::journal(1,(int)$journal->id);self::fail('Salary journal not protected');}catch(\DomainException $e){self::assertStringContainsString('approved salary sheet',$e->getMessage());}
    }
    public function test_source_change_and_unauthorized_project_block_approval():void
    {
        $run=$this->prepare();
        DB::table('employee_attendance_records')->where('work_date','2026-11-02')->update(['punch_in'=>'2026-11-02 09:40:00']);
        $this->actingAs(User::find(2))->postJson(route('employee-payroll.approve',$run->id,false),['expected_snapshot'=>$run->snapshot_hash])->assertStatus(409);
        $this->actingAs(User::find(4))->withCookie('selected_action','2')->postJson(route('employee-payroll.approve',$run->id,false),['expected_snapshot'=>$run->snapshot_hash])->assertNotFound();
        $this->assertDatabaseCount('journal_vouchers',0);
    }
    public function test_late_imported_punch_blocks_approval_and_explicit_re_review_updates_source_evidence():void
    {
        $run=$this->prepare();
        DB::table('punches')->insert(['project_id'=>1,'employee_profile_id'=>10,'user_id'=>3,'punch_in'=>'2026-11-03 09:00:00','punch_out'=>'2026-11-03 17:00:00']);
        $this->actingAs(User::find(2))->postJson(route('employee-payroll.approve',$run->id,false),['expected_snapshot'=>$run->snapshot_hash])->assertStatus(409);
        $record=DB::table('employee_attendance_records')->where('work_date','2026-11-03')->first();
        $this->patchJson(route('employee-attendance.review',$record->id,false),['status'=>'absent','reason'=>'Conflicting status'])->assertStatus(422);
        $this->patchJson(route('employee-attendance.review',$record->id,false),['status'=>'present','refresh_machine'=>true,'reason'=>'Verified latest biometric evidence'])->assertRedirect();
        $this->assertDatabaseHas('employee_attendance_records',['id'=>$record->id,'status'=>'present','punch_in'=>'2026-11-03 09:00:00']);
        $this->assertDatabaseHas('employee_attendance_audits',['employee_attendance_record_id'=>$record->id,'action'=>'status_reviewed']);
        $this->assertDatabaseCount('journal_vouchers',0);
    }
    public function test_revoked_preparer_does_not_schedule_and_no_fine_policy_is_backdated():void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-01 09:00:00',config('app.timezone')));
        $this->actingAs(User::find(1))->withCookie('selected_action','1')->postJson(route('employee-payroll.project-policy.save',[],false),[
            'project_id'=>1,'effective_from'=>'2026-10-31','auto_prepare'=>1,'reason'=>'Backdated','late_method'=>'none','late_amount'=>'0.00',
            'early_method'=>'none','early_amount'=>'0.00','task_method'=>'none','task_amount'=>'0.00','absence_method'=>'employee','absence_amount'=>'0.00',
        ])->assertUnprocessable();
        $this->assertDatabaseCount('settings',0);
        $this->postJson(route('employee-payroll.project-policy.save',[],false),[
            'project_id'=>1,'effective_from'=>'2026-11-01','auto_prepare'=>1,'reason'=>'Automatic prepare','late_method'=>'none','late_amount'=>'0.00',
            'early_method'=>'none','early_amount'=>'0.00','task_method'=>'none','task_amount'=>'0.00','absence_method'=>'employee','absence_amount'=>'0.00',
        ])->assertOk();
        User::find(1)->revokePermissionTo('create payroll');
        $this->travelTo(CarbonImmutable::parse('2026-12-01 03:00:00',config('app.timezone')));
        self::assertSame(0,Artisan::call('payroll:prepare-month'));
        $this->assertDatabaseCount('employee_payroll_runs',0);
        $this->assertDatabaseCount('journal_vouchers',0);
    }

}
