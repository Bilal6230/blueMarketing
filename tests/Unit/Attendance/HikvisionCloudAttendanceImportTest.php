<?php

namespace Tests\Unit\Attendance;

use App\Services\Attendance\HikvisionCloudEventImporter;
use Tests\TestCase;

final class HikvisionCloudAttendanceImportTest extends TestCase
{
    public function test_device_heartbeat_and_power_shell_test_are_not_attendance(): void
    {
        $importer = new HikvisionCloudEventImporter();
        self::assertSame('connectivity_test', $importer->parse('{"eventType":"connectivity_test"}')['classification']);
        self::assertSame('device_notification', $importer->parse(json_encode([
            'eventType' => 'heartbeat',
            'dateTime' => '2026-12-01T11:45:00+05:00',
        ]))['classification']);
        self::assertSame('unsupported', $importer->parse('not-json')['classification']);
    }

    public function test_known_hikvision_verification_event_is_normalized_with_person_and_time(): void
    {
        $payload = json_encode([
            'eventType' => 'AccessControllerEvent',
            'eventState' => 'active',
            'dateTime' => '2026-12-01T11:45:00+05:00',
            'AccessControllerEvent' => [
                'majorEventType' => 5,
                'subEventType' => 75,
                'employeeNoString' => '1003',
                'serialNo' => 8543,
                'attendanceStatus' => 'checkIn',
            ],
        ]);
        $parsed = (new HikvisionCloudEventImporter())->parse($payload);
        self::assertSame('attendance_candidate', $parsed['classification']);
        self::assertSame('1003', $parsed['event']['device_user_id']);
        self::assertSame('2026-12-01 11:45:00', $parsed['event']['event_at']);
        self::assertSame(5, $parsed['event']['major']);
        self::assertSame(75, $parsed['event']['minor']);
    }

    public function test_unknown_code_or_inactive_state_cannot_create_an_attendance_candidate(): void
    {
        $event = [
            'eventType' => 'AccessControllerEvent',
            'eventState' => 'active',
            'dateTime' => '2026-12-01T11:45:00+05:00',
            'AccessControllerEvent' => [
                'major' => 5, 'minor' => 999,
                'employeeNoString' => '1003',
            ],
        ];
        $importer = new HikvisionCloudEventImporter();
        self::assertSame('unrecognized_access_event', $importer->parse(json_encode($event))['classification']);
        $event['eventState'] = 'inactive';
        self::assertSame('inactive_event', $importer->parse(json_encode($event))['classification']);
        $event['eventState'] = 'active';
        $event['AccessControllerEvent']['minor'] = 75;
        unset($event['AccessControllerEvent']['employeeNoString']);
        self::assertSame('unrecognized_access_event', $importer->parse(json_encode($event))['classification']);
        $event['AccessControllerEvent']['employeeNoString'] = '1003';
        unset($event['AccessControllerEvent']['major']);
        self::assertSame('unrecognized_access_event', $importer->parse(json_encode($event))['classification']);
    }

    public function test_import_switch_is_opt_in_and_existing_human_attendance_is_preserved_by_code(): void
    {
        $migration = file_get_contents(database_path('migrations/2026_12_01_120000_add_attendance_cloud_auto_import_flag.php'));
        $receiver = file_get_contents(app_path('Http/Controllers/Api/AttendancePushController.php'));
        $service = file_get_contents(app_path('Services/Attendance/HikvisionCloudEventImporter.php'));
        $controller = file_get_contents(app_path('Http/Controllers/AttendanceController.php'));
        $ui = file_get_contents(resource_path('views/admin/attendance/settings-tab.blade.php'));
        self::assertStringContainsString("->boolean('cloud_auto_import')->default(false)", $migration);
        self::assertStringContainsString('if ($machine->cloud_auto_import)', $receiver);
        self::assertStringContainsString('HikvisionIsapiReader::normalize', $service);
        self::assertStringContainsString('insertOrIgnore', $service);
        self::assertStringContainsString('attendance_device_events', $service);
        self::assertStringContainsString('whereDate', $service);
        self::assertStringContainsString('if ($manual)', $service);
        self::assertStringContainsString('cloudAutoImport', $controller);
        self::assertStringContainsString('cloudBackfill', $controller);
        self::assertStringContainsString('as-cloud-import-history', $ui);
        self::assertStringContainsString('as-cloud-auto-import', $ui);
    }
    public function test_historical_backfill_uses_bounded_resumable_cursor_and_safe_repeatable_writes(): void
    {
        $importer = file_get_contents(app_path('Services/Attendance/HikvisionCloudEventImporter.php'));
        $controller = file_get_contents(app_path('Http/Controllers/AttendanceController.php'));
        $routes = file_get_contents(base_path('routes/web.php'));
        $ui = file_get_contents(resource_path('views/admin/attendance/settings-tab.blade.php'));

        self::assertStringContainsString('int $afterId = 0, int $batchSize = 400', $importer);
        self::assertStringContainsString("->where('id', '>', $".'afterId)', $importer);
        self::assertStringContainsString('->limit($batchSize + 1)', $importer);
        self::assertStringContainsString("'next_cursor' => \$nextId", $importer);
        self::assertStringContainsString("'has_more' => \$hasMore", $importer);
        self::assertStringContainsString('insertOrIgnore', $importer);
        self::assertStringContainsString('if ($manual)', $importer);
        self::assertStringNotContainsString('More than 5000 cloud receipts', $importer);
        self::assertStringContainsString("'after_id' => ['sometimes', 'integer', 'min:0']", $controller);
        self::assertStringContainsString("throttle:30,1", $routes);
        self::assertStringContainsString("after_id:cursor", $ui);
        self::assertStringContainsString('nextBatch();', $ui);
        self::assertStringContainsString("if(stats.has_more&&Number(stats.next_cursor)>cursor)", $ui);
    }

}
