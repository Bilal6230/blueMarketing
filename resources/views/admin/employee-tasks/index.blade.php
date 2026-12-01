@extends('admin.layouts.master')
@section('content')
<div class="content-wrapper bm-task-content"><section class="content bm-task-section"><div class="bm-task-page" data-store-url="{{ route('employee-tasks.store') }}" data-create-label="New Employee Task" data-edit-label="Edit Employee Task">
  <div class="bm-task-heading">
    <div><h2>Employee Task Management</h2><p>Assign, track and complete employee tasks for the selected project</p></div>
    <div class="d-flex align-items-center flex-wrap" style="gap:7px">
      @if($canCreate || $canUpdate)<a class="btn btn-outline-primary btn-sm" href="{{ route('employee-task-recurrences.index') }}">Repeat Settings</a>@endif
      @if($canCreate)<button type="button" class="btn btn-primary btn-sm" data-task-add><i class="fas fa-plus mr-1"></i> New Task</button>@endif
    </div>
  </div>
  <div class="bm-task-shell">
    <form class="bm-task-toolbar" method="GET" data-task-filters>
      <label for="task-per-page">Show</label><select id="task-per-page" class="form-control" name="per_page">
        @foreach([10,25,50,100] as $count)<option value="{{ $count }}" @selected((int)request('per_page',25)===$count)>{{ $count }} records</option>@endforeach
      </select>
      <input class="form-control" type="search" name="search" value="{{ request('search') }}" placeholder="Search task or description..." aria-label="Search tasks">
      <select class="form-control bm-task-toolbar-hidden" name="status" aria-label="Task status">
        <option value="">All statuses</option>
        @foreach(['new','pending','in_progress','completed','rework','cancelled','due_today','overdue'] as $state)
          <option value="{{ $state }}" @selected(request('status')===$state)>{{ ucwords(str_replace('_',' ',$state)) }}</option>
        @endforeach
      </select>
      @if($canManage)
      <select class="form-control bm-task-toolbar-hidden" name="employee_id" aria-label="Filter employee">
        <option value="">All employees</option>
        @foreach($employees as $employee)<option value="{{ $employee->id }}" @selected((string)request('employee_id')===(string)$employee->id)>{{ $employee->name }}</option>@endforeach
      </select>@endif
      <input class="form-control bm-task-toolbar-hidden" type="date" name="from_date" value="{{ request('from_date') }}" title="Due from" aria-label="Due date from">
      <input class="form-control bm-task-toolbar-hidden" type="date" name="to_date" value="{{ request('to_date') }}" title="Due until" aria-label="Due date to">
