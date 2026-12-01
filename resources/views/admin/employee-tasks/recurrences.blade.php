@extends('admin.layouts.master')
@section('content')
<div class="content-wrapper bm-task-content"><section class="content bm-task-section"><div class="bm-task-page bm-repeat-page" data-store-url="{{ route('employee-task-recurrences.store') }}" data-create-label="New Repeat Schedule" data-edit-label="Edit Repeat Schedule">
  <div class="bm-task-heading">
    <div><h2>Task Name &amp; Repeat Setting</h2><p>Manage task frequencies, assignees, deadlines and active schedules</p></div>
    <div class="d-flex align-items-center flex-wrap" style="gap:7px">
      <a class="btn btn-outline-primary btn-sm" href="{{ route('employee-tasks.index') }}">Employee Tasks</a>
      @if(auth()->user()->can('create employee task') || auth()->user()->hasAnyRole(['superadmin','super-admin']))
        <button type="button" class="btn btn-primary btn-sm" data-task-add><i class="fas fa-plus mr-1"></i> New Schedule</button>
      @endif
    </div>
  </div>
  <div class="bm-task-shell">
    <form method="GET" data-task-filters class="bm-task-toolbar">
      <label for="repeat-per-page">Show</label><select id="repeat-per-page" name="per_page" class="form-control">
        @foreach([10,25,50,100] as $count)<option value="{{ $count }}" @selected((int)request('per_page',25)===$count)>{{ $count }} records</option>@endforeach
      </select>
      <input type="search" name="search" class="form-control" placeholder="Search repeat task..." value="{{ request('search') }}">
      <select name="employee_id" class="form-control bm-task-toolbar-hidden" aria-label="Employee">
        <option value="">All employees</option>
        @foreach($employees as $employee)<option value="{{ $employee->id }}" @selected((string)request('employee_id')===(string)$employee->id)>{{ $employee->name }}</option>@endforeach
      </select>
      <select name="status" class="form-control bm-task-toolbar-hidden" aria-label="Schedule status">
        <option value="">All statuses</option><option value="active" @selected(request('status')==='active')>Active</option><option value="paused" @selected(request('status')==='paused')>Paused</option>
      </select>
