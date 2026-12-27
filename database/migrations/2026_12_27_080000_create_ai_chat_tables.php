<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ai_chat_sessions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('project_id');
            $table->string('title',100)->default('New chat');
            $table->string('status',20)->default('active');
            $table->text('context_summary')->nullable();
            $table->longText('workflow_state')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamps();
            $table->index(['user_id','project_id','status','last_message_at'],'ai_chats_owner_recent');
            $table->index(['project_id','last_message_at'],'ai_chats_project_recent');
        });
        Schema::create('ai_chat_messages', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->uuid('session_id')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('parent_message_id')->nullable();
            $table->string('type',24);
            $table->longText('content')->nullable();
            $table->string('input_type',20)->nullable();
            $table->string('language',10)->nullable();
            $table->string('module',150)->nullable();
            $table->string('action',150)->nullable();
            $table->string('status',24)->nullable();
            $table->string('provider',32)->nullable();
            $table->string('model_id',150)->nullable();
            foreach(['input_tokens','output_tokens','cached_tokens'] as $field) $table->unsignedBigInteger($field)->nullable();
            $table->unsignedBigInteger('reserved_tokens')->default(0);
            $table->decimal('audio_seconds',12,3)->nullable();
            $table->decimal('reserved_audio_seconds',12,3)->default(0);
            $table->unsignedInteger('usage_unknown_count')->default(0);
            $table->unsignedInteger('request_count')->default(0);
            $table->decimal('estimated_cost',18,8)->nullable();
            $table->unsignedBigInteger('response_time_ms')->nullable();
            $table->string('error_code',64)->nullable();
            $table->string('feedback',10)->nullable();
            $table->json('metadata')->nullable();
            $table->date('quota_date')->nullable();
            $table->timestamps();
            $table->foreign('session_id')->references('id')->on('ai_chat_sessions')->nullOnDelete();
            $table->index(['session_id','id'],'ai_chat_messages_session_history');
            $table->index(['type','quota_date','user_id'],'ai_chat_messages_usage_day');
            $table->index(['project_id','user_id','quota_date'],'ai_chat_messages_owner_usage');
            $table->index(['type','created_at'],'ai_chat_messages_retention');
            $table->index(['type','status','created_at'],'ai_chat_assets_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_chat_messages');
        Schema::dropIfExists('ai_chat_sessions');
    }
};
