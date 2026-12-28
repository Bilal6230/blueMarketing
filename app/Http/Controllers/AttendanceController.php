<?php

namespace App\Http\Controllers;

use App\Models\AttendanceDevice;
use App\Models\AttendanceDeviceUserMapping;
use App\Models\EmployeeProfile;
use App\Models\Punch;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Artisan;

class AttendanceController extends Controller
{
    private function projectId(): int
    {
        $projectId = (int) getSelectedTown();
        abort_unless($projectId > 0, 400, 'Select a project first.');
        if (!auth()->user()->hasRole('superadmin')) {
            abort_unless((int) auth()->user()->project_id === $projectId, 403);
        }
        return $projectId;
    }

    private function canManage(): bool
    {
        return auth()->user()->hasAnyRole(['admin', 'superadmin']);
    }

    public function index(Request $request)
    {
        $projectId = $this->projectId();
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'user_id' => ['nullable', 'integer', 'min:1'],
            'employee_profile_id' => ['nullable', 'integer', 'min:1'],
            'employee_choices' => ['nullable', 'string', 'max:12000', 'regex:/^(?:none|[1-9][0-9]*(?:,[1-9][0-9]*)*)$/D'],
            'per_page' => ['nullable', 'integer', 'in:25,50,100'],
            'device_id' => ['nullable', 'integer', 'min:1'],
        ]);
        // First visit defaults to today's attendance. Explicitly cleared
        // date filters (including Reset Filters) still show all dates.
        $showAllDates = $request->boolean('all_dates');
        $hasDateFilter = $request->filled('from') || $request->filled('to');
        $today = now()->toDateString();
        $from = $hasDateFilter ? ($filters['from'] ?? null) : ($showAllDates ? null : $today);
        $to = $hasDateFilter ? ($filters['to'] ?? null) : ($showAllDates ? null : $today);
        $query = Punch::with(['user:id,name','employee:id,name,employee_code,user_id'])->where('project_id', $projectId);
        if ($from !== null) $query->whereDate('punch_in', '>=', $from);
        if ($to !== null) $query->whereDate('punch_in', '<=', $to);
        if (!$this->canManage()) {
            $query->where('user_id', auth()->id());
        } elseif (!empty($filters['employee_choices'])) {
            if ($filters['employee_choices'] === 'none') $query->whereRaw('1 = 0');
            else $query->whereIn('employee_profile_id', explode(',', $filters['employee_choices']));
        } elseif (!empty($filters['employee_profile_id'])) {
            $query->where('employee_profile_id', $filters['employee_profile_id']);
        } elseif (!empty($filters['user_id'])) {
            // Preserve old employee attendance links for legacy ERP login staff.
            $query->where('user_id', $filters['user_id']);
        }
        $machineSyncAvailable = app()->environment('local') && $this->canManage()
            && $request->user()->can('update setting')
            && Schema::hasTable('attendance_devices');
        $attendanceDevices = $machineSyncAvailable
            ? AttendanceDevice::query()->where('project_id', $projectId)->orderBy('name')->get(['id', 'name'])
            : collect();
        $perPage = (int) ($filters['per_page'] ?? 25);
        $punches = $query->latest('punch_in')->paginate($perPage)->withQueryString();
        $employees = $this->canManage()
            ? EmployeeProfile::query()->with('user:id,name')
                ->where('project_id', $projectId)->where('is_active', true)
                ->orderBy('employee_code')->get()
            : collect();
        return view('admin.attendance.index', compact('punches', 'employees', 'from', 'to', 'projectId', 'machineSyncAvailable', 'attendanceDevices') + ['title' => 'Employee Attendance']);
    }

    /**
     * Return only the selected project's device metadata; never expose
     * the encrypted secret or the underlying stored credential value.
     */
    /**
     * Rotate the one-time cloud HTTP Listening URL for the current project device.
     * Rotation invalidates the previous URL immediately. Never return the stored hash.
     */
    public function registerPush(Request $request, AttendanceDevice $device)
    {
        abort_unless($this->canManage() && $request->user()->can('update setting'), 403);
        abort_unless((int) $device->project_id === $this->projectId(), 404);
        abort_unless(\Illuminate\Support\Facades\Schema::hasColumn('attendance_devices', 'push_token_hash'),
            503, 'Run pending attendance push migration first.');
        $publicBase = rtrim((string) config('app.url'), '/');
        abort_unless(parse_url($publicBase, PHP_URL_SCHEME) === 'https'
            && (string) parse_url($publicBase, PHP_URL_HOST) !== '',
            422, 'Set APP_URL to the public HTTPS ERP domain before generating the machine receiver.');
        $token = bin2hex(random_bytes(32));
        $device->forceFill([
            'push_token_hash' => hash('sha256', $token),
            'push_last_seen_at' => null,
        ])->save();

        return response()->json([
            'message' => 'New receiver URL generated. Copy it now; the secret cannot be retrieved again. No attendance is imported until verification.',
            'url' => $publicBase.route('api.attendance.push', ['device' => $device->id, 'token' => $token], false),
            'host' => parse_url(config('app.url'), PHP_URL_HOST),
            'path' => route('api.attendance.push', ['device' => $device->id, 'token' => $token], false),
            'protocol' => 'HTTPS',
            'port' => 443,
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Safe receiver status: metadata only, no raw payload or sensitive token.
     */
    public function pushStatus(Request $request, AttendanceDevice $device)
    {
        abort_unless($this->canManage() && $request->user()->can('update setting'), 403);
        abort_unless((int) $device->project_id === $this->projectId(), 404);
        abort_unless(\Illuminate\Support\Facades\Schema::hasTable('attendance_device_push_receipts'),
            503, 'Run pending attendance push migration first.');
        $receipts = \Illuminate\Support\Facades\DB::table('attendance_device_push_receipts')
            ->where('attendance_device_id', $device->id)
            ->where('project_id', $this->projectId());
        $last = (clone $receipts)->orderByDesc('id')->first(['content_type', 'payload_bytes']);
        // Only schema information is exposed: never send employee identifiers,
        // names, times, raw payloads or encryption secrets to the browser.
        $samples = (clone $receipts)->orderByDesc('id')->limit(5)
            ->get(['id', 'content_type', 'payload_bytes', 'encrypted_payload', 'received_at'])
            ->map(function ($receipt) {
                $keys = [];
                $classification = 'unclassified';
                try {
                    $raw = \Illuminate\Support\Facades\Crypt::decryptString($receipt->encrypted_payload);
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) {
                        $keys = array_slice(array_keys($decoded), 0, 20);
                        $classification = ($decoded['eventType'] ?? null) === 'connectivity_test'
                            ? 'connectivity_test' : 'json_event';
                    } elseif (str_starts_with(ltrim($raw), '<')) {
                        $classification = 'xml_event';
                    } else {
                        $classification = 'text_event';
                    }
                } catch (\Throwable $e) {
                    $classification = 'unreadable';
                }
                // A strict allowlist ensures dynamic/untrusted event keys are
                // not inadvertently displayed as personal information.
                $allowlist = ['eventType', 'eventState', 'eventDescription', 'dateTime',
                    'employeeNoString', 'employeeNo', 'serialNo', 'deviceID',
                    'AccessControllerEvent', 'EventNotificationAlert', 'ipAddress',
                    'channelID', 'majorEventType', 'subEventType', 'attendanceStatus',
                    'currentVerifyMode', 'userType', 'method', 'status'];
                return [
                    'type' => $classification,
                    'content_type' => $receipt->content_type,
                    'bytes' => $receipt->payload_bytes,
                    'received_at' => $receipt->received_at,
                    'known_fields' => array_values(array_intersect($allowlist, $keys)),
                ];
            })->values();
        return response()->json([
            'registered' => (bool) $device->push_token_hash,
            'auto_import' => (bool) $device->cloud_auto_import,
            'local_verified' => (bool) $device->enabled,
            'last_seen_at' => $device->push_last_seen_at?->toIso8601String(),
            'received_count' => (clone $receipts)->count(),
            'last_content_type' => $last?->content_type,
            'last_payload_bytes' => $last?->payload_bytes,
            'recent_samples' => $samples,
            'mode' => 'diagnostic_only',
            'message' => 'Only safe structural metadata is displayed. Attendance import remains disabled.',
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Analyze already-encrypted cloud notifications without changing attendance.
     */
    public function cloudPreview(Request $request, AttendanceDevice $device,
        \App\Services\Attendance\HikvisionCloudEventImporter $importer)
    {
        abort_unless($this->canManage() && $request->user()->can('update setting'), 403);
        abort_unless((int) $device->project_id === $this->projectId(), 404);
        return response()->json([
            'success' => true,
            'preview' => $importer->preview($device),
            'auto_import' => (bool) $device->cloud_auto_import,
            'message' => 'Read-only inspection. Only verified event codes and active mapped Staff IDs are eligible.',
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Historical replay is explicit, scoped to the selected project and safe to
     * repeat. Existing human-entered punch days are never overwritten.
     */
    public function cloudBackfill(Request $request, AttendanceDevice $device,
        \App\Services\Attendance\HikvisionCloudEventImporter $importer)
    {
        abort_unless($this->canManage() && $request->user()->can('update setting'), 403);
        abort_unless((int) $device->project_id === $this->projectId(), 404);
        $params = $request->validate([
            'confirm' => ['required', 'accepted'],
            'after_id' => ['sometimes', 'integer', 'min:0'],
        ]);
        try {
            $stats = $importer->backfill($device, (int) ($params['after_id'] ?? 0));
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['message' => 'Cloud import was not completed. Inspect server logs; no unverified events were posted.'], 422);
        }
        return response()->json([
            'success' => true,
            'stats' => $stats,
            'message' => $stats['has_more']
                ? 'Attendance import batch completed; continue with the next batch.'
                : 'Attendance history import complete.',
        ])->header('Cache-Control', 'no-store, private');
    }

    /**
     * Production: list only user IDs observed in authenticated cloud events.
     * This is not the full ISAPI user directory; full LAN directory remains
     * available exclusively via the local reader.
     */
    public function cloudUsers(Request $request, AttendanceDevice $device,
        \App\Services\Attendance\HikvisionCloudEventImporter $importer)
    {
        abort_unless($this->canManage() && $request->user()->can('update setting'), 403);
        abort_unless((int) $device->project_id === $this->projectId(), 404);
        return response()->json($importer->observedUsers($device))
            ->header('Cache-Control', 'no-store, private');
    }

    /**
     * Explicit selection + verified name: create standalone Staff employees
     * and link their machine IDs atomically, without creating ERP logins.
     */
    public function cloudCreateStaff(Request $request, AttendanceDevice $device,
        \App\Services\Attendance\HikvisionCloudEventImporter $importer)
    {
        abort_unless($this->canManage() && $request->user()->can('update setting')
            && $request->user()->can('create employee'), 403);
        $projectId = $this->projectId();
        abort_unless((int) $device->project_id === $projectId, 404);
        $data = $request->validate([
            'employees' => ['required', 'array', 'min:1', 'max:50'],
            'employees.*.device_user_id' => ['required', 'string', 'max:100', 'distinct'],
            'employees.*.name' => ['required', 'string', 'min:2', 'max:150'],
            'local_roster' => ['sometimes', 'array', 'max:3000'],
            'local_roster.*.device_user_id' => ['required', 'string', 'max:100', 'distinct'],
            'local_roster.*.name' => ['nullable', 'string', 'max:150'],
            'local_device_host' => ['required_with:local_roster', 'string', 'max:255'],
            'local_device_model' => ['required_with:local_roster', 'string', 'max:120'],
        ]);
        $seen = collect($importer->observedUsers($device)['users'])->keyBy('device_user_id');
        // Offline roster is explicitly supplied by an authorized administrator,
        // exported from the LAN machine directory. It never grants auth or
        // writes data until names/IDs are selected and confirmed in this form.
        if (isset($data['local_roster'])) {
            abort_unless(hash_equals((string) $device->host, (string) $data['local_device_host'])
                && hash_equals((string) $device->model, (string) $data['local_device_model']),
                422, 'Roster export belongs to a different device host or model.');
            foreach ($data['local_roster'] as $entry) {
                $id = trim((string) $entry['device_user_id']);
                if ($id !== '') {
                    $seen->put($id, ['device_user_id' => $id]);
                }
            }
        }
        $created = [];
        $skipped = [];
        \Illuminate\Support\Facades\DB::transaction(function () use ($data, $device, $projectId, $request, $seen, &$created, &$skipped) {
            \Illuminate\Support\Facades\DB::table('projects')
                ->where('id', $projectId)->lockForUpdate()->firstOrFail();
            foreach ($data['employees'] as $entry) {
                $id = trim((string) $entry['device_user_id']);
                $name = trim((string) $entry['name']);
                if (!$seen->has($id)) {
                    $skipped[$id] = 'Machine ID not found in cloud events or selected local device roster';
                    continue;
                }
                if (mb_strlen($name) < 2) {
                    $skipped[$id] = 'Employee name required';
                    continue;
                }
                if (AttendanceDeviceUserMapping::where('attendance_device_id', $device->id)
                    ->where('device_user_id', $id)->exists()) {
                    $skipped[$id] = 'Already mapped';
                    continue;
                }
                $lower = mb_strtolower($name);
                if (EmployeeProfile::where('project_id', $projectId)
                        ->whereRaw('LOWER(name) = ?', [$lower])->exists()
                    || User::where('project_id', $projectId)
                        ->whereRaw('LOWER(name) = ?', [$lower])->exists()) {
                    $skipped[$id] = 'Name already exists; map to existing Staff manually';
                    continue;
                }
                $code = \App\Support\Employees\ProjectEmployeeCode::nextStaff($projectId);
                $employee = EmployeeProfile::create([
                    'project_id' => $projectId,
                    'user_id' => null,
                    'employee_code' => $code,
                    'name' => $name,
                    'is_active' => true,
                ]);
                \Illuminate\Support\Facades\DB::table('employee_profile_audits')->insert([
                    'project_id' => $projectId,
                    'employee_profile_id' => $employee->id,
                    'new_values' => json_encode([
                        'employee_code' => $code,
                        'name' => $name,
                        'source_device_id' => $device->id,
                        'source_machine_id' => $id,
                    ], JSON_THROW_ON_ERROR),
                    'reason' => 'Explicit cloud-observed machine roster selection; salary policy requires review',
                    'actor_id' => $request->user()->id,
                    'created_at' => now(),
                ]);
                AttendanceDeviceUserMapping::create([
                    'attendance_device_id' => $device->id,
                    'device_user_id' => $id,
                    'employee_profile_id' => $employee->id,
                    'user_id' => null,
                ]);
                $created[] = ['id' => $employee->id, 'device_user_id' => $id, 'name' => $name];
            }
        }, 3);
        return response()->json([
            'success' => true,
            'created_count' => count($created),
            'created' => $created,
            'skipped' => $skipped,
            'message' => count($created).' Staff employees created and mapped. Review their employment terms before payroll.',
        ])->header('Cache-Control', 'no-store, private');
    }

    public function cloudAutoImport(Request $request, AttendanceDevice $device)
    {
        abort_unless($this->canManage() && $request->user()->can('update setting'), 403);
        abort_unless((int) $device->project_id === $this->projectId(), 404);
        $input = $request->validate(['enabled' => ['required', 'boolean']]);
        $enabled = (bool) $input['enabled'];
        if ($enabled) {
            abort_unless($device->push_token_hash && $device->push_last_seen_at, 422,
                'Receive a real cloud push event before enabling automatic imports.');
            abort_unless(\Illuminate\Support\Facades\Schema::hasTable('attendance_device_events'), 503,
                'Attendance device events table is missing.');
            abort_unless(\App\Models\AttendanceDeviceUserMapping::query()
                ->where('attendance_device_id', $device->id)->whereNotNull('employee_profile_id')->exists(),
                422, 'Map at least one machine ID to an ERP Staff Employee first.');
        }
        $device->forceFill(['cloud_auto_import' => $enabled])->save();
        return response()->json([
            'success' => true,
            'auto_import' => $enabled,
            'message' => $enabled
                ? 'Automatic import enabled for recognized and mapped cloud attendance events.'
                : 'Automatic cloud import disabled. Cloud diagnostics will continue.',
        ])->header('Cache-Control', 'no-store, private');
    }

    public function deviceSettings(Request $request)
    {
        abort_unless($this->canManage() && $request->user()->can('update setting'), 403);
        $projectId = $this->projectId();
        $device = AttendanceDevice::with(['mappings.user:id,name','mappings.employee:id,name,employee_code,user_id'])
            ->where('project_id', $projectId)->findOrFail($request->route('device'));
        return response()->json([
            'success' => true,
            'device' => $this->devicePayload($device),
        ]);
    }

    private function devicePayload(AttendanceDevice $device): array
    {
        return [
            'id' => (int) $device->id,
            'name' => (string) $device->name,
            'vendor' => (string) ($device->vendor ?? ''),
            'model' => (string) ($device->model ?? ''),
            'connection_type' => (string) $device->connection_type,
            'host' => (string) ($device->host ?? ''),
            'port' => (int) $device->port,
            'protocol' => (string) ($device->protocol ?? ''),
            'username' => (string) ($device->username ?? ''),
            'has_password' => $this->devicePasswordIsReadable($device),
            'password_reentry_required' => $this->devicePasswordNeedsReentry($device),
            'enabled' => (bool) $device->enabled,
            'cloud_registered' => (bool) $device->push_token_hash,
            'cloud_auto_import' => (bool) $device->cloud_auto_import,
            'cloud_last_seen_at' => $device->push_last_seen_at?->toIso8601String(),
            'mapping_count' => $device->mappings->count(),
            'mappings' => $device->mappings->map(fn ($mapping) => [
                'id' => (int) $mapping->id,
                'user_id' => $mapping->user_id ? (int) $mapping->user_id : null,
                'employee_profile_id' => $mapping->employee_profile_id ? (int) $mapping->employee_profile_id : null,
                'user_name' => (string) ($mapping->employee?->displayName() ?? $mapping->user?->name ?? 'Employee unavailable'),
                'legacy_user_mapping' => $mapping->employee_profile_id === null,
                'device_user_id' => (string) $mapping->device_user_id,
            ])->values()->all(),
        ];
    }

    /**
     * Imported databases can contain locally encrypted passwords created with a
     * different APP_KEY. Never decrypt a credential merely to render a list.
     */
    private function devicePasswordNeedsReentry(AttendanceDevice $device): bool
    {
        $ciphertext = $device->getRawOriginal('password');
        if (!is_string($ciphertext) || $ciphertext === '') return false;
        try {
            \Illuminate\Support\Facades\Crypt::decryptString($ciphertext);
            return false;
        } catch (\Illuminate\Contracts\Encryption\DecryptException $e) {
            return true;
        }
    }

    private function devicePasswordIsReadable(AttendanceDevice $device): bool
    {
        $ciphertext = $device->getRawOriginal('password');
        return is_string($ciphertext) && $ciphertext !== '' && !$this->devicePasswordNeedsReentry($device);
    }

    public function saveDevice(Request $request)
    {
        abort_unless($this->canManage(), 403);
        $projectId = $this->projectId();
        abort_unless(Schema::hasTable('attendance_devices'), 503, 'Attendance device tables are missing. Run the pending database migrations.');
        $data = $request->validate([
            'device_id' => ['nullable', 'integer', Rule::exists('attendance_devices', 'id')->where('project_id', $projectId)],
            'name' => ['required', 'string', 'max:120'],
            'vendor' => ['nullable', 'string', 'max:120'],
            'model' => ['required', 'string', 'max:120'],
            'host' => ['nullable', 'string', 'max:255'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'connection_type' => ['required', Rule::in(['network', 'cloud', 'webhook', 'sdk', 'other'])],
            'protocol' => ['nullable', 'string', 'max:80'],
            'username' => ['nullable', 'string', 'max:120'],
            'password' => ['nullable', 'string', 'max:500'],
        ]);
        $device = !empty($data['device_id'])
            ? AttendanceDevice::where('project_id', $projectId)->findOrFail($data['device_id'])
            : new AttendanceDevice(['project_id' => $projectId]);
        unset($data['device_id']);
        $newPassword = trim((string) ($data['password'] ?? ''));
        if ($device->exists && $this->devicePasswordNeedsReentry($device)) {
            // Laravel's encrypted-cast dirty comparison attempts to decrypt
            // the OLD ciphertext during save(). Replacing only the field is
            // not enough: reset the invalid original *before* filling it.
            if ($newPassword === '') {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'password' => 'Enter the Hikvision device password to replace the unreadable saved credential.',
                ]);
            }
            $attributes = $device->getAttributes();
            $attributes['password'] = null;
            $device->setRawAttributes($attributes, true);
        }
        if ($newPassword === '') {
            unset($data['password']);
        } else {
            $data['password'] = $newPassword;
        }
        $device->fill($data);
        $device->enabled = false; // No device is considered connected until an adapter verifies it.
        $device->save();

        if ($request->expectsJson()) {
            $device->load(['mappings.user:id,name','mappings.employee:id,name,employee_code,user_id']);
            return response()->json([
                'success' => true,
                'message' => 'Device settings saved. Connection and sync are unavailable until verified.',
                'device' => $this->devicePayload($device),
            ]);
        }
        return redirect()->route('setting.index', ['device_id' => $device->id, 'tab' => 'attendance-machine'])
            ->with('success', 'Device settings saved. Connection and sync will be enabled after the terminal is available for verification.');
    }

    /**
     * Remove only unused setup records. Mapping removal is deliberately
     * separate from a device delete to prevent accidental data loss.
     */
    public function deleteMapping(Request $request, AttendanceDeviceUserMapping $mapping)
    {
        abort_unless($this->canManage() && $request->user()->can('update setting'), 403);
        $projectId = $this->projectId();
        $device = AttendanceDevice::query()->where('project_id', $projectId)
            ->findOrFail($mapping->attendance_device_id);
        $mapping->delete();
        $device->load(['mappings.user:id,name','mappings.employee:id,name,employee_code,user_id']);

        return response()->json([
            'success' => true,
            'message' => 'Employee mapping removed.',
            'device' => $this->devicePayload($device),
        ]);
    }

    public function deleteDevice(Request $request, AttendanceDevice $device)
    {
        abort_unless($this->canManage() && $request->user()->can('update setting'), 403);
        $projectId = $this->projectId();
        abort_unless((int) $device->project_id === $projectId, 404);
        abort_if($device->mappings()->exists(), 409,
            'This device has employee mappings. Remove its mappings before deleting the device.');
        $deviceId = (int) $device->id;
        $device->delete();

        return response()->json([
            'success' => true,
            'message' => 'Unused device removed.',
            'device_id' => $deviceId,
        ]);
    }

    /**
     * Read-only local diagnostic: no attendance import and no device mutation.
     */
    public function testDevice(Request $request, AttendanceDevice $device,
        \App\Services\Attendance\HikvisionIsapiReader $reader)
    {
        abort_unless($this->canManage() && $request->user()->can('update setting'), 403);
        abort_unless(app()->environment('local'), 403,
            'Device network diagnostics run only on the local ERP installation.');
        abort_unless((int) $device->project_id === $this->projectId(), 404);

        try {
            return response()->json($reader->probe($device))
                ->header('Cache-Control', 'no-store, private');
        } catch (\Throwable $e) {
            report($e);
            return response()->json([
                'connected' => false,
                'message' => $e instanceof \RuntimeException
                    ? $e->getMessage()
                    : 'Device connection failed. Check the configured address and local connection.',
            ], 422)->header('Cache-Control', 'no-store, private');
        }
    }

    /**
     * Read-only machine employee directory preview for the selected project.
     * Existing ERP users and device mappings are not changed.
     */
    public function deviceUsers(Request $request, AttendanceDevice $device,
        \App\Services\Attendance\HikvisionIsapiReader $reader)
    {
        abort_unless($this->canManage() && $request->user()->can('update setting'), 403);
        abort_unless(app()->environment('local'), 403);
        abort_unless((int) $device->project_id === $this->projectId(), 404);
        try {
            $users = $reader->users($device);
            $existingMappings = AttendanceDeviceUserMapping::query()
                ->where('attendance_device_id', $device->id)
                ->with(['user:id,name','employee:id,name,employee_code,user_id'])
                ->get()->keyBy('device_user_id');
            $rows = array_map(function (array $entry) use ($existingMappings): array {
                $mapping = $existingMappings->get($entry['device_user_id']);
                $entry['employee_profile_id'] = $mapping?->employee_profile_id;
                $entry['erp_user_id'] = $mapping?->user_id;
                $entry['erp_user_name'] = $mapping?->employee?->displayName() ?? $mapping?->user?->name;
                $entry['legacy_mapping'] = (bool) ($mapping && !$mapping->employee_profile_id);
                return $entry;
            }, $users);
            return response()->json([
                'success' => true,
                'message' => count($rows).' device employees read. This is a preview; no ERP data was changed.',
                'count' => count($rows),
                'users' => $rows,
            ])->header('Cache-Control', 'no-store, private');
        } catch (\Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => $e instanceof \RuntimeException
                    ? $e->getMessage() : 'Unable to fetch device employees. Check local connection and logs.',
            ], 422)->header('Cache-Control', 'no-store, private');
        }
    }

    /**
     * Explicitly selected machine roster entries become standalone Staff Master
     * records, not ERP logins. Existing staff/mappings are never auto-merged.
     */
    public function importDeviceStaff(Request $request, AttendanceDevice $device,
        \App\Services\Attendance\HikvisionIsapiReader $reader)
    {
        abort_unless($this->canManage() && $request->user()->can('update setting')
            && $request->user()->can('create employee'), 403);
        abort_unless(app()->environment('local'), 403);
        $projectId = $this->projectId();
        abort_unless((int) $device->project_id === $projectId, 404);
        $data = $request->validate([
            'device_user_ids' => ['required','array','min:1','max:50'],
            'device_user_ids.*' => ['required','string','max:100','distinct'],
        ]);
        try {
            $directory = collect($reader->users($device))->keyBy('device_user_id');
        } catch (\Throwable $e) {
            report($e);
            return response()->json(['success'=>false,
                'message'=>'Unable to verify the current machine employee roster. No ERP staff was created.'], 422);
        }
        $created = [];
        $skipped = [];
        \Illuminate\Support\Facades\DB::transaction(function () use (
            $data,$device,$projectId,$directory,$request,&$created,&$skipped
        ) {
            \Illuminate\Support\Facades\DB::table('projects')->where('id',$projectId)
                ->lockForUpdate()->firstOrFail();
            foreach ($data['device_user_ids'] as $machineId) {
                $machine = $directory->get($machineId);
                if (!$machine || trim((string)($machine['name'] ?? '')) === '') {
                    $skipped[$machineId] = 'Not found or missing name on device';
                    continue;
                }
                if (AttendanceDeviceUserMapping::where('attendance_device_id',$device->id)
                    ->where('device_user_id',$machineId)->exists()) {
                    $skipped[$machineId] = 'Already mapped; review it manually';
                    continue;
                }
                $name = trim((string)$machine['name']);
                if (EmployeeProfile::where('project_id',$projectId)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()
                    || \App\Models\User::where('project_id',$projectId)
                        ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
                    $skipped[$machineId] = 'Same name exists; link to existing staff manually';
                    continue;
                }
                // The same project-locked Staff Master sequence is used for
                // both manual staff creation and explicitly selected device imports.
                $code = \App\Support\Employees\ProjectEmployeeCode::nextStaff($projectId);
                $email = $machine['email'] ?? '';
                $person = EmployeeProfile::create([
                    'project_id'=>$projectId, 'user_id'=>null,
                    'employee_code'=>$code,'name'=>$name,
                    'phone'=>$machine['phone'] ?? null,
                    'email'=>filter_var($email,FILTER_VALIDATE_EMAIL) ? $email : null,
                    'is_active'=>true,
                ]);
                \Illuminate\Support\Facades\DB::table('employee_profile_audits')->insert([
                    'project_id'=>$projectId,'employee_profile_id'=>$person->id,
                    'new_values'=>json_encode([
                        'employee_code'=>$person->employee_code,'name'=>$name,'source_device_id'=>$device->id,
                        'source_machine_id'=>$machineId,
                    ],JSON_THROW_ON_ERROR),
                    'reason'=>'Explicitly selected Hikvision roster import; salary policy requires review',
                    'actor_id'=>$request->user()->id,'created_at'=>now(),
                ]);
                AttendanceDeviceUserMapping::create([
                    'attendance_device_id'=>$device->id,
                    'device_user_id'=>$machineId,
                    'employee_profile_id'=>$person->id,
                    'user_id'=>null,
                ]);
                $created[]=['id'=>$person->id,'machine_id'=>$machineId,'name'=>$name];
            }
        },3);
        return response()->json([
            'success'=>true,'created_count'=>count($created),'created'=>$created,
            'skipped'=>$skipped,
            'message'=>count($created).' standalone staff created and mapped. Review salary, department and duty terms in Staff & Employees before payroll.',
        ])->header('Cache-Control','no-store, private');
    }

    /**
     * Read-only structured preview. Raw biometric payloads and credentials
     * never leave the reader; only time, ID, event codes and mapping status.
     */
    public function previewDevice(Request $request, AttendanceDevice $device,
        \App\Services\Attendance\HikvisionIsapiReader $reader)
    {
        abort_unless($this->canManage() && $request->user()->can('update setting'), 403);
        abort_unless(app()->environment('local'), 403);
        abort_unless((int) $device->project_id === $this->projectId(), 404);
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $start = \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $data['from']);
        $end = \Carbon\CarbonImmutable::createFromFormat('!Y-m-d', $data['to']);
        abort_if(!$start || !$end || $start->diffInDays($end) > 31, 422, 'Select at most 31 days.');
        try {
            $events = $reader->read($device, $data['from'], $data['to']);
            // Directory lookup is optional: event preview should still work if
            // this firmware exposes events but not employee search.
            $machineNames = [];
            try {
                foreach ($reader->users($device) as $person) {
                    $machineNames[(string) $person['device_user_id']] = (string) $person['name'];
                }
            } catch (\Throwable $directoryError) {
                report($directoryError);
            }
            $mappings = AttendanceDeviceUserMapping::query()
                ->where('attendance_device_id', $device->id)
                ->with(['user:id,name','employee:id,name,employee_code,user_id'])->get()
                ->keyBy('device_user_id');
            $recognized = 0;
            $mapped = 0;
            $byCode = [];
            $rows = [];
            foreach ($events as $event) {
                $major = (int) ($event['major'] ?? -1);
                $minor = (int) ($event['minor'] ?? -1);
                $code = $major.'/'.$minor;
                $byCode[$code] = ($byCode[$code] ?? 0) + 1;
                $id = trim((string) ($event['employeeNoString'] ?? $event['employeeNo'] ?? ''));
                $normal = \App\Services\Attendance\HikvisionIsapiReader::normalize($event);
                $mapping = $id !== '' ? $mappings->get($id) : null;
                if ($normal) {
                    $recognized++;
                    if ($mapping?->employee_profile_id) $mapped++;
                }
                $rows[] = [
                    'time' => substr((string) ($event['time'] ?? ''), 0, 40),
                    'device_user_id' => mb_substr($id, 0, 100),
                    'machine_employee' => $machineNames[$id] ?? null,
                    'erp_employee' => $mapping?->employee?->displayName() ?? $mapping?->user?->name,
                    'event_code' => $code,
                    'attendance_status' => mb_substr((string) ($event['attendanceStatus'] ?? ''), 0, 50),
                    'classification' => !$normal ? 'Not attendance' :
                        ($mapping?->employee_profile_id ? 'Ready for review' : 'Needs mapping'),
                ];
            }
            usort($rows, fn ($a,$b) => strcmp($b['time'], $a['time']));
            arsort($byCode);
            return response()->json([
                'success' => true,
                'read_only' => true,
                'total' => count($events),
                'recognized' => $recognized,
                'mapped' => $mapped,
                'unrecognized' => count($events) - $recognized,
                'event_codes' => $byCode,
                'rows' => $rows,
            ])->header('Cache-Control', 'private, no-store');
        } catch (\Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => $e instanceof \RuntimeException ? $e->getMessage()
                    : 'Attendance preview failed. Check the local device connection.',
            ], 422);
        }
    }

    /**
     * User-initiated local-LAN sync. Production/Hostinger cannot reach a private
     * 192.168.x.x terminal, so this endpoint is never enabled there.
     */
    public function syncDevice(Request $request, AttendanceDevice $device)
    {
        abort_unless($this->canManage() && $request->user()->can('update setting'), 403);
        abort_unless(app()->environment('local'), 403,
            'Direct LAN sync is available only on the local ERP installation.');
        $projectId = $this->projectId();
        abort_unless((int) $device->project_id === $projectId, 404);

        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'import' => ['sometimes', 'boolean'],
        ]);
        $from = \Carbon\CarbonImmutable::parse($data['from']);
        $to = \Carbon\CarbonImmutable::parse($data['to']);
        abort_if($from->diffInDays($to) > 31, 422, 'Select a date range of up to 31 days.');

        try {
            $arguments = [
                'device' => (int) $device->id,
                '--project' => $projectId,
                '--from' => $data['from'],
                '--to' => $data['to'],
            ];
            if (!empty($data['import'])) {
                $arguments['--import'] = true;
            }
            $exit = Artisan::call('attendance:hikvision-sync', $arguments);
            $output = trim(Artisan::output());
        } catch (\Throwable $e) {
            report($e);
            return response()->json([
                'success' => false,
                'message' => 'Machine sync could not complete. Check local connectivity and logs.',
            ], 502);
        }

        return response()->json([
            'success' => $exit === 0,
            'message' => $exit === 0
                ? (!empty($data['import']) ? 'Attendance import completed.' : 'Attendance preview completed; no data changed.')
                : 'Unable to read or import attendance from this device.',
            'output' => $output,
        ], $exit === 0 ? 200 : 422);
    }

    public function saveMapping(Request $request)
    {
        abort_unless($this->canManage() && $request->user()->can('update setting'), 403);
        $projectId = $this->projectId();
        abort_unless(Schema::hasTable('attendance_devices') && Schema::hasTable('attendance_device_user_mappings'), 503, 'Attendance device tables are missing. Run the pending database migrations.');
        $device = AttendanceDevice::where('project_id', $projectId)->findOrFail($request->input('device_id'));
        $data = $request->validate([
            'employee_profile_id' => ['required','integer',
                Rule::exists('employee_profiles','id')->where('project_id',$projectId)],
            'device_user_id' => ['required','string','max:100'],
        ]);
        $profile = EmployeeProfile::where('project_id',$projectId)
            ->where('is_active',true)->findOrFail($data['employee_profile_id']);
        \Illuminate\Support\Facades\DB::transaction(function () use ($device,$profile,$data,$request,$projectId): void {
            // Serialize competing mappings (even if the requested ID does not yet exist).
            AttendanceDevice::where('project_id',$projectId)->whereKey($device->id)->lockForUpdate()->firstOrFail();
            $profile = EmployeeProfile::where('project_id',$projectId)->where('is_active',true)->whereKey($profile->id)->lockForUpdate()->firstOrFail();
            $existingProfile = AttendanceDeviceUserMapping::query()
                ->where('attendance_device_id',$device->id)
                ->where('employee_profile_id',$profile->id)->lockForUpdate()->first();
            if ($existingProfile && $existingProfile->device_user_id !== $data['device_user_id']) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'device_user_id'=>'This employee is already linked to a different machine ID. Remove that mapping first.',
                ]);
            }
            $mapping = AttendanceDeviceUserMapping::query()
                ->where('attendance_device_id',$device->id)
                ->where('device_user_id',$data['device_user_id'])->lockForUpdate()->first();
            // An edit of the same employee/ID is safe; a legacy login mapping
            // can only be converted to that login's own staff profile.
            $sameIdentity = $mapping && (
                (int)$mapping->employee_profile_id === (int)$profile->id
                || (!$mapping->employee_profile_id && $mapping->user_id !== null
                    && (int)$mapping->user_id === (int)$profile->user_id)
            );
            if ($mapping && !$sameIdentity) {
                $current = $mapping->employee_profile_id
                    ? EmployeeProfile::where('project_id',$projectId)->find($mapping->employee_profile_id)
                    : null;
                $legacy = !$mapping->employee_profile_id && $mapping->user_id
                    ? User::withTrashed()->where('project_id',$projectId)->find($mapping->user_id)
                    : null;
                $currentName = $current?->name;
                if ($current && !$currentName && $current->user_id) {
                    $currentName = User::withTrashed()->where('project_id',$projectId)->whereKey($current->user_id)->value('name');
                }
                $owner = $current ? (($currentName ?: 'Employee').' ('.$current->employee_code.')')
                    : ($legacy?->name ?? 'an existing employee');
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'device_user_id'=>'This machine ID is already assigned to '.$owner.'. Remove the existing mapping explicitly before linking a different employee.',
                ]);
            }
            $before = $mapping ? [
                'user_id'=>$mapping->user_id,'employee_profile_id'=>$mapping->employee_profile_id,
            ] : null;
            $mapping ??= new AttendanceDeviceUserMapping([
                'attendance_device_id'=>$device->id, 'device_user_id'=>$data['device_user_id'],
            ]);
            $mapping->employee_profile_id = $profile->id;
            $mapping->user_id = null; // No ERP login is created or assigned.
            $mapping->save();
            \Illuminate\Support\Facades\Log::info('Attendance device employee mapping updated', [
                'device_id'=>$device->id,'device_user_id'=>$mapping->device_user_id,
                'before'=>$before,'employee_profile_id'=>$profile->id,'actor_id'=>$request->user()->id,
            ]);
        });
        if ($request->expectsJson()) {
            $device->load(['mappings.user:id,name','mappings.employee:id,name,employee_code,user_id']);
            return response()->json([
                'success' => true,
                'message' => 'Employee mapping saved.',
                'device' => $this->devicePayload($device),
            ]);
        }
        return back()->with('success', 'Employee mapping saved.');
    }
}
