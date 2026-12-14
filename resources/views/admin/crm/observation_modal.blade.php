<div class="modal fade" id="crm-observations" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title">Manager Observation</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
<div class="modal-body"><p class="text-muted small">Observation grants read-only access to matching active leads. Existing independent operational permissions are unchanged.</p>
<div id="crm-observation-list" aria-live="polite"></div>
@if(auth()->user()->hasRole('superadmin'))
<form id="crm-observation-form" action="{{ route('crm.observations.store') }}" novalidate data-ajax="off">@csrf
<input type="hidden" name="request_key"><div class="row">
<div class="form-group col-md-6"><label>Observer employee *</label><select name="employee_id" class="form-control"><option value="">Select employee</option></select></div>
<div class="form-group col-md-6"><label>Employees to observe</label><select name="employees[]" multiple data-ts-removable class="form-control"></select></div>
<div class="form-group col-md-6"><label>Departments to observe</label><select name="departments[]" multiple data-ts-removable class="form-control"></select></div>
<div class="form-group col-md-6"><label>Businesses to observe</label><select name="businesses[]" multiple data-ts-removable class="form-control"></select></div>
<div class="form-group col-md-12"><label>Reason *</label><textarea name="reason" class="form-control" rows="2" maxlength="1000"></textarea></div></div>
<p class="small text-muted">Any selected scope may match. Revoke an active grant before replacing it.</p><button type="submit" class="btn btn-primary">Grant observation</button></form>
@endif
</div><div class="modal-footer"><button class="btn btn-default" data-dismiss="modal">Close</button></div></div></div></div>