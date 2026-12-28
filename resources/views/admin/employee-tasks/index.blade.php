@extends('admin.layouts.master')
@section('content')
<div class="content-wrapper bm-task-content"><section class="content bm-task-section"><div class="bm-task-page bm-standard-task-page" data-store-url="{{ route('employee-tasks.store') }}" data-create-label="New Employee Task" data-edit-label="Edit Employee Task">
  <div class="bm-task-heading">
    <div><h2>Employee Task Management</h2><p>Assign, track and complete employee tasks for the selected project</p>@if($needsTaskTeam ?? false)<small class="text-muted">Ask your administrator to configure your task team before assigning work.</small>@endif</div>
    <div class="d-flex align-items-center flex-wrap" style="gap:7px">
      @if($canConfigureTeams ?? false)<button type="button" class="btn btn-outline-primary btn-sm" data-task-teams><i class="fas fa-users mr-1"></i> Manage Task Teams</button>@endif
      @if($canCreate || $canUpdate)<a class="btn btn-outline-primary btn-sm" href="{{ route('employee-task-recurrences.index') }}">Repeat Settings</a>@endif
      @if($canCreate)<button type="button" class="btn btn-primary btn-sm" data-task-add><i class="fas fa-plus mr-1"></i> New Task</button>@endif
    </div>
  </div>
  <div class="bm-task-shell bm-task-initializing" aria-busy="true" data-task-clock-now="{{ $taskClockNow->toISOString() }}">
    <div class="bm-task-table-scroll bm-account-table-wrap" data-task-table-wrap>

      <table class="bm-task-table"><thead><tr>
        <th data-task-col="id">#</th><th data-task-col="task"><span class="bm-task-th-inline">Task / Description</span></th><th data-task-col="employee" data-filter="choices"><span class="bm-task-th-inline">Employee</span></th><th data-task-col="priority"><span class="bm-task-th-inline">Priority</span></th><th data-task-col="status"><span class="bm-task-th-inline">Status</span></th><th data-task-col="start" data-filter="date"><span class="bm-task-th-inline">Start</span></th><th data-task-col="due" data-filter="date"><span class="bm-task-th-inline">Due</span></th><th data-task-col="created" data-filter="choices"><span class="bm-task-th-inline">Created By</span></th><th data-task-col="actions">Actions</th>
      </tr></thead>
      <tbody data-task-initial-skeleton>
        @include('admin.partials.table-skeleton-rows', ['columnWidths'=>[45,90,70,48,45,68,68,75,40], 'rowCount'=>10])
      </tbody>
      <tbody data-task-rows>
      @forelse($tasks as $task)
      @php
        $clock = \App\Support\Crm\TaskClock::snapshot($task, $taskClockNow);
        $finalized = \App\Support\Crm\TaskEnforcement::finalized($task);
        $timerRunning = !$finalized && $task->timer_started_at;
        $assignedHere = (int)$task->assigned_to === (int)auth()->id() || ((int)$task->staffAssignee?->project_id === (int)$task->project_id && (int)$task->staffAssignee?->user_id === (int)auth()->id());
        $statusLabel = ucwords(str_replace('_',' ',$task->status));
        $statusDisplay = $clock['late_completed'] ? 'Completed late' : (($clock['overdue'] ? 'Overdue · ' : '').$statusLabel);
        $canManageRow = \App\Models\EmployeeTask::canManageRecord(auth()->user(),$task);
        $canUpdateRow = $canUpdate && $canManageRow;
        $canDeleteRow = $canDelete && $canManageRow;
        $statusOptions = $timerRunning || $task->status==='cancelled' ? [] :
            ($task->status==='completed' ? ($canUpdateRow ? ['rework'] : []) :
            ($canUpdateRow ? ['new','pending','in_progress','completed','cancelled'] : ($assignedHere ? ['pending','in_progress','completed'] : [])));
        $statusOptions = array_values(array_diff($statusOptions,[$task->status]));
        $countdownVisible = $clock['late_completed'] || ($clock['remaining_seconds'] !== null && $clock['remaining_seconds'] <= 86400);
      @endphp
      <tr @if((string)request()->query('highlight_task') === (string)$task->id) style="background:#fff3cd;box-shadow:inset 4px 0 #d97706" @endif data-edit-url="{{ route('employee-tasks.update',$task) }}"
          data-status-url="{{ route('employee-tasks.status',$task) }}" data-collaboration-url="{{ route('employee-tasks.collaboration.show',$task) }}"
          data-task-clock-row data-task-clock-id="{{ $task->id }}" data-task-clock-start="{{ $clock['timer_started_at'] }}"
          data-task-clock-deadline="{{ $clock['deadline_at'] }}" data-task-clock-tracked="{{ $clock['tracked_seconds'] }}"
          data-task-clock-final="{{ $finalized ? 1 : 0 }}" data-task-clock-completed="{{ $clock['completion_at'] }}" data-task-clock-late="{{ $clock['late_completed'] ? $clock['late_seconds'] : '' }}"
          data-task-clock-deadline-local="{{ $clock['deadline_local'] }}" data-task-clock-completion-local="{{ $clock['completion_local'] }}" data-task-clock-status="{{ $statusLabel }}"
          data-status="{{ $task->status }}" data-task-status-options="{{ implode(',',$statusOptions) }}" data-timer-url="{{ route('employee-tasks.timer',$task) }}" data-timer-running="{{ $timerRunning ? 1 : 0 }}" data-timer-actor="{{ (int)$task->timer_actor_id === (int)auth()->id() ? 1 : 0 }}">
        <td data-task-col="id">{{ $task->id }}</td>
        <td data-task-col="task" data-directory-value="{{ $task->title }} {{ $task->description }}">
          <strong>{{ $task->title }}</strong>
          <span class="bm-task-muted bm-task-preview">{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish((string) $task->description), 105) }}</span>
          @if($task->completion_note)<span class="bm-task-muted bm-task-preview text-danger">{{ \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish((string) $task->completion_note), 100) }}</span>@endif
          <span class="d-none" data-view-field="execution_history">{{ json_encode(collect($task->execution_history ?? [])->map(fn($entry)=>array_merge($entry,['actor_name'=>$actorNames[$entry['actor_id']??0]??'Unknown employee']))->all(), JSON_UNESCAPED_UNICODE) }}</span>
          <span class="d-none" data-view-field="tracked_seconds">{{ (int)$task->tracked_seconds }}</span>
          <span class="d-none" data-view-field="completion_note">{{ $task->completion_note }}</span>
          <span class="d-none" data-field="title">{{ $task->title }}</span>
          <span class="d-none" data-field="description">{{ $task->description }}</span>
          <span class="d-none" data-field="employee_profile_id">{{ $task->employee_profile_id }}</span>
          <span class="d-none" data-field="priority">{{ $task->priority }}</span>
          <span class="d-none" data-field="start_date">{{ $task->start_date?->format('Y-m-d') }}</span>
          <span class="d-none" data-field="due_date">{{ $task->due_date?->format('Y-m-d') }}</span>
        </td>
        <td data-task-col="employee">{{ $task->staffAssignee?->displayName() ?? $task->assignee?->name ?? '—' }}</td>
        <td data-task-col="priority"><span class="bm-task-tag">{{ ucfirst($task->priority) }}</span></td>
        <td data-task-col="status" data-directory-value="{{ $statusDisplay }}">
          <span data-task-clock-status-label class="bm-task-tag bm-task-status-{{ $task->status }}{{ ($clock['overdue'] || $clock['late_completed']) ? ' bm-task-status-overdue' : '' }}">{{ $statusDisplay }}</span>
          <span data-task-clock-elapsed class="bm-task-clock bm-task-clock-elapsed{{ $timerRunning ? ' is-running' : '' }}" @if(!$timerRunning && !$clock['tracked_seconds']) hidden @endif>
            <i class="fas fa-stopwatch" aria-hidden="true"></i> <span data-task-clock-elapsed-label>{{ $timerRunning ? 'Running' : 'Tracked' }}</span> <span data-task-clock-elapsed-value>{{ \App\Support\Crm\TaskClock::formatSeconds($clock['elapsed_seconds']) }}</span>
          </span>
        </td>
        <td data-task-col="start" data-directory-value="{{ $task->start_date?->format('Y-m-d') }}">{{ $task->start_date?->format('d M Y') ?? '—' }}</td>
        <td data-task-col="due" data-directory-value="{{ $task->due_date?->format('Y-m-d') }}">
          <span data-task-clock-due-date title="{{ $clock['deadline_local'] ? 'Due date inclusive; overdue from '.$clock['deadline_local'] : 'No deadline' }}" class="{{ ($clock['overdue'] || $clock['late_completed']) ? 'text-danger font-weight-bold' : '' }}">{{ $task->due_date?->format('d M Y') ?? '—' }}</span>
          <span data-task-clock-deadline-display class="bm-task-clock bm-task-clock-deadline{{ ($clock['overdue'] || $clock['late_completed']) ? ' is-overdue' : '' }}" @if(!$countdownVisible) hidden @endif>
            <i class="fas fa-hourglass-half" aria-hidden="true"></i> <span data-task-clock-deadline-label>{{ $clock['late_completed'] ? 'Completed late by' : ($clock['overdue'] ? 'Overdue by' : 'Due in') }}</span> <span data-task-clock-deadline-value>{{ \App\Support\Crm\TaskClock::formatSeconds(($clock['late_completed'] ? $clock['late_seconds'] : ($clock['overdue'] ? $clock['overdue_seconds'] : (int)$clock['remaining_seconds']))) }}</span>
          </span>
        </td>
        <td data-task-col="created">{{ $task->creator?->name ?? '—' }}</td>
        <td data-task-col="actions">
          <div class="bm-task-action-source">
              @if(!$finalized && $assignedHere)<button type="button" class="dropdown-item" data-task-timer><i class="fas fa-clock mr-2"></i> Work timer</button>@endif
              <button type="button" class="dropdown-item" data-task-view><i class="fas fa-eye mr-2"></i> View task</button>
              <button type="button" class="dropdown-item" data-task-collaboration><i class="fas fa-list-check mr-2"></i> Checklist, comments &amp; evidence</button>
              @if($canUpdateRow && !in_array($task->status,['completed','cancelled']) && !$task->timer_started_at)<button type="button" class="dropdown-item" data-task-edit><i class="fas fa-edit mr-2"></i> Edit task</button>@endif
              @if(count($statusOptions))<button type="button" class="dropdown-item" data-task-status><i class="fas fa-check-circle mr-2"></i> Update status</button>@endif
              @if($canDeleteRow && !in_array($task->status,['completed','cancelled']) && !$task->timer_started_at && empty($task->execution_history))
              <form action="{{ route('employee-tasks.destroy',$task) }}" method="POST">@csrf @method('DELETE')
                <button type="button" class="dropdown-item text-danger" data-task-archive><i class="fas fa-trash-alt mr-2"></i> Archive task</button>
              </form>@endif
            </div>
        </td>
      </tr>
      @empty<tr><td colspan="9" class="text-center text-muted p-4">No tasks found for the selected filters.</td></tr>@endforelse
      </tbody></table>
    </div>

  </div>
