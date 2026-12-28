@php($buyer=$draft->buyer_snapshot ?? \App\Services\Booking\BookingAgreementFields::snapshot($draft->customer))
<form method="POST" novalidate action="{{ route('booking.drafts.update',$draft->id) }}" class="draft-correction-form" data-size="{{ $draft->plot_size }}" data-park="{{ $draft->is_park ? $draft->park_facing : 0 }}" data-corner="{{ $draft->is_corner ? $draft->carner_price : 0 }}" data-total="{{ $draft->total_price }}" data-discount="{{ $draft->dicount_value }}">
@csrf @method('PUT')
<input type="hidden" name="expected_version" value="{{ \App\Services\Booking\DraftLifecycle::editVersion($draft) }}">
<ul class="nav nav-tabs bm-booking-tabs" role="tablist">
@foreach(['buyer'=>'Buyer Details','property'=>'Property Details','price'=>'Sale Pricing','schedule'=>'Payment Schedule','dealers'=>'Dealer Agreements','office'=>'Office Details','declaration'=>'Declaration & Witnesses'] as $key=>$label)
<li class="nav-item"><a class="nav-link {{ $loop->first?'active':'' }}" data-toggle="tab" href="#draft-{{ $key }}-{{ $draft->id }}" role="tab">{{ $label }}</a></li>
@endforeach
</ul>
<div class="tab-content bm-booking-tab-content">
<div class="tab-pane fade show active" id="draft-buyer-{{ $draft->id }}" role="tabpanel"><p class="text-muted">Buyer corrections apply to this draft only. CRM customer identity and CRM profile remain unchanged.</p>
@can('update booking buyer')
<label class="d-block"><input type="checkbox" name="buyer_edit" value="1" class="draft-section-toggle"> Edit buyer details</label>
<fieldset disabled class="draft-edit-section"><div class="draft-fields-grid">
@foreach(['buyer_name'=>'Buyer name','father_name'=>'Father / Husband name','cnic'=>'CNIC','mobile'=>'Mobile','phone'=>'Alternate phone','address'=>'Address','email'=>'Email','whatsapp'=>'WhatsApp'] as $field=>$label)
<div class="form-group"><label>{{ $label }}</label><input name="buyer[{{ $field }}]" value="{{ $buyer[$field] ?? '' }}" class="form-control" @if($field==='buyer_name') required @endif></div>
@endforeach
</div></fieldset>
@else
<div class="draft-fields-grid">@foreach($buyer as $field=>$value)<div class="form-group"><label>{{ ucfirst(str_replace('_',' ',$field)) }}</label><input readonly class="form-control" value="{{ $value }}"></div>@endforeach</div>
@endcan</div>
<div class="tab-pane fade" id="draft-property-{{ $draft->id }}" role="tabpanel"><p class="text-muted">Project, customer and reserved plot cannot be changed on an existing draft.</p>
<div class="draft-fields-grid">
@foreach(['Draft number'=>$draft->draft_number,'Booking date'=>substr((string)$draft->booking_date,0,10),'Plot'=>$draft->plot?->name,'Plot type'=>(int)$draft->plot_type===1?'Residential':'Commercial','Size'=>$draft->plot_size,'Unit'=>match((string)($draft->agreement_details['sale_rate_unit']??$draft->plot?->unit??'')){'1'=>'Square Feet','2'=>'Marla','3'=>'Kanal',default=>$draft->agreement_details['sale_rate_unit']??$draft->plot?->unit},'Status'=>ucfirst($draft->lifecycle_status),'Park charges'=>$draft->park_facing,'Corner charges'=>$draft->carner_price] as $label=>$value)
<div class="form-group"><label>{{ $label }}</label><input readonly class="form-control" value="{{ $value }}"></div>
@endforeach
</div></div>
<div class="tab-pane fade" id="draft-price-{{ $draft->id }}" role="tabpanel"><div class="draft-price-summary mb-3">Gross: <strong data-draft-gross></strong> &nbsp; Discount: <strong data-draft-discount></strong> &nbsp; Net sale: <strong data-draft-net></strong></div>
@can('update booking price')
<label class="d-block"><input type="checkbox" name="replace_pricing" value="1" class="draft-section-toggle"> Revise price and discount</label>
<fieldset disabled class="draft-edit-section">
<div class="draft-fields-grid">
<div class="form-group"><label>Rate per unit</label><input name="plot_rate" type="number" min="0.01" step="0.01" value="{{ $draft->plot_rate }}" class="form-control form-control-sm" @readonly(($draft->agreement_details['sale_rate_source']??'')==='project_current') required></div>
<div class="form-group"><label>Other charges</label><input name="other_charges" type="number" min="0" step="0.01" value="{{ $draft->agreement_details['other_charges']['amount']??0 }}" class="form-control form-control-sm"></div>
<div class="form-group"><label>Other charges reason</label><input name="other_charges_reason" value="{{ $draft->agreement_details['other_charges']['reason']??'' }}" class="form-control form-control-sm"></div>
<div class="form-group"><label>Discount type</label><select name="discount_type" class="form-control form-control-sm"><option value="fixed">Fixed</option><option value="percentage" @selected(($draft->agreement_details['pricing_discount']['type']??'')==='percentage')>Percentage</option></select></div>
<div class="form-group"><label>Fixed discount</label><input name="discount_value" type="number" min="0" step="0.01" value="{{ $draft->dicount_value }}" class="form-control form-control-sm"></div>
<div class="form-group"><label>Percentage</label><input name="discount_percentage" type="number" min="0" max="100" step="0.0001" value="{{ $draft->agreement_details['pricing_discount']['percentage']??0 }}" class="form-control form-control-sm"></div>
<div class="form-group"><label>Discount reason</label><input name="discount_reason" value="{{ $draft->agreement_details['pricing_discount']['reason']??'' }}" class="form-control form-control-sm"></div>
</div>
</fieldset>
@endcan
<p class="text-muted">Server recalculates all amounts. Changing the price may require replacing the schedule and dealer terms.</p></div>
<div class="tab-pane fade" id="draft-schedule-{{ $draft->id }}" role="tabpanel"><div class="mb-2">Planned total: <strong data-draft-planned></strong> &nbsp; Difference: <strong data-draft-difference></strong></div><label class="d-block"><input type="checkbox" name="replace_schedule" value="1" class="draft-section-toggle"> Revise payment schedule</label>
<fieldset disabled class="draft-edit-section">
@php($plan=\App\Services\Booking\IntegratedPaymentSchedule::editorPlan($draft,$draftSchedules->get($draft->id,collect())))
<input type="hidden" name="schedule_version" value="{{ \App\Services\Booking\IntegratedPaymentSchedule::version($draft) }}">
<div class="draft-fields-grid">
<div class="form-group"><label>Advance</label><input name="payment_schedule[advance]" type="number" min="0" step="0.01" value="{{ $plan['advance']??0 }}" required class="form-control form-control-sm"></div>
<div class="form-group"><label>Start date</label><input name="payment_schedule[start_date]" type="date" value="{{ $plan['start_date'] }}" required class="form-control form-control-sm"></div>
<div class="form-group"><label>Frequency</label><select name="payment_schedule[frequency]" class="form-control form-control-sm">@foreach([1,3,6,12] as $freq)<option value="{{ $freq }}" @selected((int)$plan['frequency']===$freq)>{{ $freq }} month(s)</option>@endforeach</select></div>
</div>
@foreach(['regular','additional'] as $group)
<div class="border p-2 mb-2"><strong>{{ ucfirst($group) }} payments</strong>
<div class="draft-repeat" data-next="{{ count($plan[$group]??[]) }}">
@foreach($plan[$group]??[] as $i=>$payment)
@include('admin.booking.partials.draft-schedule-row',['i'=>$i,'group'=>$group,'payment'=>$payment])
@endforeach
</div>
<template>@include('admin.booking.partials.draft-schedule-row',['i'=>'__INDEX__','group'=>$group,'payment'=>[]])</template>
<button type="button" class="btn btn-sm btn-outline-secondary draft-add-row">Add {{ $group }} payment</button>
</div>
@endforeach
@can('approve booking schedule exception')
<div class="form-group"><label>Schedule exception reason</label><input name="payment_schedule[exception_reason]" class="form-control form-control-sm" value="{{ $plan['exception_reason']??'' }}"></div>
@endcan
</fieldset>
<small class="text-muted">Schedule changes remain subject to the existing payment activity and reconciliation checks.</small></div>
<div class="tab-pane fade" id="draft-dealers-{{ $draft->id }}" role="tabpanel">@can('update booking agreement')
<label class="d-block"><input type="checkbox" name="replace_dealers" value="1" class="draft-section-toggle"> Revise dealer agreements</label>
<fieldset disabled class="draft-edit-section">
<div class="draft-repeat" data-next="{{ count($draftDealers->get($draft->id,collect())) }}">
@foreach($draftDealers->get($draft->id,collect()) as $i=>$dealer)
@include('admin.booking.partials.draft-dealer-row',['i'=>$i,'dealer'=>$dealer])
@endforeach
</div>
<template>@include('admin.booking.partials.draft-dealer-row',['i'=>'__INDEX__','dealer'=>null])</template>
<button type="button" class="btn btn-sm btn-outline-secondary draft-add-row">Add dealer</button>
</fieldset>
@endcan
</div>
<div class="tab-pane fade" id="draft-office-{{ $draft->id }}" role="tabpanel">@can('update booking agreement')
<div class="draft-fields-grid">
@foreach(['reference'=>'Reference','token_date'=>'Token date','remarks'=>'Office remarks'] as $field=>$label)
<div class="form-group"><label>{{ $label }}</label><input name="agreement[{{ $field }}]" type="{{ $field==='token_date'?'date':'text' }}" value="{{ $draft->agreement_details[$field] ?? '' }}" class="form-control"></div>
@endforeach
<div class="form-group"><label>Received by</label><select name="agreement[received_by]" class="form-control"><option value="">None</option>@foreach($employeeOptions as $employee)<option value="{{ $employee->id }}" @selected((int)($draft->agreement_details['received_by']??0)===$employee->id)>{{ $employee->name }}</option>@endforeach</select></div>
@include('admin.booking.partials.sales-employee-field',['salesDetails'=>$draft->agreement_details??[],'salesAllowed'=>true])
</div>
@else
<p class="text-muted">Office details are read-only for your role.</p>
@endcan</div>
<div class="tab-pane fade" id="draft-declaration-{{ $draft->id }}" role="tabpanel">@can('update booking agreement')
<div class="draft-fields-grid">
@foreach(['representative_name'=>'Representative name','representative_father'=>'Representative father','representative_cnic'=>'Representative CNIC','representative_mobile'=>'Representative mobile','representative_address'=>'Representative address','witness1_name'=>'Witness 1','witness1_cnic'=>'Witness 1 CNIC','witness2_name'=>'Witness 2','witness2_cnic'=>'Witness 2 CNIC'] as $field=>$label)
<div class="form-group"><label>{{ $label }}</label><input name="agreement[{{ $field }}]" value="{{ $draft->agreement_details[$field] ?? '' }}" class="form-control"></div>
@endforeach
</div><label><input type="hidden" name="agreement[declaration]" value="0"><input type="checkbox" name="agreement[declaration]" value="1" @checked($draft->agreement_details['declaration']??false)> Declaration</label>
@else
<p class="text-muted">Declaration details are read-only for your role.</p>
@endcan</div>
</div>
<div class="draft-correction-footer"><div class="form-group mb-0"><label>Correction reason *</label><input name="reason" required maxlength="1000" placeholder="Explain the correction" class="form-control"></div>
<div class="d-flex justify-content-end align-items-end"><button type="submit" class="btn btn-primary">Save Draft Changes</button></div></div>
</form>
