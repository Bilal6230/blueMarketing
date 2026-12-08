@php
$advance=$draftReviewBalances[$draft->id];
$history=$draftAdvanceHistory->get($draft->id,collect());
$canReceive=in_array($draft->lifecycle_status,['draft','returned'],true) && auth()->user()->can('finance cr create');
$canRefund=in_array($draft->lifecycle_status,['draft','returned','rejected'],true) && auth()->user()->can('finance dr create');
$remaining=$advance['amount']===null?'0.00':bcsub((string)$draft->total_price,$advance['amount'],2);
@endphp
<div class="modal fade draft-advance-modal" id="draft-advance-{{ $draft->id }}" tabindex="-1" role="dialog" aria-labelledby="advance-title-{{ $draft->id }}">
<div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="advance-title-{{ $draft->id }}">Advance Payments — {{ $draft->draft_number }}</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body">
<div class="draft-fields-grid mb-3">
@foreach(['Sale amount'=>$draft->total_price,'Planned advance'=>$draft->agreement_details['payment_plan']['advance']??'0.00','Verified net advance'=>$advance['amount']??'Unavailable','Remaining receivable capacity'=>$advance['amount']===null?'Unavailable':$remaining] as $label=>$value)
<div class="draft-price-summary"><small class="text-muted d-block">{{ $label }}</small><strong>{{ $value }}</strong></div>
@endforeach
</div>
@if($advance['error'])<div class="alert alert-warning">{{ $advance['error'] }}</div>@endif
@if(!$advance['error'] && ($canReceive||$canRefund))
<form method="POST" novalidate action="{{ route('booking.drafts.advance',$draft->id) }}" class="draft-advance-form" data-booking-id="{{ $draft->id }}" data-receipt-limit="{{ $remaining }}" data-refund-limit="{{ $advance['amount'] }}">
@csrf
<input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}">
<div class="draft-fields-grid">
<div class="form-group"><label>Transaction</label><select name="kind" class="form-control draft-kind" required>
@if($canReceive && bccomp($remaining,'0',2)>0)<option value="receipt">Advance Receipt (CR)</option>@endif
@if($canRefund && bccomp($advance['amount'],'0',2)>0)<option value="refund">Advance Refund (DR)</option>@endif
</select></div>
<div class="form-group"><label>Payment method</label><select name="method" class="form-control draft-method"><option value="cash">Cash</option><option value="online">Verified Online</option><option value="cheque">Cleared Cheque</option></select></div>
<div class="form-group"><label>Amount</label><input name="amount" type="number" min="0.01" step="0.01" required class="form-control"></div>
<div class="form-group"><label>Available after transaction</label><input class="form-control draft-after" readonly aria-label="Available after transaction"></div>
<div class="form-group"><label>Voucher date</label><input name="date" type="date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" required class="form-control"></div>
<div class="form-group draft-source-group" hidden><label>Verified source</label><select name="instrument_id" class="form-control draft-instrument" disabled hidden><option value="">Select verified source</option></select></div>
<div class="form-group draft-source-group draft-source-info" hidden><label>Source remaining</label><input readonly class="form-control draft-source-remaining"></div>
<div class="form-group draft-source-group draft-source-info" hidden><label>Bank / clearance date</label><input readonly class="form-control draft-source-bank"></div>
<div class="form-group"><label>Reason / reference</label><input name="reason" maxlength="300" required class="form-control"></div>
</div>
<div class="d-flex justify-content-between align-items-center mt-2"><small class="text-muted draft-source-message" aria-live="polite">Only posted movements count toward verified advances.</small><button type="submit" class="btn btn-primary btn-sm">Post advance transaction</button></div>
</form>
@endif
<h6 class="mt-3">Advance transaction history</h6>
@if($advance['error'])<p class="text-warning small">Recorded history is not currently reconciled; do not treat it as a verified balance.</p>@endif
<div class="table-responsive"><table class="table table-bordered table-sm"><thead><tr><th>Date</th><th>Type</th><th>Method</th><th>Amount</th><th>Balance after</th><th>Reference</th><th>Reason</th></tr></thead><tbody>
@forelse($history as $event)
<tr><td>{{ $event->new_values['date']??'—' }}</td><td>{{ $event->operation==='draft_receipt'?'CR Receipt':'DR Refund' }}</td><td>{{ ucfirst($event->new_values['method']??'cash') }}</td><td>{{ $event->new_values['amount']??'—' }}</td><td>{{ $event->new_values['balance']??'—' }}</td><td>{{ $event->new_values['reference']??'—' }}</td><td>{{ $event->reason }}</td></tr>
@empty<tr><td colspan="7" class="text-center text-muted">No advance transactions recorded.</td></tr>@endforelse
</tbody></table></div>
</div><div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Close</button></div>
</div></div></div>
