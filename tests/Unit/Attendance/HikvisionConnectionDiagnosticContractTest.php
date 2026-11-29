<?php

namespace Tests\Unit\Attendance;

use PHPUnit\Framework\TestCase;

final class HikvisionConnectionDiagnosticContractTest extends TestCase
{
    private function source(string $path): string
    {
        return file_get_contents(dirname(__DIR__,3).'/'.$path);
    }

    public function test_probe_is_read_only_uses_digest_and_reuses_verified_lan_restrictions(): void
    {
        $reader=$this->source('app/Services/Attendance/HikvisionIsapiReader.php');
        self::assertStringContainsString('public function probe(AttendanceDevice $device): array',$reader);
        self::assertStringContainsString('private function validatedTarget(AttendanceDevice $device): array',$reader);
        self::assertSame(2,substr_count($reader,'$this->validatedTarget($device)'));
        self::assertStringContainsString("'digest'",$reader);
        self::assertStringContainsString("'/ISAPI/System/deviceInfo'",$reader);
        self::assertStringContainsString("FILTER_FLAG_IPV4",$reader);
        self::assertStringContainsString("private RFC1918 LAN range",$reader);
        self::assertStringContainsString("'allow_redirects' => false",$reader);
        $probe=substr($reader,strpos($reader,'public function probe('),strpos($reader,'private function validatedTarget(')-strpos($reader,'public function probe('));
        self::assertStringNotContainsString('->save(',$probe);
        self::assertStringNotContainsString('->insert(',$probe);
    }

    public function test_connection_test_is_local_only_project_scoped_and_permission_guarded(): void
    {
        $controller=$this->source('app/Http/Controllers/AttendanceController.php');
        $routes=$this->source('routes/web.php');
        self::assertStringContainsString('public function testDevice(Request $request, AttendanceDevice $device,',$controller);
        self::assertStringContainsString("abort_unless(app()->environment('local'), 403",$controller);
        self::assertStringContainsString('device->project_id === $this->projectId()',$controller);
        self::assertStringContainsString('$reader->probe($device)',$controller);
        self::assertMatchesRegularExpression("/attendance\\/device\\/\\{device\\}\\/test[^;]+permission:update setting[^;]+attendance.device.test/s",$routes);
    }

    public function test_settings_exposes_diagnostic_without_automatically_importing_events(): void
    {
        $view=$this->source('resources/views/admin/attendance/settings-tab.blade.php');
        self::assertStringContainsString('id="as-test-device"',$view);
        self::assertStringContainsString("route('attendance.device.test'",$view);
        self::assertStringContainsString("on('click','#as-test-device'",$view);
        self::assertStringContainsString('read-only',$view);
        self::assertStringContainsString("on('click','#as-sync-preview'",$view);
        self::assertStringContainsString("on('click','#as-report-import'",$view);
    }
}
