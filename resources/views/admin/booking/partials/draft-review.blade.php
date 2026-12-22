@php
    $buyer=$draft->buyer_snapshot ?? \App\Services\Booking\BookingAgreementFields::snapshot($draft->customer);
    $agreement=$draft->agreement_details ?? [];
    $schedule=$draftSchedules->get($draft->id,collect());
    $dealers=$draftDealers->get($draft->id,collect());
    $history=$draftHistory->get($draft->id,collect());
    $pending=$pendingByDraft->get($draft->id,collect());
    $balance=$draftReviewBalances[$draft->id];
    $version=\App\Services\Booking\DraftLifecycle::editVersion($draft);
    $actions=[];
    if(in_array($draft->lifecycle_status,['draft','returned'],true) && auth()->user()->can('create booking')) $actions[]='submit';
    if($draft->lifecycle_status==='submitted' && auth()->user()->can('approve booking draft')) $actions=['approve','return','reject'];
    if(in_array($draft->lifecycle_status,['draft','returned','rejected'],true) && auth()->user()->can('delete booking')) $actions[]='cancel';
@endphp
<div class="modal fade draft-review-modal" id="draft-review-{{ $draft->id }}" tabindex="-1" role="dialog" aria-labelledby="draft-review-title-{{ $draft->id }}">
<div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="draft-review-title-{{ $draft->id }}">Review {{ $draft->draft_number }} — {{ ucfirst($draft->lifecycle_status) }}</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body">
<div class="draft-fields-grid mb-3">
@foreach(['Net sale'=>$draft->total_price,'Verified net advance'=>$balance['amount'] ?? 'Unavailable','Scheduled total'=>number_format((float)$schedule->sum('amount'),2)] as $label=>$value)
<div class="border rounded p-3"><small class="text-muted d-block">{{ $label }}</small><strong>{{ $value }}</strong></div>
@endforeach
</div>
@if($balance['error'])<div class="alert alert-warning">{{ $balance['error'] }}</div>@endif
@if($pending->isNotEmpty())<div class="alert alert-warning">Unresolved bank instruments: {{ $pending->count() }}. Resolve them before approval or cancellation.</div>@endif
<ul class="nav nav-tabs bm-booking-tabs" role="tablist">
@foreach(['details'=>'Buyer & Property','pricing'=>'Pricing','schedule'=>'Payment Schedule','dealers'=>'Dealer Agreements','office'=>'Office & Declaration','history'=>'Review History'] as $key=>$label)
<li class="nav-item"><a class="nav-link {{ $loop->first?'active':'' }}" data-toggle="tab" href="#review-{{ $key }}-{{ $draft->id }}" role="tab">{{ $label }}</a></li>
@endforeach
</ul>
<div class="tab-content">
<div class="tab-pane fade show active" id="review-details-{{ $draft->id }}">
<div class="draft-fields-grid">
@foreach(array_merge(['Draft number'=>$draft->draft_number,'Plot'=>$draft->plot?->name,'Plot size'=>$draft->plot_size,'Unit'=>match((string)($draft->agreement_details['sale_rate_unit']??$draft->plot?->unit??'')){'1'=>'Square Feet','2'=>'Marla','3'=>'Kanal',default=>$draft->agreement_details['sale_rate_unit']??$draft->plot?->unit},'Booking date'=>substr((string)$draft->booking_date,0,10)],$buyer) as $key=>$value)
<div><small class="text-muted d-block">{{ ucfirst(str_replace('_',' ',$key)) }}</small><strong>{{ $value ?? '—' }}</strong></div>
@endforeach
</div></div>
<div class="tab-pane fade" id="review-pricing-{{ $draft->id }}"><div class="draft-fields-grid">
@foreach(['Rate'=>$draft->plot_rate,'Park charges'=>$draft->is_park?$draft->park_facing:0,'Corner charges'=>$draft->is_corner?$draft->carner_price:0,'Other charges'=>$agreement['other_charges']['amount']??0,'Other charges reason'=>$agreement['other_charges']['reason']??'—','Gross'=>bcadd((string)$draft->total_price,(string)($draft->dicount_value??0),2),'Discount'=>$draft->dicount_value,'Discount reason'=>$agreement['pricing_discount']['reason']??'—','Net sale'=>$draft->total_price] as $key=>$value)
<div><small class="text-muted d-block">{{ $key }}</small><strong>{{ $value }}</strong></div>
@endforeach
</div></div>
<div class="tab-pane fade" id="review-schedule-{{ $draft->id }}">
<div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr><th>Payment</th><th>Due date</th><th>Amount</th></tr></thead><tbody>
@forelse($schedule as $row)<tr><td>{{ $row->installment_details }}</td><td>{{ substr((string)$row->due_date,0,10) }}</td><td>{{ $row->amount }}</td></tr>@empty<tr><td colspan="3">No saved schedule rows.</td></tr>@endforelse
</tbody></table></div>
<p>Sale less scheduled total: <strong>{{ bcsub((string)$draft->total_price,(string)$schedule->sum('amount'),2) }}</strong></p>
@if(!empty($agreement['payment_plan']['exception_reason']))<p>Schedule exception: {{ $agreement['payment_plan']['exception_reason'] }}</p>@endif
</div>
<div class="tab-pane fade" id="review-dealers-{{ $draft->id }}">
<div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr><th>Dealer</th><th>Type</th><th>Basis</th><th>Percentage</th><th>Agreed amount</th><th>Remarks</th></tr></thead><tbody>
@forelse($dealers as $dealer)<tr><td>{{ $dealer->dealer_name }}</td><td>{{ $dealer->commission_type }}</td><td>{{ $dealer->basis }}</td><td>{{ $dealer->percentage }}</td><td>{{ $dealer->agreed_amount }}</td><td>{{ $dealer->remarks }}</td></tr>@empty<tr><td colspan="6">No dealer agreements.</td></tr>@endforelse
</tbody></table></div></div>
<div class="tab-pane fade" id="review-office-{{ $draft->id }}"><div class="draft-fields-grid">
@foreach(['reference','token_date','remarks','received_by','representative_name','representative_father','representative_cnic','representative_mobile','representative_address','witness1_name','witness1_cnic','witness2_name','witness2_cnic'] as $key)
<div><small class="text-muted d-block">{{ ucfirst(str_replace('_',' ',$key)) }}</small><strong>{{ $agreement[$key] ?? '—' }}</strong></div>
@endforeach
<div><small class="text-muted d-block">Declaration</small><strong>{{ !empty($agreement['declaration'])?'Accepted':'Not accepted' }}</strong></div>
</div></div>
<div class="tab-pane fade" id="review-history-{{ $draft->id }}">
<div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr><th>Date</th><th>By</th><th>From</th><th>To</th><th>Reason</th></tr></thead><tbody>
@forelse($history as $event)<tr><td>{{ $event->created_at }}</td><td>{{ $reviewActors[$event->user_id] ?? 'User #'.$event->user_id }}</td><td>{{ $event->old_values['lifecycle_status'] ?? '—' }}</td><td>{{ ucfirst($event->new_values['lifecycle_status'] ?? '') }}</td><td>{{ $event->reason ?? '—' }}</td></tr>@empty<tr><td colspan="5">No recorded transitions.</td></tr>@endforelse
</tbody></table></div></div>
</div>
</div>
<div class="modal-footer d-block">
@if($actions)
<form method="POST" novalidate action="{{ route('booking.drafts.transition',$draft->id) }}" class="draft-review-form mb-0">
@csrf
<input type="hidden" name="expected_version" value="{{ $version }}">
<div class="draft-fields-grid">
<div><label>Decision</label><select name="action" class="form-control draft-review-action" required><option value="">Select decision</option>
@foreach($actions as $action)
<option value="{{ $action }}" @disabled(in_array($action,['approve','cancel'],true) && ($pending->isNotEmpty() || $balance['error'] || ($action==='cancel' && bccomp((string)($balance['amount']??0),'0',2)>0)))>{{ ['submit'=>'Submit for approval','approve'=>'Approve & finalize','return'=>'Return for correction','reject'=>'Reject','cancel'=>'Cancel draft'][$action] }}</option>
@endforeach
</select></div>
<div><label>Reason / remarks</label><input name="reason" maxlength="1000" class="form-control" placeholder="Required for return, reject or cancel"></div>
<div class="d-flex align-items-end"><button type="submit" class="btn btn-primary">Confirm decision</button></div>
</div>
<p class="small text-muted mb-0 mt-2">Approval posts the final sale. Return/reject retains the plot hold. Cancellation releases the hold only after advances and pending instruments are resolved.</p>
</form>
@endif
<div class="text-right mt-2"><button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Close</button></div>
</div></div></div></div>
