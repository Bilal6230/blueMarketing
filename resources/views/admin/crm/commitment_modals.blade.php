@if(($commitments ?? null)!==null && $user->can('create calllog') && \App\Support\Crm\LeadRecordAccess::allows($user,$data,'follow_up'))
<div class="modal fade" id="crm-commitment-add" tabindex="-1" aria-labelledby="crm-commitment-add-title" aria-hidden="true">
<div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
<form id="crm-commitment-create-form" method="POST" action="{{ route('crm.commitments.store',$data->id) }}" data-ajax="off" novalidate>
<div class="modal-header"><h5 class="modal-title" id="crm-commitment-add-title">New Commitment</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body">@csrf
<input type="hidden" name="request_key" value="{{ old('request_key',(string)\Illuminate\Support\Str::uuid()) }}">
<div class="row">
<div class="form-group col-md-6"><label>Promise amount</label><input name="amount" type="number" min="0.01" step="0.01" max="999999999999.99" required class="form-control" value="{{ old('amount') }}"></div>
<div class="form-group col-md-6"><label>Promised date and time ({{ config('app.timezone') }})</label><input name="due_at" type="datetime-local" required class="form-control" value="{{ old('due_at') }}"></div>
<div class="form-group col-md-6"><label>Employee reminder</label><select name="offset" class="form-control">@foreach([0=>'At due time',60=>'1 hour before',1440=>'1 day before',4320=>'3 days before'] as $offset=>$label)<option value="{{ $offset }}" @selected((string)old('offset','60')===(string)$offset)>{{ $label }}</option>@endforeach</select></div>
<div class="form-group col-md-6"><label>Contact method</label><select name="method" class="form-control">@foreach(['call','meeting','email','whatsapp','other'] as $method)<option value="{{ $method }}" @selected(old('method')===$method)>{{ ucfirst($method) }}</option>@endforeach</select></div>
<div class="form-group col-md-6"><label>Customer response</label><textarea name="response" maxlength="1000" required class="form-control">{{ old('response') }}</textarea></div>
<div class="form-group col-md-6"><label>Next action</label><textarea name="next_action" maxlength="500" required class="form-control">{{ old('next_action') }}</textarea></div>
</div>

</div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save commitment</button></div>
</form></div></div></div>
<div class="modal fade" id="crm-commitment-close-modal" tabindex="-1" aria-labelledby="crm-commitment-close-title" aria-hidden="true">
<div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
<form id="crm-commitment-close-form" method="POST" data-ajax="off" novalidate>
<div class="modal-header"><h5 class="modal-title" id="crm-commitment-close-title">Close Commitment</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body">@csrf
<div class="form-group"><label>Outcome</label><select name="outcome" required class="form-control"><option value="contacted">Contacted / follow-up completed</option><option value="cancelled">Cancelled</option></select></div>
<div class="form-group"><label>Closure reason</label><textarea name="reason" required maxlength="500" class="form-control"></textarea><small class="text-muted">This is not payment confirmation.</small></div>
</div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Close commitment</button></div>
</form></div></div></div>
@endif
