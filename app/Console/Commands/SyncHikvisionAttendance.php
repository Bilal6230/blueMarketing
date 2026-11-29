<?php

namespace App\Console\Commands;

use App\Models\AttendanceDevice;
use App\Models\Punch;
use App\Services\Attendance\HikvisionIsapiReader;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

final class SyncHikvisionAttendance extends Command
{
    protected $signature = 'attendance:hikvision-sync
        {device? : Attendance device database ID (omit with --list)}
        {--project= : Project database ID (required)}
        {--from= : First date YYYY-MM-DD (required)}
        {--to= : Last date YYYY-MM-DD (required)}
        {--import : Actually import; otherwise show a read-only preview}
        {--list : List registered devices and project IDs without using credentials}';

    protected $description = 'Preview or import verified Hikvision ISAPI events into BlueMarketing attendance';

    public function handle(HikvisionIsapiReader $reader): int
    {
        if ($this->option('list')) {
            $devices = AttendanceDevice::query()
                ->orderBy('project_id')->orderBy('id')
                ->get(['id', 'project_id', 'name', 'host', 'port', 'model']);
            $this->table(
                ['Device ID', 'Project ID', 'Name', 'Host', 'Port', 'Model'],
                $devices->map(fn ($device) => [
                    $device->id, $device->project_id, $device->name,
                    $device->host, $device->port, $device->model,
                ])->all()
            );
            return self::SUCCESS;
        }
        $project = filter_var($this->option('project'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $deviceId = filter_var($this->argument('device'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $from = $this->option('from');
        $to = $this->option('to');
        if (!$project || !$deviceId || !is_string($from) || !is_string($to)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $from)
            || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            $this->error('Provide --project=N --from=YYYY-MM-DD --to=YYYY-MM-DD');
            return self::INVALID;
        }
        try {
            $start = CarbonImmutable::createFromFormat('!Y-m-d', $from);
            $end = CarbonImmutable::createFromFormat('!Y-m-d', $to);
            if (!$start || !$end || $start->format('Y-m-d') !== $from
                || $end->format('Y-m-d') !== $to || $end->lt($start)
                || $start->diffInDays($end) > 31) {
                throw new \InvalidArgumentException('Date range must be valid and at most 31 days.');
            }
            $device = AttendanceDevice::query()
                ->where('project_id', $project)->findOrFail($deviceId);
            $events = $reader->read($device, $from, $to);
        } catch (Throwable $e) {
            $this->error('Connection/read failed: '.$e->getMessage());
            return self::FAILURE;
        }

        // Only staff-profile mappings are valid for import. Legacy ERP user
        // mappings require deliberate re-mapping; they are not auto-converted.
        $mappings = DB::table('attendance_device_user_mappings as map')
            ->join('employee_profiles as staff','staff.id','=','map.employee_profile_id')
            ->where('map.attendance_device_id',$deviceId)
            ->where('staff.project_id',$project)
            ->where('staff.is_active',1)
            ->get(['map.device_user_id','staff.id as employee_profile_id','staff.user_id'])
            ->keyBy('device_user_id');
        $selected = [];
        $unmapped = [];
        $eventCodes = [];
        $deviceIds = [];
        $unrecognized = 0;
        $noIdentity = 0;
        $noTimestamp = 0;
        $recognizedBeforeMapping = 0;
        foreach ($events as $event) {
            // Inspect only non-biometric attendance metadata. Never output
            // raw event payloads, photographs, credentials or templates.
            $major = (int) ($event['major'] ?? -1);
            $minor = (int) ($event['minor'] ?? -1);
            $code = $major.'/'.$minor;
            $eventCodes[$code] = ($eventCodes[$code] ?? 0) + 1;
            $rawId = trim((string) ($event['employeeNoString'] ?? $event['employeeNo'] ?? ''));
            if ($rawId === '') {
                $noIdentity++;
            } else {
                $deviceIds[$rawId] = ($deviceIds[$rawId] ?? 0) + 1;
            }
            if (trim((string) ($event['time'] ?? '')) === '') {
                $noTimestamp++;
            }
            $normal = HikvisionIsapiReader::normalize($event);
            if (!$normal) {
                $unrecognized++;
                continue;
            }
            $recognizedBeforeMapping++;
            $number = $normal['device_user_id'];
            if (!isset($mappings[$number])) {
                $unmapped[$number] = ($unmapped[$number] ?? 0) + 1;
                continue;
            }
            $normal['employee_profile_id'] = (int) $mappings[$number]->employee_profile_id;
            $normal['user_id'] = $mappings[$number]->user_id
                ? (int) $mappings[$number]->user_id : null;
            $selected[$normal['event_key']] = $normal;
        }
        $this->line('Device: '.$device->name.' | project '.$project.' | '.$from.' to '.$to);
        $this->line('Device events received: '.count($events));
        $this->line('Recognized mapped attendance events: '.count($selected));
        $this->line('Events matching the current verification allowlist (before employee mapping): '.$recognizedBeforeMapping);
        $this->line('Events not recognized by current rules: '.$unrecognized);
        $this->line('Events missing device user ID: '.$noIdentity.'; missing timestamp: '.$noTimestamp);
        arsort($eventCodes);
        $this->line('Event types (major/minor = count, top 15): '.
            (empty($eventCodes) ? 'none' : implode(', ', array_map(
                fn ($code, $count) => $code.'='.$count,
                array_keys(array_slice($eventCodes, 0, 15, true)),
                array_values(array_slice($eventCodes, 0, 15, true))
            ))));
        arsort($deviceIds);
        $this->line('Device user IDs found in raw events (ID=count, top 30): '.
            (empty($deviceIds) ? 'none' : implode(', ', array_map(
                fn ($id, $count) => $id.'='.$count,
                array_keys(array_slice($deviceIds, 0, 30, true)),
                array_values(array_slice($deviceIds, 0, 30, true))
            ))));
        $this->line('Mapped staff employee IDs configured for this device: '.count($mappings));
        $this->line('Legacy ERP-user-only mappings are excluded until manually linked to Staff Master.');
        $this->line('Unmapped device user IDs: '.(empty($unmapped) ? 'none' : implode(', ', array_keys($unmapped))));
        foreach (array_slice(array_values($selected), 0, 8) as $event) {
            $this->line('  '.$event['device_user_id'].' | '.$event['event_at'].' | minor '.$event['minor'].' | status '.($event['attendance_status'] ?: '-'));
        }
        if (!$this->option('import')) {
            $this->warn('PREVIEW ONLY. No database records changed. Review employee mappings and event types before using --import.');
            return self::SUCCESS;
        }
        if (!Schema::hasTable('attendance_device_events')) {
            $this->error('Run migration for attendance_device_events before importing.');
            return self::FAILURE;
        }
        if (!$selected) {
            $this->warn('No mapped verification events found. Nothing was imported.');
            return self::SUCCESS;
        }

        $newEvents = 0;
        $createdPunches = 0;
        $updatedPunches = 0;
        $manualSkipped = 0;
        try {
            DB::transaction(function () use (
                $selected, $project, $deviceId,
                &$newEvents, &$createdPunches, &$updatedPunches, &$manualSkipped
            ): void {
                $now = now();
                $days = [];
                foreach ($selected as $event) {
                    $inserted = DB::table('attendance_device_events')->insertOrIgnore([
                        'project_id' => $project,
                        'attendance_device_id' => $deviceId,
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
                    $newEvents += $inserted;
                    $days[$event['employee_profile_id'].'|'.substr($event['event_at'], 0, 10)] = [
                        'employee_profile_id' => $event['employee_profile_id'],
                        'user_id' => $event['user_id'],
                        'day' => substr($event['event_at'], 0, 10),
                    ];
                }

                foreach ($days as $day) {
                    $userId = $day['user_id'];
                    $profileId = $day['employee_profile_id'];
                    $date = $day['day'];
                    $records = DB::table('attendance_device_events')
                        ->where('project_id', $project)
                        ->where('employee_profile_id', $profileId)
                        ->whereDate('event_at', $date)
                        ->orderBy('event_at')
                        ->get(['id', 'event_at', 'punch_id']);
                    if ($records->isEmpty()) {
                        continue;
                    }
                    $linkedPunch = $records->first(fn ($event) => $event->punch_id !== null)?->punch_id;
                    if ($linkedPunch) {
                        $punch = Punch::query()
                            ->where('project_id', $project)
                            ->where('employee_profile_id', $profileId)->find($linkedPunch);
                        if (!$punch) {
                            throw new \RuntimeException('Linked machine punch missing. Aborting without overwriting attendance.');
                        }
                    } else {
                        // Never overwrite manually entered or legacy attendance.
                        $manualExists = Punch::query()
                            ->where('project_id', $project)
                            ->where(function ($query) use ($profileId, $userId) {
                                $query->where('employee_profile_id', $profileId);
                                if ($userId) {
                                    $query->orWhere(function ($legacy) use ($userId) {
                                        $legacy->whereNull('employee_profile_id')->where('user_id', $userId);
                                    });
                                }
                            })
                            ->whereDate('punch_in', $date)->exists();
                        if ($manualExists) {
                            $manualSkipped++;
                            continue;
                        }
                        $punch = new Punch([
                            'project_id' => $project,
                            'employee_profile_id' => $profileId,
                            'user_id' => $userId,
                            'post_by' => null, // Device import is not a user punch.
                        ]);
                    }
                    $first = $records->first()->event_at;
                    $last = $records->last()->event_at;
                    $punch->punch_in = $first;
                    $punch->punch_out = $last === $first ? null : $last;
                    $wasNew = !$punch->exists;
                    $punch->save();
                    if ($wasNew) $createdPunches++;
                    else $updatedPunches++;
                    DB::table('attendance_device_events')
                        ->whereIn('id', $records->pluck('id')->all())
                        ->update(['punch_id' => $punch->id, 'updated_at' => $now]);
                }
            }, 3);
        } catch (Throwable $e) {
            $this->error('Import rolled back: '.$e->getMessage());
            return self::FAILURE;
        }
        $device->forceFill(['enabled' => true])->save();
        $this->info("IMPORTED: {$newEvents} new events, {$createdPunches} new daily punches, {$updatedPunches} updated machine punches; {$manualSkipped} manual attendance days left unchanged.");
        return self::SUCCESS;
    }
}
