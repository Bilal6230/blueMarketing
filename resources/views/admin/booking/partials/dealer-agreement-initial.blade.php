<h5>Initial dealer agreement — {{ $booking->final_booking_number??$booking->id }}</h5>
<p class="text-muted">Enter the actual signed commission terms. This authorizes an agreement only; no payment or voucher is posted.</p>
@if(empty($booking->agreement_details['dealer_commission_policy']['threshold']))
<p class="text-danger">This booking has no frozen commission policy. Authorized policy reconciliation is required before creating an agreement.</p>
@elseif($dealers->isEmpty() || $employees->isEmpty())
<p class="text-danger">Configure an active project dealer and authorized employee before creating the agreement.</p>
@else
<form class="revision-form" method="POST" action="{{ route('booking.dealer-revisions.create-initial',$booking->id) }}">@csrf
<input type="hidden" name="expected_version" value="{{ $version }}">
<div class="row">
<div class="form-group col-md-6"><label>Dealer *</label><select name="dealer_id" class="form-control" required><option value="">Select dealer</option>@foreach($dealers as $dealer)<option value="{{ $dealer->id }}" @selected($dealers->count()===1)>{{ $dealer->name }}</option>@endforeach</select></div>
<div class="form-group col-md-6"><label>Decided by *</label><select name="decided_by" class="form-control" required><option value="">Select employee</option>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></div>
<div class="form-group col-md-4"><label>Commission type *</label><select name="commission_type" class="form-control" required><option value="fixed">Fixed</option><option value="percentage">Percentage</option></select></div>
<div class="form-group col-md-4"><label>Calculation basis *</label><select name="basis" class="form-control" required><option value="fixed">Fixed</option><option value="before_discount">Before discount</option><option value="after_discount">After discount</option></select></div>
<div class="form-group col-md-4 revision-fixed"><label>Agreed amount *</label><input type="number" name="amount" class="form-control" min="0.01" step=".01" max="999999999999.99"></div>
<div class="form-group col-md-4 revision-percentage"><label>Commission percentage *</label><input type="number" name="percentage" class="form-control" min=".0001" step=".0001" max="100"></div>
<div class="col-md-12 form-group"><label>Reason / agreement reference *</label><textarea name="reason" class="form-control" maxlength="2000" required></textarea></div>
</div>
<button class="btn btn-primary" type="submit">Authorize agreement</button>
</form>
@endif