</div></section></div>
<div class="modal fade bm-task-editor" id="bm-task-editor" tabindex="-1" role="dialog" aria-labelledby="bm-task-editor-title" aria-hidden="true">
<div class="modal-dialog modal-dialog-centered modal-lg" role="document"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="bm-task-editor-title" data-editor-title>New Employee Task</h5>
    <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
  <form action="{{ route('employee-tasks.store') }}" method="POST" enctype="multipart/form-data" data-task-editor-form data-ajax="off" novalidate>@csrf
    <input type="hidden" name="_method" value="POST">
    <div class="modal-body">
      <div class="bm-task-error" role="alert"></div>
      <div class="row" data-editor-section="create edit">
        <div class="form-group col-md-6"><label>Employee *</label><select class="form-control" name="employee_profile_id" required>
          <option value="">Select employee</option>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name ?: $employee->employee_code }} ({{ $employee->employee_code }})</option>@endforeach
        </select></div>
        <div class="form-group col-md-6"><label>Title *</label><input class="form-control" name="title" required maxlength="255"></div>
        <div class="form-group col-md-4"><label>Priority</label><select class="form-control" name="priority">
          @foreach(['low','medium','high','urgent'] as $priority)<option value="{{ $priority }}" @selected($priority==='medium')>{{ ucfirst($priority) }}</option>@endforeach
        </select></div>
        <div class="form-group col-md-4"><label>Start date</label><input type="date" name="start_date" class="form-control"></div>
        <div class="form-group col-md-4"><label>Due date</label><input type="date" name="due_date" class="form-control"></div>
        <div class="form-group col-12"><label>Description</label><textarea name="description" class="form-control" rows="3" maxlength="5000"></textarea></div>
      </div>
      <div data-editor-section="create" class="mb-2">
        <div class="form-group"><label>Initial status *</label><select name="status" data-create-task-status class="form-control" required>
          <option value="new">New</option><option value="pending">Pending</option>
        </select></div>
        <label><input type="checkbox" name="repeat_enabled" value="1"> Repeat this task automatically</label>
        <div data-task-repeat-fields hidden class="border rounded p-3" style="background:#f4f7fc">
          <div class="row">
            <div class="form-group col-md-3"><label>Repeat every</label><input type="number" min="1" max="365" value="1" name="repeat_every" class="form-control" data-required-repeat></div>
            <div class="form-group col-md-3"><label>Interval</label><select name="repeat_unit" class="form-control" data-required-repeat>
              <option value="days">Days</option><option value="weeks">Weeks</option><option value="months">Months</option>
            </select></div>
            <div class="form-group col-md-3"><label>Next assignment</label><input name="next_run_at" type="datetime-local" class="form-control" data-required-repeat></div>
            <div class="form-group col-md-3"><label>Stop repeating</label><input name="repeat_ends_at" type="datetime-local" class="form-control"></div>
          </div>
        </div>
      </div>
      <div data-editor-section="status" hidden>
        <div class="form-group"><label>New status *</label><select name="status" class="form-control" required>
          @foreach($canUpdate?['new','pending','in_progress','completed','rework','cancelled']:['pending','in_progress','completed'] as $value)
            <option value="{{ $value }}">{{ ucwords(str_replace('_',' ',$value)) }}</option>
          @endforeach
        </select></div>
        <div class="form-group"><label>Completion / Rework note</label><textarea name="completion_note" class="form-control" rows="3" maxlength="2000" placeholder="Required for completion and rework"></textarea></div>
        <div class="form-group"><label>Completion evidence reference</label><textarea name="proof" class="form-control" maxlength="2000" rows="2"></textarea><small class="form-text text-muted">Enter a reference or upload a photo/PDF when completing the task.</small></div>
        <div class="form-group" data-task-evidence-input><label for="task-evidence-file">Completion evidence file</label><input type="file" id="task-evidence-file" name="evidence_file" accept=".jpg,.jpeg,.png,.webp,.pdf" class="form-control"><small class="form-text text-muted">JPG, PNG, WebP or PDF, maximum 5 MB; available only to authorized task participants.</small></div>
        <div class="form-group"><label>Delay reason (required for overdue completion)</label><textarea name="delay_reason" class="form-control" maxlength="2000" rows="2"></textarea></div>
      </div>
      <div data-editor-section="timer" hidden>
        <div class="bm-task-clock-panel mb-3" data-task-clock-modal>
          <label>Working time</label>
          <span data-task-clock-elapsed class="bm-task-clock bm-task-clock-elapsed">
           <i class="fas fa-stopwatch" aria-hidden="true"></i> <span data-task-clock-elapsed-label>Tracked</span> <span data-task-clock-elapsed-value>00:00:00</span>
          </span>
          <span data-task-clock-deadline-display class="bm-task-clock bm-task-clock-deadline" hidden>
            <i class="fas fa-hourglass-half" aria-hidden="true"></i> <span data-task-clock-deadline-label>Due in</span> <span data-task-clock-deadline-value></span>
          </span>
        </div>
        <input type="hidden" name="request_key" disabled>
        <div class="form-group"><label>Timer action</label><select name="action" class="form-control" required disabled></select></div>
        <div class="form-group" data-manual-time hidden><label>Minutes</label><input type="number" name="minutes" min="1" max="1440" class="form-control" disabled></div>
        <div class="form-group" data-manual-time hidden><label>Manual time reason</label><textarea name="note" maxlength="1000" class="form-control" disabled></textarea></div>
      </div>
    </div>
    <div class="modal-footer"><button type="button" data-dismiss="modal" class="btn btn-outline-secondary">Cancel</button>
      <button class="btn btn-primary bm-task-submit" type="submit"><i class="fas fa-save mr-1"></i> Save Task</button></div>
  </form>
