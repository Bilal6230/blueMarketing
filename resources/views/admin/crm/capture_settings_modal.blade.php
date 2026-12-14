<div class="modal fade" id="crm-capture-settings" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title">Lead Integrations — Meta / Website</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
<div class="modal-body">
<div id="crm-capture-state" class="alert alert-info" role="status"></div>
<div class="form-group"><label>Saved connector</label><select id="crm-capture-existing" class="form-control"><option value="">New connector</option></select></div>
<form id="crm-capture-form" action="{{ route('crm.capture.save') }}" novalidate data-ajax="off">@csrf
<div class="row">
<div class="form-group col-md-4"><label>Connector key *</label><input name="key" class="form-control" maxlength="64" required></div>
<div class="form-group col-md-4"><label>Platform *</label><select name="kind" class="form-control"><option value="website">Website</option><option value="meta">Meta</option></select></div>
<div class="form-group col-md-4"><label>Status</label><select name="enabled" class="form-control"><option value="0">Disabled</option><option value="1">Enabled</option></select></div>
<div class="form-group col-md-4"><label>Primary Owner *</label><select name="owner_id" class="form-control" required></select></div>
<div class="form-group col-md-4"><label>Business type</label><select name="business_type" class="form-control"></select></div>
<div class="form-group col-md-4"><label>Area *</label><select name="area_id" class="form-control" required></select></div>
<div class="form-group col-md-4"><label>Default gender *</label><input name="gender" class="form-control" required></div>
<div class="form-group col-md-4"><label>Default lead type ID *</label><input name="lead_type" type="number" min="1" class="form-control" required></div>
<div class="form-group col-md-4"><label>Default office address *</label><input name="office_address" class="form-control" required></div>
<div class="form-group col-md-12 crm-capture-website"><label>Website signing secret (32+ characters; blank keeps saved secret)</label><input name="secret" type="password" autocomplete="new-password" class="form-control"></div>
<div class="form-group col-md-12 crm-capture-meta"><label>Meta access token (blank keeps saved token)</label><input name="access_token" type="password" autocomplete="new-password" class="form-control"></div>
@foreach(['page_id'=>'Facebook Page','instagram_id'=>'Instagram account','ad_account_id'=>'Ad Account','campaign_id'=>'Campaign','form_id'=>'Instant Form'] as $name=>$label)
<div class="form-group col-md-4 crm-capture-meta"><label>{{ $label }} ID</label><input name="{{ $name }}" class="form-control"></div>
@endforeach
</div>
<h6>Field mapping (external field names)</h6><div class="row">
@foreach(\App\Support\Crm\CaptureSettings::FIELDS as $name)
<div class="form-group col-md-4"><label>{{ ucfirst(str_replace('_',' ',$name)) }}</label><input name="mapping[{{ $name }}]" class="form-control" @if(in_array($name,['first_name','last_name','phone_number'])) required @endif></div>
@endforeach
</div><button type="submit" class="btn btn-primary">Save connector</button></form>
<hr><h6>Meta discovery — saved token</h6>
<div class="row"><div class="col-md-5"><select id="crm-capture-resource" class="form-control">
<option value="pages">Facebook Pages</option><option value="instagram">Instagram account</option><option value="accounts">Ad Accounts</option><option value="campaigns">Campaigns</option><option value="forms">Instant Forms</option><option value="fields">Form fields</option></select></div>
<div class="col-md-3"><button type="button" id="crm-capture-discover" class="btn btn-outline-primary">Discover</button></div></div>
<div id="crm-capture-results" class="mt-2"></div>
<hr><h6>Test mapping (no lead creation)</h6>
<textarea id="crm-capture-sample" class="form-control" rows="3" placeholder='{"first_name":"Test","last_name":"Lead","phone":"03000000000"}'></textarea>
<button id="crm-capture-preview" type="button" class="btn btn-outline-primary mt-2">Preview test</button><pre id="crm-capture-preview-result" class="mt-2"></pre>
<hr><h6>Capture receipts and pending retries</h6><div id="crm-capture-events" aria-live="polite"></div>
</div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Close</button></div></div></div></div>