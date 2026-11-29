<?php

namespace Tests\Unit\Attendance;

use PHPUnit\Framework\TestCase;

final class AttendancePostImportReconciliationContractTest extends TestCase
{
    private function source(string $path): string
    {
        return file_get_contents(dirname(__DIR__, 3).'/'.$path);
    }

    public function test_refresh_is_explicit_and_requires_both_attendance_grants(): void
    {
        $routes=$this->source('routes/web.php');
        $view=$this->source('resources/views/admin/employees/attendance.blade.php');
        self::assertStringContainsString("name('employee-attendance.refresh-unreviewed')", $routes);
        self::assertStringContainsString("['permission:create attendance','permission:update attendance']", $routes);
        self::assertStringContainsString("route('employee-attendance.refresh-unreviewed')", $view);
        self::assertStringContainsString('Refresh Unreviewed from Punches', $view);
        self::assertStringContainsString('Reviewed days will remain unchanged', $view);
    }

    public function test_refresh_updates_only_unreviewed_source_fields_with_audit(): void
    {
        $controller=$this->source('app/Http/Controllers/EmployeeAttendanceSnapshotController.php');
        $start=strpos($controller,'public function refreshUnreviewed(');
        $end=strpos($controller,'public function review(', $start);
        self::assertNotFalse($start);
        self::assertNotFalse($end);
        $block=substr($controller,$start,$end-$start);
        foreach ([
            "->where('status', 'unreviewed')",
            "->whereNull('reviewed_at')",
            "->where('project_id', \$projectId)",
            "->lockForUpdate()->get()",
            "'action' => 'unreviewed_source_refreshed'",
            "'old_values' => json_encode(\$before",
            "'source_punch_ids' => \$sourceIds",
            "'actor_id' => \$request->user()->id",
            "'reason' => 'Explicit refresh from imported punches; status remains unreviewed'",
        ] as $expected) {
            self::assertStringContainsString($expected, $block);
        }
        self::assertStringNotContainsString('$record->status =', $block);
        self::assertStringNotContainsString('$record->reviewed_at =', $block);
        self::assertStringNotContainsString("->delete(", $block);
    }
}
