<div class="modal fade" id="crm-delegation-modal" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title">Temporary lead delegation</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
<div class="modal-body"><div id="crm-delegation-list" data-url="{{ route('crm.delegations.index') }}" aria-live="polite"></div>
@if((int)$data->primary_owner_id===(int)$user->id && $user->can('update lead'))
<form id="crm-delegation-form" action="{{ route('crm.delegations.store') }}" novalidate>@csrf
<input type="hidden" name="request_key">
<div class="row"><div class="form-group col-md-6"><label>Employee</label><select class="form-control" name="employee_id"><option value="">Select employee</option>@foreach(\App\Models\User::where('project_id',$data->project_id)->where('status_id',1)->whereNull('deleted_at')->where('id','!=',$user->id)->orderBy('name')->get() as $employee)
@if($employee->can('read lead'))
<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endif @endforeach
</select></div>
<div class="form-group col-md-6"><label>Access level</label><select class="form-control" name="level">@foreach(\App\Support\Crm\LeadRecordAccess::LEVELS as $level)<option value="{{ $level }}">{{ ucfirst(str_replace('_',' ',$level)) }}</option>@endforeach
</select></div>
<div class="form-group col-md-12"><label>Lead scope</label><select name="scope" class="form-control"><option value="selected">Selected leads</option><option value="all">All currently owned leads</option></select></div>
<div class="form-group col-md-12" id="crm-delegation-selected"><label>Selected leads</label><select name="lead_ids[]" multiple class="form-control" data-ts-removable>@foreach(\App\Models\Lead::where('project_id',$data->project_id)->where('primary_owner_id',$user->id)->where('is_active',1)->orderBy('id')->get(['id','first_name','last_name']) as $lead)<option value="{{ $lead->id }}" @selected((int)$lead->id===(int)$data->id)>#{{ $lead->id }} — {{ $lead->first_name }} {{ $lead->last_name }}</option>@endforeach
</select></div>
<div class="form-group col-md-6"><label>Starts at (application time)</label><input class="form-control" type="datetime-local" name="starts_at" value="{{ now()->format('Y-m-d\TH:i') }}"></div>
<div class="form-group col-md-6"><label>Ends at (application time)</label><input class="form-control" type="datetime-local" name="ends_at"></div></div>
<button class="btn btn-primary" type="submit">Grant delegation</button></form>
@endif
</div><div class="modal-footer"><button class="btn btn-default" data-dismiss="modal">Close</button></div></div></div></div>