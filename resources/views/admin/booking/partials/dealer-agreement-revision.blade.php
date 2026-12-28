@php($pending=collect($history)->first(fn($entry)=>!$entry['decision']))
@php($active=$booking->lifecycle_status==='approved'&&$booking->status==='active'&&(string)$booking->cancel_status==='0'&&!$booking->cancel_posted_at)
<div class="row mb-3"><div class="col-md-6"><small>Dealer</small><h5>{{ $agreement->dealer_name }}</h5></div><div class="col-md-6"><small>Current agreed commission</small><h5>Rs. {{ number_format($agreement->agreed_amount,2) }}</h5></div><div class="col-md-6"><small>Current terms</small><p>{{ ucfirst($agreement->commission_type) }} / {{ $agreement->basis }} / {{ $agreement->percentage??'—' }}</p></div><div class="col-md-6"><small>Sale value / discount</small><p>{{ $booking->total_price }} / {{ $booking->dicount_value }}</p></div></div>
@if($active && !$pending && auth()->user()->can('request dealer agreement revision'))
<form class="revision-form" action="{{ route('booking.dealer-revisions.store',$agreement->id) }}" method="POST" enctype="multipart/form-data">
@csrf
<input type="hidden" name="expected_version" value="{{ $version }}">
<h6>Request new commission terms</h6><div class="row"><div class="form-group col-md-4"><label>Commission type</label><select class="form-control" name="commission_type"><option value="fixed" @selected($agreement->commission_type==='fixed')>Fixed</option><option value="percentage" @selected($agreement->commission_type==='percentage')>Percentage</option></select></div>
<div class="form-group col-md-4"><label>Basis</label><select class="form-control" name="basis"><option value="fixed" @selected($agreement->basis==='fixed')>Fixed</option><option value="before_discount" @selected($agreement->basis==='before_discount')>Before discount</option><option value="after_discount" @selected($agreement->basis==='after_discount')>After discount</option></select></div>
<div class="form-group col-md-4 revision-fixed"><label>Amount</label><input class="form-control" type="number" name="amount" min="0" max="999999999999.99" step=".01" value="{{ $agreement->agreed_amount }}"></div><div class="form-group col-md-4 revision-percentage"><label>Percentage</label><input class="form-control" type="number" name="percentage" min="0" max="100" step=".0001" value="{{ $agreement->percentage }}"></div></div>
<div class="form-group"><label>Reason for revision</label><textarea class="form-control" name="reason" required maxlength="2000" rows="2"></textarea></div><div class="form-group"><label>Supporting attachment (optional, PDF/JPG/PNG)</label><input class="form-control" type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png"></div><div class="revision-error text-danger" role="alert"></div><button type="submit" class="btn btn-primary btn-sm">Submit for approval</button></form>
@endif
<hr><h6>Revision history</h6>
@foreach($initial ?? [] as $origin)
<div class="border rounded p-3 mb-2">
<strong>Initial agreement</strong>
<p class="mb-1">Agreed commission: {{ $origin->new_values['terms']['agreed_amount'] ?? '—' }}</p>
<p class="mb-0">Recorded by {{ $actors[$origin->user_id] ?? 'Unavailable user' }} · {{ $origin->created_at }} · {{ $origin->reason }}</p>
</div>
@endforeach
@forelse(array_reverse($history) as $entry)
@php($event=$entry['request'])
@php($decision=$entry['decision'])
<div class="border rounded p-3 mb-2 revision-history"><strong>Request #{{ $event->id }} — {{ $decision?($decision->operation===\App\Services\Booking\DealerAgreementRevision::APPROVE?'Approved':'Rejected'):'Pending' }}</strong>
<p class="mb-1">Original: {{ $event->old_values['agreed_amount'] }} | Proposed: {{ $event->new_values['terms']['agreed_amount'] }} ({{ $event->new_values['terms']['commission_type'] }}, {{ $event->new_values['terms']['basis'] }}, {{ $event->new_values['terms']['percentage']??'—' }})</p>
<p class="mb-1">Requested by {{ $actors[$event->user_id] ?? 'Unavailable user' }} · {{ $event->created_at }} · {{ $event->reason }}</p>
@if(!empty($event->new_values['attachment']))
<a href="{{ route('booking.dealer-revisions.attachment',[$agreement->id,$event->id]) }}">Download supporting attachment</a>
@endif
@if($decision)
<p class="mb-0">Decision by {{ $actors[$decision->user_id] ?? 'Unavailable user' }} · {{ $decision->created_at }} · {{ $decision->reason }}</p>
@elseif(auth()->user()->can('approve dealer agreement revision'))
<form class="revision-form mt-2" method="POST" action="{{ route('booking.dealer-revisions.decide',[$agreement->id,$event->id]) }}">
@csrf
<div class="form-group"><label>Decision</label><select name="action" class="form-control">
@if($active && (int)auth()->id() !== (int)$event->user_id)
<option value="approve">Approve</option>
@endif
<option value="reject">Reject</option></select></div><div class="form-group"><label>Decision reason</label><textarea class="form-control" name="reason" required maxlength="2000" rows="2"></textarea></div><div class="revision-error text-danger" role="alert"></div><button class="btn btn-primary btn-sm" type="submit">Save decision</button>
</form>
@endif
</div>
@empty
@if(empty($initial))<p class="text-muted">No recorded revision history. Initial historical terms may not have a source audit.</p>@endif
@endforelse
