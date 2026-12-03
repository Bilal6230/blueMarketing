@extends('admin.layouts.master')

@section('content')
    @php
        $customerName = trim(($booking->customer->first_name ?? '') . ' ' . ($booking->customer->last_name ?? ''));
        $canUpdateBroker = auth()->user()?->can('update booking') ?? false;
        $canUpdatePricing = auth()->user()?->can('update booking price') ?? false;
        $pricingAllowed = (bool) ($pricingLifecycle['pricing_edit_allowed'] ?? false) && !$paymentAttributionRequired;
        $pricingEnabled = $canUpdatePricing && $pricingAllowed;
        try {
            $currentPricing = app(\App\Services\Booking\BookingPriceCalculator::class)->calculate(
                (string) $booking->plot_size,
                (string) $booking->plot_rate,
                $booking->is_park,
                (string) $booking->park_facing,
                $booking->is_corner,
                (string) $booking->carner_price,
                (string) $booking->dicount_value
            );
            $basePreview = $currentPricing->baseAmount;
        } catch (\Throwable) {
            $basePreview = '';
        }
        $blockMessages = [
            'SCHEDULE_EXISTS' => 'Payment schedule already exists.',
            'PAYMENT_ACTIVITY_EXISTS' => 'Payment activity exists.',
            'TRANSFER_HISTORY_EXISTS' => 'File Transfer already exists.',
            'RESALE_HISTORY_EXISTS' => 'Resale history exists.',
            'VOUCHER_NOT_PENDING' => 'The original Sales Voucher is not pending.',
            'BOOKING_NOT_ACTIVE' => 'Booking is inactive.',
        ];
    @endphp

    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid"><div class="row mb-2">
                <div class="col-sm-6"><h1>{{ $title }}</h1></div>
                <div class="col-sm-6"><ol class="breadcrumb float-sm-right">
                    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Dashboard</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('booking.plot.index') }}">Bookings</a></li>
                    <li class="breadcrumb-item active">{{ $title }}</li>
                </ol></div>
            </div></div>
        </div>

        <section class="content"><div class="container-fluid">
            @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
            @if ($errors->any())
                <div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
            @endif

            <form id="booking-edit-form" method="POST" action="{{ route('booking.update', ['id' => $booking->id]) }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="expected_updated_at" value="{{ $booking->updated_at?->format('Y-m-d H:i:s.u') }}">
                <input type="hidden" name="expected_broker_id" value="{{ $booking->broker_id }}">
                <input type="hidden" name="expected_booking_date" value="{{ \Carbon\Carbon::parse($booking->booking_date)->format('Y-m-d H:i:s') }}">
                <input type="hidden" name="expected_status" value="{{ $booking->status }}">
                @if (!$canUpdateBroker)
                    <input type="hidden" name="booking_date" value="{{ \Carbon\Carbon::parse($booking->booking_date)->format('Y-m-d') }}">
                    <input type="hidden" name="status" value="{{ $booking->status }}">
                    <input type="hidden" name="broker_id" value="{{ $booking->broker_id }}">
                @endif
                @if ($paymentSummary)<input type="hidden" name="expected_paid_to_date" value="{{ $paymentSummary['paid_to_date'] }}">@endif
                <input type="hidden" name="reason" id="amendment_reason" value="{{ old('reason') }}">
                @foreach (['project_id', 'customer_id', 'plot_id', 'plot_type', 'plot_size'] as $lockedField)
                    <input type="hidden" name="{{ $lockedField }}" value="{{ $booking->{$lockedField} }}">
                @endforeach
                @foreach (['plot_rate', 'is_park', 'park_facing', 'is_corner', 'carner_price', 'dicount_value', 'total_price'] as $field)
                    <input type="hidden" name="expected_{{ $field }}" value="{{ $booking->{$field} }}">
                @endforeach
            @include('admin.booking.editor-tabs')
            <div class="tab-content bm-booking-tab-content"><div class="tab-pane fade show active" id="bm-booking-buyer" role="tabpanel" aria-labelledby="bm-tab-buyer"><div class="row">
                <div class="col-12">

                        <div class="card">
                            <div class="card-header"><h3 class="card-title">Buyer Details</h3></div>
                            <div class="card-body" id="booking-form-card-body">
                                <div class="row">
                                    <div class="col-md-4"><div class="form-group"><label>Booking ID</label><input class="form-control" value="{{ $booking->id }}" disabled></div></div>
                                    <div class="col-md-4"><div class="form-group"><label for="booking_date">Booking Date</label><input type="date" class="form-control" id="booking_date" name="booking_date" value="{{ old('booking_date', \Carbon\Carbon::parse($booking->booking_date)->format('Y-m-d')) }}" @disabled(!$canUpdateBroker)></div></div>
                                    <div class="col-md-4"><div class="form-group"><label for="status">Status</label><select class="form-control" id="status" name="status" @disabled(!$canUpdateBroker)><option value="active" @selected(old('status', $booking->status) === 'active')>Active</option><option value="inactive" @selected(old('status', $booking->status) === 'inactive')>Inactive</option></select></div></div>
                                    <div class="col-12 mb-2"><small class="text-muted">Selected project: <strong>{{ $booking->project->project ?? 'Unavailable' }}</strong></small></div>
                                    <div class="col-md-6"><div class="form-group">
                                        <label>Customer</label><select class="form-control select2" disabled><option>{{ $customerName !== '' ? $customerName : 'Unavailable' }}</option></select>
                                        <small class="form-text text-muted">Customer changes must be completed through File Transfer.</small>
                                    </div></div>
                                    @include('admin.booking.buyer-preview',['buyer'=>$booking->customer])
