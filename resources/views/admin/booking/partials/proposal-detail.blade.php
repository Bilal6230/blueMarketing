@php($snapshot=$proposal->snapshot ?? [])
@php($price=$snapshot['pricing'] ?? [])
@php($plan=$snapshot['payment_schedule'] ?? [])
<div class="alert alert-info">Nonbinding proposal — not a reservation, booking or payment receipt.</div>
<div class="row">
@foreach(['Proposal'=>$proposal->number(),'Status'=>ucfirst($proposal->status),'Valid until'=>$proposal->valid_until?->toDateString(),'Customer'=>$snapshot['buyer']['name']??'—','Plot'=>$snapshot['plot']['name']??'—','Size'=>$snapshot['plot']['size']??'—','Rate'=>$price['plot_rate']??'—','Base amount'=>$price['base_amount']??'—','Other charges'=>$snapshot['other_charges']??'0.00','Discount'=>$price['discount']??'0.00','Total'=>$proposal->total_price,'Planned advance'=>$plan['advance']??'0.00'] as $label=>$value)
<div class="col-md-3 col-sm-6 mb-3"><small class="text-muted d-block">{{ $label }}</small><strong>{{ $value }}</strong></div>
@endforeach
</div>
@if(empty($snapshot['availability_at_creation']))
<div class="alert alert-warning">Plot was unavailable at proposal creation. Availability must be checked again before conversion.</div>
@else
<p class="text-muted">Plot was available at proposal creation. This does not guarantee current availability.</p>
@endif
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
