<div class="row mb-3"><div class="col-md-6"><small>Booking / Plot</small><div>{{ $row->final_booking_number??$row->booking_id }} / {{ $row->plot_name }}</div></div><div class="col-md-6"><small>Dealer</small><div>{{ $row->dealer_name }}</div></div></div>
@if(!empty($evidence['blocker']))
<div class="alert alert-warning">Eligibility cannot be fully verified. {{ str_replace('_',' ',$evidence['blocker']) }}. Missing values are not zero.</div>
@endif
<div class="row">
@foreach(['sale'=>'Net sale amount','paid'=>'Confirmed recovery','threshold'=>'Frozen recovery threshold (%)','agreed'=>'Agreed commission','eligible'=>'Eligible commission','approved'=>'Approved CV','pending'=>'Pending reservations','available'=>'Available commission','excess'=>'Excess commitment'] as $key=>$label)
@php
$value=$evidence[$key]??($key==='agreed'?$row->agreed_amount:null);
@endphp
<div class="col-md-4 mb-3"><div class="border rounded p-2"><small>{{ $label }}</small><div class="font-weight-bold">{{ $value===null?'—':number_format((float)$value,$key==='threshold'?4:2) }}</div></div></div>
@endforeach
</div>
<p><strong>Eligibility state:</strong> {{ $evidence['state'] }}</p>
<p class="text-muted">Eligibility = agreed commission × confirmed recovery ÷ (net sale × frozen threshold / 100), capped at agreed commission. Available = eligible less approved and pending commitments, floored at zero. Excess is reported separately.</p>
@foreach(['receipt_ids'=>'Counted PPR receipt IDs','approved_detail_ids'=>'Approved CV detail IDs','pending_detail_ids'=>'Pending CV detail IDs','unattributed_detail_ids'=>'Unattributed CV detail IDs','excluded_detail_ids'=>'Excluded CV detail IDs'] as $key=>$label)
@if(array_key_exists($key,$evidence))
<div class="mb-2"><strong>{{ $label }}:</strong> {{ count($evidence[$key])?implode(', ',$evidence[$key]):'None' }}</div>
@endif
@endforeach
@foreach(['excluded_pending_ids'=>'Pending receipt IDs','excluded_returned_ids'=>'Returned receipt IDs','excluded_bounced_ids'=>'Bounced receipt IDs'] as $key=>$label)
@if(array_key_exists($key,$evidence['recovery_evidence']??[]))
<div class="mb-2"><strong>{{ $label }}:</strong> {{ count($evidence['recovery_evidence'][$key])?implode(', ',$evidence['recovery_evidence'][$key]):'None' }}</div>
@endif
@endforeach
