<?php

namespace App\Services\Attendance;

use App\Models\AttendanceDevice;
use App\Models\Punch;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class HikvisionCloudEventImporter
{
    /**
     * Parse Hikvision HTTP Listening notifications. Never infer an attendance
     * punch from a heartbeat, online status or an unknown event code.
     */
    public function parse(string $raw): array
    {
        $body = json_decode($raw, true);
        if (!is_array($body) || array_is_list($body)) {
            return ['classification' => 'unsupported', 'event' => null, 'device_user_id' => null];
        }
        if (($body['eventType'] ?? '') === 'connectivity_test') {
            return ['classification' => 'connectivity_test', 'event' => null, 'device_user_id' => null];
        }
        $detail = $body['AccessControllerEvent'] ?? null;
        if (!is_array($detail)) {
            return ['classification' => 'device_notification', 'event' => null, 'device_user_id' => null];
        }
        $id = trim((string) ($detail['employeeNoString'] ?? $detail['employeeNo']
            ?? $body['employeeNoString'] ?? ''));
        $status = (string) ($detail['attendanceStatus'] ?? '');
        $event = [
            'employeeNoString' => $id,
            'time' => (string) ($body['dateTime'] ?? $body['time'] ?? ''),
            'major' => $detail['major'] ?? $detail['majorEventType'] ?? -1,
            'minor' => $detail['minor'] ?? $detail['subEventType'] ?? -1,
            'serialNo' => $detail['serialNo'] ?? $body['serialNo'] ?? '',
            'attendanceStatus' => $status,
        ];
        $state = strtolower((string) ($body['eventState'] ?? 'active'));
        if ($state !== 'active') {
            return ['classification' => 'inactive_event', 'event' => null, 'device_user_id' => $id ?: null];
        }
        $normal = HikvisionIsapiReader::normalize($event);
        return [
            'classification' => $normal ? 'attendance_candidate' : 'unrecognized_access_event',
            'event' => $normal,
            'device_user_id' => $id ?: null,
            'event_code' => $event['major'].'/'.$event['minor'],
            'attendance_status' => $status,
        ];
    }

    /**
     * Dry-run analysis of up to 5000 encrypted receipts. This is bounded so
     * admins can inspect the same historical inbox already used by the receiver.
     */
    public function preview(AttendanceDevice $device): array
    {
        $mappings = $this->mappings($device);
        $result = ['scanned' => 0, 'eligible' => 0, 'mapped' => 0, 'unmapped' => 0,
            'non_attendance' => 0, 'types' => [], 'event_codes' => [], 'unmapped_ids' => [], 'recent' => []];
        $receipts = DB::table('attendance_device_push_receipts')
            ->where('attendance_device_id', $device->id)
            ->where('project_id', $device->project_id)
            ->orderByDesc('id')->limit(5000)
            ->get(['encrypted_payload', 'received_at']);
        foreach ($receipts as $receipt) {
            $result['scanned']++;
            try {
                $item = $this->parse(Crypt::decryptString($receipt->encrypted_payload));
            } catch (\Throwable) {
                $item = ['classification' => 'unreadable', 'event' => null, 'device_user_id' => null];
            }
            $kind = $item['classification'];
            $result['types'][$kind] = ($result['types'][$kind] ?? 0) + 1;
            if (!empty($item['event_code'])) {
                $code = $item['event_code'];
                $result['event_codes'][$code] = ($result['event_codes'][$code] ?? 0) + 1;
            }
            $event = $item['event'];
            if (!$event) {
                $result['non_attendance']++;
                continue;
            }
            $result['eligible']++;
            $id = $event['device_user_id'];
            $mapped = isset($mappings[$id]);
            if ($mapped) {
                $result['mapped']++;
            } else {
                $result['unmapped']++;
                $result['unmapped_ids'][$id] = ($result['unmapped_ids'][$id] ?? 0) + 1;
            }
            if (count($result['recent']) < 20) {
                $result['recent'][] = [
                    'time' => $event['event_at'],
                    'device_user_id' => $id,
                    'code' => ($item['event_code'] ?? ''),
                    'attendance_status' => $event['attendance_status'],
                    'mapping' => $mapped ? 'Mapped' : 'Needs mapping',
                ];
            }
        }
        arsort($result['types']);
        arsort($result['event_codes']);
        $result['event_codes'] = array_slice($result['event_codes'], 0, 20, true);
        arsort($result['unmapped_ids']);
        $result['unmapped_ids'] = array_slice($result['unmapped_ids'], 0, 40, true);
        $result['capped'] = $receipts->count() === 5000;
        return $result;
    }

    /**
     * Cloud mode cannot query a private LAN ISAPI directory. Instead, build an
     * observed user roster from real device notifications already received.
     * Names are optional hints from the device event, never invented.
     */
    public function observedUsers(AttendanceDevice $device): array
    {
        $mappings = DB::table('attendance_device_user_mappings')
            ->where('attendance_device_id', $device->id)
            ->whereNotNull('employee_profile_id')
            ->pluck('employee_profile_id', 'device_user_id');
        $roster = [];
        $receipts = DB::table('attendance_device_push_receipts')
            ->where('attendance_device_id', $device->id)
            ->where('project_id', $device->project_id)
            ->orderByDesc('id')->limit(5000)
            ->get(['encrypted_payload']);
        foreach ($receipts as $receipt) {
            try {
                $body = json_decode(Crypt::decryptString($receipt->encrypted_payload), true);
            } catch (\Throwable) {
                continue;
            }
            if (!is_array($body) || !is_array($body['AccessControllerEvent'] ?? null)) continue;
            $detail = $body['AccessControllerEvent'];
            $id = trim((string) ($detail['employeeNoString'] ?? $detail['employeeNo']
                ?? $body['employeeNoString'] ?? ''));
            if ($id === '' || mb_strlen($id) > 100) continue;
            // A terminal might send name in the event; this is optional and
            // must be reviewed by the operator before creating a Staff record.
            $name = trim((string) ($detail['name'] ?? $detail['employeeName'] ?? ''));
            if (mb_strlen($name) > 150) $name = mb_substr($name, 0, 150);
            if (!isset($roster[$id])) {
                $roster[$id] = [
                    'device_user_id' => $id,
                    'name' => $name,
                    'mapped' => isset($mappings[$id]),
                    'events' => 0,
                ];
            } elseif ($roster[$id]['name'] === '' && $name !== '') {
                $roster[$id]['name'] = $name;
            }
            $roster[$id]['events']++;
        }
        uksort($roster, 'strnatcmp');
        return [
            'source' => 'cloud_observed_events',
            'users' => array_values($roster),
            'total' => count($roster),
            'scan_capped' => $receipts->count() === 5000,
        ];
    }

    /**
     * Explicit backfill; only pre-approved staff mappings are imported.
     * Manual attendance is not overwritten and duplicates are ignored.
     */
    public function backfill(AttendanceDevice $device, int $afterId = 0, int $batchSize = 400): array
    {
        // One bounded batch per HTTP request. Unlike the old 5000-receipt
        // hard stop, this can resume until all historical events are covered.
        $batchSize = min(500, max(1, $batchSize));
        $records = DB::table('attendance_device_push_receipts')
            ->where('attendance_device_id', $device->id)
            ->where('project_id', $device->project_id)
            ->where('id', '>', $afterId)
            ->orderBy('id')->limit($batchSize + 1)
            ->get(['id', 'encrypted_payload']);
        $hasMore = $records->count() > $batchSize;
        $receipts = $records->take($batchSize);
        $nextId = (int) ($receipts->last()?->id ?? $afterId);
        $mappings = $this->mappings($device);
        $selected = [];
        $skipped = 0;
        foreach ($receipts as $receipt) {
            try {
                $parsed = $this->parse(Crypt::decryptString($receipt->encrypted_payload));
                $normal = $parsed['event'] ?? null;
                if (!$normal || !isset($mappings[$normal['device_user_id']])) {
                    $skipped++;
                    continue;
                }
                $m = $mappings[$normal['device_user_id']];
                $normal['employee_profile_id'] = (int) $m->employee_profile_id;
                $normal['user_id'] = $m->user_id ? (int) $m->user_id : null;
                $selected[$normal['event_key']] = $normal;
            } catch (\Throwable $e) {
                report($e);
                $skipped++;
            }
        }
        $stats = $this->writeEvents($device, array_values($selected));
        return $stats + [
            'scanned' => $receipts->count(),
            'skipped' => $skipped,
            'next_cursor' => $nextId,
            'has_more' => $hasMore,
        ];
    }

    /** Receiver calls this only after device-specific auto-import is enabled. */
    public function importRaw(AttendanceDevice $device, string $raw): array
    {
        $parsed = $this->parse($raw);
        $normal = $parsed['event'];
        if (!$normal) return ['imported' => 0, 'reason' => $parsed['classification']];
        $mapping = $this->mappings($device)->get($normal['device_user_id']);
        if (!$mapping) return ['imported' => 0, 'reason' => 'unmapped'];
        $normal['employee_profile_id'] = (int) $mapping->employee_profile_id;
        $normal['user_id'] = $mapping->user_id ? (int) $mapping->user_id : null;
        return $this->writeEvents($device, [$normal], true);
    }

    private function mappings(AttendanceDevice $device)
    {
        return DB::table('attendance_device_user_mappings as m')
            ->join('employee_profiles as e', 'e.id', '=', 'm.employee_profile_id')
            ->where('m.attendance_device_id', $device->id)
            ->where('e.project_id', $device->project_id)
            ->where('e.is_active', 1)
            ->get(['m.device_user_id', 'e.id as employee_profile_id', 'e.user_id'])
            ->keyBy('device_user_id');
    }

    private function writeEvents(AttendanceDevice $device, array $events, bool $live = false): array
    {
        if (!$events) return ['imported' => 0, 'created_punches' => 0, 'updated_punches' => 0, 'manual_skipped' => 0];
        if (!Schema::hasTable('attendance_device_events')) {
            throw new \RuntimeException('Missing attendance_device_events migration.');
        }
        $stats = ['imported' => 0, 'created_punches' => 0, 'updated_punches' => 0, 'manual_skipped' => 0];
        DB::transaction(function () use ($device, $events, &$stats, $live) {
            // Serializes imports for this project, including concurrent cloud callbacks.
            DB::table('projects')->where('id', $device->project_id)->lockForUpdate()->first();
            $days = [];
            $now = now();
            foreach ($events as $event) {
                $inserted = DB::table('attendance_device_events')->insertOrIgnore([
                    'project_id' => $device->project_id,
                    'attendance_device_id' => $device->id,
                    'user_id' => $event['user_id'],
                    'employee_profile_id' => $event['employee_profile_id'],
                    'device_user_id' => $event['device_user_id'],
                    'event_key' => $event['event_key'],
                    'event_at' => $event['event_at'],
                    'major' => $event['major'],
                    'minor' => $event['minor'],
                    'attendance_status' => $event['attendance_status'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $stats['imported'] += $inserted;
                if ($live && !$inserted) continue;
                $days[$event['employee_profile_id'].'|'.substr($event['event_at'], 0, 10)] =
                    [$event['employee_profile_id'], $event['user_id'], substr($event['event_at'], 0, 10)];
            }
            foreach ($days as [$profileId, $userId, $day]) {
                $records = DB::table('attendance_device_events')
                    ->where('project_id', $device->project_id)
                    ->where('employee_profile_id', $profileId)
                    ->whereDate('event_at', $day)
                    ->orderBy('event_at')
                    ->get(['id', 'event_at', 'punch_id']);
                if ($records->isEmpty()) continue;
                $linkedId = $records->first(fn ($r) => $r->punch_id !== null)?->punch_id;
                if ($linkedId) {
                    $punch = Punch::where('project_id', $device->project_id)
                        ->where('employee_profile_id', $profileId)->find($linkedId);
                    if (!$punch) throw new \RuntimeException('Linked device punch missing.');
                } else {
                    $manual = Punch::where('project_id', $device->project_id)
                        ->where(function ($q) use ($profileId, $userId) {
                            $q->where('employee_profile_id', $profileId);
                            if ($userId) $q->orWhere(fn ($q) =>
                                $q->whereNull('employee_profile_id')->where('user_id', $userId));
                        })->whereDate('punch_in', $day)->exists();
                    if ($manual) {
                        $stats['manual_skipped']++;
                        continue;
                    }
                    $punch = new Punch([
                        'project_id' => $device->project_id,
                        'employee_profile_id' => $profileId,
                        'user_id' => $userId,
                        'post_by' => null,
                    ]);
                }
                $previousOut = $punch->punch_out;
                $punch->punch_in = $records->first()->event_at;
                $last = $records->last()->event_at;
                $punch->punch_out = $last === $punch->punch_in ? null : $last;
                $fresh = !$punch->exists;
                $punch->save();
                $stats[$fresh ? 'created_punches' : 'updated_punches']++;
                // Live notifications follow the existing daily first/last punch model.
                // Suppress old receipts and repeat scans after the first recorded out.
                if ($live && $day === now()->toDateString()) {
                    if ($fresh) app(\App\Services\Communication\AttendanceNotifications::class)->recorded($punch,'in');
                    if (!$previousOut && $punch->punch_out) app(\App\Services\Communication\AttendanceNotifications::class)->recorded($punch,'out');
                    elseif (!$fresh && $punch->wasChanged(['punch_in','punch_out'])) {
                        app(\App\Services\Communication\NotificationRealtime::class)->attendanceChanged((int)$device->project_id,$userId);
                    }
                }
                DB::table('attendance_device_events')->whereIn('id', $records->pluck('id')->all())
                    ->update(['punch_id' => $punch->id, 'updated_at' => $now]);
            }
        }, 3);
        return $stats;
    }
}
