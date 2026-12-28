@php
$details=isset($booking)?($booking->agreement_details??[]):[];
$allowed=auth()->user()->can('update booking agreement')&&(!isset($booking)||auth()->user()->can('update booking'));
@endphp
<div class="tab-pane fade" id="bm-booking-office" role="tabpanel" aria-labelledby="bm-tab-office"><div class="card"><div class="card-header"><h3 class="card-title">Booking / Token & Office Details</h3></div><div class="card-body"><div class="row">
@foreach(['reference'=>'Reference Number','token_date'=>'Token Date','remarks'=>'Other Schedule / Remarks'] as $key=>$label)
<div class="col-md-4 form-group"><label>{{ $label }}</label><input class="form-control" name="agreement[{{ $key }}]" type="{{ $key==='token_date'?'date':'text' }}" value="{{ $details[$key]??'' }}" @disabled(!$allowed)></div>
@endforeach
<div class="col-md-6 form-group"><label>Received By</label><select class="form-control" name="agreement[received_by]" @disabled(!$allowed)><option value="">Select employee</option>@foreach($agreementEmployees??[] as $employee)<option value="{{ $employee->id }}" @selected(($details['received_by']??null)==$employee->id)>{{ $employee->name }}</option>@endforeach</select></div>
<div class="col-md-6">@include('admin.booking.partials.sales-employee-field',['salesDetails'=>$details,'salesAllowed'=>$allowed])</div>
</div></div></div></div>
<div class="tab-pane fade" id="bm-booking-declaration" role="tabpanel" aria-labelledby="bm-tab-declaration"><div class="card"><div class="card-header"><h3 class="card-title">Buyer Declaration & Authorization</h3></div><div class="card-body"><div class="row"><div class="col-12">
<label><input type="checkbox" name="agreement[declaration]" value="1" @checked($details['declaration']??false) @disabled(!$allowed)> Buyer confirms the entered information and attached payment schedule form part of the agreement.</label>
<p class="text-muted">Optional representative authorization applies only to matters relating to this plot.</p></div>
@foreach(['representative_name'=>'Representative Name','representative_father'=>'Father / Husband Name','representative_cnic'=>'Representative CNIC','representative_mobile'=>'Representative Mobile','representative_address'=>'Representative Address','witness1_name'=>'Witness 1 Name','witness1_cnic'=>'Witness 1 CNIC','witness2_name'=>'Witness 2 Name','witness2_cnic'=>'Witness 2 CNIC'] as $key=>$label)
<div class="col-md-4 form-group"><label>{{ $label }}</label><input class="form-control" name="agreement[{{ $key }}]" value="{{ $details[$key]??'' }}" @disabled(!$allowed)></div>
@endforeach
<div class="col-12"><small class="text-muted">Handwritten signature spaces will be provided in the printed agreement.</small></div>
</div></div></div></div>
<div class="tab-pane fade" id="bm-booking-dealers-pane" role="tabpanel" aria-labelledby="bm-tab-dealers"><div class="card"><div class="card-header"><h3 class="card-title">Dealer Agreements — Internal Only</h3></div><div class="card-body">
@if(isset($booking))
@foreach($savedDealerAgreements??[] as $row)<div class="border rounded p-2 mb-2">{{ $row->dealer_name }} — {{ $row->commission_type }} — {{ number_format((float)$row->agreed_amount,2) }} ({{ $row->basis }})</div>@endforeach
<small class="text-muted">Existing dealer agreements are retained; revisions require the authorized agreement workflow.</small>
@can('approve dealer agreement revision')
@can('read dealer agreement revision')
@if($booking->lifecycle_status==='approved' && $booking->status==='active' && (string)$booking->cancel_status==='0' && collect($savedDealerAgreements??[])->isEmpty())
<div class="mt-2"><a href="{{ route('booking.dealer-revisions.index',['booking'=>$booking->id]) }}" class="btn btn-sm btn-outline-primary">Add initial dealer agreement</a></div>
@endif
@endcan
@endcan
@elseif($allowed)
<p class="text-muted">If a dealer introduced this booking, add the agreed fixed amount or percentage here before saving. The recovery eligibility policy is separate from the agreed commission rate.</p>
<div id="bm-booking-dealers"></div>
<button type="button" class="btn btn-outline-primary btn-sm bm-add-booking-dealer">+ Add Dealer</button>
<template id="bm-booking-dealer-template"><div class="border rounded p-2 mb-2 bm-dealer-row"><div class="row">
<div class="col-md-4 form-group"><label>Dealer</label><select class="form-control" data-field="dealer_id" required><option value="">Select dealer</option>@foreach($agreementDealers as $dealer)<option value="{{ $dealer->id }}">{{ $dealer->name }}</option>@endforeach</select></div>
<div class="col-md-4 form-group"><label>Commission Type</label><select class="form-control" data-field="commission_type"><option value="percentage">Percentage</option><option value="fixed">Fixed Amount</option></select></div>
<div class="col-md-4 form-group"><label>Calculation Basis</label><select class="form-control" data-field="basis"><option value="after_discount">After Discount</option><option value="before_discount">Before Discount</option><option value="fixed">Fixed</option></select></div>
<div class="col-md-4 form-group"><label>Percentage</label><input type="number" min="0" max="100" step=".0001" class="form-control" data-field="percentage"></div>
<div class="col-md-4 form-group"><label>Agreed Amount</label><input type="number" min="0" step=".01" class="form-control" data-field="amount"></div>
<div class="col-md-4 form-group"><label>Decided By</label><select class="form-control" data-field="decided_by" required><option value="">Select employee</option>@foreach($agreementEmployees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></div>
<div class="col-md-10 form-group"><label>Internal Remarks</label><input class="form-control" data-field="remarks"></div>
<div class="col-md-2 form-group d-flex align-items-end"><button type="button" class="btn btn-outline-danger btn-sm bm-remove-booking-dealer">Remove</button></div></div></div></template>
@endif
</div>
</div></div>
