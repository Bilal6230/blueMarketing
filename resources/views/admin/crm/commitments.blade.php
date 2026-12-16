<section aria-label="Reminders and commitments">
@php($mayCommit=$user->can('create calllog') && \App\Support\Crm\LeadRecordAccess::allows($user,$data,'follow_up'))
<div class="d-flex align-items-center justify-content-between mb-2">
<h6 class="text-primary font-weight-bold mb-0">Reminders &amp; Commitments</h6>
@if($mayCommit)<button type="button" class="btn btn-success btn-sm" data-toggle="modal" data-target="#crm-commitment-add"><i class="fas fa-plus"></i> New Commitment</button>@endif
</div>
<p class="small text-muted">Internal employee reminders only. A promise is not a confirmed payment. Customer messaging is on hold.</p>
<div id="crm-commitment-list" class="table-responsive">
<table class="table table-sm table-bordered table-striped mb-0"><thead><tr><th>Commitment</th><th>Promise amount</th><th>Promised date</th><th>Contact</th><th>Reminder</th><th>Response</th><th>Next action</th><th>Status</th><th>Action</th></tr></thead>
<tbody>@forelse($commitments as $commitment)
<tr>
<td>#{{ $commitment['id'] }}</td><td>{{ $commitment['amount'] }}</td>
<td>{{ \Carbon\Carbon::createFromTimestamp($commitment['due_at'],config('app.timezone'))->format('d-M-Y H:i') }}</td>
<td>{{ ucfirst($commitment['method']) }}</td><td>{{ $commitment['offset'] }} min before due
@if(!empty($commitment['reminder_at']))<small class="d-block text-muted">Reminder recorded</small>@endif
@if(!empty($commitment['missed_at']))<small class="d-block text-warning">Overdue notice recorded</small>@endif</td>
<td style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $commitment['response'] }}</td>
<td style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $commitment['next_action'] }}</td>
<td>{{ ucfirst($commitment['status']) }}@if(!empty($commitment['reason']))<small class="d-block text-muted">{{ $commitment['reason'] }}</small>@endif</td>
<td class="blue-actions-cell">@if($mayCommit && in_array($commitment['status'],['Open','Missed'],true))
<button type="button" class="btn btn-outline-primary btn-sm crm-commitment-close" data-url="{{ route('crm.commitments.close',[$data->id,$commitment['id']]) }}" data-blue-action-label="Close commitment" data-blue-action-type="edit">Close</button>@else — @endif</td>
</tr>
@empty<tr><td colspan="9" class="text-muted text-center">No commitments recorded.</td></tr>@endforelse</tbody></table>
</div>
</section>