</div></div></div>
<div class="modal fade bm-task-editor" id="bm-task-view" tabindex="-1" role="dialog" aria-labelledby="bm-task-view-title" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered modal-lg" role="document"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="bm-task-view-title"><i class="fas fa-eye mr-2"></i>View Employee Task</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
  <div class="modal-body">
   <div class="mb-3"><label>Task Title</label><div class="font-weight-bold bm-task-view-text" data-detail="title"></div></div>
   <div class="row">
    @foreach(['id'=>'Task #','employee'=>'Employee','priority'=>'Priority','status'=>'Status','start'=>'Start Date','due'=>'Due Date','created'=>'Created By'] as $key=>$label)
     <div class="col-md-4 col-6 mb-3"><label>{{ $label }}</label><div class="bm-task-view-text" data-detail="{{ $key }}"></div></div>
    @endforeach
   </div>
   <div class="mb-3"><label>Full Description</label><div class="border rounded p-3 bm-task-view-text" data-detail="description"></div></div>
   <div class="bm-task-clock-panel mb-3" data-task-clock-modal>
    <label>Working time</label>
    <span data-task-clock-elapsed class="bm-task-clock bm-task-clock-elapsed">
      <i class="fas fa-stopwatch" aria-hidden="true"></i> <span data-task-clock-elapsed-label>Tracked</span> <span data-task-clock-elapsed-value>00:00:00</span>
    </span>
    <span data-task-clock-deadline-display class="bm-task-clock bm-task-clock-deadline" hidden>
      <i class="fas fa-hourglass-half" aria-hidden="true"></i> <span data-task-clock-deadline-label>Due in</span> <span data-task-clock-deadline-value></span>
    </span>
    <small class="d-block text-muted mt-2" data-task-clock-evidence hidden></small>
   </div>
   <div class="mb-3"><label>Execution history</label><div class="border rounded p-2" data-detail="execution_history" style="white-space:pre-wrap;overflow-wrap:anywhere;max-height:220px;overflow:auto"></div></div>
   <div><label>Completion / Rework Note</label><div class="border rounded p-3 bm-task-view-text" data-detail="completion_note"></div></div>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Close</button></div>
 </div></div>