</div></div></div></div></div></div>
<div class="tab-pane fade" id="bm-booking-property" role="tabpanel" aria-labelledby="bm-tab-property"><div class="card"><div class="card-header"><h3 class="card-title">Property Details</h3></div><div class="card-body"><div class="row">
                                    <div class="col-md-4"><div class="form-group"><label>Plot Type</label><select class="form-control select2" disabled><option>{{ (int) $booking->plot_type === 1 ? 'Residential' : ((int) $booking->plot_type === 2 ? 'Commercial' : 'Unknown') }}</option></select></div></div>
                                    <div class="col-md-4"><div class="form-group"><label>Plot</label><select class="form-control select2" disabled><option>{{ $booking->plot->name ?? 'Unavailable' }}</option></select></div></div>
                                    <div class="col-md-4"><div class="form-group"><label>Plot Size</label><input class="form-control" value="{{ $booking->plot_size }}{{ !empty($booking->plot->unit) ? ' ' . $booking->plot->unit : '' }}" readonly></div></div>
                                    <div class="col-md-6"><div class="form-group">
                                        <label for="broker_id">Broker</label>
                                        <select class="form-control select2 @error('broker_id') is-invalid @enderror" name="broker_id" id="broker_id" @disabled(!$canUpdateBroker)>
                                            <option value="">Select Broker</option>
                                            @foreach ($brokers as $broker)<option value="{{ $broker->id }}" @selected((string) old('broker_id', $booking->broker_id) === (string) $broker->id)>{{ $broker->name }}</option>@endforeach
                                        </select>
                                    </div></div>
