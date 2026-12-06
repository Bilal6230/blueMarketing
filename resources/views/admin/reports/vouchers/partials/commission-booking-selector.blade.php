@php
    $selectedAgreement = (int)(($selectedAgreementIds ?? collect())->first() ?? 0);
@endphp
<style>
#journalForm #bookingAgreement.tomselected{display:none!important}
#journalForm #bookingAgreement + .ts-wrapper{width:100%;padding:0!important;border:0!important;background:transparent!important;height:auto!important;min-height:0!important;box-shadow:none!important}
#journalForm #bookingAgreement + .ts-wrapper .ts-control{width:100%;min-height:34px;box-sizing:border-box}
</style>
<div class="form-group mb-3">
    <label for="bookingAgreement"><strong>Booking Agreement (optional for general CV)</strong></label>
    <select id="bookingAgreement" name="booking_agreement_id" class="form-control" aria-describedby="cvAgreementHint">
        <option value="">General / no booking</option>
        @foreach($commissionAgreements ?? [] as $agreement)
            <option value="{{ $agreement->id }}" @selected($selectedAgreement === (int)$agreement->id)
                data-customer="{{ $agreement->customer_name }}" data-plot="{{ $agreement->plot_name ?? 'Unavailable' }}"
                data-dealer="{{ $agreement->dealer_name }}" data-booking="{{ $agreement->final_booking_number }}"
                data-summary-url="{{ route('commision.voucher.agreement',$agreement->id) }}"
                data-historical="{{ $agreement->historical ? '1' : '0' }}">
                {{ $agreement->final_booking_number }} — {{ $agreement->plot_name ?? 'Plot unavailable' }} — {{ $agreement->customer_name }} — {{ $agreement->dealer_name }}{{ $agreement->historical ? ' (historical)' : '' }}
            </option>
        @endforeach
    </select>
    <small id="cvAgreementHint" class="text-muted">Search by booking number, sold plot, customer or dealer. Select the dealer's actual sub-account on a credit row. General CV remains available.</small>
    <div id="cvBookingContext" class="border rounded mt-2 p-2 d-none" aria-live="polite">
        <div class="row">
            <div class="col-sm-3"><small class="text-muted d-block">Booking</small><strong data-cv-context="booking"></strong></div>
            <div class="col-sm-3"><small class="text-muted d-block">Plot</small><strong data-cv-context="plot"></strong></div>
            <div class="col-sm-3"><small class="text-muted d-block">Customer</small><strong data-cv-context="customer"></strong></div>
            <div class="col-sm-3"><small class="text-muted d-block">Dealer</small><strong data-cv-context="dealer"></strong></div>
        </div>
        <small id="cvHistoricalNotice" class="text-warning d-none">Historical agreement retained for reference. Current eligibility must be verified before changing the voucher.</small>
    </div>
    <div id="cvAgreementSummary" class="border rounded p-2 mt-2 d-none" aria-live="polite" aria-busy="false"></div>
</div>
