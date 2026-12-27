<?php

namespace App\Http\Controllers;

use App\Support\Audit\ActivityAuditContext;
use Illuminate\Http\Request;
use Illuminate\Database\Query\Builder;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;

final class ActivityAuditController extends Controller
{
    public function index(Request $request)
    {
        // Same server-side filter/sort/pagination contract as CR/DR.
        $filters = $request->validate([
            'start' => ['nullable', 'integer', 'min:0'],
            'length' => ['nullable', 'integer', 'in:10,25,50,100'],
            'search' => ['nullable', 'string', 'max:120'],
            'sort_column' => ['nullable', 'in:id,date,actor_id,method,route,table,status,ip,project'],
            'project_scope' => ['nullable', 'string', 'regex:/^(?:all|unassigned|[1-9][0-9]{0,9})$/'],
            'sort_direction' => ['nullable', 'in:asc,desc'],
            'column_date_from' => ['nullable', 'date_format:Y-m-d'],
            'column_date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:column_date_from'],
            'column_actor_id' => ['nullable', 'string', 'max:100'],
            'column_method' => ['nullable', 'string', 'max:100'],
            'column_route' => ['nullable', 'string', 'max:100'],
            'column_table' => ['nullable', 'string', 'max:100'],
            'column_status' => ['nullable', 'string', 'max:100'],
            'column_ip' => ['nullable', 'string', 'max:100'],
            'column_values' => ['nullable', 'array'],
            'column_values.*' => ['array', 'max:100'],
            'column_values.*.*' => ['string', 'max:100'],
            'column_excluded' => ['nullable', 'array'],
            'column_excluded.*' => ['array', 'max:100'],
            'column_excluded.*.*' => ['string', 'max:100'],
            'column_empty' => ['nullable', 'array:method,status'],
            'column_empty.*' => ['boolean'],
        ]);
        $actor = $request->user();
        $superadmin = $actor->hasRole('superadmin');
        $selectedProject = ActivityAuditContext::project($request, $actor);
        if (!$superadmin) abort_unless($selectedProject && $selectedProject === (int) $actor->project_id, 403);
        $projects = DB::table('projects')->where(function ($query) use ($superadmin, $selectedProject) {
            if (!$superadmin) $query->where('id', $selectedProject);
        })->orderBy('project')->pluck('project', 'id');

        $projectScope = $filters['project_scope'] ?? ($selectedProject ? (string) $selectedProject : 'all');
        if (!$superadmin) abort_unless($projectScope === (string) $selectedProject, 403);
        if (!in_array($projectScope, ['all', 'unassigned'], true) && !$projects->has((int) $projectScope)) {
            throw ValidationException::withMessages(['project_scope' => 'Select an available audit project.']);
        }

        $base = $this->visibleEvents($request);
        if ($projectScope === 'unassigned') {
            $base->whereNotExists(fn ($query) => ActivityAuditContext::query($query)->whereNotNull('c.record_id'));
        } elseif ($projectScope !== 'all') {
            $base->whereExists(fn ($query) => ActivityAuditContext::query($query)->where('c.record_id', $projectScope));
        }
        // A context marker describes the selected project, NOT a changed
        // database table. Exclude it from the business-impact summary.
        $group = DB::getDriverName() === 'sqlite'
            ? 'GROUP_CONCAT(DISTINCT i.table_name)'
            : "GROUP_CONCAT(DISTINCT i.table_name ORDER BY i.table_name SEPARATOR ', ')";
        $base->selectRaw("(SELECT $group FROM activity_audit_impacts i WHERE i.activity_audit_id = a.id AND i.capture_type <> ?) AS affected_tables", [ActivityAuditContext::TYPE]);

        // Avoid raw user SQL; every sortable field has a fixed mapping.
        $fieldMap = [
            'id' => 'a.id',
            'date' => 'a.created_at',
            'actor_id' => 'a.actor_id',
            'method' => 'a.action',
            'route' => 'a.route_name',
            'status' => 'a.response_status',
            'ip' => 'a.ip_address',
        ];
        $filtered = clone $base;
        if ($term = trim((string) ($filters['search'] ?? ''))) {
            $like = '%'.addcslashes($term, '%_\\\\').'%';
            $filtered->where(function ($q) use ($like) {
                $q->where('u.name', 'like', $like)
                    ->orWhere('a.actor_id', 'like', $like)
                    ->orWhere('a.action', 'like', $like)
                    ->orWhere('a.route_name', 'like', $like)
                    ->orWhere('a.request_path', 'like', $like)
                    ->orWhere('a.ip_address', 'like', $like);
            });
        }
        if (!empty($filters['column_date_from'])) $filtered->whereDate('a.created_at', '>=', $filters['column_date_from']);
        if (!empty($filters['column_date_to'])) $filtered->whereDate('a.created_at', '<=', $filters['column_date_to']);

