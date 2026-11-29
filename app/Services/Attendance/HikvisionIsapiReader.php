<?php

namespace App\Services\Attendance;

use App\Models\AttendanceDevice;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class HikvisionIsapiReader
{
    /**
     * Non-mutating device connectivity check. Never returns biometric data or
     * a credential, and never writes attendance or changes device state.
     */
    public function probe(AttendanceDevice $device): array
    {
        $target = $this->validatedTarget($device);
        $response = Http::timeout(12)->connectTimeout(5)
            ->withOptions([
                'auth' => [(string) $device->username, (string) $device->password, 'digest'],
                'allow_redirects' => false,
                'verify' => $target['scheme'] === 'http',
            ])
            ->acceptJson()
            ->get($target['base'].'/ISAPI/System/deviceInfo');

        if (in_array($response->status(), [301, 302, 303, 307, 308], true)) {
            throw new RuntimeException('The device redirected the request. Check its HTTPS/HTTP port.');
        }
        if ($response->status() === 401 || $response->status() === 403) {
            throw new RuntimeException('Device authentication failed (HTTP '.$response->status().'). Check the device username, password and ISAPI access.');
        }
        if (!$response->successful()) {
            throw new RuntimeException('Device diagnostic request failed (HTTP '.$response->status().'). Check connectivity, service and port.');
        }
        $body = trim((string) $response->body());
        if ($body === '' || !str_contains(strtolower($body), 'deviceinfo')) {
            throw new RuntimeException('The device returned an unexpected response to ISAPI deviceInfo.');
        }

        return [
            'connected' => true,
            'message' => 'Hikvision ISAPI connection and authentication verified. Preview events before importing.',
        ];
    }

    private function validatedTarget(AttendanceDevice $device): array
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
            throw new RuntimeException('Save the device username and password before testing or syncing.');
        }
        $scheme = (int) $device->port === 443 ? 'https' : 'http';
        return ['scheme' => $scheme, 'base' => $scheme.'://'.$host.':'.$device->port];
    }

    /**
     * Preview a restricted employee directory from the local device. Return
     * only non-biometric contact fields; never include device passwords, card
     * credentials, photos, fingerprint templates or entire raw API records.
     */
    public function users(AttendanceDevice $device): array
    {
        $target = $this->validatedTarget($device);
        $result = [];
        $position = 0;
        $pageSize = 30;
        $searchID = 'bluemarketing-'.bin2hex(random_bytes(6));
        for ($page = 0; $page < 100; $page++) {
            $response = Http::timeout(18)->connectTimeout(6)
                ->withOptions([
                    'auth' => [(string) $device->username, (string) $device->password, 'digest'],
                    'allow_redirects' => false,
                    'verify' => $target['scheme'] === 'http',
                ])->acceptJson()->post(
                    $target['base'].'/ISAPI/AccessControl/UserInfo/Search?format=json',
                    ['UserInfoSearchCond' => [
                        'searchID' => $searchID,
                        'searchResultPosition' => $position,
                        'maxResults' => $pageSize,
                    ]]
                );
            if (in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                throw new RuntimeException('Hikvision user directory redirected. Check device HTTP/HTTPS port.');
            }
            if (!$response->successful()) {
                throw new RuntimeException('Device employee directory request failed (HTTP '.$response->status().'). Check ISAPI user-search permissions.');
            }
            $body = $response->json();
            $data = is_array($body) ? ($body['UserInfoSearch'] ?? null) : null;
            if (!is_array($data)) {
                throw new RuntimeException('Device returned an unsupported employee-directory response. No ERP records were changed.');
            }
            $items = $data['UserInfo'] ?? [];
            if (!is_array($items)) {
                throw new RuntimeException('Unexpected employee-directory records. No ERP records were changed.');
            }
            foreach ($items as $person) {
                if (!is_array($person)) {
                    continue;
                }
                $id = trim((string) ($person['employeeNo'] ?? ''));
                if ($id === '') {
                    continue;
                }
                $result[$id] = [
                    'device_user_id' => $id,
                    'name' => mb_substr(trim((string) ($person['name'] ?? '')), 0, 150),
                    'user_type' => mb_substr((string) ($person['userType'] ?? ''), 0, 40),
                    'phone' => mb_substr((string) ($person['phoneNo'] ?? $person['phone'] ?? ''), 0, 50),
                    'email' => mb_substr((string) ($person['email'] ?? ''), 0, 150),
                ];
            }
            $count = count($items);
            $position += $count;
            $total = max(0, (int) ($data['totalMatches'] ?? 0));
            $status = strtoupper((string) ($data['responseStatusStrg'] ?? ''));
            if ($count === 0 || ($total > 0 && $position >= $total)
                || ($count < $pageSize && $status !== 'MORE')) {
                return array_values($result);
            }
        }
        throw new RuntimeException('Device user directory exceeds the 3000-record safety limit. Use a narrower export.');
    }

    /**
     * Read a bounded, paged event window from an explicitly registered LAN terminal.
     * No biometric images, templates, or passwords are returned or stored.
     */
    public function read(AttendanceDevice $device, string $from, string $to): array
    {
        $target = $this->validatedTarget($device);
        $scheme = $target['scheme'];
        $url = $target['base'].'/ISAPI/AccessControl/AcsEvent?format=json';
        $results = [];
        $position = 0;
        $limit = 30;
        $searchId = 'blue-marketing-'.bin2hex(random_bytes(6));

        // A capped scan must never falsely claim a successful full import.
        for ($page = 0; $page < 200; $page++) {
            $request = Http::timeout(18)
                ->connectTimeout(6)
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
            if (in_array($response->status(), [301, 302, 303, 307, 308], true)) {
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
