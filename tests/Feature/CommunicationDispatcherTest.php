<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Communication\CommunicationDispatcher;
use App\Services\Communication\CommunicationEvent;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CommunicationDispatcherTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('projects', function (Blueprint $table) {
            $table->id(); $table->boolean('is_active'); $table->softDeletes();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('project_id');
            $table->integer('status_id'); $table->softDeletes();
        });
        Schema::create('employee_tasks', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->unsignedBigInteger('employee_profile_id')->nullable();
            $table->string('title'); $table->string('status'); $table->softDeletes();
        });
        Schema::create('employee_profiles', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('user_id')->nullable(); $table->boolean('is_active');
        });
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary(); $table->string('type');
            $table->morphs('notifiable'); $table->text('data');
            $table->timestamp('read_at')->nullable(); $table->timestamps();
        });
        DB::table('projects')->insert(['id' => 1, 'is_active' => 1]);
        DB::table('users')->insert(['id' => 7, 'project_id' => 1, 'status_id' => 1]);
        DB::table('employee_tasks')->insert(['id' => 10, 'project_id' => 1, 'assigned_to' => 7,
            'title' => 'Fixture task', 'status' => 'new']);
        // Exercise the real Gate call without needing a full permissions fixture.
        $this->setPermission(true);
    }

    private function setPermission(bool $allowed): void
    {
        $gate = new \Illuminate\Auth\Access\Gate($this->app, fn () => null);
        $gate->before(fn (User $user, string $ability) => in_array($ability, ['read employee task', 'correspondence notice dispatch'], true) ? $allowed : null);
        $this->app->instance(\Illuminate\Contracts\Auth\Access\Gate::class, $gate);
        Gate::clearResolvedInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
    }

    private function dispatch(int $project = 1, int $task = 10): ?string
    {
        return app(CommunicationDispatcher::class)->dispatch(CommunicationEvent::TaskAssigned, $task, $project);
    }

    public function test_assignment_persists_existing_notification_payload(): void
    {
        $id = $this->dispatch();
        $this->assertNotNull($id);
        $row = DB::table('notifications')->where('id', $id)->first();
        $this->assertEquals(7, $row->notifiable_id);
        $data = json_decode($row->data, true, 512, JSON_THROW_ON_ERROR);
        $this->assertEquals(1, $data['project_id']);
        $this->assertEquals(10, $data['task_id']);
        $this->assertSame('task.assigned', $data['type']);
    }

    public function test_replay_does_not_reset_read_state(): void
    {
        $id = $this->dispatch();
        DB::table('notifications')->where('id', $id)->update(['read_at' => '2026-12-09 10:00:00']);
        $this->assertSame($id, $this->dispatch());
        $this->assertDatabaseCount('notifications', 1);
        $this->assertDatabaseHas('notifications', ['id' => $id, 'read_at' => '2026-12-09 10:00:00']);
    }

    public function test_wrong_source_project_is_rejected(): void
    {
        $this->expectException(ModelNotFoundException::class);
        $this->dispatch(2);
    }

    public function test_cross_project_recipient_is_skipped(): void
    {
        DB::table('users')->where('id', 7)->update(['project_id' => 2]);
        $this->assertNull($this->dispatch());
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_inactive_or_archived_recipient_is_skipped(): void
    {
        DB::table('users')->where('id', 7)->update(['status_id' => 0]);
        $this->assertNull($this->dispatch());
        DB::table('users')->where('id', 7)->update(['status_id' => 1, 'deleted_at' => now()]);
        $this->assertNull($this->dispatch());
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_missing_permission_is_skipped(): void
    {
        $this->setPermission(false);
        $this->assertNull($this->dispatch());
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_unlinked_or_mismatched_staff_is_skipped(): void
    {
        DB::table('employee_profiles')->insert(['id' => 9, 'project_id' => 1, 'user_id' => null, 'is_active' => 1]);
        DB::table('employee_tasks')->where('id', 10)->update(['employee_profile_id' => 9]);
        $this->assertNull($this->dispatch());
        DB::table('employee_profiles')->where('id', 9)->update(['user_id' => 7]);
        $this->assertNotNull($this->dispatch());
        $this->assertDatabaseCount('notifications', 1);
    }

    public function test_rollback_removes_notification_intent(): void
    {
        DB::beginTransaction();
        try {
            $this->assertNotNull($this->dispatch());
            $this->assertDatabaseCount('notifications', 1);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount('notifications', 0);
    }

    private function noticeFixture(): void
    {
        Schema::create('correspondence_letters', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('notice_booking_id')->nullable();
            $table->string('status'); $table->string('serial')->nullable(); $table->string('contact')->nullable();
        });
        (require database_path('migrations/2026_12_09_171000_create_whatsapp_outbox_table.php'))->up();
        DB::table('correspondence_letters')->insert(['id' => 11, 'project_id' => 1,
            'notice_booking_id' => 8, 'status' => 'Issued', 'serial' => 'N-1', 'contact' => '+923001234567']);
    }

    private function prepareNotice(int $project = 1, ?int $actor = 7): ?string
    {
        return app(CommunicationDispatcher::class)->dispatch(CommunicationEvent::NoticeWhatsAppRequested, 11, $project, $actor);
    }

    public function test_notice_prepares_only_and_replay_preserves_intent(): void
    {
        $this->noticeFixture();
        $id = $this->prepareNotice();
        $this->assertSame($id, $this->prepareNotice());
        $this->assertDatabaseCount('whatsapp_outbox', 1);
        $row = DB::table('whatsapp_outbox')->where('id', $id)->first();
        $this->assertSame('prepared', $row->status);
        $this->assertSame('+923001234567', $row->recipient_phone);
        $this->assertNull($row->provider_message_id);
        $this->assertTrue(json_decode($row->metadata, true)['delivery_blocked']);
    }

    public function test_notice_requires_authorized_actor(): void
    {
        $this->noticeFixture();
        $this->setPermission(false);
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $this->prepareNotice();
    }

    public function test_notice_cross_project_source_rejected(): void
    {
        $this->noticeFixture();
        DB::table('correspondence_letters')->where('id', 11)->update(['project_id' => 2]);
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('WHATSAPP_NOTICE_NOT_ISSUED');
        $this->prepareNotice();
    }

    public function test_notice_draft_rejected(): void
    {
        $this->noticeFixture();
        DB::table('correspondence_letters')->where('id', 11)->update(['status' => 'Draft']);
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('WHATSAPP_NOTICE_NOT_ISSUED');
        $this->prepareNotice();
    }

    public function test_notice_changed_contact_replay_rejected(): void
    {
        $this->noticeFixture();
        $this->prepareNotice();
        DB::table('correspondence_letters')->where('id', 11)->update(['contact' => '+923009876543']);
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('WHATSAPP_INTENT_CONFLICT');
        $this->prepareNotice();
    }

    public function test_notice_invalid_phone_rejected(): void
    {
        $this->noticeFixture();
        DB::table('correspondence_letters')->where('id', 11)->update(['contact' => 'invalid']);
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('WHATSAPP_PHONE_NOT_NORMALIZED');
        $this->prepareNotice();
    }

    public function test_notice_intent_rolls_back(): void
    {
        $this->noticeFixture();
        DB::beginTransaction();
        try {
            $this->assertNotNull($this->prepareNotice());
            $this->assertDatabaseCount('whatsapp_outbox', 1);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount('whatsapp_outbox', 0);
    }
}
