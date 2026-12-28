<?php

namespace App\Http\Controllers;

use App\Models\EmployeeAttendanceRecord;
use App\Models\EmployeeProfile;
use App\Models\Punch;
use App\Services\Attendance\LeaveRequests;
use App\Services\Attendance\ProjectPayrollPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class EmployeeAttendanceSnapshotController extends Controller
{
    private const REVIEW_STATUSES = ['present', 'absent', 'leave', 'half_day', 'short_leave', 'holiday', 'weekly_off'];

    private function projectId(): int
    {
        $projectId = (int) getSelectedTown();
        abort_unless($projectId > 0, 400, 'Select a project first.');
        if (!auth()->user()->hasRole('superadmin')) {
            abort_unless((int) auth()->user()->project_id === $projectId, 403);
        }
        return $projectId;
    }

    private function requireSchema(): void
    {
        abort_unless(Schema::hasTable('employee_attendance_records') && Schema::hasTable('employee_attendance_audits'),
            409, 'Employee attendance snapshot migration is required.');
    }

    public function index(Request $request)
    {
        $this->requireSchema();
        $projectId = $this->projectId();
        $data = $request->validate(['month' => ['nullable', 'date_format:Y-m'], 'employee_choices' => ['nullable','string','max:12000','regex:/^(?:none|[1-9][0-9]*(?:,[1-9][0-9]*)*)$/D'], 'status_choices' => ['nullable','string','max:200','regex:/^(?:none|(?:unreviewed|present|absent|leave|half_day|short_leave|holiday|weekly_off)(?:,(?:unreviewed|present|absent|leave|half_day|short_leave|holiday|weekly_off))*)$/D'], 'from' => ['nullable','date_format:Y-m-d'], 'to' => ['nullable','date_format:Y-m-d','after_or_equal:from']]);
        $month = $data['month'] ?? now()->format('Y-m');
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $month.'-01');
        abort_if($start->startOfMonth()->gt(now()->startOfMonth()), 422, 'Future attendance periods are not available.');
        $end = $start->endOfMonth()->min(now()->endOfDay());
        $query = EmployeeAttendanceRecord::with(['employee.department', 'employee.designation', 'user:id,name'])
            ->where('project_id', $projectId)->whereBetween('work_date', [$start->toDateString(), $end->toDateString()]);
        $counts = (clone $query)->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        foreach (['employee_choices'=>'employee_profile_id','status_choices'=>'status'] as $key=>$column) {
            if (($data[$key] ?? '') === 'none') $query->whereRaw('1 = 0');
            elseif (!empty($data[$key])) $query->whereIn($column, explode(',', $data[$key]));
        }
        if (!empty($data['from'])) $query->whereDate('work_date','>=',$data['from']);
        if (!empty($data['to'])) $query->whereDate('work_date','<=',$data['to']);
        $filterEmployees = EmployeeProfile::with('user:id,name')->where('project_id',$projectId)->orderBy('employee_code')->get();
        $records = $query->orderBy('work_date')->orderBy('employee_profile_id')->paginate(50)->withQueryString();
        $hasProfiles = EmployeeProfile::where('project_id', $projectId)->exists();

        return view('admin.employees.attendance', [
            'title' => 'Employee Attendance Review', 'month' => $month, 'records' => $records,
            'counts' => $counts, 'projectId' => $projectId, 'canSnapshot' => auth()->user()->can('create attendance'),
            'canReview' => auth()->user()->can('update attendance'), 'unreviewed' => (int) ($counts['unreviewed'] ?? 0),
            'hasProfiles' => $hasProfiles, 'filterEmployees' => $filterEmployees,
        ]);
    }

    public function prepare(Request $request)
    {
        abort_unless(auth()->user()->can('create attendance'), 403);
        $this->requireSchema();
        $projectId = $this->projectId();
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $data['month'].'-01');
        abort_if($start->startOfMonth()->gt(now()->startOfMonth()), 422, 'Future attendance periods are not available.');
        $end = $start->endOfMonth()->min(now()->endOfDay());
        $profiles = EmployeeProfile::with(['revisions', 'user'])
            ->where('project_id', $projectId)->orderBy('id')->get();
        if ($profiles->isEmpty()) {
            return redirect()->route('employee-attendance.index', ['month' => $data['month']])
                ->with('warning', 'Create employee profiles in Employee Setup before preparing attendance.');
        }

        $allPunches = Punch::query()->where('project_id', $projectId)
            ->whereBetween('punch_in', [$start->startOfDay()->toDateTimeString(), $end->toDateTimeString()])
            ->orderBy('punch_in')->orderBy('id')
            ->get(['id','employee_profile_id','user_id','punch_in','punch_out']);
        $punchesByProfileDay = $allPunches->filter(fn ($punch) => $punch->employee_profile_id !== null)
            ->groupBy(fn ($punch) => (int)$punch->employee_profile_id.'|'.CarbonImmutable::parse($punch->punch_in)->toDateString());
        $legacyPunchesByUserDay = $allPunches->filter(fn ($punch) =>
                $punch->employee_profile_id === null && $punch->user_id !== null)
            ->groupBy(fn ($punch) => (int)$punch->user_id.'|'.CarbonImmutable::parse($punch->punch_in)->toDateString());

        $batchId = (string) Str::uuid();
        $created = DB::transaction(function () use ($projectId, $profiles, $punchesByProfileDay, $legacyPunchesByUserDay, $start, $end, $batchId): int {
            DB::table('projects')->where('id', $projectId)->lockForUpdate()->firstOrFail();
            if(Schema::hasTable('employee_payroll_runs')&&DB::table('employee_payroll_runs')->where('project_id',$projectId)
                ->where('payroll_month',$start->format('Y-m'))->where('status','approved')->exists())
                abort(409,'Attendance in an approved payroll month is locked.');
            $profileIds = $profiles->modelKeys();
            $existing = EmployeeAttendanceRecord::where('project_id', $projectId)->whereIn('employee_profile_id', $profileIds)
                ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
                ->get(['employee_profile_id', 'work_date'])
                ->mapWithKeys(fn ($row) => [(int) $row->employee_profile_id.'|'.$row->work_date->toDateString() => true])->all();

            $approvedLeave=LeaveRequests::overlaps($projectId,$start->toDateString(),$end->toDateString());
            $snapshotAt = now()->startOfSecond();
            $rows = [];
            foreach ($profiles as $profile) {
                $joinDate = $profile->joining_date?->toDateString();
                for ($day = $start; $day->lte($end); $day = $day->addDay()) {
                    $workDate = $day->toDateString();
                    if ($joinDate && $workDate < $joinDate) continue;
                    $revision = $profile->revisions->first(fn ($item) => $item->effective_from->toDateString() <= $workDate);
                    if (!$revision) continue;
                    $key = (int) $profile->id.'|'.$workDate;
                    if (isset($existing[$key])) continue;

                    $events = $punchesByProfileDay->get((int)$profile->id.'|'.$workDate, collect());
                    if ($profile->user_id) {
                        $events = $events->concat($legacyPunchesByUserDay->get((int)$profile->user_id.'|'.$workDate, collect()));
                    }
                    $offDays = $revision->weekly_off_days ?? [];
                    $isWeeklyOff = in_array($day->dayOfWeekIso - 1, array_map('intval', $offDays), true);
                    $status = $events->isNotEmpty() ? 'present' : ($isWeeklyOff ? 'weekly_off' : 'unreviewed');
                    $leave=$status==='unreviewed' && $workDate<now()->toDateString()
                        ? LeaveRequests::approvedOn($approvedLeave,(int)$profile->id,$workDate,'full_day') : null;
                    if($leave)$status='leave';
                    $timestamps = $events->pluck('punch_in')->filter()->map(fn ($value) => CarbonImmutable::parse($value));
                    $punchIn = $timestamps->isNotEmpty() ? $timestamps->min()->toDateTimeString() : null;
                    $punchOuts = $events->pluck('punch_out')->filter()->map(fn ($value) => CarbonImmutable::parse($value));
                    $punchOut = $punchOuts->isNotEmpty() ? $punchOuts->max()->toDateTimeString() : null;
                    $rows[] = [
                        'project_id' => $projectId, 'employee_profile_id' => $profile->id, 'user_id' => $profile->user_id,
                        'work_date' => $workDate, 'snapshot_batch_id' => $batchId, 'status' => $status, 'punch_in' => $punchIn, 'punch_out' => $punchOut,
                        'source_punch_ids' => json_encode($events->pluck('id')->map(fn ($id) => (int) $id)->values(), JSON_THROW_ON_ERROR),
                        'source_snapshot' => json_encode([
                            'kind' => 'punches_monthly_snapshot', 'employment_revision_id' => $revision->id,
                            'captured_at' => $snapshotAt->toIso8601String(), 'leave_request_id'=>$leave?->id,
                        ], JSON_THROW_ON_ERROR),
                        'snapshot_by' => auth()->id(), 'created_at' => $snapshotAt, 'updated_at' => $snapshotAt,
                        'reviewed_by'=>$leave?->approved_by,'reviewed_at'=>$leave?->updated_at,
                        'review_reason'=>$leave?'Approved leave request #'.$leave->id:null,
                    ];
                    $existing[$key] = true;
                }
            }

            foreach (array_chunk($rows, 500) as $chunk) {
                DB::table('employee_attendance_records')->insert($chunk);
            }
            if (!$rows) return 0;

            $newRecords = EmployeeAttendanceRecord::where('project_id', $projectId)->whereIn('employee_profile_id', $profileIds)
                ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
                ->where('snapshot_batch_id', $batchId)->get(['id', 'project_id', 'status', 'work_date', 'employee_profile_id', 'source_punch_ids']);
            $audits = $newRecords->map(fn ($record) => [
                'project_id' => $projectId, 'employee_attendance_record_id' => $record->id, 'action' => 'snapshot_created',
                'new_values' => json_encode($record->only(['employee_profile_id', 'work_date', 'status', 'source_punch_ids']), JSON_THROW_ON_ERROR),
                'reason' => 'Monthly punch source snapshot', 'actor_id' => auth()->id(), 'created_at' => $snapshotAt,
            ])->all();
            foreach (array_chunk($audits, 500) as $chunk) DB::table('employee_attendance_audits')->insert($chunk);

            return count($rows);
        }, 3);

        return redirect()->route('employee-attendance.index', ['month' => $data['month']])
            ->with('success', $created.' attendance day(s) added. Existing snapshots were preserved; missing workdays need review.');
    }

    /**
     * Reconcile newly imported device punches into existing, still-unreviewed
     * snapshots. Never change a manually reviewed status or overwrite reviewed
     * punch times. Every source update is audited.
     */
    public function refreshUnreviewed(Request $request)
    {
        abort_unless($request->user()->can('create attendance')
            && $request->user()->can('update attendance'), 403);
        $this->requireSchema();
        $projectId = $this->projectId();
        $data = $request->validate(['month' => ['required', 'date_format:Y-m']]);
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $data['month'].'-01');
        abort_if($start->startOfMonth()->gt(now()->startOfMonth()), 422,
            'Future attendance periods are not available.');
        $end = $start->endOfMonth()->min(now()->endOfDay());

        $updated = DB::transaction(function () use ($projectId, $start, $end, $request): int {
            DB::table('projects')->where('id', $projectId)->lockForUpdate()->firstOrFail();
            if(Schema::hasTable('employee_payroll_runs')&&DB::table('employee_payroll_runs')->where('project_id',$projectId)
                ->where('payroll_month',$start->format('Y-m'))->where('status','approved')->exists())
                abort(409,'Attendance in an approved payroll month is locked.');

            $records = EmployeeAttendanceRecord::query()
                ->where('project_id', $projectId)
                ->where('status', 'unreviewed')
                ->whereNull('reviewed_at')
                ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
                ->orderBy('id')->lockForUpdate()->get();
            if ($records->isEmpty()) return 0;
            $profileIds = $records->pluck('employee_profile_id')->unique()->all();
            $profiles = EmployeeProfile::query()->where('project_id', $projectId)
                ->whereIn('id', $profileIds)->get(['id','user_id'])->keyBy('id');
            $punches = Punch::query()->where('project_id', $projectId)
                ->whereBetween('punch_in', [$start->startOfDay()->toDateTimeString(), $end->endOfDay()->toDateTimeString()])
                ->where(function ($query) use ($profileIds, $profiles) {
                    $query->whereIn('employee_profile_id', $profileIds);
                    $legacyIds = $profiles->pluck('user_id')->filter()->unique()->all();
                    if ($legacyIds) {
                        $query->orWhere(function ($legacy) use ($legacyIds) {
                            $legacy->whereNull('employee_profile_id')->whereIn('user_id', $legacyIds);
                        });
                    }
                })
                ->orderBy('punch_in')->get(['id','employee_profile_id','user_id','punch_in','punch_out']);
            $byProfile = $punches->filter(fn ($punch) => $punch->employee_profile_id !== null)
                ->groupBy(fn ($punch) => (int)$punch->employee_profile_id.'|'.CarbonImmutable::parse($punch->punch_in)->toDateString());
            $byLegacy = $punches->filter(fn ($punch) => $punch->employee_profile_id === null)
                ->groupBy(fn ($punch) => (int)$punch->user_id.'|'.CarbonImmutable::parse($punch->punch_in)->toDateString());

            $count = 0;
            foreach ($records as $record) {
                $profile = $profiles->get($record->employee_profile_id);
                if (!$profile) continue;
                $date = $record->work_date->toDateString();
                $events = $byProfile->get($record->employee_profile_id.'|'.$date, collect());
                if ($profile->user_id) {
                    $events = $events->concat($byLegacy->get($profile->user_id.'|'.$date, collect()));
                }
                if ($events->isEmpty()) continue;
                $in = $events->pluck('punch_in')->filter()->map(fn ($time) => CarbonImmutable::parse($time))
                    ->min()?->toDateTimeString();
                $out = $events->pluck('punch_out')->filter()->map(fn ($time) => CarbonImmutable::parse($time))
                    ->max()?->toDateTimeString();
                $sourceIds = $events->pluck('id')->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
                $before = [
                    'punch_in' => $record->punch_in?->toDateTimeString(),
                    'punch_out' => $record->punch_out?->toDateTimeString(),
                    'source_punch_ids' => $record->source_punch_ids ?? [],
                ];
                if ($before['punch_in'] === $in && $before['punch_out'] === $out
                    && collect($before['source_punch_ids'])->sort()->values()->all() === $sourceIds) continue;
                $record->punch_in = $in;
                $record->punch_out = $out;
                $record->source_punch_ids = $sourceIds;
                $record->save();
                DB::table('employee_attendance_audits')->insert([
                    'project_id' => $projectId,
                    'employee_attendance_record_id' => $record->id,
                    'action' => 'unreviewed_source_refreshed',
                    'old_values' => json_encode($before, JSON_THROW_ON_ERROR),
                    'new_values' => json_encode([
                        'punch_in' => $in, 'punch_out' => $out,
                        'source_punch_ids' => $sourceIds,
                    ], JSON_THROW_ON_ERROR),
                    'reason' => 'Explicit refresh from imported punches; status remains unreviewed',
                    'actor_id' => $request->user()->id, 'created_at' => now(),
                ]);
                $count++;
            }
            return $count;
        }, 3);

        return redirect()->route('employee-attendance.index', ['month' => $data['month']])
            ->with('success', $updated.' unreviewed attendance day(s) refreshed from imported punches. Reviewed records were not changed.');
    }

    public function review(Request $request, int $recordId)
    {
        abort_unless(auth()->user()->can('update attendance'), 403);
        $this->requireSchema();
        $projectId = $this->projectId();
        $data = $request->validate([
            'status' => ['required', Rule::in(self::REVIEW_STATUSES)],
            'reason' => ['required', 'string', 'max:500'],
            'refresh_machine'=>['sometimes','boolean'],
        ]);
        DB::transaction(function () use ($projectId, $recordId, $data): void {
            DB::table('projects')->where('id',$projectId)->lockForUpdate()->firstOrFail();
            $record = EmployeeAttendanceRecord::where('project_id', $projectId)->lockForUpdate()->findOrFail($recordId);
            $date=$record->work_date->toDateString();
            if(Schema::hasTable('employee_payroll_runs')&&DB::table('employee_payroll_runs')->where('project_id',$projectId)
                ->where('payroll_month',substr($date,0,7))->where('status','approved')->exists())
                abort(409,'Attendance in an approved payroll month is locked.');
            $policy=ProjectPayrollPolicy::effective(ProjectPayrollPolicy::versions($projectId),$date);
            if($policy && $data['status']==='leave'){
                abort_unless(LeaveRequests::approvedOn(LeaveRequests::overlaps($projectId,$date,$date),(int)$record->employee_profile_id,$date,'full_day'),422,'Approve the employee’s full-day leave request first.');
            }
            $old = ['status' => $record->status, 'reviewed_by' => $record->reviewed_by, 'reviewed_at' => $record->reviewed_at?->toIso8601String(),
                'punch_in'=>$record->punch_in?->toDateTimeString(),'punch_out'=>$record->punch_out?->toDateTimeString(),'source_punch_ids'=>$record->source_punch_ids??[]];
            $events=Punch::where('project_id',$projectId)->whereDate('punch_in',$date)->where(fn($q)=>$q->where('employee_profile_id',$record->employee_profile_id)
                ->when($record->user_id,fn($q)=>$q->orWhere(fn($q)=>$q->whereNull('employee_profile_id')->where('user_id',$record->user_id))))->orderBy('punch_in')->get();
            if($events->isNotEmpty()&&in_array($data['status'],['absent','leave'],true))abort(422,'Machine punches exist for this day. Review as present or partial attendance instead.');
            if(!empty($data['refresh_machine'])&&$events->isNotEmpty()){
                $record->punch_in=$events->pluck('punch_in')->filter()->map(fn($time)=>CarbonImmutable::parse($time))->min()?->toDateTimeString();
                $record->punch_out=$events->pluck('punch_out')->filter()->map(fn($time)=>CarbonImmutable::parse($time))->max()?->toDateTimeString();
                $record->source_punch_ids=$events->pluck('id')->map(fn($id)=>(int)$id)->unique()->sort()->values()->all();
            }
            $record->status = $data['status'];
            $record->reviewed_by = auth()->id();
            $record->reviewed_at = now();
            $record->review_reason = $data['reason'];
            $record->save();
            DB::table('employee_attendance_audits')->insert([
                'project_id' => $projectId, 'employee_attendance_record_id' => $record->id, 'action' => 'status_reviewed',
                'old_values' => json_encode($old, JSON_THROW_ON_ERROR),
                'new_values' => json_encode(['status' => $record->status, 'reviewed_by' => $record->reviewed_by, 'reviewed_at' => $record->reviewed_at->toIso8601String(), 'punch_in'=>$record->punch_in?->toDateTimeString(),'punch_out'=>$record->punch_out?->toDateTimeString(),'source_punch_ids'=>$record->source_punch_ids??[]], JSON_THROW_ON_ERROR),
                'reason' => $data['reason'], 'actor_id' => auth()->id(), 'created_at' => now(),
            ]);
        }, 3);

        return back()->with('success', 'Attendance status reviewed and audit history recorded.');
    }
}
