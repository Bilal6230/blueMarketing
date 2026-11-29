<?php

namespace App\Http\Controllers;

use App\Models\EmployeeDefinition;
use App\Models\EmployeeEmploymentRevision;
use App\Models\EmployeeProfile;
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
            'latest_salary' => $person->revisions->first()?->basic_salary,
        ])->values();
        return view('admin.employees.staff-directory', [
            'title' => 'Staff & Employees', 'rows' => $rows, 'definitions' => $definitions,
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
        // Standalone staff records must never attach to an ERP login account.
        abort_if($request->filled('user_id'), 422, 'ERP login accounts are managed separately.');
        $codeUnique = Rule::unique('employee_profiles','employee_code')->where('project_id',$projectId);
        if ($existing) $codeUnique->ignore($existing->id);
        $data = $request->validate([
            'employee_code' => ['required','string','max:40',$codeUnique],
            'name' => ['required','string','max:160'],
            'phone' => ['nullable','string','max:40'],
            'email' => ['nullable','email','max:190'],
            'cnic' => ['nullable','regex:/^\\d{5}-?\\d{7}-?\\d$/'],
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
            'reason' => [$existing?'required':'nullable','string','max:500'],
        ]);
        $data['employee_code'] = strtoupper(trim($data['employee_code']));
        $data['name'] = trim($data['name']);
        if ($existing && $existing->user_id && $data['name'] !== $existing->displayName()) {
            throw ValidationException::withMessages(['name' =>
                'This record belongs to an ERP login user. Change its name in User Management.']);
        }

        DB::transaction(function () use ($existing,$projectId,$data,$request): void {
            $person = $existing
                ? EmployeeProfile::where('project_id',$projectId)->lockForUpdate()->findOrFail($existing->id)
                : new EmployeeProfile(['project_id'=>$projectId]);
            $old = $person->exists ? $person->only(array_keys($data)) : null;
            $person->fill(collect($data)->except('reason')->all());
            $person->save();
            DB::table('employee_profile_audits')->insert([
                'project_id'=>$projectId, 'employee_profile_id'=>$person->id,
                'old_values'=>$old ? json_encode($old, JSON_THROW_ON_ERROR) : null,
                'new_values'=>json_encode($person->only(array_keys(collect($data)->except('reason')->all())),JSON_THROW_ON_ERROR),
                'reason'=>$data['reason'] ?? 'Standalone staff registered',
                'actor_id'=>$request->user()->id, 'created_at'=>now(),
            ]);
        });
        return response()->json(['success'=>true,'message'=>$existing?'Employee updated.':'Staff employee created without ERP login.']);
    }
}
