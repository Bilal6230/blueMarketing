<?php

namespace App\Services\Attendance;

use App\Models\AttendanceDevice;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class HikvisionIsapiReader
{
    /**
     * Read a bounded, paged event window from an explicitly registered LAN terminal.
     * No biometric images, templates, or passwords are returned or stored.
     */
    public function read(AttendanceDevice $device, string $from, string $to): array
    {
        $host = trim((string) $device->host);
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            throw new RuntimeException('For local sync, device host must be a private LAN IPv4 address.');
        }
        $octets = array_map('intval', explode('.', $host));
        $onLan = $octets[0] === 10
            || ($octets[0] === 172 && $octets[1] >= 16 && $octets[1] <= 31)
            || ($octets[0] === 192 && $octets[1] === 168);
        if (!$onLan) {
            throw new RuntimeException('Device host must be in a private RFC1918 LAN range.');
        }
        if (strtoupper((string) $device->protocol) !== 'ISAPI' || $device->connection_type !== 'network') {
            throw new RuntimeException('Only local Hikvision ISAPI network devices are supported.');
        }
        if (!in_array((int) $device->port, [80, 443], true)) {
            throw new RuntimeException('Use port 80 (HTTP) or 443 (HTTPS) for the verified Hikvision device.');
        }
        if (!$device->username || !$device->password) {
            throw new RuntimeException('Save the device username and password before syncing.');
        }

        $scheme = (int) $device->port === 443 ? 'https' : 'http';
        $url = $scheme.'://'.$host.':'.$device->port.'/ISAPI/AccessControl/AcsEvent?format=json';
        $results = [];
        $position = 0;
        $limit = 30;
        $searchId = 'blue-marketing-'.bin2hex(random_bytes(6));

        // A capped scan must never falsely claim a successful full import.
        for ($page = 0; $page < 200; $page++) {
            $request = Http::timeout(18)
                ->connectTimeout(6)
                ->withBasicAuth((string) $device->username, (string) $device->password)
                ->withOptions([
                    'auth' => [(string) $device->username, (string) $device->password, 'digest'],
                    'allow_redirects' => false,
                    // Hikvision terminals commonly use local self-signed certificates.
                    // This client is restricted above to an explicitly registered LAN IP.
                    'verify' => $scheme === 'http',
                ])
                ->acceptJson();
            $response = $request->post($url, [
                'AcsEventCond' => [
                    'searchID' => $searchId,
                    'searchResultPosition' => $position,
                    'maxResults' => $limit,
                    'major' => 5,
                    'minor' => 0,
                    'startTime' => $from.'T00:00:00+05:00',
                    'endTime' => $to.'T23:59:59+05:00',
                ],
            ]);
            if ($response->redirect()) {
                throw new RuntimeException('Hikvision redirected the request (HTTP '.$response->status().'). If the login page uses HTTPS, edit the device to use port 443 and retry.');
            }
            if (!$response->successful()) {
                throw new RuntimeException('Hikvision event request failed (HTTP '.$response->status().'). Verify IP, port and ISAPI credentials.');
            }
            $body = $response->json();
            if (!is_array($body)) {
                throw new RuntimeException('Hikvision did not return JSON event data.');
            }
            $data = $body['AcsEvent'] ?? $body['AcsEventSearchResult'] ?? null;
            if (!is_array($data)) {
                throw new RuntimeException('Unexpected Hikvision event response structure. No attendance was imported.');
            }
            $events = $data['InfoList'] ?? $data['MatchList'] ?? [];
            if (!is_array($events)) {
                throw new RuntimeException('Unexpected Hikvision event list.');
            }
            foreach ($events as $event) {
                if (is_array($event)) {
                    $results[] = $event;
                }
            }
            $count = count($events);
            $position += $count;
            $total = (int) ($data['totalMatches'] ?? 0);
            $status = strtoupper((string) ($data['responseStatusStrg'] ?? ''));
            if ($count === 0 || ($total > 0 && $position >= $total) || ($count < $limit && $status !== 'MORE')) {
                return $results;
            }
        }

        throw new RuntimeException('Event scan exceeded the 6000-event safety limit. Sync a shorter date range.');
    }

    public static function normalize(array $event): ?array
    {
        $employee = trim((string) ($event['employeeNoString'] ?? $event['employeeNo'] ?? ''));
        $time = (string) ($event['time'] ?? '');
        $major = (int) ($event['major'] ?? -1);
        $minor = (int) ($event['minor'] ?? -1);

        // Conservative allowlist of successful verification events. Different
        // firmware may use different codes: inspect preview before import.
        if ($major !== 5 || !in_array($minor, [1, 22, 38, 75], true)
            || $employee === '' || $time === '') {
            return null;
        }
        try {
            $at = \Carbon\CarbonImmutable::parse($time, 'Asia/Karachi')->setTimezone('Asia/Karachi');
        } catch (\Throwable) {
            return null;
        }
        $key = hash('sha256', implode('|', [
            $event['serialNo'] ?? '',
            $employee, $time, $major, $minor,
            $event['attendanceStatus'] ?? '',
        ]));

        return [
            'device_user_id' => $employee,
            'event_at' => $at->format('Y-m-d H:i:s'),
            'event_key' => $key,
            'major' => $major,
            'minor' => $minor,
            'attendance_status' => substr((string) ($event['attendanceStatus'] ?? ''), 0, 50),
        ];
    }
}
