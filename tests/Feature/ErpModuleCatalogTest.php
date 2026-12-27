<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Assistant\ErpModuleCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class ErpModuleCatalogTest extends TestCase
{
    private User $owner;
    private User $employee;
    private User $manager;
    private ErpModuleCatalog $catalog;
    private array $grants = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('sqlite',config('database.default'));
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        Schema::create('projects',fn(Blueprint $t)=>[$t->id(),$t->string('project'),$t->boolean('is_active'),$t->softDeletes()]);
        Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');$t->string('email');$t->unsignedBigInteger('project_id');$t->integer('status_id');$t->timestamps();$t->softDeletes();});
        Schema::create('roles',fn(Blueprint $t)=>[$t->id(),$t->string('name'),$t->string('guard_name')]);
        Schema::create('model_has_roles',fn(Blueprint $t)=>[$t->unsignedBigInteger('role_id'),$t->string('model_type'),$t->unsignedBigInteger('model_id')]);
        Schema::create('permissions',fn(Blueprint $t)=>[$t->id(),$t->string('name'),$t->string('guard_name')]);
        Schema::create('model_has_permissions',fn(Blueprint $t)=>[$t->unsignedBigInteger('permission_id'),$t->string('model_type'),$t->unsignedBigInteger('model_id')]);
        Schema::create('role_has_permissions',fn(Blueprint $t)=>[$t->unsignedBigInteger('permission_id'),$t->unsignedBigInteger('role_id')]);
        DB::table('projects')->insert([
            ['id'=>1,'project'=>'A','is_active'=>1,'deleted_at'=>null],
            ['id'=>2,'project'=>'B','is_active'=>1,'deleted_at'=>null],
            ['id'=>3,'project'=>'Inactive','is_active'=>0,'deleted_at'=>null],
            ['id'=>4,'project'=>'Deleted','is_active'=>1,'deleted_at'=>now()],
        ]);
        DB::table('users')->insert([
            ['id'=>1,'name'=>'Owner','email'=>'owner@example.test','project_id'=>1,'status_id'=>1],
            ['id'=>2,'name'=>'Employee','email'=>'employee@example.test','project_id'=>1,'status_id'=>1],
            ['id'=>3,'name'=>'Manager','email'=>'manager@example.test','project_id'=>1,'status_id'=>1],
            ['id'=>4,'name'=>'Inactive','email'=>'inactive@example.test','project_id'=>1,'status_id'=>0],
            ['id'=>5,'name'=>'Legacy owner','email'=>'legacy@example.test','project_id'=>1,'status_id'=>1],
        ]);
        DB::table('roles')->insert([['id'=>1,'name'=>'superadmin','guard_name'=>'web'],['id'=>2,'name'=>'admin','guard_name'=>'web'],['id'=>3,'name'=>'super-admin','guard_name'=>'web']]);
        DB::table('model_has_roles')->insert([['role_id'=>1,'model_type'=>User::class,'model_id'=>1],['role_id'=>2,'model_type'=>User::class,'model_id'=>3],['role_id'=>3,'model_type'=>User::class,'model_id'=>5]]);
        DB::table('permissions')->insert(['id'=>1,'name'=>'assign lead','guard_name'=>'web']);
        $this->owner=User::findOrFail(1);$this->employee=User::findOrFail(2);$this->manager=User::findOrFail(3);
        // No automatic ability grants apart from this fixture owner's rights.
        $gate=new \Illuminate\Auth\Access\Gate($this->app,fn()=>$this->owner);
        $gate->before(fn($user,$ability)=>(int)$user->id===1||in_array($ability,$this->grants[(int)$user->id]??[],true));
        $this->app->instance(\Illuminate\Contracts\Auth\Access\Gate::class,$gate);
        Gate::clearResolvedInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
        request()->cookies->set('selected_action','1');
        config(['correspondence.enabled'=>true,'booking.lifecycle_enabled'=>true]);
        $this->catalog=app(ErpModuleCatalog::class);
    }

    private function denied(callable $fn, int $status=403, string $fragment='permission'): void
    {
        try {$fn();self::fail('Expected denial.');}
        catch(HttpExceptionInterface $e) {
            self::assertSame($status,$e->getStatusCode());
            self::assertStringContainsString($fragment,$e->getMessage());
        }
    }

    public function test_current_page_context_is_a_static_authorized_hint_not_a_url_or_filters(): void
    {
        $context=app(\App\Services\Assistant\ErpConversationContext::class);
        $this->grants[2]=['read attendance','finance cdr view'];
        self::assertSame(['key'=>'attendance.index','label'=>'Employee Attendance'],
            $context->currentModule($this->employee,1,'/admin/attendance?employee_id=345&personal=PRIVATE'));
        self::assertSame('finance.daily-vouchers.index.CDR',
            $context->currentModule($this->employee,1,'/admin/finance/daily-vouchers?type=CDR&account=PRIVATE')['key']);
        self::assertNull($context->currentModule($this->employee,1,'/admin/finance/daily-vouchers?type=CR'));
        self::assertNull($context->currentModule($this->employee,1,'/admin/users'));
        self::assertNull($context->currentModule($this->employee,1,'https://example.invalid/admin/attendance'));
        self::assertNull($context->currentModule($this->employee,2,'/admin/attendance'));
        self::assertNull($context->currentModule($this->employee,1,'/admin/../users'));
        self::assertNull($context->currentModule($this->employee,1,'/admin/attendance#private'));
        self::assertNull($context->currentModule($this->employee,1,'/admin/not-a-real-page'));
        self::assertSame('Which report should I open?', $context->clarification(['question'=>'Which report should I open?','fields'=>[]]));
        try{
            $context->clarification(['question'=>'Which report?', 'fields'=>['id'=>999]]);
            self::fail('Clarification smuggled executable fields.');
        }catch(\Illuminate\Validation\ValidationException $e){self::assertArrayHasKey('fields',$e->errors());}
    }

    public function test_actual_menu_destinations_exist_are_safe_gets_and_cover_sidebar(): void
    {
        $catalog=$this->catalog->catalog();
        $labels=$this->catalog->modelLabels();
        self::assertGreaterThanOrEqual(75,count($catalog));
        self::assertSame(array_keys($catalog),array_keys($labels));
        $routes=[];
        foreach($catalog as $key=>$definition) {
            $resolved=$this->catalog->resolve($this->owner,1,$key);
            self::assertSame($key,$resolved['key'],$key);
            self::assertSame($definition['route'],$resolved['route'],$key);
            self::assertStringStartsWith('/admin/',$resolved['url'],$key);
            self::assertNull(parse_url($resolved['url'],PHP_URL_HOST),$key);
            self::assertSame($definition['label'],$labels[$key]);
            self::assertSame(route($definition['route'],$definition['params'],false),$resolved['url'],$key);
            $routes[]=$resolved['route'];
        }
        preg_match_all("/(?<!->)\broute\('([^']+)'/",file_get_contents(resource_path('views/admin/layouts/sidebar-menu.blade.php')),$routeNames);
        self::assertSame([],array_values(array_diff(array_unique($routeNames[1]),array_unique($routes))));
    }

    public function test_employee_without_task_access_can_open_only_granted_own_project_pages(): void
    {
        $this->grants[2]=['read attendance','read lead','stock items view'];
        self::assertFalse($this->employee->can('read employee task'));
        self::assertSame(1,$this->catalog->project($this->employee));
        self::assertSame('/admin/attendance',$this->catalog->resolve($this->employee,1,'attendance.index')['url']);
        self::assertSame('/admin/crm/customers',$this->catalog->resolve($this->employee,1,'crm.customers.index')['url']);
        self::assertSame('/admin/stocks?definition=items',$this->catalog->resolve($this->employee,1,'stocks.index.items')['url']);
        $this->denied(fn()=>$this->catalog->resolve($this->employee,1,'employee-tasks.index'),403,'Employee Task Management');
        $this->denied(fn()=>$this->catalog->resolve($this->employee,1,'user.index'),403,'Users');
        $this->denied(fn()=>$this->catalog->resolve($this->employee,1,'stocks.index.parties'),403,'Stock Parties');
        $this->denied(fn()=>$this->catalog->resolve($this->employee,1,'finance.daily-vouchers.index.CDR'),403,'Cash Payment Voucher');
        $this->denied(fn()=>$this->catalog->resolve($this->employee,1,'crm.monitor.index'),403,'CRM AI Monitoring');
        $this->denied(fn()=>$this->catalog->resolve($this->employee,1,'crm.whatsapp.review'),403,'WhatsApp Reviews');
    }

    public function test_selected_project_is_reauthorized_even_for_model_supplied_project_values(): void
    {
        $this->grants[2]=['read attendance'];
        $this->denied(fn()=>$this->catalog->resolve($this->employee,2,'attendance.index'));
        request()->cookies->set('selected_action','2');
        $this->denied(fn()=>$this->catalog->resolve($this->employee,2,'attendance.index'),403,'authorized active project');
        self::assertSame('/admin/attendance',$this->catalog->resolve($this->owner,2,'attendance.index')['url']);
        $legacy=User::findOrFail(5);
        $this->grants[5]=['read employee task','read attendance'];
        self::assertSame(2,$this->catalog->project($legacy));
        self::assertSame('/admin/employee-tasks',$this->catalog->resolve($legacy,2,'employee-tasks.index')['url']);
        $this->denied(fn()=>$this->catalog->resolve($legacy,2,'attendance.index'),403,'Employee Attendance');
        foreach([3,4,0,999] as $id) {
            request()->cookies->set('selected_action',(string)$id);
            $this->denied(fn()=>$this->catalog->project($this->owner),403,'authorized active project');
        }
        request()->cookies->set('selected_action','1');
        $this->denied(fn()=>$this->catalog->project(User::findOrFail(4)),403,'not authorized');
    }

    public function test_specific_finance_voucher_and_creation_permissions_and_availability(): void
    {
        $this->grants[2]=['finance cdr view','finance jv view','finance bank-deposit view'];
        self::assertSame('/admin/finance/daily-vouchers?type=CDR',$this->catalog->resolve($this->employee,1,'finance.daily-vouchers.index.CDR')['url']);
        self::assertSame('/admin/finance/voucher/bank-transfer/deposit',$this->catalog->resolve($this->employee,1,'finance.voucher.transfer.workspace.deposit')['url']);
        $this->denied(fn()=>$this->catalog->resolve($this->employee,1,'finance.daily-vouchers.index.CR'),403,'Credit Voucher');
        $this->denied(fn()=>$this->catalog->resolve($this->employee,1,'finance.daily-vouchers.index'),403,'Voucher Directory');
        $this->denied(fn()=>$this->catalog->resolve($this->employee,1,'journal.voucher.create'),403,'New Journal Voucher Form');
        $this->denied(fn()=>$this->catalog->resolve($this->employee,1,'finance.voucher.transfer.workspace.withdrawal'),403,'Bank Withdrawal');
        Schema::create('project_voucher_availability',fn(Blueprint $t)=>[$t->unsignedBigInteger('project_id'),$t->string('series'),$t->boolean('is_active')]);
        DB::table('project_voucher_availability')->insert(['project_id'=>1,'series'=>'CDR','is_active'=>false]);
        request()->attributes->remove('s4.voucher.availability.1');
        $this->denied(fn()=>$this->catalog->resolve($this->employee,1,'finance.daily-vouchers.index.CDR'),403,'Cash Payment Voucher');
    }

    public function test_controller_role_guards_and_permission_and_or_groups_are_not_bypassed(): void
    {
        $this->grants[2]=['read setting','read employee','create employee task','finance directory view','read booking','view booking report','read dealer'];
        self::assertSame('/admin/employee-definitions',$this->catalog->resolve($this->employee,1,'employee-definitions.index')['url']);
        $this->denied(fn()=>$this->catalog->resolve($this->employee,1,'employee-task-recurrences.index'),403,'Repeat Setting');
        $this->denied(fn()=>$this->catalog->resolve($this->employee,1,'setting.index.employee-app-icon'),403,'Employee App Customization');
        $this->denied(fn()=>$this->catalog->resolve($this->employee,1,'setting.index.service-integrations'),403,'Service Integrations');
        $this->denied(fn()=>$this->catalog->resolve($this->employee,1,'setting.index.erp-assistant-settings'),403,'ERP AI Assistant Settings');
        self::assertSame('/admin/setting?tab=erp-assistant-settings',$this->catalog->resolve($this->owner,1,'setting.index.erp-assistant-settings')['url']);
        $this->grants[2][]='read labour';
        $this->denied(fn()=>$this->catalog->resolve($this->employee,1,'labours.index.attendance'),403,'Labour Attendance');
        $this->grants[2][]='read attendance';
        self::assertSame('/admin/labours?definition=attendance',$this->catalog->resolve($this->employee,1,'labours.index.attendance')['url']);
        $this->denied(fn()=>$this->catalog->resolve($this->employee,1,'finance.daily-vouchers.approvals.index'),403,'Voucher Approvals');
        $this->denied(fn()=>$this->catalog->resolve($this->employee,1,'booking.financial-dashboard'),403,'Financial Dashboard');
        $this->grants[2][]='read accounting';
        self::assertSame('/admin/booking/financial-dashboard',$this->catalog->resolve($this->employee,1,'booking.financial-dashboard')['url']);
        $this->grants[3]=['create employee task','read setting','finance directory view','voucher approver'];
        self::assertSame('/admin/employee-task-recurrences',$this->catalog->resolve($this->manager,1,'employee-task-recurrences.index')['url']);
        self::assertSame('/admin/finance/daily-vouchers/approvals',$this->catalog->resolve($this->manager,1,'finance.daily-vouchers.approvals.index')['url']);
        config(['correspondence.enabled'=>false]);
        $this->denied(fn()=>$this->catalog->resolve($this->owner,1,'correspondence.letters.page'),403,'Dispatch Register');
        config(['booking.lifecycle_enabled'=>false]);
        $this->denied(fn()=>$this->catalog->resolve($this->owner,1,'booking.drafts'),403,'Draft Bookings');
    }

    public function test_natural_navigation_never_matches_arbitrary_actions_or_unknown_routes(): void
    {
        self::assertSame('attendance.index',$this->catalog->matchDirect('Hi Robin, mujhy employee attendance dekhao.'));
        self::assertSame('finance.daily-vouchers.index.CDR',$this->catalog->matchDirect('Cash Payment Voucher open karo'));
        self::assertSame('booking.plot.recovery_list',$this->catalog->matchDirect('Please open Project Recovery report'));
        self::assertSame('employee-tasks.index',$this->catalog->matchDirect('task management open karu'));
        self::assertSame('employee-tasks.index',$this->catalog->matchDirect('task managment openguru'));
        self::assertSame('dashboard',$this->catalog->matchDirect('Show me dashboard.'));
        self::assertSame('dashboard',$this->catalog->matchDirect('I would like to open the dashboard'));
        foreach(['save employee attendance','delete tasks','do not open user directory','open /admin/user','open tasks then submit','open https://example.test', 'submit cash payment voucher','employee attendance'] as $command) {
            self::assertNull($this->catalog->matchDirect($command),$command);
        }
        foreach(['https://example.test','/admin/user','user.index?project=2','permission.reload','employee-tasks.store','booking.documents.print','notifications.index','crm.identity.reviews','erp-assistant.settings'] as $key) {
            $this->denied(fn()=>$this->catalog->resolve($this->owner,1,$key),422,'not supported');
        }
    }

    public function test_booking_and_receive_payment_navigate_to_canonical_workspaces(): void
    {
        $this->grants[2]=['read booking proposal'];
        self::assertSame('/admin/booking/workspace?tab=proposal',$this->catalog->resolve($this->employee,1,'booking.proposals.index')['url']);
        $this->denied(fn()=>$this->catalog->resolve($this->employee,1,'booking.plot.index'),403,'Plot Sales');
        $this->grants[2]=['read booking','finance plot-receipt view'];
        self::assertSame('/admin/booking/workspace?tab=sale',$this->catalog->resolve($this->employee,1,'booking.plot.index')['url']);
        self::assertSame('/admin/booking/workspace?tab=draft',$this->catalog->resolve($this->employee,1,'booking.drafts')['url']);
        self::assertSame('/admin/finance/voucher/plot-receipt',$this->catalog->resolve($this->employee,1,'finance.voucher.plot-receipt.workspace')['url']);
        self::assertSame('finance.voucher.plot-receipt.workspace',$this->catalog->matchDirect('receive payment open karo'));
        $context=app(\App\Services\Assistant\ErpConversationContext::class);
        self::assertSame('booking.drafts',$context->currentModule($this->employee,1,'/admin/booking/workspace?tab=draft')['key']);
        self::assertNull($context->currentModule($this->employee,1,'/admin/booking/workspace?tab=proposal'));
    }
}
