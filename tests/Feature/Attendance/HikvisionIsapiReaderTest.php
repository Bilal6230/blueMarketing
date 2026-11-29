<?php

namespace Tests\Feature\Attendance;

use App\Models\AttendanceDevice;
use App\Services\Attendance\HikvisionIsapiReader;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class HikvisionIsapiReaderTest extends TestCase
{
    private function localDevice(string $host = '192.168.0.195'): AttendanceDevice
    {
        return new AttendanceDevice([
            'project_id' => 1,
            'name' => 'Office Hikvision',
            'model' => 'DS-K1T320EFWX',
            'vendor' => 'Hikvision',
            'host' => $host,
            'port' => 80,
            'connection_type' => 'network',
            'protocol' => 'ISAPI',
            'username' => 'admin',
            'password' => 'test-secret',
        ]);
    }

    public function test_reader_fetches_access_events_without_a_real_device(): void
    {
        Http::preventStrayRequests();
        // Match regardless of URL normalization (Guzzle removes default :80).
        // Never let a unit test reach the registered physical attendance machine.
        Http::fake(function ($request) {
            return Http::response([
                'AcsEvent' => [
                    'totalMatches' => 1,
                    'numOfMatches' => 1,
                    'InfoList' => [[
                        'employeeNoString' => '1004',
                        'major' => 5,
                        'minor' => 75,
                        'time' => '2026-11-10T09:17:00+05:00',
                    ]],
                ],
            ]);
        });

        $events = app(HikvisionIsapiReader::class)->read(
            $this->localDevice(), '2026-11-10', '2026-11-10'
        );
        $this->assertCount(1, $events);
        $this->assertSame('1004', $events[0]['employeeNoString']);
        Http::assertSent(fn ($request) =>
            $request->method() === 'POST'
            && str_contains($request->url(), '/ISAPI/AccessControl/AcsEvent?format=json')
            && $request['AcsEventCond']['major'] === 5
            && $request['AcsEventCond']['searchResultPosition'] === 0
        );
    }

    public function test_reader_rejects_non_lan_hosts_before_calling_http(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        $this->expectException(RuntimeException::class);
        app(HikvisionIsapiReader::class)->read(
            $this->localDevice('8.8.8.8'), '2026-11-10', '2026-11-10'
        );
    }
}
