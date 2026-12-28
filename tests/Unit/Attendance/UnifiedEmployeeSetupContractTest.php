<?php

namespace Tests\Unit\Attendance;

use PHPUnit\Framework\TestCase;

final class UnifiedEmployeeSetupContractTest extends TestCase
{
    private function source(string $path): string
    {
        return file_get_contents(dirname(__DIR__, 3).'/'.$path);
    }

    public function test_employee_setup_has_only_definitions_and_audit_not_a_second_employee_create_form(): void
    {
        $definitions = $this->source('resources/views/admin/employees/definitions.blade.php');
        $staff = $this->source('resources/views/admin/employees/staff-directory.blade.php');
        $routes = $this->source('routes/web.php');
        self::assertStringContainsString('Departments &amp; Roles', $definitions);
        self::assertStringContainsString('Definition Change History', $definitions);
        self::assertStringContainsString("route('staff.index')", $definitions);
        self::assertStringNotContainsString('employeeProfileModal', $definitions);
        self::assertStringNotContainsString('Add employee profile', $definitions);
        self::assertStringNotContainsString('id="employee-profile-form"', $definitions);
        self::assertStringNotContainsString('Saved Employee Profiles', $definitions);
        self::assertStringContainsString('id="staffFormModal"', $staff);
        self::assertStringContainsString("redirect()->route('staff.index')", $routes);
    }

    public function test_staff_and_definition_codes_are_generated_inside_project_transactions(): void
    {
        $generator = $this->source('app/Support/Employees/ProjectEmployeeCode.php');
        $staff = $this->source('app/Http/Controllers/StaffDirectoryController.php');
        $definitions = $this->source('app/Http/Controllers/EmployeeDefinitionController.php');
        $import = $this->source('app/Http/Controllers/AttendanceController.php');
        $staffView = $this->source('resources/views/admin/employees/staff-directory.blade.php');
        $definitionsView = $this->source('resources/views/admin/employees/definitions.blade.php');

        foreach (['STF','DEP','DES','CAT'] as $prefix) {
            self::assertStringContainsString("'".$prefix."'", $generator);
        }
        self::assertStringContainsString("->where('project_id', \$projectId)", $generator);
        self::assertStringContainsString("->lockForUpdate()->firstOrFail()", $staff);
        self::assertStringContainsString("ProjectEmployeeCode::nextStaff(\$projectId)", $staff);
        self::assertStringContainsString("ProjectEmployeeCode::nextStaff(\$projectId)", $import);
        self::assertStringContainsString("ProjectEmployeeCode::nextDefinition(\$projectId, \$data['kind'])", $definitions);
        self::assertStringContainsString("'employee_code' => ['prohibited']", $staff);
        self::assertStringContainsString("'code' => ['prohibited']", $definitions);
        self::assertStringContainsString('id="staff-code" readonly', $staffView);
        self::assertStringNotContainsString('name="employee_code" required', $staffView);
        self::assertStringContainsString('Generated automatically on Save', $definitionsView);
    }

    public function test_advanced_employment_terms_and_existing_history_are_preserved(): void
    {
        $view = $this->source('resources/views/admin/employees/staff-directory.blade.php');
        $staff = $this->source('app/Http/Controllers/StaffDirectoryController.php');
        foreach (['grace_minutes','absence_deduction','half_day_deduction',
            'short_leave_deduction','overtime_method','overtime_rate'] as $field) {
            self::assertStringContainsString('name="'.$field.'"', $view);
        }
        self::assertStringContainsString("'allowances'=>\$previous?->allowances ?? []", $staff);
        self::assertStringContainsString("\$latePolicy=\$previous?->late_fine_policy??[]", $staff);
        self::assertStringContainsString("'late_fine_policy'=>\$latePolicy", $staff);
        self::assertStringContainsString("'other_adjustments'=>\$previous?->other_adjustments ?? []", $staff);
        self::assertStringContainsString("EmployeeEmploymentRevision::create(", $staff);
    }
}
