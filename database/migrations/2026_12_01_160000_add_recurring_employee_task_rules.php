<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('employee_task_recurrences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->index();
            $table->unsignedBigInteger('assigned_to')->index();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->string('title', 255);
            $table->text('description')->nullable();
            $table->string('priority', 15)->default('medium');
            $table->unsignedSmallInteger('repeat_every')->default(1);
            $table->string('repeat_unit', 10)->default('days');
            $table->unsignedSmallInteger('due_after_days')->default(0);
            $table->dateTime('next_run_at')->index();
            $table->dateTime('ends_at')->nullable();
            $table->dateTime('last_run_at')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });
        Schema::table('employee_tasks', function (Blueprint $table) {
            $table->unsignedBigInteger('recurrence_id')->nullable()->index();
            $table->dateTime('scheduled_for')->nullable();
            $table->unique(['recurrence_id', 'scheduled_for'], 'employee_tasks_recurrence_occurrence_unique');
        });
    }

    public function down(): void
    {
        Schema::table('employee_tasks', function (Blueprint $table) {
            $table->dropUnique('employee_tasks_recurrence_occurrence_unique');
            $table->dropColumn(['recurrence_id', 'scheduled_for']);
        });
        Schema::dropIfExists('employee_task_recurrences');
    }
};
