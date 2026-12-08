<?php

namespace Tests\Unit\Attendance;

use PHPUnit\Framework\TestCase;

final class AttendanceMachineModalFlowContractTest extends TestCase
{
    private function source(string $path): string
    {
        return file_get_contents(dirname(__DIR__, 3).'/'.$path);
    }

    public function test_every_machine_operation_uses_the_shared_results_modal(): void
    {
        $view = $this->source('resources/views/admin/attendance/settings-tab.blade.php');

        self::assertStringContainsString('id="as-report-modal"', $view);
        self::assertStringContainsString("$('#as-report-modal').appendTo('body')", $view);
        self::assertStringContainsString('function openReport(title,subtitle)', $view);
        self::assertStringContainsString('id="as-report-search"', $view);
        self::assertStringContainsString('id="as-report-tbody"', $view);
        self::assertStringContainsString('id="as-report-filter"', $view);
        self::assertStringContainsString('id="as-report-prev"', $view);
        self::assertStringContainsString('id="as-report-next"', $view);

        foreach (['as-fetch-users', 'as-test-device', 'as-sync-preview', 'as-sync-import'] as $button) {
            self::assertStringContainsString("on('click','#".$button."'", $view);
        }

        self::assertStringContainsString("route('attendance.device.preview'", $view);
        self::assertStringContainsString("route('attendance.device.users'", $view);
        self::assertStringContainsString("route('attendance.device.test'", $view);
        self::assertStringContainsString("$('#as-report-import').on('click'", $view);
        self::assertStringContainsString('reportPageSize=25', $view);
        self::assertStringContainsString("['machine_employee','Machine Employee']", $view);
        self::assertStringContainsString("['erp_employee','ERP Employee']", $view);
        self::assertStringNotContainsString('id="as-users-panel"', $view);
        self::assertStringNotContainsString('id="as-sync-output"', $view);
    }

    public function test_first_saved_machine_is_auto_selected_and_mapping_lists_staff_profiles(): void
    {
        $view = $this->source('resources/views/admin/attendance/settings-tab.blade.php');
        $settings = $this->source('app/Http/Controllers/SettingController.php');

        self::assertStringContainsString('var firstSavedDevice=$mapSelect.find(', $view);
        self::assertStringContainsString('if(firstSavedDevice)chooseDevice(firstSavedDevice)', $view);
        self::assertStringContainsString('EmployeeProfile::query()->with(', $settings);
        self::assertStringContainsString("->where('project_id', \$projectId)->where('is_active', 1)", $settings);
        self::assertStringContainsString('Select an existing Staff Employee and enter the matching machine user ID.', $view);
        self::assertStringContainsString('@foreach($attendanceEmployees as $employee)', $view);
        self::assertStringContainsString('name="employee_profile_id"', $view);
        self::assertStringNotContainsString('name="user_id" class="form-control"', $view);
    }

    public function test_structured_preview_is_read_only_and_project_scoped(): void
    {
        $controller = $this->source('app/Http/Controllers/AttendanceController.php');
        $routes = $this->source('routes/web.php');

        self::assertStringContainsString('public function previewDevice(Request $request, AttendanceDevice $device,', $controller);
        self::assertStringContainsString('device->project_id === $this->projectId()', $controller);
        self::assertStringContainsString("abort_unless(app()->environment('local'), 403)", $controller);
        self::assertStringContainsString("'read_only' => true", $controller);
        self::assertStringContainsString("'machine_employee' => \$machineNames[\$id] ?? null", $controller);
        self::assertStringContainsString("'classification' => !\$normal", $controller);
        self::assertMatchesRegularExpression(
            '/attendance\\/device\\/\\{device\\}\\/preview[^;]*permission:update setting[^;]*attendance.device.preview/s',
            $routes
        );

        $from = strpos($controller, 'public function previewDevice(');
        $to = strpos($controller, 'public function syncDevice(', $from);
        $preview = substr($controller, $from, $to - $from);
        self::assertStringNotContainsString('->save(', $preview);
        self::assertStringNotContainsString('DB::table(', $preview);
        self::assertStringNotContainsString('Artisan::call(', $preview);
    }
}