        foreach (['actor_id','method','route','status','ip'] as $field) {
            if (!empty($filters['column_'.$field])) {
                $like = '%'.addcslashes($filters['column_'.$field], '%_\\\\').'%';
                if ($field === 'actor_id') {
                    $filtered->where(fn ($q) => $q->where('a.actor_id', 'like', $like)->orWhere('u.name', 'like', $like));
                } elseif ($field === 'route') {
                    $filtered->where(fn ($q) => $q->where('a.route_name', 'like', $like)->orWhere('a.request_path', 'like', $like));
                } else {
                    $filtered->where($fieldMap[$field], 'like', $like);
                }
            }
        }
        if (!empty($filters['column_table'])) {
            $needle = $filters['column_table'];
            $filtered->whereExists(fn ($q) => $q->selectRaw('1')
                ->from('activity_audit_impacts as i')
                ->whereColumn('i.activity_audit_id', 'a.id')->where('i.capture_type', '<>', ActivityAuditContext::TYPE)
                ->where('i.table_name', 'like', '%'.addcslashes($needle, '%_\\\\').'%'));
        }
        foreach (['method' => 'a.action', 'status' => 'a.response_status'] as $field => $column) {
            if (!empty($filters['column_empty'][$field])) $filtered->whereRaw('1 = 0');
            $includes = $filters['column_values'][$field] ?? [];
            $excludes = $filters['column_excluded'][$field] ?? [];
            if ($includes) $filtered->whereIn($column, $includes);
            if ($excludes) $filtered->whereNotIn($column, $excludes);
        }

        $total = (clone $base)->count();
        $filteredTotal = (clone $filtered)->count();
        $sort = $filters['sort_column'] ?? 'date';
        $direction = $filters['sort_direction'] ?? 'desc';
        $start = (int) ($filters['start'] ?? 0);
        $length = (int) ($filters['length'] ?? 25);
        $filtered->orderBy($fieldMap[$sort] ?? match ($sort) {
                'table' => 'affected_tables', 'project' => 'project_id', default => 'a.created_at',
            }, $direction)
            ->orderByDesc('a.id');
        $rows = $filtered->offset($start)->limit($length)->get();

        if ($request->expectsJson()) {
            foreach ($rows as $row) $this->describeProject($row, $projects);
            return response()->json(['data' => $rows, 'recordsTotal' => $total, 'recordsFiltered' => $filteredTotal]);
        }

        // Choices derive from visible events only (never leak other projects'
        // audit existence via filter options or the unfiltered record count).
        $options = $this->visibleEvents($request);
        $initialFilterOptions = [
            'method' => (clone $options)->select('a.action')->distinct()->orderBy('a.action')->pluck('action')->all(),
            'status' => (clone $options)->select('a.response_status')->distinct()->orderBy('a.response_status')->pluck('response_status')->map(fn ($v) => (string) $v)->all(),
        ];
        return view('admin.activity-audit.index', compact('initialFilterOptions', 'projects', 'projectScope', 'superadmin'));
    }

    public function show(Request $request, int $audit)
    {
        $event = $this->visibleEvents($request)->where('a.id', $audit)->first();
        abort_unless($event, 404);
        $projects = DB::table('projects')->where('id', $event->project_id)->pluck('project', 'id');
        $this->describeProject($event, $projects);
        $impacts = DB::table('activity_audit_impacts')->where('capture_type', '<>', ActivityAuditContext::TYPE)
            ->where('activity_audit_id', $audit)->orderBy('id')->get();
        return response()->json(['event' => $event, 'impacts' => $impacts]);
    }

    private function visibleEvents(Request $request): Builder
    {
        $actor = $request->user();
        $query = DB::table('activity_audits as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.actor_id')
            ->select('a.*', 'u.name as actor_name')
            ->selectSub(ActivityAuditContext::query(DB::query())->select('c.record_id')->limit(1), 'project_id')
            ->selectSub(ActivityAuditContext::query(DB::query())->select('c.operation')->limit(1), 'project_context');
        if (!$actor->hasRole('superadmin')) {
            $project = ActivityAuditContext::project($request, $actor);
            abort_unless($project && $project === (int) $actor->project_id, 403);
            $query->whereExists(fn ($q) => ActivityAuditContext::query($q)
                ->where('c.record_id', (string) $project)->where('c.operation', 'CONTEXT'));
        }
        return $query;
    }

    private function describeProject(object $event, $projects): void
    {
        $event->project_name = $event->project_id !== null
            ? ($projects->get((int) $event->project_id) ?? 'Project #'.$event->project_id)
            : 'Unassigned / legacy';
        if ($event->project_context === 'GLOBAL') {
            $event->project_name = $event->project_id === null ? 'Global / unassigned' : $event->project_name.' (global action)';
        }
        if ((int) $event->actor_id === 0) $event->actor_name = 'Unauthenticated attempt';
    }
}
