<?php

namespace App\Http\Controllers;

use App\Models\EmployeeDefinition;
use App\Models\EmployeeEmploymentRevision;
use App\Models\EmployeeProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class StaffDirectoryController extends Controller
{
    private function projectId(): int
    {
        $project = (int) getSelectedTown();
        abort_if($project < 1, 409, 'Select a project first.');
        if (!auth()->user()->hasRole('superadmin')) {
            abort_unless((int) auth()->user()->project_id === $project, 403);
        }
        return $project;
    }

    private function availableUsers(int $projectId)
    {
        if (!auth()->user()->can('create employee') && !auth()->user()->can('update employee')) return collect();
        return User::query()->where('project_id',$projectId)->where('status_id',1)
            ->whereNull('deleted_at')->whereNotIn('id',DB::table('employee_profiles')
                ->whereNotNull('user_id')->select('user_id'))
            ->orderBy('name')->get(['id','name'])
            ->filter(fn(User $user)=>trim((string)$user->name)!=='' && mb_strlen($user->name)<=160)->values();
    }

    public function index()
    {
        $projectId = $this->projectId();
        $employees = EmployeeProfile::query()->with(['user:id,name', 'department:id,name', 'designation:id,name','revisions'])
            ->where('project_id', $projectId)->orderBy('employee_code')->get();
        $definitions = EmployeeDefinition::query()->where('project_id', $projectId)
            ->where('is_active', 1)->orderBy('name')->get()->groupBy('kind');
        $rows = $employees->map(fn (EmployeeProfile $person) => [
            'id' => $person->id,
            'employee_code' => $person->employee_code,
            'name' => $person->displayName(),
            'phone' => $person->phone,
            'email' => $person->email,
            'cnic' => $person->cnic,
            'address' => $person->address,
            'emergency_contact' => $person->emergency_contact,
            'joining_date' => $person->joining_date?->format('Y-m-d'),
            'department_definition_id' => $person->department_definition_id,
            'designation_definition_id' => $person->designation_definition_id,
            'employee_category_definition_id' => $person->employee_category_definition_id,
            'department' => $person->department?->name,
            'designation' => $person->designation?->name,
            'is_active' => (bool) $person->is_active,
            'is_erp_user' => $person->user_id !== null,
            'user_id' => $person->user_id,
            'login_name' => $person->user?->name,
            'latest_salary' => $person->revisions->first()?->basic_salary,
            'latest_revision' => $person->revisions->first()?->only([
                'effective_from','basic_salary','payment_method','salary_status','salary_proration_method',
                'duty_start','duty_end','break_minutes','daily_hours','working_days_per_week','weekly_off_days',
                'grace_minutes','absence_deduction','leave_deduction','half_day_after_minutes','half_day_deduction',
                'short_leave_minutes','short_leave_method','short_leave_deduction',
                'late_fine_policy','early_departure_method','early_departure_deduction','overtime_method','overtime_rate',
            ]),
        ])->values();
        if (request()->expectsJson() && request()->boolean('directory_rows')) {
            return response()->json(['projectId'=>$projectId,'rows' => $rows, 'availableUsers' => $this->availableUsers($projectId)])
                ->header('Cache-Control','private, no-store');
        }
        return view('admin.employees.staff-directory', [
            'title' => 'Staff & Employees', 'projectId'=>$projectId, 'rows' => $rows, 'definitions' => $definitions,
            'availableUsers' => $this->availableUsers($projectId),
            'canWrite' => auth()->user()->can('create employee') || auth()->user()->can('update employee'),
        ]);
    }

    public function save(Request $request)
    {
        $projectId = $this->projectId();
        $id = $request->input('employee_id');
        $existing = $id ? EmployeeProfile::where('project_id',$projectId)->findOrFail($id) : null;
        if ($existing) abort_unless($request->user()->can('update employee'), 403);
        else abort_unless($request->user()->can('create employee'), 403);
        // New manual employees require a login; existing imported staff can be edited or linked later.
        // A stale open editor may still submit the old employee_code field.
        // Never trust it: immutable codes are allocated only by the server.
        $request->request->remove('employee_code');
        // Native time controls display AM/PM in some locales; global UI
        // plugins can also submit a formatted AM/PM value. Normalize only
        // valid 12-hour / 24-hour clock times before validation or storage.
        foreach (['duty_start', 'duty_end'] as $field) {
            $time = $request->input($field);
            if (!is_string($time) || trim($time) === '') continue;
            $time = trim($time);
            if (preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])(?::[0-5][0-9])?$/', $time, $matches)) {
                $request->merge([$field => $matches[1].':'.$matches[2]]);
            } elseif (preg_match('/^(0?[1-9]|1[0-2]):([0-5][0-9])(?::[0-5][0-9])?[[:space:]]*(AM|PM)$/i', $time, $matches)) {
                $hour = (int) $matches[1] % 12;
                if (strtoupper($matches[3]) === 'PM') $hour += 12;
                $request->merge([$field => sprintf('%02d:%s', $hour, $matches[2])]);
            }
        }
        $cnicUnique = Rule::unique('employee_profiles','cnic')->where('project_id',$projectId);
        if ($existing) $cnicUnique->ignore($existing->id);
        $data = $request->validate([
            'employee_code' => ['prohibited'],
            'user_id' => [$existing ? 'nullable' : 'required','integer','min:1'],
            'name' => ['nullable','string','max:160'],
            'phone' => ['nullable','string','max:40'],
            'email' => ['nullable','email','max:190'],
            'cnic' => ['nullable','regex:/^[0-9]{5}-?[0-9]{7}-?[0-9]$/',$cnicUnique],
            'address' => ['nullable','string','max:1500'],
            'emergency_contact' => ['nullable','string','max:40'],
            'joining_date' => ['nullable','date'],
            'department_definition_id' => ['nullable','integer',Rule::exists('employee_definitions','id')
                ->where(fn ($q) => $q->where('project_id',$projectId)->where('kind','department')->where('is_active',1))],
            'designation_definition_id' => ['nullable','integer',Rule::exists('employee_definitions','id')
                ->where(fn ($q) => $q->where('project_id',$projectId)->where('kind','designation')->where('is_active',1))],
            'employee_category_definition_id' => ['nullable','integer',Rule::exists('employee_definitions','id')
                ->where(fn ($q) => $q->where('project_id',$projectId)->where('kind','category')->where('is_active',1))],
            'is_active' => ['required','boolean'],
            'save_employment_terms' => ['sometimes','boolean'],
            'effective_from' => ['required_if:save_employment_terms,1','nullable','date'],
            'basic_salary' => ['nullable','numeric','min:0','max:9999999999.99'],
            'payment_method' => ['nullable','string','max:40'],
            'salary_status' => ['nullable',Rule::in(['active','hold'])],
            'duty_start' => ['nullable','regex:/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/'],
            'duty_end' => ['nullable','regex:/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/','different:duty_start'],
            'break_minutes' => ['nullable','integer','between:0,1440'],
            'daily_hours' => ['nullable','numeric','gt:0','max:24'],
            'working_days_per_week' => ['nullable','integer','between:1,7'],
            'weekly_off_days' => ['nullable','array'],
            'weekly_off_days.*' => ['integer','distinct','between:0,6'],
            'salary_proration_method' => ['nullable',Rule::in(['manual_review','calendar_days','scheduled_days'])],
            'grace_minutes' => ['nullable','integer','between:0,1440'],
            'absence_deduction' => ['nullable','numeric','min:0'],
            'leave_deduction' => ['nullable','numeric','min:0'],
            'half_day_after_minutes' => ['nullable','integer','between:0,1440'],
            'half_day_deduction' => ['nullable','numeric','min:0'],
            'short_leave_minutes' => ['nullable','integer','between:0,1440'],
            'short_leave_method' => ['nullable',Rule::in(['none','fixed'])],
            'short_leave_deduction' => ['nullable','numeric','min:0'],
            'late_fine_mode'=>['nullable',Rule::in(['keep','inherit','none','fixed','per_minute'])],
            'late_fine_amount'=>['nullable','required_if:late_fine_mode,fixed,per_minute','regex:/^\d{1,8}(?:\.\d{1,2})?$/D'],
            'early_departure_method' => ['nullable',Rule::in(['none','fixed','per_minute'])],
            'early_departure_deduction' => ['nullable','numeric','min:0'],
            'overtime_method' => ['nullable',Rule::in(['fixed','hourly','multiplier'])],
            'overtime_rate' => ['nullable','numeric','min:0'],

            'reason' => ['nullable','string','max:500'],
        ]);
        $data['name'] = trim((string)($data['name'] ?? ''));

        $profileFields = [
            'user_id','name','phone','email','cnic','address','emergency_contact',
            'joining_date','department_definition_id','designation_definition_id',
            'employee_category_definition_id','is_active',
        ];
        if (!empty($data['save_employment_terms']) && !empty($data['joining_date'])
            && $data['effective_from'] < $data['joining_date']) {
            throw ValidationException::withMessages([
                'effective_from'=>'Employment terms cannot start before joining date.',
            ]);
        }
        DB::transaction(function () use ($existing,$projectId,$data,$request,$profileFields): void {
            // Serialize code allocation within one project, including concurrent staff and machine imports.
            DB::table('projects')->where('id',$projectId)->lockForUpdate()->firstOrFail();
            $person = $existing
                ? EmployeeProfile::where('project_id',$projectId)->lockForUpdate()->findOrFail($existing->id)
                : new EmployeeProfile(['project_id'=>$projectId]);
            if (!$person->exists) {
                $person->employee_code = \App\Support\Employees\ProjectEmployeeCode::nextStaff($projectId);
            }
            $old = $person->exists ? $person->only($profileFields) : null;
            $data = $this->resolveLogin($person, $projectId, $data);
            $person->fill(collect($data)->only($profileFields)->all());
            $person->save();
            DB::table('employee_profile_audits')->insert([
                'project_id'=>$projectId, 'employee_profile_id'=>$person->id,
                'old_values'=>$old ? json_encode($old, JSON_THROW_ON_ERROR) : null,
                'new_values'=>json_encode($person->only(array_merge($profileFields,['employee_code'])),JSON_THROW_ON_ERROR),
                'reason'=>trim((string)($data['reason'] ?? '')) ?: ($existing ? 'Employee details updated' : 'Login-linked employee registered'),
                'actor_id'=>$request->user()->id, 'created_at'=>now(),
            ]);
            if (!empty($data['save_employment_terms'])) {
                $date = $data['effective_from'];
                if (EmployeeEmploymentRevision::where('employee_profile_id',$person->id)
                    ->whereDate('effective_from',$date)->exists()) {
                    throw ValidationException::withMessages([
                        'effective_from'=>'An employment revision already exists for this date. Select a new effective date.',
                    ]);
                }
                $previous = $person->revisions()->first();
                $latePolicy=$previous?->late_fine_policy??[];
                $lateMode=$data['late_fine_mode']??'keep';
                if($lateMode==='inherit')$latePolicy=[];
                elseif($lateMode==='none')$latePolicy=['method'=>'none'];
                elseif(in_array($lateMode,['fixed','per_minute'],true)){
                    $amount=$data['late_fine_amount']??'0';
                    if((float)$amount<=0)throw ValidationException::withMessages(['late_fine_amount'=>'Enter a positive late fine or select No fine.']);
                    $latePolicy=['method'=>$lateMode,'amount'=>(string)$amount];
                }
                EmployeeEmploymentRevision::create([
                    'project_id'=>$projectId,
                    'employee_profile_id'=>$person->id,
                    'effective_from'=>$date,
                    'basic_salary'=>$data['basic_salary'] ?? 0,
                    'payment_method'=>$data['payment_method'] ?? 'cash',
                    'salary_status'=>$data['salary_status'] ?? 'active',
                    'salary_proration_method'=>$data['salary_proration_method'] ?? 'manual_review',
                    // Preserve configured advanced policies not exposed by the simplified
                    // editor; do not reset historical fine rules/allowances on revision.
                    'allowances'=>$previous?->allowances ?? [],
                    'late_fine_policy'=>$latePolicy,
                    'other_adjustments'=>$previous?->other_adjustments ?? [],
                    'duty_start'=>$data['duty_start'] ?? null,
                    'duty_end'=>$data['duty_end'] ?? null,
                    'break_minutes'=>$data['break_minutes'] ?? 0,
                    'daily_hours'=>$data['daily_hours'] ?? null,
                    'working_days_per_week'=>$data['working_days_per_week'] ?? null,
                    'weekly_off_days'=>$data['weekly_off_days'] ?? [],
                    'grace_minutes'=>$data['grace_minutes'] ?? 0,
                    'absence_deduction'=>$data['absence_deduction'] ?? 0,
                    'leave_deduction'=>$data['leave_deduction'] ?? 0,
                    'half_day_after_minutes'=>$data['half_day_after_minutes'] ?? null,
                    'half_day_deduction'=>$data['half_day_deduction'] ?? 0,
                    'short_leave_minutes'=>$data['short_leave_minutes'] ?? null,
                    'short_leave_method'=>$data['short_leave_method'] ?? null,
                    'short_leave_deduction'=>$data['short_leave_deduction'] ?? 0,
                    'early_departure_method'=>$data['early_departure_method'] ?? null,
                    'early_departure_deduction'=>$data['early_departure_deduction'] ?? 0,
                    'overtime_method'=>$data['overtime_method'] ?? null,
                    'overtime_rate'=>$data['overtime_rate'] ?? 0,
                    'reason'=>trim((string)($data['reason'] ?? '')) ?: ($existing ? 'Employment terms updated' : 'Initial staff employment terms; payroll requires review'),
                    'changed_by'=>$request->user()->id,
                ]);
            }
        });
        return response()->json(['success'=>true,'message'=>$existing?'Employee updated.':'Employee created and linked to login.']);
    }

    /** Called under the existing project lock; never reassign an established identity. */
    private function resolveLogin(EmployeeProfile $person, int $projectId, array $data): array
    {
        $requested = isset($data['user_id']) ? (int)$data['user_id'] : null;
        if ($person->user_id !== null) {
            if ($requested !== null && $requested !== (int)$person->user_id) {
                throw ValidationException::withMessages(['user_id'=>'An existing login link cannot be changed.']);
            }
            $data['user_id'] = $person->user_id;
            $data['name'] = $person->name ?: $person->displayName();
            return $data;
        }
        if ($requested === null) {
            if (!$person->exists) throw ValidationException::withMessages(['user_id'=>'Select a login user.']);
            if ($data['name'] === '') throw ValidationException::withMessages(['name'=>'Enter the employee name.']);
            return $data;
        }
        $user = User::query()->whereKey($requested)->where('project_id',$projectId)
            ->where('status_id',1)->whereNull('deleted_at')->lockForUpdate()->first();
        if (!$user || trim((string)$user->name) === '' || mb_strlen($user->name) > 160
            || EmployeeProfile::query()->where('user_id',$requested)->exists()) {
            throw ValidationException::withMessages(['user_id'=>'Select an active, unlinked login user from this project.']);
        }
        $data['user_id'] = $user->id;
        $data['name'] = $user->name;
        return $data;
    }

}
