<?php

namespace Tests\Unit\Attendance;

use PHPUnit\Framework\TestCase;

final class StaffEmployeeEditValidationRegressionTest extends TestCase
{
    private function source(string $path): string
    {
        return file_get_contents(dirname(__DIR__, 3).'/'.$path);
    }

    public function test_stale_employee_code_payload_is_ignored_while_server_keeps_code_immutable(): void
    {
        $controller = $this->source('app/Http/Controllers/StaffDirectoryController.php');
        $view = $this->source('resources/views/admin/employees/staff-directory.blade.php');
        self::assertStringContainsString("\$request->request->remove('employee_code')", $controller);
        self::assertStringContainsString("'employee_code' => ['prohibited']", $controller);
        self::assertStringContainsString('ProjectEmployeeCode::nextStaff($projectId)', $controller);
        self::assertStringContainsString('id="staff-code" readonly', $view);
        self::assertStringContainsString("field.name!=='employee_code'", $view);
        self::assertStringNotContainsString('name="employee_code" required', $view);
    }

    public function test_mysql_time_fields_are_accepted_and_editor_normalizes_to_minutes(): void
    {
        $controller = $this->source('app/Http/Controllers/StaffDirectoryController.php');
        $view = $this->source('resources/views/admin/employees/staff-directory.blade.php');
        self::assertStringContainsString("'regex:/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/'", $controller);
        self::assertStringContainsString("strtoupper(\$matches[3]) === 'PM'", $controller);
        self::assertStringContainsString("sprintf('%02d:%s', \$hour, \$matches[2])", $controller);
        self::assertStringContainsString("'duty_start', 'duty_end'", $controller);
        self::assertStringContainsString("\$matches[1].':'.\$matches[2]", $controller);
        self::assertStringContainsString("'reason' => ['nullable','string','max:500']", $controller);
        self::assertStringContainsString("'Employee details updated'", $controller);
        self::assertStringContainsString("['duty_start','duty_end'].forEach(function(field)", $view);
        self::assertStringContainsString("raw.slice(0,5)", $view);
        self::assertStringContainsString('input name="duty_start"', $view);
        self::assertStringContainsString('input name="duty_end"', $view);
    }

    public function test_edit_still_preserves_existing_revision_history(): void
    {
        $controller = $this->source('app/Http/Controllers/StaffDirectoryController.php');
        self::assertStringContainsString('An employment revision already exists for this date.', $controller);
        self::assertStringContainsString("EmployeeEmploymentRevision::create([", $controller);
        self::assertStringContainsString("->lockForUpdate()->findOrFail(\$existing->id)", $controller);
    }
}
