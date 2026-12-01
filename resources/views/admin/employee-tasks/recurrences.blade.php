@extends('admin.layouts.master')
@section('content')
<div class="content-wrapper"><section class="content pt-3"><div class="container-fluid">
  <div class="d-flex align-items-center justify-content-between mb-3">
    <div><h3 class="mb-0">Task Name &amp; Repeat Setting</h3><small class="text-muted">Manage recurring assignments. One-time tasks remain in Employee Task Management.</small></div>
    <a href="{{ route('employee-tasks.index') }}" class="btn btn-outline-primary">Employee Tasks</a>
  </div>
  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
  @if(auth()->user()->can('create employee task') || auth()->user()->hasAnyRole(['superadmin','super-admin']))
    <div class="card"><div class="card-header"><strong>Create a repeat task</strong></div><div class="card-body">
      <form method="POST" action="{{ route('employee-task-recurrences.store') }}" class="row">@csrf
        <div class="col-md-3 form-group"><label>Assign to</label><select name="assigned_to" class="form-control" required>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></div>
        <div class="col-md-3 form-group"><label>Task name</label><input name="title" class="form-control" maxlength="255" required value="{{ old('title') }}"></div>
        <div class="col-md-2 form-group"><label>Priority</label><select name="priority" class="form-control">@foreach(['low','medium','high','urgent'] as $v)<option value="{{ $v }}" @selected(old('priority','medium')===$v)>{{ ucfirst($v) }}</option>@endforeach</select></div>
        <div class="col-md-4 form-group"><label>Description</label><input name="description" class="form-control" maxlength="5000" value="{{ old('description') }}"></div>
        <div class="col-md-2 form-group"><label>Repeat every</label><input type="number" name="repeat_every" min="1" max="365" class="form-control" required value="{{ old('repeat_every',1) }}"></div>
        <div class="col-md-2 form-group"><label>Unit</label><select name="repeat_unit" class="form-control">@foreach(['days','weeks','months'] as $unit)<option value="{{ $unit }}" @selected(old('repeat_unit','days')===$unit)>{{ ucfirst($unit) }}</option>@endforeach</select></div>
        <div class="col-md-3 form-group"><label>Next assignment</label><input type="datetime-local" name="next_run_at" class="form-control" required value="{{ old('next_run_at') }}"></div>
        <div class="col-md-3 form-group"><label>End date (optional)</label><input type="datetime-local" name="ends_at" class="form-control" value="{{ old('ends_at') }}"></div>
        <div class="col-md-2 form-group"><label>Due within (days)</label><input type="number" name="due_after_days" class="form-control" min="0" max="365" required value="{{ old('due_after_days',1) }}"></div>
        <div class="col-12"><button class="btn btn-primary">Create Repeat Task</button></div>
      </form>
    </div></div>
  @endif
  <div class="card"><div class="card-header"><strong>Repeat schedules</strong></div><div class="card-body p-0">
    <div class="table-responsive" style="max-height:calc(100vh - 430px);min-height:280px;overflow:auto">
      <table class="table table-striped table-bordered table-sm mb-0">
        <thead class="bg-light"><tr><th>Task Name</th><th>Employee</th><th>Repeat</th><th>Next Run</th><th>Deadline</th><th>Status</th><th>Actions</th></tr></thead>
        <tbody>@forelse($rules as $rule)<tr>
          <td><strong>{{ $rule->title }}</strong><div class="small text-muted">{{ $rule->description }}</div></td>
          <td>{{ $rule->assignee?->name ?? 'Unavailable' }}</td>
          <td>Every {{ $rule->repeat_every }} {{ $rule->repeat_unit }}</td>
          <td>{{ $rule->next_run_at?->format('d M Y h:i A') }}</td>
          <td>{{ $rule->due_after_days }} day(s) from assignment</td>
          <td><span class="badge {{ $rule->is_active?'badge-success':'badge-secondary' }}">{{ $rule->is_active?'Active':'Paused' }}</span></td>
          <td>
            @if(auth()->user()->can('update employee task') || auth()->user()->hasAnyRole(['superadmin','super-admin']))
              <form method="POST" action="{{ route('employee-task-recurrences.toggle',$rule) }}" class="d-inline">@csrf @method('PATCH')<input type="hidden" name="is_active" value="{{ $rule->is_active?0:1 }}"><button class="btn btn-sm btn-outline-primary">{{ $rule->is_active?'Pause':'Resume' }}</button></form>
              <details class="mt-1"><summary class="text-primary small" style="cursor:pointer">Edit</summary>
                <form method="POST" action="{{ route('employee-task-recurrences.update',$rule) }}" class="p-2 border rounded" style="min-width:230px">@csrf @method('PUT')
                  <label>Employee</label><select name="assigned_to" class="form-control form-control-sm mb-1">@foreach($employees as $employee)<option value="{{ $employee->id }}" @selected($rule->assigned_to==$employee->id)>{{ $employee->name }}</option>@endforeach</select>
                  <label>Task name</label><input name="title" value="{{ $rule->title }}" class="form-control form-control-sm mb-1" required>
                  <label>Description</label><textarea name="description" class="form-control form-control-sm mb-1">{{ $rule->description }}</textarea>
                  <label>Priority</label><select name="priority" class="form-control form-control-sm mb-1">@foreach(['low','medium','high','urgent'] as $priority)<option value="{{ $priority }}" @selected($rule->priority===$priority)>{{ ucfirst($priority) }}</option>@endforeach</select>
                  <div class="row"><div class="col-6"><label>Every</label><input type="number" name="repeat_every" value="{{ $rule->repeat_every }}" min="1" max="365" class="form-control form-control-sm mb-1" required></div><div class="col-6"><label>Unit</label><select name="repeat_unit" class="form-control form-control-sm mb-1">@foreach(['days','weeks','months'] as $unit)<option value="{{ $unit }}" @selected($rule->repeat_unit===$unit)>{{ ucfirst($unit) }}</option>@endforeach</select></div></div>
                  <label>Next assignment</label><input type="datetime-local" name="next_run_at" value="{{ $rule->next_run_at?->format('Y-m-d\TH:i') }}" class="form-control form-control-sm mb-1" required>
                  <label>End date</label><input type="datetime-local" name="ends_at" value="{{ $rule->ends_at?->format('Y-m-d\TH:i') }}" class="form-control form-control-sm mb-1">
                  <label>Due within (days)</label><input type="number" name="due_after_days" min="0" max="365" value="{{ $rule->due_after_days }}" class="form-control form-control-sm mb-1">
                  <button class="btn btn-sm btn-primary mt-2">Save Changes</button>
                </form>
              </details>
            @endif
          </td>
        </tr>@empty<tr><td colspan="7" class="text-center p-4 text-muted">No repeat schedules configured.</td></tr>@endforelse</tbody>
      </table>
    </div>
    <div class="p-2">{{ $rules->links() }}</div>
  </div></div>
</div></section></div>
@endsection
