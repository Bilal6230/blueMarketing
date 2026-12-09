<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class CommunicationDatabaseFoundationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Never run the schema fixture against the configured MySQL database.
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::statement('PRAGMA foreign_keys = ON');
        Schema::create('projects', fn (Blueprint $table) => $table->id());
        Schema::create('users', fn (Blueprint $table) => $table->id());
        DB::table('projects')->insert([['id' => 1], ['id' => 2]]);
        DB::table('users')->insert(['id' => 1]);
        $this->jobsMigration()->up();
        $this->outboxMigration()->up();
    }

    private function jobsMigration(): object
    {
        return require database_path('migrations/2026_12_09_170000_create_jobs_table.php');
    }

    private function outboxMigration(): object
    {
        return require database_path('migrations/2026_12_09_171000_create_whatsapp_outbox_table.php');
    }

    private function message(array $overrides = []): array
    {
        return array_replace([
            'project_id' => 1,
            'source_type' => 'notice',
            'source_id' => 1,
            'recipient_phone' => '+10000000000',
            'message' => 'Test fixture only',
            'mode' => 'free',
            'idempotency_key' => hash('sha256', 'fixture-event-recipient'),
            'created_by' => 1,
        ], $overrides);
    }

    public function test_standard_queue_columns_and_outbox_defaults(): void
    {
        DB::table('jobs')->insert([
            'queue' => 'default', 'payload' => '{}', 'attempts' => 0,
            'available_at' => 1, 'created_at' => 1,
        ]);
        $this->assertDatabaseCount('jobs', 1);
        DB::table('whatsapp_outbox')->insert($this->message());
        $this->assertDatabaseHas('whatsapp_outbox', [
            'status' => 'prepared', 'attempts' => 0, 'sent_at' => null,
            'manual_confirmed_at' => null,
        ]);
    }

    public function test_same_project_event_cannot_be_inserted_twice(): void
    {
        DB::table('whatsapp_outbox')->insert($this->message());
        $this->expectException(QueryException::class);
        DB::table('whatsapp_outbox')->insert($this->message());
    }

    public function test_idempotency_is_project_scoped(): void
    {
        DB::table('whatsapp_outbox')->insert($this->message());
        DB::table('whatsapp_outbox')->insert($this->message(['project_id' => 2]));
        $this->assertDatabaseCount('whatsapp_outbox', 2);
    }

    public function test_unknown_project_is_rejected(): void
    {
        $this->expectException(QueryException::class);
        DB::table('whatsapp_outbox')->insert($this->message(['project_id' => 999]));
    }

    public function test_provider_identity_cannot_be_reused_across_projects(): void
    {
        $provider = ['mode' => 'api', 'provider_account_id' => 'test-account', 'provider_message_id' => 'test-message'];
        DB::table('whatsapp_outbox')->insert($this->message($provider));
        $this->expectException(QueryException::class);
        DB::table('whatsapp_outbox')->insert($this->message($provider + ['project_id' => 2]));
    }

    public function test_invalid_status_is_rejected(): void
    {
        $this->expectException(QueryException::class);
        DB::table('whatsapp_outbox')->insert($this->message(['status' => 'invalid']));
    }

    public function test_outbox_intent_rolls_back_with_transaction(): void
    {
        DB::beginTransaction();
        try {
            DB::table('whatsapp_outbox')->insert($this->message());
        } finally {
            DB::rollBack();
        }
        $this->assertDatabaseCount('whatsapp_outbox', 0);
    }

    public function test_migrations_reverse_without_removing_existing_tables(): void
    {
        $this->outboxMigration()->down();
        $this->jobsMigration()->down();
        $this->assertFalse(Schema::hasTable('whatsapp_outbox'));
        $this->assertFalse(Schema::hasTable('jobs'));
        $this->assertDatabaseCount('projects', 2);
        $this->assertDatabaseCount('users', 1);
        $this->jobsMigration()->up();
        $this->outboxMigration()->up();
        $this->assertTrue(Schema::hasTable('whatsapp_outbox'));
    }
}
