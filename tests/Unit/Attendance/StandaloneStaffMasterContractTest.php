<?php

namespace Tests\Unit\Attendance;

use PHPUnit\Framework\TestCase;

final class StandaloneStaffMasterContractTest extends TestCase
{
    private function src(string $path): string
    {
        return file_get_contents(dirname(__DIR__, 3).'/'.$path);
    }

    public function test_existing_employee_tables_are_reused_without_new_staff_or_attendance_tables(): void
    {
        $migration=$this->src('database/migrations/2026_11_29_210000_decouple_employee_profiles_from_login_users.php');
        self::assertStringNotContainsString('Schema::create(', $migration);
        foreach (['employee_profiles','attendance_device_user_mappings','attendance_device_events','punches','employee_attendance_records'] as $table) {
            self::assertStringContainsString("Schema::table('".$table."'", $migration);
        }
        foreach (['name','phone','email','cnic','address','emergency_contact','employee_profile_id'] as $field) {
            self::assertStringContainsString("'".$field."'", $migration);
        }
        self::assertStringContainsString("->unsignedBigInteger('user_id')->nullable()->change()", $migration);
    }

    public function test_staff_master_is_project_scoped_creates_no_login_and_saves_existing_employment_revisions(): void
    {
        $controller=$this->src('app/Http/Controllers/StaffDirectoryController.php');
        $view=$this->src('resources/views/admin/employees/staff-directory.blade.php');
        $routes=$this->src('routes/web.php');
        self::assertStringContainsString("getSelectedTown()", $controller);
        self::assertStringContainsString("EmployeeProfile::where('project_id',", $controller);
        self::assertStringContainsString("Rule::unique('employee_profiles','cnic')", $controller);
        self::assertStringContainsString("abort_if(\$request->filled('user_id')", $controller);
        self::assertStringContainsString('EmployeeEmploymentRevision::create(', $controller);
        self::assertStringContainsString("'salary_proration_method'=>\$data['salary_proration_method'] ?? 'manual_review'", $controller);
        self::assertStringNotContainsString('User::create(', $controller);
        self::assertStringContainsString('id="staffFormModal"', $view);
        self::assertStringContainsString('name="cnic"', $view);
        self::assertStringContainsString('name="basic_salary"', $view);
        self::assertStringContainsString('id="staff-code" readonly', $view);
        self::assertStringNotContainsString('name="employee_code" required', $view);
        self::assertStringContainsString('name="grace_minutes"', $view);
        self::assertStringContainsString('name="duty_start"', $view);
        self::assertStringContainsString('name="weekly_off_days[]"', $view);
        self::assertStringContainsString("name('staff.index')", $routes);
        self::assertStringContainsString("name('staff.save')", $routes);
    }

    public function test_machine_ids_link_employee_profiles_not_login_users(): void
    {
        $controller=$this->src('app/Http/Controllers/AttendanceController.php');
        $setting=$this->src('app/Http/Controllers/SettingController.php');
        $view=$this->src('resources/views/admin/attendance/settings-tab.blade.php');
        self::assertStringContainsString("'employee_profile_id' => ['required','integer'", $controller);
        self::assertStringContainsString("->where('employee_profile_id',\$profile->id)", $controller);
        self::assertStringContainsString('$mapping->user_id = null', $controller);
        self::assertStringContainsString('EmployeeProfile::query()->with(', $setting);
        self::assertStringContainsString('name="employee_profile_id"', $view);
        self::assertStringNotContainsString('<select name="user_id" class="form-control"', $view);
        self::assertStringContainsString('Legacy ERP user', $view);
    }

    public function test_hikvision_import_is_opt_in_and_existing_duplicate_staff_are_not_merged(): void
    {
        $controller=$this->src('app/Http/Controllers/AttendanceController.php');
        $view=$this->src('resources/views/admin/attendance/settings-tab.blade.php');
        $routes=$this->src('routes/web.php');
        self::assertStringContainsString('public function importDeviceStaff(', $controller);
        self::assertStringContainsString("can('create employee')", $controller);
        self::assertStringContainsString("device_user_ids", $controller);
        self::assertStringContainsString("'user_id'=>null", $controller);
        self::assertStringContainsString("'Already mapped; review it manually'", $controller);
        self::assertStringContainsString("'Same name exists; link to existing staff manually'", $controller);
        self::assertStringContainsString('id="as-report-create-staff"', $view);
        self::assertStringContainsString('selectedMachineIds=new Set()', $view);
        self::assertStringContainsString("name('attendance.device.staff-import')", $routes);
    }

    public function test_punch_ingest_and_snapshots_use_profile_identity_and_keep_legacy_punches(): void
    {
        $command=$this->src('app/Console/Commands/SyncHikvisionAttendance.php');
        $snapshot=$this->src('app/Http/Controllers/EmployeeAttendanceSnapshotController.php');
        $payroll=$this->src('app/Http/Controllers/EmployeePayrollPreviewController.php');
        self::assertStringContainsString("->where('staff.is_active',1)", $command);
        self::assertStringContainsString("['employee_profile_id']", $command);
        self::assertStringContainsString("'post_by' => null", $command);
        self::assertStringContainsString('$punchesByProfileDay', $snapshot);
        self::assertStringContainsString('$legacyPunchesByUserDay', $snapshot);
        self::assertStringContainsString('$profile->displayName()', $payroll);
    }
}
