<?php

namespace App\Http\Controllers;

use App\Models\EmployeeAttendanceRecord;
use App\Models\EmployeeProfile;
use App\Services\Attendance\PayrollSheet;
use App\Services\Attendance\ProjectPayrollPolicy;
use App\Services\Attendance\LeaveRequests;
use App\Services\Attendance\TaskFineEvidence;
use App\Models\User;
use App\Services\Finance\PayrollSalaryJournal;
use Illuminate\Support\Collection;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class EmployeePayrollPreviewController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(Schema::hasTable('employee_profiles')
            && Schema::hasTable('employee_employment_revisions')
            && Schema::hasTable('employee_attendance_records'), 409,
            'Employee setup and attendance migrations are required before payroll preview.');

        $projectId = $this->project($request);

        $data = $request->validate([
            'month' => ['nullable', 'date_format:Y-m'],
            'employee_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $month = $data['month'] ?? now()->format('Y-m');
        $start = CarbonImmutable::createFromFormat('!Y-m-d', $month.'-01');
        abort_if($start->startOfMonth()->gt(now()->startOfMonth()), 422, 'Future payroll periods are not available.');
        $end = $start->endOfMonth()->min(now()->endOfDay());

        $employeeOptions = EmployeeProfile::with('user:id,name')->where('project_id', $projectId)
            ->orderBy('employee_code')->get();
        $rows = $this->previewRows($projectId,$start,$end,$data['employee_id']??null);

        if ($request->query('export') === 'csv') {
            $csvRows = $rows->map(fn ($row) => [
                $projectId, $month, $row['employee'], $row['code'], $row['department'], $row['designation'],
                $this->money($row['basic']), $this->money($row['allowances']), $this->money($row['other_additions']),
                $this->money($row['attendance_deductions']), $this->money($row['late_fine']),
                $this->money($row['early_departure_deduction']), $this->money($row['task_fine']??0), $this->money($row['overtime_addition']),
                $this->money($row['other_deductions']), $this->money($row['gross']), $this->money($row['net']),
                json_encode($row['counts'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                $row['ready'] ? 'Ready for review' : 'Review required', implode('; ', $row['flags']),
            ]);
            return response()->streamDownload(function () use ($csvRows): void {
                $stream = fopen('php://output', 'wb');
                fputcsv($stream, ['Project ID', 'Month', 'Employee', 'Employee code', 'Department', 'Designation', 'Basic', 'Allowances', 'Other additions', 'Attendance deductions', 'Late fines', 'Early-departure deduction', 'Task fines', 'Overtime addition', 'Other deductions', 'Gross preview', 'Net preview', 'Attendance counts', 'Readiness', 'Review flags']);
                foreach ($csvRows as $values) {
                    foreach ([2, 3, 4, 5, 17, 18, 19] as $column) $values[$column] = $this->safeCsvText($values[$column]);
                    fputcsv($stream, $values);
                }
                fclose($stream);
            }, 'employee-payroll-preview-'.$month.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return view('admin.employees.payroll-preview', [
            'title' => 'Monthly Payroll Preview', 'projectId' => $projectId, 'month' => $month,
            'employees' => $employeeOptions->map(fn ($profile) => ['id' => $profile->id, 'name' => $profile->displayName()]),
            'rows' => $rows, 'totals' => $this->sumRows($rows),
            'canCreateSnapshot' => $request->user()->can('create payroll'),
            'canManageProjectPolicy'=>ProjectPayrollPolicyController::canManage($request->user(),$projectId),
            'projectPolicies'=>ProjectPayrollPolicy::versions($projectId),
            'canApprovePayroll' => $request->user()->can('approve payroll'),
            'runs' => Schema::hasTable('employee_payroll_runs')
                ? DB::table('employee_payroll_runs')->where('project_id', $projectId)->where('payroll_month', $month)->orderByDesc('run_number')->get()
                : collect(),
        ]);
    }

    private function previewRows(int $projectId,CarbonImmutable $start,CarbonImmutable $end,?int $employeeId=null):Collection
    {
        $policies=ProjectPayrollPolicy::versions($projectId);
        $leave=LeaveRequests::overlaps($projectId,$start->toDateString(),$end->toDateString());
        $taskEvidence=TaskFineEvidence::month($projectId,$start,$end,$policies);
        $knownProfiles=EmployeeProfile::where('project_id',$projectId)->whereIn('id',$taskEvidence->pluck('profile_id')->filter()->unique())->pluck('id')->map(fn($id)=>(int)$id)->all();
        $taskEvidence=$taskEvidence->map(fn($e)=>in_array($e['profile_id'],$knownProfiles,true)?$e:array_replace($e,['profile_id'=>null]));
        $profiles = EmployeeProfile::with(['user:id,name', 'department:id,name', 'designation:id,name', 'revisions'])
            ->where('project_id', $projectId)
            ->when($employeeId, fn ($query) => $query->whereKey($employeeId))
            ->orderBy('employee_code')->get();

        $rawPunches=Schema::hasTable('punches')?\App\Models\Punch::where('project_id',$projectId)
            ->whereBetween('punch_in',[$start->startOfDay()->toDateTimeString(),$end->endOfDay()->toDateTimeString()])
            ->orderBy('id')->get(['id','employee_profile_id','user_id','punch_in','punch_out']):collect();
        $rawByProfile=$rawPunches->whereNotNull('employee_profile_id')->groupBy('employee_profile_id');
        $rawByUser=$rawPunches->whereNull('employee_profile_id')->whereNotNull('user_id')->groupBy('user_id');
        $profileIds = $profiles->modelKeys();
        $attendance = $profileIds
            ? EmployeeAttendanceRecord::where('project_id', $projectId)->whereIn('employee_profile_id', $profileIds)
                ->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
                ->orderBy('work_date')->orderBy('id')->get()->groupBy('employee_profile_id')
            : collect();

        return $profiles->map(fn (EmployeeProfile $profile) => $this->previewEmployee(
            $profile, $attendance->get($profile->id, collect()), $start, $end, $policies, $leave, $taskEvidence,
            $rawByProfile->get($profile->id,collect())->concat($profile->user_id?$rawByUser->get($profile->user_id,collect()):collect())
        ));

    }

    private function project(Request $request):int
    {
        $actor=$request->user();$project=(int)getSelectedTown();
        abort_unless($actor && (int)$actor->status_id===1 && $actor->deleted_at===null
            && $project>0 && ($actor->hasRole('superadmin')||(int)$actor->project_id===$project)
            && DB::table('projects')->where('id',$project)->where('is_active',1)->exists(),403);
        return $project;
    }

    public function snapshot(Request $request)
    {
        abort_unless($request->user()->can('read payroll')&&$request->user()->can('create payroll'),403);
        abort_unless(Schema::hasTable('employee_payroll_runs')&&Schema::hasTable('employee_payroll_run_items')
            &&Schema::hasTable('employee_payroll_run_audits'),409,'Payroll snapshot migration is required.');
        abort_if($request->filled('employee_id'),422,'Select all employees to create a consolidated salary sheet.');
        $project=$this->project($request);
        $data=$request->validate(['month'=>'required|date_format:Y-m','replace_run_id'=>'nullable|integer|min:1',
            'expected_snapshot'=>'required_with:replace_run_id|nullable|string|size:64','reason'=>'required_with:replace_run_id|nullable|string|max:500']);
        $month=$data['month'];abort_if($month>=now()->format('Y-m'),422,'Only completed months can be prepared.');
        $actor=(int)$request->user()->id;
        $runId=DB::transaction(function()use($project,$data,$month,$actor){
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            $current=PayrollSheet::active($project,$month);
            $previous=null;
            if(!empty($data['replace_run_id'])){
                $previous=PayrollSheet::reviewable($project,(int)$data['replace_run_id'],$data['expected_snapshot']);
                abort_unless($previous->payroll_month===$month,422,'The selected sheet is not in this month.');
                PayrollSheet::verify($previous);
            }else{
                abort_if($current,409,'A salary sheet already exists. Open the latest version to review or rebuild.');
            }
            $start=CarbonImmutable::createFromFormat('!Y-m-d',$month.'-01');
            $rows=$this->previewRows($project,$start,$start->endOfMonth());
            return PayrollSheet::persist($project,$month,$rows,$actor,$previous?'rebuild':'manual',$previous,
                $previous?['reason'=>$data['reason']]:[]);
        },3);
        return redirect()->route(!empty($data['replace_run_id'])?'employee-payroll.run':'employee-payroll.preview',
            !empty($data['replace_run_id'])?['runId'=>$runId]:['month'=>$month])
            ->with('success','Salary sheet prepared for review. No accounting or payment has been posted.');
    }

    /** Schedule only a candidate; no payment or approval is ever executed. */
    public function prepareAutomatic(int $project,CarbonImmutable $monthStart):bool
    {
        if($monthStart->format('Y-m')!==CarbonImmutable::today()->subMonthNoOverflow()->format('Y-m'))return false;
        return DB::transaction(function()use($project,$monthStart){
            if(!DB::table('projects')->where('id',$project)->where('is_active',1)->whereNull('deleted_at')->lockForUpdate()->first())return false;
            $policies=ProjectPayrollPolicy::versions($project);
            $current=ProjectPayrollPolicy::effective($policies,now()->toDateString());
            $closed=ProjectPayrollPolicy::effective($policies,$monthStart->endOfMonth()->toDateString());
            if(!($current['auto_prepare']??false)||!($closed['auto_prepare']??false))return false;
            $actor=User::find($current['actor_id']);
            if(!ProjectPayrollPolicyController::canManage($actor,$project)||!$actor->can('create payroll'))return false;
            if(PayrollSheet::active($project,$monthStart->format('Y-m')))return false;
            $rows=$this->previewRows($project,$monthStart,$monthStart->endOfMonth());
            if($rows->isEmpty())return false;
            PayrollSheet::persist($project,$monthStart->format('Y-m'),$rows,(int)$actor->id,'automatic');
            return true;
        },3);
    }

    public function rework(Request $request,int $runId)
    {
        abort_unless($request->user()->can('read payroll')&&$request->user()->can('create payroll'),403);
        $project=$this->project($request);
        $rules=['employee_profile_id'=>'required|integer|min:1','expected_snapshot'=>'required|string|size:64','reason'=>'required|string|max:500'];
        foreach(PayrollSheet::DEDUCTIONS as $key=>$label)$rules[$key]=['required','regex:/^\d{1,12}(?:\.\d{1,2})?$/D'];
        $data=$request->validate($rules);
        $id=PayrollSheet::rework($project,$runId,(int)$data['employee_profile_id'],$data['expected_snapshot'],$data,$data['reason'],(int)$request->user()->id);
        return redirect()->route('employee-payroll.run',$id)->with('success','Deduction review saved as a new salary sheet version.');
    }

    public function approve(Request $request,int $runId)
    {
        $project=$this->project($request);
        $data=$request->validate(['expected_snapshot'=>'required|string|size:64']);
        try{
            $journal=PayrollSheet::approve($project,$runId,$data['expected_snapshot'],$request->user(),function(string $month)use($project){
                $start=CarbonImmutable::createFromFormat('!Y-m-d',$month.'-01');
                return $this->previewRows($project,$start,$start->endOfMonth());
            });
        }catch(\DomainException $e){
            throw \Illuminate\Validation\ValidationException::withMessages(['salary_sheet'=>$e->getMessage()]);
        }
        return redirect()->route('employee-payroll.run',$runId)->with('success','Salary sheet approved. Salary JV #'.$journal.' posted; no cash or bank payment created.');
    }

    public function showRun(Request $request, int $runId)
    {
        abort_unless($request->user()->can('read payroll'), 403);
        abort_unless(Schema::hasTable('employee_payroll_runs') && Schema::hasTable('employee_payroll_run_items'), 409,
            'Payroll snapshot migration is required.');
        $projectId = $this->project($request);

        $run = DB::table('employee_payroll_runs')->where('project_id', $projectId)->where('id', $runId)->first();
        abort_unless($run, 404);
        $items = DB::table('employee_payroll_run_items')->where('project_id', $projectId)->where('payroll_run_id', $runId)
            ->orderBy('employee_profile_id')->get()->map(function ($item) {
                $item->data = json_decode((string) $item->snapshot_data, true, 512, JSON_THROW_ON_ERROR);
                abort_unless(hash_equals((string) $item->source_hash, hash('sha256', (string) $item->snapshot_data)), 409,
                    'Payroll snapshot integrity check failed.');
                return $item;
            });
        $filters = $request->validate([
            'employee' => ['nullable', 'integer', 'min:1'],
            'department' => ['nullable', 'string', 'max:120'],
            'designation' => ['nullable', 'string', 'max:120'],
        ]);
        $departments = $items->map(fn ($item) => $item->data['department'] ?? '—')->unique()->sort()->values();
        $designations = $items->map(fn ($item) => $item->data['designation'] ?? '—')->unique()->sort()->values();
        $filtered = $items->filter(function ($item) use ($filters): bool {
            $data = $item->data;
            if (!empty($filters['employee']) && (int) $item->employee_profile_id !== (int) $filters['employee']) return false;
            if (!empty($filters['department']) && ($data['department'] ?? '—') !== $filters['department']) return false;
            if (!empty($filters['designation']) && ($data['designation'] ?? '—') !== $filters['designation']) return false;
            return true;
        })->values();

        $paymentLinks = Schema::hasTable('employee_payroll_payment_links')
            ? DB::table('employee_payroll_payment_links')->where('project_id', $projectId)
                ->where('payroll_run_id', $runId)->orderBy('id')->get()->groupBy('payroll_run_item_id')
            : collect();

        $reviewActors=User::withTrashed()->whereIn('id',$items->map(fn($item)=>$item->data['deduction_review']['actor_id']??null)->filter()->unique())->pluck('name','id');
        return view('admin.employees.payroll-run', [
            'title' => 'Payroll Run #'.$run->run_number, 'projectId' => $projectId, 'run' => $run,
            'items' => $filtered, 'employees' => $items->map(fn ($item) => [
                'id' => $item->employee_profile_id, 'name' => ($item->data['employee'] ?? '').' ('.($item->data['code'] ?? '').')',
            ])->values(), 'departments' => $departments, 'designations' => $designations,
            'filters' => $filters, 'paymentLinks' => $paymentLinks,'reviewActors'=>$reviewActors,
            'canRework' => $request->user()->can('create payroll') && $run->status==='pending_approval'
                && !(DB::table('employee_payroll_runs')->where('project_id',$projectId)->where('payroll_month',$run->payroll_month)->where('run_number','>',$run->run_number)->whereIn('status',['pending_approval','approved'])->exists()),
            'canApproveSheet' => $run->status==='pending_approval' && PayrollSheet::canApprove($request->user(),$projectId,$run)
                && $items->every(fn($item)=>($item->data['ready']??false)&&isset($item->data['base_calculation_hash'])),
            'journalId' => PayrollSalaryJournal::linkedId($projectId,$runId),
            'canLinkPayment' => $request->user()->can('approve payroll')
                && $run->status === 'approved' && Schema::hasTable('employee_payroll_payment_links'),
        ]);
    }

    public function linkPayment(Request $request, int $runId)
    {
        abort_unless($request->user()->can('approve payroll'), 403);
        $projectId = $this->project($request);
        $data = $request->validate([
            'payroll_run_item_id' => ['required', 'integer', 'min:1'],
            'customer_ledger_id' => ['required', 'integer', 'min:1'],
            'amount' => ['required', 'regex:/^\d{1,12}(?:\.\d{1,2})?$/D'],
        ]);
        app(\App\Services\Finance\EmployeePayrollPaymentLinker::class)->link(
            $projectId, $runId, (int) $data['payroll_run_item_id'],
            (int) $data['customer_ledger_id'], $data['amount'], $request->user()->id
        );
        app(\App\Services\Communication\NotificationRealtime::class)->erpChanged($projectId,'read payroll');
        return redirect()->route('employee-payroll.run', ['runId' => $runId])
            ->with('success', 'Posted CP payment linked to the approved payroll item.');
    }

    private function snapshotPayload(array $row): array
    {
        return $row;
    }

    private function previewEmployee(EmployeeProfile $profile, $records, CarbonImmutable $start, CarbonImmutable $end,Collection $policies,Collection $leave,Collection $taskEvidence,Collection $rawPunches): array
    {
        $revisions = $profile->revisions->sortBy('effective_from')->values();
        $revisionAt = static fn (CarbonImmutable $date) => $revisions->last(
            fn ($revision) => $revision->effective_from->toDateString() <= $date->toDateString()
        );
        $revision = $revisionAt($end);
        $flags = [];
        if (!$revision) {
            return $this->emptyRow($profile, ['No effective salary revision exists for this period.']);
        }
        if ($revision->salary_status !== 'active') $flags[] = 'Salary is on hold.';
        if ($profile->joining_date && $profile->joining_date->gt($end)) $flags[] = 'Employee joining date is after this payroll period.';

        $byDate = $records->keyBy(fn ($record) => $record->work_date->toDateString());
        $rawByDate=$rawPunches->groupBy(fn($punch)=>CarbonImmutable::parse($punch->punch_in)->toDateString());
        $counts = array_fill_keys(['present', 'absent', 'leave', 'half_day', 'short_leave', 'holiday', 'weekly_off', 'unreviewed', 'late'], 0);
        $lateFineByRevision = [];
        $fineCaps=[];$policyIds=[];$leaveIds=[];
        $absenceDeduction = 0;
        $leaveDeduction = 0;
        $halfDayDeduction = 0;
        $shortLeaveDeduction = 0;
        $earlyDepartureDeduction = 0;
        $overtimeAddition = 0;
        $join = $profile->joining_date?->toDateString();

        for ($day = $start; $day->lte($end); $day = $day->addDay()) {
            $date = $day->toDateString();
            if ($join && $date < $join) continue;
            $dayRevision = $revisionAt($day);
            if (!$dayRevision) { $flags[] = 'Employment terms are missing for part of this month.'; continue; }
            if ($dayRevision->salary_status !== 'active') $flags[] = 'Salary was on hold during this month.';
            if ($dayRevision->salary_status !== 'active') $flags[] = 'Salary was on hold during this month.';
            $policy=ProjectPayrollPolicy::effective($policies,$date);
            if($policy)$policyIds[$policy['id']]=$policy['id'];
            $approvedLeave=LeaveRequests::approvedOn($leave,(int)$profile->id,$date,'full_day');
            if($approvedLeave)$leaveIds[$approvedLeave->id]=(int)$approvedLeave->id;
            $pendingLeave=$leave->contains(fn($r)=>$r->status==='pending'&&(int)$r->new_values['profile_id']===(int)$profile->id&&$r->new_values['from']<=$date&&$r->new_values['to']>=$date);
            if($pendingLeave)$flags[]='A leave request is pending approval for this month.';
            $record = $byDate->get($date);
            if (!$record) {
                $offDays = array_map('intval', $dayRevision->weekly_off_days ?? []);
                if (!in_array($day->dayOfWeekIso - 1, $offDays, true)) $flags[] = 'Attendance snapshot is missing for a scheduled workday.';
                continue;
            }
            $events=$rawByDate->get($date,collect());
            if($events->isNotEmpty()){
                $ids=$events->pluck('id')->map(fn($id)=>(int)$id)->unique()->sort()->values()->all();
                $in=$events->pluck('punch_in')->filter()->map(fn($t)=>CarbonImmutable::parse($t))->min()?->toDateTimeString();
                $out=$events->pluck('punch_out')->filter()->map(fn($t)=>CarbonImmutable::parse($t))->max()?->toDateTimeString();
                if($ids!==collect($record->source_punch_ids??[])->map(fn($id)=>(int)$id)->unique()->sort()->values()->all()
                    ||$in!==$record->punch_in?->toDateTimeString()||$out!==$record->punch_out?->toDateTimeString()){
                    $flags[]='Machine punches changed after attendance review. Re-review the day with Refresh punches enabled.';
                }
            }
            $status = $record->status;
            if($policy && $status==='leave' && !$approvedLeave){
                $flags[]='Unapproved full-day leave must be reviewed as absence or approved leave.';
            }
            if($approvedLeave&&$status==='absent'&&!$record->punch_in){
                $flags[]='An approved leave day is still marked absent. Review the attendance day.';
            }
            if(in_array($status,['leave','absent'],true)&&($record->punch_in||$events->isNotEmpty()))$flags[]='A leave or absent day has a machine punch. Review the day.';
            if (!array_key_exists($status, $counts)) $status = 'unreviewed';
            $counts[$status]++;
            $configuredOffDays = array_map('intval', $dayRevision->weekly_off_days ?? []);
            $scheduledWeeklyOff = $status === 'weekly_off'
                && in_array($day->dayOfWeekIso - 1, $configuredOffDays, true);
            if ($status === 'unreviewed' || (!$record->reviewed_at && !$scheduledWeeklyOff)) $flags[] = 'Attendance includes unreviewed days.';
            if ($status === 'half_day') $halfDayDeduction += $this->cents($dayRevision->half_day_deduction);
            if ($status === 'short_leave') {
                if ($dayRevision->short_leave_method === 'fixed') {
                    $shortLeaveDeduction += $this->cents($dayRevision->short_leave_deduction);
                } elseif ($dayRevision->short_leave_method === null) {
                    $flags[] = 'Short-leave deduction rule is not configured.';
                }
            }
            $earlyMethod=$dayRevision->early_departure_method?:($policy['early']['method']??null);
            $earlyRate=$dayRevision->early_departure_method?$dayRevision->early_departure_deduction:($policy['early']['amount']??0);
            $hasEarlyPolicy=in_array($earlyMethod,['fixed','per_minute'],true)&&$this->cents($earlyRate)>0;
            $hasOvertimePolicy = $dayRevision->overtime_method && $this->cents($dayRevision->overtime_rate) > 0;
            if ($status === 'present' && ($hasEarlyPolicy || $hasOvertimePolicy)) {
                $shiftEnd = $dayRevision->duty_end ? $this->shiftEnd($date, $dayRevision) : null;
                if (!$record->punch_out || !$shiftEnd) {
                    if ($hasEarlyPolicy) $flags[] = 'Early-departure rule cannot be checked because shift end or punch-out is missing.';
                    if ($hasOvertimePolicy) $flags[] = 'Overtime rule cannot be checked because shift end or punch-out is missing.';
                } else {
                    $punchOut = CarbonImmutable::parse($record->punch_out);
                    $earlyMinutes = max(0, (int) $punchOut->diffInMinutes($shiftEnd, false));
                    if ($earlyMinutes > 0 && $hasEarlyPolicy) {
                        $rate = $this->cents($earlyRate);
                        $earlyDepartureDeduction += $earlyMethod === 'fixed' ? $rate : $rate * $earlyMinutes;
                    }
                    $overtimeMinutes = max(0, (int) $shiftEnd->diffInMinutes($punchOut, false));
                    if ($overtimeMinutes > 0 && $hasOvertimePolicy) {
                        $rate = $this->cents($dayRevision->overtime_rate);
                        if ($dayRevision->overtime_method === 'fixed') {
                            $overtimeAddition += $rate;
                        } elseif ($dayRevision->overtime_method === 'hourly') {
                            $overtimeAddition += (int) round($rate * $overtimeMinutes / 60);
                        } elseif ($dayRevision->overtime_method === 'multiplier') {
                            $scheduledDays = $this->scheduledDays($start, $start->endOfMonth(), $dayRevision->weekly_off_days ?? []);
                            $dailyHours = (float) ($dayRevision->daily_hours ?? 0);
                            if ($scheduledDays < 1 || $dailyHours <= 0) {
                                $flags[] = 'Overtime multiplier needs scheduled days and daily hours.';
                            } else {
                                $base = $this->cents($dayRevision->basic_salary);
                                $overtimeAddition += (int) round($base * $overtimeMinutes * $rate / ($scheduledDays * $dailyHours * 60 * 100));
                            }
                        }
                    }
                }
            }

            if($status==='absent'){
                $amount=$this->cents($dayRevision->absence_deduction);
                if($policy&&$amount===0){
                    if($policy['absence_method']==='fixed')$amount=$this->cents($policy['absence']['amount']);
                    elseif($policy['absence_method']==='daily_salary'){
                        $days=match($dayRevision->salary_proration_method){
                            'calendar_days'=>$start->endOfMonth()->day,
                            'scheduled_days'=>$this->scheduledDays($start,$start->endOfMonth(),$dayRevision->weekly_off_days??[]),
                            default=>0,
                        };
                        if($days<1)$flags[]='Select salary proration before calculating daily basic-salary absence deductions.';
                        else $amount=intdiv($this->cents($dayRevision->basic_salary)+intdiv($days,2),$days);
                    }
                }
                $absenceDeduction+=$amount;
            }
            if ($status === 'leave') $leaveDeduction += $this->cents($dayRevision->leave_deduction);
            $employeeLate=$dayRevision->late_fine_policy??[];
            $inheritsLate=empty($employeeLate['method']);
            $latePolicy=$inheritsLate?($policy['late']??['method'=>'none']):$employeeLate;
            $lateMethod = $latePolicy['method'] ?? 'none';
            if($status==='present'&&$lateMethod!=='none'&&(!$record->punch_in||!$dayRevision->duty_start))$flags[]='Late fine cannot be checked without shift start and punch-in.';
            if ($status === 'present' && $record->punch_in && $dayRevision->duty_start) {
                $shiftStart = CarbonImmutable::parse($date.' '.$dayRevision->duty_start)->addMinutes((int) $dayRevision->grace_minutes);
                $lateMinutes = max(0, (int) $shiftStart->diffInMinutes(CarbonImmutable::parse($record->punch_in), false));
                if ($lateMinutes > 0) {
                    $counts['late']++;
                    $fine = match ($lateMethod) {
                        'fixed' => $this->cents($latePolicy['amount'] ?? 0),
                        'per_minute' => $lateMinutes*$this->cents($latePolicy['amount']??0),
                        'range' => $this->rangeFine($latePolicy['ranges'] ?? [], $lateMinutes),
                        'percentage' => $this->percentageLateFine($latePolicy, $dayRevision, $start),
                        default => 0,
                    };
                    if ($lateMethod === 'percentage' && empty($latePolicy['base'])) $flags[] = 'Percentage late fine base is not configured.';
                    if ($lateMethod === 'percentage' && ($latePolicy['base'] ?? null) === 'daily_basic_salary'
                        && $this->scheduledDays($start, $start->endOfMonth(), $dayRevision->weekly_off_days ?? []) < 1) {
                        $flags[] = 'Percentage late fine cannot be calculated because the schedule has no workdays.';
                    }
                    $dailyCap = isset($latePolicy['daily_cap']) ? $this->cents($latePolicy['daily_cap']) : null;
                    if ($dailyCap !== null) $fine = min($fine, $dailyCap);
                    $fineKey=$inheritsLate?'project:'.($policy['id']??0):'employee:'.$dayRevision->id;
                    $fineCaps[$fineKey]=$latePolicy['monthly_cap']??null;
                    $lateFineByRevision[$fineKey]=($lateFineByRevision[$fineKey]??0)+$fine;
                }
            }
        }

        $attendanceDeductions = $absenceDeduction + $leaveDeduction + $halfDayDeduction + $shortLeaveDeduction;
        $lateFine = 0;
        foreach ($lateFineByRevision as $fineKey=>$fine) {
            $cap=$fineCaps[$fineKey];
            $lateFine += $cap === null || $cap === '' ? $fine : min($fine, $this->cents($cap));
        }

        $prorationByRevision = [];
        $fullMonthEnd = $start->endOfMonth();
        for ($day = $start; $day->lte($fullMonthEnd); $day = $day->addDay()) {
            if ($profile->joining_date && $day->lt($profile->joining_date)) continue;
            $dayRevision = $revisionAt($day);
            if (!$dayRevision) { $flags[] = 'Employment terms are missing for part of this month.'; continue; }
            $prorationByRevision[$dayRevision->id]['revision'] = $dayRevision;
            $prorationByRevision[$dayRevision->id]['calendar_days'] = ($prorationByRevision[$dayRevision->id]['calendar_days'] ?? 0) + 1;
            $offDays = array_map('intval', $dayRevision->weekly_off_days ?? []);
            if (!in_array($day->dayOfWeekIso - 1, $offDays, true)) {
                $prorationByRevision[$dayRevision->id]['scheduled_days'] = ($prorationByRevision[$dayRevision->id]['scheduled_days'] ?? 0) + 1;
            }
        }
        $proratedBasic = 0;
        $proratedAllowances = 0;
        $proratedOtherAdditions = 0;
        $proratedOtherDeductions = 0;
        $hasUnconfiguredProration = false;
        foreach ($prorationByRevision as $portion) {
            $portionRevision = $portion['revision'];
            $method = $portionRevision->salary_proration_method ?? 'manual_review';
            if ($method === 'calendar_days') {
                $numerator = $portion['calendar_days']; $denominator = $fullMonthEnd->day;
            } elseif ($method === 'scheduled_days') {
                $denominator = 0;
                $offDays = array_map('intval', $portionRevision->weekly_off_days ?? []);
                for ($calendarDay = $start; $calendarDay->lte($fullMonthEnd); $calendarDay = $calendarDay->addDay()) {
                    if (!in_array($calendarDay->dayOfWeekIso - 1, $offDays, true)) $denominator++;
                }
                if ($denominator < 1) {
                    $flags[] = 'Scheduled-day salary proration has no scheduled days in this month.';
                    $hasUnconfiguredProration = true;
                } else {
                    $numerator = $portion['scheduled_days'];
                }
            } else {
                $hasUnconfiguredProration = true;
            }
            if (isset($numerator, $denominator) && $denominator > 0) {
                $proratedBasic += (int) round($this->cents($portionRevision->basic_salary) * $numerator / $denominator);
                $proratedAllowances += (int) round($this->sumNamedAmounts($portionRevision->allowances ?? []) * $numerator / $denominator);
                $proratedOtherAdditions += (int) round($this->sumNamedAmounts(array_filter(
                    $portionRevision->other_adjustments ?? [], fn ($item) => ($item['type'] ?? '') === 'addition'
                )) * $numerator / $denominator);
                $proratedOtherDeductions += (int) round($this->sumNamedAmounts(array_filter(
                    $portionRevision->other_adjustments ?? [], fn ($item) => ($item['type'] ?? '') === 'deduction'
                )) * $numerator / $denominator);
            }
            unset($numerator, $denominator);
        }
        if ($hasUnconfiguredProration) {
            $flags[] = 'Salary proration must be configured for this month (Staff & Employees → Employment Terms → Salary Proration).';
            $proratedBasic = $this->cents($revision->basic_salary);
            $proratedAllowances = $this->sumNamedAmounts($revision->allowances ?? []);
            $proratedOtherAdditions = $this->sumNamedAmounts(array_filter(
                $revision->other_adjustments ?? [], fn ($item) => ($item['type'] ?? '') === 'addition'
            ));
            $proratedOtherDeductions = $this->sumNamedAmounts(array_filter(
                $revision->other_adjustments ?? [], fn ($item) => ($item['type'] ?? '') === 'deduction'
            ));
        }
        $basic = $proratedBasic;
        $allowances = $proratedAllowances;
        $otherAdditions = $proratedOtherAdditions;
        $gross = $basic + $allowances + $otherAdditions + $overtimeAddition;
        $otherDeductions = $proratedOtherDeductions;
        $employeeTaskFines=$taskEvidence->where('profile_id',(int)$profile->id)->values();
        $taskFine=(int)$employeeTaskFines->sum('amount_cents');
        if($taskEvidence->contains(fn($e)=>$e['profile_id']===null))$flags[]='A missed task deadline has no verified employee identity. Review the task assignment before approval.';
        $deductions = $attendanceDeductions + $lateFine + $otherDeductions + $taskFine;
        $net=$gross-$deductions-$earlyDepartureDeduction;
        if($net<0)$flags[]='Deductions exceed gross salary.';
        return [
            'employee_profile_id' => (int) $profile->id,
            'source_machine_punch_ids'=>$rawPunches->pluck('id')->map(fn($id)=>(int)$id)->sort()->values()->all(),
            'source_policy_ids'=>array_values($policyIds),'source_leave_request_ids'=>array_values($leaveIds),
            'source_task_fines'=>$employeeTaskFines->all(),'task_fine'=>$taskFine,
            'source_attendance_hashes'=>$records->map(fn($r)=>hash('sha256',json_encode([
                $r->id,$r->status,$r->punch_in?->toDateTimeString(),$r->punch_out?->toDateTimeString(),$r->reviewed_by,$r->reviewed_at?->toDateTimeString()
            ],JSON_THROW_ON_ERROR)))->values()->all(),
            'source_attendance_ids' => $records->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'source_revision_ids' => $revisions->filter(fn ($item) => $item->effective_from->toDateString() <= $end->toDateString())->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'employee' => $profile->displayName(),
            'code' => $profile->employee_code, 'department' => $profile->department?->name ?? '—',
            'designation' => $profile->designation?->name ?? '—', 'basic' => $basic,
            'allowances' => $allowances, 'other_additions' => $otherAdditions, 'attendance_deductions' => $attendanceDeductions,
            'late_fine' => $lateFine, 'early_departure_deduction' => $earlyDepartureDeduction,
            'overtime_addition' => $overtimeAddition, 'other_deductions' => $otherDeductions,
            'gross' => $gross, 'net' => $net,
            'counts' => $counts, 'flags' => array_values(array_unique($flags)), 'ready' => !$flags && $revision->salary_status === 'active',
        ];
    }

    private function rangeFine(array $ranges, int $minutes): int
    {
        foreach ($ranges as $range) {
            if ($minutes >= (int) ($range['from_minutes'] ?? PHP_INT_MAX)
                && (!isset($range['to_minutes']) || $range['to_minutes'] === '' || $minutes <= (int) $range['to_minutes'])) {
                return $this->cents($range['amount'] ?? 0);
            }
        }
        return 0;
    }

    private function percentageLateFine(array $policy, $revision, CarbonImmutable $monthStart): int
    {
        if (($policy['base'] ?? null) !== 'daily_basic_salary') return 0;
        $scheduledDays = $this->scheduledDays($monthStart, $monthStart->endOfMonth(), $revision->weekly_off_days ?? []);
        if ($scheduledDays < 1) return 0;
        $dailyBasicCents = $this->cents($revision->basic_salary) / $scheduledDays;
        $percentageCents = $this->cents($policy['amount'] ?? 0);
        return (int) round($dailyBasicCents * $percentageCents / 10000);
    }

    private function scheduledDays(CarbonImmutable $start, CarbonImmutable $end, array $weeklyOffDays): int
    {
        $offDays = array_map('intval', $weeklyOffDays);
        $count = 0;
        for ($date = $start; $date->lte($end); $date = $date->addDay()) {
            if (!in_array($date->dayOfWeekIso - 1, $offDays, true)) $count++;
        }
        return $count;
    }

    private function shiftEnd(string $date, $revision): CarbonImmutable
    {
        $end = CarbonImmutable::parse($date.' '.$revision->duty_end);
        if ($revision->duty_start && $revision->duty_end <= $revision->duty_start) $end = $end->addDay();
        return $end;
    }

    private function sumNamedAmounts(array $items): int
    {
        return array_reduce($items, fn (int $sum, $item) => $sum + $this->cents(is_array($item) ? ($item['amount'] ?? 0) : 0), 0);
    }

    private function sumRows($rows): array
    {
        $sum = ['gross' => 0, 'net' => 0, 'ready' => 0, 'review' => 0];
        foreach ($rows as $row) {
            $sum['gross'] += $row['gross']; $sum['net'] += $row['net'];
            $row['ready'] ? $sum['ready']++ : $sum['review']++;
        }
        return $sum;
    }

    private function emptyRow(EmployeeProfile $profile, array $flags): array
    {
        return ['employee_profile_id' => (int) $profile->id, 'source_attendance_ids' => [], 'source_revision_ids' => [],
            'employee' => $profile->displayName(), 'code' => $profile->employee_code,
            'department' => $profile->department?->name ?? '—', 'designation' => $profile->designation?->name ?? '—',
            'basic' => 0, 'allowances' => 0, 'other_additions' => 0, 'attendance_deductions' => 0, 'late_fine' => 0,
            'early_departure_deduction' => 0, 'task_fine'=>0, 'overtime_addition' => 0,
            'other_deductions' => 0, 'gross' => 0, 'net' => 0, 'counts' => [], 'flags' => $flags, 'ready' => false];
    }

    private function cents(mixed $value): int
    {
        $text = (string) ($value ?? '0');
        if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $text)) return 0;
        [$whole, $fraction] = array_pad(explode('.', $text, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    private function money(int $cents): string
    {
        $absolute = abs($cents);
        return ($cents < 0 ? '-' : '').intdiv($absolute, 100).'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
    }

    private function safeCsvText(mixed $value): string
    {
        $text = (string) $value;
        return preg_match('/^[\x00-\x20]*[=+\-@]/', $text) ? "'".$text : $text;
    }
}
