<?php

namespace App\Http\Controllers\Api\V1\Mobile;

use App\Http\Controllers\Api\V1\Mobile\Concerns\ResolvesMobileProjectAccess;
use App\Models\Lead;
use App\Support\Crm\LeadCatalog;
use App\Models\User;
use App\Models\Work;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Models\Permission;
use App\Support\Mobile\EmployeeScope;
use Illuminate\Validation\ValidationException;

class MobileCrmController extends BaseMobileController
{
    use ResolvesMobileProjectAccess;

    public function summary(Request $request)
    {
        $this->authorizePermission($request->user(), 'read lead');

        $validated = $request->validate([
            'project_id' => ['nullable', 'integer'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', 'after_or_equal:date_from'],
        ]);

        $user = $request->user();
        $selectedProjectId = $this->resolveRequiredProjectId($request, $user);
        $employee = $this->crmEmployeeFilter($request,$user,$selectedProjectId);
        $query = $this->filterEmployeeLeads($this->scopedLeadsQuery($user, $selectedProjectId),$employee);
        $query = $this->applyCreatedAtDateRange($query, $validated['date_from'] ?? null, $validated['date_to'] ?? null);
        $today = now()->toDateString();
        $open = (clone $query)->where('is_active',1)->whereIn('follow_status',\App\Services\Crm\FollowUpStatus::OPEN);

        $data = [
            'total_leads' => (clone $query)->count(),
            'active_leads' => (clone $query)->where('is_active', 1)->count(),
            'today_followups' => (clone $open)->whereDate('follow_up', $today)->count(),
            'overdue_followups' => (clone $open)->where('follow_up', '<', now())->count(),
            'completed_or_future_followups' => (clone $query)->where(fn($q)=>$q->whereNotIn('follow_status',\App\Services\Crm\FollowUpStatus::OPEN)->orWhere('follow_up','>',now()))->count(),
        ];

        return $this->successResponse('CRM summary loaded.', $data, [
            'selected_project_id' => $selectedProjectId,
            'employee_id' => $employee,
        ])->header('Cache-Control','private, no-store');
    }

    public function index(Request $request)
    {
        $this->authorizePermission($request->user(), 'read lead');

        $validated = $request->validate([
            'project_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string'],
            'status' => ['nullable'],
            'follow_up_scope' => ['nullable', Rule::in(['due_today', 'overdue'])],
            'follow_up_from' => ['nullable', 'date'],
            'follow_up_to' => ['nullable', 'date', 'after_or_equal:follow_up_from'],
            'assigned_user_id' => ['nullable', 'integer', 'min:1'],
            'employee_id' => ['nullable','integer','min:1'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'sort_by' => ['nullable', Rule::in(['follow_up', 'created_at', 'first_name', 'last_name'])],
            'sort_order' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $user = $request->user();
        $selectedProjectId = $this->resolveRequiredProjectId($request, $user);
        $employee = $this->crmEmployeeFilter($request,$user,$selectedProjectId);
        $perPage = (int) ($validated['per_page'] ?? 20);
        $sortBy = $validated['sort_by'] ?? 'follow_up';
        $sortOrder = $validated['sort_order'] ?? 'asc';

        $query = $this->filterEmployeeLeads($this->scopedLeadsQuery($user, $selectedProjectId),$employee)
            ->with([
                'project:id,project',
                'users'=>fn($q)=>$q->where('users.project_id',$selectedProjectId)->select('users.id','users.name'),
            ]);

        if (!empty($validated['search'])) {
            $search = trim($validated['search']);
            $query->where(function ($builder) use ($search) {
                $builder->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('phone_number', 'like', "%{$search}%")
                    ->orWhere('mobile_number', 'like', "%{$search}%")
                    ->orWhere('nic_number', 'like', "%{$search}%");
            });
        }

        if (array_key_exists('status', $validated) && $validated['status'] !== null && $validated['status'] !== '') {
            $status = $validated['status'];

            if (is_numeric($status)) {
                $query->where('is_active', (int) $status);
            } elseif ($status === 'active') {
                $query->where('is_active', 1);
            } elseif ($status === 'inactive') {
                $query->where('is_active', 0);
            }
        }

        if (!empty($validated['follow_up_scope'])) {
            // Match summary/dashboard counters before pagination. In particular,
            // due_today includes earlier scheduled follow-ups on today's date.
            $query->where('is_active', 1)
                ->whereIn('follow_status', \App\Services\Crm\FollowUpStatus::OPEN)
                ->whereNotNull('follow_up');
            if ($validated['follow_up_scope'] === 'due_today') {
                $query->whereDate('follow_up', now()->toDateString());
            } else {
                $query->where('follow_up', '<', now());
            }
        }

        if (!empty($validated['follow_up_from'])) {
            $query->whereDate('follow_up', '>=', $validated['follow_up_from']);
        }

        if (!empty($validated['follow_up_to'])) {
            $query->whereDate('follow_up', '<=', $validated['follow_up_to']);
        }

        $leads = $query
            ->orderBy($sortBy, $sortOrder)
            ->paginate($perPage);

        return $this->successResponse(
            'Leads loaded.',
            collect($leads->items())->map(fn (Lead $lead) => $this->transformLeadListItem($lead))->all(),
            [
                'current_page' => $leads->currentPage(),
                'per_page' => $leads->perPage(),
                'last_page' => $leads->lastPage(),
                'total' => $leads->total(),
                'selected_project_id' => $selectedProjectId,
                'employee_id' => $employee,
            ]
        )->header('Cache-Control','private, no-store');
    }

    public function catalog(Request $request, LeadCatalog $catalog)
    {
        $this->authorizePermission($request->user(),'read lead');
        return $this->successResponse('CRM options loaded.', $catalog->all());
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $this->authorizePermission($user, 'create lead');
        abort_unless(\Illuminate\Support\Facades\Schema::hasColumns('leads',LeadCatalog::FIELDS),503,'CRM profile database upgrade is incomplete.');

        $validated = $request->validate([
            'intake_key'=>['nullable','uuid'],
            'project_id' => ['required', 'integer'],
            'first_name' => ['required', 'string', 'max:25'],
            'last_name' => ['required', 'string', 'max:25'],
            'phone_number' => ['required', 'string', 'max:25'],
            'mobile_number' => ['nullable', 'digits:11'],
            'nic_number' => ['nullable', 'string', 'max:30'],
            'follow_up' => ['nullable', 'date'],
            'remarks' => ['nullable', 'string'],
            'gender' => ['nullable'],
            'area_id' => ['nullable', 'integer'],
            'type' => ['nullable', 'integer'],
            'business' => ['nullable', 'string', 'max:255'],
            'designation' => ['nullable', 'string', 'max:255'],
            'zone_id' => ['nullable', 'integer'],
            'home_address' => ['nullable', 'string'],
            'office_address' => ['nullable', 'string'],
            'assigned_user_id' => ['nullable', 'integer', 'exists:users,id'],
        ] + app(LeadCatalog::class)->rules(true));

        $projectId = $this->resolveRequiredProjectId($request, $user);
        $assignedUserId = null;

        if (!empty($validated['assigned_user_id'])) {
            $this->authorizeLeadAssignment($user);
            $assignedUserId = $this->resolveAssignableUserId((int) $validated['assigned_user_id'], $projectId);
        }

        $result=app(\App\Support\Crm\IntakeWorkflow::class)->execute($validated,$user,$projectId,function () use ($validated,$user,$projectId,$assignedUserId) {
            $lead = Lead::create([
                'project_id' => $projectId,
                'first_name' => $validated['first_name'],
                'last_name' => $validated['last_name'],
                'phone_number' => $validated['phone_number'],
                'mobile_number' => $validated['mobile_number'] ?? null,
                'nic_number' => $validated['nic_number'] ?? null,
                'follow_up' => !empty($validated['follow_up']) ? Carbon::parse($validated['follow_up'])->setTimezone('Asia/Karachi')->format('Y-m-d H:i:s') : now('Asia/Karachi')->endOfDay()->format('Y-m-d H:i:s'),
                'follow_status' => 6,
                'gender' => $validated['gender'] ?? null,
                'area_id' => $validated['area_id'] ?? null,
                'type' => $validated['type'] ?? null,
                'business' => $validated['business'] ?? null,
                'designation' => $validated['designation'] ?? null,
                'zone_id' => $validated['zone_id'] ?? null,
                'home_address' => $validated['home_address'] ?? null,
                'office_address' => $validated['office_address'] ?? null,
                'is_active' => 1,
                'create_by' => $user->id,
            ] + \Illuminate\Support\Arr::only($validated,LeadCatalog::FIELDS));

            $lead->users()->sync([$assignedUserId ?: $user->id]);
            \App\Support\Crm\PrimaryLeadOwner::establish($lead,$user,(int)($assignedUserId?:$user->id),false);
            app(\App\Services\Communication\LeadApprovalNotifications::class)->created($lead,$user,false);

            if (!empty($validated['remarks'])) {
                Work::create([
                    'lead_id' => $lead->id,
                    'comment' => $validated['remarks'],
                    'user_id' => $user->id,
                    'follow_up' => $lead->follow_up,
                    'type' => 1,
                ]);
            }

            return $lead;
        });
        if ($result['outcome']==='review') return response()->json(['message'=>'Identity review queued.','errors'=>$result['errors'],'review_id'=>$result['review_id']],422);
        return $this->successResponse($result['outcome']==='repeat'?'Repeat inquiry recorded on the existing lead.':'Lead created successfully.',[
            'id'=>$result['id'],'outcome'=>$result['outcome'],
        ]);
    }

    public function show(Request $request, Lead $lead)
    {
        $this->authorizePermission($request->user(), 'read lead');

        $lead = $this->resolveAccessibleLead($request->user(), $lead->id);

        return $this->successResponse('Lead detail loaded.', $this->transformLeadDetail($lead))->header('Cache-Control','private, no-store');
    }

    public function update(Request $request, Lead $lead)
    {
        $user = $request->user();
        $this->authorizePermission($user, 'update lead');
        abort_unless(\Illuminate\Support\Facades\Schema::hasColumns('leads',LeadCatalog::FIELDS),503,'CRM profile database upgrade is incomplete.');

        $lead = $this->resolveAccessibleLead($user, $lead->id);

        $validated = $request->validate([
            'first_name' => ['sometimes', 'string', 'max:25'],
            'last_name' => ['sometimes', 'string', 'max:25'],
            'phone_number' => ['sometimes', 'string', 'max:25', Rule::unique('leads', 'phone_number')->ignore($lead->id)],
            'mobile_number' => ['nullable', 'digits:11', Rule::unique('leads', 'mobile_number')->ignore($lead->id)],
            'nic_number' => ['nullable', 'string', 'max:30'],
            'follow_up' => ['nullable', 'date'],
            'gender' => ['nullable'],
            'area_id' => ['nullable', 'integer'],
            'type' => ['nullable', 'integer'],
            'business' => ['nullable', 'string', 'max:255'],
            'designation' => ['nullable', 'string', 'max:255'],
            'zone_id' => ['nullable', 'integer'],
            'home_address' => ['nullable', 'string'],
            'office_address' => ['nullable', 'string'],
            'remarks' => ['nullable', 'string'],
        ] + app(LeadCatalog::class)->rules(false,$lead));

        $changes = [];
        foreach ($validated as $field => $value) {
            if ($field === 'remarks') {
                continue;
            }

            $changes[$field] = $value;
        }

        DB::transaction(function () use ($lead, $changes, $validated, $user) {
            app(\App\Support\Crm\IntakeWorkflow::class)->lock();
            $lead = $this->scopedLeadsQuery($user, (int)$lead->project_id)->lockForUpdate()->findOrFail($lead->id);
            \App\Support\Crm\LeadRecordAccess::require($user,$lead,'update');
            app(\App\Support\Crm\IntakeWorkflow::class)->validateIdentityEdit($lead,$changes);
            app(LeadCatalog::class)->validateChanges(\Illuminate\Support\Arr::only($changes,LeadCatalog::FIELDS),$lead);
            if (!empty($changes)) {
                $lead->fill($changes);
                $lead->save();
            }

            if (!empty($validated['remarks'])) {
                Work::create([
                    'lead_id' => $lead->id,
                    'comment' => $validated['remarks'],
                    'user_id' => $user->id,
                    'follow_up' => $lead->follow_up,
                    'type' => 1,
                ]);
            }
        });

        $this->refreshLead($lead);
        return $this->successResponse('Lead updated successfully.', [
            'id' => $lead->id,
        ]);
    }

    public function followUp(Request $request, Lead $lead)
    {
        $user = $request->user();
        $this->authorizePermission($user, 'update lead');

        $lead = $this->resolveAccessibleLead($user, $lead->id);

        $validated = $request->validate([
            'follow_up_date' => ['required', 'date', 'after:now'],
            'status' => ['nullable', 'integer', Rule::in(\App\Services\Crm\FollowUpStatus::VALUES)],
            'remarks' => ['nullable', 'string'],
        ]);

        DB::transaction(function () use ($lead, $validated, $user) {
            $lead = $this->scopedLeadsQuery($user, (int)$lead->project_id)->lockForUpdate()->findOrFail($lead->id);
            \App\Support\Crm\LeadRecordAccess::require($user,$lead,'follow_up');
            abort_unless((int)$lead->is_active===1,404);
            $previous=$lead->follow_status;
            $lead->follow_up = Carbon::parse($validated['follow_up_date']);

            if (isset($validated['status']) && is_numeric($validated['status'])) {
                $lead->follow_status = (int) $validated['status'];
            }

            $lead->save();

            $comment = $this->buildFollowUpComment($validated['remarks'] ?? null, $validated['status'] ?? null);
            if (isset($validated['status']) && (string)$previous!==(string)$lead->follow_status) {
                Work::create(['lead_id'=>$lead->id,'user_id'=>$user->id,'type'=>1,
                    'comment'=>\App\Services\Crm\FollowUpStatus::transition($previous,(int)$lead->follow_status)]);
            }

            if ($comment !== null) {
                Work::create([
                    'lead_id' => $lead->id,
                    'comment' => $comment,
                    'call_status' => isset($validated['status']) ? (int) $validated['status'] : null,
                    'user_id' => $user->id,
                    'follow_up' => $lead->follow_up,
                    'type' => 1,
                ]);
            }
        });

        $lead->refresh();
        $this->refreshLead($lead);
        return $this->successResponse('Follow-up updated successfully.', [
            'id' => $lead->id,
            'follow_up' => $this->formatDateTime($lead->follow_up),
        ]);
    }

    public function pipeline(Request $request, Lead $lead)
    {
        $user=$request->user();$lead=$this->resolveAccessibleLead($user,$lead->id);
        $service=app(\App\Support\Crm\SalesPipeline::class);
        $lead=$service->scope($user,(int)$lead->project_id)->findOrFail($lead->id);
        return $this->successResponse('Pipeline loaded.',['lead'=>$service->snapshot($lead),'stages'=>$service->stages()]);
    }

    public function pipelineTransition(Request $request, Lead $lead)
    {
        $user=$request->user();$lead=$this->resolveAccessibleLead($user,$lead->id);
        return $this->successResponse('Pipeline request recorded.',app(\App\Support\Crm\SalesPipeline::class)->transition($user,(int)$lead->project_id,$lead->id,$request->all()));
    }

    public function pipelineDecision(Request $request, Lead $lead,int $pending)
    {
        $user=$request->user();$lead=$this->resolveAccessibleLead($user,$lead->id);
        return $this->successResponse('Pipeline decision recorded.',app(\App\Support\Crm\SalesPipeline::class)->decide($user,(int)$lead->project_id,$lead->id,$pending,$request->validate(['decision'=>'required|in:approve,reject'])['decision']));
    }

    public function activity(Request $request, Lead $lead)
    {
        $user=$request->user();
        $this->authorizePermission($user,'create calllog');
        $this->authorizePermission($user,'read lead');
        $lead=$this->resolveAccessibleLead($user,$lead->id);
        $work=app(\App\Support\Crm\StructuredActivity::class)->record($request,$user,fn()=>
            $this->scopedLeadsQuery($user,(int)$lead->project_id)->where('is_active',1)
                ->lockForUpdate()->findOrFail($lead->id));
        $this->refreshLead($lead);
        return $this->successResponse('Activity saved successfully.',['id'=>$work->id]);
    }

    public function activityAttachment(Request $request,Lead $lead,int $work)
    {
        $this->authorizePermission($request->user(),'read lead');
        $lead=$this->resolveAccessibleLead($request->user(),$lead->id);
        abort_unless((int)$lead->is_active===1,404);
        return app(\App\Support\Crm\StructuredActivity::class)->download($lead->comments()->findOrFail($work));
    }

    public function history(Request $request, Lead $lead)
    {
        $this->authorizePermission($request->user(), 'read lead');

        $lead = $this->resolveAccessibleLead($request->user(), $lead->id);

        return $this->successResponse(
            'Lead history loaded.',
            $lead->comments->map(fn (Work $work) => $this->transformHistoryItem($work))->values()->all()
        )->header('Cache-Control','private, no-store');
    }

    public function requestAccess(Request $request,Lead $lead)
    {
        $actor=$request->user();
        $this->authorizePermission($actor,'lead search');
        $project=$this->resolveRequiredProjectId($request,$actor);
        $pending=app(\App\Support\Crm\LeadAccessRequest::class)->submit($actor,$project,(int)$lead->id,$request->all());
        return $this->successResponse('Access request recorded.',['id'=>$pending->id,'status'=>$pending->status]);
    }

    public function shareAccess(Request $request,Lead $lead)
    {
        $actor=$request->user();$this->authorizePermission($actor,'read lead');
        $lead=$this->resolveAccessibleLead($actor,$lead->id);
        return $this->successResponse('Lead access updated.',\App\Support\Crm\LeadRecordAccess::change($actor,(int)$lead->project_id,$lead->id,$request->all()));
    }

    public function assign(Request $request, Lead $lead)
    {
        $user = $request->user();
        $this->authorizeLeadAssignment($user);

        $lead = $this->resolveAccessibleLead($user, $lead->id);

        $validated = $request->validate([
            'assigned_user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $assignedUserId = $this->resolveAssignableUserId((int) $validated['assigned_user_id'], (int) $lead->project_id);

        DB::transaction(function () use ($user, $lead, $assignedUserId) {
            $locked = $this->scopedLeadsQuery($user, (int)$lead->project_id)->lockForUpdate()->findOrFail($lead->id);
            \App\Support\Crm\LeadRecordAccess::require($user,$locked,'share');
            $this->resolveAssignableUserId($assignedUserId, (int) $locked->project_id);
            \App\Support\Crm\PrimaryLeadOwner::preserve($locked,[$assignedUserId]);
            $locked->users()->syncWithoutDetaching([$assignedUserId]);
            if($locked->primary_owner_id===null)\App\Support\Crm\PrimaryLeadOwner::establish($locked,$user,$assignedUserId);
        });
        $lead->load(['users:id,name', 'project:id,project']);
        $this->refreshLead($lead);

        return $this->successResponse('Lead assigned successfully.', [
            'id' => $lead->id,
            'assigned_user' => $this->transformAssignedUser($lead),
        ]);
    }

    private function refreshLead(Lead $lead): void
    {
        app(\App\Services\Communication\NotificationRealtime::class)->leadChanged((int)$lead->project_id,
            $lead->users()->pluck('users.id')->map(fn($id)=>(int)$id)->all());
    }

    protected function authorizePermission(User $user, string $permission): void
    {
        if ((int) $user->status_id !== 1 || $user->deleted_at !== null || !$user->can($permission)) {
            throw new AuthorizationException('You do not have permission to perform this action.');
        }
    }

    protected function authorizeLeadAssignment(User $user): void
    {
        if ((int) $user->status_id !== 1 || $user->deleted_at !== null) {
            throw new AuthorizationException('You do not have permission to perform this action.');
        }
        if (Permission::where('name', 'assign lead')->exists()) {
            $this->authorizePermission($user, 'assign lead');

            return;
        }

        // TODO: Replace this fallback with a dedicated assign permission if/when it is added.
        if (!$user->can('update lead') || !$user->hasAnyRole(['admin', 'superadmin'])) {
            throw new AuthorizationException('You do not have permission to perform this action.');
        }
    }

    private function crmEmployeeFilter(Request $request, User $actor, int $project): ?int
    {
        $data=$request->validate(['employee_id'=>'nullable|integer|min:1','assigned_user_id'=>'nullable|integer|min:1']);
        $employee=$data['employee_id']??$data['assigned_user_id']??null;
        if ($employee===null) return null;
        if (isset($data['employee_id'],$data['assigned_user_id']) && (int)$data['employee_id']!==(int)$data['assigned_user_id']) {
            throw ValidationException::withMessages(['employee_id'=>'Choose only one employee.']);
        }
        abort_unless(EmployeeScope::canSupervise($actor,'crm'),403,'Employee supervision is not permitted.');
        return EmployeeScope::validateMember($project,(int)$employee);
    }

    private function filterEmployeeLeads($query, ?int $employee)
    {
        // Actor visibility stays intact: this is an additional assignee
        // filter, never another employee's authority or a delegated login.
        return $query->when($employee!==null,fn($q)=>$q->whereHas('users',fn($users)=>$users->where('users.id',$employee)));
    }

    protected function resolveRequiredProjectId(Request $request, User $user): int
    {
        $projectId = $this->resolveSelectedProjectId($request, $user);

        if ($projectId === null) {
            $request->validate([
                'project_id' => ['required'],
            ]);
        }

        if (!\App\Services\Communication\LeadApprovalNotifications::projectAccess($user, (int) $projectId)) {
            throw new AuthorizationException('You do not have permission to perform this action.');
        }
        return (int) $projectId;
    }

    protected function scopedLeadsQuery(User $user, ?int $selectedProjectId = null)
    {
        $query = Lead::query();
        $allowedIds = $this->allowedProjects($user)->pluck('id')->filter(fn ($id) =>
            \App\Services\Communication\LeadApprovalNotifications::projectAccess($user, (int) $id))->all();
        $query->whereIn('project_id', $allowedIds);
        if ($selectedProjectId !== null) {
            $query->where('project_id', $selectedProjectId);
        }

        if (!$user->hasRole('superadmin')) {
            $query->crmAccessible((int)$user->id);
        }

        return $query;
    }

    protected function resolveAccessibleLead(User $user, int $leadId): Lead
    {
        $request=request();
        $request->validate(['project_id'=>'nullable|integer|min:1']);
        $project=$this->resolveRequiredProjectId($request,$user);
        $employee=$request->isMethod('GET')?$this->crmEmployeeFilter($request,$user,$project):null;
        return $this->filterEmployeeLeads($this->scopedLeadsQuery($user,$project),$employee)
            ->with([
                'project:id,project',
                'users'=>fn($q)=>$q->where('users.project_id',$project)->select('users.id','users.name'),
                'comments' => function ($builder) {
                    $builder->latest()->with('user:id,name');
                },
            ])
            ->findOrFail($leadId);
    }

    protected function resolveAssignableUserId(int $userId, int $projectId): int
    {
        $assignedUser = User::find($userId);

        if (!$assignedUser) {
            throw new AuthorizationException('You do not have permission to perform this action.');
        }

        if ((int) $assignedUser->status_id !== 1 || $assignedUser->deleted_at !== null) {
            throw new AuthorizationException('You do not have permission to perform this action.');
        }

        if ((int) $assignedUser->project_id !== $projectId || !$assignedUser->can('read lead')
            || !$assignedUser->can('create lead')
            || !\App\Services\Communication\LeadApprovalNotifications::projectAccess($assignedUser,$projectId)) {
            throw new AuthorizationException('Select an eligible active employee in this project.');
        }

        return $assignedUser->id;
    }

    protected function applyCreatedAtDateRange($query, ?string $dateFrom, ?string $dateTo)
    {
        if ($dateFrom !== null) {
            $query->whereDate('created_at', '>=', $dateFrom);
        }

        if ($dateTo !== null) {
            $query->whereDate('created_at', '<=', $dateTo);
        }

        return $query;
    }

    protected function transformLeadListItem(Lead $lead): array
    {
        return [
            'id' => $lead->id,
            'project' => [
                'id' => $lead->project_id,
                'name' => $lead->project->project ?? null,
            ],
            'first_name' => $lead->first_name,
            'last_name' => $lead->last_name,
            'phone_number' => $lead->phone_number,
            'mobile_number' => $lead->mobile_number,
            'follow_up' => $this->formatDateTime($lead->follow_up),
            'follow_status' => $lead->follow_status,
            'follow_status_label' => \App\Services\Crm\FollowUpStatus::name($lead->follow_status),
            'follow_up_status' => $this->leadFollowUpStatus($lead),
            'crm_priority' => $lead->crm_priority,
            'status' => (int) $lead->is_active === 1 ? 'active' : 'inactive',
            'assigned_user' => $this->transformAssignedUser($lead),
            'assigned_users' => $lead->users->map(fn($employee)=>['id'=>(int)$employee->id,'name'=>$employee->name])->values()->all(),
            'created_at' => optional($lead->created_at)->toDateTimeString(),
        ];
    }

    protected function transformLeadDetail(Lead $lead): array
    {
        return [
            'id' => $lead->id,
            'project' => [
                'id' => $lead->project_id,
                'name' => $lead->project->project ?? null,
            ],
            'first_name' => $lead->first_name,
            'last_name' => $lead->last_name,
            'phone_number' => $lead->phone_number,
            'mobile_number' => $lead->mobile_number,
            'nic_number_masked' => $this->maskNicNumber($lead->nic_number),
            'crm_business_type'=>$lead->crm_business_type, 'crm_source'=>$lead->crm_source,
            'crm_category'=>$lead->crm_category, 'email'=>$lead->email,
            'whatsapp_number'=>$lead->whatsapp_number, 'registration_number'=>$lead->registration_number,
            'city'=>$lead->city, 'customer_notes'=>$lead->customer_notes,
            'crm_product'=>$lead->crm_product,'crm_campaign'=>$lead->crm_campaign,
            'crm_expected_value'=>$lead->crm_expected_value===null?null:(string)$lead->crm_expected_value,
            'created_by'=>$lead->create_by,
            'primary_owner'=>\App\Support\Crm\PrimaryLeadOwner::describe($lead),
            'capabilities'=>\App\Support\Crm\LeadRecordAccess::capabilities(auth()->user(),$lead),
            'follow_up' => $this->formatDateTime($lead->follow_up),
            'follow_status' => $lead->follow_status,
            'follow_status_label' => \App\Services\Crm\FollowUpStatus::name($lead->follow_status),
            'follow_up_status' => $this->leadFollowUpStatus($lead),
            'crm_priority' => $lead->crm_priority,
            'status' => (int) $lead->is_active === 1 ? 'active' : 'inactive',
            'remarks' => optional($lead->comments->first())->comment,
            'assigned_user' => $this->transformAssignedUser($lead),
            'assigned_users' => $lead->users->map(fn($employee)=>['id'=>(int)$employee->id,'name'=>$employee->name])->values()->all(),
            'created_at' => optional($lead->created_at)->toDateTimeString(),
            'updated_at' => optional($lead->updated_at)->toDateTimeString(),
        ];
    }

    protected function leadFollowUpStatus(Lead $lead): string
    {
        if ((int) $lead->is_active !== 1) {
            return 'Inactive';
        }

        return \App\Services\Crm\FollowUpStatus::label((int)$lead->follow_status,
            $lead->follow_up ? Carbon::parse($lead->follow_up, 'Asia/Karachi') : null);
    }

    protected function transformHistoryItem(Work $work): array
    {
        return [
            'id' => $work->id,
            'comment' => \App\Services\Crm\FollowUpStatus::timelineLabel($work->comment,$work->user?->name,$work->user_id ? (int)$work->user_id : null),
            'call_duration' => $work->call_duration,
            'call_status' => $work->call_status,
            'activity_type'=>$work->activity_type,'purpose'=>$work->purpose,'response'=>$work->response,
            'activity_at'=>$work->activity_at,'next_action'=>$work->next_action,
            'has_attachment'=>(bool)$work->activity_attachment,
            'follow_up' => $this->formatDateTime($work->follow_up),
            'user' => $work->user ? [
                'id' => $work->user->id,
                'name' => $work->user->name,
            ] : null,
            'created_at' => optional($work->created_at)->toDateTimeString(),
        ];
    }

    protected function transformAssignedUser(Lead $lead): ?array
    {
        $assignedUser = $lead->users->first();

        if (!$assignedUser) {
            return null;
        }

        return [
            'id' => $assignedUser->id,
            'name' => $assignedUser->name,
        ];
    }

    protected function maskNicNumber(?string $nicNumber): ?string
    {
        if (empty($nicNumber)) {
            return null;
        }

        $visible = substr($nicNumber, -4);
        $maskedLength = max(strlen($nicNumber) - 4, 5);

        return str_repeat('*', $maskedLength) . $visible;
    }

    protected function buildFollowUpComment(?string $remarks, $status): ?string
    {
        $parts = [];

        if ($status !== null && $status !== '') {
            $parts[] = 'Status: ' . (string) $status;
        }

        if ($remarks !== null && trim($remarks) !== '') {
            $parts[] = trim($remarks);
        }

        return empty($parts) ? null : implode(' | ', $parts);
    }

    protected function formatDateTime($value): ?string
    {
        if (empty($value)) {
            return null;
        }

        if ($value instanceof Carbon) {
            return $value->toDateTimeString();
        }

        return Carbon::parse($value)->toDateTimeString();
    }
}
