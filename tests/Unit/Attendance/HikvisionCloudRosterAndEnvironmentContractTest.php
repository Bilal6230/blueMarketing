<?php

namespace Tests\Unit\Attendance;

use Tests\TestCase;

final class HikvisionCloudRosterAndEnvironmentContractTest extends TestCase
{
    public function test_local_device_credentials_do_not_decrypt_during_listing(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/AttendanceController.php'));
        self::assertStringContainsString("getRawOriginal('password')", $controller);
        self::assertStringContainsString('devicePasswordNeedsReentry', $controller);
        self::assertStringContainsString('DecryptException', $controller);
        self::assertStringNotContainsString("'has_password' => $".'device->password', $controller);
        self::assertStringContainsString("'password_reentry_required'", $controller);
    }

    public function test_corrupted_imported_device_credential_is_flagged_without_throwing(): void
    {
        $device = new \App\Models\AttendanceDevice();
        $device->setRawAttributes(['password' => 'ciphertext-from-another-app-key'], true);
        $method = new \ReflectionMethod(\App\Http\Controllers\AttendanceController::class, 'devicePasswordNeedsReentry');
        self::assertTrue($method->invoke(new \App\Http\Controllers\AttendanceController(), $device));

        $device->setRawAttributes(['password' => \Illuminate\Support\Facades\Crypt::encryptString('valid-local-secret')], true);
        self::assertFalse($method->invoke(new \App\Http\Controllers\AttendanceController(), $device));

        $device->setRawAttributes(['password' => null], true);
        self::assertFalse($method->invoke(new \App\Http\Controllers\AttendanceController(), $device));
    }

    public function test_live_machine_roster_requires_an_observed_id_and_explicit_staff_name(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/AttendanceController.php'));
        $service = file_get_contents(app_path('Services/Attendance/HikvisionCloudEventImporter.php'));
        $routes = file_get_contents(base_path('routes/web.php'));

        self::assertStringContainsString('public function observedUsers', $service);
        self::assertStringContainsString('AccessControllerEvent', $service);
        self::assertStringContainsString("limit(5000)", $service);
        self::assertStringContainsString("->where('project_id', $".'device->project_id)', $service);
        self::assertStringContainsString("'employees.*.name'", $controller);
        self::assertStringContainsString("if (!\$seen->has(\$id))", $controller);
        self::assertStringContainsString("EmployeeProfile::create", $controller);
        self::assertStringContainsString("AttendanceDeviceUserMapping::create", $controller);
        self::assertStringContainsString("ProjectEmployeeCode::nextStaff", $controller);
        self::assertStringContainsString("permission:create employee", $routes);
        self::assertStringContainsString("attendance.device.cloud-create-staff", $routes);
    }

    public function test_old_encrypted_password_is_replaced_before_laravel_dirty_cast_comparison(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/AttendanceController.php'));
        self::assertStringContainsString("if (\$device->exists && \$this->devicePasswordNeedsReentry(\$device))", $controller);
        self::assertStringContainsString("\$attributes['password'] = null;", $controller);
        self::assertStringContainsString('$device->setRawAttributes($attributes, true)', $controller);
        self::assertStringContainsString("Enter the Hikvision device password", $controller);
    }

    public function test_offline_full_roster_can_be_exported_locally_and_imported_by_an_authorized_admin(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/AttendanceController.php'));
        $ui = file_get_contents(resource_path('views/admin/attendance/settings-tab.blade.php'));
        self::assertStringContainsString('id="as-report-export-roster"', $ui);
        self::assertStringContainsString('id="as-cloud-roster-import"', $ui);
        self::assertStringContainsString('bluemarketing-hikvision-roster-v1', $ui);
        self::assertStringContainsString('reader.readAsText(file)', $ui);
        self::assertStringContainsString('cloudRoster.users', $ui);
        self::assertStringContainsString("'local_roster' => ['sometimes', 'array', 'max:3000']", $controller);
        self::assertStringContainsString("'local_device_host' =>", $controller);
        self::assertStringContainsString("'local_device_model' =>", $controller);
        self::assertStringContainsString('hash_equals((string) $device->host', $controller);
        self::assertStringContainsString("can('create employee')", $controller);
    }

    public function test_ui_separates_local_lan_diagnostics_and_cloud_import(): void
    {
        $ui = file_get_contents(resource_path('views/admin/attendance/settings-tab.blade.php'));
        self::assertStringContainsString("@unless(app()->environment('local'))", $ui);
        self::assertStringContainsString("@if(app()->environment('local'))", $ui);
        self::assertStringContainsString('Fetch Machine Employees', $ui);
        self::assertStringContainsString('Machine Employees', $ui);
        self::assertStringContainsString('data-cloud-tab="staff"', $ui);
        self::assertStringContainsString('as-cloud-users-create', $ui);
        self::assertStringContainsString('as-cloud-users-all', $ui);
        self::assertStringContainsString('as-device-secret-note', $ui);
    }
}
