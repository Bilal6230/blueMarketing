<section aria-label="Reminders and commitments">
<h6 class="text-primary font-weight-bold">Reminders &amp; Commitments</h6>
<p class="small text-muted">Internal employee reminders only. A promise is not a receipt or confirmed payment. Customer messaging is on hold.</p>
@php($mayCommit=$user->can('create calllog') && \App\Support\Crm\LeadRecordAccess::allows($user,$data,'follow_up'))
@if($mayCommit)
<details class="border rounded p-3 mb-3" @if($errors->any()) open @endif>
<summary class="font-weight-bold">Record payment commitment</summary>
<form method="POST" action="{{ route('crm.commitments.store',$data->id) }}" data-ajax="off" class="mt-2">
@csrf
<input type="hidden" name="request_key" value="{{ old('request_key',(string)\Illuminate\Support\Str::uuid()) }}">
<div class="row">
<div class="form-group col-md-3"><label>Promise amount</label><input name="amount" type="number" min="0.01" step="0.01" max="999999999999.99" required class="form-control" value="{{ old('amount') }}"></div>
<div class="form-group col-md-3"><label>Promised date and time ({{ config('app.timezone') }})</label><input name="due_at" type="datetime-local" required class="form-control" value="{{ old('due_at') }}"></div>
<div class="form-group col-md-3"><label>Employee reminder</label><select name="offset" class="form-control">@foreach([0=>'At due time',60=>'1 hour before',1440=>'1 day before',4320=>'3 days before'] as $offset=>$label)<option value="{{ $offset }}" @selected((string)old('offset','60')===(string)$offset)>{{ $label }}</option>@endforeach</select></div>
<div class="form-group col-md-3"><label>Contact method</label><select name="method" class="form-control">@foreach(['call','meeting','email','whatsapp','other'] as $method)<option value="{{ $method }}" @selected(old('method')===$method)>{{ ucfirst($method) }}</option>@endforeach</select></div>
<div class="form-group col-md-6"><label>Customer response</label><textarea name="response" maxlength="1000" required class="form-control">{{ old('response') }}</textarea></div>
<div class="form-group col-md-6"><label>Next action</label><textarea name="next_action" maxlength="500" required class="form-control">{{ old('next_action') }}</textarea></div>
</div>
<button class="btn btn-primary btn-sm" type="submit">Save commitment</button>
</form>
</details>
@endif
@forelse($commitments as $commitment)
<details class="border rounded p-2 mb-2">
<summary><strong>Commitment #{{ $commitment['id'] }} · {{ $commitment['amount'] }}</strong> — {{ $commitment['status'] }} · {{ \Carbon\Carbon::createFromTimestamp($commitment['due_at'],config('app.timezone'))->format('d-M-Y H:i') }}</summary>
<div class="small mt-2"><strong>Contact:</strong> {{ $commitment['method'] }} · <strong>Reminder:</strong> {{ $commitment['offset'] }} minutes before due</div>
<div class="small"><strong>Response:</strong> {{ $commitment['response'] }}</div>
<div class="small"><strong>Next action:</strong> {{ $commitment['next_action'] }}</div>
@if(!empty($commitment['reminder_at']))<div class="small">Employee reminder recorded.</div>@endif
@if(!empty($commitment['missed_at']))<div class="small text-warning">Missed commitment notification recorded.</div>@endif
@if(!empty($commitment['reason']))<div class="small">Closure reason: {{ $commitment['reason'] }}</div>@endif
@if($mayCommit && in_array($commitment['status'],['Open','Missed'],true))
<form method="POST" action="{{ route('crm.commitments.close',[$data->id,$commitment['id']]) }}" data-ajax="off" class="mt-2">
@csrf
<div class="row"><div class="col-md-3"><select name="outcome" class="form-control"><option value="contacted">Contacted / follow-up completed</option><option value="cancelled">Cancelled</option></select></div>
<div class="col-md-6"><input name="reason" required maxlength="500" placeholder="Closure reason (not payment confirmation)" class="form-control"></div>
<div class="col-md-3"><button type="submit" class="btn btn-outline-primary btn-sm">Close commitment</button></div></div>
</form>
@endif
</details>
@empty<p class="text-muted">No commitments recorded.</p>@endforelse
</section>
