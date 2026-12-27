<?php

namespace App\Support\Mobile;

use App\Models\EmployeeTask;
use App\Models\User;
use App\Support\Crm\TaskTeamAccess;
use Illuminate\Http\Request;

/**
 * Mobile supervision is read scope, never an effective identity. Keep it
 * aligned with the corresponding web roles and permission gates.
 */
final class EmployeeScope
{
    public static function capabilities(User $actor): array
    {
        $admin = $actor->hasAnyRole(['admin', 'superadmin']);
        return [
            'tasks' => $actor->can('read employee task') && EmployeeTask::canManageFor($actor),
            'attendance' => $actor->can('read attendance') && $admin,
            'crm' => $actor->can('read lead') && $admin,
        ];
    }

    public static function canSupervise(User $actor, string $module): bool
    {
        return self::capabilities($actor)[$module] ?? false;
    }

    public static function canBrowseEmployees(User $actor): bool
    {
        return in_array(true, self::capabilities($actor), true);
    }

    public static function directory(int $project)
    {
        return User::query()->where('project_id', $project)->where('status_id', 1);
    }

    /** Validate the same active project membership as the employee selector. */
    public static function validateMember(int $project, int $employee): int
    {
        abort_unless(self::directory($project)->whereKey($employee)->exists(), 403,
            'Select an active employee in this project.');
        return $employee;
    }

    public static function requestedEmployee(Request $request, User $actor, int $project, string $module): ?int
    {
        $validated = $request->validate(['employee_id' => 'nullable|integer|min:1']);
        if (!isset($validated['employee_id'])) return null;
        abort_unless(self::canSupervise($actor, $module), 403, 'Employee supervision is not permitted.');

        $employee=self::validateMember($project,(int)$validated['employee_id']);
        if ($module==='tasks'&&!TaskTeamAccess::isAdmin($actor))
            abort_unless($employee===(int)$actor->id||in_array($employee,TaskTeamAccess::teamUsers($actor,$project),true),403,'Select an employee assigned to your task team.');
        return $employee;
    }

    /** null = authorized project aggregate; positive ID = real project user. */
    public static function readEmployee(Request $request, User $actor, int $project, string $module): ?int
    {
        $employee = self::requestedEmployee($request, $actor, $project, $module);
        return $employee ?? (self::canSupervise($actor, $module) ? null : (int)$actor->id);
    }

    public static function ownsTask(User $actor, EmployeeTask $task): bool
    {
        return (int)$task->assigned_to === (int)$actor->id
            || ((int)$task->staffAssignee?->project_id === (int)$task->project_id
                && (int)$task->staffAssignee?->user_id === (int)$actor->id);
    }
}
