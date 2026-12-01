<?php

namespace Tests\Unit\Attendance;

use Tests\TestCase;

final class HikvisionCloudPushReceiverContractTest extends TestCase
{
    public function test_public_receiver_is_authenticating_throttled_and_diagnostic_only(): void
    {
        $api = file_get_contents(base_path('routes/api.php'));
        $controller = file_get_contents(app_path('Http/Controllers/Api/AttendancePushController.php'));

        self::assertStringContainsString("Route::post('/v1/attendance/push/{device}/{token}'", $api);
        self::assertStringContainsString("->middleware('throttle:60,1')", $api);
        self::assertStringContainsString("hash_equals(", $controller);
        self::assertStringContainsString('hash(\'sha256\', $token)', $controller);
        self::assertStringContainsString('Crypt::encryptString($raw)', $controller);
        self::assertStringContainsString('insertOrIgnore', $controller);
        self::assertStringContainsString("'diagnostic_only'", $controller);
        self::assertStringContainsString("multipart/form-data", $controller);
        self::assertStringContainsString("input('event_log')", $controller);
        self::assertStringContainsString("Unsupported payload size", $controller);
        self::assertStringNotContainsString('EmployeeAttendanceRecord::create', $controller);
        self::assertStringNotContainsString('Punch::create', $controller);
    }

    public function test_registered_device_url_and_status_are_project_scoped_and_not_retrievable_as_plain_secret(): void
    {
        $web = file_get_contents(base_path('routes/web.php'));
        $controller = file_get_contents(app_path('Http/Controllers/AttendanceController.php'));
        $ui = file_get_contents(resource_path('views/admin/attendance/settings-tab.blade.php'));

        self::assertStringContainsString("attendance.device.push-register", $web);
        self::assertStringContainsString("attendance.device.push-status", $web);
        self::assertStringContainsString("(int) $".'device->project_id === $this->projectId()', $controller);
        self::assertStringContainsString('bin2hex(random_bytes(32))', $controller);
        self::assertStringContainsString('hash(\'sha256\', $token)', $controller);
        self::assertStringContainsString('push_last_seen_at', $controller);
        self::assertStringContainsString("data-push-register-url", $ui);
        self::assertStringContainsString("data-push-status-url", $ui);
        self::assertStringContainsString("as-cloud-push-generate", $ui);
        self::assertStringContainsString("as-cloud-push-check", $ui);
        self::assertStringContainsString('Generate / Rotate URL', $ui);
    }

    public function test_cloud_push_status_is_separate_from_local_sync_and_only_shares_safe_metadata(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/AttendanceController.php'));
        $ui = file_get_contents(resource_path('views/admin/attendance/settings-tab.blade.php'));

        self::assertStringContainsString("'local_verified' => (bool) $".'device->enabled', $controller);
        self::assertStringContainsString("'recent_samples' => $".'samples', $controller);
        self::assertStringContainsString('Crypt::decryptString', $controller);
        self::assertStringContainsString("'known_fields'", $controller);
        self::assertStringContainsString('Local:', $ui);
        self::assertStringContainsString('Cloud:', $ui);
        self::assertStringContainsString('as-cloud-push-sample-rows', $ui);
        self::assertStringContainsString('Recent receiver diagnostics', $ui);
        self::assertStringContainsString('as-cloud-push-sample-rows', $ui);
        self::assertStringNotContainsString("'raw_payload' =>", $controller);
        self::assertStringNotContainsString("'employee_id' => $".'decoded', $controller);
    }

    public function test_cloud_setup_uses_a_modal_not_an_inline_panel(): void
    {
        $ui = file_get_contents(resource_path('views/admin/attendance/settings-tab.blade.php'));
        self::assertStringContainsString('id="as-cloud-push-modal"', $ui);
        self::assertStringContainsString('modal-dialog-scrollable', $ui);
        self::assertStringContainsString("$('#as-cloud-push-modal').modal('show')", $ui);
        self::assertStringContainsString("hidden.bs.modal", $ui);
        self::assertStringContainsString('id="as-cloud-push-sample-rows"', $ui);
        self::assertStringNotContainsString('id="as-cloud-push-panel"', $ui);
    }

    public function test_push_inbox_adds_one_table_and_does_not_touch_accounting_or_postings(): void
    {
        $migration = file_get_contents(database_path('migrations/2026_11_30_210000_add_attendance_device_push_inbox.php'));
        self::assertStringContainsString("Schema::create('attendance_device_push_receipts'", $migration);
        self::assertStringContainsString("Schema::table('attendance_devices'", $migration);
        self::assertStringContainsString("->unique(['attendance_device_id', 'payload_hash']", $migration);
        self::assertStringNotContainsString('finance_posting', $migration);
    }
}
