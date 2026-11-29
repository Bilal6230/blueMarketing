<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_device_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('attendance_device_id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('device_user_id', 100);
            $table->char('event_key', 64);
            $table->dateTime('event_at');
            $table->unsignedInteger('major')->nullable();
            $table->unsignedInteger('minor')->nullable();
            $table->string('attendance_status', 50)->nullable();
            $table->unsignedBigInteger('punch_id')->nullable();
            $table->timestamps();
            $table->unique(['attendance_device_id', 'event_key'], 'attendance_device_events_device_event_unique');
            $table->index(['project_id', 'user_id', 'event_at'], 'attendance_device_events_attendance_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_device_events');
    }
};
