<?php

namespace Tests\Unit\Attendance;

use PHPUnit\Framework\TestCase;

final class EmployeeAttendanceModernListingContractTest extends TestCase
{
    private function source(string $path): string
    {
        return file_get_contents(dirname(__DIR__, 3).'/'.$path);
    }

    public function test_attendance_uses_finance_style_filters_and_independent_card_scrolling(): void
    {
        $view = $this->source('resources/views/admin/attendance/index.blade.php');
        self::assertStringContainsString('class="at-panel"', $view);
        self::assertStringContainsString('data-ajax-panel="attendance-records-panel"', $view);
        self::assertStringContainsString('data-ajax-form', $view);
        self::assertStringContainsString('name="from"', $view);
        self::assertStringContainsString('name="to"', $view);
        self::assertStringContainsString('name="employee_profile_id"', $view);
        self::assertStringContainsString("route('attendance.index')", $view);
        self::assertStringContainsString('class="at-table-wrap"', $view);
        self::assertStringContainsString('overflow:auto;overscroll-behavior:contain', $view);
        self::assertStringContainsString('position:sticky;top:0;z-index:2', $view);
        self::assertStringContainsString('tbody tr:nth-child(even)', $view);
        self::assertStringContainsString('border:1.5px solid', $view);
        self::assertStringContainsString("links('pagination::bootstrap-4')", $view);
        self::assertStringContainsString('$punches->firstItem()', $view);
        self::assertStringContainsString('$punches->lastItem()', $view);
    }

    public function test_attendance_listing_retains_profile_scoping_and_does_not_change_import_logic(): void
    {
        $view = $this->source('resources/views/admin/attendance/index.blade.php');
        $controller = $this->source('app/Http/Controllers/AttendanceController.php');
        $routes = $this->source('routes/web.php');

        self::assertStringContainsString('$punch->employee?->displayName()', $view);
        self::assertStringContainsString('$punch->employee->employee_code', $view);
        self::assertStringContainsString('Open Punch', $view);
        self::assertStringContainsString('Punch Out Recorded', $view);
        self::assertStringContainsString('No punch-out has been recorded yet', $view);
        self::assertStringNotContainsString('<h4><i class="fas fa-calendar-check mr-2 text-primary"></i>Attendance Records</h4>', $view);
        self::assertStringNotContainsString('<span class="at-counter">', $view);
        self::assertStringContainsString('Showing <strong>{{ $showingFrom }}–{{ $showingTo }}</strong> of <strong>{{ number_format($punches->total()) }}</strong> records', $view);
        self::assertStringContainsString("->where('project_id', \$projectId)", $controller);
        self::assertStringContainsString("->where('employee_profile_id', \$filters['employee_profile_id'])", $controller);
        self::assertStringContainsString("name('attendance.index')", $routes);
        self::assertStringNotContainsString('attendance:hikvision-sync', $view);
    }
}