</div>
@include('admin.employee-tasks.collaboration-modal')
@if($canConfigureTeams ?? false)
<div class="modal fade" id="bm-task-teams" tabindex="-1" role="dialog" aria-labelledby="bm-task-team-title" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
  <div class="modal-header"><h5 id="bm-task-team-title" class="modal-title">Manage Task Teams</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
  <form data-task-team-form action="{{ route('employee-tasks.teams.store') }}" data-list-url="{{ route('employee-tasks.teams.index') }}" method="POST" data-ajax="off" novalidate>@csrf
   <div class="modal-body">
    <p>Choose a manager, tick the employees they should monitor, then review and save. Only their assigned team in the selected project will be visible to them, subject to existing task permissions.</p>
    <div data-task-team-loading class="alert alert-info" role="status" hidden>Loading managers and employees…</div>
    <div data-task-team-error class="alert alert-danger" role="alert" hidden>Unable to load task teams. <button type="button" class="btn btn-sm btn-outline-danger ml-2" data-task-team-retry>Retry</button></div>
    <div class="form-group"><label for="task-team-manager">1. Manager / Monitor *</label><select id="task-team-manager" name="manager_id" class="form-control" required disabled><option value="">Select manager</option></select><small data-task-team-manager-help class="form-text text-muted"></small></div>
    <div class="form-group">
     <label>2. Select team employees</label>
     <div data-team-status class="text-muted mb-2" role="status">Select a manager first.</div>
     <div data-team-picker hidden>
      <label for="task-team-search" class="sr-only">Search employees</label>
      <input type="search" id="task-team-search" class="form-control form-control-sm mb-2" placeholder="Search name or employee code" autocomplete="off" data-team-search>
      <div data-team-employees class="border rounded p-3" role="group" aria-label="Select team employees" style="max-height:300px;overflow:auto"></div>
      <small data-team-no-matches class="form-text text-muted" hidden>No employees match your search.</small>
     </div>
     <div data-team-empty class="alert alert-warning mb-0" hidden>
      No active employee profiles are available in this project. Go to <strong>Definitions &amp; Settings → Staff &amp; Employee</strong> and create or activate the employee profiles here (a login user alone is not an employee profile). Then reopen Manage Task Teams.
      @can('read employee')<a class="btn btn-sm btn-outline-dark ml-1" href="{{ route('staff.index') }}">Open Staff &amp; Employee</a>@endcan
     </div>
     <div data-team-no-eligible class="alert alert-info mb-0" hidden>No other active employees are available for this manager. Their own employee profile is automatically excluded from their monitored team.</div>
     <small data-team-stale class="text-warning" hidden>Some previous assignments are no longer eligible. Saving will remove those assignments.</small>
     <small class="form-text text-muted">A manager’s own employee profile is excluded. Clearing a previously assigned team revokes its monitored task access.</small>
    </div>
   </div>
   <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary" disabled>3. Review &amp; Save</button></div>
  </form>
 </div></div>
</div>
@endif
@endsection
@push('style')<link rel="stylesheet" href="{{ asset('css/employee-task-modern.css') }}?v=10">@endpush
@push('script')
<script src="{{ asset('js/blue-multi-directory.js') }}?v=3"></script>
<script src="{{ asset('js/employee-task-clock.js') }}?v=3"></script>
<script src="{{ asset('js/blue-repeat-directory.js') }}?v=20"></script>
<script src="{{ asset('js/employee-task-collaboration.js') }}?v=1"></script>
@if($canConfigureTeams ?? false)<script src="{{ asset('js/employee-task-teams.js') }}?v=3"></script>@endif
@endpush
