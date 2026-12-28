@php($snapshot=$proposal->snapshot ?? [])
@php($price=$snapshot['pricing'] ?? [])
@php($plan=$snapshot['payment_schedule'] ?? [])
<div class="alert alert-info">Nonbinding proposal — not a reservation, booking or payment receipt.</div>
<div class="row">
@foreach(['Proposal'=>$proposal->number(),'Status'=>ucfirst(\App\Services\Booking\ProposalLifecycle::status($proposal)),'Valid until'=>$proposal->valid_until?->toDateString(),'Customer'=>$snapshot['buyer']['name']??'—','Sales Employee'=>$snapshot['sales_employee']['name']??'Not attributed','Plot'=>$snapshot['plot']['name']??'—','Size'=>$snapshot['plot']['size']??'—','Rate'=>$price['plot_rate']??'—','Base amount'=>$price['base_amount']??'—','Park-facing charge'=>$price['park_charge']??'0.00','Corner charge'=>$price['corner_charge']??'0.00','Other charges'=>$snapshot['other_charges']??'0.00','Discount'=>$price['discount']??'0.00','Total'=>$proposal->total_price,'Planned advance'=>$plan['advance']??'0.00'] as $label=>$value)
<div class="col-md-3 col-sm-6 mb-3"><small class="text-muted d-block">{{ $label }}</small><strong>{{ $value }}</strong></div>
@endforeach
</div>
@if(empty($snapshot['availability_at_creation']))
<div class="alert alert-warning">Plot was unavailable at proposal creation. Availability must be checked again before conversion.</div>
@else
<p class="text-muted">Plot was available at proposal creation. This does not guarantee current availability.</p>
@endif
<p>Current plot status: <span class="badge {{ $plotStatus==='Available'?'badge-success':'badge-warning' }}">{{ $plotStatus }}</span></p>
@if(!empty($snapshot['proposal_terms']))<h6>Proposal terms</h6><p style="white-space:pre-wrap;overflow-wrap:anywhere">{{ $snapshot['proposal_terms'] }}</p>@endif
<h6>Payment schedule</h6>
<div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr><th>Payment</th><th>Due date</th><th>Amount</th></tr></thead><tbody>
@foreach($plan['regular']??[] as $row)
<tr><td>Installment {{ $loop->iteration }}</td><td>{{ $row['date'] }}</td><td>{{ $row['amount'] }}</td></tr>
@endforeach
@foreach($plan['additional']??[] as $row)
<tr><td>{{ $row['name'] }}</td><td>{{ $row['date'] }}</td><td>{{ $row['amount'] }}</td></tr>
@endforeach
</tbody></table></div>
@if(isset($plan['exception']))
<div class="alert alert-warning">Schedule exception: {{ $plan['exception']['reason'] ?? 'Approved exception' }} (difference: {{ $plan['exception']['difference'] ?? '—' }})</div>
@endif

<hr>
<h6>Revision history</h6>
<div class="table-responsive"><table class="table table-bordered table-sm"><thead><tr><th>Version</th><th>Status</th><th>Validity</th><th>Total</th><th></th></tr></thead><tbody>
@foreach($history as $version)
<tr><td>{{ $version->number() }}</td><td>{{ ucfirst(\App\Services\Booking\ProposalLifecycle::status($version)) }}</td><td>{{ $version->valid_until->toDateString() }}</td><td>{{ $version->total_price }}</td><td><button type="button" class="btn btn-outline-primary btn-sm bm-proposal-view" data-url="{{ route('booking.proposals.show',$version->id) }}">View</button></td></tr>
@endforeach
</tbody></table></div>
<h6>Status activity</h6>
<div class="table-responsive"><table class="table table-bordered table-sm"><thead><tr><th>Date</th><th>Action</th><th>Actor ID</th><th>Reason</th></tr></thead><tbody>
@forelse($events as $event)
<tr><td>{{ $event->created_at }}</td><td>{{ ucfirst($event->action) }} ({{ $event->old_status }} → {{ $event->new_status }})</td><td>{{ $event->actor_id }}</td><td>{{ $event->reason }}</td></tr>
@empty
<tr><td colspan="4">No recorded status changes.</td></tr>
@endforelse
</tbody></table></div>
@if(count($actions))
<form class="proposal-transition-form border rounded p-3" action="{{ route('booking.proposals.transition',$proposal->id) }}" method="POST">
@csrf
<input type="hidden" name="expected_version" value="{{ \App\Services\Booking\ProposalWriter::version($proposal) }}">
<div class="proposal-transition-error text-danger" role="alert"></div>
<div class="form-group"><label>Action</label><select name="action" class="form-control" required><option value="">Select action</option>
@foreach($actions as $key=>$label)
<option value="{{ $key }}">{{ $label }}</option>
@endforeach
</select></div>
<div class="form-group proposal-revision-date" style="display:none"><label>New validity date</label><input type="date" name="valid_until" min="{{ now()->toDateString() }}" class="form-control" disabled></div>
<div class="form-group"><label>Reason / customer decision reference</label><textarea name="reason" maxlength="1000" class="form-control" required></textarea></div>
<button type="submit" class="btn btn-primary">Apply action</button>
</form>
@endif

@if($proposal->converted_booking_id)
<div class="alert alert-success">Converted to draft booking ID {{ $proposal->converted_booking_id }}.
@if(config('booking.lifecycle_enabled',false) && auth()->user()->can('read booking'))
<a href="{{ route('booking.workspace',['tab'=>'draft']) }}">Open Draft Bookings</a>
@endif
</div>
@elseif(\App\Services\Booking\ProposalLifecycle::status($proposal)==='accepted' && (int)$history->last()->id===(int)$proposal->id && \App\Services\Booking\ProposalConversion::allowed(auth()->user()))
<form class="proposal-transition-form border rounded p-3 mt-3" method="POST" action="{{ route('booking.proposals.convert',$proposal->id) }}">
@csrf
<input type="hidden" name="expected_version" value="{{ \App\Services\Booking\ProposalWriter::version($proposal) }}">
<h6>Convert to Draft Booking</h6>
<p>This reserves the plot, subject to current availability. No payment receipt or sale posting is created.</p>
<div class="proposal-transition-error text-danger" role="alert"></div>
<div class="form-group"><label>Conversion reason</label><textarea name="reason" maxlength="1000" class="form-control" required></textarea></div>
@if($plotStatus!=='Available')
<p class="text-danger">Conversion unavailable: plot is {{ strtolower($plotStatus) }}. Reopen details after a legitimate availability change.</p>
@endif
<button type="submit" class="btn btn-success" @disabled($plotStatus!=='Available')>Convert to Draft Booking</button>
</form>
@elseif(\App\Services\Booking\ProposalLifecycle::status($proposal)==='accepted' && !config('booking.lifecycle_enabled',false))
<div class="alert alert-warning">Draft booking lifecycle is disabled. Conversion is unavailable.</div>
@endif
