<?php

namespace App\Http\Controllers;

use App\Models\Lead;
use App\Support\Crm\LeadCatalog;
use App\Models\User;
use App\Models\Work;
use Illuminate\Http\Request;
use App\Models\PendingUpdate;
use App\Services\Communication\LeadApprovalNotifications;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Models\Role;
use App\Models\Permission;
use RealRashid\SweetAlert\Facades\Alert;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use App\Repository\Lead\LeadRepository as lead_repo;

class LeadController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index(Request $request)
    {
        $actor = $request->user();
        $projectId = (int) getSelectedTown();
        abort_unless($actor && $projectId > 0 && $actor->can('read lead'), 403);
        abort_unless($actor->hasRole('superadmin') || (int) $actor->project_id === $projectId, 403);
        abort_unless(\App\Models\Project::query()->whereKey($projectId)->where('is_active', 1)->exists(), 403);

        $input = $request->validate([
            'filter' => 'nullable|in:all,schedule,today',
            'lead_rows' => 'nullable|boolean',
            'lead_choices' => 'nullable|integer|in:1,4,5',
            'lead_choice_search' => 'nullable|string|max:120',
            'lead_choice_page' => 'nullable|integer|min:1|max:100000',
            'lead_export' => 'nullable|boolean',
            'lead_page' => 'nullable|integer|min:1|max:2147483647',
            'lead_length' => 'nullable|integer|in:10,25,50,100,500',
            'lead_sort' => 'nullable|integer|min:0|max:7',
            'lead_dir' => 'nullable|in:asc,desc',
            'lead_filters' => 'nullable|json|max:4000',
            'lead_dates' => 'nullable|json|max:500',
        ]);
        $scope = $input['filter'] ?? 'all';
        $filters = json_decode($input['lead_filters'] ?? '{}', true);
        $dates = json_decode($input['lead_dates'] ?? '{}', true);
        $validated = Validator::make(['filters' => $filters, 'dates' => $dates], [
            'filters' => 'array',
            'filters.0' => 'nullable|string|max:120',
            'filters.1' => 'array:exclude,values',
            'filters.1.exclude' => 'required_with:filters.1|boolean',
            'filters.1.values' => 'present_with:filters.1|array|max:60',
            'filters.1.values.*' => 'string|max:200',
            'filters.2' => 'nullable|string|max:120',
            'filters.3' => 'array|max:9',
            'filters.3.*' => 'string|in:Invalid Number,Invalide Number,Interested,Schedule Later,Not Interested,Sale Done,New Lead,Town Visit,Outside Meeting,Outside Metting,Unknown',
            'filters.4' => 'array:exclude,values',
            'filters.4.exclude' => 'required_with:filters.4|boolean',
            'filters.4.values' => 'present_with:filters.4|array|max:60',
            'filters.4.values.*' => 'string|max:200',
            'filters.5' => 'array:exclude,values',
            'filters.5.exclude' => 'required_with:filters.5|boolean',
            'filters.5.values' => 'present_with:filters.5|array|max:60',
            'filters.5.values.*' => 'string|max:200',
            'filters.6' => 'nullable|string|max:120',
            'dates' => 'array',
            'dates.7' => 'array',
            'dates.7.from' => 'nullable|date_format:Y-m-d',
            'dates.7.to' => 'nullable|date_format:Y-m-d',
        ])->validate();
        $filters = $validated['filters'] ?? [];
        $dates = $validated['dates'][7] ?? [];

        $query = lead_repo::getLeadsListQuery($actor->id, $scope)
            ->where('leads.project_id', $projectId);
        $statuses = [1 => 'Invalid Number', 2 => 'Interested', 3 => 'Schedule Later',
            4 => 'Not Interested', 5 => 'Sale Done', 6 => 'New Lead',
            7 => 'Town Visit', 8 => 'Outside Meeting'];
        $nameExpression = DB::connection()->getDriverName() === 'sqlite'
            ? "TRIM(COALESCE(leads.first_name, '') || ' ' || COALESCE(leads.last_name, ''))"
            : "TRIM(CONCAT(COALESCE(leads.first_name, ''), ' ', COALESCE(leads.last_name, '')))";
        $statusExpression = "CASE leads.follow_status WHEN 1 THEN 'Invalid Number' WHEN 2 THEN 'Interested' WHEN 3 THEN 'Schedule Later' WHEN 4 THEN 'Not Interested' WHEN 5 THEN 'Sale Done' WHEN 6 THEN 'New Lead' WHEN 7 THEN 'Town Visit' WHEN 8 THEN 'Outside Meeting' ELSE 'Unknown' END";
        $pattern = static fn ($value) => '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($value)) . '%';

        // Checkbox option queries use the same authorized base scope as listing and export.
        // Fetch only distinct labels, never full lead rows or unrelated user data.
        $choiceColumn = $input['lead_choices'] ?? null;
        if ($choiceColumn !== null) {
            $choiceColumn = (int) $choiceColumn;
            $search = trim($input['lead_choice_search'] ?? '');
            $choicePage = (int) ($input['lead_choice_page'] ?? 1);
            $choiceLimit = 100;
            if ($choiceColumn === 1) {
                $options = (clone $query)->selectRaw($nameExpression . ' AS label')->distinct();
                if ($search !== '') {
                    $options->whereRaw($nameExpression . " LIKE ? ESCAPE '!'", [$pattern($search)]);
                }
                $labels = $options->orderBy('label')->offset(($choicePage - 1) * $choiceLimit)
                    ->limit($choiceLimit + 1)->pluck('label');
            } elseif ($choiceColumn === 4) {
                $labels = \App\Models\Project::query()->whereKey($projectId)
                    ->when($search !== '', fn ($q) => $q->whereRaw("project LIKE ? ESCAPE '!'", [$pattern($search)]))
                    ->pluck('project');
            } else {
                $options = User::query()->whereHas('Leads', fn ($q) => $q->whereIn('leads.id', (clone $query)->select('leads.id')))
                    ->select('name')->distinct();
                if ($search !== '') {
                    $options->whereRaw("users.name LIKE ? ESCAPE '!'", [$pattern($search)]);
                }
                $labels = $options->orderBy('name')->offset(($choicePage - 1) * $choiceLimit)
                    ->limit($choiceLimit + 1)->pluck('name');
            }
            $more = $labels->count() > $choiceLimit;
            $labels = $labels->take($choiceLimit)->map(fn ($label) => (string) $label)->values();
            if ($choiceColumn === 5 && $choicePage === 1 && ($search === '' || stripos('Unassigned', $search) !== false)
                && (clone $query)->whereDoesntHave('users')->exists()) {
                $labels->prepend('Unassigned');
            }
            return response()->json(['values' => $labels, 'more' => $more])
                ->header('Cache-Control', 'private, no-store');
        }

        foreach ([0 => 'CAST(leads.id AS CHAR)', 2 => 'leads.phone_number', 6 => 'leads.business'] as $column => $expression) {
            if (isset($filters[$column]) && trim($filters[$column]) !== '') {
                $query->whereRaw($expression . " LIKE ? ESCAPE '!'", [$pattern($filters[$column])]);
            }
        }
        if (array_key_exists(3, $filters)) {
            $selected = array_map(fn($label)=>match($label){'Invalide Number'=>'Invalid Number','Outside Metting'=>'Outside Meeting',default=>$label},$filters[3]);
            $ids = array_keys(array_intersect($statuses, $selected));
            $query->where(function ($q) use ($ids, $selected, $statuses) {
                $q->whereIn('leads.follow_status', $ids);
                if (in_array('Unknown', $selected, true)) {
                    $q->orWhereNull('leads.follow_status')
                        ->orWhereNotIn('leads.follow_status', array_keys($statuses));
                }
            });
        }
        foreach ([1, 4, 5] as $column) {
            if (!isset($filters[$column])) continue;
            $selection = $filters[$column];
            $values = $selection['values'] ?? [];
            $exclude = (bool) ($selection['exclude'] ?? false);
            if (!$values) {
                if (!$exclude) $query->whereRaw('1 = 0');
                continue;
            }
            if ($column === 1) {
                $query->{$exclude ? 'whereNotIn' : 'whereIn'}(DB::raw($nameExpression), $values);
            } elseif ($column === 4) {
                $query->{$exclude ? 'whereDoesntHave' : 'whereHas'}('project', fn ($q) => $q->whereIn('projects.project', $values));
            } else {
                $match = function ($q) use ($values) {
                    $q->whereHas('users', fn ($u) => $u->whereIn('users.name', $values));
                    if (in_array('Unassigned', $values, true)) $q->orWhereDoesntHave('users');
                };
                $query->{$exclude ? 'whereNot' : 'where'}($match);
            }
        }
        if (!empty($dates['from'])) {
            $query->where('leads.follow_up', '>=', $dates['from'] . ' 00:00:00');
        }
        if (!empty($dates['to'])) {
            $query->where('leads.follow_up', '<=', $dates['to'] . ' 23:59:59');
        }

        $total = (clone $query)->count();
        $export = $request->boolean('lead_export') && $request->boolean('lead_rows');
        $length = (int) ($input['lead_length'] ?? 25);
        if (!$export && $length > 100) {
            $length = 100;
        }
        $page = max(1, min((int) ($input['lead_page'] ?? 1), (int) max(1, ceil($total / $length))));
        $direction = $input['lead_dir'] ?? 'asc';
        $sort = (int) ($input['lead_sort'] ?? 0);
        if ($sort === 1) {
            $query->orderByRaw($nameExpression . ' ' . $direction);
        } elseif ($sort === 3) {
            $query->orderByRaw($statusExpression . ' ' . $direction);
        } elseif ($sort === 5) {
            $query->withMin('users', 'name')->orderBy('users_min_name', $direction);
        } elseif (in_array($sort, [2, 6, 7], true)) {
            $query->orderBy([2 => 'leads.phone_number', 6 => 'leads.business', 7 => 'leads.follow_up'][$sort], $direction);
        }
        // The selected project is constant; ID is also the deterministic tie breaker.
        $data = $query->orderBy('leads.id', $direction)
            ->with(['project:id,project', 'users:id,name'])
            ->forPage($page, $length)->get();

        // Resolve pending state only for authorized rows in this page, in one query.
        $pendingDiscontinue=\Illuminate\Support\Facades\Schema::hasTable('pending_updates')
            ? PendingUpdate::where('table_name',\App\Support\Crm\LeadDiscontinue::TYPE)
                ->where('status','pending')->where('new_values->project_id',$projectId)
                ->whereIn('record_id',$data->pluck('id'))->pluck('id','record_id') : collect();
        $data->each(fn($lead)=>$lead->setAttribute('pending_discontinue_id',$pendingDiscontinue->get($lead->id)));

        $slaRows=\Illuminate\Support\Facades\Schema::hasTable('pending_updates')
            ? PendingUpdate::where('table_name',\App\Support\Crm\LeadSla::TYPE)->where('new_values->project_id',$projectId)
                ->whereIn('record_id',$data->pluck('id'))->orderByDesc('id')->get()->unique('record_id')->keyBy('record_id') : collect();
        $data->each(function($lead)use($slaRows){
            $row=$slaRows->get($lead->id);$v=$row?->new_values;
            if($v && (int)$v['owner_id']===(int)$lead->primary_owner_id){
                $state=$v['state'];
                if($row->status==='pending' && now()->timestamp>=(int)$v['due_at'])$state='breached';
                $lead->setAttribute('sla_state',$state);
                $lead->setAttribute('sla_due',\Carbon\Carbon::createFromTimestamp((int)$v['due_at'],$v['policy']['timezone'])->format('Y-m-d H:i T'));
            }
        });

        if ($request->boolean('lead_rows')) {
            return response()->json([
                'html' => view('admin.crm.lead_rows', compact('data'))->render(),
                'total' => $total, 'page' => $page, 'length' => $length,
            ])->header('Cache-Control', 'private, no-store');
        }

        return view('admin.crm.lead', [
            'crmCatalog' => app(LeadCatalog::class)->all(),
            'title' => 'Lead SetUp', 'data' => $data, 'total' => $total,
            'page' => $page, 'length' => $length,
            'role' => Role::get(), 'users' => User::query()->where('status_id',1)->where('project_id',$projectId)->orderBy('name')->get(),
            'eligibleAssignees' => User::query()->where('status_id',1)->where('project_id',$projectId)->orderBy('name')->get()
                ->filter(fn($employee)=>$this->mayReceiveLead($employee,$projectId)),
            'power' => $actor->roles[0]->name,
        ]);
    }

    public function requestEditBtn(Request $request)
    {
        $request->validate(['record_id'=>'required|integer|min:1']);
        if($request->hasAny(['request_type','reason','request_key'])){
            $project=$this->authorizedProject($request,'lead search');
            $pending=app(\App\Support\Crm\LeadAccessRequest::class)->submit($request->user(),$project,(int)$request->record_id,$request->all());
            return response()->json(['status'=>'success','message'=>'Access request recorded.','request_id'=>$pending->id,'request_status'=>$pending->status]);
        }

        $project=(int)getSelectedTown();
        abort_unless($request->user() && LeadApprovalNotifications::projectAccess($request->user(),$project)
            && $request->user()->can('lead search'),403);

        return DB::transaction(function() use ($request,$project) {
            $lead=Lead::query()->whereKey($request->record_id)->where('project_id',$project)
                ->where('is_active',1)->lockForUpdate()->firstOrFail();
            $existing=PendingUpdate::where('table_name','leads')->where('record_id',$lead->id)
                ->where('status','pending')->first();
            if ($existing) return response()->json([
                'status'=>'exists','message'=>'An edit request is already pending for this record.',
            ]);
            $pending=PendingUpdate::create([
                'table_name'=>'leads','record_id'=>$lead->id,'submitted_by'=>$request->user()->id,
                'status'=>'pending','old_values'=>[],'new_values'=>[],
            ]);
            app(LeadApprovalNotifications::class)->recorded($pending,$project,'request');
            return response()->json([
                'status'=>'success','message'=>'Edit request submitted successfully!','data'=>$pending,
            ]);
        });
    }

    public function approvalIndex()
    {
        $user = Auth::user();
        $this->authorizeLeadApprovalAccess($user);

        $pendingUpdates = PendingUpdate::with('submittedBy')
            ->whereIn('table_name', ['leads',\App\Support\Crm\LeadAccessRequest::TYPE,\App\Support\Crm\LeadDiscontinue::TYPE])
            ->whereIn('record_id',Lead::query()->where('project_id',(int)getSelectedTown())->where('is_active',1)->select('id'))
            ->where('status', 'pending')
            ->orderByDesc('created_at')
            ->get();

        $leadIds = $pendingUpdates->pluck('record_id')->unique()->values();
        $leadsById = Lead::query()
            ->with([
                'users:id,name',
                'comments' => function ($query) {
                    $query->select('id', 'lead_id', 'comment', 'created_at', 'user_id')
                        ->with('user:id,name')
                        ->orderByDesc('id');
                },
            ])
            ->select('id', 'first_name', 'last_name', 'is_active','project_id')
            ->whereIn('id', $leadIds)
            ->where('project_id',(int)getSelectedTown())
            ->get()
            ->keyBy('id');

        $pendingUpdates=$pendingUpdates->filter(fn($pending)=>$pending->table_name==='leads'
            || ($leadsById->get($pending->record_id) && ($pending->table_name===\App\Support\Crm\LeadDiscontinue::TYPE
                ? \App\Support\Crm\LeadDiscontinue::mayDecide($user,$pending,$leadsById->get($pending->record_id))
                : \App\Support\Crm\LeadAccessRequest::mayDecide($user,$pending,$leadsById->get($pending->record_id)))))->values();
        $pendingUpdates->transform(function ($pending) use ($leadsById) {
            $lead = $leadsById->get($pending->record_id);
            $assignedUsers = $lead?->users
                ? $lead->users->pluck('name')->filter()->values()
                : collect();

            $pending->lead_name = $lead ? $this->formatLeadName($lead) : 'Deleted Lead';
            $pending->current_assigned_users = $assignedUsers->isNotEmpty() ? $assignedUsers->all() : ['Unassigned'];
            $pending->current_assigned_users_label = $assignedUsers->isNotEmpty()
                ? $assignedUsers->implode(', ')
                : 'Unassigned';
            $pending->requested_user_name = $pending->submittedBy->name ?? 'Unknown User';
            $pending->request_type = $pending->table_name===\App\Support\Crm\LeadAccessRequest::TYPE
                ? ucfirst($pending->new_values['request_type']??'access') : ($pending->table_name===\App\Support\Crm\LeadDiscontinue::TYPE?'Discontinue':'Lead Assignment / Ownership Request');
            $pending->comments_for_modal = $lead
                ? $lead->comments->map(function ($comment) {
                    return [
                        'comment' => $comment->comment,
                        'created_at' => optional($comment->created_at)->format('d M Y H:i'),
                        'user_name' => $comment->user->name ?? 'Unknown User',
                    ];
                })->values()->all()
                : [];

            return $pending;
        });

        return view('admin.pending-approve.lead_approvals_index', [
            'title' => 'Lead Assignment Requests',
            'pendingUpdates' => $pendingUpdates,
        ]);
    }

    public function approvePendingAssignment($pendingId, Request $request)
    {
        $user = Auth::user();
        $this->authorizeLeadApprovalAccess($user);
        if(PendingUpdate::whereKey($pendingId)->where('table_name',\App\Support\Crm\LeadDiscontinue::TYPE)->exists()){
            app(\App\Support\Crm\LeadDiscontinue::class)->decide($user,(int)getSelectedTown(),(int)$pendingId,'approved',$request->all());
            return response()->json(['success'=>true,'message'=>'Discontinue request approved.']);
        }
        if(PendingUpdate::whereKey($pendingId)->where('table_name',\App\Support\Crm\LeadAccessRequest::TYPE)->exists()){
            app(\App\Support\Crm\LeadAccessRequest::class)->decide($user,(int)getSelectedTown(),(int)$pendingId,'approved',$request->all());
            return response()->json(['success'=>true,'message'=>'Access request approved.']);
        }

        $pending = $this->resolveLeadPendingUpdate((int) $pendingId);

        $project=(int)getSelectedTown();
        DB::transaction(function () use ($pending, $user, $project) {
            $lockedPending = PendingUpdate::query()
                ->whereKey($pending->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPending->status === 'approved') {
                return;
            }

            if ($lockedPending->status !== 'pending') {
                abort(409, 'This request has already been processed.');
            }

            $lead = Lead::query()
                ->whereKey($lockedPending->record_id)
                ->where('project_id',$project)
                ->where('is_active', 1)
                ->lockForUpdate()
                ->first();

            if (!$lead) {
                abort(404);
            }

            $requestedUserId = (int) $lockedPending->submitted_by;
            $requestedUser = User::query()->whereKey($requestedUserId)->first();

            if (!$requestedUser || !LeadApprovalNotifications::projectAccess($requestedUser,$project)) {
                abort(404);
            }

            abort_if(\App\Support\Crm\LeadRecordAccess::level($requestedUser,$lead)!==null,409,'Existing access must be changed through the sharing workflow.');
            $lead->users()->syncWithoutDetaching([$requestedUserId]);

            $lockedPending->update([
                'status' => 'approved',
                'approved_by' => $user->id,
            ]);
            app(LeadApprovalNotifications::class)->recorded($lockedPending,$project,'approved');
        });

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => 'Lead assignment request approved successfully.'])
            : back()->with('success', 'Lead assignment request approved successfully.');
    }

    public function rejectPendingAssignment($pendingId, Request $request)
    {
        $user = Auth::user();
        $this->authorizeLeadApprovalAccess($user);
        if(PendingUpdate::whereKey($pendingId)->where('table_name',\App\Support\Crm\LeadDiscontinue::TYPE)->exists()){
            app(\App\Support\Crm\LeadDiscontinue::class)->decide($user,(int)getSelectedTown(),(int)$pendingId,'rejected',$request->all());
            return response()->json(['success'=>true,'message'=>'Discontinue request rejected.']);
        }
        if(PendingUpdate::whereKey($pendingId)->where('table_name',\App\Support\Crm\LeadAccessRequest::TYPE)->exists()){
            app(\App\Support\Crm\LeadAccessRequest::class)->decide($user,(int)getSelectedTown(),(int)$pendingId,'rejected',$request->all());
            return response()->json(['success'=>true,'message'=>'Access request rejected.']);
        }

        $pending = $this->resolveLeadPendingUpdate((int) $pendingId);

        $project=(int)getSelectedTown();
        DB::transaction(function () use ($pending, $user, $project) {
            $lockedPending = PendingUpdate::query()
                ->whereKey($pending->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPending->status === 'rejected') {
                return;
            }

            if ($lockedPending->status !== 'pending') {
                abort(409, 'This request has already been processed.');
            }

            Lead::query()->whereKey($lockedPending->record_id)->where('project_id',$project)
                ->where('is_active',1)->lockForUpdate()->firstOrFail();
            $lockedPending->update([
                'status' => 'rejected',
                'approved_by' => $user->id,
            ]);
            app(LeadApprovalNotifications::class)->recorded($lockedPending,$project,'rejected');
        });

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => 'Lead assignment request rejected.'])
            : back()->with('success', 'Lead assignment request rejected.');
    }


    private function crmProfileSchemaFailure(Request $request)
    {
        if (\Illuminate\Support\Facades\Schema::hasColumns('leads',LeadCatalog::FIELDS)) return null;
        $message='CRM profile database upgrade is incomplete. Run the CRM profile migration before saving a lead.';
        if ($request->expectsJson()) return response()->json(['message'=>$message,'code'=>'CRM_SCHEMA_INCOMPLETE'],503);
        return back()->withErrors(['crm_source'=>$message])->withInput();
    }

    private function leadSaveFailure(Request $request, \Throwable $error, string $action)
    {
        if ($error instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface
            || $error instanceof \Illuminate\Database\Eloquent\ModelNotFoundException
            || $error instanceof \Illuminate\Validation\ValidationException) throw $error;

        $reference=(string)\Illuminate\Support\Str::uuid();
        $state=$error instanceof \Illuminate\Database\QueryException ? (string)($error->errorInfo[0]??'') : '';
        $driverCode=$error instanceof \Illuminate\Database\QueryException ? (int)($error->errorInfo[1]??0) : 0;
        \Illuminate\Support\Facades\Log::error('CRM lead persistence failed',[
            'reference'=>$reference,'action'=>$action,'exception_type'=>get_class($error),
            'sql_state'=>$state,'driver_code'=>$driverCode,
        ]);
        $message=match(true) {
            $state==='42S22' || $driverCode===1054 => 'CRM database fields are incomplete. Apply the CRM profile migration.',
            $driverCode===1406 || $state==='22001' => 'A lead value exceeds the database field length. Ask the administrator to verify the field limits.',
            $driverCode===1062 => 'A unique lead value is already registered. Check the phone and other unique customer fields.',
            $driverCode===1452 => 'A selected related record is no longer valid. Check assignment, monitoring, area and zone selections.',
            default => 'The lead could not be saved due to a server error. Contact the administrator.',
        };
        $message.=' Reference: '.$reference;
        if ($request->expectsJson()) return response()->json(['message'=>$message,'reference'=>$reference,'code'=>'CRM_SAVE_FAILED'],500);
        return back()->withErrors(['save'=>$message])->withInput();
    }

    public function identityReviews(Request $request, \App\Support\Crm\IntakeWorkflow $workflow)
    {
        $actor=$request->user(); $project=(int)getSelectedTown();
        abort_unless($workflow->mayReview($actor,$project),403);
        $page=PendingUpdate::query()->where('table_name',$workflow::REVIEW)->where('record_id',$project)
            ->where('status','pending')->orderByDesc('id')->paginate(20);
        return response()->json(['rows'=>$page->getCollection()->map(function ($review) use ($workflow,$actor,$project) {
            $payload=$workflow->payload($review);
            return ['id'=>$review->id,'submitted_at'=>(string)$review->created_at,
                'submitted'=>\Illuminate\Support\Arr::only($payload,['first_name','last_name','phone_number','mobile_number','email','nic_number','whatsapp_number','crm_source']),
                'candidates'=>$workflow->candidates($review,$actor,$project),'own'=>!$workflow->mayDecide($actor,$review,$project)];
        }),'page'=>$page->currentPage(),'last_page'=>$page->lastPage()]);
    }

    public function decideIdentityReview(Request $request,int $id,\App\Support\Crm\IntakeWorkflow $workflow)
    {
        $actor=$request->user(); $project=(int)getSelectedTown();
        abort_unless($workflow->mayReview($actor,$project),403);
        $data=$request->validate(['decision'=>'required|in:approve,reject','target_id'=>'nullable|required_if:decision,approve|integer|min:1',
            'aliases'=>'sometimes|array|max:20','aliases.*'=>'integer|min:1|distinct']);
        $aliases=array_map('intval',$data['aliases']??[]); sort($aliases);
        $target=isset($data['target_id'])?(int)$data['target_id']:null;
        if ($data['decision']==='reject') {$target=null;$aliases=[];}
        $workflow->decide($actor,$project,$id,$data['decision'],$target,$aliases);
        return response()->json(['success'=>true,'message'=>'Identity review decision saved.']);
    }

    public function saveCrmCatalog(Request $request, LeadCatalog $catalog)
    {
        $this->authorizedProject($request,'update setting');
        abort_unless($request->user()->hasRole('superadmin'),403);
        $data=$request->validate([
            'kind'=>['required',Rule::in(array_keys(LeadCatalog::KINDS))],
            'code'=>['required','string','regex:/^[a-z][a-z0-9_]{0,39}$/D'],
            'label'=>['required','string','max:80'],
            'active'=>['required','boolean'],
        ]);
        $catalog->save($data);
        return response()->json(['success'=>true,'message'=>'CRM option saved.','catalog'=>$catalog->all()]);
    }

    public function store(Request $request)
    {
        $actor = $request->user();
        $project = $this->authorizedProject($request, 'create lead');
        if ($failure = $this->crmProfileSchemaFailure($request)) return $failure;
        // Ordinary employees cannot choose a monitoring assignee; default to the authenticated creator.
        if (!$actor->hasRole('superadmin') && !$this->mayAssign($actor)) $request->merge(['follow_id'=>(int)$actor->id]);
        $validator = Validator::make($request->all(), [
            'intake_key'=>['nullable','uuid'],
            'first_name' => ['required', 'string', 'max:25'],
            'last_name' => ['required', 'string', 'max:25'],
            'gender' => ['required'],
            'nic_number' => ['nullable','string','max:30'],
            'phone_number' => ['required', 'numeric', 'max_digits:25'],
            'mobile_number' => ['nullable', 'digits:11'],
            'area_id' => ['required', 'numeric'],
            'type' => ['required', 'numeric'],
            'office_address' => ['nullable','string','max:1000'],
            'assign_id' => ['required', 'array', 'min:1'],
            'assign_id.*' => ['required', 'integer', 'min:1', 'distinct'],
            'primary_owner_id'=>['nullable','integer','min:1'],
            'is_active' => ['required', 'boolean'],
            'follow_id' => ['required','integer','min:1'],
        ] + app(LeadCatalog::class)->rules(true), [
            'phone_number.unique' => 'This phone number is already registered with another lead.',
            'mobile_number.unique' => 'This second phone number is already registered with another lead.',
        ]);
        if ($validator->fails()) {
            if($request->expectsJson())return response()->json(['message'=>'Validation failed.','errors'=>$validator->errors()],422);
            return back()->withErrors($validator)
                ->withInput();
        }


        $roleIds = $this->validatedAssignees($actor, $project, $request->input('assign_id'));
        try {
            $monitor=User::find((int)$request->follow_id);
            if(!$monitor || !LeadApprovalNotifications::projectAccess($monitor,$project))throw \Illuminate\Validation\ValidationException::withMessages(['follow_id'=>'Select an active monitoring employee authorized for this project.']);
            $owner=\App\Support\Crm\PrimaryLeadOwner::choose($actor,$project,$roleIds,$request->filled('primary_owner_id')?(int)$request->primary_owner_id:null);
            $input=$validator->validated()+$request->only(['relate','father_name','business','zone_id','home_address','designation']);
            $result=app(\App\Support\Crm\IntakeWorkflow::class)->execute($input,$actor,$project,function () use ($request,$validator,$roleIds,$project,$owner,$actor) {
            $data = Lead::create([

                'first_name' => $request->first_name,
                'last_name' => $request->last_name,
                'relate' => $request->relate,
                'father_name' => $request->father_name,
                'gender' => $request->gender,
                'nic_number' => $request->nic_number,
                'phone_number' => $request->phone_number,
                'mobile_number' => $request->mobile_number,
                'area_id' => $request->area_id,
                'type' => $request->type,
                'business' => $request->business,
                'zone_id' => $request->zone_id,
                'home_address' => $request->home_address,
                'office_address' => $request->office_address,
                'designation' => $request->designation,
                'is_active' => $request->is_active,
                'follow_id' => $request->follow_id,
                'is_active' => $request->is_active,

                'project_id' => $project,

                'create_by' => Auth::user()->id

            ] + \Illuminate\Support\Arr::only($validator->validated(), LeadCatalog::FIELDS));

            $data->users()->sync($roleIds);
            \App\Support\Crm\PrimaryLeadOwner::establish($data,$actor,$owner,false);
            app(LeadApprovalNotifications::class)->created($data,$actor,true);

                return $data;
            });
            if ($result['outcome']==='review') {
                if ($request->expectsJson()) return response()->json(['message'=>'Identity review queued.','errors'=>$result['errors'],'review_id'=>$result['review_id']],422);
                return back()->withErrors($result['errors'])->withInput();
            }
            $message=$result['outcome']==='repeat'?'Repeat inquiry recorded on the existing lead.':'Lead created successfully.';
            if ($request->expectsJson()) return response()->json(['success'=>true,'message'=>$message,'outcome'=>$result['outcome']]);
            return back()->with('success',$message);
        } catch (\Throwable $th) {
            if ($th instanceof \Illuminate\Validation\ValidationException && !$request->expectsJson()) return back()->withErrors($th->errors())->withInput();
            return $this->leadSaveFailure($request,$th,'create');
        }
    }

    public function transferOwner(Request $request,int $id)
    {
        $project=$this->authorizedProject($request,'update lead');
        \App\Support\Crm\PrimaryLeadOwner::transfer($request->user(),$project,$id,$request->all());
        return response()->json(['success'=>true,'message'=>'Primary ownership transferred.']);
    }

    public function shareAccess(Request $request,int $id)
    {
        $project=$this->authorizedProject($request,'read lead');
        return response()->json(['success'=>true,'message'=>'Lead access updated.','assignments'=>\App\Support\Crm\LeadRecordAccess::change($request->user(),$project,$id,$request->all())]);
    }

    public function show(Request $request)
    {
        $project = $this->authorizedProject($request, 'read lead');
        $id = $request->validate(['id' => 'required|integer|min:1'])['id'];
        $data_list = $this->accessibleLeadQuery($request->user(), $project)->with('users:id,name')->findOrFail($id);


        return response()->json([
            'status' => Response::HTTP_OK,
            'message' => 'Data Lead by id',
            'data' => $data_list,
            'primary_owner'=>\App\Support\Crm\PrimaryLeadOwner::describe($data_list),
            'capabilities'=>\App\Support\Crm\LeadRecordAccess::capabilities($request->user(),$data_list),
            'assigned_user_ids' => $data_list->users
                ->pluck('id')
                ->map(fn($id) => (string) $id)
                ->values(),
        ], Response::HTTP_OK);
    }




    public function update(Request $request)
    {
        $project = $this->authorizedProject($request, 'update lead');
        if ($failure = $this->crmProfileSchemaFailure($request)) return $failure;
        $idValidator = Validator::make($request->all(), ['id' => 'required|integer|min:1']);
        if ($idValidator->fails()) {
            if ($request->expectsJson()) return response()->json(['message'=>'Validation failed.','errors'=>$idValidator->errors()],422);
            return back()->withErrors($idValidator)->withInput();
        }
        $id = (int) $request->input('id');
        $existingLead = $this->accessibleLeadQuery($request->user(), $project)->findOrFail($id);
        $rules = [
            'id' => ['required', 'integer', 'exists:leads,id'],
            'first_name' => ['required', 'string', 'max:25'],
            'last_name' => ['required', 'string', 'max:25'],
            'gender' => ['required'],
            //'nic_number'     => [ 'numeric'],
            'phone_number' => [
                'required',
                'numeric',
                Rule::unique('leads', 'phone_number')->ignore($id),
            ],
            'mobile_number' => [
                'nullable',
                'digits:11',
                Rule::unique('leads', 'mobile_number')->ignore($id),
            ],
            'area_id' => ['required', 'numeric'],
            'type' => ['required', 'numeric'],
            'office_address' => ['nullable','string','max:1000'],
            'assign_id' => ['required', 'array', 'min:1'],
            'assign_id.*' => ['required', 'integer', 'min:1', 'distinct'],
            'primary_owner_id'=>['nullable','integer','min:1'],
            'is_active' => ['required', 'boolean'],
            'follow_id' => ['required'],
        ];

        $validator = Validator::make($request->all(), $rules + app(LeadCatalog::class)->rules(false,$existingLead), [
            'phone_number.unique' => 'This phone number is already registered with another lead.',
            'mobile_number.unique' => 'This second phone number is already registered with another lead.',
        ]);

        if ($validator->fails()) {
            if($request->expectsJson())return response()->json(['message'=>'Validation failed.','errors'=>$validator->errors()],422);
            return back()->withErrors($validator)
                ->withInput();
        }

        $data = [
            'first_name' => $request->first_name,
            'last_name' => $request->last_name,
            'relate' => $request->relate,
            'father_name' => $request->father_name,
            'gender' => $request->gender,
            'nic_number' => $request->nic_number,
            'phone_number' => $request->phone_number,
            'mobile_number' => $request->mobile_number,
            'area_id' => $request->area_id,
            'type' => $request->type,
            'business' => $request->business,
            'zone_id' => $request->zone_id,
            'home_address' => $request->home_address,
            'office_address' => $request->office_address,
            'designation' => $request->designation,
            'is_active' => $request->is_active,
            'follow_id' => $request->follow_id,
            'is_active' => $request->is_active,
        ];

        $crmFields = \Illuminate\Support\Arr::only($validator->validated(), LeadCatalog::FIELDS);
        $data += $crmFields;

        DB::beginTransaction();
        try {
            app(\App\Support\Crm\IntakeWorkflow::class)->lock();
            $actor = $request->user();
            $result = $this->accessibleLeadQuery($actor, $project)->lockForUpdate()->findOrFail($id);
            \App\Support\Crm\LeadRecordAccess::require($actor,$result,'update');
            abort_unless((int)$result->is_active===1 && (int)$data['is_active']===1,409,'Use discontinue approval or reopen.');
            // Ordinary edits must not overwrite the existing monitoring assignment.
            if (!$actor->hasRole('superadmin') && !$this->mayAssign($actor)) $data['follow_id']=$result->follow_id;
            elseif ((int)$data['follow_id']!==(int)$result->follow_id) {
                $monitor=User::find((int)$data['follow_id']);
                if (!$monitor || !LeadApprovalNotifications::projectAccess($monitor,$project)) throw \Illuminate\Validation\ValidationException::withMessages(['follow_id'=>'Select an active monitoring employee authorized for this project.']);
            }
            app(LeadCatalog::class)->validateChanges($crmFields,$result);
            app(\App\Support\Crm\IntakeWorkflow::class)->validateIdentityEdit($result,$data);
            $roleIds = array_map('intval', $request->input('assign_id'));
            $currentIds = $result->users()->pluck('users.id')->map(fn ($id) => (int) $id)->all();
            sort($roleIds); sort($currentIds);
            // Ordinary edit forms submit a hidden self-assignment. Never let this remove collaborators.
            if (!$actor->hasRole('superadmin') && $roleIds === [(int) $actor->id]) {
                $roleIds = $currentIds;
            } elseif (!$this->mayAssign($actor)) {
                abort_unless($roleIds === [(int) $actor->id] || $roleIds === $currentIds, 403);
                $roleIds = $currentIds;
            } elseif ($roleIds !== $currentIds) {
                $roleIds = $this->validatedAssignees($actor, $project, $roleIds);
            }
            if($roleIds!==$currentIds) \App\Support\Crm\LeadRecordAccess::require($actor,$result,'share');
            \App\Support\Crm\PrimaryLeadOwner::preserve($result,$roleIds);
            $requested=$request->filled('primary_owner_id')?(int)$request->primary_owner_id:null;
            if($requested!==null&&(int)$result->primary_owner_id!==$requested){
                abort_unless($this->mayAssign($actor),403);
                abort_if($result->primary_owner_id!==null,409,'Use the dedicated ownership transfer workflow.');
                \App\Support\Crm\PrimaryLeadOwner::choose($actor,$project,$roleIds,$requested);
            }
            if ((int) $data['is_active'] !== (int) $result->is_active) {
                abort_unless($actor->can('delete lead'), 403);
                \App\Support\Crm\LeadRecordAccess::require($actor,$result,'delete');
            }

            // Track changes for each field
            $changes = [];
            foreach ($data as $key => $newValue) {
                if ($result->$key != $newValue) {
                    $changes[$key] = [
                        'old' => $result->$key,
                        'new' => $newValue,
                    ];
                }
            }
            $previousMonitor=(int)$result->follow_id;
            $result->update($data);

            // Get the authenticated user who made the changes
            $authUser = auth()->user();

            // Log changes (you can save it in a separate log table or in the same record)
            if (!empty($changes)) {
                $comment = "User {$authUser->name} updated fields: ";
                foreach ($changes as $field => $change) {
                    // Preserve business field changes, but never duplicate contact IDs or private notes into the timeline.
                    $visible=['city','crm_business_type','crm_source','crm_category','crm_product','crm_campaign','crm_priority','crm_expected_value','designation'];
                    if (!in_array($field,$visible,true)) { $comment .= "$field updated; "; continue; }
                    $old = $change['old'] === null || $change['old'] === '' ? '—' : (string)$change['old'];
                    $new = $change['new'] === null || $change['new'] === '' ? '—' : (string)$change['new'];
                    $comment .= "$field (Old: $old; New: $new); ";
                }

                // Optional: Save the log to a database table, assuming you have a Work or Activity log table
                $newLog = new Work();
                $newLog->lead_id = $result->id;
                $newLog->comment = rtrim($comment, ', '); // Trim trailing comma
                $newLog->user_id = $authUser->id; // Store the user ID of the one who made the change
                $newLog->save();
            }

            // Sync related users (for roles or assignments)
            if ($roleIds !== $currentIds) {
                $result->users()->sync($roleIds);
            }
            if($requested!==null&&$result->primary_owner_id===null)\App\Support\Crm\PrimaryLeadOwner::establish($result,$actor,$requested);
            if($roleIds!==$currentIds || $previousMonitor!==(int)$result->follow_id)
                app(\App\Services\Communication\NotificationRealtime::class)->leadChanged($project,array_values(array_unique(array_merge($roleIds,$currentIds,[$previousMonitor,(int)$result->follow_id]))));
            DB::commit();
            if($request->expectsJson())return response()->json(['success'=>true,'message'=>'Lead updated successfully.']);
            Alert::success('Notification', 'Data <b>' . $result->name . '</b> berhasil disimpan')->toToast()->toHtml();
        } catch (\Throwable $th) {
            DB::rollBack();
            if ($th instanceof \Illuminate\Validation\ValidationException && !$request->expectsJson()) return back()->withErrors($th->errors())->withInput();
            return $this->leadSaveFailure($request,$th,'update');
        }
        return back();
    }


    public function destroy(Request $request)
    {
        $project=$this->authorizedProject($request,'delete lead');
        $input=$request->all();
        if(!$request->has('lead_ids'))$input['lead_ids']=[$request->validate(['id'=>'required|integer|min:1'])['id']];
        $ids=app(\App\Support\Crm\LeadDiscontinue::class)->submit($request->user(),$project,$input);
        return response()->json(['success'=>true,'message'=>'Discontinue request submitted for approval.','ids'=>$ids]);
    }

    public function assign(Request $request)
    {
        $project = $this->authorizedProject($request, 'read lead');
        $id = $request->validate(['id' => 'required|integer|min:1'])['id'];
        $data_list = $this->accessibleLeadQuery($request->user(), $project)->findOrFail($id);


        return response()->json([
            'status' => Response::HTTP_OK,
            'message' => 'Data Project by id',
            'data' => $data_list
        ], Response::HTTP_OK);
    }

    public function details(Request $request)
    {
        $user = $request->user();
        $project = (int) getSelectedTown();
        abort_unless($user && $user->can('read lead') && $project > 0, 403);
        $isSuperAdmin = $user->hasRole('superadmin');
        abort_unless($isSuperAdmin || (int) $user->project_id === $project, 403);
        abort_unless(\App\Models\Project::query()->whereKey($project)->where('is_active', 1)->exists(), 403);
        $input = $request->validate([
            'id' => 'nullable|integer|min:1',
            'user' => 'nullable|integer|min:1',
        ]);

        $lead = $this->leadDetailsQuery($user, $project, $input, $request->has('status'))->first();
        if (!$lead) {
            if (!empty($input['id'])) abort(404);
            return response('No More Leads');
        }

        $x['title'] = 'Start Work';
        $x['data'] = $lead;
        $x['transferEmployees']=\App\Support\Crm\PrimaryLeadOwner::mayTransfer($user,$lead)
            ? User::query()->where('project_id',$project)->where('status_id',1)->orderBy('name')->get()->filter(fn($employee)=>$this->mayReceiveLead($employee,$project))
            : collect();
        $lead->load(['comments.user', 'project', 'users']);
        // Existing verified financial events are displayed separately from
        // employee call logs; never infer or backdate missing CRM writes.
        $x['dealerEvents']=collect();
        if(\Illuminate\Support\Facades\Schema::hasTable('dealer_crm_activity_events')){
            $x['dealerEvents']=DB::table('dealer_crm_activity_events as e')
                ->join('dealers as d','d.id','=','e.dealer_id')
                ->leftJoin('works as w','w.id','=','e.work_id')
                ->where('e.project_id',$project)->where('d.project_id',$project)
                ->where('e.lead_id',$x['data']->id)->where('d.lead_id',$x['data']->id)
                ->orderByDesc('e.id')->get(['e.event_key','e.created_at','w.comment','e.work_id']);
        }
        $x['purchaseSummary']=app(\App\Support\Crm\PurchaseSummary::class)->forLead($user,$project,(int)$lead->id);
        $x['agencyProject']=app(\App\Support\Crm\AgencyProjects::class)->listing($user,$lead);
        $x['commitments']=app(\App\Support\Crm\Commitments::class)->listing($user,$lead);
        $x['recoverySummary']=app(\App\Support\Crm\RecoveryReadModel::class)->forLead($user,$project,(int)$lead->id);
        $x['crmProposals']=collect();
        $x['crmProposalEvents']=collect();
        if ($user->can('read booking proposal') && \Illuminate\Support\Facades\Schema::hasTable('booking_proposals') && \Illuminate\Support\Facades\Schema::hasTable('booking_proposal_events') && \App\Support\Crm\LeadRecordAccess::allows($user,$lead,'proposal')) {
            $x['crmProposals']=\App\Models\BookingProposal::where('project_id',$project)->where('customer_id',$lead->id)->orderByDesc('id')->get();
            $x['crmProposalEvents']=DB::table('booking_proposal_events as e')->join('booking_proposals as p','p.id','=','e.proposal_id')
                ->where('e.project_id',$project)->where('p.project_id',$project)->where('p.customer_id',$lead->id)
                ->where('e.action','!=','print_document')->orderByDesc('e.id')->limit(100)
                ->get(['e.action','e.reason','e.created_at','p.id as proposal_id','p.root_id','p.revision']);
        }
        $x['user'] = $user;
        $x['role'] = Role::get();
        $x['register_date'] = $lead->created_at;
        return response()->view('admin.crm.details', $x)->header('Cache-Control','private, no-store');
    }

    protected function leadDetailsQuery(User $user, int $project, array $input, bool $allStatuses)
    {
        $query = Lead::query()->where('is_active', 1)->where('project_id', $project);
        $isSuperAdmin = $user->hasRole('superadmin');
        $requestedUser = $input['user'] ?? null;
        // A direct lead link is a read operation, not an assignment or queue claim.
        if (!$isSuperAdmin) {
            abort_unless($requestedUser === null || (int) $requestedUser === (int) $user->id, 403);
            $query->crmAccessible((int)$user->id);
        } elseif ($requestedUser !== null) {
            $query->whereRelation('users', 'user_id', $requestedUser);
        } elseif (empty($input['id'])) {
            // Start Work can inspect unassigned due leads without claiming them.
            // Preserve the administrator's own assignments and exclude other employees' leads.
            $query->where(function ($scope) use ($user) {
                $scope->whereRelation('users', 'user_id', $user->id)
                    ->orWhereDoesntHave('users');
            });
        }
        if (!empty($input['id'])) $query->whereKey($input['id']);
        if (!$allStatuses && empty($input['id'])) $query->where('follow_up', '<', now()->toDateTimeString());

        return $query->orderBy('leads.id');
    }

    public function activityAttachment(Request $request,int $work)
    {
        $project=$this->authorizedProject($request,'read lead');
        $row=Work::query()->whereHas('leads',fn($query)=>$query->whereIn('leads.id',
            $this->accessibleLeadQuery($request->user(),$project)->where('is_active',1)->select('leads.id')))->findOrFail($work);
        return app(\App\Support\Crm\StructuredActivity::class)->download($row);
    }

    public function roleDashboard(Request $request)
    {
        $project=$this->authorizedProject($request,'read lead');
        return response()->json(app(\App\Support\Crm\RoleDashboards::class)->data($request->user(),$project))->header('Cache-Control','private, no-store');
    }

    public function crmDashboard(Request $request)
    {
        $project=$this->authorizedProject($request,'read lead');
        if (!$request->expectsJson()) return response()->view('admin.crm.dashboard',['title'=>'CRM Dashboard','recoveryTotals'=>app(\App\Support\Crm\RecoveryReadModel::class)->dashboard($request->user(),$project)])->header('Cache-Control','private, no-store');
        return response()->json(app(\App\Support\Crm\CrmDashboard::class)->data($request->user(),$project,$request->all()))
            ->header('Cache-Control','private, no-store');
    }

    public function pipeline(Request $request)
    {
        $project=$this->authorizedProject($request,'read lead');
        if (!$request->expectsJson()) return view('admin.crm.pipeline',['title'=>'Sales Pipeline','initial'=>app(\App\Support\Crm\SalesPipeline::class)->board($request->user(),$project)]);
        $data=$request->validate(['q'=>'nullable|string|max:100','page'=>'nullable|integer|min:1']);
        return response()->json(app(\App\Support\Crm\SalesPipeline::class)->board($request->user(),$project,$data['q']??'',(int)($data['page']??1)));
    }

    public function pipelineData(Request $request)
    {
        $project=$this->authorizedProject($request,'read lead');
        $data=$request->validate(['q'=>'nullable|string|max:100','page'=>'nullable|integer|min:1']);
        return response()->json(app(\App\Support\Crm\SalesPipeline::class)->board($request->user(),$project,$data['q']??'',(int)($data['page']??1)));
    }

    public function pipelineTransition(Request $request,int $id)
    {
        return response()->json(app(\App\Support\Crm\SalesPipeline::class)->transition($request->user(),$this->authorizedProject($request,'update lead'),$id,$request->all()));
    }

    public function pipelineDecision(Request $request,int $id,int $pending)
    {
        return response()->json(app(\App\Support\Crm\SalesPipeline::class)->decide($request->user(),$this->authorizedProject($request,'update lead'),$id,$pending,$request->validate(['decision'=>'required|in:approve,reject'])['decision']));
    }

    public function deliveryMove(Request $request,int $id)
    {
        app(\App\Support\Crm\DeliveryKanban::class)->move($request->user(),$this->authorizedProject($request,'update lead'),$id,$request->all());
        return response()->json(['success'=>true,'message'=>'Delivery stage updated.']);
    }

    public function commitmentStore(Request $request,int $id)
    {
        app(\App\Support\Crm\Commitments::class)->create($request->user(),$this->authorizedProject($request,'create calllog'),$id,$request->all());
        if ($request->expectsJson()) return response()->json(['success'=>true,'message'=>'Commitment recorded.']);
        return back()->with('success','Commitment recorded.');
    }

    public function commitmentClose(Request $request,int $id,int $commitment)
    {
        app(\App\Support\Crm\Commitments::class)->close($request->user(),$this->authorizedProject($request,'create calllog'),$id,$commitment,$request->all());
        if ($request->expectsJson()) return response()->json(['success'=>true,'message'=>'Commitment closed.']);
        return back()->with('success','Commitment closed.');
    }

    public function logUpdate(Request $request)
    {
        if ($request->has('activity_type')) {
            $project=$this->authorizedProject($request,'create calllog');
            $id=$request->validate(['lead_id'=>'required|integer|min:1'])['lead_id'];
            app(\App\Support\Crm\StructuredActivity::class)->record($request,$request->user(),fn()=>
                $this->accessibleLeadQuery($request->user(),$project)->whereKey($id)->where('is_active',1)
                    ->lockForUpdate()->firstOrFail());
            if($request->expectsJson())return response()->json(['success'=>true,'message'=>'Activity saved successfully.']);
            return back()->with('success','Activity saved successfully.');
        }
        $data=$request->validate([
            'call_status'=>['required','integer',Rule::in(\App\Services\Crm\FollowUpStatus::CALL_OUTCOMES)],
            'call_duration'=>['required','numeric','min:0'],
            'comment'=>['required','string'],
            'lead_id'=>['required','integer'],
            'type'=>['required','integer','in:1,2'],
            'follow_up'=>['nullable','date'],
        ]);
        $project = $this->authorizedProject($request, 'create calllog');
        abort_unless($request->user()->can('read lead'),403);
        DB::transaction(function()use($data,$project,$request){
            $locked=$this->accessibleLeadQuery($request->user(),$project)->whereKey($data['lead_id'])
                ->where('is_active',1)->lockForUpdate()->firstOrFail();
            \App\Support\Crm\LeadRecordAccess::require($request->user(),$locked,'follow_up');
            $previous=$locked->follow_status;
            Work::create($data+['user_id'=>Auth::id()]);
            if ((string)$previous!==(string)$data['call_status']) {
                Work::create(['lead_id'=>$locked->id,'user_id'=>Auth::id(),'type'=>1,
                    'comment'=>\App\Services\Crm\FollowUpStatus::transition($previous,(int)$data['call_status'])]);
            }
            $locked->update(['follow_status'=>$data['call_status'],'follow_up'=>$data['follow_up']??null]);
        });
        if($request->expectsJson())return response()->json(['success'=>true,'message'=>'Call log saved successfully.']);
        return back()->with('success','Call log saved successfully.');
    }

    public function search(Request $request)
    {
        $project = $this->authorizedProject($request, 'lead search');
        $number = $request->validate(['number' => 'required|string|max:25'])['number'];
        if ($number !== '') {
            $data = Lead::query()->where('project_id',$project)->where('is_active',1)
                ->where(fn ($query) => $query->where('phone_number',$number)->orWhere('mobile_number',$number))->first();
            if (!empty($data)) {
                $projectDetails = $data->project_id
                    ? getProjectDetails($data->project_id)
                    : null;

                $result['active'] = "Already Register";
                $canRead = $request->user()->can('read lead') && $this->accessibleLeadQuery($request->user(), $project)->whereKey($data->id)->exists();
                $result['can_read'] = $canRead;
                $result['name'] = $canRead ? $data->first_name . ' ' . $data->last_name : 'Restricted lead';
                $result['id'] = $data->id;
                $result['created_at'] = $canRead ? $data->created_at : null;
                $result['updated_at'] = $canRead ? $data->updated_at : null;
                $result['updated_at_label'] = $canRead ? \App\Services\Crm\FollowUpStatus::display($data->updated_at) : null;
                $result['assignTo'] = $canRead ? $data->users()->get(['users.id','users.name']) : [];
                $result['project'] = $projectDetails['project'] ?? 'No Project';
                $result['status'] = 'success';
                $result['follow_status'] = $canRead ? $data->follow_status : null;
                $result['follow_status_label'] = $canRead ? \App\Services\Crm\FollowUpStatus::name($data->follow_status) : null;

                return response()->json([
                    'status' => Response::HTTP_OK,
                    'message' => 'Data Project by id',
                    'data' => $result
                ], Response::HTTP_OK);

            } else {

                return response()->json(['error' => 'No Record Found'], 404);
            }



        }

        # code...
    }

    protected function authorizedProject(Request $request, string $permission): int
    {
        $actor = $request->user();
        $project = (int) getSelectedTown();
        abort_unless($actor && $actor->can($permission) && LeadApprovalNotifications::projectAccess($actor, $project), 403);
        return $project;
    }

    protected function accessibleLeadQuery(User $actor, int $project)
    {
        $query = Lead::query()->where('project_id', $project);
        if (!$actor->hasRole('superadmin')) {
            $query->crmAccessible((int)$actor->id);
        }
        return $query;
    }

    protected function mayAssign(User $actor): bool
    {
        return Permission::where('name', 'assign lead')->exists()
            ? $actor->can('assign lead')
            : $actor->can('update lead') && $actor->hasAnyRole(['admin', 'superadmin']);
    }

    protected function mayReceiveLead(User $employee, int $project): bool
    {
        return (int)$employee->project_id === $project && $employee->can('read lead')
            && $employee->can('create lead') && LeadApprovalNotifications::projectAccess($employee,$project);
    }

    protected function validatedAssignees(User $actor, int $project, array $ids): array
    {
        $ids = array_map('intval', $ids);
        abort_unless($ids === [(int) $actor->id] || $this->mayAssign($actor), 403);
        foreach ($ids as $id) {
            $assignee = User::find($id);
            if (!$assignee || !$this->mayReceiveLead($assignee, $project)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['assign_id' => 'Select an active employee in this project with Read Lead and Create Lead permissions.']);
            }
        }
        return $ids;
    }

    protected function resolveLeadPendingUpdate(int $pendingId): PendingUpdate
    {
        $pending = PendingUpdate::with('submittedBy')->where('table_name','leads')
            ->whereIn('record_id',Lead::query()->where('project_id',(int)getSelectedTown())->where('is_active',1)->select('id'))
            ->findOrFail($pendingId);

        if ($pending->table_name !== 'leads') {
            abort(404);
        }

        return $pending;
    }

    protected function authorizeLeadApprovalAccess(User $user): void
    {
        abort_unless(LeadApprovalNotifications::mayApprove($user,(int)getSelectedTown()),403);
    }

    protected function formatLeadName(Lead $lead): string
    {
        $leadName = trim(collect([$lead->first_name, $lead->last_name])->filter()->implode(' '));

        return $leadName !== '' ? $leadName : 'Unnamed Lead';
    }

}