<div class="dropdown">
        <button type="button" class="btn btn-outline-primary dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false"><i class="fas fa-columns mr-1"></i> Columns</button>
        <div class="dropdown-menu dropdown-menu-right p-2" style="min-width:195px">
          <label class="dropdown-item mb-0" style="font-size:12px"><input type="checkbox" data-task-column value="id" checked class="mr-2"> ID</label>
          <label class="dropdown-item mb-0" style="font-size:12px"><input type="checkbox" data-task-column value="task" checked class="mr-2"> Task</label>
          <label class="dropdown-item mb-0" style="font-size:12px"><input type="checkbox" data-task-column value="employee" checked class="mr-2"> Employee</label>
          <label class="dropdown-item mb-0" style="font-size:12px"><input type="checkbox" data-task-column value="frequency" checked class="mr-2"> Frequency</label>
          <label class="dropdown-item mb-0" style="font-size:12px"><input type="checkbox" data-task-column value="next" checked class="mr-2"> Next assignment</label>
          <label class="dropdown-item mb-0" style="font-size:12px"><input type="checkbox" data-task-column value="end" checked class="mr-2"> End date</label>
          <label class="dropdown-item mb-0" style="font-size:12px"><input type="checkbox" data-task-column value="deadline" checked class="mr-2"> Deadline</label>
          <label class="dropdown-item mb-0" style="font-size:12px"><input type="checkbox" data-task-column value="status" checked class="mr-2"> Status</label>
          <label class="dropdown-item mb-0" style="font-size:12px"><input type="checkbox" data-task-column value="actions" checked class="mr-2"> Actions</label>
        </div>
      </div>
      <button type="button" data-task-reset class="btn btn-outline-secondary bm-task-filter-clear"><i class="fas fa-undo-alt mr-1"></i> Reset</button>
    </form>
    <div class="bm-task-table-scroll" data-task-table-wrap>
      <div class="bm-task-skeleton" aria-hidden="true">@for($i=0;$i<9;$i++)<div class="bm-task-skeleton-line" style="width:{{ 90-($i%3)*10 }}%"></div>@endfor</div>
      <table class="bm-task-table"><thead><tr>
        <th data-task-col="id">#</th><th data-task-col="task"><span class="bm-task-th-inline">Task Name<button type="button" class="bm-task-col-filter-btn" data-task-header-filter="task" title="Filter / sort Task Name" aria-label="Filter / sort Task Name"><i class="fas fa-filter"></i></button></span></th><th data-task-col="employee"><span class="bm-task-th-inline">Assigned Employee<button type="button" class="bm-task-col-filter-btn" data-task-header-filter="employee" title="Filter / sort Assigned Employee" aria-label="Filter / sort Assigned Employee"><i class="fas fa-filter"></i></button></span></th><th data-task-col="frequency"><span class="bm-task-th-inline">Frequency<button type="button" class="bm-task-col-filter-btn" data-task-header-filter="frequency" title="Filter / sort Frequency" aria-label="Filter / sort Frequency"><i class="fas fa-filter"></i></button></span></th><th data-task-col="next"><span class="bm-task-th-inline">Next Assignment<button type="button" class="bm-task-col-filter-btn" data-task-header-filter="next" title="Filter / sort Next Assignment" aria-label="Filter / sort Next Assignment"><i class="fas fa-filter"></i></button></span></th><th data-task-col="end"><span class="bm-task-th-inline">End Date<button type="button" class="bm-task-col-filter-btn" data-task-header-filter="end" title="Filter / sort End Date" aria-label="Filter / sort End Date"><i class="fas fa-filter"></i></button></span></th><th data-task-col="deadline"><span class="bm-task-th-inline">Deadline<button type="button" class="bm-task-col-filter-btn" data-task-header-filter="deadline" title="Filter / sort Deadline" aria-label="Filter / sort Deadline"><i class="fas fa-filter"></i></button></span></th><th data-task-col="status"><span class="bm-task-th-inline">Status<button type="button" class="bm-task-col-filter-btn" data-task-header-filter="status" title="Filter / sort Status" aria-label="Filter / sort Status"><i class="fas fa-filter"></i></button></span></th><th data-task-col="actions">Actions</th>
      </tr></thead><tbody data-task-rows>
        @forelse($rules as $rule)
        <tr data-edit-url="{{ route('employee-task-recurrences.update',$rule) }}">
          <td data-task-col="id">{{ $rule->id }}</td>
          <td data-task-col="task"><strong>{{ $rule->title }}</strong><span class="bm-task-muted">{{ \Illuminate\Support\Str::limit($rule->description,115) }}</span>
            <span class="d-none" data-field="title">{{ $rule->title }}</span>
            <span class="d-none" data-field="description">{{ $rule->description }}</span>
            <span class="d-none" data-field="assigned_to">{{ $rule->assigned_to }}</span>
            <span class="d-none" data-field="priority">{{ $rule->priority }}</span>
            <span class="d-none" data-field="repeat_every">{{ $rule->repeat_every }}</span>
            <span class="d-none" data-field="repeat_unit">{{ $rule->repeat_unit }}</span>
            <span class="d-none" data-field="next_run_at">{{ $rule->next_run_at?->format('Y-m-d\TH:i') }}</span>
            <span class="d-none" data-field="ends_at">{{ $rule->ends_at?->format('Y-m-d\TH:i') }}</span>
            <span class="d-none" data-field="due_after_days">{{ $rule->due_after_days }}</span>
          </td>
          <td data-task-col="employee">{{ $rule->assignee?->name ?? 'Unavailable' }}</td>
          <td data-task-col="frequency">Every {{ $rule->repeat_every }} {{ ucfirst($rule->repeat_unit) }}</td>
          <td data-task-col="next">{{ $rule->next_run_at?->format('d M Y, h:i A') ?? '—' }}</td>
          <td data-task-col="end">{{ $rule->ends_at?->format('d M Y') ?? 'Never' }}</td>
          <td data-task-col="deadline">{{ $rule->due_after_days }} day(s)</td>
          <td data-task-col="status"><span class="bm-task-tag bm-task-status-{{ $rule->is_active?'active':'paused' }}">{{ $rule->is_active?'Active':'Paused' }}</span></td>
          <td data-task-col="actions">
            @if(auth()->user()->can('update employee task') || auth()->user()->hasAnyRole(['superadmin','super-admin']))
            <div class="dropdown bm-task-row-menu">
              <button type="button" class="bm-task-action" title="Schedule actions" data-toggle="dropdown" aria-expanded="false"><i class="fas fa-plus"></i></button>
              <div class="dropdown-menu dropdown-menu-right bm-task-row-dropdown">
                <button type="button" class="dropdown-item" data-task-edit><i class="fas fa-edit mr-2"></i> Edit schedule</button>
                <form method="POST" action="{{ route('employee-task-recurrences.toggle',$rule) }}">@csrf @method('PATCH')
                  <input type="hidden" name="is_active" value="{{ $rule->is_active?0:1 }}">
                  <button type="button" class="dropdown-item" data-task-toggle>
                    <i class="fas {{ $rule->is_active?'fa-pause':'fa-play' }} mr-2"></i> {{ $rule->is_active?'Pause schedule':'Resume schedule' }}
                  </button>
                </form>
              </div>
            </div>
            @endif
          </td>
        </tr>
        @empty<tr><td colspan="9" class="text-center text-muted p-4">No repeat schedules found.</td></tr>@endforelse
      </tbody></table>
    </div>
    <div class="bm-task-foot" data-task-footer>
      <div><strong>Showing {{ $rules->firstItem()??0 }}–{{ $rules->lastItem()??0 }}</strong> of {{ $rules->total() }} schedules</div>
      <div>{{ $rules->onEachSide(1)->links('pagination::bootstrap-4') }}</div>
    </div>
  </div>
