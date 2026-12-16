<section aria-label="Agency project">
<h6 class="text-primary font-weight-bold">Agency Project</h6>
@if(!$agencyProject['project'])
<p class="text-muted">No agency project yet. Select an active service, establish a primary owner and obtain Closed-Won approval in Sales Pipeline.</p>
@else
@php($delivery=$agencyProject['project'])
<div class="row mb-3">
@foreach(['title'=>'Service','status'=>'Status','start_date'=>'Start date','due_date'=>'Delivery deadline'] as $key=>$label)
<div class="col-md-3 mb-2"><div class="border rounded p-2 bg-light"><small class="d-block text-muted">{{ $label }}</small><strong>{{ $delivery->{$key} ?? 'Not set' }}</strong></div></div>
@endforeach
</div>
<h6>Onboarding and delivery tasks</h6>
<div class="table-responsive"><table class="table table-sm table-bordered table-striped"><thead><tr><th>Task</th><th>Assigned employee</th><th>Due date</th><th>Status</th></tr></thead>
<tbody>@forelse($agencyProject['tasks'] as $task)
<tr><td>{{ $task->title }}</td><td>{{ $task->assignee?->name ?? 'Unassigned' }}</td><td>{{ $task->due_date?->format('d-M-Y') ?? 'Not set' }}</td><td>{{ ucfirst(str_replace('_',' ',$task->status)) }}</td></tr>
@empty<tr><td colspan="4" class="text-muted">No authorized tasks to display.</td></tr>@endforelse</tbody></table></div>
@can('read employee task')<a class="btn btn-outline-primary btn-sm" href="{{ route('employee-tasks.index',['search'=>'Agency project #'.$delivery->id]) }}">Open Employee Tasks</a>@endcan
@endif
</section>
