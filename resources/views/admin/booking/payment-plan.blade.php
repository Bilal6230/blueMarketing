@unless($embeddedPlan??false)<div class="tab-pane fade" id="bm-booking-schedule" @if((string)old('project_id')===(string)getSelectedTown() && is_array(old('payment_schedule'))) data-retry-plan="{{ json_encode(old('payment_schedule')) }}" @endif role="tabpanel" aria-labelledby="bm-tab-schedule">@endunless
<div class="card"><div class="card-header"><h3 class="card-title">Agreed Payment Schedule</h3></div><div class="card-body">
<div class="row">
<div class="col-md-3 form-group"><label>Initial Advance</label><input class="form-control" type="number" min="0" step=".01" name="payment_schedule[advance]" id="bm-plan-advance" value="0" required></div>
<div class="col-md-3 form-group"><label>Plan Start Date</label><input class="form-control" type="date" name="payment_schedule[start_date]" id="bm-plan-start" value="{{ date('Y-m-d') }}" required></div>
<div class="col-md-3 form-group"><label>Frequency</label><select class="form-control" name="payment_schedule[frequency]" id="bm-plan-frequency"><option value="1">Monthly</option><option value="3">Three-Monthly</option><option value="6">Six-Monthly</option><option value="12">Annual</option></select></div>
<div class="col-md-3 form-group"><label>First Installment Due Date</label><input type="date" class="form-control" id="bm-plan-first" value="{{ date('Y-m-d') }}"></div>
<div class="col-md-3 form-group"><label>Regular Installments</label><input type="number" class="form-control" min="1" max="240" id="bm-plan-count" value="12" @if(!($embeddedPlan??false)) required @endif></div>
<div class="col-md-3 form-group"><label>Regular Amount (generated)</label><input class="form-control" id="bm-plan-amount" readonly></div>
<div class="col-md-3 form-group"><label>Plan Period</label><input class="form-control" id="bm-plan-period" readonly></div>
<div class="col-md-3 form-group d-flex align-items-end"><button type="button" id="bm-plan-generate" class="btn btn-primary btn-block">Generate Regular Plan</button></div>
</div>
<p class="text-muted small">Advance is scheduled only. Record actual receipts separately through the official payment slip workflow.</p>
<div class="d-flex align-items-center mb-2"><strong class="mr-auto">Regular Installments</strong>@if($embeddedPlan??false)<button type="button" class="btn btn-sm btn-outline-primary bm-plan-add" data-kind="regular">+ Add Row</button>@endif</div>
<div class="table-responsive" style="max-height:220px;overflow:auto"><table class="table table-bordered table-striped mb-2"><thead><tr><th>Due Date</th><th>Amount</th><th>Action</th></tr></thead><tbody id="bm-plan-regular"></tbody></table></div>
<div class="d-flex align-items-center mb-2"><strong class="mr-auto">Additional Payment Schedule</strong><button type="button" class="btn btn-sm btn-outline-primary bm-plan-add" data-kind="additional">+ Add Row</button></div>
<div class="table-responsive" style="max-height:220px;overflow:auto"><table class="table table-bordered table-striped mb-2"><thead><tr><th>Payment Name / Type</th><th>Due Date</th><th>Amount</th><th>Details</th><th>Action</th></tr></thead><tbody id="bm-plan-additional"></tbody></table></div>
@can('approve booking schedule exception')
<div class="form-group mt-2"><label>Authorized Reconciliation Exception (only if difference is nonzero)</label><input class="form-control" name="payment_schedule[exception_reason]" maxlength="1000" placeholder="Reason for approving the unmatched schedule"></div>
@endcan
<div class="row mt-2"><div class="col-md-4">Final Sale Value: <strong id="bm-plan-sale">0.00</strong></div><div class="col-md-4">Scheduled Total: <strong id="bm-plan-total">0.00</strong></div><div class="col-md-4">Unallocated: <strong id="bm-plan-difference">0.00</strong></div></div>
</div></div>@unless($embeddedPlan??false)</div>@endunless