</div></div></div></div>
<div class="tab-pane fade" id="bm-booking-price" role="tabpanel" aria-labelledby="bm-tab-price"><div class="row">                <div class="col-12" id="pricing">
                        <div class="card">
                            <div class="card-header"><h3 class="card-title">Pricing Form</h3></div>
                            <div class="card-body">
                                @if (!$canUpdatePricing)
                                    <div class="alert alert-secondary">You do not have permission to update booking pricing.</div>
                                @elseif ($paymentAttributionRequired)
                                    <div class="alert alert-warning">Some historical payments cannot be linked safely to this booking. Please review payment attribution before changing the sale price.</div>
                                @elseif (!$pricingAllowed)
                                    <div class="alert alert-warning">@foreach (($pricingLifecycle['pricing_block_reasons'] ?? []) as $reason)<div>{{ $blockMessages[$reason] ?? 'Accounting structure requires review.' }}</div>@endforeach</div>
                                @endif

                                <div class="row">
                                    <div class="col-md-3"><div class="form-group"><label for="plot_rate">Plot Rate</label><input class="form-control" id="plot_rate" name="plot_rate" value="{{ old('plot_rate', $booking->plot_rate) }}" @disabled(!$pricingEnabled)></div></div>
                                    <div class="col-md-9"><div class="form-group"><label for="sub_total_price">Sub Total / Base Amount</label><input class="form-control" id="sub_total_price" value="{{ $basePreview }}" readonly></div></div>
                                </div>
                                <div class="row">
                                    <div class="col-md-3"><div class="form-group"><label for="is_park">Park Facing</label><select class="form-control" id="is_park" name="is_park" @disabled(!$pricingEnabled)><option value="1" @selected((int) old('is_park', $booking->is_park) === 1)>Yes</option><option value="0" @selected((int) old('is_park', $booking->is_park) === 0)>No</option></select></div></div>
                                    <div class="col-md-9"><div class="form-group"><label for="park_facing">Park Facing Charges</label><input class="form-control" id="park_facing" name="park_facing" value="{{ (int) old('is_park', $booking->is_park) === 1 ? old('park_facing', $booking->park_facing) : '0' }}" @disabled(!$pricingEnabled)></div></div>
                                </div>
                                <div class="row">
                                    <div class="col-md-3"><div class="form-group"><label for="is_corner">Corner Plot</label><select class="form-control" id="is_corner" name="is_corner" @disabled(!$pricingEnabled)><option value="1" @selected((int) old('is_corner', $booking->is_corner) === 1)>Yes</option><option value="0" @selected((int) old('is_corner', $booking->is_corner) === 0)>No</option></select></div></div>
                                    <div class="col-md-9"><div class="form-group"><label for="carner_price">Corner Charges</label><input class="form-control" id="carner_price" name="carner_price" value="{{ (int) old('is_corner', $booking->is_corner) === 1 ? old('carner_price', $booking->carner_price) : '0' }}" @disabled(!$pricingEnabled)></div></div>
                                </div>
                                <div class="row"><div class="col-md-12"><hr></div></div>
                                <div class="row">
                                    <div class="col-md-3"><div class="form-group"><label for="dicount_value">Discount</label></div></div>
                                    <div class="col-md-9"><div class="form-group"><input class="form-control" id="dicount_value" name="dicount_value" value="{{ old('dicount_value', $booking->dicount_value) }}" @disabled(!$pricingEnabled)></div></div>
                                </div>
                                <div class="row">
                                    <div class="col-12 mb-2"><small>Other Property Charges (saved): {{ number_format((float)($booking->agreement_details['other_charges']['amount']??0),2) }} — {{ $booking->agreement_details['other_charges']['reason']??'' }}</small></div>
                                    <div class="col-md-3"><div class="form-group"><label for="grand_total">Grand Total</label></div></div>
                                    <div class="col-md-9"><div class="form-group"><input class="form-control" id="grand_total" value="{{ $booking->total_price }}" readonly><small class="form-text text-muted">Preview only. The server calculator is authoritative.</small></div></div>
                                </div>
                                <small class="form-text text-muted">Existing accounting vouchers will remain unchanged. Previews are informational; the server recalculates on save.</small>
                            </div>
                        </div>
                </div>
            </div>
</div>
@include('admin.booking.edit-payment-plan')
@include('admin.booking.agreement-fields')
</div>
@if ($canUpdateBroker || $pricingEnabled)<div class="d-flex justify-content-end mb-2"><button type="submit" class="btn btn-primary">Save Changes</button></div>@endif
            </form>
        </div></section>
    </div>
