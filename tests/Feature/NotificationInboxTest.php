<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\EmployeeTaskNotification;
use App\Services\Communication\NotificationInbox;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class NotificationInboxTest extends TestCase
{
    private User $actor;
    private bool $taskPermission = true;
    private bool $approvalPermission = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('projects', function (Blueprint $t) { $t->id(); $t->boolean('is_active'); $t->softDeletes(); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('project_id'); $t->integer('status_id'); $t->softDeletes(); });
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('guard_name'); });
        Schema::create('model_has_roles', function (Blueprint $t) { $t->unsignedBigInteger('role_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('notifications', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('type'); $t->morphs('notifiable'); $t->text('data'); $t->timestamp('read_at')->nullable(); $t->timestamps(); });
        Schema::create('employee_tasks', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('assigned_to'); $t->unsignedBigInteger('employee_profile_id')->nullable(); $t->softDeletes(); });
        Schema::create('employee_profiles', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('user_id'); });
        Schema::create('daily_voucher_approvals', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('assigned_approver_id'); $t->unsignedBigInteger('submitted_by'); });
        DB::table('projects')->insert([['id'=>1,'is_active'=>1],['id'=>2,'is_active'=>1]]);
        DB::table('users')->insert([['id'=>7,'project_id'=>1,'status_id'=>1],['id'=>8,'project_id'=>1,'status_id'=>1]]);
        DB::table('employee_tasks')->insert([['id'=>10,'project_id'=>1,'assigned_to'=>7],['id'=>11,'project_id'=>1,'assigned_to'=>8]]);
        DB::table('daily_voucher_approvals')->insert(['id'=>20,'project_id'=>1,'assigned_approver_id'=>7,'submitted_by'=>8]);
        $this->actor = User::query()->findOrFail(7);
        $gate = new \Illuminate\Auth\Access\Gate($this->app, fn () => $this->actor);
        $gate->before(fn ($user, $ability) => match ($ability) {
            'read employee task' => $this->taskPermission,
            'voucher approver' => $this->approvalPermission,
            default => false,
        });
        $this->app->instance(\Illuminate\Contracts\Auth\Access\Gate::class, $gate);
        Gate::clearResolvedInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
    }

    private function item(int $n, array $data = [], int $owner = 7, string $type = EmployeeTaskNotification::class): string
    {
        $id = sprintf('00000000-0000-4000-8000-%012d', $n);
        DB::table('notifications')->insert(['id'=>$id,'type'=>$type,'notifiable_type'=>$this->actor->getMorphClass(),
            'notifiable_id'=>$owner,'data'=>json_encode($data + ['project_id'=>1,'task_id'=>10,'title'=>'Fixture','message'=>'Test','url'=>'https://example.invalid']),
            'created_at'=>now(),'updated_at'=>now()]);
        return $id;
    }

    public function test_n01_authorized_count_and_pagination_ignore_foreign_and_unknown_rows(): void
    {
        for ($i=1;$i<=12;$i++) $this->item($i);
        $this->item(13, [], 8);
        $this->item(14, ['project_id'=>2]);
        $this->item(15, ['task_id'=>11]);
        $this->item(16, [], 7, 'Unknown');
        $this->item(17, ['approval_id'=>20], 7, 'App\\Notifications\\DailyVoucherApprovalRequested');
        $inbox = app(NotificationInbox::class);
        $page = $inbox->listing($this->actor,1,1,10,'all');
        $this->assertSame(13,$page['unread_count']);
        $this->assertCount(10,$page['data']);
        $this->assertSame(13,$page['total']);
        $this->assertCount(3,$inbox->listing($this->actor,1,2,10,'all')['data']);
        $this->assertStringNotContainsString('example.invalid',json_encode($page));
        $this->assertSame(13,$inbox->unreadCount($this->actor,1));
    }

    public function test_n01_read_unread_and_read_all_are_idempotent_and_scoped(): void
    {
        $id=$this->item(1);
        $foreign=$this->item(2,[],8);
        $this->item(3,['task_id'=>11]);
        $inbox=app(NotificationInbox::class);
        $inbox->update($this->actor,1,$id,true);
        $first=DB::table('notifications')->where('id',$id)->value('read_at');
        $this->assertNotNull($first);
        $inbox->update($this->actor,1,$id,true);
        $this->assertSame($first,DB::table('notifications')->where('id',$id)->value('read_at'));
        $this->assertSame(0,$inbox->unreadCount($this->actor,1));
        $inbox->update($this->actor,1,$id,false);
        $this->assertSame(1,$inbox->readAll($this->actor,1));
        $this->assertSame(0,$inbox->readAll($this->actor,1));
        $this->assertNull(DB::table('notifications')->where('id',$foreign)->value('read_at'));
    }

    public function test_n01_revoked_permissions_and_reassignment_hide_history_without_deletion(): void
    {
        $this->item(1);
        $this->item(2,['approval_id'=>20],7,'App\\Notifications\\DailyVoucherApprovalRequested');
        $inbox=app(NotificationInbox::class);
        $this->assertSame(2,$inbox->unreadCount($this->actor,1));
        $this->taskPermission=false;
        $this->approvalPermission=false;
        $this->assertSame(0,$inbox->unreadCount($this->actor,1));
        $this->taskPermission=true;
        DB::table('employee_tasks')->where('id',10)->update(['assigned_to'=>8]);
        $this->assertSame(0,$inbox->unreadCount($this->actor,1));
        $this->assertDatabaseCount('notifications',2);
    }

    public function test_n01_foreign_notification_mutation_denied(): void
    {
        $id=$this->item(1,[],8);
        try {
            app(NotificationInbox::class)->update($this->actor,1,$id,true);
            $this->fail('Expected denial');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(404,$e->getStatusCode());
        }
        $this->assertNull(DB::table('notifications')->where('id',$id)->value('read_at'));
    }

    public function test_n01_foreign_project_denied(): void
    {
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(NotificationInbox::class)->unreadCount($this->actor,2);
    }

    public function test_n01_inactive_actor_denied(): void
    {
        $this->actor->status_id=0;
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(NotificationInbox::class)->unreadCount($this->actor,1);
    }
}
