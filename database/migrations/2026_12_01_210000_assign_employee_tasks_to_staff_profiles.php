<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('employee_tasks', function (Blueprint $table) {
            // A Staff employee need not have an ERP login. Keep the former
            // optional user reference for legacy rows and notifications.
            $table->unsignedBigInteger('assigned_to')->nullable()->change();
            $table->unsignedBigInteger('employee_profile_id')->nullable()->after('assigned_to');
            $table->index(['project_id','employee_profile_id','status'], 'employee_tasks_staff_project_status_idx');
        });
        Schema::table('employee_task_recurrences', function (Blueprint $table) {
            $table->unsignedBigInteger('assigned_to')->nullable()->change();
            $table->unsignedBigInteger('employee_profile_id')->nullable()->after('assigned_to');
            $table->index(['project_id','employee_profile_id','is_active'], 'employee_recurrences_staff_project_idx');
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('employee_tasks')->whereNull('assigned_to')->exists()
            || \Illuminate\Support\Facades\DB::table('employee_task_recurrences')->whereNull('assigned_to')->exists()) {
            throw new \RuntimeException('Standalone Staff tasks exist; cannot restore non-nullable login user assignment.');
        }
        Schema::table('employee_tasks', function (Blueprint $table) {
            $table->dropIndex('employee_tasks_staff_project_status_idx');
            $table->dropColumn('employee_profile_id');
            $table->unsignedBigInteger('assigned_to')->nullable(false)->change();
        });
        Schema::table('employee_task_recurrences', function (Blueprint $table) {
            $table->dropIndex('employee_recurrences_staff_project_idx');
            $table->dropColumn('employee_profile_id');
            $table->unsignedBigInteger('assigned_to')->nullable(false)->change();
        });
    }
};