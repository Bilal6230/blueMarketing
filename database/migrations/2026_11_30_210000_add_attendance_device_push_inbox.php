<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('attendance_devices', function (Blueprint $table) {
            $table->char('push_token_hash', 64)->nullable()->unique();
            $table->timestamp('push_last_seen_at')->nullable();
        });
        Schema::create('attendance_device_push_receipts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('attendance_device_id');
            $table->char('payload_hash', 64);
            $table->string('content_type', 120)->nullable();
            $table->unsignedInteger('payload_bytes');
            $table->longText('encrypted_payload');
            $table->string('processing_status', 32)->default('diagnostic_only');
            $table->timestamp('received_at');
            $table->unique(['attendance_device_id', 'payload_hash'], 'attendance_push_device_payload_unique');
            $table->index(['project_id', 'received_at'], 'attendance_push_project_time_idx');
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('attendance_device_push_receipts');
        Schema::table('attendance_devices', function (Blueprint $table) {
            $table->dropUnique(['push_token_hash']);
            $table->dropColumn(['push_token_hash', 'push_last_seen_at']);
        });
    }
};
