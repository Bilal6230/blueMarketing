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
  <div class="bm-task-shell bm-task-initializing" aria-busy="true">
    <div class="bm-task-table-scroll bm-account-table-wrap" data-task-table-wrap>

      <table class="bm-task-table"><thead><tr>
        <th data-task-col="id">#</th><th data-task-col="task" data-filter="choices"><span class="bm-task-th-inline">Task Name</span></th><th data-task-col="employee" data-filter="choices"><span class="bm-task-th-inline">Assigned Employee</span></th><th data-task-col="frequency" data-filter="choices"><span class="bm-task-th-inline">Frequency</span></th><th data-task-col="next" data-filter="date"><span class="bm-task-th-inline">Next Assignment</span></th><th data-task-col="end" data-filter="date"><span class="bm-task-th-inline">End Date</span></th><th data-task-col="deadline"><span class="bm-task-th-inline">Deadline</span></th><th data-task-col="status"><span class="bm-task-th-inline">Status</span></th><th data-task-col="actions">Actions</th>
      </tr></thead>
      <tbody data-task-initial-skeleton>
        @include('admin.partials.table-skeleton-rows', ['columnWidths'=>[45,85,70,65,78,65,52,45,40], 'rowCount'=>10])
      </tbody>
      <tbody data-task-rows>
        @forelse($rules as $rule)
        <tr data-edit-url="{{ route('employee-task-recurrences.update',$rule) }}">
          <td data-task-col="id">{{ $rule->id }}</td>
          <td data-task-col="task" data-directory-value="{{ $rule->title }}"><strong>{{ $rule->title }}</strong><span class="bm-task-muted">{{ \Illuminate\Support\Str::limit($rule->description,115) }}</span>
            <span class="d-none" data-field="title">{{ $rule->title }}</span>
            <span class="d-none" data-field="description">{{ $rule->description }}</span>
            <span class="d-none" data-field="employee_profile_id">{{ $rule->employee_profile_id }}</span>
            <span class="d-none" data-field="priority">{{ $rule->priority }}</span>
            <span class="d-none" data-field="repeat_every">{{ $rule->repeat_every }}</span>
            <span class="d-none" data-field="repeat_unit">{{ $rule->repeat_unit }}</span>
            <span class="d-none" data-field="next_run_at">{{ $rule->next_run_at?->format('Y-m-d\TH:i') }}</span>
            <span class="d-none" data-field="ends_at">{{ $rule->ends_at?->format('Y-m-d\TH:i') }}</span>
            <span class="d-none" data-field="due_after_days">{{ $rule->due_after_days }}</span>
          </td>
          <td data-task-col="employee">{{ $rule->staffAssignee?->displayName() ?? $rule->assignee?->name ?? 'Unavailable' }}</td>
          <td data-task-col="frequency">{{ $rule->repeat_every===1 ? (['days'=>'Daily','weeks'=>'Weekly','months'=>'Monthly'][$rule->repeat_unit]??$rule->repeat_unit) : 'Every '.$rule->repeat_every.' '.$rule->repeat_unit }}</td>
          <td data-task-col="next" data-directory-value="{{ $rule->next_run_at?->format('Y-m-d H:i') }}">{{ $rule->next_run_at?->timezone('Asia/Karachi')->format('d M Y, h:i A').' PKT' ?? '—' }}</td>
          <td data-task-col="end" data-directory-value="{{ $rule->ends_at?->format('Y-m-d H:i') }}">{{ $rule->ends_at ? $rule->ends_at->timezone('Asia/Karachi')->format('d M Y, h:i A').' PKT' : 'Never' }}</td>
          <td data-task-col="deadline">{{ $rule->due_after_days }} day(s)</td>
          <td data-task-col="status"><span class="bm-task-tag bm-task-status-{{ $rule->is_active?'active':'paused' }}">{{ $rule->is_active?'Active':'Paused' }}</span></td>
          <td data-task-col="actions">
            @if(\App\Models\EmployeeTask::canManageRecord(auth()->user(),$rule) && (auth()->user()->can('update employee task') || auth()->user()->hasAnyRole(['superadmin','super-admin'])))
            <div class="bm-task-action-source">
                <button type="button" class="dropdown-item" data-task-edit><i class="fas fa-edit mr-2"></i> Edit schedule</button>
                <form method="POST" action="{{ route('employee-task-recurrences.toggle',$rule) }}">@csrf @method('PATCH')
                  <input type="hidden" name="is_active" value="{{ $rule->is_active?0:1 }}">
                  <button type="button" class="dropdown-item" data-task-toggle>
                    <i class="fas {{ $rule->is_active?'fa-pause':'fa-play' }} mr-2"></i> {{ $rule->is_active?'Pause schedule':'Resume schedule' }}
                  </button>
                </form>
              </div>
