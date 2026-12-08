@php
    $linked=$pendingByDraft->get($draft->id,collect());
    $canLink=in_array($draft->lifecycle_status,['draft','returned'],true);
    $canRelease=in_array($draft->lifecycle_status,['draft','returned','rejected'],true);
@endphp
<div class="modal fade draft-bank-modal" id="draft-bank-{{ $draft->id }}" tabindex="-1" role="dialog" aria-labelledby="draft-bank-title-{{ $draft->id }}">
<div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="draft-bank-title-{{ $draft->id }}">Pending Bank Instruments — {{ $draft->draft_number }}</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body">
<p class="small text-muted">Linking reserves an incoming instrument for this draft only. It does not create a voucher or count as an advance. Confirm online transactions or clear cheques in Bank Management, then use Advance Payments to post the verified amount.</p>
@if($canLink)
<form method="POST" novalidate action="{{ route('booking.drafts.bank-attribution',$draft->id) }}" class="draft-bank-form">
@csrf
<input type="hidden" name="action" value="link">
<div class="draft-fields-grid">
<div class="form-group"><label>Payment method</label><select name="method" class="form-control draft-bank-method" required><option value="online">Pending Online</option><option value="cheque">Received / Deposited Cheque</option></select></div>
<div class="form-group"><label>Pending instrument</label><select name="instrument_id" class="form-control draft-bank-source" required><option value="">Select instrument</option></select></div>
<div class="form-group"><label>Instrument amount</label><input class="form-control draft-bank-amount" readonly></div>
<div class="form-group"><label>Reason / reference</label><input name="reason" class="form-control" required maxlength="300"></div>
</div>
<div class="d-flex justify-content-between align-items-center mt-2"><small class="text-muted draft-bank-message" aria-live="polite"></small><button type="submit" class="btn btn-primary btn-sm" disabled>Link instrument</button></div>
</form>
@endif
<h6 class="mt-3">Linked instruments ({{ $linked->count() }})</h6>
<div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr><th>Method</th><th>Reference</th><th>Amount</th><th>Current bank status</th><th>Next step</th></tr></thead><tbody>
@forelse($linked as $item)
<tr><td>{{ ucfirst($item['method']) }}</td><td>{{ $item['reference'] }}</td><td>{{ $item['amount']??'Unavailable' }}</td><td>{{ ucfirst($item['current_status']) }}</td><td>{{ in_array($item['current_status'],['confirmed','cleared'],true)?'Post through Advance Payments':($item['current_status']==='missing'?'Reconciliation required':'Resolve in Bank Management or release') }}</td></tr>
@empty<tr><td colspan="5" class="text-center text-muted">No linked instruments.</td></tr>@endforelse
</tbody></table></div>
@if($canRelease && $linked->isNotEmpty())
<form method="POST" novalidate action="{{ route('booking.drafts.bank-attribution',$draft->id) }}" class="draft-bank-form draft-bank-release">
@csrf
<input type="hidden" name="action" value="release">
<input type="hidden" name="method">
<input type="hidden" name="instrument_id">
<div class="draft-fields-grid">
<div class="form-group"><label>Instrument to release</label><select class="form-control draft-bank-release-choice" required><option value="">Select linked instrument</option>@foreach($linked as $item)<option value="{{ $item['method'] }}:{{ $item['instrument_id'] }}">{{ ucfirst($item['method']) }} — {{ $item['reference'] }}</option>@endforeach</select></div>
<div class="form-group"><label>Release reason</label><input name="reason" class="form-control" required maxlength="300"></div>
<div class="d-flex align-items-end"><button type="submit" class="btn btn-outline-danger btn-sm" disabled>Release instrument</button></div>
</div>
<small class="text-muted">Release removes the booking reservation only; it does not change the instrument's bank status.</small>
</form>
@endif
</div><div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Close</button></div>
</div></div></div>
