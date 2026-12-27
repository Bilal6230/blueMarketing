<?php

namespace Tests\Unit\Tasks;

use App\Models\EmployeeTask;
use App\Models\EmployeeTaskRecurrence;
use App\Models\EmployeeProfile;
use Tests\TestCase;

final class EmployeeTaskStaffAssigneeContractTest extends TestCase
{
    public function test_task_and_recurring_assignees_use_staff_master_not_login_directory(): void
    {
        $tasks=file_get_contents(app_path('Http/Controllers/EmployeeTaskController.php'));
        $repeats=file_get_contents(app_path('Http/Controllers/TaskRecurrenceController.php'));
        $taskView=file_get_contents(resource_path('views/admin/employee-tasks/index.blade.php'));
        $repeatView=file_get_contents(resource_path('views/admin/employee-tasks/recurrences.blade.php'));

        foreach ([$tasks,$repeats] as $controller) {
            self::assertStringContainsString('TaskTeamAccess::staff', $controller);
            self::assertStringContainsString("'employee_profile_id'=>['required','integer'", $controller);
            self::assertStringContainsString('Rule::in(TaskTeamAccess::staff', $controller);
            self::assertStringContainsString("'assigned_to'", $controller);
            self::assertStringNotContainsString("'employees'=>User::where(", $controller);
        }
        $scope=file_get_contents(app_path('Support/Crm/TaskTeamAccess.php'));
        self::assertStringContainsString('EmployeeProfile::where', $scope);
        self::assertStringContainsString("where('is_active',true)", $scope);
        foreach ([$taskView,$repeatView] as $view) {
            self::assertStringContainsString('name="employee_profile_id"', $view);
            self::assertStringContainsString('data-field="employee_profile_id"', $view);
            self::assertStringContainsString('staffAssignee?->displayName()', $view);
            self::assertStringContainsString('$employee->employee_code', $view);
            self::assertStringNotContainsString('name="assigned_to"', $view);
        }
    }

    public function test_standalone_staff_without_login_can_receive_scheduled_tasks(): void
    {
        $scheduler=file_get_contents(app_path('Services/Tasks/RecurringTaskGenerator.php'));
        $migration=file_get_contents(database_path('migrations/2026_12_01_210000_assign_employee_tasks_to_staff_profiles.php'));
        self::assertStringContainsString("EmployeeProfile::query()", $scheduler);
        self::assertStringContainsString("'employee_profile_id'=>".'$staff?->id', $scheduler);
        self::assertStringContainsString("'assigned_to'=>".'$assignee?->id', $scheduler);
        self::assertStringContainsString('if ($task) $notification=[$assignee,$task];', $scheduler);
        self::assertStringContainsString('if ($recipient && $recipient->deleted_at===null', $scheduler);
        self::assertStringContainsString('insertOrIgnore', $scheduler);
        self::assertStringContainsString('lockForUpdate()', $scheduler);
        self::assertStringContainsString("'assigned_to')->nullable()->change()", $migration);
        self::assertStringContainsString("'employee_profile_id')->nullable()", $migration);
        self::assertStringContainsString("Standalone Staff tasks exist", $migration);
    }

    public function test_employee_task_models_keep_legacy_user_link_and_new_staff_profile_link(): void
    {
        $task=new EmployeeTask();
        $recurrence=new EmployeeTaskRecurrence();
        self::assertTrue(in_array('employee_profile_id',$task->getFillable(),true));
        self::assertTrue(in_array('employee_profile_id',$recurrence->getFillable(),true));
        self::assertSame(EmployeeProfile::class,$task->staffAssignee()->getRelated()::class);
        self::assertSame(EmployeeProfile::class,$recurrence->staffAssignee()->getRelated()::class);
    }
}
