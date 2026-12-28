@php
    $selectedAgreement = (int)(($selectedAgreementIds ?? collect())->first() ?? 0);
@endphp
<style>
#journalForm #bookingAgreement.tomselected{display:none!important}
#journalForm #bookingAgreement + .ts-wrapper{width:100%;padding:0!important;border:0!important;background:transparent!important;height:auto!important;min-height:0!important;box-shadow:none!important}
#journalForm #bookingAgreement + .ts-wrapper .ts-control{width:100%;min-height:34px;box-sizing:border-box}
#journalForm .cv-agreement-picker{display:flex;align-items:stretch;gap:8px}
#journalForm .cv-agreement-select-wrap{min-width:0;flex:1}
#cvAgreementDetailModal .modal-dialog{max-width:min(880px,calc(100vw - 32px));margin:16px auto}
#cvAgreementDetailModal .modal-content{max-height:calc(100vh - 32px)}
#cvAgreementDetailModal .modal-body{overflow:auto;min-height:0}
#cvAgreementDetailModal .modal-header{background:#e7efff;border-bottom:2px solid #087cfa;color:#087cfa}
#cvAgreementDetailModal .modal-title{font-size:16px;font-weight:700}
#cvAgreementDetailModal .modal-footer{padding:8px 16px}
</style>
<div class="form-group mb-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between"><label for="bookingAgreement"><strong>Booking Agreement (optional for general CV)</strong></label><small id="cvAvailableCommission" class="d-none text-muted font-weight-bold mb-2" role="status" aria-live="polite"></small></div>
    <div class="cv-agreement-picker">
    <div class="cv-agreement-select-wrap">
    @if($linkedCommission ?? false)
        <input type="hidden" name="booking_agreement_id" value="{{ $selectedAgreement }}">
    @endif
    <select id="bookingAgreement" @unless($linkedCommission ?? false) name="booking_agreement_id" @endunless class="form-control" @disabled($linkedCommission ?? false)>
        <option value="">General / no booking</option>
        @foreach($commissionAgreements ?? [] as $agreement)
            <option value="{{ $agreement->id }}" @selected($selectedAgreement === (int)$agreement->id)
                data-customer="{{ $agreement->customer_name }}" data-plot="{{ $agreement->plot_name ?? 'Unavailable' }}"
                data-dealer="{{ $agreement->dealer_name }}" data-booking="{{ $agreement->final_booking_number }}"
                data-summary-url="{{ route('commision.voucher.agreement',$agreement->id) }}"
                data-agreed="{{ $agreement->agreed_amount }}"
                @can('request dealer agreement revision') data-revision-url="{{ route('booking.dealer-revisions.store',$agreement->id) }}" @endcan
                data-historical="{{ $agreement->historical ? '1' : '0' }}">
                {{ $agreement->final_booking_number }} — {{ $agreement->plot_name ?? 'Plot unavailable' }} — {{ $agreement->customer_name }} — {{ $agreement->dealer_name }}{{ $agreement->historical ? ' (historical)' : '' }}
            </option>
        @endforeach
    </select>
    </div>
    <button id="cvShowAgreementDetail" type="button" class="btn btn-outline-primary btn-sm text-nowrap" aria-haspopup="dialog" aria-controls="cvAgreementDetailModal" disabled><i class="fas fa-eye mr-1"></i> Show Detail</button>
    </div>
</div>
@if($automaticBookingCommission ?? false)
<div id="cvAutomaticBookingCommission" class="d-none mb-3" aria-live="polite">
    <div class="row">
        <div class="col-md-4 form-group"><label>Agreed commission</label><input id="cvAgreedCommission" class="form-control" readonly></div>
        <div class="col-md-4 form-group"><label>Created vouchers</label><input id="cvCreatedCommission" class="form-control" readonly></div>
        <div class="col-md-4 form-group"><label>Remaining agreed</label><input id="cvRemainingCommission" class="form-control" readonly></div>
        <div class="col-md-6 form-group"><label>Dealer (automatic)</label><input id="cvAutomaticDealer" class="form-control" readonly></div>
        <div class="col-md-6 form-group"><label for="cvBookingCommissionAmount">Voucher amount</label><input id="cvBookingCommissionAmount" name="commission_amount" type="number" class="form-control" min="0.01" step=".01" disabled></div>
    </div>
    <div id="cvBookingCommissionMessage" role="status" class="text-warning small mb-2"></div>
    @can('request dealer agreement revision')
    <button type="button" class="btn btn-outline-secondary btn-sm mb-2" id="cvRevisionToggle">Request change to agreed commission</button>
    <div id="cvRevisionFields" class="border rounded p-2 mb-2 d-none">
        <div class="form-group"><label>Proposed agreed amount</label><input type="number" id="cvProposedAgreement" min="0" step=".01" class="form-control"></div>
        <div class="form-group"><label>Revision reason</label><textarea id="cvRevisionReason" class="form-control" maxlength="2000"></textarea></div>
        <button type="button" class="btn btn-primary btn-sm" id="cvRequestRevision">Submit for independent approval</button>
    </div>
    @endcan
    <details open><summary>Existing commission vouchers <span id="cvInlineHistoryCount"></span></summary>
        <div class="table-responsive mt-2"><table class="table table-sm table-bordered"><thead><tr><th>Voucher</th><th>Date</th><th>Amount</th><th>Status</th></tr></thead><tbody id="cvInlineHistoryRows"></tbody></table></div>
        <small>Use Show Detail for all pages of history.</small>
    </details>
</div>
@endif
{{-- The selector script moves this read-only dialog outside the voucher form before opening it. --}}
<div class="modal fade" id="cvAgreementDetailModal" tabindex="-1" role="dialog" aria-labelledby="cvAgreementDetailTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="cvAgreementDetailTitle">Booking Agreement Details</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body">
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
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary btn-sm" data-dismiss="modal">Close</button></div>
        </div>
    </div>
</div>
