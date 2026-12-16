<section id="crm-agency-content" aria-label="Agency project">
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
<div id="crm-delivery-board">
<div class="d-flex justify-content-between align-items-center mb-2"><h6 class="mb-0">Delivery Kanban</h6>
@if(\App\Support\Crm\DeliveryKanban::mayMove($user,$data) && $delivery->status!=='completed')
<button type="button" class="btn btn-primary btn-sm" id="crm-delivery-open" data-toggle="modal" data-target="#crm-delivery-modal">Move stage</button>
@endif</div>
<div class="d-flex overflow-auto pb-2 mb-3" aria-label="Delivery stages">
@foreach(\App\Support\Crm\DeliveryKanban::STAGES as $code=>$label)
<div class="border rounded p-2 mr-2 flex-shrink-0 {{ $delivery->status===$code?'bg-light border-primary':'' }}" style="min-width:145px">
<strong class="small">{{ $label }}</strong>
@if($delivery->status===$code)<div class="card p-2 mt-2 mb-0"><strong>{{ $delivery->title }}</strong><small>Project #{{ $delivery->id }}</small><small>{{ $delivery->due_date ?? 'Deadline not set' }}</small></div>@endif
</div>
@endforeach
</div>
</div>
<h6>Onboarding and delivery tasks</h6>
<div class="table-responsive"><table class="table table-sm table-bordered table-striped"><thead><tr><th>Task</th><th>Assigned employee</th><th>Due date</th><th>Status</th></tr></thead>
<tbody>@forelse($agencyProject['tasks'] as $task)
<tr><td>{{ $task->title }}</td><td>{{ $task->assignee?->name ?? 'Unassigned' }}</td><td>{{ $task->due_date?->format('d-M-Y') ?? 'Not set' }}</td><td>{{ ucfirst(str_replace('_',' ',$task->status)) }}</td></tr>
@empty<tr><td colspan="4" class="text-muted">No authorized tasks to display.</td></tr>@endforelse</tbody></table></div>
@can('read employee task')<a class="btn btn-outline-primary btn-sm" href="{{ route('employee-tasks.index',['search'=>'Agency project #'.$delivery->id]) }}">Open Employee Tasks</a>@endcan
@endif
</section>
