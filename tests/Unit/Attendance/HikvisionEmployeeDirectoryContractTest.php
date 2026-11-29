<?php

namespace Tests\Unit\Attendance;

use PHPUnit\Framework\TestCase;

final class HikvisionEmployeeDirectoryContractTest extends TestCase
{
    private function source(string $path): string
    {
        return file_get_contents(dirname(__DIR__, 3).'/'.$path);
    }

    public function test_employee_search_uses_bounded_lan_only_read_only_pagination(): void
    {
        $reader = $this->source('app/Services/Attendance/HikvisionIsapiReader.php');
        self::assertStringContainsString('public function users(AttendanceDevice $device): array', $reader);
        self::assertStringContainsString('$this->validatedTarget($device)', $reader);
        self::assertStringContainsString("'/ISAPI/AccessControl/UserInfo/Search?format=json'", $reader);
        self::assertStringContainsString("'UserInfoSearchCond' => [", $reader);
        self::assertStringContainsString("'searchResultPosition' => \$position", $reader);
        self::assertStringContainsString('for ($page = 0; $page < 100; $page++)', $reader);
        self::assertStringContainsString('array_values($result)', $reader);
        self::assertStringContainsString("'digest'", $reader);
        $start = strpos($reader, 'public function users(');
        $end = strpos($reader, 'public function read(', $start);
        $section = substr($reader, $start, $end - $start);
        self::assertStringNotContainsString('->save(', $section);
        self::assertStringNotContainsString('->insert(', $section);
        self::assertStringNotContainsString("'password' =>", $section);
        self::assertStringNotContainsString("'faceURL' =>", $section);
    }

    public function test_employee_directory_is_scoped_and_displays_only_whitelisted_profile_fields(): void
    {
        $controller = $this->source('app/Http/Controllers/AttendanceController.php');
        $view = $this->source('resources/views/admin/attendance/settings-tab.blade.php');
        $routes = $this->source('routes/web.php');
        self::assertStringContainsString('public function deviceUsers(Request $request, AttendanceDevice $device,', $controller);
        self::assertStringContainsString("abort_unless(app()->environment('local'), 403)", $controller);
        self::assertStringContainsString('device->project_id === $this->projectId()', $controller);
        self::assertStringContainsString('$reader->users($device)', $controller);
        self::assertStringContainsString("'attendance_device_id', \$device->id", $controller);
        self::assertStringContainsString('id="as-fetch-users"', $view);
        self::assertStringContainsString("route('attendance.device.users'", $view);
        self::assertStringContainsString("on('click','#as-fetch-users'", $view);
        self::assertStringContainsString('id="as-report-tbody"', $view);
        self::assertStringContainsString('Not mapped', $view);
        self::assertMatchesRegularExpression('/attendance\\/device\\/\\{device\\}\\/users[^;]*permission:update setting[^;]*attendance.device.users/s', $routes);
    }
}
