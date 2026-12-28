@php($s=$proposal?->snapshot??[])
@php($p=$s['pricing']??[])
@php($d=$s['discount']??[])
@php($plan=$s['payment_schedule']??[])
<form novalidate class="bm-proposal-form" data-editing="{{ $proposal ? '1' : '0' }}" data-can-change-price="{{ auth()->user()->can('update booking price') ? '1' : '0' }}" data-facing-percent="{{ $chargeRates['facing']??'' }}" data-corner-percent="{{ $chargeRates['corner']??'' }}" action="{{ $proposal?route('booking.proposals.update',$proposal->id):route('booking.proposals.store') }}" method="POST">
@csrf
@if($proposal)
@method('PUT')
<input type="hidden" name="expected_version" value="{{ \App\Services\Booking\ProposalWriter::version($proposal) }}">
@endif
<div class="proposal-form-head">
<div class="alert alert-info">Nonbinding proposal for {{ $town->project }}. No plot hold or financial posting.</div>
<div class="proposal-errors text-danger" role="alert"></div>
<ul class="nav nav-tabs mb-3" role="tablist">
@foreach(['buyer'=>'Buyer & Plot','pricing'=>'Pricing','schedule'=>'Payment Schedule'] as $key=>$label)
<li class="nav-item"><a class="nav-link {{ $loop->first?'active':'' }}" data-toggle="tab" href="#proposal-{{ $key }}">{{ $label }}</a></li>
@endforeach
</ul>
</div>
<div class="tab-content">
<div class="tab-pane active" id="proposal-buyer">
<div class="row">
<div class="col-md-4 form-group"><label>Customer</label><select name="customer_id" data-lookup="customer" data-url="{{ route('booking.proposals.options') }}" class="form-control proposal-search" required><option value="">Select customer</option>@foreach($buyers as $buyer)<option value="{{ $buyer->id }}" @selected(($proposal?->customer_id ?? request()->integer('customer'))==$buyer->id)>{{ $buyer->first_name }} {{ $buyer->last_name }} — {{ $buyer->mobile_number ?? $buyer->phone_number }}</option>@endforeach</select></div>
<div class="col-md-4 form-group"><label>Plot</label><select name="plot_id" data-lookup="plot" data-url="{{ route('booking.proposals.options') }}" class="form-control proposal-search" required><option value="">Select plot</option>@foreach($plots as $plot)<option value="{{ $plot->id }}" data-size="{{ $plot->size }}" data-unit="{{ $plot->unit }}" data-rate="{{ \App\Services\Booking\InventoryBookingPricing::defaultRate($plot,$town->booking_sale_rates) }}" data-corner="{{ $plot->is_corner ? '1' : '0' }}" data-park="{{ \App\Services\Booking\InventoryBookingPricing::facingChargeName($plot,$facingNames)!==null ? '1' : '0' }}" data-facing-name="{{ \App\Services\Booking\InventoryBookingPricing::facingChargeName($plot,$facingNames) }}" data-unavailable="{{ ($plot->sold||$plot->hold_plots_exists)?1:0 }}" @selected($proposal?->plot_id==$plot->id)>{{ $plot->name }} — {{ (int)$plot->type===1?'Residential':'Commercial' }} ({{ $plot->size }})</option>@endforeach</select></div>
<div class="col-md-4 form-group"><label>Valid until</label><input type="date" name="valid_until" class="form-control" min="{{ now()->toDateString() }}" value="{{ $proposal?->valid_until?->toDateString()??now()->addDays(7)->toDateString() }}" required></div>
</div>@if($proposal && $plots->isEmpty())
<p class="text-warning">The original plot is no longer available. Select an available plot and review the pricing and payment schedule before saving.</p>
@endif
<p class="proposal-availability text-warning"></p>
<div class="form-group"><label for="proposal-sales-employee">Sales Employee</label>
@php($salesId=$s['sales_employee']['user_id']??null)
<select id="proposal-sales-employee" class="form-control proposal-search" name="sales_employee_id" @disabled($salesId && !($salesEmployees??collect())->contains('id',$salesId) && !auth()->user()->hasRole('superadmin') && !auth()->user()->can('assign lead'))>
<option value="">Not attributed</option>
@if($salesId && !($salesEmployees??collect())->contains('id',$salesId))<option value="{{ $salesId }}" selected>{{ $s['sales_employee']['name']??'Previously recorded employee' }} (recorded)</option>@endif
@foreach($salesEmployees??[] as $employee)<option value="{{ $employee->id }}" @selected($salesId===$employee->id)>{{ $employee->name }}</option>@endforeach
</select><small class="text-muted">Employee credited with this sale, not the booking operator.</small></div>
<div class="form-group"><label>Proposal terms</label><textarea name="proposal_terms" class="form-control" rows="3" maxlength="2000" style="height:auto">{{ $s['proposal_terms']??'' }}</textarea></div>
</div>
<div class="tab-pane" id="proposal-pricing"><div class="row">
<div class="col-md-3 form-group"><label>Plot size</label><input class="form-control proposal-size" readonly></div>
<div class="col-md-3 form-group"><label>Rate per inventory unit</label><input name="plot_rate" type="number" min="0.01" step="0.01" class="form-control" value="{{ $p['plot_rate']??'' }}" required></div>
<input type="hidden" name="is_park" value="{{ !empty($s['charge_flags']['is_park']) ? '1' : '0' }}">
<input type="hidden" name="is_corner" value="{{ !empty($s['charge_flags']['is_corner']) ? '1' : '0' }}">
<div class="col-md-3 form-group" data-inventory-charge="park" style="display:none"><label>Front Facing Charges</label><input name="park_facing" type="number" min="0" step="0.01" class="form-control" value="{{ $p['park_charge']??0 }}" readonly></div>
<div class="col-md-3 form-group" data-inventory-charge="corner" style="display:none"><label>Corner Charges</label><input name="carner_price" type="number" min="0" step="0.01" class="form-control" value="{{ $p['corner_charge']??0 }}" readonly></div>
<div class="col-md-3 form-group"><label>Other charges</label><input name="other_charges" type="number" min="0" step="0.01" class="form-control" value="{{ $s['other_charges']??0 }}"></div>
<div class="col-md-3 form-group"><label>Charges reason</label><input name="other_charges_reason" class="form-control" value="{{ $s['other_charges_reason']??'' }}"></div>
<div class="col-md-3 form-group"><label>Discount type</label><select name="discount_type" class="form-control proposal-search"><option value="fixed">Fixed</option><option value="percentage" @selected(($d['type']??'')==='percentage')>Percentage</option></select></div>
<div class="col-md-3 form-group"><label>Discount Amount</label><input name="discount_value" type="number" min="0" step="0.01" class="form-control" value="{{ $d['amount']??0 }}"></div>
<div class="col-md-3 form-group"><label>Discount Percentage</label><input name="discount_percentage" type="number" min="0" max="100" step="0.0001" class="form-control" value="{{ $d['percentage']??0 }}"></div>
<div class="col-md-3 form-group"><label>Discount reason</label><input name="discount_reason" class="form-control" value="{{ $d['reason']??'' }}"></div>
</div><div class="alert alert-light">Estimated total: <strong class="proposal-total">0.00</strong></div></div>
<div class="tab-pane" id="proposal-schedule"><div class="row">
<div class="col-md-3 form-group"><label>Planned advance</label><input name="payment_schedule[advance]" type="number" min="0" step="0.01" class="form-control" value="{{ $plan['advance']??0 }}" required></div>
<div class="col-md-3 form-group"><label>Plan start date</label><input name="payment_schedule[start_date]" type="date" class="form-control" value="{{ $plan['start_date']??now()->toDateString() }}" required></div>
<div class="col-md-3 form-group"><label>Frequency (months)</label><select name="payment_schedule[frequency]" class="form-control proposal-search">@foreach([1,3,6,12] as $f)<option value="{{ $f }}" @selected(($plan['frequency']??1)==$f)>{{ $f }}</option>@endforeach</select></div>
<div class="col-md-3 form-group"><label>Installment count</label><input class="form-control proposal-count" type="number" min="1" max="240" value="{{ max(1,count($plan['regular']??[])) }}"></div>
</div>
<button type="button" class="btn btn-outline-primary btn-sm proposal-generate">Generate installments</button>
<button type="button" class="btn btn-outline-primary btn-sm proposal-add-regular">Add installment</button>
<button type="button" class="btn btn-outline-primary btn-sm proposal-add-extra">Add additional payment</button>
<div class="table-responsive mt-2"><table class="table table-bordered table-sm"><thead><tr><th>Payment</th><th>Date</th><th>Amount</th><th>Details</th><th></th></tr></thead><tbody class="proposal-rows">
@foreach(['regular','additional'] as $kind)
@foreach($plan[$kind]??[] as $i=>$row)
<tr data-kind="{{ $kind }}"><td>@if($kind==='additional')<input data-field="name" class="form-control" value="{{ $row['name'] }}" required>@else Installment @endif</td><td><input data-field="date" type="date" class="form-control" value="{{ $row['date'] }}" required></td><td><input data-field="amount" type="number" min="0.01" step="0.01" class="form-control" value="{{ $row['amount'] }}" required></td><td>@if($kind==='additional')<input data-field="details" class="form-control" value="{{ $row['details']??'' }}">@endif</td><td><button type="button" class="btn btn-sm btn-outline-danger proposal-remove">Remove</button></td></tr>
@endforeach
@endforeach
</tbody></table></div>
<div class="alert alert-light">Difference: <strong class="proposal-difference">0.00</strong></div>
@can('approve booking schedule exception')<label>Schedule exception reason</label><input name="payment_schedule[exception_reason]" class="form-control" value="{{ $plan['exception_reason']??'' }}">@endcan
</div></div>
<div class="proposal-form-footer d-flex justify-content-end"><button type="button" class="btn btn-secondary mr-2" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save proposal</button></div>
</form>
