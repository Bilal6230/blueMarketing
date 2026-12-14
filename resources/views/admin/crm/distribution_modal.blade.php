<div class="modal fade" id="crm-distribution" tabindex="-1"><div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title">Automatic Lead Distribution</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
<div class="modal-body">
<p class="small text-muted">Only newly created external leads use these rules. Repeat inquiries preserve ownership. Form rules take precedence over campaign, connector, platform and department rules; newest rule wins a tie. Unavailable members are skipped.</p>
<div id="crm-distribution-state" role="status"></div>
<form id="crm-distribution-form" action="{{ route('crm.distribution.store') }}" novalidate data-ajax="off">@csrf
<input type="hidden" name="request_key">
<div class="row">
<div class="form-group col-md-4"><label>Rule name *</label><input name="name" class="form-control" required maxlength="100"></div>
<div class="form-group col-md-4"><label>Mode *</label><select name="mode" class="form-control"><option value="percentage">Percentage</option><option value="round_robin">Round Robin</option><option value="combined">Weighted Round Robin</option></select></div>
<div class="form-group col-md-4"><label>Platform</label><select name="platform" class="form-control"><option value="">Any</option><option value="facebook">Facebook</option><option value="instagram">Instagram</option><option value="meta">Meta (any)</option><option value="website">Website</option></select></div>
<div class="form-group col-md-4"><label>Source connector</label><select name="connector" class="form-control"></select></div>
<div class="form-group col-md-4"><label>Campaign ID</label><input name="campaign_id" class="form-control"></div>
<div class="form-group col-md-4"><label>Form ID</label><input name="form_id" class="form-control"></div>
<div class="form-group col-md-4"><label>Department</label><select name="department" class="form-control"></select></div>
<div class="form-group col-md-4"><label>Starts at *</label><input name="starts_at" type="datetime-local" class="form-control" required value="{{ now()->format('Y-m-d\TH:i') }}"></div>
<div class="form-group col-md-4"><label>Ends at (optional)</label><input name="ends_at" type="datetime-local" class="form-control"></div>
<div class="form-group col-md-4"><label>Fallback employee</label><select name="fallback_id" class="form-control"></select></div>
</div>
<div class="row">
<div class="form-group col-md-4"><label>Business type (optional)</label><select name="business_type" class="form-control"></select></div>
<div class="form-group col-md-4"><label>Service category</label><input name="service_category" class="form-control" maxlength="100" placeholder="e.g. Residential sales"></div>
<div class="form-group col-md-4"><label>Required skills (comma-separated)</label><input name="required_skills" class="form-control" maxlength="500" placeholder="sales, urdu"></div>
<div class="form-group col-md-4"><label>No skilled employee</label><select name="skill_fallback" class="form-control"><option value="hold">Hold for retry</option><option value="existing">Allow configured fallback</option></select></div>
</div>
<p class="small text-muted">Skill codes are configured per rule and employee. All required skills must match. Business type comes from the saved connector, not incoming customer text. Business-type-specific rules outrank other scopes. Fallback can bypass skills only when explicitly enabled.</p>
<div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr><th>Employee</th><th>Allocation (%)</th><th>Employee skills</th><th>Action</th></tr></thead><tbody id="crm-distribution-members"></tbody></table></div>
<div class="d-flex align-items-center mb-3"><button type="button" class="btn btn-outline-primary btn-sm" id="crm-distribution-add">Add employee</button><span id="crm-distribution-total" class="ml-3"></span></div>
<button type="submit" class="btn btn-primary">Save rule</button>
</form><hr><h6>Rules and allocation totals</h6><div id="crm-distribution-rules"></div><hr><h6>Assignment history</h6><div id="crm-distribution-history"></div>
</div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Close</button></div></div></div></div>