<div class="dropdown">
        <button type="button" class="btn btn-outline-primary dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false"><i class="fas fa-columns mr-1"></i> Columns</button>
        <div class="dropdown-menu dropdown-menu-right p-2" style="min-width:195px">
          <label class="dropdown-item mb-0" style="font-size:12px"><input type="checkbox" data-task-column value="id" checked class="mr-2"> ID</label>
          <label class="dropdown-item mb-0" style="font-size:12px"><input type="checkbox" data-task-column value="task" checked class="mr-2"> Task</label>
          <label class="dropdown-item mb-0" style="font-size:12px"><input type="checkbox" data-task-column value="employee" checked class="mr-2"> Employee</label>
          <label class="dropdown-item mb-0" style="font-size:12px"><input type="checkbox" data-task-column value="priority" checked class="mr-2"> Priority</label>
          <label class="dropdown-item mb-0" style="font-size:12px"><input type="checkbox" data-task-column value="status" checked class="mr-2"> Status</label>
          <label class="dropdown-item mb-0" style="font-size:12px"><input type="checkbox" data-task-column value="start" checked class="mr-2"> Start</label>
          <label class="dropdown-item mb-0" style="font-size:12px"><input type="checkbox" data-task-column value="due" checked class="mr-2"> Due</label>
          <label class="dropdown-item mb-0" style="font-size:12px"><input type="checkbox" data-task-column value="created" checked class="mr-2"> Created by</label>
          <label class="dropdown-item mb-0" style="font-size:12px"><input type="checkbox" data-task-column value="actions" checked class="mr-2"> Actions</label>
        </div>
      </div>
      <button class="btn btn-outline-secondary bm-task-filter-clear" type="button" data-task-reset><i class="fas fa-undo-alt mr-1"></i> Reset</button>
    </form>
    <div class="bm-task-table-scroll" data-task-table-wrap>
      <div class="bm-task-skeleton" aria-hidden="true">@for($i=0;$i<9;$i++)<div class="bm-task-skeleton-line" style="width:{{ 90-($i%3)*10 }}%"></div>@endfor</div>
      <table class="bm-task-table"><thead><tr>
        <th data-task-col="id">#</th><th data-task-col="task"><span class="bm-task-th-inline">Task / Description<button type="button" class="bm-task-col-filter-btn" data-task-header-filter="task" title="Filter / sort Task / Description" aria-label="Filter / sort Task / Description"><i class="fas fa-filter"></i></button></span></th><th data-task-col="employee"><span class="bm-task-th-inline">Employee<button type="button" class="bm-task-col-filter-btn" data-task-header-filter="employee" title="Filter / sort Employee" aria-label="Filter / sort Employee"><i class="fas fa-filter"></i></button></span></th><th data-task-col="priority"><span class="bm-task-th-inline">Priority<button type="button" class="bm-task-col-filter-btn" data-task-header-filter="priority" title="Filter / sort Priority" aria-label="Filter / sort Priority"><i class="fas fa-filter"></i></button></span></th><th data-task-col="status"><span class="bm-task-th-inline">Status<button type="button" class="bm-task-col-filter-btn" data-task-header-filter="status" title="Filter / sort Status" aria-label="Filter / sort Status"><i class="fas fa-filter"></i></button></span></th><th data-task-col="start"><span class="bm-task-th-inline">Start<button type="button" class="bm-task-col-filter-btn" data-task-header-filter="start" title="Filter / sort Start" aria-label="Filter / sort Start"><i class="fas fa-filter"></i></button></span></th><th data-task-col="due"><span class="bm-task-th-inline">Due<button type="button" class="bm-task-col-filter-btn" data-task-header-filter="due" title="Filter / sort Due" aria-label="Filter / sort Due"><i class="fas fa-filter"></i></button></span></th><th data-task-col="created"><span class="bm-task-th-inline">Created By<button type="button" class="bm-task-col-filter-btn" data-task-header-filter="created" title="Filter / sort Created By" aria-label="Filter / sort Created By"><i class="fas fa-filter"></i></button></span></th><th data-task-col="actions">Actions</th>
      </tr></thead><tbody data-task-rows>
      @forelse($tasks as $task)
      <tr data-edit-url="{{ route('employee-tasks.update',$task) }}"
          data-status-url="{{ route('employee-tasks.status',$task) }}"
          data-status="{{ $task->status }}">
        <td data-task-col="id">{{ $task->id }}</td>
        <td data-task-col="task">
          <strong>{{ $task->title }}</strong>
          <span class="bm-task-muted">{{ \Illuminate\Support\Str::limit($task->description,105) }}</span>
          @if($task->completion_note)<span class="bm-task-muted text-danger">{{ \Illuminate\Support\Str::limit($task->completion_note,100) }}</span>@endif
          <span class="d-none" data-field="title">{{ $task->title }}</span>
          <span class="d-none" data-field="description">{{ $task->description }}</span>
          <span class="d-none" data-field="assigned_to">{{ $task->assigned_to }}</span>
          <span class="d-none" data-field="priority">{{ $task->priority }}</span>
          <span class="d-none" data-field="start_date">{{ $task->start_date?->format('Y-m-d') }}</span>
          <span class="d-none" data-field="due_date">{{ $task->due_date?->format('Y-m-d') }}</span>
        </td>
        <td data-task-col="employee">{{ $task->assignee?->name ?? '—' }}</td>
        <td data-task-col="priority"><span class="bm-task-tag">{{ ucfirst($task->priority) }}</span></td>
        <td data-task-col="status"><span class="bm-task-tag bm-task-status-{{ $task->status }}">{{ ucwords(str_replace('_',' ',$task->status)) }}</span></td>
        <td data-task-col="start">{{ $task->start_date?->format('d M Y') ?? '—' }}</td>
        <td data-task-col="due" class="{{ $task->due_date && $task->due_date->isPast() && !in_array($task->status,['completed','cancelled'])?'text-danger font-weight-bold':'' }}">{{ $task->due_date?->format('d M Y') ?? '—' }}</td>
        <td data-task-col="created">{{ $task->creator?->name ?? '—' }}</td>
        <td data-task-col="actions">
          @if($canUpdate || ($task->assigned_to===auth()->id()) || $canDelete)
          <div class="dropdown bm-task-row-menu">
            <button type="button" class="bm-task-action" title="Task actions" data-toggle="dropdown" aria-expanded="false"><i class="fas fa-plus"></i></button>
            <div class="dropdown-menu dropdown-menu-right bm-task-row-dropdown">
              @if($canUpdate)<button type="button" class="dropdown-item" data-task-edit><i class="fas fa-edit mr-2"></i> Edit task</button>@endif
              @if($canUpdate || $task->assigned_to===auth()->id())<button type="button" class="dropdown-item" data-task-status><i class="fas fa-check-circle mr-2"></i> Update status</button>@endif
              @if($canDelete)
              <form action="{{ route('employee-tasks.destroy',$task) }}" method="POST">@csrf @method('DELETE')
                <button type="button" class="dropdown-item text-danger" data-task-archive><i class="fas fa-trash-alt mr-2"></i> Archive task</button>
              </form>@endif
            </div>
          </div>
          @endif
        </td>
      </tr>
      @empty<tr><td colspan="9" class="text-center text-muted p-4">No tasks found for the selected filters.</td></tr>@endforelse
      </tbody></table>
    </div>
    <div class="bm-task-foot" data-task-footer>
      <div><strong>Showing {{ $tasks->firstItem()??0 }}–{{ $tasks->lastItem()??0 }}</strong> of {{ $tasks->total() }} tasks</div>
      <div>{{ $tasks->onEachSide(1)->links('pagination::bootstrap-4') }}</div>
    </div>
  </div>
