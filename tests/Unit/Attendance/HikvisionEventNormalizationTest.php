<?php

namespace Tests\Unit\Attendance;

use App\Services\Attendance\HikvisionIsapiReader;
use PHPUnit\Framework\TestCase;

final class HikvisionEventNormalizationTest extends TestCase
{
    public function test_successful_verification_event_is_normalized_for_lahore_timezone(): void
    {
        $event = HikvisionIsapiReader::normalize([
            'major' => 5,
            'minor' => 75,
            'employeeNoString' => '1004',
            'time' => '2026-11-10T09:20:00+05:00',
            'serialNo' => 123,
            'attendanceStatus' => 'checkIn',
        ]);
        self::assertNotNull($event);
        self::assertSame('1004', $event['device_user_id']);
        self::assertSame('2026-11-10 09:20:00', $event['event_at']);
        self::assertSame('checkIn', $event['attendance_status']);
        self::assertSame(64, strlen($event['event_key']));
    }

    public function test_non_attendance_and_failed_authentication_events_are_rejected(): void
    {
        self::assertNull(HikvisionIsapiReader::normalize([
            'major' => 2, 'minor' => 75, 'employeeNoString' => '1004',
            'time' => '2026-11-10T09:20:00+05:00',
        ]));
        self::assertNull(HikvisionIsapiReader::normalize([
            'major' => 5, 'minor' => 21, 'employeeNoString' => '1004',
            'time' => '2026-11-10T09:20:00+05:00',
        ]));
        self::assertNull(HikvisionIsapiReader::normalize([
            'major' => 5, 'minor' => 75, 'employeeNoString' => '',
            'time' => '2026-11-10T09:20:00+05:00',
        ]));
    }

    public function test_duplicate_events_have_stable_keys(): void
    {
        $data = [
            'major' => 5, 'minor' => 22, 'employeeNoString' => '1004',
            'time' => '2026-11-10T09:20:00+05:00',
        ];
        self::assertSame(
            HikvisionIsapiReader::normalize($data)['event_key'],
            HikvisionIsapiReader::normalize($data)['event_key']
        );
    }
}