@endsection

@section('js')
<script src="{{ asset('js/booking-editor-tabs.js') }}?v=1"></script>
<script src="{{ asset('js/booking-payment-plan.js') }}?v=3"></script>
<script>$(function(){$('.bm-buyer-edit').on('change',function(){const enabled=$(this).is(':checked');$('.bm-buyer-field').prop('readonly',!enabled);$('.bm-crm-sync').prop('disabled',!enabled);if(!enabled)$('.bm-crm-sync').prop('checked',false);});});</script>
    <script src="{{ asset('template/admin/plugins/sweetalert2/sweetalert2.all.min.js') }}"></script>
    @if ($pricingEnabled)
        <script>
            $(function() {
                const plotSize = @json((string) $booking->plot_size);
                const rate = $('#plot_rate')[0];
                const parkToggle = $('#is_park')[0];
                const parkCharge = $('#park_facing')[0];
                const cornerToggle = $('#is_corner')[0];
                const cornerCharge = $('#carner_price')[0];
                const discount = $('#dicount_value')[0];
                const subTotal = $('#sub_total_price')[0];
                const grandTotal = $('#grand_total')[0];
                const paid = moneyToCents(@json($paymentSummary['paid_to_date'] ?? '0.00'));
                const originalTotal = moneyToCents(@json((string) $booking->total_price));

                function decimal(value) {
                    const clean = String(value ?? '').replace(/,/g, '').trim();
                    if (!/^\d+(\.\d+)?$/.test(clean)) return null;
                    const parts = clean.split('.');
                    return { value: BigInt(parts.join('')), scale: (parts[1] || '').length };
                }
                function roundFraction(numerator, denominator) {
                    const whole = numerator / denominator;
                    return whole + (numerator % denominator * 2n >= denominator ? 1n : 0n);
                }
                function multiplyToCents(left, right) {
                    const a = decimal(left), b = decimal(right);
                    return !a || !b ? null : roundFraction(a.value * b.value * 100n, 10n ** BigInt(a.scale + b.scale));
                }
                function moneyToCents(value) {
                    const number = decimal(value);
                    return !number ? null : roundFraction(number.value * 100n, 10n ** BigInt(number.scale));
                }
                function format(cents) {
                    if (cents === null) return '';
                    const negative = cents < 0n, absolute = negative ? -cents : cents;
                    const whole = (absolute / 100n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
                    return (negative ? '-' : '') + whole + '.' + (absolute % 100n).toString().padStart(2, '0');
                }
                function toggleCharge(toggle, charge) {
                    const enabled = toggle.value === '1';
                    charge.readOnly = !enabled;
                    $(charge).toggleClass('bg-light',!enabled);
                    if (!enabled) charge.value = '0';
                }
                function updatePreview() {
                    toggleCharge(parkToggle, parkCharge);
                    toggleCharge(cornerToggle, cornerCharge);
                    const base = multiplyToCents(plotSize, rate.value);
                    const park = moneyToCents(parkCharge.value), corner = moneyToCents(cornerCharge.value), less = moneyToCents(discount.value);
                    subTotal.value = format(base);
                    grandTotal.value = base === null || park === null || corner === null || less === null ? '' : format(base + park + corner + @json((int) round((float)($booking->agreement_details['other_charges']['amount']??0)*100)) - less);
                    const revised = base === null || park === null || corner === null || less === null ? null : base + park + corner - less;
                    $(document).trigger('bm:booking-price-updated');
                }
                [rate, parkToggle, parkCharge, cornerToggle, cornerCharge, discount].forEach(function (field) {
                    $(field).on(field.tagName === 'SELECT' ? 'change' : 'input', updatePreview);
                });
                updatePreview();
                const form = $('#booking-edit-form')[0];
                const original = {
                    broker_id: @json((string) ($booking->broker_id ?? '')),
                    booking_date: @json(\Carbon\Carbon::parse($booking->booking_date)->format('Y-m-d')),
                    status: @json((string) $booking->status),
                    plot_rate: @json((string) $booking->plot_rate),
                    is_park: @json((string) $booking->is_park),
                    park_facing: @json((string) $booking->park_facing),
                    is_corner: @json((string) $booking->is_corner),
                    carner_price: @json((string) $booking->carner_price),
                    dicount_value: @json((string) $booking->dicount_value)
                };
                const labels = { broker_id: 'Broker', booking_date: 'Booking Date', status: 'Status', plot_rate: 'Plot Rate', is_park: 'Park Facing', park_facing: 'Park Charges', is_corner: 'Corner Plot', carner_price: 'Corner Charges', dicount_value: 'Discount' };
                const escape = (value) => String(value).replace(/[&<>"']/g, (character) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[character]));
                let confirmed = false;
                $(form).on('submit', function (event) {
                    if (confirmed) return;
                    event.preventDefault();
                    const changes = [];
                    Object.keys(original).forEach(function (key) {
                        const field = $('#'+$.escapeSelector(key))[0];
                        if (!field || field.disabled) return;
                        const oldValue = original[key], newValue = field.value;
                        const same = ['plot_rate', 'park_facing', 'carner_price', 'dicount_value'].includes(key)
                            ? moneyToCents(oldValue) === moneyToCents(newValue) : oldValue === newValue;
                        if (!same) {
                            const display = ['broker_id', 'status'].includes(key) ? (value) => field.querySelector('option[value="' + CSS.escape(value) + '"]')?.textContent || 'None'
                                : (['is_park', 'is_corner'].includes(key) ? (value) => value === '1' ? 'Yes' : 'No' : (value) => value);
                            changes.push(escape(labels[key]) + ': ' + escape(display(oldValue)) + ' → ' + escape(display(newValue)));
                        }
                    });
                    const agreementChanged = $('.bm-buyer-edit').is(':checked') || $('#bm-booking-office :input,#bm-booking-declaration :input').filter(function(){return !this.disabled && (this.type==='checkbox'?this.checked!==this.defaultChecked:this.tagName==='SELECT'?Array.from(this.options).some(o=>o.selected!==o.defaultSelected):this.value!==this.defaultValue);}).length>0;
                    if($('#bm-replace-schedule').is(':checked'))changes.push('Payment Schedule: authorized replacement');
                    if (!changes.length && !agreementChanged) { Swal.fire('No changes to save.'); return; }
                    const revised = moneyToCents(grandTotal.value);
                    const pricingChanged = changes.some((line) => !line.startsWith('Payment Schedule:') && !line.startsWith('Broker:') && !line.startsWith('Booking Date:') && !line.startsWith('Status:'));
                    if(agreementChanged)changes.push('Buyer / agreement details updated');
                    if (pricingChanged) {
                        changes.push('Sale Price: ' + escape(format(originalTotal)) + ' → ' + escape(grandTotal.value));
                        changes.push('Already Paid: ' + escape(format(paid)));
                        changes.push(revised !== null && paid > revised ? 'Refund Due: ' + escape(format(paid - revised)) : 'New Outstanding: ' + escape(revised === null || paid === null ? '' : format(revised > paid ? revised - paid : 0n)));
                        changes.push('Payment Schedule: ' + ($('#bm-replace-schedule').is(':checked') ? 'Replacement plan will be validated' : (revised !== originalTotal ? 'Legacy schedule may be reset' : 'Will remain unchanged')));
                        changes.push('Existing Vouchers: Will remain unchanged');
                        if (revised !== null && paid > revised) changes.push('Accountant action will be required for the refund.');
                    }
                    Swal.fire({title: 'Confirm Booking Update', html: changes.join('<br>'), icon: 'warning', showCancelButton: true,
                        confirmButtonText: 'Confirm Update', input: pricingChanged ? 'textarea' : undefined,
                        inputLabel: pricingChanged ? 'Reason for pricing change' : undefined,
                        inputPlaceholder: pricingChanged ? 'Enter the approved amendment reason' : undefined,
                        inputValue: pricingChanged ? $('#amendment_reason')[0].value : undefined,
                        inputAttributes: pricingChanged ? {maxlength: '500'} : undefined,
                        inputValidator: pricingChanged ? (value) => !String(value || '').trim() ? 'A reason is required for a pricing amendment.' : undefined : undefined
                    }).then(function (result) {
                        if (result.isConfirmed) {
                            if (pricingChanged) $('#amendment_reason')[0].value = String(result.value).trim();
                            confirmed = true;
                            form.submit();
                        }
                    });
                });
            });
        </script>
    @elseif (false)
        <script>
            $(function() {
                const form = $('#booking-edit-form')[0];
                const broker = $('#broker_id')[0];
                const oldBroker = @json((string) ($booking->broker_id ?? ''));
                $(form).on('submit', function (event) {
                    event.preventDefault();
                    if (broker.value === oldBroker) { Swal.fire('No changes to save.'); return; }
                    const before = broker.querySelector('option[value="' + CSS.escape(oldBroker) + '"]')?.textContent || 'None';
                    const after = broker.selectedOptions[0]?.textContent || 'None';
                    Swal.fire({title: 'Confirm Booking Update', text: 'Broker: ' + before + ' → ' + after,
                        icon: 'warning', showCancelButton: true, confirmButtonText: 'Confirm Update'})
                        .then(function (result) { if (result.isConfirmed) form.submit(); });
                });
            });
        </script>
    @endif
    @if (!$pricingEnabled && $canUpdateBroker)
        <script>
            $(function() {
                const form = $('#booking-edit-form')[0];
                const broker = $('#broker_id')[0];
                const bookingDate = $('#booking_date')[0];
                const status = $('#status')[0];
                const oldBroker = @json((string) ($booking->broker_id ?? ''));
                const oldBookingDate = @json(\Carbon\Carbon::parse($booking->booking_date)->format('Y-m-d'));
                const oldStatus = @json((string) $booking->status);
                $(form).on('submit', function (event) {
                    event.preventDefault();
                    const changes = [];
                    if (broker.value !== oldBroker) {
                        const before = broker.querySelector('option[value="' + CSS.escape(oldBroker) + '"]')?.textContent || 'None';
                        const after = broker.selectedOptions[0]?.textContent || 'None';
                        changes.push('Broker: ' + before + ' to ' + after);
                    }
                    if (bookingDate.value !== oldBookingDate) changes.push('Booking Date: ' + oldBookingDate + ' to ' + bookingDate.value);
                    if (status.value !== oldStatus) {
                        const before = status.querySelector('option[value="' + CSS.escape(oldStatus) + '"]')?.textContent || oldStatus;
                        changes.push('Status: ' + before + ' to ' + status.selectedOptions[0].textContent);
                    }
                    if($('.bm-buyer-edit').is(':checked') || $('#bm-booking-office :input,#bm-booking-declaration :input').filter(function(){return !this.disabled && (this.type==='checkbox'?this.checked!==this.defaultChecked:this.tagName==='SELECT'?Array.from(this.options).some(o=>o.selected!==o.defaultSelected):this.value!==this.defaultValue);}).length)changes.push('Buyer / agreement details updated');
                    if($('#bm-replace-schedule').is(':checked'))changes.push('Payment Schedule: authorized replacement');
                    if (!changes.length) { Swal.fire('No changes to save.'); return; }
                    Swal.fire({title: 'Confirm Booking Update', html: changes.join('<br>'),
                        icon: 'warning', showCancelButton: true, confirmButtonText: 'Confirm Update'})
                        .then(function (result) { if (result.isConfirmed) form.submit(); });
                });
            });
        </script>
    @endif
@endsection

@if(request()->boolean('booking_modal'))
    @push('script')
        <script src="{{ asset('js/booking-modal-bridge.js') }}?v=1"></script>
    @endpush
@endif