@endif
          </td>
        </tr>
        @empty<tr><td colspan="9" class="text-center text-muted p-4">No repeat schedules found.</td></tr>@endforelse
      </tbody></table>
    </div>

  </div>
</div></section></div>
<div class="modal fade bm-task-editor" id="bm-task-editor" tabindex="-1" role="dialog" aria-labelledby="bm-task-editor-title" aria-hidden="true" style="--task-accent:#8054a3;--task-soft:#faf5fc">
<div class="modal-dialog modal-dialog-centered modal-lg" role="document"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="bm-task-editor-title" data-editor-title>New Repeat Schedule</h5>
    <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
  <form method="POST" action="{{ route('employee-task-recurrences.store') }}" data-task-editor-form data-ajax="off" novalidate>@csrf
    <input type="hidden" name="_method" value="POST">
    <div class="modal-body">
      <div class="bm-task-error" role="alert"></div>
      <div class="row" data-editor-section="create edit">
        <div class="col-md-6 form-group"><label>Assigned Employee *</label><select name="employee_profile_id" required class="form-control">
          <option value="">Select employee</option>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name ?: $employee->employee_code }} ({{ $employee->employee_code }})</option>@endforeach
        </select></div>
        <div class="col-md-6 form-group"><label>Task Name *</label><input name="title" required maxlength="255" class="form-control"></div>
        <div class="col-md-4 form-group"><label>Priority</label><select name="priority" class="form-control">
          @foreach(['low','medium','high','urgent'] as $priority)<option value="{{ $priority }}" @selected($priority==='medium')>{{ ucfirst($priority) }}</option>@endforeach</select></div>

        <div class="col-md-3 form-group"><label>Repeat Every *</label><input type="number" name="repeat_every" class="form-control" value="1" min="1" max="365" required></div>
        <div class="col-md-3 form-group"><label>Unit *</label><select name="repeat_unit" class="form-control"><option value="days">Days</option><option value="weeks">Weeks</option><option value="months">Months</option></select></div>
        <div class="col-md-3 form-group"><label>Next Assignment *</label><input type="datetime-local" name="next_run_at" class="form-control" required></div>
        <div class="col-md-3 form-group"><label>End Date (Optional)</label><input type="datetime-local" name="ends_at" class="form-control"></div>
        <div class="col-md-4 form-group"><label>Due within (days) *</label><input type="number" name="due_after_days" class="form-control" min="0" max="365" value="1" required></div>
        <div class="col-12 form-group"><label>Description</label><textarea name="description" rows="3" class="form-control" maxlength="5000" placeholder="Task details or instructions (optional)"></textarea></div>
      </div>
    </div>
    <div class="modal-footer"><button type="button" data-dismiss="modal" class="btn btn-outline-secondary">Cancel</button>
      <button type="submit" class="btn btn-primary bm-task-submit"><i class="fas fa-save mr-1"></i> Save Schedule</button></div>
  </form>
</div></div></div>
@endsection
@push('style')<style>
.bm-repeat-page .bm-task-shell{display:flex;flex-direction:column;min-height:0}
.bm-repeat-page .bm-task-table-scroll{flex:1;min-height:0;overflow:auto}
.bm-repeat-page .bm-account-footer,.bm-repeat-page .bm-account-footer-left,.bm-repeat-page .bm-account-pages{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.bm-repeat-page .bm-account-footer{justify-content:space-between;padding:8px;border-top:1px solid #b8c9da}
.bm-repeat-page .bm-account-col{float:right;border:0;background:transparent;color:#405a78}
.bm-repeat-page .dv-page-btn{border:1px solid #c1d3ea;background:white;color:#2563eb;border-radius:4px;padding:4px 8px}
.bm-repeat-page .dv-page-btn.active{background:#2563eb;color:white}
</style><link rel="stylesheet" href="{{ asset('css/employee-task-modern.css') }}?v=10">@endpush
@push('script')
<script src="{{ asset('js/blue-multi-directory.js') }}?v=3"></script>
<script src="{{ asset('js/blue-repeat-directory.js') }}?v=17"></script>
@endpush
