<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_outbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->restrictOnDelete();
            $table->string('source_type', 80);
            $table->unsignedBigInteger('source_id');
            $table->string('recipient_phone', 16);
            $table->text('message');
            $table->text('attachment_path')->nullable();
            $table->char('attachment_sha256', 64)->nullable();
            $table->enum('mode', ['free', 'api']);
            $table->enum('status', [
                'prepared', 'queued', 'manual_opened', 'manual_confirmed',
                'sending', 'accepted', 'sent', 'delivered', 'read',
                'failed', 'uncertain', 'cancelled',
            ])->default('prepared');
            $table->dateTime('scheduled_at')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->dateTime('next_attempt_at')->nullable();
            $table->uuid('claim_token')->nullable();
            $table->dateTime('claimed_until')->nullable();
            $table->string('provider_account_id', 100)->nullable();
            $table->string('provider_message_id', 191)->nullable();
            $table->char('idempotency_key', 64);
            $table->string('last_error', 255)->nullable();
            $table->json('metadata')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('manual_confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->dateTime('manual_confirmed_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('delivered_at')->nullable();
            $table->dateTime('read_at')->nullable();
            $table->timestamps();

            $table->unique(['project_id', 'idempotency_key'], 'wa_outbox_project_event_unique');
            $table->unique(['provider_account_id', 'provider_message_id'], 'wa_outbox_provider_unique');
            $table->index(['project_id', 'source_type', 'source_id'], 'wa_outbox_source_idx');
            $table->index(['project_id', 'created_at'], 'wa_outbox_history_idx');
            $table->index(['mode', 'status', 'scheduled_at', 'id'], 'wa_outbox_due_idx');
            $table->index(['mode', 'status', 'next_attempt_at', 'id'], 'wa_outbox_retry_idx');
            $table->index(['status', 'claimed_until'], 'wa_outbox_claim_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_outbox');
    }
};