</div></section></div>
<div class="modal fade bm-task-editor" id="bm-task-editor" tabindex="-1" role="dialog" aria-labelledby="bm-task-editor-title" aria-hidden="true">
<div class="modal-dialog modal-dialog-centered modal-lg" role="document"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="bm-task-editor-title" data-editor-title>New Employee Task</h5>
    <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
  <form action="{{ route('employee-tasks.store') }}" method="POST" data-task-editor-form>@csrf
    <input type="hidden" name="_method" value="POST">
    <div class="modal-body">
      <div class="bm-task-error" role="alert"></div>
      <div class="row" data-editor-section="create edit">
        <div class="form-group col-md-6"><label>Employee *</label><select class="form-control" name="assigned_to" required>
          <option value="">Select employee</option>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach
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
        <div class="form-group"><label>Completion / Rework note</label><textarea name="completion_note" class="form-control" rows="3" maxlength="2000" placeholder="Required for rework"></textarea></div>
      </div>
      <input type="hidden" name="status" value="new" data-create-task-status>
    </div>
    <div class="modal-footer"><button type="button" data-dismiss="modal" class="btn btn-outline-secondary">Cancel</button>
      <button class="btn btn-primary bm-task-submit" type="submit"><i class="fas fa-save mr-1"></i> Save Task</button></div>
  </form>
</div></div></div>
@endsection
@push('style')<link rel="stylesheet" href="{{ asset('css/employee-task-modern.css') }}?v=1">@endpush
@push('script')<script defer src="{{ asset('js/employee-task-modern.js') }}?v=1"></script>@endpush