</div></section></div>
<div class="modal fade bm-task-editor" id="bm-task-editor" tabindex="-1" role="dialog" aria-labelledby="bm-task-editor-title" aria-hidden="true" style="--task-accent:#8054a3;--task-soft:#faf5fc">
<div class="modal-dialog modal-dialog-centered modal-lg" role="document"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="bm-task-editor-title" data-editor-title>New Repeat Schedule</h5>
    <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
  <form method="POST" action="{{ route('employee-task-recurrences.store') }}" data-task-editor-form>@csrf
    <input type="hidden" name="_method" value="POST">
    <div class="modal-body">
      <div class="bm-task-error" role="alert"></div>
      <div class="row" data-editor-section="create edit">
        <div class="col-md-6 form-group"><label>Assigned Employee *</label><select name="assigned_to" required class="form-control">
          <option value="">Select employee</option>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach
        </select></div>
        <div class="col-md-6 form-group"><label>Task Name *</label><input name="title" required maxlength="255" class="form-control"></div>
        <div class="col-md-4 form-group"><label>Priority</label><select name="priority" class="form-control">
          @foreach(['low','medium','high','urgent'] as $priority)<option value="{{ $priority }}" @selected($priority==='medium')>{{ ucfirst($priority) }}</option>@endforeach</select></div>
        <div class="col-md-8 form-group"><label>Description</label><textarea name="description" rows="2" class="form-control" maxlength="5000"></textarea></div>
        <div class="col-md-3 form-group"><label>Repeat Every *</label><input type="number" name="repeat_every" class="form-control" value="1" min="1" max="365" required></div>
        <div class="col-md-3 form-group"><label>Unit *</label><select name="repeat_unit" class="form-control"><option value="days">Days</option><option value="weeks">Weeks</option><option value="months">Months</option></select></div>
        <div class="col-md-3 form-group"><label>Next Assignment *</label><input type="datetime-local" name="next_run_at" class="form-control" required></div>
        <div class="col-md-3 form-group"><label>End Date (Optional)</label><input type="datetime-local" name="ends_at" class="form-control"></div>
        <div class="col-md-4 form-group"><label>Due within (days) *</label><input type="number" name="due_after_days" class="form-control" min="0" max="365" value="1" required></div>
      </div>
    </div>
    <div class="modal-footer"><button type="button" data-dismiss="modal" class="btn btn-outline-secondary">Cancel</button>
      <button type="submit" class="btn btn-primary bm-task-submit"><i class="fas fa-save mr-1"></i> Save Schedule</button></div>
  </form>
</div></div></div>
@endsection
@push('style')<link rel="stylesheet" href="{{ asset('css/employee-task-modern.css') }}?v=2">@endpush
@push('script')<script defer src="{{ asset('js/employee-task-modern.js') }}?v=2"></script>@endpush
