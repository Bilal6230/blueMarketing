@extends('admin.layouts.master')
@section('content')
@php
    $old=$customers->first();
    $plot=$plots->first();
    $agreement=$booking->agreement_details??[];
    $canPrice=auth()->user()->can('update booking price');
@endphp
<div class="content-wrapper">
    <div class="content-header"><div class="container-fluid"><div class="row">
        <div class="col-sm-6"><h1>{{ $title }}</h1></div>
        <div class="col-sm-6"><ol class="breadcrumb float-sm-right"><li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Dashboard</a></li><li class="breadcrumb-item active">{{ $title }}</li></ol></div>
    </div></div></div>
    <form id="booking-transfer-form" method="POST" enctype="multipart/form-data" novalidate data-ajax="off" action="{{ route('bookings.transfer') }}"
        data-received="{{ $transferReceiptTotal??'' }}"
        data-charge-outstanding="{{ $transferChargePreview['outstanding_cents']??'' }}" data-charge-pending="{{ $transferChargePreview['pending_cents']??'' }}" data-can-price="{{ $canPrice?'1':'0' }}"
        data-settlement="{{ ($settlementEnabled??false)?'1':'0' }}" data-old-customer="{{ $booking->customer_id }}"
        data-customer-url="{{ route('booking.transfer.customer-options') }}" data-return-url="{{ url('admin/booking/plot') }}">
        @csrf
        <input type="hidden" name="id" value="{{ $booking->id }}">
        <input type="hidden" name="expected_updated_at" value="{{ $booking->updated_at?->format('Y-m-d H:i:s.u') }}">
        <input type="hidden" name="expected_project_id" value="{{ $booking->project_id }}">
        <input type="hidden" name="expected_customer_id" value="{{ $booking->customer_id }}">
        <input type="hidden" name="expected_plot_id" value="{{ $booking->plot_id }}">
        <input type="hidden" name="expected_plot_type" value="{{ $booking->plot_type }}">
        <input type="hidden" name="expected_plot_size" value="{{ $booking->plot_size }}">
        <input type="hidden" name="expected_plot_rate" value="{{ $booking->plot_rate }}">
        <input type="hidden" name="expected_is_park" value="{{ $booking->is_park }}">
        <input type="hidden" name="expected_park_facing" value="{{ $booking->park_facing }}">
        <input type="hidden" name="expected_is_corner" value="{{ $booking->is_corner }}">
        <input type="hidden" name="expected_carner_price" value="{{ $booking->carner_price }}">
        <input type="hidden" name="expected_dicount_value" value="{{ $booking->dicount_value }}">
        <input type="hidden" name="expected_total_price" value="{{ $booking->total_price }}">
        <input type="hidden" name="expected_booking_date" value="{{ $booking->booking_date }}">
        <input type="hidden" name="expected_status" value="{{ $booking->status }}">
        <input type="hidden" name="expected_broker_id" value="{{ $booking->broker_id }}">
        <input type="hidden" name="project_id" id="project_id" value="{{ $booking->project_id }}">
        <input type="hidden" name="plot_type" value="{{ $booking->plot_type }}">
        <input type="hidden" name="plot_id" value="{{ $booking->plot_id }}">
        <input type="hidden" id="is_corner" name="is_corner" value="{{ (int)$booking->is_corner }}">
        <input type="hidden" id="is_park" name="is_park" value="{{ (int)$booking->is_park }}">
        <input type="hidden" name="status" value="{{ $booking->status }}">
        <section class="content"><div class="container-fluid">
            @include('admin.booking.editor-tabs',['editorTabs'=>['buyer'=>['Buyer Details','bm-booking-buyer'],'property'=>['Property Details','bm-booking-property'],'price'=>['Sale Pricing','bm-booking-price'],'settlement'=>['Transfer Settlement','bm-booking-settlement']]])
            <div class="tab-content bm-booking-tab-content">
                <div class="tab-pane fade show active" id="bm-booking-buyer" role="tabpanel" aria-labelledby="bm-tab-buyer">
                    <div class="card"><div class="card-header"><h3 class="card-title">Buyer Details</h3></div><div class="card-body"><div class="row">
                        <div class="col-md-4 form-group"><label>Booking</label><input class="form-control" id="transfer-booking-identity" value="{{ $booking->final_booking_number??$booking->id }}" readonly></div>
                        <div class="col-md-4 form-group"><label for="booking_date">Transfer Date *</label><input type="date" class="form-control" id="booking_date" name="booking_date" value="{{ date('Y-m-d') }}" required></div>
                        <div class="col-md-4 form-group"><label for="reference">Reference</label><input class="form-control" name="reference" id="reference" maxlength="255"></div>
                        <div class="col-12 mb-2"><small class="text-muted">Selected project: <strong>{{ $projects->first()?->project }}</strong> (global selector)</small></div>
                        <div class="col-md-6 form-group"><label>Previous Customer</label><input id="transfer-old-name" class="form-control" value="{{ trim(($old?->first_name??'').' '.($old?->last_name??'')) }}" readonly></div>
                        <div class="col-md-6 form-group"><label for="customer_id">New CRM Customer *</label>
                            <select name="customer_id" id="customer_id" required><option value="">Search name, mobile, phone, CNIC or CRM ID</option></select>
                            @can('create lead')<small><a href="{{ route('crm.lead.index') }}" target="_blank" rel="noopener">Create customer in CRM</a> then return here to search.</small>@endcan
                        </div>
                        <div class="col-12 mb-2"><small class="text-muted">New buyer details from CRM (read only; do not alter existing customers).</small></div>
                        @foreach(['buyer_name'=>'Buyer Name','father_name'=>'Father / Husband Name','cnic'=>'CNIC','mobile'=>'Mobile','phone'=>'Alternate Phone','address'=>'Address','email'=>'Email','whatsapp'=>'WhatsApp'] as $key=>$label)
                            <div class="col-md-6 col-xl-4 form-group"><label for="transfer-buyer-{{ $key }}">{{ $label }}</label><input class="form-control" id="transfer-buyer-{{ $key }}" readonly></div>
                        @endforeach
                        <div class="col-md-6 form-group"><label for="broker_id">Dealer / Broker</label><select name="broker_id" id="broker_id" class="form-control select2">
                            <option value="">Select Dealer</option>
                            @foreach ($brokers as $v)<option value="{{ $v->id }}" @selected($booking->broker_id==$v->id)>{{ $v->name }}</option>@endforeach
                        </select></div>
                        <div class="col-md-6 form-group"><label>Status</label><input class="form-control" value="{{ ucfirst($booking->status) }}" readonly></div>
                        <div class="col-12 form-group"><label for="details">Details</label><textarea class="form-control" id="details" name="details" rows="2" maxlength="3000"></textarea></div>
                    </div></div></div>
                </div>
                <div class="tab-pane fade" id="bm-booking-property" role="tabpanel" aria-labelledby="bm-tab-property">
                    <div class="card"><div class="card-header"><h3 class="card-title">Property Details</h3></div><div class="card-body"><div class="row">
                        <div class="col-md-4 form-group"><label>Plot Type</label><input class="form-control" value="{{ (int)$booking->plot_type===1?'Residential':'Commercial' }}" readonly></div>
                        <div class="col-md-4 form-group"><label>Plot #</label><input id="transfer-plot-name" class="form-control" value="{{ $plot?->name??$booking->plot_id }}" readonly></div>
                        <div class="col-md-4 form-group"><label>Plot Size ({{ $plot?->unit ? \App\Helpers\SettingHelper::getUnitTypes($plot->unit) : 'unit' }})</label><input class="form-control" id="plot_size" name="plot_size" value="{{ $booking->plot_size }}" readonly required></div>
                        <div class="col-md-4 form-group"><label>Corner</label><input class="form-control" value="{{ $booking->is_corner?'Yes':'No' }}" readonly></div>
                        <div class="col-md-4 form-group"><label>Front Facing</label><input class="form-control" value="{{ $booking->is_park?'Yes':'No' }}" readonly></div>
                    </div><small class="text-muted">Selected plot's property details are prefilled and cannot change during File Transfer.</small></div></div>
                </div>
                <div class="tab-pane fade" id="bm-booking-price" role="tabpanel" aria-labelledby="bm-tab-price">
                    <div class="card"><div class="card-header"><h3 class="card-title">Sale Pricing</h3></div><div class="card-body"><div class="row">
                        <div class="col-md-4 form-group"><label>Previous Sale Value</label><input class="form-control" id="transfer-previous-sale" value="{{ $booking->total_price }}" readonly></div>
                        <div class="col-md-4 form-group"><label for="plot_rate">Rate per Unit *</label><input class="form-control" id="plot_rate" name="plot_rate" value="{{ $booking->plot_rate }}" inputmode="decimal" required></div>
                        <div class="col-md-4 form-group"><label>Base Plot Value</label><input class="form-control" id="sub_total_price" readonly></div>
                        <div class="col-md-4 form-group"><label for="park_facing">Front Facing Charges</label><input id="park_facing" name="park_facing" class="form-control" value="{{ $booking->park_facing??'0' }}" @readonly(!$booking->is_park) inputmode="decimal"></div>
                        <div class="col-md-4 form-group"><label for="carner_price">Corner Charges</label><input id="carner_price" name="carner_price" class="form-control" value="{{ $booking->carner_price??'0' }}" @readonly(!$booking->is_corner) inputmode="decimal"></div>
                        <div class="col-md-4 form-group"><label for="bm-other-charges">Other Property Charges</label><input class="form-control" name="other_charges" id="bm-other-charges" value="{{ $agreement['other_charges']['amount']??'0' }}" inputmode="decimal" @readonly(!$canPrice)></div>
                        <div class="col-md-4 form-group"><label for="bm-other-charges-reason">Other Charges Description</label><input class="form-control" id="bm-other-charges-reason" name="other_charges_reason" maxlength="1000" value="{{ $agreement['other_charges']['reason']??'' }}" @readonly(!$canPrice)></div>
                        <div class="col-md-4 form-group"><label>Total Before Discount</label><input class="form-control" id="bm-price-gross" readonly></div>
                        <div class="col-md-4 form-group"><label for="bm-discount-type">Discount Type</label><select class="form-control" id="bm-discount-type" name="discount_type" @disabled(!$canPrice)>
                            <option value="fixed" @selected(($agreement['pricing_discount']['type']??'fixed')==='fixed')>Fixed Amount</option>
                            <option value="percentage" @selected(($agreement['pricing_discount']['type']??'fixed')==='percentage')>Percentage</option>
                        </select>@if(!$canPrice)<input type="hidden" name="discount_type" value="{{ $agreement['pricing_discount']['type']??'fixed' }}">@endif</div>
                        <div class="col-md-4 form-group"><label for="bm-discount-percent">Discount Percentage</label><input class="form-control" id="bm-discount-percent" name="discount_percentage" inputmode="decimal" value="{{ $agreement['pricing_discount']['percentage']??'0' }}" @readonly(!$canPrice)></div>
                        <div class="col-md-4 form-group"><label for="discount_value">Discount Amount</label><input class="form-control" id="discount_value" name="discount_value" inputmode="decimal" value="{{ $booking->dicount_value??'0' }}" @readonly(!$canPrice)></div>
                        <div class="col-md-4 form-group"><label for="bm-discount-reason">Discount Reason</label><input class="form-control" id="bm-discount-reason" name="discount_reason" maxlength="1000" value="{{ $agreement['pricing_discount']['reason']??'' }}" @readonly(!$canPrice)></div>
                        <div class="col-md-4 form-group"><label>Approved By (signed-in authorized user)</label><input class="form-control" value="{{ $canPrice?auth()->user()->name:'Not authorized' }}" readonly></div>
                        <div class="col-md-4 form-group"><label>Effective Rate per Unit</label><input class="form-control" id="bm-effective-rate" readonly></div>
                        <div class="col-md-8 form-group"><label>Final Sale Value After Discount *</label><input class="form-control font-weight-bold" id="total_price" name="total_price" value="{{ $booking->total_price }}" readonly required></div>
                    </div></div></div>
                </div>
                <div class="tab-pane fade" id="bm-booking-settlement" role="tabpanel" aria-labelledby="bm-tab-settlement">
                    <div class="card"><div class="card-header"><h3 class="card-title">Previous Customer Profit & Transfer Fee</h3></div><div class="card-body">
                        @if($transferReceiptTotal!==null)
                            <p class="small">Current owner's verified received amount (including documented transferred credit): <strong>Rs. {{ $transferReceiptTotal }}</strong></p>
                        @else
                            <p class="small text-warning">Received amount unavailable; reconcile the receipt evidence before choosing a percentage.</p>
                        @endif
                        <p class="small text-muted">Booking lifetime verified receipts: <strong>{{ isset($bookingLifeReceipts) ? 'Rs. '.$bookingLifeReceipts : 'Reconciliation required' }}</strong>. Prior-owner receipts are history, not new-owner credit or a second refund.</p>
                        <div class="row">
                            <div class="col-md-4 form-group"><label for="customer_profit_method">Previous Customer Profit</label><select class="form-control" id="customer_profit_method" name="customer_profit_method">
                                <option value="none">None</option><option value="fixed">Fixed Amount</option><option value="percentage" @disabled($transferReceiptTotal===null)>Percentage of Received Amount</option>
                            </select></div>
                            <div class="col-md-4 form-group"><label id="customer-profit-label" for="customer_profit_value">Profit Amount / Percentage</label><input id="customer_profit_value" name="customer_profit_value" class="form-control" inputmode="decimal" disabled></div>
                            <div class="col-md-4 form-group"><label>Calculated Customer Profit</label><input class="form-control" id="transfer-profit-calculated" readonly></div>
                            <div class="col-md-4 form-group"><label for="party_fee">File Transfer Fee (Rs.)</label><input class="form-control" name="party_fee" id="party_fee" inputmode="decimal"></div>
                            <div class="col-md-4 form-group"><label for="party">Fee Debited To</label><select class="form-control" id="party" name="party"><option value="">Select Party</option><option value="old">Previous Customer</option><option value="new">New Customer</option></select></div>
                            <div class="col-md-4 form-group"><label>Company Resale Profit / Loss</label><input class="form-control" id="transfer-company-margin" readonly></div>
                            <div class="col-md-6 form-group"><label>Previous Customer Credit (net of their fee)</label><input class="form-control" id="transfer-old-credit" readonly></div>
                            <div class="col-md-6 form-group"><label>New Customer Debit (including their fee)</label><input class="form-control" id="transfer-new-debit" readonly></div>
                            <div class="col-md-6 form-group"><label>Estimated Previous Customer Payable (Received + Profit − their fee)</label><input class="form-control font-weight-bold" id="transfer-estimated-payable" readonly></div>
                            <div class="col-md-6 form-group"><label>New Customer Balance After Shift</label><input class="form-control font-weight-bold" id="transfer-new-due" readonly></div>
                            <div class="col-12"><small class="text-muted" id="transfer-quote-status" aria-live="polite"></small></div>
                        </div>
                    </div></div>
                    @if($settlementEnabled??false)
                    <div class="card"><div class="card-header"><h3 class="card-title">Transfer Settlements</h3></div><div class="card-body">
                        <p class="small text-muted">The refund is recorded as pending payable, not an immediate cash payment. Direct shift is limited to verified receipt evidence. Refund plus shift must reconcile with the actual prior owner payable.</p>
                        <div class="row">
                            <div class="col-md-6 form-group"><label for="transfer_mode">Transfer Method *</label><select id="transfer_mode" name="transfer_mode" class="form-control" required><option value="">Select Method</option><option value="refund">Refund + New Payment Slip</option><option value="shift">Direct Payment Shift</option><option value="mixed">Partial Refund + Direct Shift</option></select></div>
                            <div class="col-md-6 form-group"><label for="extra_charge_policy">Outstanding Extra Charges *</label><select id="extra_charge_policy" name="extra_charge_policy" class="form-control" required><option value="clear">Clear Before Transfer</option><option value="shift">Shift Outstanding to New Owner</option></select><small id="transfer-extra-charge-status" class="d-block mt-1" aria-live="polite"></small></div>
                        </div>
                        <div class="row transfer-refund d-none">
                            <div class="col-md-4 form-group"><label for="refund_amount">Refund Amount (Rs.) *</label><input class="form-control" name="refund_amount" id="refund_amount" inputmode="decimal" disabled></div>
                            <div class="col-md-4 form-group"><label for="refund_method">Refund Method *</label><select class="form-control" name="refund_method" id="refund_method" disabled><option value="">Select</option><option value="cash">Cash</option><option value="bank">Bank</option><option value="cheque">Cheque</option></select></div>
                            <div class="col-md-4 form-group"><label for="refund_due_date">Refund Date *</label><input type="date" class="form-control" name="refund_due_date" id="refund_due_date" disabled></div>
                        </div>
                        <div class="row transfer-shift d-none">
                            <div class="col-md-6 form-group"><label for="shift_amount">Shift Amount (Rs.) *</label><input class="form-control" name="shift_amount" id="shift_amount" inputmode="decimal" disabled></div>
                            <div class="col-md-6 form-group"><label for="affidavit_number">Affidavit Number *</label><input class="form-control" name="affidavit_number" id="affidavit_number" maxlength="100" disabled></div>
                            <div class="col-md-6 form-group"><label for="affidavit_date">Affidavit Date *</label><input type="date" class="form-control" name="affidavit_date" id="affidavit_date" disabled></div>
                            <div class="col-md-6 form-group"><label for="affidavit_scan">Affidavit Scan *</label><input type="file" class="form-control" name="affidavit_scan" id="affidavit_scan" accept=".pdf,.jpg,.jpeg,.png" disabled></div>
                            <div class="col-12 form-group"><label><input type="checkbox" name="original_slips_received" value="1" disabled> Original payment slips received back *</label></div>
                        </div>
                        <div class="form-group"><label for="transfer_note">Transfer Note</label><textarea class="form-control" name="transfer_note" id="transfer_note" maxlength="3000"></textarea></div>
                        <div class="form-group"><label for="fee_method">Transfer Fee Payment Method</label><select id="fee_method" name="fee_method" class="form-control"><option value="on_account">On Account (Pay Separately)</option><option value="cash">Cash (Pay Separately)</option><option value="bank">Bank (Pay Separately)</option><option value="cheque">Cheque (Pay Separately)</option></select></div>
                    </div></div>
                    @endif
                </div>
            </div>
            <div class="d-flex justify-content-end mb-2"><button id="booking-transfer-submit" type="submit" class="btn btn-primary">Submit</button></div>
        </div></section>
    </form>
</div>
@endsection

@section('js')
<script src="{{ asset('js/booking-editor-tabs.js') }}?v=1"></script>
<script src="{{ asset('js/booking-file-transfer.js') }}?v=3"></script>
@endsection

@if(request()->boolean('booking_modal'))
@push('script')
<script>
$(function(){
    // File Transfer owns submission; do not mount generic native-submit bridge.
    const form=document.getElementById('booking-transfer-form'),button=document.getElementById('booking-transfer-submit');
    if(new URLSearchParams(location.search).get('booking_modal')!=='1'||window.parent===window)return;
    const root=document.querySelector('.content-wrapper');if(!root||!form||!button)return;
    const footer=document.createElement('div');footer.className='bm-booking-editor-footer';
    button.setAttribute('form',form.id);button.classList.add('bm-booking-modal-submit');footer.appendChild(button);root.appendChild(footer);
    const resize=()=>window.parent.postMessage({type:'bm-booking-editor-size'},location.origin);
    if(window.ResizeObserver)new ResizeObserver(resize).observe(root);$(window).on('load.blueTransfer',resize);resize();
});
</script>
@endpush
@endif
