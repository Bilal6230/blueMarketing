<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Communication\CommunicationDispatcher;
use App\Services\Communication\CommunicationEvent;
use App\Services\Communication\WhatsAppOutboxReliability;
use App\Services\Communication\WhatsAppConfiguration;
use App\Services\Communication\WhatsAppOutboxTransport;
use App\Services\Communication\WhatsAppService;
use App\Services\Communication\WhatsAppOutbox;
use App\Services\Communication\WhatsAppManualDispatch;
use App\Services\Communication\WhatsAppNoticeBatch;
use App\Services\Correspondence\PrintSnapshot;
use Illuminate\Support\Facades\Storage;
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
        config(['communication.whatsapp' => [
            'enabled' => false, 'api_enabled' => false, 'mode' => 'free',
            'default_country_code' => '+92', 'project_overrides' => '{}', 'api' => [],
        ]]);
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('projects', function (Blueprint $table) {
            $table->id(); $table->boolean('is_active'); $table->softDeletes();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('project_id');
            $table->integer('status_id'); $table->softDeletes();
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id(); $table->string('name'); $table->string('guard_name'); $table->timestamps();
        });
        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id'); $table->string('model_type'); $table->unsignedBigInteger('model_id');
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
        $gate->before(fn (User $user, string $ability) => in_array($ability, ['read employee task', 'correspondence notice dispatch', 'correspondence notice print', 'update lead'], true) ? $allowed : null);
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
        Schema::create('leads', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('project_id'); $table->boolean('is_active');
            $table->string('mobile_number')->nullable(); $table->string('phone_number')->nullable(); $table->softDeletes();
        });
        Schema::create('bookings', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('project_id'); $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('plot_id');
            $table->string('status'); $table->string('cancel_status'); $table->string('lifecycle_status')->nullable();
            $table->softDeletes();
        });
        (require database_path('migrations/2026_12_09_190000_create_whatsapp_consent_events_table.php'))->up();
        DB::table('leads')->insert(['id' => 20, 'project_id' => 1, 'is_active' => 1,
            'mobile_number' => '03001234567']);
        foreach ([8, 9] as $bookingId) {
            DB::table('bookings')->insert(['id' => $bookingId, 'project_id' => 1, 'customer_id' => 20, 'plot_id' => $bookingId + 100,
                'status' => 'active', 'cancel_status' => '0']);
        }
        Schema::create('correspondence_letters', function (Blueprint $table) {
            $table->id(); $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('notice_booking_id')->nullable();
            $table->string('status'); $table->string('serial')->nullable(); $table->string('contact')->nullable();
            $table->string('snapshot')->nullable(); $table->text('events')->nullable(); $table->text('notice_data')->nullable();
        });
        Storage::fake('local');
        (require database_path('migrations/2026_12_09_171000_create_whatsapp_outbox_table.php'))->up();
        DB::table('correspondence_letters')->insert(['id' => 11, 'project_id' => 1,
            'notice_booking_id' => 8, 'status' => 'Generated', 'serial' => 'N-1', 'contact' => '+923001234567',
            'notice_data' => $this->recipientData(8)]);
    }

    private function recipientData(int $bookingId): string
    {
        return json_encode(['financial' => ['booking_id' => $bookingId, 'plot_id' => $bookingId + 100],
            'recipient_identity' => ['customer_id' => 20, 'booking_id' => $bookingId, 'plot_id' => $bookingId + 100]], JSON_THROW_ON_ERROR);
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

    private function queuedNotice(): int
    {
        $this->noticeFixture();
        $id = (int) $this->prepareNotice();
        $this->bindFixtureSnapshot(11, $id);
        // Simulate a future approved test intent with durable fixture consent; no provider call.
        $this->enableFixtureApi();
        app(WhatsAppService::class)->recordConsent(1, 20, 7, true, 'fixture-consent-1', '+923001234567');
        DB::table('whatsapp_outbox')->where('id', $id)->update([
            'mode' => 'api', 'status' => 'queued', 'provider_account_id' => '123456789',
            'metadata' => json_encode(['delivery_blocked' => false, 'consent_verified' => true,
                'recipient_identity' => json_decode($this->recipientData(8), true)['recipient_identity']], JSON_THROW_ON_ERROR),
        ]);
        return $id;
    }

    private function reliability(): WhatsAppOutboxReliability
    {
        return app(WhatsAppOutboxReliability::class);
    }

    public function test_transport_direct_call_cannot_bypass_permission(): void
    {
        $this->noticeFixture();
        $this->setPermission(false);
        try {
            app(WhatsAppOutboxTransport::class)->prepare(1, 11, 7);
            $this->fail('Expected authorization failure');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->assertDatabaseCount('whatsapp_outbox', 0);
        }
    }

    public function test_transport_direct_call_rejects_supplied_contact_mismatch(): void
    {
        $this->noticeFixture();
        try {
            app(WhatsAppOutboxTransport::class)->prepare(1, 11, 7, '+923009876543', 'N-1');
            $this->fail('Expected source mismatch');
        } catch (\DomainException $exception) {
            $this->assertSame('WHATSAPP_SOURCE_MISMATCH', $exception->getMessage());
            $this->assertDatabaseCount('whatsapp_outbox', 0);
        }
    }

    public function test_transport_direct_call_rejects_inactive_project(): void
    {
        $this->noticeFixture();
        DB::table('projects')->where('id', 1)->update(['is_active' => 0]);
        try {
            app(WhatsAppOutboxTransport::class)->prepare(1, 11, 7);
            $this->fail('Expected authorization failure');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->assertDatabaseCount('whatsapp_outbox', 0);
        }
    }

    public function test_worker_disabled_and_free_prepared_intent_is_not_claimable(): void
    {
        $this->noticeFixture();
        $id = (int) $this->prepareNotice();
        $this->assertNull($this->reliability()->claim(1, $id));
        $this->enableFixtureApi();
        $this->assertNull($this->reliability()->claim(1, $id));
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'prepared', 'attempts' => 0]);
    }

    public function test_worker_requires_enabled_config_and_consent_markers(): void
    {
        $id = $this->queuedNotice();
        config(['communication.whatsapp.api_enabled' => false]);
        $this->assertNull($this->reliability()->claim(1, $id));
        config(['communication.whatsapp.api_enabled' => true]);
        DB::table('whatsapp_outbox')->where('id', $id)->update(['metadata' => '{"delivery_blocked":false,"consent_verified":false}']);
        $this->assertNull($this->reliability()->claim(1, $id));
        DB::table('whatsapp_outbox')->where('id', $id)->update(['metadata' => '{"delivery_blocked":true,"consent_verified":true}']);
        $this->assertNull($this->reliability()->claim(1, $id));
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'attempts' => 0]);
    }

    public function test_worker_requires_due_schedule_and_retry_time(): void
    {
        $id = $this->queuedNotice();
        DB::table('whatsapp_outbox')->where('id', $id)->update(['scheduled_at' => now('UTC')->addMinutes(5)]);
        $this->assertNull($this->reliability()->claim(1, $id));
        DB::table('whatsapp_outbox')->where('id', $id)->update([
            'scheduled_at' => now('UTC')->subMinute(), 'next_attempt_at' => now('UTC')->addMinute(),
        ]);
        $this->assertNull($this->reliability()->claim(1, $id));
        DB::table('whatsapp_outbox')->where('id', $id)->update(['next_attempt_at' => now('UTC')->subSecond()]);
        $this->assertNotNull($this->reliability()->claim(1, $id));
    }

    public function test_worker_claim_is_single_use_and_project_scoped(): void
    {
        $id = $this->queuedNotice();
        DB::table('projects')->insert(['id' => 2, 'is_active' => 1]);
        $worker = $this->reliability();
        $this->assertNull($worker->claim(2, $id));
        $token = $worker->claim(1, $id);
        $this->assertNotNull($token);
        $this->assertNull($worker->claim(1, $id));
        $this->assertFalse($worker->beginRequest(2, $id, $token));
        $this->assertFalse($worker->beginRequest(1, $id, 'wrong-token'));
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'sending', 'attempts' => 1, 'claim_token' => $token]);
    }

    public function test_worker_request_boundary_prevents_duplicate_request_and_blind_retry(): void
    {
        $id = $this->queuedNotice();
        $worker = $this->reliability();
        $token = $worker->claim(1, $id);
        $this->assertNotNull($token);
        $this->assertFalse($worker->accepted(1, $id, $token, 'wamid.fixture'));
        $this->assertTrue($worker->beginRequest(1, $id, $token));
        $this->assertFalse($worker->beginRequest(1, $id, $token));
        $this->assertFalse($worker->retryBeforeRequest(1, $id, $token));
        $this->assertTrue($worker->accepted(1, $id, $token, 'wamid.fixture'));
        $this->assertFalse($worker->accepted(1, $id, $token, 'wamid.fixture'));
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'accepted',
            'provider_message_id' => 'wamid.fixture', 'claim_token' => null, 'sent_at' => null, 'delivered_at' => null]);
    }

    public function test_worker_retry_is_bounded_and_delayed_before_request(): void
    {
        $id = $this->queuedNotice();
        $worker = $this->reliability();
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $token = $worker->claim(1, $id);
            $this->assertNotNull($token);
            $this->assertTrue($worker->retryBeforeRequest(1, $id, $token));
            $row = DB::table('whatsapp_outbox')->where('id', $id)->first();
            $this->assertEquals($attempt, $row->attempts);
            $this->assertSame('PRE_REQUEST_FAILURE', $row->last_error);
            $this->assertNull($row->claim_token);
            if ($attempt < 3) {
                $this->assertSame('queued', $row->status);
                $this->assertNotNull($row->next_attempt_at);
                $this->assertNull($worker->claim(1, $id));
                DB::table('whatsapp_outbox')->where('id', $id)->update(['next_attempt_at' => now('UTC')->subSecond()]);
            } else {
                $this->assertSame('failed', $row->status);
                $this->assertNull($row->next_attempt_at);
            }
        }
        $this->assertNull($worker->claim(1, $id));
    }

    public function test_worker_expired_lease_becomes_uncertain_not_retryable(): void
    {
        $id = $this->queuedNotice();
        $worker = $this->reliability();
        $token = $worker->claim(1, $id);
        $this->assertNotNull($token);
        $this->assertFalse($worker->recoverExpired(1, $id));
        DB::table('whatsapp_outbox')->where('id', $id)->update(['claimed_until' => now('UTC')->subSecond()]);
        $this->assertFalse($worker->beginRequest(1, $id, $token));
        $this->assertFalse($worker->retryBeforeRequest(1, $id, $token));
        $this->assertTrue($worker->recoverExpired(1, $id));
        $this->assertFalse($worker->recoverExpired(1, $id));
        $this->assertNull($worker->claim(1, $id));
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'uncertain',
            'last_error' => 'WORKER_LEASE_EXPIRED', 'claim_token' => null]);
    }

    public function test_worker_uncertain_outcome_cannot_be_automatically_reclaimed(): void
    {
        $id = $this->queuedNotice();
        $worker = $this->reliability();
        $token = $worker->claim(1, $id);
        $this->assertNotNull($token);
        $this->assertTrue($worker->beginRequest(1, $id, $token));
        $this->assertTrue($worker->uncertain(1, $id, $token));
        $this->assertNull($worker->claim(1, $id));
        // An erroneous future status reset must not erase the request-start evidence.
        DB::table('whatsapp_outbox')->where('id', $id)->update(['status' => 'queued']);
        $this->assertNull($worker->claim(1, $id));
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'last_error' => 'PROVIDER_OUTCOME_UNKNOWN', 'attempts' => 1]);
    }

    public function test_worker_rejects_uncommitted_transaction(): void
    {
        $id = $this->queuedNotice();
        DB::beginTransaction();
        try {
            $this->reliability()->claim(1, $id);
            $this->fail('Expected committed-transaction guard');
        } catch (\LogicException $exception) {
            $this->assertSame('WHATSAPP_WORKER_REQUIRES_COMMITTED_TRANSACTION', $exception->getMessage());
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'queued', 'attempts' => 0]);
    }

    public function test_worker_rechecks_permission_before_request(): void
    {
        $id = $this->queuedNotice();
        $worker = $this->reliability();
        $token = $worker->claim(1, $id);
        $this->assertNotNull($token);
        $this->setPermission(false);
        $this->assertFalse($worker->beginRequest(1, $id, $token));
        $this->assertTrue($worker->retryBeforeRequest(1, $id, $token));
    }

    public function test_worker_rechecks_notice_contact_before_request(): void
    {
        $id = $this->queuedNotice();
        $worker = $this->reliability();
        $token = $worker->claim(1, $id);
        $this->assertNotNull($token);
        DB::table('correspondence_letters')->where('id', 11)->update(['contact' => '+923009876543']);
        $this->assertFalse($worker->beginRequest(1, $id, $token));
    }

    public function test_worker_provider_identity_conflict_is_sanitized(): void
    {
        $id = $this->queuedNotice();
        $worker = $this->reliability();
        $token = $worker->claim(1, $id);
        $this->assertNotNull($token);
        $this->assertTrue($worker->beginRequest(1, $id, $token));
        $this->assertTrue($worker->accepted(1, $id, $token, 'wamid.fixture'));
        DB::table('correspondence_letters')->insert(['id' => 12, 'project_id' => 1,
            'notice_booking_id' => 9, 'status' => 'Generated', 'serial' => 'N-2', 'contact' => '+923001234567',
            'notice_data' => $this->recipientData(9)]);
        $second = (int) app(CommunicationDispatcher::class)->dispatch(CommunicationEvent::NoticeWhatsAppRequested, 12, 1, 7);
        $this->bindFixtureSnapshot(12, $second);
        DB::table('whatsapp_outbox')->where('id', $second)->update([
            'mode' => 'api', 'status' => 'queued', 'provider_account_id' => '123456789',
            'metadata' => json_encode(['delivery_blocked' => false, 'consent_verified' => true,
                'recipient_identity' => json_decode($this->recipientData(9), true)['recipient_identity']], JSON_THROW_ON_ERROR),
        ]);
        $token = $worker->claim(1, $second);
        $this->assertNotNull($token);
        $this->assertTrue($worker->beginRequest(1, $second, $token));
        try {
            $worker->accepted(1, $second, $token, 'wamid.fixture');
            $this->fail('Expected provider identity conflict');
        } catch (\DomainException $exception) {
            $this->assertSame('WHATSAPP_PROVIDER_ID_CONFLICT', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
        }
        $this->assertTrue($worker->uncertain(1, $second, $token));
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'accepted']);
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $second, 'status' => 'uncertain', 'provider_message_id' => null]);
    }

    private function enableFixtureApi(): void
    {
        config([
            'communication.whatsapp.enabled' => true,
            'communication.whatsapp.api_enabled' => true,
            'communication.whatsapp.project_overrides' => '{"1":{"mode":"api","allow_api":true}}',
            'communication.whatsapp.api' => [
                'business_account_id' => '123456789', 'phone_number_id' => '987654321',
                'graph_version' => 'v99.0', 'access_token' => 'fixture-token',
                'app_secret' => 'fixture-secret', 'webhook_verify_token' => 'fixture-verify',
            ],
        ]);
    }

    public function test_configuration_is_disabled_by_default(): void
    {
        $status = app(WhatsAppConfiguration::class)->status(1);
        $this->assertTrue($status['configuration_valid']);
        $this->assertFalse($status['enabled']);
        $this->assertSame('free', $status['mode']);
        $this->assertFalse($status['api_ready']);
    }

    public function test_configuration_project_overrides_are_isolated(): void
    {
        $this->enableFixtureApi();
        $configuration = app(WhatsAppConfiguration::class);
        $this->assertTrue($configuration->allowsApi(1, '123456789'));
        $this->assertFalse($configuration->allowsApi(2, '123456789'));
        $this->assertSame('free', $configuration->status(2)['mode']);
        config(['communication.whatsapp.project_overrides' => '{"1":{"enabled":false,"mode":"api","allow_api":true},"2":{"default_country_code":"+44"}}']);
        $this->assertFalse($configuration->status(1)['enabled']);
        $this->assertSame('+44', $configuration->status(2)['default_country_code']);
    }

    public function test_configuration_master_switch_cannot_be_overridden(): void
    {
        $this->enableFixtureApi();
        config(['communication.whatsapp.enabled' => false,
            'communication.whatsapp.project_overrides' => '{"1":{"enabled":true,"mode":"api","allow_api":true}}']);
        $this->assertFalse(app(WhatsAppConfiguration::class)->allowsApi(1, '123456789'));
    }

    public function test_configuration_rejects_malformed_or_unknown_overrides(): void
    {
        $this->enableFixtureApi();
        foreach (['{', '[]', '{"01":{}}', '{"1":{"allow_api":"true"}}',
            '{"1":{"access_token":"fixture-secret"}}', '{"1":{"mode":"invalid"}}'] as $raw) {
            config(['communication.whatsapp.project_overrides' => $raw]);
            $status = app(WhatsAppConfiguration::class)->status(1);
            $this->assertFalse($status['configuration_valid']);
            $this->assertFalse($status['api_ready']);
        }
    }

    public function test_configuration_requires_explicit_project_api_opt_in(): void
    {
        $this->enableFixtureApi();
        config(['communication.whatsapp.mode' => 'api', 'communication.whatsapp.project_overrides' => '{}']);
        $this->assertFalse(app(WhatsAppConfiguration::class)->status(1)['api_ready']);
    }

    public function test_configuration_missing_credentials_and_wrong_account_are_rejected(): void
    {
        $this->enableFixtureApi();
        $configuration = app(WhatsAppConfiguration::class);
        $this->assertFalse($configuration->allowsApi(1, '999999'));
        config(['communication.whatsapp.api.access_token' => '']);
        $this->assertFalse($configuration->allowsApi(1, '123456789'));
    }

    public function test_configuration_status_does_not_expose_credentials(): void
    {
        $this->enableFixtureApi();
        $status = app(WhatsAppConfiguration::class)->status(1);
        $this->assertTrue($status['api_ready']);
        $this->assertSame(['configuration_valid', 'enabled', 'mode', 'default_country_code', 'api_ready'], array_keys($status));
        $this->assertStringNotContainsString('fixture-', json_encode($status, JSON_THROW_ON_ERROR));
    }

    public function test_configuration_applies_to_new_intent_without_unblocking_delivery(): void
    {
        $this->noticeFixture();
        $this->enableFixtureApi();
        $id = (int) $this->prepareNotice();
        $row = DB::table('whatsapp_outbox')->where('id', $id)->first();
        $this->assertSame('api', $row->mode);
        $this->assertSame('prepared', $row->status);
        $this->assertTrue(json_decode($row->metadata, true)['delivery_blocked']);
        $this->assertNull($this->reliability()->claim(1, $id));
        config(['communication.whatsapp.enabled' => false]);
        $this->assertSame((string) $id, (string) $this->prepareNotice());
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'mode' => 'api', 'status' => 'prepared']);
    }

    public function test_configuration_account_binding_is_rechecked_before_request(): void
    {
        $id = $this->queuedNotice();
        $worker = $this->reliability();
        $token = $worker->claim(1, $id);
        $this->assertNotNull($token);
        config(['communication.whatsapp.api.business_account_id' => '555555']);
        $this->assertFalse($worker->beginRequest(1, $id, $token));
        $this->assertTrue($worker->retryBeforeRequest(1, $id, $token));
    }

    public function test_configuration_project_disable_is_rechecked_before_request(): void
    {
        $id = $this->queuedNotice();
        $worker = $this->reliability();
        $token = $worker->claim(1, $id);
        $this->assertNotNull($token);
        config(['communication.whatsapp.project_overrides' => '{"1":{"enabled":false,"mode":"api","allow_api":true}}']);
        $this->assertFalse($worker->beginRequest(1, $id, $token));
        $this->assertTrue($worker->retryBeforeRequest(1, $id, $token));
    }

    public function test_w02_normalizes_international_and_unambiguous_local_phones(): void
    {
        $service = app(WhatsAppService::class);
        foreach (['03001234567', '(0300) 123-4567', '0092 3001234567', '+92 300-1234567'] as $raw) {
            $this->assertSame('+923001234567', $service->normalizePhone(1, $raw));
        }
        $this->assertSame('+441234567890', $service->normalizePhone(1, '+441234567890'));
        foreach (['', '+0', '+9203001234567', '03001234567 / 03001234568',
            '923001234567', '++923001234567', '((0300))1234567', '+923001234567 ext 1'] as $raw) {
            try {
                $service->normalizePhone(1, $raw);
                $this->fail('Expected invalid phone denial');
            } catch (\DomainException $exception) {
                $this->assertSame('WHATSAPP_PHONE_NOT_NORMALIZED', $exception->getMessage());
            }
        }
        config(['communication.whatsapp.project_overrides' => '{"1":{"default_country_code":"+44"}}']);
        $this->expectExceptionMessage('WHATSAPP_PHONE_NOT_NORMALIZED');
        $service->normalizePhone(1, '03001234567');
    }

    public function test_w02_template_and_language_are_allowlisted(): void
    {
        $service = app(WhatsAppService::class);
        $this->assertSame(CommunicationEvent::NoticeWhatsAppRequested->message('N-1'),
            $service->renderTemplate('notice_issued', 'en', 'N-1'));
        foreach ([['marketing', 'en', 'N-1'], ['notice_issued', 'ur', 'N-1'],
            ['notice_issued', 'en', "N-1\n"]] as $args) {
            try {
                $service->renderTemplate(...$args);
                $this->fail('Expected unapproved template denial');
            } catch (\DomainException $exception) {
                $this->assertContains($exception->getMessage(),
                    ['WHATSAPP_TEMPLATE_NOT_ALLOWED', 'WHATSAPP_TEMPLATE_VARIABLE_INVALID']);
            }
        }
    }

    public function test_w02_prepared_notice_is_normalized_but_stays_blocked(): void
    {
        $this->noticeFixture();
        DB::table('correspondence_letters')->where('id', 11)->update(['contact' => '0300-1234567']);
        $id = $this->prepareNotice();
        DB::table('correspondence_letters')->where('id', 11)->update(['contact' => '+923001234567']);
        $this->assertSame($id, $this->prepareNotice());
        $row = DB::table('whatsapp_outbox')->where('id', $id)->first();
        $this->assertSame('+923001234567', $row->recipient_phone);
        $this->assertSame('prepared', $row->status);
        $meta = json_decode($row->metadata, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('notice_issued', $meta['template']);
        $this->assertSame('en', $meta['language']);
        $this->assertFalse($meta['consent_verified']);
        $this->assertTrue($meta['delivery_blocked']);
        $this->assertDatabaseCount('whatsapp_outbox', 1);
    }

    public function test_w02_consent_requires_project_and_crm_permission(): void
    {
        $this->noticeFixture();
        $service = app(WhatsAppService::class);
        $this->setPermission(false);
        try {
            $service->recordConsent(1, 20, 7, true, 'fixture-evidence', '03001234567');
            $this->fail('Expected permission denial');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->assertDatabaseCount('whatsapp_consent_events', 0);
        }
        $this->setPermission(true);
        DB::table('leads')->where('id', 20)->update(['project_id' => 2]);
        try {
            $service->recordConsent(1, 20, 7, true, 'fixture-evidence', '03001234567');
            $this->fail('Expected cross-project denial');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->assertDatabaseCount('whatsapp_consent_events', 0);
        }
    }

    public function test_w02_consent_requires_explicit_evidence_and_current_phone(): void
    {
        $this->noticeFixture();
        $service = app(WhatsAppService::class);
        foreach ([['', '03001234567', 'WHATSAPP_CONSENT_EVIDENCE_INVALID'],
            ['fixture-evidence', null, 'WHATSAPP_CONSENT_EVIDENCE_INVALID'],
            ['fixture-evidence', '+923009876543', 'WHATSAPP_CONSENT_PHONE_MISMATCH']] as [$evidence, $phone, $error]) {
            try {
                $service->recordConsent(1, 20, 7, true, $evidence, $phone);
                $this->fail('Expected consent denial');
            } catch (\DomainException $exception) {
                $this->assertSame($error, $exception->getMessage());
            }
        }
        $this->assertDatabaseCount('whatsapp_consent_events', 0);
    }

    public function test_w02_consent_history_is_rollback_safe_and_replay_does_not_regrant(): void
    {
        $this->noticeFixture();
        $service = app(WhatsAppService::class);
        DB::beginTransaction();
        try {
            $service->recordConsent(1, 20, 7, true, 'fixture-rollback', '03001234567');
            $this->assertDatabaseCount('whatsapp_consent_events', 1);
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount('whatsapp_consent_events', 0);
        $grant = $service->recordConsent(1, 20, 7, true, 'fixture-grant', '03001234567');
        $withdrawal = $service->recordConsent(1, 20, 7, false, 'fixture-withdrawal');
        $this->assertGreaterThan($grant, $withdrawal);
        $this->assertSame($grant, $service->recordConsent(1, 20, 7, true, 'fixture-grant', '+923001234567'));
        $this->assertDatabaseCount('whatsapp_consent_events', 2);
        $this->assertDatabaseHas('whatsapp_consent_events', ['id' => $withdrawal, 'opted_in' => 0,
            'recorded_by' => 7, 'customer_id' => 20, 'project_id' => 1, 'phone' => null]);
        $this->assertNotNull(DB::table('whatsapp_consent_events')->where('id', $grant)->value('recorded_at'));
        $this->expectExceptionMessage('WHATSAPP_CONSENT_EVIDENCE_CONFLICT');
        $service->recordConsent(1, 20, 7, false, 'fixture-grant');
    }

    public function test_w02_outbox_markers_cannot_replace_durable_consent(): void
    {
        $this->noticeFixture();
        $id = (int) $this->prepareNotice();
        $this->enableFixtureApi();
        $this->bindFixtureSnapshot(11, $id);
        DB::table('whatsapp_outbox')->where('id', $id)->update([
            'mode' => 'api', 'status' => 'queued', 'provider_account_id' => '123456789',
            'metadata' => json_encode(['delivery_blocked' => false, 'consent_verified' => true,
                'recipient_identity' => json_decode($this->recipientData(8), true)['recipient_identity']], JSON_THROW_ON_ERROR),
        ]);
        $this->assertNull($this->reliability()->claim(1, $id));
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'attempts' => 0, 'status' => 'queued']);
    }

    public function test_w02_optout_blocks_claim_until_new_evidence(): void
    {
        $id = $this->queuedNotice();
        $service = app(WhatsAppService::class);
        $service->recordConsent(1, 20, 7, false, 'fixture-withdrawal');
        $service->recordConsent(1, 20, 7, true, 'fixture-consent-1', '03001234567');
        $this->assertNull($this->reliability()->claim(1, $id));
        $service->recordConsent(1, 20, 7, true, 'fixture-new-consent', '03001234567');
        $this->assertNotNull($this->reliability()->claim(1, $id));
    }

    public function test_w02_optout_after_claim_blocks_request_boundary(): void
    {
        $id = $this->queuedNotice();
        $token = $this->reliability()->claim(1, $id);
        $this->assertNotNull($token);
        app(WhatsAppService::class)->recordConsent(1, 20, 7, false, 'fixture-withdrawal');
        $this->assertFalse($this->reliability()->beginRequest(1, $id, $token));
        $this->assertTrue($this->reliability()->retryBeforeRequest(1, $id, $token));
    }

    public function test_w02_current_customer_contact_and_booking_are_rechecked(): void
    {
        $id = $this->queuedNotice();
        $token = $this->reliability()->claim(1, $id);
        $this->assertNotNull($token);
        DB::table('leads')->where('id', 20)->update(['mobile_number' => '03009876543']);
        $this->assertFalse($this->reliability()->beginRequest(1, $id, $token));
        DB::table('leads')->where('id', 20)->update(['mobile_number' => '03001234567']);
        DB::table('bookings')->where('id', 8)->update(['cancel_status' => '1']);
        $this->assertFalse($this->reliability()->beginRequest(1, $id, $token));
        $this->assertTrue($this->reliability()->retryBeforeRequest(1, $id, $token));
    }

    public function test_w02_consent_migration_refuses_to_drop_recorded_history(): void
    {
        $this->noticeFixture();
        app(WhatsAppService::class)->recordConsent(1, 20, 7, false, 'fixture-withdrawal');
        $migration = require database_path('migrations/2026_12_09_190000_create_whatsapp_consent_events_table.php');
        try {
            $migration->down();
            $this->fail('Expected protected rollback');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Cannot roll back recorded WhatsApp consent history.', $exception->getMessage());
            $this->assertDatabaseCount('whatsapp_consent_events', 1);
        }
    }

    private function fixtureSnapshot(int $noticeId, string $kind = 'private', int $count = 1): string
    {
        $snapshot = PrintSnapshot::save(1, "%PDF-1.7\nfixture ".$noticeId,
            ['size' => 'a4', 'top' => 35, 'right' => 20, 'bottom' => 25, 'left' => 20],
            '<p>Fixture</p>', $kind);
        DB::table('correspondence_letters')->where('id', $noticeId)->update([
            'snapshot' => $snapshot,
            'events' => json_encode([['action' => 'PDF created', 'details' => ['snapshot' => $snapshot, 'count' => $count]]]),
        ]);
        return $snapshot;
    }

    private function bindFixtureSnapshot(int $noticeId, int $id): string
    {
        $snapshot = $this->fixtureSnapshot($noticeId);
        app(WhatsAppOutbox::class)->configurePrepared(1, $id, 7);
        return $snapshot;
    }

    public function test_w03_snapshot_binding_and_utc_schedule_are_idempotent_and_blocked(): void
    {
        $this->noticeFixture();
        $id = (int) $this->prepareNotice();
        $snapshot = $this->fixtureSnapshot(11);
        $service = app(WhatsAppOutbox::class);
        $when = new \DateTimeImmutable('2026-12-10T10:00:00+05:00');
        $service->configurePrepared(1, $id, 7, $when);
        $row = DB::table('whatsapp_outbox')->where('id', $id)->first();
        $service->configurePrepared(1, $id, 7, $when);
        $this->assertSame($row->metadata, DB::table('whatsapp_outbox')->where('id', $id)->value('metadata'));
        $this->assertSame("correspondence/1/$snapshot/document.pdf", $row->attachment_path);
        $this->assertSame(hash('sha256', PrintSnapshot::read(1, $snapshot)), $row->attachment_sha256);
        $this->assertSame('2026-12-10 05:00:00', $row->scheduled_at);
        $this->assertSame('prepared', $row->status);
        $this->assertTrue(json_decode($row->metadata, true)['delivery_blocked']);
        $this->assertSame(['prepared', 'configured'], array_column(json_decode($row->metadata, true)['history'], 'action'));
        $this->assertSame((string) $id, $this->prepareNotice());
        $this->assertDatabaseCount('whatsapp_outbox', 1);
    }

    public function test_w03_sample_combined_missing_and_tampered_snapshots_are_denied(): void
    {
        $this->noticeFixture();
        $id = (int) $this->prepareNotice();
        $service = app(WhatsAppOutbox::class);
        foreach (['missing', 'sample', 'combined', 'tampered'] as $case) {
            if ($case !== 'missing') {
                $snapshot = $this->fixtureSnapshot(11, $case === 'sample' ? 'sample' : 'private', $case === 'combined' ? 2 : 1);
                if ($case === 'tampered') {
                    Storage::disk('local')->put("correspondence/1/$snapshot/document.pdf", '%PDF-1.7 modified');
                }
            }
            try {
                $service->configurePrepared(1, $id, 7);
                $this->fail('Expected snapshot denial');
            } catch (\DomainException $exception) {
                $this->assertSame('WHATSAPP_SNAPSHOT_UNAVAILABLE', $exception->getMessage());
                $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'attachment_path' => null, 'attachment_sha256' => null]);
            }
        }
    }

    public function test_w03_bound_snapshot_cannot_be_replaced(): void
    {
        $this->noticeFixture();
        $id = (int) $this->prepareNotice();
        $first = $this->bindFixtureSnapshot(11, $id);
        $this->fixtureSnapshot(11);
        try {
            app(WhatsAppOutbox::class)->configurePrepared(1, $id, 7);
            $this->fail('Expected immutable snapshot denial');
        } catch (\DomainException $exception) {
            $this->assertSame('WHATSAPP_SNAPSHOT_IMMUTABLE', $exception->getMessage());
            $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'attachment_path' => "correspondence/1/$first/document.pdf"]);
        }
    }

    public function test_w03_configuration_denies_wrong_project_permission_and_nonprepared_rows(): void
    {
        $this->noticeFixture();
        $id = (int) $this->prepareNotice();
        $this->fixtureSnapshot(11);
        $service = app(WhatsAppOutbox::class);
        DB::table('projects')->insert(['id' => 2, 'is_active' => 1]);
        foreach ([2, 1] as $project) {
            $this->setPermission($project === 2);
            try {
                $service->configurePrepared($project, $id, 7);
                $this->fail('Expected authorization denial');
            } catch (\Illuminate\Auth\Access\AuthorizationException) {
                $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'attachment_path' => null]);
            }
        }
        $this->setPermission(true);
        DB::table('whatsapp_outbox')->where('id', $id)->update(['status' => 'queued']);
        $this->expectExceptionMessage('WHATSAPP_INTENT_NOT_EDITABLE');
        $service->configurePrepared(1, $id, 7);
    }

    public function test_w03_configuration_rolls_back_with_caller(): void
    {
        $this->noticeFixture();
        $id = (int) $this->prepareNotice();
        $this->fixtureSnapshot(11);
        DB::beginTransaction();
        try {
            app(WhatsAppOutbox::class)->configurePrepared(1, $id, 7);
            $this->assertNotNull(DB::table('whatsapp_outbox')->where('id', $id)->value('attachment_path'));
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'attachment_path' => null, 'attachment_sha256' => null]);
    }

    public function test_w03_worker_requires_bound_snapshot_and_rechecks_bytes(): void
    {
        $id = $this->queuedNotice();
        $worker = $this->reliability();
        $row = DB::table('whatsapp_outbox')->where('id', $id)->first();
        DB::table('whatsapp_outbox')->where('id', $id)->update(['attachment_sha256' => null]);
        $this->assertNull($worker->claim(1, $id));
        DB::table('whatsapp_outbox')->where('id', $id)->update(['attachment_sha256' => $row->attachment_sha256]);
        $token = $worker->claim(1, $id);
        $this->assertNotNull($token);
        Storage::disk('local')->put($row->attachment_path, '%PDF-1.7 modified');
        $this->assertFalse($worker->beginRequest(1, $id, $token));
        $this->assertTrue($worker->retryBeforeRequest(1, $id, $token));
    }

    public function test_w03_transition_history_preserves_errors_and_distinguishes_acceptance(): void
    {
        $id = $this->queuedNotice();
        $worker = $this->reliability();
        $token = $worker->claim(1, $id);
        $this->assertTrue($worker->retryBeforeRequest(1, $id, $token));
        DB::table('whatsapp_outbox')->where('id', $id)->update(['next_attempt_at' => now('UTC')->subSecond()]);
        $token = $worker->claim(1, $id);
        $this->assertTrue($worker->beginRequest(1, $id, $token));
        $this->assertTrue($worker->accepted(1, $id, $token, 'wamid.fixture'));
        $row = DB::table('whatsapp_outbox')->where('id', $id)->first();
        $history = json_decode($row->metadata, true)['history'];
        $this->assertSame(['claimed', 'queued', 'claimed', 'request_started', 'accepted'], array_column($history, 'action'));
        $this->assertSame('PRE_REQUEST_FAILURE', $history[1]['error']);
        $this->assertSame(2, $history[4]['attempt']);
        $this->assertNull($row->last_error);
        $this->assertNull($row->delivered_at);
        $this->assertStringNotContainsString('wamid.fixture', json_encode($history));
    }

    public function test_w03_audit_is_bounded_and_does_not_copy_arbitrary_fields(): void
    {
        $meta = ['delivery_blocked' => true, 'history' => [[
            'action' => 'prepared', 'attempt' => 0, 'at' => '2026-12-09 00:00:00',
            'message' => 'private text', 'error' => null,
        ]]];
        $meta = json_decode(WhatsAppOutbox::audit($meta, 'configured', 0, null, 7), true);
        $this->assertArrayNotHasKey('message', $meta['history'][0]);
        for ($i = 0; $i < 40; $i++) {
            $meta = json_decode(WhatsAppOutbox::audit($meta, 'configured', 0, null, 7), true);
        }
        $this->assertCount(32, $meta['history']);
        $this->assertTrue($meta['delivery_blocked']);
        $this->expectExceptionMessage('WHATSAPP_AUDIT_INVALID');
        WhatsAppOutbox::audit($meta, 'failed', 1, 'raw provider response');
    }

    private function manualFixture(bool $consent = true): int
    {
        $this->noticeFixture();
        config(['communication.whatsapp.enabled' => true]);
        $id = (int) $this->prepareNotice();
        $this->bindFixtureSnapshot(11, $id);
        if ($consent) {
            app(WhatsAppService::class)->recordConsent(1, 20, 7, true, 'manual-fixture', '03001234567');
        }
        return $id;
    }

    public function test_w04_manual_link_pdf_and_confirmation_are_separate(): void
    {
        $id = $this->manualFixture();
        $manual = app(WhatsAppManualDispatch::class);
        $message = CommunicationEvent::NoticeWhatsAppRequested->message('N-1');
        $this->assertSame('https://wa.me/923001234567?text='.rawurlencode($message), $manual->open(1, $id, 7));
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'manual_opened', 'manual_confirmed_at' => null]);
        $this->assertSame("%PDF-1.7\nfixture 11", $manual->pdf(1, $id, 7));
        $manual->confirmSent(1, $id, 7, true);
        $row = DB::table('whatsapp_outbox')->where('id', $id)->first();
        $this->assertSame('manual_confirmed', $row->status);
        $this->assertEquals(7, $row->manual_confirmed_by);
        $this->assertNotNull($row->manual_confirmed_at);
        $this->assertNull($row->sent_at);
        $this->assertNull($row->delivered_at);
        $this->assertNull($row->read_at);
        $this->assertNull($row->provider_message_id);
        $this->assertSame(['prepared', 'configured', 'manual_opened', 'manual_confirmed'],
            array_column(json_decode($row->metadata, true)['history'], 'action'));
        $manual->confirmSent(1, $id, 7, true);
        $this->assertSame($row->metadata, DB::table('whatsapp_outbox')->where('id', $id)->value('metadata'));
        $this->assertDatabaseHas('correspondence_letters', ['id' => 11, 'status' => 'Generated']);
        $this->assertNull($this->reliability()->claim(1, $id));
    }

    public function test_w04_no_consent_no_link(): void
    {
        $id = $this->manualFixture(false);
        try {
            app(WhatsAppManualDispatch::class)->open(1, $id, 7);
            $this->fail('Expected consent denial');
        } catch (\DomainException $e) {
            $this->assertSame('WHATSAPP_MANUAL_NOT_ELIGIBLE', $e->getMessage());
            $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'prepared']);
        }
    }

    public function test_w04_mode_master_switch_schedule_and_source_are_enforced(): void
    {
        $id = $this->manualFixture();
        $manual = app(WhatsAppManualDispatch::class);
        foreach (['disabled', 'api', 'future', 'changed'] as $case) {
            config(['communication.whatsapp.enabled' => $case !== 'disabled',
                'communication.whatsapp.mode' => $case === 'api' ? 'api' : 'free']);
            DB::table('whatsapp_outbox')->where('id', $id)->update(['scheduled_at' => $case === 'future' ? now('UTC')->addHour() : null]);
            DB::table('correspondence_letters')->where('id', 11)->update(['contact' => $case === 'changed' ? '+923009876543' : '+923001234567']);
            try {
                $manual->open(1, $id, 7);
                $this->fail('Expected eligibility denial');
            } catch (\DomainException $e) {
                $this->assertSame('WHATSAPP_MANUAL_NOT_ELIGIBLE', $e->getMessage());
                $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'prepared']);
            }
        }
    }

    public function test_w04_requires_project_permission_and_same_operator(): void
    {
        $id = $this->manualFixture();
        $manual = app(WhatsAppManualDispatch::class);
        DB::table('projects')->insert(['id' => 2, 'is_active' => 1]);
        DB::table('users')->insert(['id' => 8, 'project_id' => 1, 'status_id' => 1]);
        $this->setPermission(false);
        try {
            $manual->open(1, $id, 7);
            $this->fail('Expected permission denial');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'prepared']);
        }
        $this->setPermission(true);
        try {
            $manual->open(2, $id, 7);
            $this->fail('Expected project denial');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'prepared']);
        }
        $manual->open(1, $id, 7);
        foreach (['pdf', 'confirmSent'] as $action) {
            try {
                $action === 'pdf' ? $manual->pdf(1, $id, 8) : $manual->confirmSent(1, $id, 8, true);
                $this->fail('Expected operator denial');
            } catch (\Illuminate\Auth\Access\AuthorizationException) {
                $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'manual_opened']);
            }
        }
    }

    public function test_w04_optout_after_open_blocks_pdf_and_confirmation(): void
    {
        $id = $this->manualFixture();
        $manual = app(WhatsAppManualDispatch::class);
        $manual->open(1, $id, 7);
        app(WhatsAppService::class)->recordConsent(1, 20, 7, false, 'manual-optout');
        foreach (['pdf', 'confirmSent'] as $action) {
            try {
                $action === 'pdf' ? $manual->pdf(1, $id, 7) : $manual->confirmSent(1, $id, 7, true);
                $this->fail('Expected revoked consent denial');
            } catch (\DomainException $e) {
                $this->assertSame('WHATSAPP_MANUAL_NOT_ELIGIBLE', $e->getMessage());
            }
        }
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'manual_opened', 'manual_confirmed_at' => null]);
    }

    public function test_w04_tampered_pdf_is_denied_after_open(): void
    {
        $id = $this->manualFixture();
        $manual = app(WhatsAppManualDispatch::class);
        $manual->open(1, $id, 7);
        $path = DB::table('whatsapp_outbox')->where('id', $id)->value('attachment_path');
        Storage::disk('local')->put($path, '%PDF-1.7 changed');
        $this->expectExceptionMessage('WHATSAPP_SNAPSHOT_UNAVAILABLE');
        $manual->pdf(1, $id, 7);
    }

    public function test_w04_no_confirmation_without_open_and_explicit_attestation(): void
    {
        $id = $this->manualFixture();
        $manual = app(WhatsAppManualDispatch::class);
        try {
            $manual->confirmSent(1, $id, 7, true);
            $this->fail('Expected unopened denial');
        } catch (\Illuminate\Auth\Access\AuthorizationException) {
            $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'prepared']);
        }
        $manual->open(1, $id, 7);
        $this->expectExceptionMessage('WHATSAPP_MANUAL_ATTESTATION_REQUIRED');
        $manual->confirmSent(1, $id, 7, false);
    }

    public function test_w04_duplicate_open_does_not_issue_another_link(): void
    {
        $id = $this->manualFixture();
        $manual = app(WhatsAppManualDispatch::class);
        $manual->open(1, $id, 7);
        $this->expectExceptionMessage('WHATSAPP_MANUAL_NOT_PREPARED');
        $manual->open(1, $id, 7);
    }

    public function test_w04_refuses_link_inside_uncommitted_transaction(): void
    {
        $id = $this->manualFixture();
        DB::beginTransaction();
        try {
            app(WhatsAppManualDispatch::class)->open(1, $id, 7);
            $this->fail('Expected transaction guard');
        } catch (\LogicException $e) {
            $this->assertSame('WHATSAPP_MANUAL_REQUIRES_COMMITTED_TRANSACTION', $e->getMessage());
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'prepared']);
    }

    public function test_w05_legacy_notice_without_historical_identity_is_blocked(): void
    {
        $this->noticeFixture();
        DB::table('correspondence_letters')->where('id', 11)->update(['notice_data' => null]);
        $this->expectExceptionMessage('WHATSAPP_NOTICE_NOT_ISSUED');
        $this->prepareNotice();
    }

    public function test_w05_reassigned_booking_with_same_phone_and_consent_is_blocked(): void
    {
        $id = $this->manualFixture();
        DB::table('leads')->insert(['id' => 21, 'project_id' => 1, 'is_active' => 1, 'mobile_number' => '03001234567']);
        app(WhatsAppService::class)->recordConsent(1, 21, 7, true, 'other-customer-consent', '03001234567');
        DB::table('bookings')->where('id', 8)->update(['customer_id' => 21]);
        $this->expectExceptionMessage('WHATSAPP_MANUAL_NOT_ELIGIBLE');
        app(WhatsAppManualDispatch::class)->open(1, $id, 7);
    }

    public function test_w05_changed_notice_identity_cannot_replace_existing_intent(): void
    {
        $this->noticeFixture();
        $this->prepareNotice();
        $data = json_decode($this->recipientData(8), true);
        $data['recipient_identity']['customer_id'] = 21;
        DB::table('correspondence_letters')->where('id', 11)->update(['notice_data' => json_encode($data)]);
        $this->expectExceptionMessage('WHATSAPP_INTENT_CONFLICT');
        $this->prepareNotice();
    }

    public function test_w05_real_notice_lifecycle_is_independent_of_whatsapp_status(): void
    {
        $id = $this->manualFixture();
        DB::table('correspondence_letters')->where('id', 11)->update(['status' => 'Printed']);
        $manual = app(WhatsAppManualDispatch::class);
        $this->assertStringStartsWith('https://wa.me/', $manual->open(1, $id, 7));
        $manual->confirmSent(1, $id, 7, true);
        $this->assertDatabaseHas('correspondence_letters', ['id' => 11, 'status' => 'Printed']);
    }

    public function test_w05_batch_prepares_distinct_individual_pdfs_and_replays(): void
    {
        $this->noticeFixture();
        config(['communication.whatsapp.enabled' => true]);
        app(WhatsAppService::class)->recordConsent(1, 20, 7, true, 'batch-consent', '03001234567');
        DB::table('correspondence_letters')->insert(['id' => 12, 'project_id' => 1, 'notice_booking_id' => 9,
            'status' => 'Generated', 'serial' => 'N-2', 'contact' => '+923001234567', 'notice_data' => $this->recipientData(9)]);
        $first = $this->fixtureSnapshot(11);
        $second = $this->fixtureSnapshot(12);
        $batch = app(WhatsAppNoticeBatch::class);
        $ids = $batch->prepare(1, [12, 11], 7);
        $this->assertSame($ids, $batch->prepare(1, [11, 12], 7));
        $this->assertDatabaseCount('whatsapp_outbox', 2);
        foreach ([11 => $first, 12 => $second] as $noticeId => $snapshot) {
            $this->assertDatabaseHas('whatsapp_outbox', ['id' => $ids[$noticeId], 'source_id' => $noticeId,
                'status' => 'prepared', 'attachment_path' => "correspondence/1/$snapshot/document.pdf"]);
        }
    }

    public function test_w05_batch_rolls_back_when_one_notice_has_no_individual_pdf(): void
    {
        $this->noticeFixture();
        config(['communication.whatsapp.enabled' => true]);
        app(WhatsAppService::class)->recordConsent(1, 20, 7, true, 'batch-consent', '03001234567');
        $this->fixtureSnapshot(11);
        DB::table('correspondence_letters')->insert(['id' => 12, 'project_id' => 1, 'notice_booking_id' => 9,
            'status' => 'Generated', 'serial' => 'N-2', 'contact' => '+923001234567', 'notice_data' => $this->recipientData(9)]);
        try {
            app(WhatsAppNoticeBatch::class)->prepare(1, [11, 12], 7);
            $this->fail('Expected snapshot denial');
        } catch (\DomainException $e) {
            $this->assertSame('WHATSAPP_SNAPSHOT_UNAVAILABLE', $e->getMessage());
            $this->assertDatabaseCount('whatsapp_outbox', 0);
        }
    }

    public function test_w05_batch_rejects_duplicate_selection(): void
    {
        $this->noticeFixture();
        $this->expectExceptionMessage('WHATSAPP_NOTICE_SELECTION_INVALID');
        app(WhatsAppNoticeBatch::class)->prepare(1, [11, 11], 7);
    }

    private function grantFixtureSuperadmin(): void
    {
        DB::table('roles')->insert(['id' => 1, 'name' => 'superadmin', 'guard_name' => 'web']);
        DB::table('model_has_roles')->insert(['role_id' => 1, 'model_type' => (new User)->getMorphClass(), 'model_id' => 7]);
        DB::table('projects')->insert(['id' => 2, 'is_active' => 1]);
        DB::table('users')->where('id', 7)->update(['project_id' => 2]);
    }

    public function test_w05_superadmin_can_prepare_and_confirm_selected_project_notice(): void
    {
        $this->noticeFixture();
        $this->grantFixtureSuperadmin();
        config(['communication.whatsapp.enabled' => true]);
        $this->fixtureSnapshot(11);
        app(WhatsAppService::class)->recordConsent(1, 20, 7, true, 'superadmin-consent', '03001234567');
        $ids = app(WhatsAppNoticeBatch::class)->prepare(1, [11], 7);
        $id = (int) $ids[11];
        $manual = app(WhatsAppManualDispatch::class);
        $this->assertStringStartsWith('https://wa.me/', $manual->open(1, $id, 7));
        $this->assertSame("%PDF-1.7\nfixture 11", $manual->pdf(1, $id, 7));
        $manual->confirmSent(1, $id, 7, true);
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'project_id' => 1, 'manual_confirmed_by' => 7, 'status' => 'manual_confirmed']);
        $this->assertDatabaseHas('whatsapp_consent_events', ['project_id' => 1, 'customer_id' => 20, 'recorded_by' => 7]);
    }

    public function test_w05_normal_cross_project_user_cannot_prepare_even_with_permission(): void
    {
        $this->noticeFixture();
        DB::table('users')->where('id', 7)->update(['project_id' => 2]);
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $this->prepareNotice();
    }

    public function test_w05_superadmin_role_revocation_blocks_manual_open(): void
    {
        $id = $this->manualFixture();
        $this->grantFixtureSuperadmin();
        DB::table('model_has_roles')->where('model_id', 7)->delete();
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        app(WhatsAppManualDispatch::class)->open(1, $id, 7);
    }

    public function test_w05_inactive_superadmin_cannot_prepare(): void
    {
        $this->noticeFixture();
        $this->grantFixtureSuperadmin();
        DB::table('users')->where('id', 7)->update(['status_id' => 0]);
        $this->expectException(\Illuminate\Auth\Access\AuthorizationException::class);
        $this->prepareNotice();
    }

    public function test_w05_superadmin_cannot_use_foreign_source_in_selected_project(): void
    {
        $this->noticeFixture();
        $this->grantFixtureSuperadmin();
        DB::table('correspondence_letters')->where('id', 11)->update(['project_id' => 2]);
        $this->expectExceptionMessage('WHATSAPP_NOTICE_NOT_ISSUED');
        $this->prepareNotice();
    }

    private function scheduleFixture(bool $api = false): string
    {
        $this->noticeFixture();
        $this->fixtureSnapshot(11);
        if ($api) $this->enableFixtureApi();
        else config(['communication.whatsapp.enabled' => true]);
        app(WhatsAppService::class)->recordConsent(1, 20, 7, true, 'schedule-consent', '03001234567');
        config(['communication.whatsapp.scheduler_enabled' => true,
            'communication.whatsapp.schedules' => json_encode([['project_id' => 1, 'notice_id' => 11,
                'actor_id' => 7, 'timezone' => 'Asia/Karachi', 'at' => '2026-12-10T10:00:00+05:00']])]);
        return array_key_first(app(\App\Services\Communication\WhatsAppScheduler::class)->entries());
    }

    public function test_w06_due_schedule_stages_blocked_free_intent_once(): void
    {
        $key = $this->scheduleFixture();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-10 05:01:00', 'UTC'));
        $scheduler = app(\App\Services\Communication\WhatsAppScheduler::class);
        $this->assertSame([$key], $scheduler->dueKeys());
        $this->assertTrue($scheduler->prepare($key));
        $this->assertFalse($scheduler->prepare($key));
        $this->assertSame([], $scheduler->dueKeys());
        $this->assertDatabaseCount('whatsapp_outbox', 1);
        $row = DB::table('whatsapp_outbox')->first();
        $this->assertSame('2026-12-10 05:00:00', $row->scheduled_at);
        $this->assertSame('prepared', $row->status);
        $this->assertTrue(WhatsAppOutbox::metadata($row)['delivery_blocked']);
        $this->assertNull($row->provider_message_id);
    }

    public function test_w06_future_and_removed_schedule_do_not_prepare(): void
    {
        $key = $this->scheduleFixture();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-10 04:59:00', 'UTC'));
        $scheduler = app(\App\Services\Communication\WhatsAppScheduler::class);
        $this->assertSame([], $scheduler->dueKeys());
        $this->assertFalse($scheduler->prepare($key));
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-10 05:01:00', 'UTC'));
        config(['communication.whatsapp.schedules' => '[]']);
        $this->assertFalse($scheduler->prepare($key));
        $this->assertDatabaseCount('whatsapp_outbox', 0);
    }

    public function test_w06_api_schedule_stages_without_release_or_claim(): void
    {
        $key = $this->scheduleFixture(true);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-10 05:01:00', 'UTC'));
        (new \App\Jobs\PrepareScheduledWhatsApp($key))->handle(app(\App\Services\Communication\WhatsAppScheduler::class));
        $row = DB::table('whatsapp_outbox')->first();
        $this->assertSame('api', $row->mode);
        $this->assertSame('prepared', $row->status);
        $this->assertTrue(WhatsAppOutbox::metadata($row)['delivery_blocked']);
        $this->assertNull($this->reliability()->claim(1, (int) $row->id));
    }

    public function test_w06_optout_and_permission_revocation_prevent_preparation(): void
    {
        $key = $this->scheduleFixture();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-10 05:01:00', 'UTC'));
        $scheduler = app(\App\Services\Communication\WhatsAppScheduler::class);
        $this->setPermission(false);
        $this->assertFalse($scheduler->prepare($key));
        $this->setPermission(true);
        app(WhatsAppService::class)->recordConsent(1, 20, 7, false, 'schedule-optout');
        $this->assertFalse($scheduler->prepare($key));
        $this->assertDatabaseCount('whatsapp_outbox', 0);
    }

    public function test_w06_invalid_timezone_offset_is_rejected(): void
    {
        $this->scheduleFixture();
        config(['communication.whatsapp.schedules' => str_replace('+05:00', '+04:00', config('communication.whatsapp.schedules'))]);
        $this->expectExceptionMessage('WHATSAPP_SCHEDULE_CONFIG_INVALID');
        app(\App\Services\Communication\WhatsAppScheduler::class)->entries();
    }

    public function test_w06_expired_worker_recovery_does_not_resend(): void
    {
        $id = $this->queuedNotice();
        $this->assertNotNull($this->reliability()->claim(1, $id));
        DB::table('whatsapp_outbox')->where('id', $id)->update(['claimed_until' => now('UTC')->subMinute()]);
        config(['communication.whatsapp.scheduler_enabled' => true]);
        $scheduler = app(\App\Services\Communication\WhatsAppScheduler::class);
        $this->assertSame(1, $scheduler->recoverExpired());
        $this->assertSame(0, $scheduler->recoverExpired());
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'uncertain', 'last_error' => 'WORKER_LEASE_EXPIRED']);
        $this->assertNull($this->reliability()->claim(1, $id));
    }

    public function test_w06_disabled_scheduler_has_no_work(): void
    {
        $key = $this->scheduleFixture();
        config(['communication.whatsapp.scheduler_enabled' => false]);
        $scheduler = app(\App\Services\Communication\WhatsAppScheduler::class);
        $this->assertSame([], $scheduler->dueKeys());
        $this->assertFalse($scheduler->prepare($key));
        $this->assertSame(0, $scheduler->recoverExpired());
        $this->assertDatabaseCount('whatsapp_outbox', 0);
    }

    private function databaseQueueFixture(): string
    {
        $key = $this->scheduleFixture();
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-10 05:01:00', 'UTC'));
        $this->createQueueTables();
        return $key;
    }

    private function createQueueTables(): void
    {
        $this->assertSame('testing', app()->environment());
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        config(['cache.default' => 'array', 'queue.connections.database.connection' => 'sqlite',
            'queue.failed.driver' => 'database-uuids', 'queue.failed.database' => 'sqlite']);
        (require database_path('migrations/2026_12_09_170000_create_jobs_table.php'))->up();
        // Baseline migration uses raw MySQL DDL. Mirror its columns and constraints
        // with portable Schema Builder only in the guarded SQLite test database.
        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });
    }

    private function runPreparationWorker(): void
    {
        // Real DatabaseQueue + Laravel Worker, in the same isolated memory DB process.
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'whatsapp-preparation',
            '--once' => true, '--sleep' => 0, '--timeout' => 60])->assertExitCode(0);
    }

    public function test_w06b_database_queue_dispatch_unique_worker_and_replay(): void
    {
        $key = $this->databaseQueueFixture();
        $this->artisan('whatsapp:schedule', ['--dry-run' => true])->assertExitCode(0);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('whatsapp_outbox', 0);
        $this->artisan('whatsapp:schedule')->assertExitCode(0);
        $this->artisan('whatsapp:schedule')->assertExitCode(0);
        $this->assertDatabaseCount('jobs', 1);
        $row = DB::table('jobs')->first();
        $this->assertSame('whatsapp-preparation', $row->queue);
        $this->assertStringContainsString($key, $row->payload);
        $this->assertStringNotContainsString('923001234567', $row->payload);
        $this->assertDatabaseCount('whatsapp_outbox', 0);
        $this->runPreparationWorker();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertDatabaseCount('whatsapp_outbox', 1);
        $intent = DB::table('whatsapp_outbox')->first();
        $this->assertSame('prepared', $intent->status);
        $this->assertTrue(WhatsAppOutbox::metadata($intent)['delivery_blocked']);
        $this->assertNull($intent->provider_message_id);
        $this->artisan('whatsapp:schedule')->assertExitCode(0);
        $this->assertDatabaseCount('jobs', 0);
        // Simulate a duplicate job after the uniqueness lock was released.
        \App\Jobs\PrepareScheduledWhatsApp::dispatch($key);
        $this->runPreparationWorker();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('whatsapp_outbox', 1);
        $this->assertSame($intent->metadata, DB::table('whatsapp_outbox')->value('metadata'));
    }

    public function test_w06b_worker_rechecks_removed_schedule_and_disabled_switch(): void
    {
        $key = $this->databaseQueueFixture();
        $this->artisan('whatsapp:schedule')->assertExitCode(0);
        $this->assertDatabaseCount('jobs', 1);
        $settings = config('communication.whatsapp.schedules');
        config(['communication.whatsapp.schedules' => '[]']);
        $this->runPreparationWorker();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('whatsapp_outbox', 0);
        config(['communication.whatsapp.schedules' => $settings]);
        $this->artisan('whatsapp:schedule')->assertExitCode(0);
        $this->assertDatabaseCount('jobs', 1);
        config(['communication.whatsapp.scheduler_enabled' => false]);
        $this->runPreparationWorker();
        $this->artisan('whatsapp:schedule')->assertExitCode(0);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertDatabaseCount('whatsapp_outbox', 0);
    }

    public function test_w06b_worker_rechecks_consent_after_enqueue(): void
    {
        $this->databaseQueueFixture();
        $this->artisan('whatsapp:schedule')->assertExitCode(0);
        $this->assertDatabaseCount('jobs', 1);
        app(WhatsAppService::class)->recordConsent(1, 20, 7, false, 'queued-optout');
        $this->runPreparationWorker();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertDatabaseCount('whatsapp_outbox', 0);
    }

    public function test_w06b_exhausted_job_is_recorded_and_due_schedule_can_recover(): void
    {
        $key = $this->databaseQueueFixture();
        $this->artisan('whatsapp:schedule')->assertExitCode(0);
        $this->assertDatabaseCount('jobs', 1);
        // Simulate three exhausted reservations without a successful execution.
        DB::table('jobs')->where('queue', 'whatsapp-preparation')->update(['attempts' => 3]);
        $this->runPreparationWorker();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 1);
        $this->assertDatabaseCount('whatsapp_outbox', 0);
        $failed = DB::table('failed_jobs')->first();
        $this->assertSame('whatsapp-preparation', $failed->queue);
        $this->assertStringContainsString($key, $failed->payload);
        $this->assertStringNotContainsString('923001234567', $failed->payload);
        // Allow the finite uniqueness TTL to expire even if a dead worker held its lock.
        $this->travel(301)->seconds();
        $this->artisan('whatsapp:schedule')->assertExitCode(0);
        $this->assertDatabaseCount('jobs', 1);
        $this->runPreparationWorker();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 1);
        $this->assertDatabaseCount('whatsapp_outbox', 1);
        $this->assertDatabaseHas('whatsapp_outbox', ['status' => 'prepared', 'provider_message_id' => null]);
    }

    private function cloudFixture(): int
    {
        $this->noticeFixture();
        $this->enableFixtureApi();
        config(['communication.whatsapp.api_delivery_enabled' => true,
            'communication.whatsapp.api_document_template_approved' => true,
            'communication.whatsapp.sandbox_recipients' => '["+923001234567"]']);
        $id = (int) $this->prepareNotice();
        $this->bindFixtureSnapshot(11, $id);
        app(WhatsAppService::class)->recordConsent(1, 20, 7, true, 'cloud-fixture', '03001234567');
        return $id;
    }

    public function test_w07_cloud_release_and_document_template_acceptance(): void
    {
        $id = $this->cloudFixture();
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        \Illuminate\Support\Facades\Http::fake([
            'https://graph.facebook.com/v99.0/987654321/media' => \Illuminate\Support\Facades\Http::response(['id' => '12345']),
            'https://graph.facebook.com/v99.0/987654321/messages' => \Illuminate\Support\Facades\Http::response(['messages' => [['id' => 'wamid.fixture']]]),
        ]);
        app(\App\Services\Communication\WhatsAppApiRelease::class)->release(1, $id, 7);
        $delivery = app(\App\Services\Communication\WhatsAppCloudDelivery::class);
        $delivery->deliver(1, $id);
        $delivery->deliver(1, $id);
        \Illuminate\Support\Facades\Http::assertSentCount(2);
        \Illuminate\Support\Facades\Http::assertSent(fn ($request) => str_ends_with($request->url(), '/messages')
            && $request['type'] === 'template' && $request['template']['components'][0]['parameters'][0]['document']['id'] === '12345'
            && $request['template']['components'][1]['parameters'][0]['text'] === 'N-1');
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'accepted',
            'provider_message_id' => 'wamid.fixture', 'sent_at' => null, 'delivered_at' => null]);
    }

    public function test_w07_cloud_message_failure_is_uncertain_and_not_retried(): void
    {
        $id = $this->cloudFixture();
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        \Illuminate\Support\Facades\Http::fake([
            'https://graph.facebook.com/v99.0/987654321/media' => \Illuminate\Support\Facades\Http::response(['id' => '12345']),
            'https://graph.facebook.com/v99.0/987654321/messages' => \Illuminate\Support\Facades\Http::response(['error' => ['message' => 'private fixture']], 429),
        ]);
        app(\App\Services\Communication\WhatsAppApiRelease::class)->release(1, $id, 7);
        $delivery = app(\App\Services\Communication\WhatsAppCloudDelivery::class);
        $delivery->deliver(1, $id);
        $delivery->deliver(1, $id);
        \Illuminate\Support\Facades\Http::assertSentCount(2);
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'uncertain', 'last_error' => 'PROVIDER_OUTCOME_UNKNOWN']);
    }

    public function test_w07_media_failure_retries_before_message_boundary(): void
    {
        $id = $this->cloudFixture();
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        \Illuminate\Support\Facades\Http::fake(['https://graph.facebook.com/v99.0/987654321/media' => \Illuminate\Support\Facades\Http::response([], 503)]);
        app(\App\Services\Communication\WhatsAppApiRelease::class)->release(1, $id, 7);
        $delivery = app(\App\Services\Communication\WhatsAppCloudDelivery::class);
        $delivery->deliver(1, $id);
        $delivery->deliver(1, $id);
        \Illuminate\Support\Facades\Http::assertSentCount(1);
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'queued', 'attempts' => 1, 'last_error' => 'PRE_REQUEST_FAILURE']);
    }

    public function test_w07_non_allowlisted_recipient_cannot_be_released(): void
    {
        $id = $this->cloudFixture();
        config(['communication.whatsapp.sandbox_recipients' => '[]']);
        $this->expectExceptionMessage('WHATSAPP_API_NOT_ELIGIBLE');
        app(\App\Services\Communication\WhatsAppApiRelease::class)->release(1, $id, 7);
    }

    public function test_w07_revoked_consent_prevents_any_provider_request(): void
    {
        $id = $this->cloudFixture();
        \Illuminate\Support\Facades\Http::fake();
        app(\App\Services\Communication\WhatsAppApiRelease::class)->release(1, $id, 7);
        app(WhatsAppService::class)->recordConsent(1, 20, 7, false, 'cloud-optout');
        app(\App\Services\Communication\WhatsAppCloudDelivery::class)->deliver(1, $id);
        \Illuminate\Support\Facades\Http::assertNothingSent();
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'queued', 'attempts' => 0]);
    }

    public function test_w07_disabled_delivery_does_not_release(): void
    {
        $id = $this->cloudFixture();
        config(['communication.whatsapp.api_delivery_enabled' => false]);
        $this->expectExceptionMessage('WHATSAPP_API_DISABLED');
        app(\App\Services\Communication\WhatsAppApiRelease::class)->release(1, $id, 7);
    }

    private function cloudQueueFixture(): int
    {
        $id = $this->cloudFixture();
        $this->createQueueTables();
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        return $id;
    }

    private function runCloudWorker(): void
    {
        $this->artisan('queue:work', ['connection' => 'database', '--queue' => 'whatsapp-delivery',
            '--once' => true, '--sleep' => 0, '--timeout' => 60])->assertExitCode(0);
    }

    public function test_w07b_real_queue_release_dispatch_worker_and_replay(): void
    {
        $id = $this->cloudQueueFixture();
        \Illuminate\Support\Facades\Http::fake([
            'https://graph.facebook.com/v99.0/987654321/media' => \Illuminate\Support\Facades\Http::response(['id' => '12345']),
            'https://graph.facebook.com/v99.0/987654321/messages' => \Illuminate\Support\Facades\Http::response(['messages' => [['id' => 'wamid.queue']]]),
        ]);
        $options = ['--release' => true, '--project' => 1, '--outbox' => $id, '--actor' => 7, '--confirm' => true];
        $this->artisan('whatsapp:cloud', $options)->assertExitCode(0);
        $this->artisan('whatsapp:cloud', $options)->assertExitCode(1);
        $this->artisan('whatsapp:cloud', ['--dry-run' => true])->assertExitCode(0);
        $this->assertDatabaseCount('jobs', 0);
        $this->artisan('whatsapp:cloud')->assertExitCode(0);
        $this->artisan('whatsapp:cloud')->assertExitCode(0);
        $this->assertDatabaseCount('jobs', 1);
        $job = DB::table('jobs')->first();
        $this->assertSame('whatsapp-delivery', $job->queue);
        $this->assertStringNotContainsString('fixture-token', $job->payload);
        $this->assertStringNotContainsString('923001234567', $job->payload);
        \Illuminate\Support\Facades\Http::assertNothingSent();
        $this->runCloudWorker();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'accepted',
            'provider_message_id' => 'wamid.queue', 'sent_at' => null]);
        \App\Jobs\DeliverWhatsAppCloud::dispatch(1, $id);
        $this->runCloudWorker();
        \Illuminate\Support\Facades\Http::assertSentCount(2);
    }

    public function test_w07b_cli_rejects_unconfirmed_wrong_actor_and_ambiguous_options(): void
    {
        $id = $this->cloudQueueFixture();
        $options = ['--release' => true, '--project' => 1, '--outbox' => $id, '--actor' => 7];
        $this->artisan('whatsapp:cloud', $options)->assertExitCode(1);
        $this->artisan('whatsapp:cloud', array_replace($options, ['--confirm' => true, '--actor' => 999]))->assertExitCode(1);
        $this->artisan('whatsapp:cloud', ['--actor' => 7])->assertExitCode(1);
        $this->setPermission(false);
        $this->artisan('whatsapp:cloud', $options + ['--confirm' => true])->assertExitCode(1);
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'prepared']);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_w07b_consent_revoked_during_upload_blocks_message_request(): void
    {
        $id = $this->cloudFixture();
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        \Illuminate\Support\Facades\Http::fake([
            'https://graph.facebook.com/v99.0/987654321/media' => function () {
                app(WhatsAppService::class)->recordConsent(1, 20, 7, false, 'during-upload');
                return \Illuminate\Support\Facades\Http::response(['id' => '12345']);
            },
        ]);
        app(\App\Services\Communication\WhatsAppApiRelease::class)->release(1, $id, 7);
        app(\App\Services\Communication\WhatsAppCloudDelivery::class)->deliver(1, $id);
        \Illuminate\Support\Facades\Http::assertSentCount(1);
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'queued', 'attempts' => 1, 'provider_message_id' => null]);
    }

    public function test_w07b_sender_configuration_change_during_upload_blocks_message(): void
    {
        $id = $this->cloudFixture();
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        \Illuminate\Support\Facades\Http::fake([
            'https://graph.facebook.com/v99.0/987654321/media' => function () {
                config(['communication.whatsapp.api.phone_number_id' => '111111']);
                return \Illuminate\Support\Facades\Http::response(['id' => '12345']);
            },
        ]);
        app(\App\Services\Communication\WhatsAppApiRelease::class)->release(1, $id, 7);
        app(\App\Services\Communication\WhatsAppCloudDelivery::class)->deliver(1, $id);
        \Illuminate\Support\Facades\Http::assertSentCount(1);
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'queued', 'provider_message_id' => null]);
    }

    public function test_w07b_message_timeout_is_uncertain(): void
    {
        $id = $this->cloudFixture();
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        \Illuminate\Support\Facades\Http::fake([
            'https://graph.facebook.com/v99.0/987654321/media' => \Illuminate\Support\Facades\Http::response(['id' => '12345']),
            'https://graph.facebook.com/v99.0/987654321/messages' => function () {
                throw new \Illuminate\Http\Client\ConnectionException('fixture timeout');
            },
        ]);
        app(\App\Services\Communication\WhatsAppApiRelease::class)->release(1, $id, 7);
        $delivery = app(\App\Services\Communication\WhatsAppCloudDelivery::class);
        $delivery->deliver(1, $id);
        $this->travel(2)->seconds();
        $delivery->deliver(1, $id);
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'uncertain', 'attempts' => 1]);
        $this->assertNull($this->reliability()->claim(1, $id));
    }

    public function test_w07b_malformed_success_response_is_uncertain(): void
    {
        $id = $this->cloudFixture();
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        \Illuminate\Support\Facades\Http::fake([
            'https://graph.facebook.com/v99.0/987654321/media' => \Illuminate\Support\Facades\Http::response(['id' => '12345']),
            'https://graph.facebook.com/v99.0/987654321/messages' => \Illuminate\Support\Facades\Http::response(['messages' => []]),
        ]);
        app(\App\Services\Communication\WhatsAppApiRelease::class)->release(1, $id, 7);
        app(\App\Services\Communication\WhatsAppCloudDelivery::class)->deliver(1, $id);
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'uncertain', 'provider_message_id' => null]);
    }

    public function test_w07b_cloud_cron_recovers_expired_claim_without_resend(): void
    {
        $id = $this->cloudQueueFixture();
        app(\App\Services\Communication\WhatsAppApiRelease::class)->release(1, $id, 7);
        $this->assertNotNull($this->reliability()->claim(1, $id));
        DB::table('whatsapp_outbox')->where('id', $id)->update(['claimed_until' => now('UTC')->subMinute()]);
        \Illuminate\Support\Facades\Http::fake();
        $this->artisan('whatsapp:cloud', ['--dry-run' => true])->assertExitCode(0);
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'sending']);
        $this->artisan('whatsapp:cloud')->assertExitCode(0);
        $this->assertDatabaseHas('whatsapp_outbox', ['id' => $id, 'status' => 'uncertain']);
        $this->assertDatabaseCount('jobs', 0);
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }


    public function test_w09_queue_to_signed_webhook_end_to_end_without_real_send(): void
    {
        $id = $this->cloudQueueFixture();
        config(['communication.whatsapp.webhook_enabled' => true]);
        \Illuminate\Support\Facades\Http::fake([
            'https://graph.facebook.com/v99.0/987654321/media' => \Illuminate\Support\Facades\Http::response(['id' => '12345']),
            'https://graph.facebook.com/v99.0/987654321/messages' => \Illuminate\Support\Facades\Http::response(['messages' => [['id' => 'wamid.w09']]]),
        ]);
        $this->artisan('whatsapp:cloud', ['--release'=>true, '--project'=>1, '--outbox'=>$id, '--actor'=>7, '--confirm'=>true])->assertExitCode(0);
        $this->artisan('whatsapp:cloud')->assertExitCode(0);
        $this->runCloudWorker();
        $this->assertDatabaseHas('whatsapp_outbox', ['id'=>$id, 'status'=>'accepted', 'provider_message_id'=>'wamid.w09']);
        foreach (['sent','delivered','read','sent'] as $status) {
            $body = json_encode(['object'=>'whatsapp_business_account','entry'=>[['id'=>'123456789','changes'=>[['field'=>'messages','value'=>[
                'messaging_product'=>'whatsapp','metadata'=>['phone_number_id'=>'987654321'],
                'statuses'=>[['id'=>'wamid.w09','status'=>$status,'recipient_id'=>'923001234567','timestamp'=>(string) now('UTC')->timestamp]],
            ]]]]]], JSON_THROW_ON_ERROR);
            $this->call('POST','/api/v1/whatsapp/webhook',[],[],[],['CONTENT_TYPE'=>'application/json',
                'HTTP_X_HUB_SIGNATURE_256'=>'sha256='.hash_hmac('sha256',$body,'fixture-secret')],$body)->assertOk();
        }
        $row = DB::table('whatsapp_outbox')->where('id',$id)->first();
        $this->assertSame('read',$row->status);
        $this->assertNotNull($row->sent_at);
        $this->assertNotNull($row->delivered_at);
        $this->assertNotNull($row->read_at);
        $this->assertDatabaseHas('correspondence_letters',['id'=>11,'status'=>'Generated']);
        \App\Jobs\DeliverWhatsAppCloud::dispatch(1,$id);
        $this->runCloudWorker();
        \Illuminate\Support\Facades\Http::assertSentCount(2);
        $this->assertDatabaseCount('failed_jobs',0);
    }

    public function test_w09_free_bulk_preparation_to_individual_confirmation_never_sends_api(): void
    {
        $this->noticeFixture();
        config(['communication.whatsapp.enabled'=>true]);
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        \Illuminate\Support\Facades\Http::fake();
        app(WhatsAppService::class)->recordConsent(1,20,7,true,'w09-fixture','03001234567');
        DB::table('correspondence_letters')->insert(['id'=>12,'project_id'=>1,'notice_booking_id'=>9,
            'status'=>'Generated','serial'=>'N-2','contact'=>'+923001234567','notice_data'=>$this->recipientData(9)]);
        $this->fixtureSnapshot(11);
        $this->fixtureSnapshot(12);
        $batch = app(WhatsAppNoticeBatch::class);
        $ids = $batch->prepare(1,[11,12],7);
        $this->assertSame($ids,$batch->prepare(1,[12,11],7));
        $manual = app(WhatsAppManualDispatch::class);
        foreach ([11,12] as $notice) {
            $id = (int) $ids[$notice];
            $this->assertStringStartsWith('https://wa.me/',$manual->open(1,$id,7));
            $this->assertSame("%PDF-1.7\nfixture ".$notice,$manual->pdf(1,$id,7));
            $manual->confirmSent(1,$id,7,true);
            $manual->confirmSent(1,$id,7,true);
            $this->assertDatabaseHas('whatsapp_outbox',['id'=>$id,'status'=>'manual_confirmed','provider_message_id'=>null,'delivered_at'=>null]);
            $this->assertDatabaseHas('correspondence_letters',['id'=>$notice,'status'=>'Generated']);
            $this->assertNull($this->reliability()->claim(1,$id));
        }
        $this->assertDatabaseCount('whatsapp_outbox',2);
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

}
