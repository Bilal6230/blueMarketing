@extends('admin.layouts.master')
@section('title', $title ?? 'Cash Voucher')
@section('content')

    @php
        $voucherType = is_string($type) && in_array($type, ['CR', 'DR', 'CP', 'CCR', 'CDR', 'BOR', 'BOP'], true) ? $type : '';
        // Avoid resolving newly added route names while rendering the iframe:
        // deployments with stale route caches otherwise raise RouteNotFound.
        // Route registration is checked separately when the form is submitted.
        $cashOnlyAction = url('admin/finance/voucher/cash-only');
        $cashOnlyDraftAction = url('admin/finance/voucher/cash-only/draft');
        $isCashOnlySeries = in_array($voucherType, ['CCR','CDR'], true);
        $isBankVoucherSeries = in_array($displaySeries ?? '', ['BOR','BOP'], true);
        $supportsPassedSources = in_array($displaySeries ?? '', ['CR','DR','BOR','BOP'], true);
        $hideRedundantBankFields = $supportsPassedSources;
        $preferredCashCounterMappingId = (string) (collect($cashSettlementAccounts ?? [])->first()?->account_mapping_id ?? '');
        // Keep complex expressions outside Blade @json: its parser misreads nested parentheses.
        $passedBankSourceUrl = url('admin/finance/voucher/passed-sources');
        $passedBankDirection = in_array($displaySeries ?? '', ['CR','BOR'], true) ? 'receipt' : 'payment';
        $voucherCreateAction = $isCashOnlySeries ? $cashOnlyAction
            : ($fixedPaymentType !== null
                ? route('ledger.store.fixed_method', ['paymentType' => $fixedPaymentType])
                : route('ledger.store'));
        $voucherDraftAction = $isCashOnlySeries ? $cashOnlyDraftAction
            : ($fixedPaymentType !== null
                ? route('ledger.save_as_draft.fixed_method', ['paymentType' => $fixedPaymentType])
                : route('ledger.save_as_draft'));
    @endphp
    <style>
        @keyframes passedBankAmountShake {
            0%,100% { transform:translateX(0) }
            20%,60% { transform:translateX(-5px) }
            40%,80% { transform:translateX(5px) }
        }
        /* A TomSelect wrapper is structural, not a second input border. */
        #voucherForm .standard-counter-account .ts-wrapper {
            border:0 !important;
            padding:0 !important;
            background:transparent !important;
            box-shadow:none !important;
        }
        #voucherForm .standard-counter-account .ts-control {
            width:100%;
            min-height:38px;
            border:1px solid #ced4da;
            border-radius:6px;
            padding:7px 10px;
        }
        #voucherForm .standard-counter-account select.tomselected,
        #voucherForm .standard-counter-account select.ts-hidden-accessible {
            display:none !important;
        }
        #voucherForm .bank-posting-account .ts-wrapper {
            padding:0 !important;
            border:0 !important;
            background:transparent !important;
            box-shadow:none !important;
            min-width:0;
            height:auto !important;
        }
        #voucherForm .bank-posting-account .ts-control {
            width:100%;
            min-height:38px;
            padding:7px 10px;
            border:1px solid #ced4da;
            border-radius:6px;
            box-shadow:none;
            background:#fff;
        }
        #voucherForm .bank-posting-account .ts-wrapper.focus .ts-control {
            border-color:#80bdff;
            box-shadow:0 0 0 3px rgba(0,123,255,.12);
        }
        #voucherForm .bank-posting-account select.tomselected,
        #voucherForm .bank-posting-account select.ts-hidden-accessible {
            display:none !important;
        }
        #numberInput.passed-bank-amount-shake,
        #voucherForm .voucher-error-shake,
        #voucherForm .ts-wrapper.voucher-error-shake,
        #edit-voucher-form .voucher-error-shake {
            animation:passedBankAmountShake .38s ease-in-out;
        }

        /* Shared Cash / Bank Add voucher layout. */
        #voucherForm .voucher-amount-words-layout {
            display:grid;
            grid-template-columns:repeat(3,minmax(0,1fr));
            gap:14px 16px;
            margin:0;
            align-items:end;
            width:100%;
        }
        #voucherForm .voucher-amount-words-layout > [class*="col-"] {
            width:auto;
            max-width:none;
            min-width:0;
            flex:none;
            padding:0;
            margin:0 !important;
        }
        #voucherForm .voucher-amount-words-layout > .col-12:not(.bank-posting-account):not(.standard-counter-account):not(.voucher-amount-field):not(.voucher-amount-words) {
            grid-column:1 / -1;
        }
        #voucherForm .voucher-amount-words-layout > .bank-posting-account,
        #voucherForm .voucher-amount-words-layout > .voucher-amount-field {
            grid-column:span 1;
        }
        #voucherForm .voucher-amount-words-layout > .voucher-amount-words {
            grid-column:span 2;
        }
        #voucherForm .voucher-amount-words-layout > .voucher-amount-words input:disabled {
            background:#f1f5f9;
            color:#20364d;
            font-size:15px;
            font-weight:600;
            opacity:1;
            cursor:default;
        }
        @media (max-width:767px) {
            #voucherForm .voucher-amount-words-layout { grid-template-columns:repeat(2,minmax(0,1fr)); }
            #voucherForm .voucher-amount-words-layout > .voucher-amount-words { grid-column:span 1; }
        }
        @media (max-width:480px) {
            #voucherForm .voucher-amount-words-layout { grid-template-columns:minmax(0,1fr); }
            #voucherForm .voucher-amount-words-layout > .voucher-amount-words { grid-column:1; }
        }

        #edit-voucher-form .voucher-edit-words-field .voucher-words-output {
            background:#f1f5f9;
            color:#20364d;
            font-size:15px;
            font-weight:600;
            opacity:1;
        }
        #voucherForm .voucher-amount-words-layout > .standard-counter-account {
            grid-column:span 1;
        }
        body.daily-voucher-embedded #voucherForm > .row > .col-10 > .voucher-amount-words-layout > .standard-counter-account {
            grid-column:span 1 !important;
        }
        /* Override the embedded modal's generic .col-12 full-row selector. */
        body.daily-voucher-embedded #voucherForm > .row > .col-10 > .voucher-amount-words-layout > .bank-posting-account,
        body.daily-voucher-embedded #voucherForm > .row > .col-10 > .voucher-amount-words-layout > .voucher-amount-field {
            grid-column:span 1 !important;
        }
        body.daily-voucher-embedded #voucherForm > .row > .col-10 > .voucher-amount-words-layout > .voucher-amount-words {
            grid-column:span 2 !important;
        }
        @media (max-width:767px) {
            body.daily-voucher-embedded #voucherForm > .row > .col-10 > .voucher-amount-words-layout > .voucher-amount-words {
                grid-column:span 1 !important;
            }
        }


        @if(in_array($displaySeries ?? '', ['CR','DR','BOR','BOP'], true))
        #voucherForm .voucher-amount-words-layout > .voucher-amount-words,
        body.daily-voucher-embedded #voucherForm > .row > .col-10 > .voucher-amount-words-layout > .voucher-amount-words{grid-column:span 1!important}
        #voucherForm .voucher-amount-words-layout > :has(#display_voucher_number){order:1}
        #voucherForm .voucher-amount-words-layout > :has(.voucher-date){order:2}
        #voucherForm .voucher-amount-words-layout > .bank-posting-account,
        #voucherForm .voucher-amount-words-layout > .standard-counter-account{order:3}
        #voucherForm .voucher-amount-words-layout > :has(#acct_type){order:4}
        #voucherForm .voucher-amount-words-layout > :has(#accounts_id){order:5}
        #voucherForm .voucher-amount-words-layout > :has(#subaccounts_id){order:6}
        #voucherForm .voucher-amount-words-layout > .voucher-amount-field{order:7}
        #voucherForm .voucher-amount-words-layout > .voucher-amount-words{order:8}
        #voucherForm .voucher-amount-words-layout > .voucher-payment-type-field{order:9}
        #voucherForm .voucher-amount-words-layout > .bank_group{order:10}
        #voucherForm .voucher-amount-words-layout > :not(.bank_group):not(.voucher-amount-field):not(.voucher-amount-words):not(.voucher-payment-type-field):not(.bank-posting-account):not(.standard-counter-account):not(:has(#display_voucher_number)):not(:has(.voucher-date)):not(:has(#acct_type)):not(:has(#accounts_id)):not(:has(#subaccounts_id)){order:11}
        @endif


        /* CCR/CDR Add: account row above equal-width amount, words, attachment. */
        @if(in_array($displaySeries ?? '', ['CCR','CDR'], true))
        #voucherForm .voucher-amount-words-layout > :has(#display_voucher_number){order:1}
        #voucherForm .voucher-amount-words-layout > :has(.voucher-date){order:2}
        #voucherForm .voucher-amount-words-layout > .standard-counter-account{order:3}
        #voucherForm .voucher-amount-words-layout > :has(#acct_type){order:4}
        #voucherForm .voucher-amount-words-layout > :has(#accounts_id){order:5}
        #voucherForm .voucher-amount-words-layout > :has(#subaccounts_id){order:6}
        #voucherForm .voucher-amount-words-layout > .voucher-amount-field{order:7}
        #voucherForm .voucher-amount-words-layout > .voucher-amount-words{order:8}
        #voucherForm .voucher-amount-words-layout > .voucher-attachment-field{order:9}
        #voucherForm .voucher-amount-words-layout > :has(#detail){order:10}
        #voucherForm .voucher-amount-words-layout > :not(.standard-counter-account):not(.voucher-amount-field):not(.voucher-amount-words):not(.voucher-attachment-field):not(:has(#display_voucher_number)):not(:has(.voucher-date)):not(:has(#acct_type)):not(:has(#accounts_id)):not(:has(#subaccounts_id)):not(:has(#detail)){order:11}
        #voucherForm .voucher-amount-words-layout > .voucher-amount-words,
        #voucherForm .voucher-amount-words-layout > .voucher-attachment-field,
        body.daily-voucher-embedded #voucherForm > .row > .col-10 > .voucher-amount-words-layout > .voucher-amount-words,
        body.daily-voucher-embedded #voucherForm > .row > .col-10 > .voucher-amount-words-layout > .voucher-attachment-field{
            grid-column:span 1!important
        }
        @endif

        @if($embeddedVoucher ?? false)
        /* Embedded correction editor is displayed directly within the parent modal;
           no nested overlay or old voucher listing is visible. */
        @if(request()->filled('edit_ledger_id'))
        html body.daily-voucher-embedded .content-wrapper,
        html body.daily-voucher-embedded .main-content.page-content { display:none !important; }
        html body.daily-voucher-embedded #modal-edit {
            position:static !important; inset:auto !important; display:block;
            height:auto; width:100%; overflow:visible; opacity:1; padding:0 !important;
        }
        html body.daily-voucher-embedded #modal-edit .modal-dialog {
            margin:0; width:100%; max-width:100%; transform:none !important;
        }
        html body.daily-voucher-embedded #modal-edit .modal-content {border:0;box-shadow:none;border-radius:0}
        html body.daily-voucher-embedded #modal-edit .modal-header {padding:12px 18px}
        html body.daily-voucher-embedded #modal-edit .modal-body {padding:18px}
        html body.daily-voucher-embedded .modal-backdrop {display:none !important}
        html body.daily-voucher-embedded.modal-open {overflow:auto !important;padding-right:0 !important}
        @endif
        /* One isolated layout for voucher entry inside the Daily Entries modal. */
        body.daily-voucher-embedded { margin:0 !important; padding:0 !important; overflow-x:hidden; background:#fff; }
        body.daily-voucher-embedded #load_screen,
        body.daily-voucher-embedded .preloader,
        body.daily-voucher-embedded .main-header,
        body.daily-voucher-embedded .main-sidebar,
        body.daily-voucher-embedded .main-footer,
        body.daily-voucher-embedded .content-header,
        body.daily-voucher-embedded #toggleFilters,
        body.daily-voucher-embedded #filtersSection,
        body.daily-voucher-embedded #vouchersTable,
        body.daily-voucher-embedded #vouchersTable_wrapper,
        body.daily-voucher-embedded .dataTables_wrapper,
        body.daily-voucher-embedded #voucher-loader,
        body.daily-voucher-embedded #form-card-loader { display:none !important; }
        body.daily-voucher-embedded > .content-wrapper {
            position:static !important; display:block !important;
            float:none !important; transform:none !important;
            width:100% !important; max-width:100% !important;
            margin:0 !important; padding:0 !important; min-height:0 !important;
            background:#fff;
        }
        body.daily-voucher-embedded > .content-wrapper > .content,
        body.daily-voucher-embedded > .content-wrapper > .content > .container-fluid {
            width:100%; max-width:100%; margin:0; padding:0;
        }
        body.daily-voucher-embedded > .content-wrapper > .content > .container-fluid > .row {
            display:block; margin:0;
        }
        body.daily-voucher-embedded > .content-wrapper > .content > .container-fluid > .row > .col-12 {
            max-width:100%; padding:0; margin:0;
        }
        /* The global sidebar-collapse rule uses !important on margin-left.
           Match it only inside the embedded iframe, preserving the parent page. */
        body.daily-voucher-embedded > .content-wrapper,
        body.daily-voucher-embedded .content-wrapper,
        body.daily-voucher-embedded .main-content.page-content {
            margin-left:0 !important; margin-right:0 !important;
            width:100% !important; max-width:100% !important;
            padding-left:0 !important; padding-right:0 !important;
        }
        body.daily-voucher-embedded .content-wrapper .buttons {
            display:flex !important; align-items:center !important;
            gap:12px; padding:12px 22px 0; margin:0;
            background:#fff;
        }
        body.daily-voucher-embedded #voucher-tabs-container {
            min-width:0; max-width:calc(100% - 80px);
            margin-bottom:0 !important; flex-wrap:wrap;
            align-items:center; gap:8px !important;
        }
        body.daily-voucher-embedded #voucher-tabs {
            display:flex; flex-wrap:wrap; gap:8px !important;
        }
        body.daily-voucher-embedded #clear-vouchers { flex-shrink:0; }
        body.daily-voucher-embedded .custom_card { border:0; box-shadow:none; margin:0; width:100%; }
        body.daily-voucher-embedded .custom_card > .card-body { padding:18px 22px !important; background:#fff !important; }
        body.daily-voucher-embedded .custom_card > .card-body > .mb-3 { margin-bottom:16px !important; }
        body.daily-voucher-embedded .custom_card > .card-body h5 { font-size:1.05rem; color:#263a50; }
        body.daily-voucher-embedded #voucherForm { display:block; width:100%; }
        body.daily-voucher-embedded #voucherForm > .row { display:block; margin:0; }
        body.daily-voucher-embedded #voucherForm > .row > .col-10,
        body.daily-voucher-embedded #voucherForm > .row > .col-2 {
            flex:none; width:100%; max-width:100%; padding:0; margin:0;
        }
        body.daily-voucher-embedded #voucherForm > .row > .col-10 > .row {
            display:grid; grid-template-columns:repeat(3,minmax(0,1fr));
            gap:14px 16px; margin:0; align-items:end; width:100%;
        }
        body.daily-voucher-embedded #voucherForm > .row > .col-10 > .row > [class*="col-"] {
            width:auto; max-width:none; min-width:0; flex:none; padding:0; margin:0 !important;
        }
        body.daily-voucher-embedded #voucherForm > .row > .col-10 > .row > .col-12 { grid-column:1/-1; }
        body.daily-voucher-embedded #voucherForm label { display:block; font-size:.83rem; font-weight:600; margin-bottom:5px !important; color:#34465a; }
        body.daily-voucher-embedded #voucherForm input.form-control,
        body.daily-voucher-embedded #voucherForm select,
        body.daily-voucher-embedded #voucherForm .ts-control {
            width:100%; min-width:0; min-height:38px; height:auto;
            border-radius:6px; font-size:.875rem; box-sizing:border-box;
        }
        body.daily-voucher-embedded #voucherForm textarea { width:100%; min-height:100px; border-radius:6px; resize:vertical; }
        body.daily-voucher-embedded #voucherForm > .row > .col-2 { margin-top:18px; }
        body.daily-voucher-embedded #voucherForm > .row > .col-2 > .col-md-12 { padding:0; }
        body.daily-voucher-embedded #voucherForm .info-card { width:100%; max-width:none; padding:14px 16px; box-sizing:border-box; }
        body.daily-voucher-embedded #voucherForm .info-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:12px; }
        body.daily-voucher-embedded #voucherForm .info-item,
        body.daily-voucher-embedded #voucherForm .info-value { min-width:0; overflow-wrap:anywhere; }
        body.daily-voucher-embedded #dv-embedded-actions {
            display:flex; justify-content:flex-end; align-items:center;
            flex-wrap:wrap; gap:10px; border-top:1px solid #e6ebf2;
            margin-top:16px; padding:16px 0 4px;
        }
        body.daily-voucher-embedded #dv-embedded-actions .btn { min-width:135px; padding:9px 17px; }
        @media(max-width:767px){
            body.daily-voucher-embedded #voucherForm > .row > .col-10 > .row { grid-template-columns:repeat(2,minmax(0,1fr)); }
            body.daily-voucher-embedded #voucherForm .info-grid { grid-template-columns:repeat(2,minmax(0,1fr)); }
        }
        @media(max-width:480px){
            body.daily-voucher-embedded #voucherForm > .row > .col-10 > .row { grid-template-columns:minmax(0,1fr); }
            body.daily-voucher-embedded .custom_card > .card-body { padding:14px !important; }
        }
        @endif
        .page-item.active .page-link {
            background-color: {{ $pagination_color }} !important;
            color: #ffffff !important;
            border: 1px solid {{ $pagination_color }} !important;
        }
    
        @if(in_array($displaySeries ?? '', ['CR','DR','CCR','CDR','BOR','BOP'],true))
        /* Unified six-series Add/Edit: payment choice, amount, words. */
        #voucherForm .voucher-amount-words-layout > .voucher-amount-words,
        body.daily-voucher-embedded #voucherForm > .row > .col-10 > .voucher-amount-words-layout > .voucher-amount-words {
            grid-column:1 / -1!important;order:10!important
        }
        #voucherForm .voucher-amount-words-layout > .voucher-amount-words label,
        #edit-voucher-form .voucher-edit-words-field label{display:none!important}
        #voucherForm #voucher_amount_words,
        #edit-voucher-form #edit_amount_words,
        #voucherForm #voucher_amount_words:disabled,
        #edit-voucher-form #edit_amount_words:disabled{
            background:#000!important;color:#fff!important;-webkit-text-fill-color:#fff!important;
            opacity:1!important;font-size:16px!important;font-weight:750!important;
            border:1px solid #000!important;min-height:38px!important
        }
        #voucherForm #voucher_amount_words::placeholder,
        #edit-voucher-form #edit_amount_words::placeholder{color:#cbd5e1!important;-webkit-text-fill-color:#cbd5e1!important}
        @endif
        @if(in_array($displaySeries ?? '', ['CR','DR','BOR','BOP'],true))
        #voucherForm .voucher-amount-words-layout > .voucher-payment-type-field{
            order:7!important;grid-column:span 1!important
        }
        #voucherForm .voucher-amount-words-layout > .voucher-amount-field{
            order:8!important;grid-column:span 1!important
        }
        #voucherForm .voucher-amount-words-layout > .bank_group,
        #voucherForm .voucher-amount-words-layout > .cheque-purpose-group{
            display:none!important
        }
        @endif
        @if(in_array($displaySeries ?? '', ['CCR','CDR'],true))
        #voucherForm .voucher-amount-words-layout > .voucher-amount-words{order:8!important}
        @endif
        @if(($displaySeries ?? '') === 'CDR')
        /* CDR row: amount, attachment, and remaining balance. */
        #voucherForm .voucher-amount-words-layout > .voucher-attachment-field{order:8!important}
        #voucherForm .voucher-amount-words-layout > .cdr-remaining-field,
        body.daily-voucher-embedded #voucherForm > .row > .col-10 > .voucher-amount-words-layout > .cdr-remaining-field{
            grid-column:span 1!important;order:9!important;
        }
        #voucherForm .voucher-amount-words-layout > .voucher-amount-words{order:10!important}
        #voucherForm #cdr-remaining-balance{background:#f1f5f9;color:#20364d;font-weight:600;cursor:default}
        #voucherForm #cdr-remaining-balance.is-invalid{color:#dc3545!important;border-color:#dc3545!important;background-color:#fff2f2}
        #voucherForm .cdr-remaining-field:has(.is-invalid) label{color:#dc3545!important}
        @endif
        @if(in_array($displaySeries ?? '', ['CR','DR','BOR','BOP'],true))
        /* Bank is source-managed for these four families. Keep the legacy
           metadata inputs in DOM for compatibility, not on screen. */
        #voucherForm .voucher-amount-words-layout > .bank_group:has(#bank_id),
        #voucherForm .voucher-amount-words-layout > .bank_group.bm-bank-metadata-fallback{
            display:none!important
        }
        #voucherForm .voucher-amount-words-layout > .bank-source-balance-slot{
            order:9!important;grid-column:span 1!important;align-self:end
        }
        #voucherForm .voucher-amount-words-layout > .bank-source-balance-slot #passed-bank-balance{
            min-height:35px!important;display:flex;align-items:center;font-weight:600
        }
        @endif

        @if(in_array($displaySeries ?? '', ['DR','BOP'], true))
        #voucherForm .voucher-amount-words-layout > .dealer-payment-attachment-row{
            grid-column:1 / -1!important;
            order:11!important;
            display:grid;
            grid-template-columns:repeat(3,minmax(0,1fr));
            align-items:start;
            gap:14px 16px;
        }
        #voucherForm .dealer-payment-attachment-row:has(#commission-payment-field.d-none){grid-template-columns:minmax(0,2fr) minmax(0,1fr)}
        #voucherForm .dealer-payment-attachment-row > div{min-width:0}
        #voucherForm .dealer-payment-attachment-row .ts-wrapper{width:100%}
        #voucherForm .dealer-payment-attachment-row .form-control{width:100%}
        @media(max-width:575px){
            #voucherForm .voucher-amount-words-layout > .dealer-payment-attachment-row,
            #voucherForm .dealer-payment-attachment-row:has(#commission-payment-field.d-none){
                grid-template-columns:minmax(0,1fr);
            }
        }
        @endif
</style>


    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        {{-- <span class="{{ $class }}">
                            {{ $title }}
                        </span> --}}
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Dashboard</a></li>
                            <li class="breadcrumb-item active">{{ $title }}</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main content -->
        <section class="content">
            <div class="container-fluid">
                <div class="row">
                    <!-- Cash Voucher Form -->
                    <div class="col-12 mb-4">
                        <div class="buttons d-flex justify-content-between align-items-baseline">
                            <div class="d-flex gap-2 mb-3" style="gap: 10px;" id="voucher-tabs-container">
                                <button class="btn {{ $theme['primary'] }} btn-sm" id="add-new-voucher-btn">
                                    <i class="fas fa-plus"></i> {{ $isBankVoucherSeries ? 'Add New Bank Voucher' : 'Add New Cash Voucher' }}
                                </button>
                                <div id="voucher-tabs" class="d-flex gap-2" style="gap: 10px;">
                                    <div class="voucher-tab-wrapper position-relative">
                                        <button class="btn btn-primary btn-sm active voucher-tab"
                                            data-tab="1">Voucher#1</button>
                                    </div>
                                </div>
                            </div>
                            <button class="btn btn-danger btn-sm" id="clear-vouchers">
                                <i class="fas fa-minus"></i> Clear
                            </button>
                        </div>
                        <!-- Loader -->
                        <div id="voucher-loader" class="text-center" style="display: none;">
                            <div class="spinner-border text-primary" role="status">
                                <span class="sr-only">Loading...</span>
                            </div>
                            <p class="mt-2">Processing...</p>
                        </div>

                        <div class="custom_card">
                            <!-- Form Card Loader -->
                            <div id="form-card-loader" class="card-loader-overlay" style="display: none;">
                                <div class="spinner-border text-primary" role="status">
                                    <span class="sr-only">Loading...</span>
                                </div>
                                <p class="mt-2">Processing...</p>
                            </div>

                            <div class="card-body  {{ $theme['card_body'] }}">
                                <div class="mb-3 d-flex align-items-center justify-content-between">
                                    <h5 class="text-lg font-semibold"> {{ $title }}</h5>

                                    {{-- Buttons --}}
                                    <div class="d-flex justify-content-end mt-3" style="gap: 10px">
                                        <button type="button" class="btn {{ $theme['secondary'] }}" id="save-draft-button">Save as Draft</button>
                                        <button type="button" class="btn {{ $theme['primary'] }}" id="submit-button"
                                            tab-number="1">Save</button>
                                    </div>
                                </div>


                                @if(auth()->user()?->can('finance '.\App\Support\Finance\FinanceActionPermission::moduleForSeries((string)($displaySeries ?: ($type ?? 'CR'))).' create'))
                                    <form action="{{ $voucherCreateAction }}" method="POST" enctype="multipart/form-data"
                                        id="voucherForm">
                                        @csrf
                                        @if(!empty($displaySeries))<input type="hidden" name="display_series" value="{{ $displaySeries }}">@endif
                                        @if($supportsPassedSources)
                                        <input type="hidden" name="passed_source_method" id="passed_source_method" value="">
                                        <input type="hidden" name="passed_source_id" id="passed_source_id" value="">
                                        @endif
 @include('admin.finance.voucher.typed_posting_fields')
                                        <div class="row">
                                            <div class="col-10">
                                                <div class="row g-2 align-items-end voucher-amount-words-layout">

                                                    {{-- Serial No (hidden) --}}
                                                    <div class="col-12 d-none">
                                                        <label class="fbox mb-1">Serial No.</label>
                                                        <input type="text" value="1" name="action" hidden />
                                                        <input type="text"
                                                            class="form-control form-control-sm @error('reference') is-invalid @enderror"
                                                            name="reference" value="{{ old('reference') }}" autocomplete="off"
                                                            required>
                                                        @error('reference')
                                                            <div class="invalid-feedback d-block">{{ $message }}</div>
                                                        @enderror
                                                    </div>

                                                    {{-- Voucher No (small) --}}
                                                    <div class="col-6 col-md-3 col-lg-1">
                                                        <label class="fbox mb-1">Voucher No</label>
                                                        <input type="hidden"
                                                            name="voucher_number" id="voucher_number"
                                                            value="{{ $voucherType }}-{{ $latest_voucher_number ?? '' }}">
                                                        <input type="text" id="display_voucher_number" class="form-control form-control-sm"
                                                            value="{{ $latestDisplayVoucherNumber ?? ($voucherType.'-'.($latest_voucher_number ?? 1)) }}"
                                                            autocomplete="off" readonly>
                                                        @error('reference')
                                                            <div class="invalid-feedback d-block">{{ $message }}</div>
                                                        @enderror
                                                    </div>

                                                    {{-- Reference No (hidden) --}}
                                                    <div class="col-12 d-none">
                                                        <label class="fbox mb-1">Reference No</label>
                                                        <input type="text" class="form-control form-control-sm"
                                                            name="voucher"
                                                            value="{{ $voucherType }}-{{ $latest_voucher_number ?? '' }}"
                                                            autocomplete="off" readonly>
                                                        @error('reference')
                                                            <div class="invalid-feedback d-block">{{ $message }}</div>
                                                        @enderror
                                                    </div>

                                                    {{-- Date (small) --}}
                                                    <div class="col-6 col-md-3 col-lg-2">
                                                        <label class="fbox mb-1">Date</label>
                                                        <input type="text" name="date"
                                                            class="date voucher-date form-control form-control-sm" data-input>
                                                        <input type="hidden" id="hiddenDate" name="hiddenDate">
                                                        @error('date')
                                                            <div class="invalid-feedback d-block">{{ $message }}</div>
                                                        @enderror
                                                    </div>

                                                    @if($isBankVoucherSeries)
                                                    <div class="col-12 col-md-6 col-lg-4 bank-posting-account">
                                                        <label class="fbox mb-1" for="voucher_bank_counter_account">
                                                            {{ $displaySeries==='BOR' ? 'Debit Account (Bank)' : 'Credit Account (Bank)' }}
                                                            <span class="text-danger">*</span>
                                                        </label>
                                                        <select id="voucher_bank_counter_account"
                                                            name="bank_counter_account_id"
                                                            class="js-tomselect" required>
                                                            <option value="">Select project bank account</option>
                                                            @foreach(($bankSettlementAccounts ?? collect()) as $bankOption)
                                                                <option value="{{ $bankOption->id }}">
                                                                    {{ $bankOption->display_title ?: ($bankOption->bank_name.' / '.$bankOption->account_title) }}
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                    @endif
                                                    @if(in_array($displaySeries ?? '', ['CR','DR','CP','CCR','CDR'], true))
                                                    <div class="col-12 col-md-6 col-lg-4 standard-counter-account">
                                                        <label class="fbox mb-1" for="voucher_counter_account">
                                                            {{ ['CR'=>'Debit Account','DR'=>'Credit Account','CP'=>'Credit Account','CCR'=>'Debit Account (Cash)','CDR'=>'Credit Account (Cash)'][$displaySeries] ?? 'Opposite Posting Account' }}
                                                            <span class="text-danger">*</span>
                                                        </label>
                                                        <select id="voucher_counter_account" name="counter_account_id"
                                                            class="js-tomselect" required>
                                                            <option value="">Select opposite posting account</option>
                                                            @if(in_array($displaySeries ?? '', ['CCR','CDR'], true))
                                                                @foreach(($cashSettlementAccounts ?? collect()) as $cashOption)
                                                                    <option value="{{ $cashOption->account_mapping_id }}">{{ $cashOption->display_title }}</option>
                                                                @endforeach
                                                            @else
                                                            @foreach(($partyaccounts ?? collect()) as $accountOption)
                                                                <option value="{{ $accountOption->id }}">
                                                                    {{ $accountOption->headAccounting?->name ?? '' }} /
                                                                    {{ $accountOption->subheadAccounting?->name ?? '' }}
                                                                </option>
                                                            @endforeach
                                                            @endif
                                                        </select>
                                                    </div>
                                                    @endif

                                                    {{-- Shared Add voucher amount / words row --}}
                                                    <div class="col-12 col-md-6 col-lg-4 voucher-amount-field">
                                                        <label class="fbox mb-1" for="numberInput">Amount</label>
                                                        <input id="numberInput" oninput="formatAmount(this)" type="text"
                                                            class="form-control form-control-sm @error('amount') is-invalid @enderror"
                                                            placeholder="Amount" name="amount" value="{{ old('amount') }}">
                                                        @error('amount')
                                                            <div class="invalid-feedback d-block">{{ $message }}</div>
                                                        @enderror
                                                    </div>
                                                    <div class="col-12 col-md-6 col-lg-4 voucher-amount-words">
                                                        <label for="voucher_amount_words" class="fbox mb-1">Amount in Words</label>
                                                        <input id="voucher_amount_words" type="text"
                                                            class="form-control form-control-sm voucher-words-output"
                                                            placeholder="Amount in words will appear automatically"
                                                            value="" disabled readonly>
                                                    </div>

                                                    {{-- Account Type (small) --}}
                                                    <div class="col-6 col-md-3 col-lg-2">
                                                        <label class="fbox mb-1">Account Type</label>
                                                            <select
                                                                class="js-tomselect form-select form-select-sm @error('acct_type') is-invalid @enderror"
                                                                placeholder=" " autocomplete="off" name="acct_type"
                                                                id="acct_type">
                                                                <option value="">Select Account Type</option>
                                                                @foreach ($accountTypes as $accountType)
                                                                    <option value="{{ $accountType->id }}">{{ $accountType->name }}
                                                                    </option>
                                                                @endforeach
                                                            </select>
                                                        @error('acct_type')
                                                            <div class="invalid-feedback d-block">{{ $message }}</div>
                                                        @enderror
                                                    </div>

                                                    {{-- Accounts (wide) --}}
                                                    <div class="col-6 col-md-3 col-lg-2">
                                                        <label class="fbox mb-1">Accounts</label>
                                                        <select
                                                            class="js-tomselect form-select form-select-sm @error('accounts_id') is-invalid @enderror"
                                                            placeholder=" " name="accounts_id" id="accounts_id">
                                                            <option value=""></option>
                                                            @foreach ($headaccounts as $v)
                                                                <option value="{{ $v->head_accounting_id }}">
                                                                    {{ $v->headAccounting->name ?? '' }}
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                        @error('accounts_id')
                                                            <div class="invalid-feedback d-block">{{ $message }}</div>
                                                        @enderror
                                                    </div>

                                                    {{-- Child Account (wide) --}}
                                                    <div class="col-6 col-md-3 col-lg-3">
                                                        <label class="fbox mb-1">Child Account</label>
                                                        <select class="js-tomselect form-select form-select-sm"
                                                            placeholder=" " name="subaccounts_id" id="subaccounts_id">
                                                            <option value=""></option>
                                                            @foreach ($partyaccounts as $v)
                                                                @php
                                                                    $balance = $v->balance ?? 0;
                                                                    $balanceClass =
                                                                        $balance < 0 ? 'text-danger' : 'text-success';
                                                                @endphp
                                                                <option value="{{ $v->subhead_accounting_id }}">
                                                                    {{ $v->subheadAccounting->name ?? '' }}
                                                                    @if ($v->projectBankAccount)
                                                                        — Bank: {{ $v->projectBankAccount->bank_name }} / {{ $v->projectBankAccount->account_title }}
                                                                    @endif
                                                                    & Balance = {{ $v->balance_display ?? number_format($balance, 2) }}
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                        @error('subaccounts_id')
                                                            <div class="invalid-feedback d-block">{{ $message }}</div>
                                                        @enderror
                                                    </div>

                                                    @if(in_array($voucherType,['CCR','CDR'],true))<input type="hidden" id="payment_type" name="payment_type" value="1">@else
                                                    <div class="col-6 col-md-3 col-lg-2 voucher-payment-type-field {{ $fixedPaymentType !== null ? 'd-none' : '' }}">

                                                        <label class="fbox mb-1">Payment Type</label>
                                                        <select class="js-tomselect form-select form-select-sm"
                                                            placeholder=" " name="payment_type" id="payment_type">
                                                            <option value="" {{ $fixedPaymentType === null ? 'selected' : '' }}>Select Payment Type</option>
                                                            @unless($isBankVoucherSeries)<option value="1" {{ $fixedPaymentType === 1 ? 'selected' : '' }}>Cash</option>@endunless
                                                            <option value="2" {{ $fixedPaymentType === 2 ? 'selected' : '' }}>Online</option>
                                                            <option value="3" {{ $fixedPaymentType === 3 ? 'selected' : '' }}>Cheque</option>
                                                        </select>
                                                        @error('payment_type')
                                                            <div class="invalid-feedback d-block">{{ $message }}</div>
                                                        @enderror
                                                    </div>

                                                    @endif
                                                    @if($isBankVoucherSeries && $fixedPaymentType !== null)
                                                    <div class="col-6 col-md-3 col-lg-2 voucher-payment-type-field">
                                                        <label class="fbox mb-1">Payment Type</label>
                                                        <input class="form-control form-control-sm" readonly
                                                            value="{{ $fixedPaymentType === 3 ? 'Cheque' : 'Online' }}"
                                                            aria-label="Bank voucher payment method">
                                                    </div>
                                                    @endif
                                                    @if (!in_array($voucherType, ['CCR','CDR'], true) && isset($customPaymentMethods) && $customPaymentMethods->isNotEmpty())
                                                        <div class="col-6 col-md-3 col-lg-2">
                                                            <label class="fbox mb-1" for="custom_payment_method_id">Payment Method</label>
                                                            <select class="form-select form-select-sm" name="custom_payment_method_id" id="custom_payment_method_id">
                                                                <option value="">Standard method</option>
                                                                @foreach ($customPaymentMethods as $customMethod)
                                                                    <option value="{{ $customMethod->id }}" data-base-code="{{ $customMethod->base_method_code }}">
                                                                        {{ $customMethod->name }}
                                                                    </option>
                                                                @endforeach
                                                            </select>
                                                        </div>
                                                    @endif

                                                    @unless(in_array($voucherType, ['CCR','CDR'], true))
                                                    <div class="col-6 col-md-3 col-lg-2 bank_group" style="display: none">
                                                        <label class="fbox mb-1">Number</label>
                                                        <input id="t_number" type="text"
                                                            class="form-control form-control-sm @error('t_number') is-invalid @enderror"
                                                            placeholder="Transaction Number" name="t_number"
                                                            value="{{ old('t_number') }}">
                                                        @error('t_number')
                                                            <div class="invalid-feedback d-block">{{ $message }}</div>
                                                        @enderror
                                                    </div>

                                                    <div class="col-6 col-md-3 col-lg-2 bank_group" style="display: none">
                                                        <label class="fbox mb-1">Bank</label>
                                                        <select class="js-tomselect form-select form-select-sm"
                                                            placeholder=" " name="bank_id" id="bank_id">
                                                            <option value="">Bank</option>
                                                            @foreach (getPakistanBanks() as $v)
                                                                <option value="{{ $v['id'] }}">{{ $v['name'] }}
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                    <div class="col-6 col-md-3 col-lg-2 bank_group" style="display: none">
                                                        <label class="fbox mb-1">Passing Date</label>
                                                        <input type="text" name="passing_date" id="passing_date"
                                                            class="passing_date date form-control form-control-sm" data-input>
                                                        @error('passing_date')
                                                            <div class="invalid-feedback d-block">{{ $message }}</div>
                                                        @enderror
                                                    </div>
                                                    @if($supportsPassedSources)
                                                    <div class="col-6 col-md-3 col-lg-4 bank-source-balance-slot" style="display:none" aria-live="polite">
                                                        <div id="passed-bank-balance" class="small py-2 px-3 rounded" style="background:#eef6ff;border:1px solid #c9dff6;color:#264967;min-height:38px;"></div>
                                                    </div>
                                                    @endif
                                                    <div class="col-12 col-md-6 col-lg-4 cheque-purpose-group" style="display:none">
                                                        <label class="fbox mb-1" for="cheque_purpose">Cheque purpose</label>
                                                        <input type="text" name="cheque_purpose" id="cheque_purpose" maxlength="500"
                                                            class="form-control form-control-sm" placeholder="Purpose of this cheque">
                                                    </div>
                                                    @if (in_array($voucherType, ['CP','DR'], true))
                                                        <div class="col-6 col-md-3 col-lg-2 bank_group pending_status_group"
                                                            style="display: none">
                                                            <label class="fbox mb-1">Status</label>
                                                            <select class="form-control form-control-sm" name="pending_status"
                                                                id="pending_status" disabled>
                                                                <option value="1">Pass</option>
                                                                <option value="2">Return</option>
                                                                <option value="3">Cheque Bounce</option>
                                                            </select>
                                                        </div>
                                                    @endif
                                                    @endunless
                                                    <div class="col-12 col-md-12 col-lg-10" style="margin-top: 10px">
                                                        <label for="detail" class="fbox mb-1">Details</label>
                                                        <textarea id="detail" class="form-control @error('detail') input-error @enderror"
                                                            placeholder="Enter your details here..." name="detail" maxlength="255" required>{{ old('detail') }}</textarea>
                                                        @error('detail')
                                                            <div class="error-message">{{ $message }}</div>
                                                        @enderror
                                                    </div>
                                                    @if(in_array($displaySeries ?? '', ['DR','BOP'], true))
                                                    <div class="col-12 dealer-payment-attachment-row">
                                                    <div class="dealer-payment-picker">
                                                        <label class="fbox mb-1" for="dealer_payment_id">Dealer Payment (optional)</label>
                                                        <select id="dealer_payment_id" name="dealer_payment_id" class="js-tomselect">
                                                            <option value="">General payment / no dealer selection</option>
                                                            @foreach($dealerPaymentOptions ?? [] as $dealerOption)
                                                                <option value="{{ $dealerOption['id'] }}">{{ $dealerOption['code'] }} — {{ $dealerOption['name'] }} — {{ $dealerOption['sub_name'] }}</option>
                                                            @endforeach
                                                        </select>
                                                        <small id="dealer-payment-context" class="text-muted d-block" aria-live="polite"></small>
                                                    </div>
                                                    <div class="d-none" id="commission-payment-field">
                                                        <label class="fbox mb-1" for="commission_payment_detail_id">Approved Commission Voucher</label>
                                                        <select id="commission_payment_detail_id" class="js-tomselect">
                                                            <option value="">Select approved commission credit</option>
                                                        </select>
                                                        <small id="commission-payment-remaining" class="text-muted" aria-live="polite"></small>
                                                        <button type="button" class="btn btn-sm btn-outline-primary mt-1" id="commission-add-credit">Add CV</button>
                                                    </div>
                                                    <div class="voucher-attachment-field">
                                                            <label for="cash-voucher-attachment" class="fbox mb-1">Attachment / File Uploader (optional)</label>
                                                            <input type="file" class="form-control form-control-sm" id="cash-voucher-attachment"
                                                                name="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp">
                                                            @unless(in_array($displaySeries ?? '', ['CCR','CDR'], true))
                                                            <small class="text-muted">PDF or image, maximum 5 MB. Optional for every voucher.</small>
                                                            @endunless
                                                        </div>
                                                    </div>
                                                    <div class="col-12 d-none" id="commission-allocation-list">
                                                        <table class="table table-sm table-bordered mb-1">
                                                            <thead><tr><th>Commission Voucher</th><th>Available</th><th>Allocated Amount</th><th></th></tr></thead>
                                                            <tbody></tbody>
                                                        </table>
                                                        <small id="commission-allocation-total" aria-live="polite"></small>
                                                    </div>
                                                    @else
                                                    <div class="col-12 col-md-6 col-lg-4 voucher-attachment-field">
                                                            <label for="cash-voucher-attachment" class="fbox mb-1">Attachment / File Uploader (optional)</label>
                                                            <input type="file" class="form-control form-control-sm" id="cash-voucher-attachment"
                                                                name="attachment" accept=".pdf,.jpg,.jpeg,.png,.webp">
                                                            @unless(in_array($displaySeries ?? '', ['CCR','CDR'], true))
                                                            <small class="text-muted">PDF or image, maximum 5 MB. Optional for every voucher.</small>
                                                            @endunless
                                                        </div>
                                                    @endif
                                                    @if(($displaySeries ?? '') === 'CDR')
                                                        <div class="col-12 col-md-6 col-lg-4 cdr-remaining-field">
                                                            <label for="cdr-remaining-balance" class="fbox mb-1">Remaining Balance</label>
                                                            <input id="cdr-remaining-balance" type="text" class="form-control form-control-sm"
                                                                readonly placeholder="Select cash account" aria-live="polite">
                                                        </div>
                                                    @endif
                                                    @if (in_array($voucherType, ['CP','DR'], true))
                                                        <div class="col-12 mt-3" id="pendingPaymentsSection"
                                                            style="display: none;">
                                                            <div class="card border">
                                                            <div class="card-header py-2">
                                                                    <strong id="pendingPanelTitle">Pending Online/Check Clearance</strong>
                                                                </div>
                                                                <div class="card-body p-2">
                                                                    <div class="alert alert-info py-2 mb-2">
                                                                        Select a pending Online/Check receipt to update clearance status only. The selected amount stays locked and no duplicate Cash-Out voucher is created for the original receipt.
                                                                    </div>
                                                                    <input type="hidden" id="selected_pending_payment_id"
                                                                        name="selected_pending_payment_id" value="">
                                                                    @if(\App\Services\Finance\FinanceWorkflowAccess::enabled())
                                                                        <div class="row g-2 mb-2">
                                                                            <div class="col-md-5">
                                                                                <label for="bank_account_id" class="form-label mb-1">Project bank account for posting</label>
                                                                                <select id="bank_account_id" name="bank_account_id" class="form-control" data-bank-settlement-account disabled>
                                                                                    <option value="">Select configured bank account</option>
                                                                                    @foreach(($bankSettlementAccounts ?? collect()) as $bankAccount)
                                                                                        <option value="{{ $bankAccount->id }}" data-account-mapping-id="{{ $bankAccount->account_mapping_id }}">{{ $bankAccount->bank_name }} - {{ $bankAccount->account_title }}</option>
                                                                                    @endforeach
                                                                                </select>
                                                                            </div>
                                                                        </div>
                                                                    @endif
                                                                    <div class="table-responsive mb-2">
                                                                        <table class="table table-sm table-bordered mb-0"
                                                                            id="pendingPaymentsTable">
                                                                            <thead>
                                                                                <tr>
                                                                                    <th>Select</th>
                                                                                    <th>Source</th>
                                                                                    <th>Date</th>
                                                                                    <th>Voucher Number</th>
                                                                                    <th>Customer</th>
                                                                                    <th>Plot</th>
                                                                                    <th>Type</th>
                                                                                    <th>Bank</th>
                                                                                    <th>Number</th>
                                                                                    <th>Amount</th>
                                                                                    <th>Passing Date</th>
                                                                                </tr>
                                                                            </thead>
                                                                            <tbody></tbody>
                                                                        </table>
                                                                    </div>
                                                                    <div class="border rounded p-2 mb-2 bg-light d-none" id="pendingSelectedSummary">
                                                                        <strong>Selected voucher:</strong>
                                                                        <span id="pendingSummaryText"></span>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    @endif
                                                </div>
                                            </div>
                                            <div class="col-2">
                                                <div class="col-md-12">
                                                    <div class="info-card">
                                                        <h3 class="info-card-title">Party Information</h3>
                                                        <div class="info-grid">
                                                            <div class="info-item">
                                                                <span class="info-label">Phone:</span>
                                                                <span id="phone" class="info-value">Not provided</span>
                                                            </div>
                                                            <div class="info-item">
                                                                <span class="info-label">Address:</span>
                                                                <span id="address" class="info-value">Not provided</span>
                                                            </div>
                                                            <div class="info-item">
                                                                <span class="info-label">CNIC:</span>
                                                                <span id="cnic" class="info-value">Not provided</span>
                                                            </div>
                                                            <div class="info-item">
                                                                <span class="info-label">Balance:</span>
                                                                <span id="balance" class="info-value">$0.00</span>
                                                            </div>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </form>
                                    @if($embeddedVoucher ?? false)
                                        <div id="dv-embedded-actions" aria-label="Voucher actions"></div>
                                    @endif
                                @endif
                                <!-- Cash Voucher List -->
                                <button type="button" class="btn {{ $theme['primary'] }}"
                                    id="toggleFilters">Filters</button>

                                <div id="filtersSection" class="col-12 mb-4" style="display:none;">
                                    <x-finance.voucher-filter-card class="custom_card h-100">
                                            <div class="mb-3">
                                                <h5 class="text-lg font-semibold mb-3">Cash Voucher List</h5>
                                                <div class="row g-3 align-items-end">
                                                    <!-- Head Account -->
                                                    <div class="col-md-3">
                                                        <label for="filter_head_account">Head Account</label>
                                                        <select id="filter_head_account" name="filter_head_account[]"
                                                            class="form-control select2" multiple>
                                                            @foreach ($headaccounts as $account)
                                                                <option value="{{ $account->head_accounting_id }}">
                                                                    {{ $account->headAccounting->name }}
                                                                </option>
                                                            @endforeach
                                                        </select>


                                                    </div>

                                                    <!-- Subhead Account -->
                                                    <div class="col-md-3">
                                                        <label for="filter_subhead_account">Subhead Account</label>
                                                        <select id="filter_subhead_account"
                                                            name="filter_subhead_account[]" class="form-control select2"
                                                            multiple>
                                                            @foreach ($partyaccounts as $account)
                                                                <option value="{{ $account->subhead_accounting_id }}">
                                                                    {{ $account->subheadAccounting->name }}
                                                                </option>
                                                            @endforeach
                                                        </select>


                                                    </div>


                                                    <!-- Voucher Number -->
                                                    <div class="col-md-3">
                                                        <label for="filter_voucher_number">Voucher Number</label>
                                                        <input type="text" id="filter_voucher_number"
                                                            class="form-control" placeholder="Voucher Number">
                                                    </div>

                                                    <!-- Amount -->
                                                    <!-- Amount Min/Max -->
                                                    <div class="col-md-3">
                                                        <label for="filter_amount_min">Amount (Min)</label>
                                                        <input type="number" step="0.01" min="0"
                                                            id="filter_amount_min" class="form-control"
                                                            placeholder="Min amount">
                                                    </div>

                                                    <div class="col-md-3">
                                                        <label for="filter_amount_max">Amount (Max)</label>
                                                        <input type="number" step="0.01" min="0"
                                                            id="filter_amount_max" class="form-control"
                                                            placeholder="Max amount">
                                                    </div>

                                                    <!-- legacy single amount (hidden) - keeps old code/back-end safe if anything still reads it -->
                                                    <input type="hidden" id="filter_amount" value="">

                                                    <!-- Date -->
                                                    <!-- Date -->
                                                    {{-- <div class="col-md-3">
                                            <label for="filter_date">Date</label>
                                            <input type="text" id="filter_date" class="form-control date"
                                                placeholder="YYYY-MM-DD">
                                        </div> --}}
                                                    <!-- Date From -->
                                                    <div class="col-md-3">
                                                        <label for="filter_date_from">Date From</label>
                                                        <input type="text" id="filter_date_from"
                                                            class="form-control date" placeholder="YYYY-MM-DD">
                                                    </div>

                                                    <!-- Date To -->
                                                    <div class="col-md-3">
                                                        <label for="filter_date_to">Date To</label>
                                                        <input type="text" id="filter_date_to"
                                                            class="form-control date" placeholder="YYYY-MM-DD">
                                                    </div>


                                                    <div class="col-md-12 mt-3">
                                                        <button id="applyFilters"
                                                            class="btn {{ $theme['primary'] }} btn-sm">Apply
                                                            Filters</button>
                                                        <button id="resetFilters"
                                                            class="btn {{ $theme['secondary'] }} btn-sm">Reset</button>
                                                    </div>
                                                </div>
                                            </div>
                                    </x-finance.voucher-filter-card>
                                </div>
                            </div>
                        </div>
                    </div>



                    <!-- Table -->
                    @if(auth()->user()?->can('finance '.\App\Support\Finance\FinanceActionPermission::moduleForSeries((string)($displaySeries ?: ($type ?? 'CR'))).' view'))
                        <x-finance.voucher-table-card class="mb-3">
                        <div class="table-responsive">
                            <table id="vouchersTable" class="table table-bordered table-striped"
                                data-source="{{ $table_data_route }}">
                                <thead>
                                    <tr>
                                        <th>#</th>
                                        <th>Date</th>
                                        <th>Voucher Number</th>
                                        <th>Head Account</th>
                                        <th>Sub Head Account</th>
                                        <th>Detail</th>
                                        <th>Amount</th>
                                        @if(collect(['edit','delete','print'])->contains(fn($action)=>auth()->user()?->can('finance '.\App\Support\Finance\FinanceActionPermission::moduleForSeries((string)($displaySeries ?: ($type ?? 'CR'))).' '.$action)))
                                            <th>Action</th>
                                        @endif
                                    </tr>
                                </thead>
                                <tbody>
                                </tbody>
                            </table>
                        </div>
                        </x-finance.voucher-table-card>
                    @endif



                </div>
            </div>
        </section>
    </div>
    <!-- View Changes Modal -->
    <div class="modal fade" id="viewChangesModal" tabindex="-1" aria-labelledby="viewChangesModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title" id="viewChangesModalLabel">
                        <i class="fas fa-exchange-alt me-2"></i> Pending Changes
                    </h5>
                    <!-- Header close button removed -->
                </div>
                <div class="modal-body">
                    <table class="table table-bordered table-hover">
                        <thead>
                            <tr>
                                <th>Field</th>
                                <th>Old Value</th>
                                <th>New Value</th>
                            </tr>
                        </thead>
                        <tbody id="changesTableBody">
                            <!-- Dynamically filled by JS -->
                        </tbody>
                    </table>
                </div>
                <div class="modal-footer">
                    <!-- Footer close button remains -->
                </div>
            </div>
        </div>
    </div>



@if($supportsPassedSources)
    <div class="modal fade" id="passed-bank-source-modal" tabindex="-1" role="dialog"
        aria-labelledby="passed-bank-source-title" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="passed-bank-source-title">Select Passed Online/Cheque Record</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-info py-2 small mb-2">
                        Sirf verified records available hain. Ek source ke multiple vouchers ban sakte hain, sirf remaining amount tak.
                    </div>
                    <label class="sr-only" for="passed-bank-search">Search passed records</label>
                    <input id="passed-bank-search" type="search" class="form-control form-control-sm mb-2"
                        placeholder="Search transaction / cheque number" autocomplete="off">
                    <div class="table-responsive" style="max-height:340px;overflow-y:auto">
                        <table class="table table-sm table-bordered table-hover" id="passed-bank-table">
                            <thead><tr><th>Select</th><th>Date</th><th>Reference</th><th>Bank</th>
                                <th>Total</th><th>Remaining</th><th>Passed On</th><th>Status</th></tr></thead>
                            <tbody><tr><td colspan="8" class="text-muted text-center">Select payment type first.</td></tr></tbody>
                        </table>
                    </div>
                    <p class="small text-danger mb-0 d-none" id="passed-bank-error" role="alert"></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="passed-bank-apply" disabled>Apply Selected Record</button>
                </div>
            </div>
        </div>
    </div>
@endif

@endsection

@section('js')
    <script src="{{ asset('js/finance/verified-source-narration.js') }}"></script>
    @if(request()->filled('edit_ledger_id') && auth()->user()?->can('finance '.\App\Support\Finance\FinanceActionPermission::moduleForSeries((string)($displaySeries ?: ($type ?? 'CR'))).' edit'))
        <script>
            // Reuse the existing correction editor without navigating away from Daily Entries.
            $(function () {
                if (@json(request()->boolean('embed')) && window.jQuery) {
                    window.jQuery('#modal-edit').on('hidden.bs.modal', function () {
                        if (window.parent !== window) window.parent.postMessage({type:'daily-voucher-edit-cancelled'},window.location.origin);
                    });
                    window.jQuery('#modal-edit').on('shown.bs.modal', function () {
                        const editor=this;
                        // The form and its account choices are fully loaded at this point.
                        requestAnimationFrame(function () {
                            requestAnimationFrame(function () {
                                if (window.parent !== window) window.parent.postMessage({type:'daily-voucher-edit-ready'},window.location.origin);
                            });
                        });
                    });
                }
            });
            $(window).on('load', function () {
                const ledgerId = @json((int) request()->query('edit_ledger_id'));
                const voucherType = @json((string) request()->query('edit_voucher_type', ''));
                if (!ledgerId || !['CR', 'CP'].includes(voucherType) || !window.jQuery) return;
                const editTrigger = window.jQuery('<button type="button" class="btn-edit" style="display:none"></button>')
                    .attr('data-id', ledgerId)
                    .attr('data-voucher-type', voucherType)
                    .appendTo('body');
                editTrigger.trigger('click');
                editTrigger.remove();
            });
        </script>
    @endif
    @if($embeddedVoucher ?? false)
        <script>
            $('body').addClass('daily-voucher-embedded');
            $(function () {
                // The admin layout reserves sidebar space even when hidden.
                // Detach only the embedded entry workspace from that layout.
                const workspace=$('.main-content.page-content > .content-wrapper')[0];
                if(workspace && !@json(request()->filled('edit_ledger_id'))) {
                    $('body').append(workspace);
                    // Inline important beats the old global sidebar offset regardless
                    // of stylesheet order, while the parent directory is untouched.
                    workspace.style.setProperty('margin-left','0','important');
                    workspace.style.setProperty('margin-right','0','important');
                    workspace.style.setProperty('width','100%','important');
                    workspace.style.setProperty('max-width','100%','important');
                }
                // Move the original buttons; do not clone them or change their save/draft handlers.
                const footer=$('#dv-embedded-actions')[0];
                const save=$('#submit-button')[0];
                const actions=save?$(save).parent()[0]:null;
                if(footer && actions) {
                    $(actions).removeClass('mt-3');
                    $(footer).append(actions);
                }
            });
            // Inform the parent when the actual form exists, rather than waiting for
            // the master layout's external assets and window.load event.
            (function () {
                function ready() {
                    if (!$('#voucherForm')[0]) return;
                    const overlay = $('#load_screen')[0];
                    if (overlay) overlay.remove();
                    if (window.parent !== window && !@json(request()->filled('edit_ledger_id'))) {
                        // Let the DOM-ready tab initialization, workspace relocation,
                        // and two layout/paint frames complete before revealing the iframe.
                        requestAnimationFrame(function () {
                            requestAnimationFrame(function () {
                                window.parent.postMessage({type:'daily-voucher-form-ready'}, window.location.origin);
                            });
                        });
                    }
                }
                if (document.readyState === 'loading') {
                    $(ready);
                } else {
                    ready();
                }
            })();
        </script>
    @endif

    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script>
        let isDateChanged = false;
        $(function () {
            // TomSelect instances for this page are initialized by initTomSelects()
            // in the voucher tab manager below. Avoid a second init here because it
            // breaks the dependent account/subaccount change flow.
        });
        $(document).ready(function() {
            $(document).on('click', '.btn-view-changes', function() {
                const oldValues = $(this).data('old') || {};
                const newValues = $(this).data('new') || {};
                const submittedBy = $(this).data('submitted_by') || 'Unknown User';
                const record_id = $(this).data('record_id') || $(this).data('id'); // fallback to id
                const $tbody = $('#changesTableBody');
                const $modalFooter = $('#viewChangesModal .modal-footer');

                $tbody.empty();
                $modalFooter.find('.btn-approve, .btn-reject').remove(); // Remove old buttons if any

                // 🛑 Check if this is a delete request (only is_active changed to 0)
                if (Object.keys(newValues).length === 2 && newValues.is_active == 0) {
                    $tbody.html(`
                                        <tr>
                                            <td colspan="3" class="text-center text-danger fw-bold">
                                                <i class="fas fa-trash-alt me-2"></i>
                                                User <span class="text-primary">${submittedBy}</span> has requested to <strong>delete</strong> the ledger.
                                                ${newValues.delete_reason ? `<br><strong>Reason:</strong> ${newValues.delete_reason}` : ''}
                                            </td>
                                        </tr>
                                    `);
                } else {
                    // 📝 Show normal field changes
                    $.each(newValues, function(key, newVal) {
                        const oldVal = oldValues[key] ?? '<em class="text-muted">N/A</em>';
                        const safeNewVal = newVal ?? '<em class="text-muted">N/A</em>';
                        $tbody.append(`
                                            <tr>
                                                <td><strong>${key}</strong></td>
                                                <td>${oldVal}</td>
                                                <td class="text-primary fw-semibold">${safeNewVal}</td>
                                            </tr>
                                        `);
                    });
                }

                // ✅ Add Approve and Reject buttons dynamically
                const approveBtn = $(`
                                    <button class="btn btn-outline-success btn-approve" data-id="${record_id}" data-table="ledgers">
                                        <i class="fas fa-check"></i> Approve
                                    </button>
                                    `);
                const rejectBtn = $(`
                                        <button class="btn btn-outline-danger btn-reject" data-id="${record_id}" data-table="ledgers">
                                            <i class="fas fa-times"></i> Reject
                                        </button>
                                    `);

                // Append buttons before the Close button
                $modalFooter.prepend(approveBtn, rejectBtn);

                // Show Bootstrap modal
                const modal = new bootstrap.Modal($('#viewChangesModal')[0]);
                modal.show();
            });

        });
    </script>
    <script>
        $(function() {
            const textarea = $('.text-area')[0];
            const charCount = $('#char-count')[0];

            if (textarea && charCount) {
                $(textarea).on('input', function() {
                    $(charCount).text($(this).val().length);
                });
                $(charCount).text($(textarea).val().length);
            }
        });
    </script>

    <script>
        // Both Save and Save as Draft use the same validated confirmation flow.


        $(document).ready(function() {

            // Approve voucher
            $(document).on('click', '.btn-approve', function(e) {
                e.preventDefault();
                const id = $(this).data('id');
                const table = $(this).data('table');
                const container = $(this).closest('.admin_approval'); // full container to remove

                Swal.fire({
                    title: 'Approve Voucher?',
                    text: 'Are you sure you want to approve this voucher?',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, Approve',
                    cancelButtonText: 'Cancel',
                    customClass: {
                        confirmButton: 'btn btn-success me-2',
                        cancelButton: 'btn btn-secondary'
                    },
                    buttonsStyling: false
                }).then((result) => {
                    if (result.isConfirmed) {
                        $.ajax({
                            url: "{{ route('finance.voucher.approve', ['id' => 'ID_PLACEHOLDER']) }}"
                                .replace('ID_PLACEHOLDER', id),
                            type: 'POST',
                            data: {
                                _token: '{{ csrf_token() }}',
                                table: table
                            },
                            success: function() {
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Approved!',
                                    text: 'Voucher approved successfully.',
                                    timer: 100,
                                    showConfirmButton: false
                                });
                                // 🗑 Remove container completely
                                window.location.reload();

                            },
                            error: function(xhr) {
                                const error = xhr.responseJSON?.message ||
                                    'Something went wrong.';
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Error',
                                    text: error
                                });
                            }
                        });
                    }
                });
            });

            // Reject voucher
            $(document).on('click', '.btn-reject', function(e) {
                e.preventDefault();
                const id = $(this).data('id');
                const table = $(this).data('table');
                const container = $(this).closest('.admin_approval');

                Swal.fire({
                    title: 'Reject Voucher?',
                    text: 'Are you sure you want to reject this voucher?',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, Reject',
                    cancelButtonText: 'Cancel',
                    customClass: {
                        confirmButton: 'btn btn-danger me-2',
                        cancelButton: 'btn btn-secondary'
                    },
                    buttonsStyling: false
                }).then((result) => {
                    if (result.isConfirmed) {
                        $.ajax({
                            url: "{{ route('finance.voucher.reject', ['id' => 'ID_PLACEHOLDER']) }}"
                                .replace('ID_PLACEHOLDER', id),
                            type: 'POST',
                            data: {
                                _token: '{{ csrf_token() }}',
                                table: table
                            },
                            success: function() {
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Rejected!',
                                    text: 'Voucher rejected successfully.',
                                    timer: 100,
                                    showConfirmButton: false
                                });
                                // 🗑 Remove container completely
                                window.location.reload();
                            },
                            error: function(xhr) {
                                const error = xhr.responseJSON?.message ||
                                    'Something went wrong.';
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Error',
                                    text: error
                                });
                            }
                        });
                    }
                });
            });





            let accountTypeRequestSeq = 0;
            let childAccountRequestSeq = 0;

            function clearPartyInfo() {
                $('#cnic').text('Not provided');
                $('#phone').text('Not provided');
                $('#address').text('Not provided');
                $('#balance').text('$0.00');
            }

            function clearVoucherAccountSelection() {
                const tsAccounts = $('#accounts_id')[0]?.tomselect;
                const tsSubAccounts = $('#subaccounts_id')[0]?.tomselect;
                if (tsAccounts) {
                    tsAccounts.clear(true);
                    tsAccounts.clearOptions();
                    tsAccounts.refreshOptions(false);
                }
                if (tsSubAccounts) {
                    tsSubAccounts.clear(true);
                    tsSubAccounts.clearOptions();
                    tsSubAccounts.refreshOptions(false);
                }
            }

            function toggleAccountFieldsLoading(isLoading) {
                const tsAccounts = $('#accounts_id')[0]?.tomselect;
                const tsSubAccounts = $('#subaccounts_id')[0]?.tomselect;
                if (isLoading) {
                    tsAccounts?.disable();
                    tsSubAccounts?.disable();
                } else {
                    tsAccounts?.enable();
                }
            }

            function setChildFieldEnabled(enabled) {
                const tsSubAccounts = $('#subaccounts_id')[0]?.tomselect;
                if (!enabled) {
                    tsSubAccounts?.disable();
                    return;
                }
                tsSubAccounts?.enable();
            }

            function optionExists(selectId, value) {
                if (!value) return false;
                const ts = $('#'+$.escapeSelector(selectId))[0]?.tomselect;
                if (!ts) return false;
                return Object.prototype.hasOwnProperty.call(ts.options || {}, String(value));
            }

            $('#acct_type').change(function() {
                var acctType = $(this).val();
                clearPartyInfo();
                accountTypeRequestSeq += 1;
                const reqSeq = accountTypeRequestSeq;
                clearVoucherAccountSelection();
                toggleAccountFieldsLoading(true);
                setChildFieldEnabled(false);

                if (acctType) {
                    $.ajax({
                        url: '{{ route('get_account') }}',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            acct_type: acctType,
                            action: 'get_head',
                            active_only: true,
                            _token: '{{ csrf_token() }}'
                        },
                        success: function(data) {
                            if (reqSeq !== accountTypeRequestSeq) return;
                            const $accounts = $('#accounts_id');
                            const $subAccounts = $('#subaccounts_id');

                            const accountsEl = $accounts[0];
                            const tsAccounts = accountsEl?.tomselect;

                            const subAccountsEl = $subAccounts[0];
                            const tsSubAccounts = subAccountsEl?.tomselect;

                            if (tsAccounts) {
                                // Clear TomSelect options and selection
                                tsAccounts.clear(true);
                                tsAccounts.clearOptions();

                                // Also clear underlying <select>
                                $accounts.empty();

                                // Add placeholder
                                $accounts.append('<option value=""></option>');

                                // Loop and append to both <select> and TomSelect
                                $.each(data, function(_, value) {
                                    const opt = new Option(value.head_accounting.name,
                                        value.head_accounting_id);
                                    $accounts.append(opt);
                                    tsAccounts.addOption({
                                        value: value.head_accounting_id,
                                        text: value.head_accounting.name
                                    });
                                });

                                // Refresh TomSelect
                                tsAccounts.refreshOptions(false);
                                tsAccounts.enable();
                            }

                            if (tsSubAccounts) {
                                tsSubAccounts.clear(true);
                                tsSubAccounts.clearOptions();
                                $subAccounts.empty();
                                $subAccounts.append('<option value=""></option>');

                                // If you have subaccount data in response (optional)
                                if (data.subaccounts) {
                                    $.each(data.subaccounts, function(_, value) {
                                        const opt = new Option(value.name, value.id);
                                        $subAccounts.append(opt);
                                        tsSubAccounts.addOption({
                                            value: value.id,
                                            text: value.name
                                        });
                                    });
                                }

                                tsSubAccounts.refreshOptions(false);
                                tsSubAccounts.disable();
                            }
                            $('#voucherForm').trigger('passed-bank:heads-loaded');
                        },
                        error: function() {
                            if (reqSeq !== accountTypeRequestSeq) return;
                            console.log('Error fetching accounts');
                        },
                        complete: function() {
                            if (reqSeq !== accountTypeRequestSeq) return;
                            const hasAccountOptions = Object.keys($('#accounts_id')[0]?.tomselect?.options || {}).length > 0;
                            if (hasAccountOptions) {
                                $('#accounts_id')[0]?.tomselect?.enable();
                            } else {
                                $('#accounts_id')[0]?.tomselect?.disable();
                            }
                        }
                    });
                } else {
                    let tsAccounts = $('#accounts_id')[0].tomselect;
                    let tsSubAccounts = $('#subaccounts_id')[0].tomselect;
                    if (tsAccounts) tsAccounts.clearOptions();
                    if (tsSubAccounts) tsSubAccounts.clearOptions();
                    tsAccounts?.disable();
                    tsSubAccounts?.disable();
                }
            });


            // Similar change event for 'accounts_id' dropdown to fetch subaccounts based on account selection
            $('#accounts_id').change(function() {
                var accountID = $(this).val();
                clearPartyInfo();
                childAccountRequestSeq += 1;
                const reqSeq = childAccountRequestSeq;

                const tsSubAccounts = $('#subaccounts_id')[0]?.tomselect;
                if (tsSubAccounts) {
                    tsSubAccounts.clear(true);
                    tsSubAccounts.clearOptions();
                    tsSubAccounts.refreshOptions(false);
                    tsSubAccounts.disable();
                }

                if (accountID) {
                    $.ajax({
                        url: '{{ route('get_account') }}',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            accountID: accountID,
                            action: 'get_child',
                            active_only: true,
                            _token: '{{ csrf_token() }}'
                        },
                        success: function(data) {
                            if (reqSeq !== childAccountRequestSeq) return;
                            const $subAccounts = $('#subaccounts_id');
                            const subAccountsEl = $subAccounts[0];
                            const tsSubAccounts = subAccountsEl?.tomselect;

                            // Filter only matching items
                            const filteredData = $.grep(data, function(item) {
                                return item.head_accounting_id == accountID;
                            });

                            if (tsSubAccounts) {
                                // Clear TomSelect and <select>
                                tsSubAccounts.clear(true);
                                tsSubAccounts.clearOptions();
                                $subAccounts.empty();

                                // Add placeholder
                                $subAccounts.append(
                                    '<option value="">Select an option</option>');

                                // Append new options to both <select> and TomSelect
                                $.each(filteredData, function(_, value) {
                                    const text =
                                        `${value.subhead_accounting.name} — Balance: ${value.balance_display || value.balance}`;
                                    const opt = new Option(text, value
                                        .subhead_accounting_id);
                                    $subAccounts.append(opt);

                                    tsSubAccounts.addOption({
                                        value: value.subhead_accounting_id,
                                        text: text
                                    });
                                });

                                // Refresh dropdown
                                tsSubAccounts.refreshOptions(false);
                                tsSubAccounts.enable();
                            }
                            $('#voucherForm').trigger('passed-bank:subheads-loaded');

                        }

                    });
                } else {
                    $('#subaccounts_id')[0].tomselect.clearOptions();
                    $('#subaccounts_id')[0].tomselect.disable();
                }
            });

            $('#subaccounts_id').change(function() {
                var subaccountId = $(this).val();

                if (subaccountId !== '') {
                    $.ajax({
                        url: '{{ route('get-subaccount-details') }}',
                        type: 'POST',
                        data: {
                            subaccounts_id: subaccountId,
                            _token: '{{ csrf_token() }}'
                        },
                        success: function(response) {
                            let headId = response.headId;
                            let acctSelect = $('#accounts_id')[0].tomselect;
                            if (!acctSelect.getValue()) {
                                acctSelect.setValue(headId, true);
                            }

                            // $('#accounts_id').val(response.headId).trigger('change');
                            $('#cnic').text(response['cnic']); // Access data using the keys
                            $('#phone').text(response['phone']);
                            $('#balance').text(response['balance']);
                        },
                        error: function(error) {
                            console.log(error);
                        }
                    });
                }
            });

            $('#customer_id').change(function(e) {
                e.preventDefault();
                var customerId = $(this).val();

                if (customerId) {
                    fetchPlots(customerId);
                } else {
                    $('#plot_id').empty();
                    $('#plot_id').append('<option value="">Select an options</option>');
                }

            });
            $('#plot_id').change(function(e) {
                e.preventDefault();
                var plotId = $(this).val();
                if (plotId) {
                    $.ajax({
                        url: '/admin/get-plot-customer', // URL to your route
                        type: 'POST', // Use POST method for sending data
                        data: {
                            _token: '{{ csrf_token() }}', // Add CSRF token
                            plot_id: plotId // Pass project ID to server
                        },
                        success: function(data) {
                            let customerId = data.id;
                            // Update the UI based on the response
                            // let headId = response.headId;
                            let customerSelect = $('#customer_id')[0].tomselect;
                            customerSelect.setValue(customerId, true);
                            // let $select = $('#customer_id');
                            // let $options = $select.find('option');
                            // let $matchingOption = $options.filter(function() {
                            //     return $(this).val() == customerId;
                            // });
                            // if ($matchingOption.length > 0) {
                            //     $options.prop('selected', false); // clear previous selections
                            //     $matchingOption.prop('selected', true); // select matching one
                            //     $matchingOption.detach().appendTo($select);
                            // }
                        }
                    });
                }
            });
            $('#e_customer_id').change(function(e) {
                e.preventDefault();
                var customerId = $(this).val();

                if (customerId) {
                    eFetchPlots(customerId);
                } else {
                    $('#plot_id').empty();
                    $('#plot_id').append('<option value="">Select an options</option>');
                }

            });
            $('#e_plot_id').change(function(e) {
                e.preventDefault();
                var plotId = $(this).val();
                if (plotId) {
                    $.ajax({
                        url: '/admin/get-plot-customer', // URL to your route
                        type: 'POST', // Use POST method for sending data
                        data: {
                            _token: '{{ csrf_token() }}', // Add CSRF token
                            plot_id: plotId // Pass project ID to server
                        },
                        success: function(data) {
                            let customerId = data.id;
                            // Update the UI based on the response
                            // let headId = response.headId;
                            let customerSelect = $('#e_customer_id')[0].tomselect;
                            customerSelect.setValue(customerId, true);
                            // let $select = $('#customer_id');
                            // let $options = $select.find('option');
                            // let $matchingOption = $options.filter(function() {
                            //     return $(this).val() == customerId;
                            // });
                            // if ($matchingOption.length > 0) {
                            //     $options.prop('selected', false); // clear previous selections
                            //     $matchingOption.prop('selected', true); // select matching one
                            //     $matchingOption.detach().appendTo($select);
                            // }
                        }
                    });
                }
            });


            function fetchPlots(customerId) {
                $.ajax({
                    url: '/admin/get-plots-list',
                    type: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        project_id: '{{ getSelectedTown() }}',
                        customer_id: customerId
                    },
                    success: function(data) {
                        let plotEl = $('#plot_id')[0]; // DOM element
                        let tsPlot = plotEl.tomselect; // TomSelect instance
                        if (tsPlot) {
                            // tsPlot.addOption({
                            //     value: '',
                            //     text: 'Select an option'
                            // });
                            tsPlot.setValue('', true);
                            tsPlot.clearOptions(); // clear old options

                            $.each(data, function(key, plot) {
                                var plotType = (plot.type == 1) ? 'R- ' : 'C- ';
                                tsPlot.addOption({
                                    value: plot.plot_id,
                                    text: plotType + ' ' + plot.name
                                });
                            });

                            tsPlot.refreshOptions(false);
                        }
                        // $('#plot_id').empty();
                        // $('#plot_id').append('<option value="">Select an options</option>');
                        // $.each(data, function(key, plot) {
                        //     var plotType = (plot.type == 1) ? 'R- ' : 'C- ';
                        //     $('#plot_id').append('<option value="' + plot.plot_id + '">' +
                        //         plotType + ' ' + plot.name + '  </option>');
                        // });
                    }
                });
            }

            function eFetchPlots(customerId) {
                $.ajax({
                    url: '/admin/get-plots-list',
                    type: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        project_id: '{{ getSelectedTown() }}',
                        customer_id: customerId
                    },
                    success: function(data) {
                        let plotEl = $('#e_plot_id')[0]; // DOM element
                        let tsPlot = plotEl.tomselect; // TomSelect instance
                        if (tsPlot) {
                            // tsPlot.addOption({
                            //     value: '',
                            //     text: 'Select an option'
                            // });
                            tsPlot.setValue('', true);
                            tsPlot.clearOptions(); // clear old options

                            $.each(data, function(key, plot) {
                                var plotType = (plot.type == 1) ? 'R- ' : 'C- ';
                                tsPlot.addOption({
                                    value: plot.plot_id,
                                    text: plotType + ' ' + plot.name
                                });
                            });

                            tsPlot.refreshOptions(false);
                        }
                        // $('#plot_id').empty();
                        // $('#plot_id').append('<option value="">Select an options</option>');
                        // $.each(data, function(key, plot) {
                        //     var plotType = (plot.type == 1) ? 'R- ' : 'C- ';
                        //     $('#plot_id').append('<option value="' + plot.plot_id + '">' +
                        //         plotType + ' ' + plot.name + '  </option>');
                        // });
                    }
                });
            }

            @if (in_array($voucherType, ['CP','DR'], true))
                const pendingFetchUrl = "{{ route('finance.voucher.pending_bank_payments') }}";
                window.pendingRowsCache = window.pendingRowsCache || [];
                window.activePendingPaymentType = window.activePendingPaymentType || '2';
                window.pendingAmountMismatchMessage = 'Amount must match the selected pending voucher.';

                function getPendingTypeText(paymentType) {
                    return String(paymentType) === '3' ? 'Check' : 'Online';
                }

                function parseMoneyValue(value) {
                    const normalized = String(value || '').replace(/,/g, '').trim();
                    if (normalized === '' || Number.isNaN(Number(normalized))) {
                        return null;
                    }

                    return Number(normalized);
                }

                function formatMoneyValue(value) {
                    const numericValue = Number(value || 0);
                    return numericValue.toLocaleString(undefined, {
                        minimumFractionDigits: 2,
                        maximumFractionDigits: 2
                    });
                }

                window.normalizePendingMoneyValue = function(value) {
                    const parsed = parseMoneyValue(value);
                    return parsed === null ? null : parsed.toFixed(2);
                };

                function parseAmountForWords(value) {
                    const clean = String(value ?? '').replace(/,/g, '').trim();
                    if (clean === '') return null;
                    const number = Number(clean);
                    if (!Number.isFinite(number)) return null;
                    return number;
                }

                function clearAmountWords() {
                    $('#wordingAmount').text('');
                }

                function syncPendingAmountLock(selected = null, clearAmount = false) {
                    const $amountInput = $('#numberInput');

                    if (selected) {
                        const formattedAmount = formatMoneyValue(selected.amount || 0);
                        $amountInput
                            .val(formattedAmount)
                            .prop('readonly', true)
                            .attr('data-locked-from-pending', '1')
                            .attr('data-pending-amount', window.normalizePendingMoneyValue(selected.amount || 0));

                        if (parseAmountForWords(formattedAmount) !== null) {
                            convertToWords(formattedAmount);
                        } else {
                            clearAmountWords();
                        }
                    } else {
                        const wasLocked = $amountInput.attr('data-locked-from-pending') === '1';
                        $amountInput
                            .prop('readonly', false)
                            .removeAttr('data-locked-from-pending')
                            .removeAttr('data-pending-amount');

                        if (clearAmount && wasLocked) {
                            $amountInput.val('');
                            clearAmountWords();
                            return;
                        }

                        const currentAmount = $amountInput.val();
                        if (parseAmountForWords(currentAmount) !== null) {
                            convertToWords(currentAmount);
                        } else {
                            clearAmountWords();
                        }
                    }
                }

                function clearPendingSelection(clearAmount = false) {
                    const $amountInput = $('#numberInput');
                    const wasLocked = $amountInput.attr('data-locked-from-pending') === '1';

                    $('#selected_pending_payment_id').val('');
                    $('#pendingPaymentsTable tbody tr').removeClass('table-active');
                    $('input[name="selected_pending_payment"]').prop('checked', false);
                    $('#pendingSelectedSummary').addClass('d-none');
                    $('#pendingSummaryText').text('');
                    if (clearAmount && wasLocked) {
                        clearAmountWords();
                    }
                    syncPendingAmountLock(null, clearAmount);
                    const isNewCheque = String($('#payment_type').val() || '') === '3';
                    $('.cheque-purpose-group').toggle(isNewCheque);
                    $('#cheque_purpose').prop('required', isNewCheque);
                }

                function removeProcessedPendingRow(response) {
                    const responseIds = [
                        String(response?.selected_pending_payment_id || '').trim(),
                        String(response?.customer_ledger_id || '').trim()
                    ].filter(Boolean);

                    if (!responseIds.length) {
                        return;
                    }

                    window.pendingRowsCache = (window.pendingRowsCache || []).filter((row) => !responseIds.includes(String(row.id)));
                }

                window.resetPendingPaymentsUiAfterProcess = function(response) {
                    removeProcessedPendingRow(response);
                    $('#selected_pending_payment_id').val('');
                    clearPendingSelection(true);
                    populatePendingPaymentsTable(window.pendingRowsCache || []);

                    if (typeof loadPendingPayments === 'function') {
                        loadPendingPayments();
                    } else {
                        $('#payment_type').trigger('change');
                    }
                };

                function renderPendingRows() {
                    const $tbody = $('#pendingPaymentsTable tbody');
                    $tbody.empty();
                    const filtered = window.pendingRowsCache;
                    const pendingTypeText = getPendingTypeText(window.activePendingPaymentType);
                    $('#pendingPanelTitle').text(`Pending ${pendingTypeText} Clearance Status`);

                    if (!filtered.length) {
                        $tbody.append(`<tr><td colspan="11" class="text-center text-muted">No pending ${pendingTypeText} receipts found for this project.</td></tr>`);
                        return;
                    }

                    filtered.forEach(function(item) {
                        const checked = String($('#selected_pending_payment_id').val()) === String(item.id) ? 'checked' : '';
                        const isOnline = Number(item.payment_type) === 2;
                        const typeBadge = isOnline ? '<span class="badge bg-primary">Online</span>' : '<span class="badge bg-warning text-dark">Check</span>';
                        const source = item.transaction_type === 'PPR' ? 'Received Payment' : 'Cash In';
                        const pendingDays = item.pending_days !== undefined ? item.pending_days : '';
                        const row = `<tr class="pending-row ${checked ? 'table-active' : ''}" data-id="${item.id}">
                            <td><input type="radio" name="selected_pending_payment" value="${item.id}" ${checked}></td>
                            <td>${source}</td>
                            <td>${item.date || ''}</td>
                            <td>${item.voucher_number_display || ('Pending #' + item.id)}</td>
                            <td>${item.customer || ''}</td>
                            <td>${item.plot || ''}</td>
                            <td>${typeBadge}</td>
                            <td>${item.bank || ''}</td>
                            <td>${item.t_number || ''}</td>
                            <td>${formatMoneyValue(item.amount || 0)}</td>
                            <td>${item.passing_date || ''}${pendingDays !== '' ? ` <small class="text-muted">(${pendingDays}d)</small>` : ''}</td>
                        </tr>`;
                        $tbody.append(row);
                    });
                }

                function populatePendingPaymentsTable(rows) {
                    window.pendingRowsCache = rows || [];
                    renderPendingRows();
                }

                function loadPendingPayments() {
                    const paymentType = $('#payment_type').val();
                    window.activePendingPaymentType = (paymentType === '3') ? '3' : '2';
                    const requestData = {};
                    if (paymentType === '2' || paymentType === '3') {
                        requestData.payment_type = paymentType;
                    }
                    $('#pendingPaymentsTable tbody').html('<tr><td colspan="11" class="text-center text-muted">Loading pending clearance receipts...</td></tr>');
                    $.ajax({
                        url: pendingFetchUrl,
                        type: 'GET',
                        data: requestData,
                        dataType: 'json',
                        success: function(res) {
                            if (res?.status === 'success') {
                                populatePendingPaymentsTable(res.data || []);
                            } else {
                                populatePendingPaymentsTable([]);
                            }
                        },
                        error: function() {
                            populatePendingPaymentsTable([]);
                        }
                    });
                }

                window.syncPendingPanelFromPaymentType = function() {
                    const paymentType = String($('#payment_type').val() || '');
                    const isBankMode = paymentType === '2' || paymentType === '3';
                    $('#pending_status').prop('disabled', !isBankMode);
                    $('.pending_status_group').toggle(isBankMode);
                    if (paymentType === '2' || paymentType === '3') {
                        $('.bank_group').css('display', 'block');
                        $('#pendingPaymentsSection').show();
                        clearPendingSelection(true);
                        loadPendingPayments();
                    } else {
                        $('.bank_group').css('display', 'none');
                        $('#pendingPaymentsSection').hide();
                        $('#pending_status').val('1');
                        clearPendingSelection(true);
                        clearAmountWords();
                        window.pendingRowsCache = [];
                        renderPendingRows();
                    }
                };

                $(document).on('change', 'input[name="selected_pending_payment"]', function() {
                    const selectedId = $(this).val();
                    $('#selected_pending_payment_id').val(selectedId);
                    $('.cheque-purpose-group').hide();
                    $('#cheque_purpose').prop('required', false);
                    $('#pendingPaymentsTable tbody tr').removeClass('table-active');
                    $(this).closest('tr').addClass('table-active');
                    const selected = window.pendingRowsCache.find((row) => String(row.id) === String(selectedId));
                    if (selected) {
                        $('#pendingSummaryText').text(
                            `${selected.voucher_number_display || ('Pending #' + selected.id)} | ${selected.transaction_type === 'PPR' ? 'Received Payment' : 'Cash In'} | ${selected.bank || 'N/A'} | ${selected.t_number || 'N/A'} | ${formatMoneyValue(selected.amount || 0)}`
                        );
                        $('#pendingSelectedSummary').removeClass('d-none');
                        syncPendingAmountLock(selected);
                    } else {
                        $('#pendingSelectedSummary').addClass('d-none');
                        syncPendingAmountLock(null, false);
                    }
                });
            @endif

            $('#payment_type').change(function(e) {

                e.preventDefault();
                const isCheque = String($(this).val()) === '3';
                const pendingClearance = isCheque && String($('#selected_pending_payment_id').val() || '').trim() !== '';
                $('.cheque-purpose-group').toggle(isCheque && !pendingClearance);
                $('#cheque_purpose').prop('required', isCheque && !pendingClearance && !$('#passed_source_id').val());
                @if (in_array($voucherType, ['CP','DR'], true))
                    if (typeof window.syncPendingPanelFromPaymentType === 'function') {
                        window.syncPendingPanelFromPaymentType();
                    }
                @else
                    if ($(this).val() != '1') {
                        $('.bank_group').css('display', 'block');
                    } else {
                        $('.bank_group').css('display', 'none');
                    }
                @endif
            });

            @if(in_array($displaySeries ?? '', ['CR','DR','BOR','BOP'], true))
            function syncFourVoucherBankFields() {
                const method = String($('#voucherForm #payment_type').val() || '');
                $('#voucherForm .bank_group').toggle(method === '2' || method === '3');
                $('#voucherForm #t_number').attr('placeholder', method === '3' ? 'Cheque Number' : 'Transaction Number');
                // The independent legacy pending/clearance workflow still
                // requires its audit inputs. Only linked verified sources may
                // hide them safely.
                const manualBankFlow=['2','3'].includes(method) && !$('#passed_source_id').val();
                $('#voucherForm .bank_group:not(:has(#bank_id))').toggleClass('bm-bank-manual-flow',manualBankFlow);
                $('#voucherForm .cheque-purpose-group').toggleClass('bm-bank-manual-flow',manualBankFlow && method==='3');
                $('#cheque_purpose').prop('required',manualBankFlow && method==='3');
            }
            $('#voucherForm #payment_type').on('change.voucherVisibility', syncFourVoucherBankFields);
            syncFourVoucherBankFields();
            @endif
            $('#custom_payment_method_id').on('change', function() {
                const baseCode = $(this).find(':selected').data('base-code');
                if (!baseCode) return;
                const paymentType = $('#payment_type')[0]?.tomselect;
                if (paymentType) {
                    paymentType.setValue(String(baseCode), true);
                } else {
                    $('#payment_type').val(String(baseCode)).trigger('change');
                }
            });
            $('#payment_type').trigger('change');
            let selectedPassedRemainingCents=null;
            // Original short alert tone: no remote audio file or autoplay on page load.
            // Reuse the same AudioContext and resume from actual user gestures
            // (required by browsers, particularly inside an embedded iframe).
            let voucherAudioContext=null;
            function unlockVoucherErrorAudio(){
                const Context=window.AudioContext||window.webkitAudioContext;
                if(!Context)return null;
                try{
                    voucherAudioContext=voucherAudioContext||new Context();
                    if(voucherAudioContext.state==='suspended'){
                        voucherAudioContext.resume().catch(()=>{});
                    }
                    return voucherAudioContext;
                }catch(error){return null;}
            }
            $(document).one('pointerdown.voucherAudio keydown.voucherAudio touchstart.voucherAudio',unlockVoucherErrorAudio);
            let lastVoucherErrorToneAt=0;
            function playVoucherErrorTone(){
                if($.blueValidationFeedback){$.blueValidationFeedback.tone();return;}
                // The validation handler and SweetAlert wrapper may fire together.
                // One audible alert per action avoids duplicate overlapping tones.
                const nowMs=Date.now();
                if(nowMs-lastVoucherErrorToneAt<180)return;
                lastVoucherErrorToneAt=nowMs;
                const context=unlockVoucherErrorAudio();
                if(!context)return;
                const play=()=>{
                    try{
                        const now=context.currentTime;
                        // Two short descending tones have enough volume to be audible
                        // without depending on an absent MP3 or WAV asset.
                        $.each([0,0.17],function(index,delay){
                            const osc=context.createOscillator(),gain=context.createGain();
                            const t=now+delay;
                            osc.type='triangle';
                            osc.frequency.setValueAtTime(index===0?660:520,t);
                            osc.frequency.exponentialRampToValueAtTime(index===0?400:310,t+0.14);
                            gain.gain.setValueAtTime(0.0001,t);
                            gain.gain.exponentialRampToValueAtTime(0.14,t+0.018);
                            gain.gain.exponentialRampToValueAtTime(0.0001,t+0.15);
                            osc.connect(gain);gain.connect(context.destination);
                            osc.start(t);osc.stop(t+0.16);
                        });
                    }catch(error){}
                };
                if(context.state==='running')play();
                else context.resume().then(play).catch(()=>{});
            }
            function shakeVoucherField($field){
                if(!$field || !$field.length)return;
                const control=$field[0]?.tomselect
                    ? $($field[0].tomselect.wrapper) : $field;
                control.removeClass('voucher-error-shake');
                // Force a fresh animation on consecutive invalid submits.
                setTimeout(()=>control.addClass('voucher-error-shake'),0);
                setTimeout(()=>control.removeClass('voucher-error-shake'),440);
            }
            function markVoucherServerErrors(response,$form){
                const errors=response?.errors||{};
                $.each(errors,function(field){
                    const $input=$form.find('[name="'+String(field).replace(/[^a-zA-Z0-9_]/g,'')+'"]').first();
                    if(!$input.length)return;
                    $input.addClass('is-invalid');
                    shakeVoucherField($input);
                });
            }
            // Shared between the validation setup callback and the asynchronous save tab handler.
            window.blueVoucherErrorFeedback={markFields:markVoucherServerErrors,shake:shakeVoucherField,tone:playVoucherErrorTone};
            @if($supportsPassedSources)
            // Bind after the initial form setup: opening the source picker is a user action.
            // One project-scoped verified source can be selected for this form at a time.
            let passedBankRows=[],passedBankRequest=null,passedBankTimer=null;
            let lastSourceOverLimit=false;
            const sourceMoney=cents=>'Rs. '+(cents/100).toLocaleString('en-PK',{minimumFractionDigits:2,maximumFractionDigits:2});
            const sourceCents=value=>{
                const raw=String(value??'').replace(/,/g,'').trim();
                return /^\d+(?:\.\d{1,2})?$/.test(raw)?Math.round(Number(raw)*100):null;
            };
            function updateSourceBalance(){
                const $amount=$('#numberInput');
                if(selectedPassedRemainingCents===null)return;
                const raw=String($amount.val()||'').trim();
                const cents=raw===''?null:sourceCents(raw);
                const overflow=cents!==null && cents>selectedPassedRemainingCents;
                const remaining=cents===null?selectedPassedRemainingCents:Math.max(0,selectedPassedRemainingCents-cents);
                const $slot=$('.bank-source-balance-slot').show(),$balance=$('#passed-bank-balance');
                if(overflow){
                    const extra=cents-selectedPassedRemainingCents;
                    $balance.text('Extra '+sourceMoney(extra)+' entered — available '+sourceMoney(selectedPassedRemainingCents))
                        .css({background:'#fff1f2',borderColor:'#f3a6ad',color:'#a22132'});
                }else{
                    $balance.text('Available after this voucher: '+sourceMoney(remaining))
                        .css({background:'#eef6ff',borderColor:'#c9dff6',color:'#264967'});
                }
                $amount.toggleClass('is-invalid',overflow);
                $('#save-draft-button,#submit-button').prop('disabled',overflow);
                if(overflow && !lastSourceOverLimit){
                    shakeVoucherField($amount);
                    Swal.fire({toast:true,position:'top-end',icon:'error',
                        title:'Extra '+sourceMoney(cents-selectedPassedRemainingCents)+' entered',
                        text:'Amount must not exceed available balance of '+sourceMoney(selectedPassedRemainingCents),
                        showConfirmButton:false,timer:3200,timerProgressBar:true});
                }
                lastSourceOverLimit=overflow;
                $slot.toggleClass('text-danger',overflow);
            }
            // Avoid the named-route lookup during Blade render while route caches are refreshed.
            const passedBankUrl=@json($passedBankSourceUrl);
            const passedBankDirection=@json($passedBankDirection);
            // Auto-generated source evidence belongs to the selected verified
            // instrument, not to user-written narration. It is replaced (never
            // duplicated) when the selected source changes.
            function setPassedBankNarration(source){
                const result=$.financeVerifiedSourceNarration.set($('#detail'),source);
                if(!result.ok){
                    window.Swal.fire({icon:'warning',title:'Narration too long',text:result.message});
                }
                return result.ok;
            }
            function resetPassedBankSelection(){
                const hadSource=!!$('#passed_source_id').val();
                $('#passed_source_id,#passed_source_method').val('');
                selectedPassedRemainingCents=null;
                $('#numberInput').prop('readonly',false).removeAttr('data-bank-source-remaining').removeClass('is-invalid');
                $('.bank-source-balance-slot').hide();
                $('#passed-bank-balance').empty();
                lastSourceOverLimit=false;
                $('#save-draft-button,#submit-button').prop('disabled',false);
                $('#t_number').prop('readonly',false);
                if(hadSource){
                    setPassedBankNarration(null);
                    $('#t_number,#passing_date,#cheque_purpose').val('').trigger('change');
                    const $bank=$('#bank_id'),select=$bank.prop('tomselect');
                    if(select)select.clear(true);else $bank.val('').trigger('change');
                    $('#voucherForm').removeData('passed-account-pair');
                }
                $('#passed-bank-apply').prop('disabled',true);
            }
            function showPassedBankPicker(){
                const payment=String($('#payment_type').val()||'');
                if(payment!=='2'&&payment!=='3')return;
                $('#passed-bank-search').val('');
                $('#passed-bank-error').addClass('d-none').text('');
                $('#passed-bank-source-title').text('Select Passed '+(payment==='2'?'Online':'Cheque')+' Record');
                $('#passed-bank-source-modal').modal('show');
                fetchPassedBankRows();
            }
            function fetchPassedBankRows(){
                const payment=String($('#payment_type').val()||'');
                if(payment!=='2'&&payment!=='3')return;
                if(passedBankRequest)passedBankRequest.abort();
                $('#passed-bank-apply').prop('disabled',true);
                $('#passed-bank-table tbody').empty().append(
                    $('<tr>').append($('<td>',{colspan:8,'class':'text-center text-muted',text:'Loading verified records…'}))
                );
                passedBankRequest=$.ajax({
                    url:passedBankUrl,type:'GET',dataType:'json',
                    data:{method:payment==='2'?'online':'cheque',
                        direction:passedBankDirection,voucher_series:@json($displaySeries ?? $voucherType),search:$('#passed-bank-search').val()}
                }).done(function(response){
                    passedBankRows=response.data||[];
                    const $body=$('#passed-bank-table tbody').empty();
                    if(!passedBankRows.length){
                        $body.append($('<tr>').append($('<td>',{colspan:8,'class':'text-center text-muted',
                            text:'No verified records with remaining balance.'})));
                    }
                    $.each(passedBankRows,function(_,source){
                        const $row=$('<tr>');
                        $row.append($('<td>').append($('<input>',{type:'radio',name:'passed-bank-radio',
                            'class':'passed-bank-radio',value:source.id,'aria-label':'Select '+source.reference})));
                        $.each(['date','reference','bank','amount','remaining_amount','passing_date','status'],function(_,field){
                            $row.append($('<td>',{text:source[field]??''}));
                        });
                        $body.append($row);
                    });
                }).fail(function(xhr,status){
                    if(status==='abort')return;
                    passedBankRows=[];
                    $('#passed-bank-table tbody').empty().append($('<tr>').append($('<td>',{
                        colspan:8,'class':'text-danger',
                        text:xhr.responseJSON?.message||'Unable to retrieve verified records.'})));
                });
            }
            $('#passed-bank-source-modal').on('show.bs.modal',function(){
                $('#voucherForm .bank_group, #voucherForm .cheque-purpose-group').removeClass('bm-bank-manual-flow');
            }).on('hidden.bs.modal',function(){
                const method=String($('#payment_type').val()||'');
                if(['2','3'].includes(method) && !$('#passed_source_id').val()){
                    $('#voucherForm .bank_group').addClass('bm-bank-manual-flow');
                    $('#voucherForm .cheque-purpose-group').toggleClass('bm-bank-manual-flow',method==='3');
                }
            });
            $('#payment_type').on('change.passedBankSource',function(){
                resetPassedBankSelection();
                if(['2','3'].includes(String($(this).val()||''))){
                    showPassedBankPicker();
                }
            });
            $('#passed-bank-search').on('input',function(){
                clearTimeout(passedBankTimer);
                passedBankTimer=setTimeout(fetchPassedBankRows,250);
            });
            $('#voucherForm').on('passed-bank:heads-loaded',function(){
                const pair=$(this).data('passed-account-pair');
                if(!pair)return;
                const $head=$('#accounts_id'),control=$head.prop('tomselect');
                if(control)control.setValue(pair.head);
                else $head.val(pair.head).trigger('change');
            }).on('passed-bank:subheads-loaded',function(){
                const pair=$(this).data('passed-account-pair');
                if(!pair)return;
                const $sub=$('#subaccounts_id'),control=$sub.prop('tomselect');
                if(control)control.setValue(pair.sub);
                else $sub.val(pair.sub).trigger('change');
                $(this).removeData('passed-account-pair');
            });
            $('#passed-bank-table').on('change','.passed-bank-radio',function(){
                $('#passed-bank-apply').prop('disabled',!$(this).is(':checked'));
            });
            $('#passed-bank-apply').on('click',function(){
                const selectedId=String($('#passed-bank-table input[name="passed-bank-radio"]:checked').val()||'');
                const source=passedBankRows.find(v=>String(v.id)===selectedId);
                if(!source){$('#passed-bank-error').removeClass('d-none').text('Select one verified record.');return;}
                const payment=String($('#payment_type').val()||'');
                if(source.method!==(payment==='2'?'online':'cheque'))return;
                // Check narration capacity before selecting an instrument.
                if(!setPassedBankNarration(source))return;
                resetPassedBankSelection();
                $('#passed_source_id').val(source.id);
                $('#voucherForm .bank_group, #voucherForm .cheque-purpose-group').removeClass('bm-bank-manual-flow');
                setPassedBankNarration(source);
                $('#passed_source_method').val(source.method);
                $('#t_number').val(source.reference).prop('readonly',true).trigger('change');
                selectedPassedRemainingCents=Math.round(Number(source.remaining_amount)*100);
                $('#numberInput').val('').prop('readonly',false)
                    .attr('data-bank-source-remaining',source.remaining_amount);
                lastSourceOverLimit=false;
                updateSourceBalance();
                const $pass=$('#passing_date');
                const datePicker=$pass.prop('_flatpickr');
                if(datePicker)datePicker.setDate(source.passing_date,true,'Y-m-d');
                else $pass.val(source.passing_date).trigger('change');
                if(source.method==='cheque'){
                    $('#cheque_purpose').val('');
                    $('.cheque-purpose-group').show();
                }else{
                    $('#cheque_purpose').val('');
                    $('.cheque-purpose-group').hide();
                }
                // The selected verified source already supplies its bank evidence.
                // No second bank picker or fallback warning is required.
                const legacyBank=document.getElementById('bank_id');
                if(legacyBank?.tomselect)legacyBank.tomselect.clear(true);
                else $('#bank_id').val('');
                // Accounts and Child Account remain user-selected per partial voucher.
                if(passedBankDirection==='payment'){
                    $('#pendingPaymentsSection').hide();
                    $('#selected_pending_payment_id').val('');
                    $('#pending_status').prop('disabled',true);
                    $('.pending_status_group').hide();
                }
                $('.cheque-purpose-group').toggle(payment==='3');
                $('#cheque_purpose').prop('required',false);
                $('#passed-bank-source-modal').modal('hide');
                $('#numberInput').trigger('input.passedBankLimit');
            });
            $('#numberInput').on('input.passedBankLimit change.passedBankLimit',updateSourceBalance);
            @endif
            function normalizeDateForInput(value) {
                if (!value) return '';
                const raw = String(value).trim();
                if (/^\d{4}-\d{2}-\d{2}/.test(raw)) {
                    return raw.substring(0, 10);
                }
                return raw;
            }

            function setDateInputValue(selector, value) {
                const normalized = normalizeDateForInput(value);
                const el = $(selector)[0];
                if (!el) return;

                if (el._flatpickr) {
                    el._flatpickr.setDate(normalized || null, false, 'Y-m-d');
                } else {
                    $(selector).val(normalized);
                }
            }

            function ensureEditDatePickersInitialized() {
                [
                    '#edit_date',
                    '#edit_passing_date'
                ].forEach(function(selector) {
                    const el = $(selector)[0];
                    if (!el || el._flatpickr || typeof flatpickr === 'undefined') {
                        return;
                    }

                    flatpickr(el, {
                        enableTime: false,
                        dateFormat: "Y-m-d",
                        altInput: true,
                        altFormat: "F j, Y"
                    });
                });
            }

            function applyEditVoucherTheme(voucherType) {
                const $header = $('#modal-edit .modal-header');
                const $title = $('#modal-edit-title');
                const $updateButton = $('#edit-update-button');
                $header.removeClass('cash-in cash-out bg-secondary');
                $updateButton.removeClass('btn-success btn-danger btn-primary').addClass('btn-primary');
                if (voucherType === 'CR') {
                    $header.css({
                        'background-color': '#28a745',
                        'color': '#fff'
                    });
                    $title.text('Edit Credit Voucher (CR)');
                    $updateButton.removeClass('btn-primary').addClass('btn-success');
                } else if (voucherType === 'CP') {
                    $header.css({
                        'background-color': '#dc3545',
                        'color': '#fff'
                    });
                    $title.text('Edit Debit Voucher (DR)');
                    $updateButton.removeClass('btn-primary').addClass('btn-danger');
                } else {
                    $header.addClass('bg-secondary');
                    $header.css({
                        'background-color': '',
                        'color': ''
                    });
                    $title.text('Edit Voucher');
                }
            }

            function resetEditModalFields() {
                $('#edit_id').val('');
                $('#edit_voucher_number').val('');
                $('#edit_reason').val('');
                $('#edit_voucher_type').val('');
                setDateInputValue('#edit_date', '');
                $('#edit_amount').val('');
                $('#edit_detail').val('');
                $('#edit_t_number').val('');
                $('#edit_cheque_purpose').val('');
                setDateInputValue('#edit_passing_date', '');
                $('#edit_passing_status').val('');
                $('#edit_t_number_label').text('Number');

                const selectIds = ['edit_acct_type', 'edit_accounts_id', 'edit_subaccounts_id', 'edit_payment_type', 'edit_bank_id', 'edit_passing_status', 'edit_counter_account'];
                selectIds.forEach(function(selectId) {
                    const ts = $('#' + selectId)[0]?.tomselect;
                    if (ts) {
                        ts.clear(true);
                    }
                });

                $('.edit-bank-field').hide();
                @if(in_array($displaySeries ?? '', ['CR','DR','BOR','BOP'], true))
                $('#edit-voucher-form .customer-detail > :has(#edit_t_number), #edit-voucher-form .customer-detail > :has(#edit_bank_id), #edit-voucher-form .customer-detail > :has(#edit_passing_date), #edit-voucher-form .customer-detail > :has(#edit_passing_status), #edit-cheque-purpose-group').hide();
                @endif
                $('#edit-voucher-form .counter-edit-field, #edit-voucher-form .bank-counter-edit-field').hide();
                $('#edit_counter_account').prop('disabled',true).prop('required',false);
                $('#edit_bank_counter_account').val('');
                $('#edit_passing_status_group').hide();
                $('#edit-update-button').prop('disabled', false).text('Update');
            }

            function syncEditPaymentFields(paymentType, passingStatus) {
                const type = Number(paymentType || 1);
                const hasStatusValue = passingStatus !== null && passingStatus !== undefined && String(passingStatus) !== '';
                const showBankFields = type === 2 || type === 3;
                $('.edit-bank-field').toggle(showBankFields);
                @if(in_array($displaySeries ?? '', ['CR','DR','BOR','BOP'], true))
                // Display whole grid cells, avoiding empty slots when Cash or blank is selected.
                $('#edit-voucher-form .customer-detail > :has(#edit_t_number), #edit-voucher-form .customer-detail > :has(#edit_bank_id), #edit-voucher-form .customer-detail > :has(#edit_passing_date)').hide();
                @endif
                $('#edit-cheque-purpose-group').toggle(type === 3);
                $('#edit_cheque_purpose').prop('required',
                    !@json($hideRedundantBankFields) && type === 3);
                if (type === 2) {
                    $('#edit_t_number_label').text('Transaction Number');
                } else if (type === 3) {
                    $('#edit_t_number_label').text('Cheque Number');
                } else {
                    $('#edit_t_number_label').text('Number');
                }

                const shouldShowStatus = showBankFields && hasStatusValue;
                $('#edit_passing_status_group').toggle(shouldShowStatus);
                @if(in_array($displaySeries ?? '', ['CR','DR','BOR','BOP'], true))
                $('#edit-voucher-form .customer-detail > :has(#edit_passing_status)').hide();
                @endif
            }

            function loadEditAccountsByType(acctType) {
                return $.ajax({
                    url: '{{ route('get_account') }}',
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        acct_type: acctType,
                        action: 'get_head',
                        active_only: true,
                        _token: '{{ csrf_token() }}'
                    }
                });
            }

            function loadEditSubaccountsByHead(headId) {
                return $.ajax({
                    url: '{{ route('get_account') }}',
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        accountID: headId,
                        action: 'get_child',
                        active_only: true,
                        _token: '{{ csrf_token() }}'
                    }
                });
            }

            $('#edit_payment_type').change(function(e) {
                e.preventDefault();
                syncEditPaymentFields($(this).val(), $('#edit_passing_status').val());
            });

            @if (in_array($voucherType, ['CP','DR'], true))
                setTimeout(function() {
                    if (typeof window.syncPendingPanelFromPaymentType === 'function') {
                        window.syncPendingPanelFromPaymentType();
                    }
                }, 0);
            @endif

            $('#edit_acct_type').change(function() {
                var acctType = $(this).val();
                if (acctType) {
                    loadEditAccountsByType(acctType).done(function(data) {
                        let tsAccounts = $('#edit_accounts_id')[0]?.tomselect;
                        let tsSubAccounts = $('#edit_subaccounts_id')[0]?.tomselect;
                        if (tsAccounts) {
                            tsAccounts.clear(true);
                            tsAccounts.clearOptions();
                            $.each(data, function(key, value) {
                                tsAccounts.addOption({
                                    value: value.head_accounting_id,
                                    text: value.head_accounting.name
                                });
                            });
                            tsAccounts.refreshOptions(false);
                        }
                        if (tsSubAccounts) {
                            tsSubAccounts.clear(true);
                            tsSubAccounts.clearOptions();
                        }
                    }).fail(function() {
                        console.log('Error fetching accounts');
                    });
                } else {
                    let tsAccounts = $('#edit_accounts_id')[0].tomselect;
                    let tsSubAccounts = $('#edit_subaccounts_id')[0].tomselect;
                    if (tsAccounts) tsAccounts.clearOptions();
                    if (tsSubAccounts) tsSubAccounts.clearOptions();
                }
            });

            $('#edit_accounts_id').change(function() {
                var accountID = $(this).val();

                if (accountID) {
                    loadEditSubaccountsByHead(accountID).done(function(data) {
                        let subAccountsSelect = $('#edit_subaccounts_id')[0].tomselect;
                        let filteredData = $.grep(data, function(item) {
                            return item.head_accounting_id == accountID;
                        });
                        subAccountsSelect.clear(true);
                        subAccountsSelect.clearOptions();
                        $.each(filteredData, function(key, value) {
                            subAccountsSelect.addOption({
                                value: value.subhead_accounting_id,
                                text: value.subhead_accounting.name + ' — Balance: ' + (value.balance_display || value.balance)
                            });
                        });
                        subAccountsSelect.refreshOptions(false);
                    });
                } else {
                    $('#edit_subaccounts_id')[0].tomselect.clearOptions();
                }
            });

            $('#edit_subaccounts_id').change(function() {
                var subaccountId = $(this).val();

                if (subaccountId !== '') {
                    $.ajax({
                        url: '{{ route('get-subaccount-details') }}',
                        type: 'POST',
                        data: {
                            subaccounts_id: subaccountId,
                            _token: '{{ csrf_token() }}'
                        },
                        success: function(response) {
                            let headId = response.headId;
                            let acctSelect = $('#edit_accounts_id')[0].tomselect;
                            if (!acctSelect.getValue()) {
                                acctSelect.setValue(headId, true);
                            }
                        },
                        error: function(error) {
                            console.log(error);
                        }
                    });
                }
            });


            $(document).on("click", '.btn-edit', function() {
                let id = $(this).attr("data-id");
                let voucherType = $(this).attr("data-voucher-type");
                let voucherNumber = $(this).attr("data-voucher-number");
                resetEditModalFields();
                $('#edit_id').val(id);
                $('#edit-update-button').prop('disabled', true).text('Loading...');
                $('#modal-loading').modal({
                    backdrop: 'static',
                    keyboard: false,
                    show: true
                });
                $.ajax({
                    url: "{{ route('ledger.show') }}",
                    type: "POST",
                    dataType: "JSON",
                    data: {
                        id: id,
                        voucher_type: voucherType,
                        voucher_number: voucherNumber,
                        _token: "{{ csrf_token() }}"
                    },
                    success: function(data) {
                        const d = data.data || {};
                        $('#edit_id').val(d.id || id);
                        const cl = d.customer_ledger || {};
                        ensureEditDatePickersInitialized();

                        const voucherType = d.type || '';
                        const paymentType = Number(cl.payment_type || 1);
                        $('#edit_payment_type').data('bm-previous-method',String(paymentType));
                        const passingStatus = cl.passing_status;
                        let amount = Number(d.amount_display || 0);

                        applyEditVoucherTheme(d.type);
                        $("#edit_voucher_number").val(d.voucher_number_display || '');
                        $("#edit_voucher_type").val(voucherType);
                        setDateInputValue('#edit_date', d.date);
                        $("#edit_amount").val(amount);
                        $("#edit_detail").val(d.detail ?? '');
                        updateEditVoucherAmountWords();

                        const $counterField = $('#edit_counter_account');
                        const counterTs = $counterField[0]?.tomselect;
                        const counterId = String(d.counter_account_id || '');
                        const $counterRow = $('#edit-voucher-form .counter-edit-field');
                        const $bankCounterRow = $('#edit-voucher-form .bank-counter-edit-field');
                        const bankCounterId = String(d.bank_counter_account_id || '');
                        const displaySeries = String(d.voucher_number_display || d.type || '').split('-')[0];
                        $counterRow.hide();
                        $bankCounterRow.hide();
                        $counterField.prop('disabled',true).prop('required',false);
                        counterTs?.disable();
                        if(counterId) {
                            const $option = $counterField.find('option').filter(function(){
                                return String($(this).val()) === counterId;
                            });
                            // Preserve the selected mapping even when the existing
                            // voucher points at an account no longer offered for NEW postings.
                            if(!$option.length) {
                                $counterField.append($('<option/>',{
                                    value:counterId,
                                    text:'Existing account #'+counterId+' (not available for new postings)'
                                }));
                                counterTs?.addOption({
                                    value:counterId,
                                    text:'Existing account #'+counterId+' (not available for new postings)'
                                });
                            }
                            $('#edit_counter_account_label').text(
                                ({CR:'Debit Account',DR:'Credit Account',CP:'Credit Account',CCR:'Debit Account (Cash)',CDR:'Credit Account (Cash)'})[displaySeries] || 'Opposite Posting Account'
                            );
                            $counterRow.show();
                            $counterField.prop('disabled',false).prop('required',true);
                            counterTs?.enable();
                            if(counterTs) counterTs.setValue(counterId,true);
                            else $counterField.val(counterId);
                        } else {
                            counterTs?.clear(true);
                            $counterField.val('');
                            const firstConfigured=$counterField.find('option').filter(function(){
                                return String(this.value||'')!=='' && !this.disabled;
                            }).first();
                            if(firstConfigured.length && ['CR','DR','CCR','CDR'].includes(displaySeries)){
                                $counterRow.show();
                                $counterField.prop('disabled',false).prop('required',true);
                                counterTs?.enable();
                                if(counterTs)counterTs.setValue(String(firstConfigured.val()),true);
                                else $counterField.val(firstConfigured.val());
                            }
                        }
                        if(bankCounterId) {
                            const bankSide = displaySeries === 'BOR' ? 'Debit Account (Bank)' : 'Credit Account (Bank)';
                            $('#edit_bank_counter_account_label').text(bankSide);
                            $('#edit_bank_counter_account').val(d.bank_counter_label || 'Bank account #'+bankCounterId);
                            $bankCounterRow.show();
                        }
                        let eAccTypeSelect = $('#edit_acct_type')[0]?.tomselect;
                        let eAccSelect = $('#edit_accounts_id')[0]?.tomselect;
                        let eSubAccSelect = $('#edit_subaccounts_id')[0]?.tomselect;
                        let eTypeSelect = $('#edit_payment_type')[0]?.tomselect;
                        let eBankSelect = $('#edit_bank_id')[0]?.tomselect;
                        let eStatusSelect = $('#edit_passing_status')[0]?.tomselect;

                        const accountTypeId = String(d.account_type_id || '');
                        const headId = String(d.head_accounting_id || '');
                        const subheadId = String(d.subhead_accounting_id || '');

                        if (eAccTypeSelect && accountTypeId) {
                            eAccTypeSelect.setValue(accountTypeId, true);
                        }

                        loadEditAccountsByType(accountTypeId).done(function(accountsData) {
                            if (eAccSelect) {
                                eAccSelect.clear(true);
                                eAccSelect.clearOptions();
                                $.each(accountsData, function(key, value) {
                                    eAccSelect.addOption({
                                        value: value.head_accounting_id,
                                        text: value.head_accounting.name
                                    });
                                });
                                eAccSelect.refreshOptions(false);
                                eAccSelect.setValue(headId, true);
                            }
                            loadEditSubaccountsByHead(headId).done(function(subData) {
                                if (eSubAccSelect) {
                                    eSubAccSelect.clear(true);
                                    eSubAccSelect.clearOptions();
                                    let filteredData = $.grep(subData, function(item) {
                                        return String(item.head_accounting_id) === String(headId);
                                    });
                                    $.each(filteredData, function(key, value) {
                                        eSubAccSelect.addOption({
                                            value: value.subhead_accounting_id,
                                            text: value.subhead_accounting.name + ' — Balance: ' + (value.balance_display || value.balance)
                                        });
                                    });
                                    eSubAccSelect.refreshOptions(false);
                                    eSubAccSelect.setValue(subheadId, true);
                                }
                            }).always(function() {
                                if (eTypeSelect) {
                                    eTypeSelect.setValue(String(paymentType), true);
                                }
                                $('#edit_t_number').val(cl.t_number || '');
                                $('#edit_cheque_purpose').val(cl.cheque_purpose || '');
                                setDateInputValue('#edit_passing_date', cl.passing_date);
                                console.log('edit modal date mapping', {
                                    voucher_date: d.date,
                                    passing_date_from_response: cl.passing_date,
                                    normalized_passing_date: normalizeDateForInput(cl.passing_date),
                                    field_value_after_set: $('#edit_passing_date').val()
                                });
                                if (eBankSelect && cl.bank_id) {
                                    eBankSelect.setValue(String(cl.bank_id), true);
                                }
                                if (eStatusSelect && passingStatus !== null && passingStatus !== undefined && String(passingStatus) !== '') {
                                    eStatusSelect.setValue(String(passingStatus), true);
                                }
                                syncEditPaymentFields(paymentType, passingStatus);
                                $('#edit-update-button').prop('disabled', false).text('Update');
                                $('#modal-loading').modal('hide');
                                $('#modal-edit').modal({
                                    backdrop: 'static',
                                    keyboard: false,
                                    show: true
                                });
                            });
                        }).fail(function() {
                            if (eTypeSelect) {
                                eTypeSelect.setValue(String(paymentType), true);
                            }
                            $('#edit_t_number').val(cl.t_number || '');
                            $('#edit_cheque_purpose').val(cl.cheque_purpose || '');
                            setDateInputValue('#edit_passing_date', cl.passing_date);
                            console.log('edit modal date mapping', {
                                voucher_date: d.date,
                                passing_date_from_response: cl.passing_date,
                                normalized_passing_date: normalizeDateForInput(cl.passing_date),
                                field_value_after_set: $('#edit_passing_date').val()
                            });
                            if (eBankSelect && cl.bank_id) {
                                eBankSelect.setValue(String(cl.bank_id), true);
                            }
                            if (eStatusSelect && passingStatus !== null && passingStatus !== undefined && String(passingStatus) !== '') {
                                eStatusSelect.setValue(String(passingStatus), true);
                            }
                            syncEditPaymentFields(paymentType, passingStatus);
                            $('#edit-update-button').prop('disabled', false).text('Update');
                            $('#modal-loading').modal('hide');
                            $('#modal-edit').modal({
                                backdrop: 'static',
                                keyboard: false,
                                show: true
                            });
                        });
                    },
                    error: function(xhr) {
                        $('#modal-loading').modal('hide');
                        $('#edit-update-button').prop('disabled', false).text('Update');
                        Swal.fire({
                            icon: 'error',
                            title: 'Unable to load voucher',
                            text: xhr?.responseJSON?.message || 'Failed to open voucher for edit.'
                        });
                    }
                });
            });

            $(document).on("click", '.btn-delete', function() {
                let id = $(this).attr("data-id");
                let name = $(this).attr("data-name");
                $("#did").val(id);
                cashVoucherIsDeleting = false;
                setDeleteModalProcessing($('#modal-delete'), false);
                $('#modal-delete').modal({
                    backdrop: 'static',
                    keyboard: false,
                    show: true
                });
            });

            let cashVoucherIsDeleting = false;

            function setDeleteModalProcessing($modal, isProcessing, message = null) {
                const $text = $modal.find('.modal-text');
                const defaultText = $text.data('default-text') || 'Are you sure you want to delete?';
                const $submitButton = $modal.find('button[type="submit"]');
                const $closeButtons = $modal.find('[data-dismiss="modal"], .close, .btn-default');

                if (!$submitButton.data('default-html')) {
                    $submitButton.data('default-html', $submitButton.html());
                }

                if (isProcessing) {
                    $submitButton
                        .prop('disabled', true)
                        .html('<span class="spinner-border spinner-border-sm mr-1"></span> Checking ledger...');
                    $closeButtons.prop('disabled', true);
                    $text.text(message || 'Checking voucher status in ledger. Please wait...');
                    return;
                }

                $submitButton
                    .prop('disabled', false)
                    .html($submitButton.data('default-html') || 'Yes');
                $closeButtons.prop('disabled', false);
                $text.html(defaultText + ' <b id="delete-data"></b>');
            }

            $('#cashVoucherDeleteForm').on('submit', function(e) {
                e.preventDefault();

                if (cashVoucherIsDeleting) {
                    return;
                }

                const $form = $(this);
                const $modal = $('#modal-delete');
                cashVoucherIsDeleting = true;

                setDeleteModalProcessing($modal, true);

                $.ajax({
                    url: $form.attr('action'),
                    type: 'POST',
                    dataType: 'json',
                    headers: {
                        'Accept': 'application/json'
                    },
                    data: $form.serialize(),
                    success: function(response) {
                        $('#modal-delete').modal('hide');
                        Swal.fire({
                            icon: 'success',
                            title: 'Deactivated',
                            text: response?.message || 'Voucher deactivated successfully.'
                        });

                        if ($.fn.DataTable.isDataTable('#table-data')) {
                            $('#table-data').DataTable().ajax.reload(null, false);
                        } else {
                            window.location.reload();
                        }
                    },
                    error: function(xhr) {
                        const response = xhr?.responseJSON || {};
                        const isPostedBlock = response?.error_key === 'voucher_posted_to_ledger';

                        Swal.fire({
                            icon: isPostedBlock ? 'warning' : 'error',
                            title: isPostedBlock ? 'Cannot Delete' : 'Delete Failed',
                            text: isPostedBlock
                                ? 'Cannot delete this voucher because it has already been posted to the ledger.'
                                : (response?.message || 'Unable to delete voucher.')
                        });
                    },
                    complete: function() {
                        setDeleteModalProcessing($modal, false);
                        cashVoucherIsDeleting = false;
                    }
                });
            });

            $('#numberInput').on('input change', function() {
                const value = $(this).val();
                if (parseAmountForWords(value) === null) {
                    clearAmountWords();
                    return;
                }
                convertToWords(value);
            });
            $('#edit_amount').on('input', function() {
                eConvertToWords();
            });

            $('#edit-voucher-form').on('submit', function(e) {
                e.preventDefault();
                const $btn = $('#edit-update-button');
                const paymentType = String($('#edit_payment_type').val() || '');
                const payload = {
                    _token: '{{ csrf_token() }}',
                    _method: 'PUT',
                    id: $('#edit_id').val(),
                    date: $('#edit_date').val(),
                    accounts_id: $('#edit_accounts_id').val(),
                    subaccounts_id: $('#edit_subaccounts_id').val(),
                    counter_account_id: $('#edit_counter_account').prop('disabled')
                        ? null : $('#edit_counter_account').val(),
                    amount: $('#edit_amount').val(),
                    detail: $('#edit_detail').val(),
                    edit_reason: $.trim($('#edit_reason').val()),
                    payment_type: paymentType,
                    t_number: $('#edit_t_number').val(),
                    bank_id: $('#edit_bank_id').val(),
                    passing_date: $('#edit_passing_date').val(),
                    cheque_purpose: $('#edit_cheque_purpose').val(),
                    passing_status: $('#edit_passing_status').val()
                };
                if (!payload.passing_status && payload.passing_status !== 0) {
                    delete payload.passing_status;
                }

                if (!payload.amount || Number(String(payload.amount).replace(/,/g, '')) <= 0) {
                    shakeVoucherField($('#edit_amount')); playVoucherErrorTone();
                    Swal.fire({ icon: 'warning', title: 'Validation error', text: 'Amount is required.' });
                    return;
                }
                if (!payload.accounts_id) {
                    shakeVoucherField($('#edit_accounts_id')); playVoucherErrorTone();
                    Swal.fire({ icon: 'warning', title: 'Validation error', text: 'Account is required.' });
                    return;
                }
                if (!payload.subaccounts_id) {
                    shakeVoucherField($('#edit_subaccounts_id')); playVoucherErrorTone();
                    Swal.fire({ icon: 'warning', title: 'Validation error', text: 'Child account is required.' });
                    return;
                }
                if($('#edit-voucher-form .counter-edit-field').is(':visible') && !payload.counter_account_id) {
                    shakeVoucherField($('#edit_counter_account')); playVoucherErrorTone();
                    Swal.fire({ icon: 'warning', title: 'Validation error', text: 'Opposite posting account is required.' });
                    return;
                }
                if (!payload.detail) {
                    shakeVoucherField($('#edit_detail')); playVoucherErrorTone();
                    Swal.fire({ icon: 'warning', title: 'Validation error', text: 'Detail is required.' });
                    return;
                }
                if (payload.edit_reason.length < 3) {
                    shakeVoucherField($('#edit_reason')); playVoucherErrorTone();
                    Swal.fire({ icon: 'warning', title: 'Validation error', text: 'Reason for Edit must be at least 3 characters.' });
                    return;
                }
                if (!paymentType) {
                    shakeVoucherField($('#edit_payment_type')); playVoucherErrorTone();
                    Swal.fire({ icon: 'warning', title: 'Validation error', text: 'Payment type is required.' });
                    return;
                }
                if (!@json($hideRedundantBankFields)
                    && (paymentType === '2' || paymentType === '3') && (!payload.t_number || !payload.bank_id || !payload.passing_date)) {
                    Swal.fire({
                        icon: 'warning',
                        title: 'Validation error',
                        text: 'Number, bank and passing date are required for Online/Check.'
                    });
                    return;
                }
                if (!@json($hideRedundantBankFields)
                    && paymentType === '3' && !String(payload.cheque_purpose || '').trim()) {
                    shakeVoucherField($('#edit_cheque_purpose')); playVoucherErrorTone();
                    Swal.fire({ icon: 'warning', title: 'Validation error', text: 'Cheque purpose is required.' });
                    return;
                }

                $btn.prop('disabled', true).text('Updating...');
                $.ajax({
                    url: "{{ $fixedPaymentType !== null ? route('ledger.update.fixed_method', ['paymentType' => $fixedPaymentType]) : route('ledger.update') }}",
                    type: "POST",
                    dataType: "JSON",
                    data: payload,
                    success: function(response) {
                        if (@json($embeddedVoucher ?? false) && window.parent !== window) {
                            window.parent.postMessage({type:'daily-voucher-edit-saved',message:response?.message || 'Voucher updated successfully.'},window.location.origin);
                            return;
                        }
                        $('#modal-edit').modal('hide');
                        $('#table-data').DataTable().ajax.reload(null, false);
                        Swal.fire({
                            icon: 'success',
                            title: 'Updated',
                            text: response?.message || 'Voucher updated successfully.'
                        });
                    },
                    error: function(xhr) {
                        markVoucherServerErrors(xhr?.responseJSON,$('#edit-voucher-form'));
                        Swal.fire({
                            icon: 'error',
                            title: 'Update failed',
                            text: xhr?.responseJSON?.message || 'Unable to update voucher.'
                        });
                    },
                    complete: function() {
                        $btn.prop('disabled', false).text('Update');
                    }
                });
            });
            $(document).on("click", "#submit-button,#save-draft-button", function(e) {
                e.preventDefault();
                const $form=$('#voucherForm');
                if(!$form.length||$form.data('blue-save-busy'))return;
                const draft=this.id==='save-draft-button';
                if (typeof window.bmCdrCashValid === 'function' && !window.bmCdrCashValid(false)) return;
                const action=draft?@json($voucherDraftAction):@json($voucherCreateAction);
                $.blueValidationFeedback.clear($form);
                let isValid = true;
                let messages = [];
                const invalidFields=[];

                // Helper function
                function checkField(selector, message, extraCheck = null) {
                    const $field = $('#voucherForm').find(selector).first();
                    const raw = $field.val();
                    const val = String(raw == null ? '' : raw).trim();
                    const valid = !!$field.length && !!val && (!extraCheck || extraCheck(val));
                    $field.toggleClass('is-invalid', !valid);
                    const $control = $field[0] && $field[0].tomselect
                        ? $($field[0].tomselect.wrapper) : $field;
                    $control.toggleClass('is-invalid', !valid);
                    if (!valid) {
                        isValid = false;
                        messages.push(message);
                        invalidFields.push({field:$field,message:message});
                    } else {
                        $.blueValidationFeedback.clearField($field);
                    }
                }

                // Clear only this create form's validation markers.
                $('#voucherForm .cash-create-validation-error').remove();
                // Validate fields
                // checkField("[name='reference']", "Reference No is required.");
                checkField("[name='date']", "Date is required.");
                checkField("[name='acct_type']", "Account Type is required.");
                checkField("[name='accounts_id']", "Accounts is required.");
                checkField("[name='subaccounts_id']", "Child Account is required.");
                checkField("[name='detail']", "Details are required.");
                checkField("[name='payment_type']", "Payment Type is required.", function(val) {
                    return @json($isBankVoucherSeries) ? ['2','3'].includes(val) : ['1', '2', '3'].includes(val);
                });
                const paymentTypeCode = String($('#voucherForm #payment_type').val() || '');
                const pendingId = String($('#voucherForm #selected_pending_payment_id').val() || '').trim();
                if($('#passed_source_id').val() && selectedPassedRemainingCents!==null){
                    const cents=sourceCents($('#numberInput').val());
                    if(cents!==null && cents>selectedPassedRemainingCents){
                        isValid=false;
                        updateSourceBalance();
                    }
                }
                if (paymentTypeCode === '2' || paymentTypeCode === '3') {
                    checkField("[name='t_number']", "Transaction / Cheque Number is required.");
                    @if(!in_array($displaySeries ?? '', ['CR','DR','BOR','BOP'], true))
                    checkField("[name='bank_id']", "Bank is required.");
                    @endif
                    checkField("[name='passing_date']", "Passing Date is required.");
                    if (['CP','DR'].includes(@json($voucherType)) && !$('#passed_source_id').val()) {
                        checkField("[name='selected_pending_payment_id']", "Select a pending receipt before clearance.");
                        checkField("[name='pending_status']", "Clearance status is required.", function(val) {
                            return ['1', '2', '3'].includes(val);
                        });
                    }
                }
                if (paymentTypeCode === '3' && !pendingId && !$('#passed_source_id').val()) {
                    checkField("[name='cheque_purpose']", "Cheque Purpose is required.");
                }

                // Amount special check
                checkField("[name='amount']", "Valid amount is required.", function(val) {
                    val = val.replace(/,/g, ""); // remove commas
                    return !isNaN(val) && parseFloat(val) > 0;
                });

                const voucherVisible = String($('#voucherForm [name="voucher_number"]').val() || '');
                const voucherHidden = String($('#voucherForm [name="voucher"]').val() || '');
                const voucherRegex = /^(CR|DR|CP|CCR|CDR|BOR|BOP)-\d+$/;
                const visibleMatch = voucherVisible.match(voucherRegex);
                const hiddenMatch = voucherHidden.match(voucherRegex);
                if (!visibleMatch || !hiddenMatch || voucherVisible !== voucherHidden || visibleMatch[1] !== @json($voucherType)) {
                    isValid = false;
                    messages.push("Invalid voucher number. Please refresh and try again.");
                }

                const accountId = String($('#voucherForm [name="accounts_id"]').val() || '');
                const subAccountId = String($('#voucherForm [name="subaccounts_id"]').val() || '');
                const accountSelect = $('#accounts_id')[0];
                const subAccountSelect = $('#subaccounts_id')[0];
                const accountExists = accountSelect?.tomselect
                    ? !!accountSelect.tomselect.options[accountId] : !!$('#accounts_id option').filter(function() { return $(this).val() === accountId; }).length;
                const subAccountExists = subAccountSelect?.tomselect
                    ? !!subAccountSelect.tomselect.options[subAccountId] : !!$('#subaccounts_id option').filter(function() { return $(this).val() === subAccountId; }).length;
                if (!accountId || !subAccountId || !accountExists || !subAccountExists) {
                    isValid = false;
                    if(!accountId || !accountExists)shakeVoucherField($('#accounts_id'));
                    if(!subAccountId || !subAccountExists)shakeVoucherField($('#subaccounts_id'));
                    messages.push("Please reselect Account and Child Account.");
                }

                if (!isValid) {
                    e.preventDefault();
                    // Sound is tied to this validation action, not dependent
                    // on the global SweetAlert wrapper.
                    if(invalidFields.length)$.blueValidationFeedback.showFields(invalidFields);else $.blueValidationFeedback.tone();
                    $.blueUiFeedback.notify('warning',messages[0] || 'Please review your input and try again.','Validation error');
                    return;
                }
                const allocationError=$form.data('validateDealerAllocation')?.();
                if(allocationError){$.blueUiFeedback.notify('error',allocationError,'Validation error');return;}
                $form.data('blue-save-busy',true);
                $('#submit-button,#save-draft-button').prop('disabled',true);
                function unlock(){
                    $form.removeData('blue-save-busy');
                    if(typeof window.bmCdrCashValid==='function')window.bmCdrCashValid(false);
                    else $('#submit-button,#save-draft-button').prop('disabled',false);
                }
                $.blueUiFeedback.confirm({title:draft?'Save as draft?':'Save voucher?',text:draft?'Save these details as a draft?':'Confirm this voucher and save the record.',confirmText:draft?'Yes, Save Draft':'Yes, Save'}).then(function(confirmed){
                    if(!confirmed){unlock();return;}
                    $form.triggerHandler('blue:confirmed-voucher-save',[action,unlock]);
                },unlock);
            });


        });

        function parseAmountForWords(value) {
            const clean = String(value ?? '').replace(/,/g, '').trim();
            if (clean === '') return null;
            const number = Number(clean);
            if (!Number.isFinite(number)) return null;
            return number;
        }

        function clearAmountWords() {
            $('#wordingAmount').text('');
        }

        function convertToWords(value) {
            var numberInput = value;
            if (numberInput === undefined) {
                numberInput = $('#numberInput')[0]?.value;
            }

            var numericValue = parseAmountForWords(numberInput);
            var wordingTarget = $('#wordingAmount')[0];

            if (numericValue === null || numericValue <= 0) {
                clearAmountWords();
                return;
            }

            if (!wordingTarget) {
                return;
            }

            var wordingAmount = numberToWords.toWords(numericValue);
            wordingTarget.innerText = wordingAmount;
        }

        function updateEditVoucherAmountWords() {
            var raw=String($('#edit-voucher-form #edit_amount').val()||'').replace(/,/g,'').trim();
            var amount=Number(raw), words='';
            if(raw && Number.isFinite(amount) && amount>0 && window.numberToWords
                && typeof numberToWords.toWords==='function') words=numberToWords.toWords(amount);
            $('#edit_amount_words').val(words);
        }
        function eConvertToWords() { updateEditVoucherAmountWords(); }
        $(document).on('input change', '#edit-voucher-form #edit_amount', updateEditVoucherAmountWords);

        // Display-only Amount in Words, not submitted to backend.
        function updateVoucherAmountWords() {
            var raw=String($('#voucherForm #numberInput').val() || '').replace(/,/g,'').trim();
            var amount=Number(raw), words='';
            if (raw && Number.isFinite(amount) && amount>0 && window.numberToWords
                && typeof numberToWords.toWords==='function') words=numberToWords.toWords(amount);
            $('#voucher_amount_words').val(words);
        }
        $(document).on('input change', '#voucherForm #numberInput', updateVoucherAmountWords);
        $(updateVoucherAmountWords);

        @if(in_array($displaySeries ?? '', ['DR','BOP'], true))
        $(function(){
            const dealers=@json($dealerPaymentOptions ?? []);
            const cashAccounts=@json($cashSettlementAccounts ?? []);
            const cashMappings=@json($dealerPaymentCashOptions ?? []);
            const series=@json($displaySeries);
            const $form=$('#voucherForm'),$picker=$('#dealer_payment_id'),$context=$('#dealer-payment-context');
            if(!$picker.length)return;
            const $cv=$('#commission_payment_detail_id'),$cvField=$('#commission-payment-field'),$remaining=$('#commission-payment-remaining');
            let applying=false,cvRequest=null,cvGeneration=0,cvOptions=[];
            let automaticDetail=null;
            const $list=$('#commission-allocation-list');
            function updateAllocationTotal(){
                let cents=0;
                $list.find('input[data-allocation-amount]').each(function(){cents+=Math.round(Number($(this).val()||0)*100);});
                const payment=Math.round(Number(String($('#numberInput').val()||'0').replace(/,/g,''))*100);
                $('#commission-allocation-total').text('Allocated: Rs. '+(cents/100).toFixed(2)+' / Payment: Rs. '+(payment/100).toFixed(2));
                $list.toggleClass('d-none',!$list.find('tbody tr').length);
            }
            function addCredit(automatic=false){
                const id=String($cv.val()||''),item=cvOptions.find(x=>String(x.id)===id);
                if(!item||$list.find('tr[data-detail="'+id+'"]').length)return;
                const payment=Math.round(Number(String($('#numberInput').val()||'0').replace(/,/g,''))*100);
                let assigned=0;$list.find('[data-allocation-amount]').each(function(){assigned+=Math.round(Number($(this).val()||0)*100);});
                const suggested=Math.max(0,Math.min(Math.round(Number(item.available)*100),payment-assigned));
                const $row=$('<tr>').attr('data-detail',id);
                $('<td>').text(item.number+' — '+item.date).appendTo($row);
                $('<td>').text(item.available).appendTo($row);
                const $cell=$('<td>').appendTo($row);
                $('<input>',{type:'hidden',name:'commission_allocations['+id+'][detail_id]',value:id}).appendTo($cell);
                $('<input>',{type:'number',step:'0.01',min:'0.01',max:item.available,required:true,value:suggested>0?(suggested/100).toFixed(2):'',name:'commission_allocations['+id+'][amount]',class:'form-control form-control-sm'}).attr('data-allocation-amount','1').appendTo($cell);
                $('<td>').append($('<button>',{type:'button',class:'btn btn-sm btn-outline-danger commission-remove-credit',text:'Remove'})).appendTo($row);
                $list.find('tbody').append($row);if(automatic)automaticDetail=id;updateAllocationTotal();
            }
            $('#commission-add-credit').on('click',function(){addCredit();});
            $list.on('click','.commission-remove-credit',function(){automaticDetail=null;$(this).closest('tr').remove();updateAllocationTotal();});
            $form.on('input change','[data-allocation-amount]',function(){automaticDetail=null;updateAllocationTotal();});
            $form.on('input change','#numberInput',function(){
                if(automaticDetail&&$list.find('tbody tr').length===1){
                    const item=cvOptions.find(x=>String(x.id)===automaticDetail);
                    const amount=Math.round(Number(String($(this).val()||'0').replace(/,/g,''))*100);
                    if(item)$list.find('[data-allocation-amount]').val(amount>0?(Math.min(amount,Math.round(Number(item.available)*100))/100).toFixed(2):'');
                }
                updateAllocationTotal();
            });
            $form.data('validateDealerAllocation',function(){
                const selected=!!$picker.val(),rows=$list.find('tbody tr');
                if(!selected)return rows.length?'Select the dealer for these commission credits.':'';
                if(applying)return 'Wait for dealer accounts to load before saving.';
                if(!rows.length)return 'Select an approved commission credit to allocate the payment.';
                let total=0,invalid=false;
                rows.find('[data-allocation-amount]').each(function(){
                    const raw=String($(this).val()||''),amount=Math.round(Number(raw)*100);
                    if(!/^\d+(?:\.\d{1,2})?$/.test(raw)||amount<=0||amount>Math.round(Number(this.max)*100))invalid=true;
                    total+=amount;
                });
                const payment=Math.round(Number(String($('#numberInput').val()||'0').replace(/,/g,''))*100);
                return invalid?'Enter a valid amount within each CV balance.':total!==payment?'Allocated total must equal the voucher amount.':'';
            });
            function refreshCV(){
                const token=++cvGeneration, dealer=String($picker.val()||'');
                cvOptions=[];automaticDetail=null;$list.find('tbody').empty();updateAllocationTotal();
                if(cvRequest)cvRequest.abort();
                const ts=$cv.prop('tomselect');
                if(ts){ts.clear(true);ts.clearOptions();ts.disable();}
                else $cv.empty().append($('<option>',{value:'',text:'Select approved commission credit'}));
                $cvField.toggleClass('d-none',!dealer);$remaining.empty();
                if(!dealer)return;
                $remaining.text('Loading approved commission credits…');
                cvRequest=$.ajax({
                    url:@json(url('admin/finance/voucher/dealer-commission-options')),
                    data:{dealer_id:dealer,series:series},dataType:'json',cache:false
                }).done(function(response){
                    if(token!==cvGeneration)return;
                    const options=response.items||[];cvOptions=options;
                    options.forEach(function(item){
                        const option={value:String(item.id),text:item.number+' — '+item.date+' — Available Rs. '+item.available+' (Posted Rs. '+item.posted+', Pending Rs. '+item.pending+', Held Rs. '+item.held+')',available:item.available};
                        if(ts)ts.addOption(option);
                        else $cv.append($('<option>',{value:option.value,text:option.text}).attr('data-available',item.available));
                    });
                    if(ts){ts.refreshOptions(false);ts.enable();}
                    $remaining.text(options.length?'Select a credit to allocate automatically; add further credits if needed.':'No verified unpaid commission credits available.');
                }).fail(function(xhr,status){
                    if(token===cvGeneration&&status!=='abort')$remaining.text('Unable to load commission credits. Reselect dealer to retry.');
                });
            }
            $cv.on('change.commissionPayment',function(){
                const ts=$cv.prop('tomselect'),id=String($cv.val()||'');
                const amount=ts?ts.options[id]?.available:$cv.find('option:selected').attr('data-available');
                $remaining.text(amount?'Remaining commission: Rs. '+amount:'Select the exact commission credit.');
                if(id)addCredit(true);
            });

            function selectValue(selector,value){
                const $field=$(selector),ts=$field.prop('tomselect');
                if(ts)ts.setValue(String(value));
                else $field.val(String(value)).trigger('change');
            }
            function clearDealer(){
                if(applying||!$picker.val())return;
                const ts=$picker.prop('tomselect');
                if(ts)ts.clear(true);else $picker.val('');
                $context.empty();refreshCV();
            }
            function applyDealer(){
                const dealer=dealers.find(d=>String(d.id)===String($picker.val()));
                if(!dealer){$context.empty();return;}
                applying=true;
                let account=dealer;
                if(series==='DR'){
                    const cash=cashAccounts.map(c=>cashMappings.find(a=>String(a.id)===String(c.account_mapping_id))).find(Boolean);
                    if(!cash){
                        $context.text('Configure an active project Cash Account before saving.');
                        applying=false;return;
                    }
                    if(String($('#payment_type').val())!=='1')selectValue('#payment_type',1);
                    account=cash;
                    selectValue('#voucher_counter_account',dealer.mapping);
                }
                applying=true;
                $form.data('dealer-payment-pair',account);
                // Existing dependent Tom Select AJAX handlers load head/child options.
                const typeControl=$('#acct_type').prop('tomselect');
                if(typeControl)typeControl.setValue(String(account.type),true);
                else $('#acct_type').val(String(account.type));
                $('#acct_type').trigger('change');
                $context.text(series==='DR'?'Dealer debit / configured cash credit':'Dealer debit / selected verified bank credit');
            }
            $form.on('passed-bank:heads-loaded.dealerPayment',function(){
                const pair=$form.data('dealer-payment-pair');
                if(pair)selectValue('#accounts_id',pair.head);
            }).on('passed-bank:subheads-loaded.dealerPayment',function(){
                const pair=$form.data('dealer-payment-pair');
                if(!pair)return;
                selectValue('#subaccounts_id',pair.sub);
                $form.removeData('dealer-payment-pair');applying=false;
                if(String($('#subaccounts_id').val())!==String(pair.sub))$context.text('Account unavailable. Refresh and reselect dealer.');
            });
            $picker.on('change.dealerPayment',function(){
                applying=false;$form.removeData('dealer-payment-pair');applyDealer();refreshCV();
            });
            $form.on('change.dealerPayment','#acct_type,#accounts_id,#subaccounts_id,#voucher_counter_account,#payment_type',clearDealer);
        });
        @endif

        // Six-series counter account default: choose the first configured real option,
        // never silently overwrite a pre-existing selection or an Edit source mapping.
        @if(in_array($displaySeries ?? '', ['CR','DR','CCR','CDR','BOR','BOP'], true))
        function defaultCreateCounterAccount(){
            const selector=@json($isBankVoucherSeries ? '#voucher_bank_counter_account' : '#voucher_counter_account');
            const element=document.querySelector('#voucherForm '+selector);
            if(!element || String($(element).val()||'')!=='')return;
            const $options=$(element).find('option').filter(function(){return String(this.value||'').trim()!=='' && !this.disabled;});
            if(!$options.length)return;
            const preferred=@json($preferredCashCounterMappingId);
            const cashCandidate=$options.filter(function(){return String(this.value)===String(preferred);}).first();
            const $chosen=cashCandidate.length?cashCandidate:$options.first();
            if(element.tomselect)element.tomselect.setValue(String($chosen.val()),true);
            else $(element).val($chosen.val());
        }
        $(document).ready(function(){
            defaultCreateCounterAccount();
            // TomSelect/tab restoration can replace the initial selector after DOM ready.
            setTimeout(defaultCreateCounterAccount,100);
            @if(($displaySeries ?? '') === 'CDR')
            const balances = @json($cdrCashBalances ?? []);
            const money = cents => (cents / 100).toLocaleString('en-PK', {minimumFractionDigits:2,maximumFractionDigits:2});
            let wasOverflow=false;
            function validateCash(notify=true){
                const $amount=$('#numberInput'),$remaining=$('#cdr-remaining-balance');
                const id=String($('#voucher_counter_account').val()||'');
                const raw=String($amount.val()||'').replace(/,/g,'').trim();
                const parsed=/^\d{1,10}(?:\.\d{0,2})?$/.test(raw)?Math.round(Number(raw)*100):null;
                const known=Object.prototype.hasOwnProperty.call(balances,id)
                    && Number.isSafeInteger(Number(balances[id]));
                const available=known?Number(balances[id]):0;
                const overflow=known && parsed!==null && parsed>0 && parsed>available;
                const valid=known && parsed!==null && parsed>0 && !raw.endsWith('.') && !overflow;
                $remaining.val(known?'Rs. '+money(available-(parsed??0)):'');
                if(overflow){
                    $amount.add($remaining).addClass('is-invalid').attr('aria-invalid','true');
                    if(!wasOverflow && notify){
                        $.blueValidationFeedback.invalid($amount,false);
                        $.blueValidationFeedback.invalid($remaining,false);
                        $.blueValidationFeedback.tone();
                    }
                }else if(wasOverflow){
                    $.blueValidationFeedback.clearField($amount);
                    $.blueValidationFeedback.clearField($remaining);
                }
                wasOverflow=overflow;
                $('#submit-button,#save-draft-button').prop('disabled',!valid || !!$('#voucherForm').data('blue-save-busy'));
                return valid;
            }
            window.bmCdrCashValid=validateCash;
            window.bmCdrRefreshAvailable=function(id,cents){
                if(Object.prototype.hasOwnProperty.call(balances,String(id)) && Number.isSafeInteger(cents)){
                    balances[String(id)]=cents;
                    validateCash(false);
                }
            };
            $(document).on('input.cdrCash change.cdrCash','#numberInput,#voucher_counter_account',()=>validateCash());
            validateCash(false);
            setTimeout(()=>validateCash(false),150);
            @endif
        });
        @endif

        @if(in_array($displaySeries ?? '', ['CR','DR','BOR','BOP'], true))
        (function(){
            const $method=$('#voucherForm #payment_type'),$amount=$('#voucherForm #numberInput');
            if(!$method.length||!$amount.length)return;
            let previous=String($method.val()||'');
            function updateAmountAvailability(changed){
                const current=String($method.val()||'');
                if(changed && current!==previous){
                    $amount.val('').trigger('input');
                    $('#voucher_amount_words').val('');
                }
                previous=current;
                $amount.prop('disabled',!current).attr('aria-disabled',current?'false':'true');
            }
            $method.on('change.bmAmountGate',function(){updateAmountAvailability(true);});
            window.bmRefreshVoucherAmountGate=function(){updateAmountAvailability(false);};
            updateAmountAvailability(false);
        })();
        @endif

        @if(in_array($displaySeries ?? '', ['CR','DR','CCR','CDR','BOR','BOP'], true))
        // Edit shows the persisted method. A user-initiated method change resets
        // display-only text and amount; server still enforces immutable bank method.
        $(document).on('change.bmEditAmountGate','#edit_payment_type',function(){
            const current=String($(this).val()||'');
            const previous=String($(this).data('bm-previous-method')||'');
            if(previous && current!==previous && $('#modal-edit').hasClass('show')){
                $('#edit_amount').val('').trigger('input');
                $('#edit_amount_words').val('');
            }
            $(this).data('bm-previous-method',current);
        });
        @endif

        function formatAmount(input) {
            @if(($displaySeries ?? '') === 'CDR')
            if(input.id==='numberInput'){
                // Preserve paisa in CDR rather than treating the decimal as thousands.
                const raw=input.value.replace(/[^0-9.]/g,'');
                const dot=raw.indexOf('.');
                const whole=(dot<0?raw:raw.slice(0,dot)).replace(/^0+(?=\d)/,'');
                const decimal=dot<0?'':'.'+raw.slice(dot+1).replace(/\./g,'').slice(0,2);
                input.value=(whole|| (decimal?'0':'')).replace(/\B(?=(\d{3})+(?!\d))/g,',')+decimal;
                return;
            }
            @endif
            let value = input.value.replace(/[^0-9]/g, '').replace(/^0+/, '');

            value = value.replace(/\B(?=(\d{3})+(?!\d))/g, ',');

            input.value = value;
        }

        // Voucher Tab Management: in-memory only (browser local storage temporarily disabled).
        // Voucher Tabs with reliable saving on tab switch + new tab, including Tom Select options
        (async function($) {
            const FORM_ID = '#voucherForm';
            const TS_SEL = '.js-tomselect';
            const VOUCHER_TYPE = @json($voucherType);
            const DISPLAY_PREFIX = @json($displayVoucherPrefix ?? $voucherType);
            const INITIAL_DISPLAY_VOUCHER_NUMBER = @json($latestDisplayVoucherNumber ?? null);
            const INITIAL_VOUCHER_NUMBER = @json((int) ($latest_voucher_number ?? 1));
            const VOUCHER_STORAGE_KEY = `bluemarketing_voucher_tabs_${VOUCHER_TYPE}_${window.location.pathname}_v3`;

            function buildVoucherDisplay(number) {
                return `${VOUCHER_TYPE}-${number}`;
            }

            function setVoucherNumber(number, displayNumber = null) {
                const safeNumber = Math.max(1, parseInt(number, 10) || 1);
                const canonical = buildVoucherDisplay(safeNumber);
                $('#voucher_number').val(canonical);
                $('input[name="voucher"]').val(canonical);
                $('#display_voucher_number').val(displayNumber || (DISPLAY_PREFIX+'-'+safeNumber));
            }
            function refreshDisplayPreview() {
                $.post("{{ route('check_new_voucher_number') }}",{
                    type:VOUCHER_TYPE,_token:"{{ csrf_token() }}"
                }).done(function(data){
                    if(data.latest_voucher_number){
                        setVoucherNumber(data.latest_voucher_number,data.display_voucher_number);
                    }
                });
            }

            function parseVoucherNumber(value) {
                if (typeof value !== 'string') return null;
                if (value.includes('{') || value.includes('}') || value.includes('&quot;')) return null;
                const match = value.match(/^(CR|DR|CP|CCR|CDR|BOR|BOP)-(\d+)$/);
                if (!match || match[1] !== VOUCHER_TYPE) return null;
                return parseInt(match[2], 10);
            }

            // ---------- TomSelect init ----------
            function initTomSelects() {
                if (typeof window.TomSelect === 'undefined') {
                    console.warn('TomSelect not found. Skipping initTomSelects().');
                    return;
                }
                $(TS_SEL).each(function() {
                    const selectEl = this;
                    if (this.tomselect) {
                        try {
                            this.tomselect.destroy();
                        } catch (e) {}
                    }
                    const ts = new TomSelect(this, {
                        persist: false,
                        create: false,
                        maxItems: 1,
                        allowEmptyOption: true,
                        onChange: function () {
                            $(selectEl).trigger('change');
                        }
                    });
                    const current = $(this).val();
                    if (current != null && current !== '') {
                        try {
                            ts.setValue(String(current), true);
                        } catch (e) {}
                    }
                });
            }

            // ---------- store & pointers ----------
            let store = {
                tabs: {
                    1: {
                        formData: {},
                        selects: {}
                    }
                },
                currentTab: 1,
                nextTabNumber: 2
            };
            let currentTab = 1;
            let nextTabNumber = 2;

            // ---------- utils ----------
            // Keep existing tab switching inside this open modal, but do not
            // read/write/remove stored drafts or restore stale source allocations.
            const persist = () => {};
            const hydrate = () => {};

            const ensureTab = (n) => {
                if (!store.tabs[n]) store.tabs[n] = {
                    formData: {},
                    selects: {}
                };
            };

            function throttle(fn, wait) {
                let t, last = 0,
                    pending = null;
                return function() {
                    const now = Date.now();
                    const args = arguments,
                        ctx = this;
                    const run = () => {
                        last = now;
                        t = null;
                        fn.apply(ctx, args);
                    };
                    if (now - last >= wait) {
                        if (t) {
                            clearTimeout(t);
                            t = null;
                        }
                        run();
                    } else {
                        pending = () => run();
                        if (!t) t = setTimeout(() => {
                            pending && pending();
                            pending = null;
                        }, wait - (now - last));
                    }
                };
            }

            // ---------- snapshot (TomSelect-aware) ----------
            function saveFormForTab(tabNo, $form) {
                ensureTab(tabNo);
                const formData = {};
                const selects = {};

                // inputs + textarea
                $form.find('input, textarea').each(function() {
                    const name = $(this).attr('name');
                    if (!name) return;
                    formData[name] = $(this).val();
                });

                // selects
                $form.find('select').each(function() {
                    const $el = $(this);
                    const name = $el.attr('name');
                    if (!name) return;

                    let options = [];
                    let selected = '';

                    if ($el[0] && $el[0].tomselect) {
                        const ts = $el[0].tomselect;
                        selected = (ts.getValue && ts.getValue()) || '';
                        // Pull options from TomSelect cache
                        options = Object.values(ts.options || {}).map(o => ({
                            value: String(o.value ?? ''),
                            text: String(o.text ?? ''),
                            disabled: !!o.disabled
                        }));
                        // If TomSelect has no cache (edge case), fallback to DOM
                        if (!options.length) {
                            $el.find('option').each(function() {
                                options.push({
                                    value: $(this).attr('value') ?? '',
                                    text: $(this).text(),
                                    disabled: !!$(this).prop('disabled')
                                });
                            });
                        }
                    } else {
                        selected = $el.val() ?? '';
                        $el.find('option').each(function() {
                            options.push({
                                value: $(this).attr('value') ?? '',
                                text: $(this).text(),
                                disabled: !!$(this).prop('disabled')
                            });
                        });
                    }

                    selects[name] = {
                        options,
                        selected: selected === null ? '' : String(selected)
                    };
                    formData[name] = selected;
                });

                store.tabs[tabNo].formData = formData;
                store.tabs[tabNo].selects = selects;
                store.currentTab = currentTab;
            }

            function withTomSelect($el, fn) {
                if ($el[0] && $el[0].tomselect) {
                    fn($el[0].tomselect);
                }
            }

            // ---------- restore ----------
            function restoreSelect($el, snap) {
                if (!$el.length || !snap) return;
                const selected = snap.selected ?? '';
                const snapOpts = snap.options || [];

                if ($el[0] && $el[0].tomselect) {
                    const ts = $el[0].tomselect;

                    // If snapshot has options, rebuild; otherwise keep existing options
                    if (snapOpts.length) {
                        ts.clear(true);
                        ts.clearOptions();
                        snapOpts.forEach(o => ts.addOption({
                            value: String(o.value ?? ''),
                            text: String(o.text ?? '')
                        }));
                        ts.refreshOptions(false);
                    } else {
                        // Attempt to populate from DOM if TomSelect has no options
                        if (!Object.keys(ts.options || {}).length) {
                            const domOpts = [];
                            $el.find('option').each(function() {
                                domOpts.push({
                                    value: $(this).attr('value') ?? '',
                                    text: $(this).text()
                                });
                            });
                            if (domOpts.length) {
                                domOpts.forEach(o => ts.addOption({
                                    value: String(o.value ?? ''),
                                    text: String(o.text ?? '')
                                }));
                                ts.refreshOptions(false);
                            }
                        }
                    }

                    if (selected !== '') {
                        try {
                            ts.setValue(String(selected), true);
                        } catch (e) {}
                    } else {
                        ts.clear(true);
                    }
                } else {
                    // Native select path
                    if (snapOpts.length) {
                        $el.empty();
                        snapOpts.forEach(o => $el.append(
                            $('<option/>').attr('value', o.value ?? '').prop('disabled', !!o.disabled).text(
                                o.text ?? '')
                        ));
                    }
                    if (selected !== '') $el.val(String(selected));
                }
            }

            function resetFormUI($form) {
                $form[0].reset();
                $form.find('select').each(function() {
                    const $el = $(this);
                    if ($el[0].tomselect) {
                        $el[0].tomselect.clear(true);
                    }
                });
            }

            function cssEscape(s) {
                return String(s).replace(/"/g, '\\"');
            }

            function loadFormForTab(tabNo) {
                ensureTab(tabNo);
                const {
                    formData = {}, selects = {}
                } = store.tabs[tabNo];
                const $form = $(FORM_ID);

                // Reset once, then restore
                resetFormUI($form);

                // restore selects first
                Object.keys(selects).forEach(name => {
                    restoreSelect($form.find(`[name="${cssEscape(name)}"]`), selects[name]);
                });

                // restore other fields
                Object.keys(formData).forEach(name => {
                    const $el = $form.find(`[name="${cssEscape(name)}"]`);
                    if (!$el.length) return;

                    if ($el.is('select') && $el[0].tomselect) {
                        withTomSelect($el, ts => {
                            const value = formData[name];
                            const isPaymentType = $el.attr('id') ===
                                'payment_type'; // 👈 detect payment_type select

                            if (value !== undefined && value !== null && value !== '') {
                                try {
                                    ts.setValue(String(value), true);
                                } catch (e) {}

                                // 👇 special handling for payment_type field
                                if (isPaymentType) {
                                    if (String(value) !== '1') {
                                        $('.bank_group').css('display', 'block');
                                    } else {
                                        $('.bank_group').css('display', 'none');
                                    }
                                }
                            } else {
                                ts.clear(true);

                                // 👇 also handle payment_type when no value
                                if (isPaymentType) {
                                    $('.bank_group').css('display', 'none');
                                }
                            }
                        });
                    } else if ($el.hasClass('voucher-date') || $el.hasClass('passing_date')) {
                        let val = formData[name] ?? '';
                        if (val) {
                            const d = new Date(val);
                            if (!isNaN(d)) val = d.toISOString().split('T')[0];
                        }
                        flatpickr($el.get(0), {
                            enableTime: false,
                            dateFormat: "Y-m-d",
                            altInput: true,
                            altFormat: "F j, Y",
                            defaultDate: val,
                            onChange: function(selectedDates, dateStr) {
                                const hidden = $('#hiddenDate')[0];
                                if (hidden) hidden.value = dateStr;
                            }
                        });
                    } else {
                        $el.val(formData[name] ?? '');
                    }
                });

                const parsedVoucherNumber = parseVoucherNumber($('#voucher_number').val());
                if (parsedVoucherNumber !== null) {
                    setVoucherNumber(parsedVoucherNumber);
                }

                const currentAccount = $('#accounts_id')[0]?.tomselect?.getValue();
                const currentSubAccount = $('#subaccounts_id')[0]?.tomselect?.getValue();
                if (currentAccount && !optionExists('accounts_id', currentAccount)) {
                    $('#accounts_id')[0]?.tomselect?.clear(true);
                    $('#subaccounts_id')[0]?.tomselect?.clear(true);
                    $('#subaccounts_id')[0]?.tomselect?.clearOptions();
                    clearPartyInfo();
                }
                if (currentSubAccount && !optionExists('subaccounts_id', currentSubAccount)) {
                    $('#subaccounts_id')[0]?.tomselect?.clear(true);
                    clearPartyInfo();
                }
            }

            function rebuildTabsUI() {
                const $wrap = $('#voucher-tabs').empty();
                const nums = Object.keys(store.tabs).map(n => parseInt(n, 10)).sort((a, b) => a - b);
                nums.forEach(n => {
                    const isActive = (n === store.currentTab);
                    $wrap.append(`
                                <div class="voucher-tab-wrapper position-relative">
                                  <button class="btn {{ $theme['secondary'] }} btn-sm voucher-tab ${isActive ? 'active' : ''}" data-tab="${n}">Voucher#${n}</button>
                                  ${n === 1 ? '' : `<button class="voucher-tab-remove" data-tab="${n}" title="Remove Tab"><i class="fas fa-times"></i></button>`}
                                </div>
                              `);
                });
                currentTab = store.currentTab || 1;
                nextTabNumber = store.nextTabNumber || (nums.length ? Math.max(...nums) + 1 : 2);
            }

            // ---------- Reindex tabs 1..N ----------
            function reindexTabs() {
                const nums = Object.keys(store.tabs).map(n => parseInt(n, 10)).sort((a, b) => a - b);
                const newTabs = {};
                let i = 1;
                nums.forEach(oldNum => {
                    newTabs[i++] = store.tabs[oldNum];
                });
                store.tabs = newTabs;

                const count = Object.keys(newTabs).length;
                store.currentTab = Math.min(store.currentTab, count) || 1;
                store.nextTabNumber = count + 1;

                currentTab = store.currentTab;
                nextTabNumber = store.nextTabNumber;

                persist();
                rebuildTabsUI();
            }

            // ---------- loaders ----------
            function showFormCardLoader() {
                $('#form-card-loader').show();
            }

            function hideFormCardLoader() {
                $('#form-card-loader').hide();
            }

            function switchToTab(tabNo, opts = {}) {
                const {
                    ensureSaved = false
                } = opts;
                const $form = $(FORM_ID);

                if (ensureSaved) {
                    const prevTab = currentTab;
                    saveFormForTab(prevTab, $form);
                    persist();
                }

                currentTab = tabNo;
                store.currentTab = tabNo;

                $('.voucher-tab').removeClass('active');
                $(`.voucher-tab[data-tab="${tabNo}"]`).addClass('active');

                loadFormForTab(tabNo);
                @if(in_array($displaySeries ?? '', ['CR','DR','CCR','CDR','BOR','BOP'],true))
                defaultCreateCounterAccount();
                @endif
                if(typeof window.bmRefreshVoucherAmountGate==='function')window.bmRefreshVoucherAmountGate();
                if(typeof window.bmCdrCashValid==='function')window.bmCdrCashValid(false);
                persist();
            }

            // ---------- BOOT ORDER (fixed) ----------
            hydrate();
            initTomSelects(); // 1) have TomSelect instances ready
            rebuildTabsUI(); // 2) render the tab buttons
            loadFormForTab(currentTab); // 3) restore snapshot into widgets (no extra reset)
            @if(in_array($displaySeries ?? '', ['CR','DR','CCR','CDR','BOR','BOP'],true))
            defaultCreateCounterAccount();
            @endif
            if(typeof window.bmRefreshVoucherAmountGate==='function')window.bmRefreshVoucherAmountGate();
                if(typeof window.bmCdrCashValid==='function')window.bmCdrCashValid(false);
            const restoredVoucherNumber = parseVoucherNumber($('#voucher_number').val());
            if (restoredVoucherNumber === null) {
                setVoucherNumber(INITIAL_VOUCHER_NUMBER,INITIAL_DISPLAY_VOUCHER_NUMBER);
            } else {
                setVoucherNumber(restoredVoucherNumber,INITIAL_DISPLAY_VOUCHER_NUMBER);
            }
            if (typeof window.syncPendingPanelFromPaymentType === 'function') {
                setTimeout(window.syncPendingPanelFromPaymentType, 0);
            }
            persist();

            // Snapshot once if empty (first run) so reload has data
            (function primeSnapshotIfEmpty() {
                const tab = store.tabs[currentTab] || {};
                const empty = !tab.selects || Object.keys(tab.selects).length === 0;
                if (empty) {
                    saveFormForTab(currentTab, $(FORM_ID));
                    persist();
                }
            })();

            // ---------- Add voucher tab ----------
            $('#add-new-voucher-btn').off('click').on('click', function(e) {
                e.preventDefault();
                showFormCardLoader();

                const voucher_val = $("#voucher_number").val();
                const voucher_num = (parseVoucherNumber(voucher_val) ?? INITIAL_VOUCHER_NUMBER) + 1;

                const data = {
                    type: VOUCHER_TYPE,
                    number: voucher_num,
                    _token: '{{ csrf_token() }}'
                };

                callAjax(
                    "{{ route('check_new_voucher_number') }}",
                    '{{ csrf_token() }}',
                    'POST',
                    data,
                    function(data) {
                        const nextVoucherNumber = data.latest_voucher_number;
                        hideFormCardLoader();

                        const $form = $(FORM_ID);
                        const prevTab = currentTab;
                        saveFormForTab(prevTab, $form);
                        persist();

                        const newNo = store.nextTabNumber || (Object.keys(store.tabs).length + 1);
                        store.tabs[newNo] = {
                            formData: {},
                            selects: {}
                        };
                        store.currentTab = newNo;
                        store.nextTabNumber = newNo + 1;
                        currentTab = newNo;
                        nextTabNumber = store.nextTabNumber;
                        persist();

                        $('#submit-button').attr('tab-number', newNo);
                        resetFormUI($form);

                        rebuildTabsUI();
                        switchToTab(newNo, {
                            ensureSaved: false
                        });

                        setVoucherNumber(nextVoucherNumber,data.display_voucher_number);
                        $("#voucher_number").trigger('input').trigger('change');

                        flatpickr('.date', {
                            enableTime: false,
                            dateFormat: "Y-m-d",
                            altInput: true,
                            altFormat: "F j, Y",
                            defaultDate: "{{ session('last_submit_date', now()) }}",
                            onChange: function(selectedDates, dateStr) {
                                const hidden = $('#hiddenDate')[0];
                                if (hidden) hidden.value = dateStr;
                            }
                        });
                    },
                    true
                );
            });

            // ---------- Tab click ----------
            $(document).on('click', '.voucher-tab', function() {
                const to = parseInt($(this).data('tab'), 10);
                $('#submit-button').attr('tab-number', to);
                if (to === currentTab) return;

                showFormCardLoader();
                switchToTab(to, {
                    ensureSaved: true
                });
                hideFormCardLoader();
            });

            // ---------- Remove tab ----------
            $(document).on('click', '.voucher-tab-remove', function(e) {
                e.stopPropagation();
                const tabNo = parseInt($(this).data('tab'), 10);
                removeTab(tabNo);
            });

            function removeTab(tabNo) {
                showFormCardLoader();

                delete store.tabs[tabNo];

                const remaining = Object.keys(store.tabs).map(n => parseInt(n, 10)).sort((a, b) => a - b);
                if (!remaining.length) {
                    store.tabs = {
                        1: {
                            formData: {},
                            selects: {}
                        }
                    };
                }
                if (!store.tabs[currentTab]) {
                    store.currentTab = remaining[0] || 1;
                    currentTab = store.currentTab;
                }

                reindexTabs();
                switchToTab(store.currentTab, {
                    ensureSaved: false
                });

                const tabCount = Object.keys(store.tabs).length;
                if (tabCount === 1) {
                    callAjax(
                        "{{ route('check_new_voucher_number') }}",
                        '{{ csrf_token() }}',
                        'POST', {
                            type: VOUCHER_TYPE,
                            number: 1,
                            _token: '{{ csrf_token() }}'
                        },
                        function(data) {
                            const nextVoucherNumber = data.latest_voucher_number;
                            setVoucherNumber(nextVoucherNumber,data.display_voucher_number);
                            $("#voucher_number").trigger('change');
                            hideFormCardLoader();
                        },
                        true,
                        function() {
                            hideFormCardLoader();
                        }
                    );
                } else {
                    hideFormCardLoader();
                }
            }
            $(document).on('click', '#clear-vouchers', function(e) {
                e.preventDefault();

                Swal.fire({
                    title: 'Are you sure?',
                    text: "This will clear all vouchers except the first one.",
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#d33',
                    cancelButtonColor: '#3085d6',
                    confirmButtonText: 'Yes, clear all!'
                }).then((result) => {
                    if (result.isConfirmed) {
                        try {
                            // 🔹 1. Remove all voucher tabs except the first one
                            $('.voucher-tab-wrapper').not(':first').remove();

                            // 🔹 2. Clear the first voucher's form
                            const $form = $('#voucherForm');
                            $form.trigger('reset');

                            // If you use TomSelect or flatpickr, reset them too
                            $form.find('select').each(function() {
                                if (this.tomselect) this.tomselect.clear(true);
                            });

                            // Reset date fields (flatpickr)
                            if (typeof flatpickr !== 'undefined') {
                                $form.find('.date').each(function() {
                                    const picker = this._flatpickr;
                                    if (picker) picker.clear();
                                });
                            }
                            flatpickr('.date', {
                                enableTime: false,
                                dateFormat: "Y-m-d",
                                altInput: true,
                                altFormat: "F j, Y",
                                defaultDate: "{{ session('last_submit_date', now()) }}",
                                onChange: function(selectedDates, dateStr) {
                                    const hidden = $('#hiddenDate')[0];
                                    if (hidden) hidden.value = dateStr;
                                }
                            });

                            // 🔹 3. Clear all stored voucher data from localStorage
                            // localStorage.removeItem('store'); // or whatever your LS_KEY is
                            // localStorage.removeItem('tabs');
                            // localStorage.removeItem('nextTabNumber');
                            // localStorage.removeItem('currentTab');
                            // Browser local-storage vouchers disabled; nothing persisted to remove.
                            // Or to wipe all (careful, only if safe):
                            // localStorage.clear();

                            // 🔹 4. Reset your in-memory store object if you use one
                            if (typeof store !== 'undefined') {
                                store.tabs = {
                                    1: {
                                        formData: {},
                                        selects: {}
                                    }
                                };
                                store.nextTabNumber = 2;
                            }

                            setVoucherNumber(INITIAL_VOUCHER_NUMBER,INITIAL_DISPLAY_VOUCHER_NUMBER);
                            refreshDisplayPreview();
                            @if(($displaySeries ?? '') === 'CDR')
                            defaultCreateCounterAccount();
                            if(typeof window.bmCdrCashValid==='function')window.bmCdrCashValid(false);
                            @endif

                            // ✅ Success message
                            Swal.fire({
                                icon: 'success',
                                title: 'Cleared!',
                                text: `All ${VOUCHER_TYPE} vouchers cleared except the first one.`,
                            });

                            // If you have a function to persist the store
                            if (typeof persist === 'function') persist();

                            // Optional: switch back to first tab
                            $('.voucher-tab').removeClass('active');
                            $('.voucher-tab[data-tab="1"]').addClass('active');
                            $('.bank_group').css('display', 'none');
                            return
                            if (typeof switchToTab === 'function') switchToTab(1);
                        } catch (err) {
                            console.error('Error clearing vouchers:', err);
                            Swal.fire({
                                icon: 'error',
                                title: 'Error',
                                text: 'Something went wrong while clearing vouchers.'
                            });
                        }
                    }
                });
            });

            // ---------- Autosave ----------
            const autoSave = throttle(function() {
                const $form = $(FORM_ID);
                saveFormForTab(currentTab, $form);
                persist();
            }, 250);

            function bindAutoSaveEvents() {
                $(document)
                    .off('input.voucherAutosave change.voucherAutosave blur.voucherAutosave')
                    .on('input.voucherAutosave change.voucherAutosave blur.voucherAutosave',
                        `${FORM_ID} input, ${FORM_ID} textarea, ${FORM_ID} select`, autoSave);

                $(document).off('change.voucherTS').on('change.voucherTS', TS_SEL, autoSave);
            }
            bindAutoSaveEvents();


            // Submit/save handler
            let voucherSaveInFlight=false;
            $('#voucherForm').on('blue:confirmed-voucher-save', function(e,action,unlock) {
                if(voucherSaveInFlight){unlock();return;}
                function failValidation(message,title){$.blueUiFeedback.notify('warning',message,title);unlock();}

                const tabNumber = parseInt($('#submit-button').attr('tab-number'), 10) || currentTab;
                const $form = $('#voucherForm');
                const paymentType = String($('#payment_type').val() || '');
                const isCashOutBankFlow = ['CP','DR'].includes(VOUCHER_TYPE)
                    && !$('#passed_source_id').val() && (paymentType === '2' || paymentType === '3');
                if (isCashOutBankFlow) {
                    const selectedPendingId = String($('#selected_pending_payment_id').val() || '').trim();
                    const pendingStatus = String($('#pending_status').val() || '').trim();
                    const passingDate = String($('#passing_date').val() || '').trim();
                    const detail = String($('#detail').val() || '').trim();
                    const selectedPendingRow = (window.pendingRowsCache || []).find((row) => String(row.id) === selectedPendingId);
                    const submittedAmount = window.normalizePendingMoneyValue($('#numberInput').val());
                    const pendingAmount = selectedPendingRow ? window.normalizePendingMoneyValue(selectedPendingRow.amount) : null;

                    if (!selectedPendingId) {
                        failValidation('Please select a pending Online/Check voucher before saving.','Pending voucher required');
                        return;
                    }
                    if (!pendingStatus) {
                        failValidation('Please select a pending status before saving.','Status required');
                        return;
                    }
                    if (!passingDate) {
                        failValidation('Please select passing date before saving.','Passing date required');
                        return;
                    }
                    if (!detail) {
                        failValidation('Please enter details before saving.','Details required');
                        return;
                    }
                    if (!selectedPendingRow || !submittedAmount || !pendingAmount || submittedAmount !== pendingAmount) {
                        failValidation(window.pendingAmountMismatchMessage || 'Amount must match the selected pending voucher.','Amount mismatch');
                        return;
                    }
                }
                const allocationError=$form.data('validateDealerAllocation')?.();
                if(allocationError){failValidation(allocationError,'Validation error');return;}
                voucherSaveInFlight=true;
                const formData = new FormData($form[0]);
                formData.append('_token', $('meta[name="csrf-token"]').attr('content'));
                $.ajaxSetup({
                    headers: {
                        'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                    }
                });
                const request=$.ajax({
                    url: action,
                    type: $form.attr('method') || 'POST',
                    data: formData,
                    dataType: "JSON",
                    processData: false, // required for FormData
                    contentType: false, // required for FormData
                    beforeSend: function() {
                        $('#submit-button,#save-draft-button').prop('disabled', true);
                    },
                    success: function(response) {
                        console.log(response, tabNumber);

                        if (response?.flow_type === 'pending_payment_status_updated') {
                            if (typeof window.resetPendingPaymentsUiAfterProcess === 'function') {
                                window.resetPendingPaymentsUiAfterProcess(response);
                            }
                        }

                        if(typeof window.bmCdrRefreshAvailable==='function'){
                            window.bmCdrRefreshAvailable(response?.cash_account_id,response?.cash_available_cents);
                        }
                        // Remove the saved tab and keep indices contiguous
                        removeTab(tabNumber);
                        // reindexTabs();

                        // Refresh table
                        if (typeof renderDataTable === 'function') {
                            renderDataTable();
                        }

                        // Notify + reset form
                        $.blueUiFeedback.notify('success',response?.message || 'Voucher saved successfully.','Saved!');
                        @if($embeddedVoucher ?? false)
                            if (window.parent && window.parent !== window) {
                                window.parent.postMessage({ type: 'daily-voucher-saved', keepOpen: VOUCHER_TYPE === 'CDR' }, window.location.origin);
                            }
                        @endif
                        // $form.trigger('reset');

                        // Optional: clear TomSelect selections visually
                        // $form.find('select').each(function() {
                        //     if (this.tomselect) this.tomselect.clear(true);
                        // });
                    },
                    error: function(xhr) {
                        const result=xhr.responseJSON||{};
                        const msg=result.message||'Voucher could not be saved. Check the fields and retry.';
                        if(typeof window.bmCdrRefreshAvailable==='function'){
                            window.bmCdrRefreshAvailable(result.cash_account_id,result.cash_available_cents);
                        }
                        $.blueUiFeedback.failure($form,xhr,msg);
                    }
                });
                // Attach independently of error decoration and modal callbacks:
                // always recover Retry/Save, even on HTTP 409/422/500.
                request.always(function(){
                    voucherSaveInFlight=false;
                    unlock();
                });
            });
            $(document).ready(function() {
                $('.select2').select2({
                    placeholder: 'Select options',
                    allowClear: true,
                    width: '100'
                });
            });


            $(document).ready(function() {
                $('#toggleFilters').on('click', function() {
                    $('#filtersSection').toggle();
                });
                const headAccounts = $('#filter_head_account').val() || [];
                const subAccounts = $('#filter_subhead_account').val() || [];

                $('#applyFilters').on('click', function() {
                    isInitialLoad = false; // Enable filters
                    const head = $('#filter_head_account').val() || [];
                    const sub = $('#filter_subhead_account').val() || [];

                    const headRegex = head.length ? head.join('|') : '';
                    const subRegex = sub.length ? sub.join('|') : '';

                    const table = $('#vouchersTable').DataTable();

                    table.column(3).search(headRegex, true, false); // Head Account column
                    table.column(4).search(subRegex, true, false); // Subhead column
                    table.draw();
                    renderDataTable();
                });

                $('#resetFilters').on('click', function() {
                    $('.select2').val(null).trigger('change');
                    $('#filter_voucher_number, #filter_amount, #filter_amount_min, #filter_amount_max, #filter_date_from, #filter_date_to')
                        .val('');


                    const table = $('#vouchersTable').DataTable();
                    table.search('').columns().search('').draw()
                    isInitialLoad = true; // Reset to show all data again
                    renderDataTable();
                });

                // 🔹 First load → show all data (no filters)
                renderDataTable();
            });

            // Function to render the DataTable with or without filters
            let isInitialLoad = true;

            function renderDataTable() {
                const $tbl = $('#vouchersTable');
                const src = $tbl.data('source');

                if ($.fn.DataTable.isDataTable('#vouchersTable')) {
                    $tbl.DataTable().clear().destroy();
                }

                $tbl.DataTable({
                    processing: true,
                    serverSide: true,
                    paging: true,
                    pageLength: 10,
                    searching: true,
                    order: [
                        [1, 'desc']
                    ],
                    ajax: {
                        url: src,
                        type: 'GET',
                        data: function(d) {
                            if (!isInitialLoad) {
                                d.date_from = $('#filter_date_from').val();
                                d.date_to = $('#filter_date_to').val();
                                d.head_account = $('#filter_head_account').val();
                                d.subhead_account = $('#filter_subhead_account').val();
                                d.voucher_number = $('#filter_voucher_number').val();

                                const minAmt = $('#filter_amount_min').val();
                                const maxAmt = $('#filter_amount_max').val();

                                let legacyAmount = '';
                                if (minAmt && maxAmt && String(minAmt) === String(maxAmt)) {
                                    legacyAmount = minAmt;
                                }
                                $('#filter_amount').val(legacyAmount);

                                d.amount_min = minAmt;
                                d.amount_max = maxAmt;
                                d.amount = legacyAmount;
                            }
                        },
                        dataSrc: 'data'
                    },
                    columns: [{
                            data: 'id',
                            render: (_, __, ___, meta) => meta.row + meta.settings._iDisplayStart + 1
                        },
                        {
                            data: 'date'
                        },
                        {
                            data: 'voucher_number'
                        },
                        {
                            data: 'head'
                        },
                        {
                            data: 'subhead'
                        },
                        {
                            data: 'detail'
                        },
                        {
                            data: 'amount',
                            render: d => Number(d).toLocaleString()
                        },
                        @if(collect(['edit','delete','print'])->contains(fn($action)=>auth()->user()?->can('finance '.\App\Support\Finance\FinanceActionPermission::moduleForSeries((string)($displaySeries ?: ($type ?? 'CR'))).' '.$action)))
                            {
                                data: null,
                                orderable: false,
                                render: function(row) {
                                    if (row.scope === 'typed_v2_postings_only') {
                                        @if(auth()->user()?->can('finance '.\App\Support\Finance\FinanceActionPermission::moduleForSeries((string)($displaySeries ?: ($type ?? 'CR'))).' print'))
                                        return row.print_url ? `<a href="${row.print_url}" target="_blank" class="btn btn-sm btn-info">Print</a>` : '';
                                        @else
                                        return '';
                                        @endif
                                    }

                                    // Create dynamic print URL
                                    let printUrl = "{{ $fixedPaymentType !== null ? route('finance.voucher.print.method', ['id' => '__VOUCHER_ID__', 'method' => $fixedPaymentType === 1 ? 'cash' : ($fixedPaymentType === 2 ? 'online' : 'cheque')]) : route('finance.voucher.print', '__VOUCHER_ID__') }}";
                                    printUrl = printUrl.replace('__VOUCHER_ID__', row.id);

                                    let buttons = `<div class="btn-group">`;

                                    @if(auth()->user()?->can('finance '.\App\Support\Finance\FinanceActionPermission::moduleForSeries((string)($displaySeries ?: ($type ?? 'CR'))).' edit'))
                                        if (row.editable) buttons +=
                                            `
                                                                                                                            <button class="btn btn-sm btn-primary btn-edit" data-id="${row.id}" data-voucher-type="${row.type}" data-voucher-number="${row.voucher_number_raw}">
                                                                                                                                <i class="fas fa-pencil-alt"></i>
                                                                                                                            </button>
                                                                                                                        `;
                                    @endif

                                    @if(auth()->user()?->can('finance '.\App\Support\Finance\FinanceActionPermission::moduleForSeries((string)($displaySeries ?: ($type ?? 'CR'))).' delete'))
                                        buttons +=
                                            `
                                                                                                                            <button type="button" class="btn btn-sm btn-danger btn-delete" data-id="${row.id}" title="Deactivate voucher (no hard delete)" aria-label="Deactivate voucher">
                                                                                                                                <i class="fas fa-trash" aria-hidden="true"></i>
                                                                                                                            </button>
                                                                                                                        `;
                                    @endif

                                    @if(auth()->user()?->can('finance '.\App\Support\Finance\FinanceActionPermission::moduleForSeries((string)($displaySeries ?: ($type ?? 'CR'))).' print'))
                                        buttons +=
                                            `
                                                                                                                            <a href="${printUrl}" target="_blank" class="btn btn-sm btn-info btn-print">
                                                                                                                                <i class="fas fa-print"></i>
                                                                                                                            </a>
                                                                                                                        `;
                                    @endif

                                    buttons += `</div>`;

                                    return buttons;
                                }
                            },
                        @endif


                    ]
                });
            }

            // ---------- AJAX helper ----------
            function callAjax(route, csrf, method, data, callback, isFile = false, onError = null) {
                $.ajaxSetup({
                    headers: {
                        "X-CSRF-TOKEN": csrf
                    }
                });
                $.ajax({
                    url: route,
                    method: method,
                    data: data,
                    success: function(response) {
                        callback(response);
                    },
                    error: function(xhr) {
                        console.error('❌ AJAX Error:', xhr.responseText);
                        if (typeof onError === 'function') onError(xhr);
                    }
                });
            }
        })(jQuery);
    </script>
@endsection

@section('modal')
    <style>
      /* Same compact three-column field hierarchy as the modern Add voucher
         form; scoped to the existing legacy Edit modal only. */
      #modal-edit .modal-dialog{max-width:1180px;width:calc(100% - 32px);margin:18px auto}
      #modal-edit .modal-header{padding:12px 18px}
      #modal-edit .modal-body{padding:16px 18px;max-height:calc(100vh - 195px);overflow:auto}
      #edit-voucher-form{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px 14px}
      #edit-voucher-form>.row,#edit-voucher-form>.row>.col-sm-12,
      #edit-voucher-form>.row>.col-sm-12>.row,
      #edit-voucher-form>.customer-detail{display:contents}
      #edit-voucher-form [class*="col-sm-"]{max-width:none;width:auto;flex:none;min-width:0;margin:0!important}
      #edit-voucher-form .input-group{display:block;width:100%;min-width:0}
      #edit-voucher-form label{display:block;font-size:13px;font-weight:600;margin-bottom:5px}
      #edit-voucher-form .form-control,#edit-voucher-form .ts-wrapper,
      #edit-voucher-form .ts-control{width:100%;max-width:100%;min-height:35px}
      #edit-voucher-form .counter-edit-field,
      #edit-voucher-form .bank-counter-edit-field{order:7;min-width:0}
      #edit-voucher-form .counter-edit-field .ts-wrapper{border:0!important;padding:0!important;background:transparent!important}
      #edit-voucher-form .counter-edit-field .ts-control{border:1px solid #ced4da;border-radius:6px;min-height:35px}
      #edit-voucher-form [class*="col-sm-"]:has(#edit_voucher_number){order:1}
      #edit-voucher-form [class*="col-sm-"]:has(#edit_date){order:2}
      #edit-voucher-form [class*="col-sm-"]:has(#edit_amount){order:3}
      #edit-voucher-form [class*="col-sm-"]:has(#edit_acct_type){order:4}
      #edit-voucher-form [class*="col-sm-"]:has(#edit_accounts_id){order:5}
      #edit-voucher-form [class*="col-sm-"]:has(#edit_subaccounts_id){order:6}
      #edit-voucher-form [class*="col-sm-"]:has(#edit_payment_type){order:7}
      #edit-voucher-form [class*="col-sm-"]:has(#edit_voucher_type){order:8}
      #edit-voucher-form [class*="col-sm-"]:has(#edit_t_number){order:9}
      #edit-voucher-form [class*="col-sm-"]:has(#edit_bank_id){order:10}
      #edit-voucher-form [class*="col-sm-"]:has(#edit_passing_date){order:11}
      #edit-voucher-form [class*="col-sm-"]:has(#edit_cheque_purpose){order:12}
      #edit-voucher-form [class*="col-sm-"]:has(#edit_passing_status){order:13}
      #edit-voucher-form>.mb-3.col-sm-12{grid-column:1/-1;order:20}
      #edit-voucher-form>.row:has(#edit_detail){display:contents}
      #edit-voucher-form [class*="col-sm-"]:has(#edit_detail){grid-column:1/-1;order:21}
      #edit-voucher-form #edit_detail{height:85px!important}
      #edit-voucher-form .voucher-edit-reason{grid-column:1/-1;order:22}
      #edit-voucher-form .modal-footer{grid-column:1/-1;order:23;margin:0;padding:12px 0 0}
      @if(in_array($displaySeries ?? '', ['CR','DR','BOR','BOP'], true))
      /* Edit follows the Add form's three-field hierarchy. Keep the existing input
         IDs and names so AJAX prefill and update validation continue to work. */
      #edit-voucher-form > .row,
      #edit-voucher-form > .row > .col-sm-12,
      #edit-voucher-form > .row > .col-sm-12 > .row,
      #edit-voucher-form > .customer-detail{display:contents!important}
      #edit-voucher-form > .row > .col-sm-12 > .row > [class*="col-sm-"],
      #edit-voucher-form > .customer-detail > [class*="col-sm-"]{
          width:auto!important;max-width:none!important;min-width:0!important;
          flex:none!important;padding:0!important;margin:0!important;
          grid-column:span 1
      }
      #edit-voucher-form > .row > .col-sm-12 > .row > :has(#edit_voucher_number){order:1}
      #edit-voucher-form > .row > .col-sm-12 > .row > :has(#edit_date){order:2}
      #edit-voucher-form > .counter-edit-field,
      #edit-voucher-form > .bank-counter-edit-field{order:3}
      #edit-voucher-form > .row > .col-sm-12 > .row > :has(#edit_acct_type){order:4}
      #edit-voucher-form > .row > .col-sm-12 > .row > :has(#edit_accounts_id){order:5}
      #edit-voucher-form > .row > .col-sm-12 > .row > :has(#edit_subaccounts_id){order:6}
      #edit-voucher-form > .row > .col-sm-12 > .row > :has(#edit_amount){order:7}
      #edit-voucher-form > .row > .col-sm-12 > .row > .voucher-edit-words-field{order:8}
      #edit-voucher-form > .customer-detail > :has(#edit_payment_type){order:9}
      #edit-voucher-form > .customer-detail > :has(#edit_t_number){order:10}
      #edit-voucher-form > .customer-detail > :has(#edit_bank_id){order:11}
      #edit-voucher-form > .customer-detail > :has(#edit_passing_date){order:12}
      #edit-voucher-form > .customer-detail > #edit-cheque-purpose-group{order:13}
      #edit-voucher-form > .customer-detail > :has(#edit_passing_status){order:14}
      /* Voucher Type is carried in the edit request, but is not another Add-style input. */
      #edit-voucher-form > .customer-detail > :has(#edit_voucher_type){display:none!important}
      /* Hide the actual grid cells, not just the child input group. */
      #edit-voucher-form > .customer-detail > :has(#edit_t_number),
      #edit-voucher-form > .customer-detail > :has(#edit_bank_id),
      #edit-voucher-form > .customer-detail > :has(#edit_passing_date),
      #edit-voucher-form > .customer-detail > :has(#edit_passing_status),
      #edit-voucher-form > .customer-detail > #edit-cheque-purpose-group{display:none}
      #edit-voucher-form > .row:has(#edit_detail) > .col-sm-12 > .input-group{
          grid-column:1/-1;order:20
      }
      #edit-voucher-form .voucher-edit-reason{grid-column:1/-1;order:21}
      #edit-voucher-form .modal-footer{grid-column:1/-1;order:22}
      #edit-voucher-form .voucher-edit-words-field .voucher-words-output{
          font-size:15px;font-weight:600;background:#f1f5f9;color:#20364d;
          opacity:1
      }
      @endif

      /* Edit: same single payment/amount row and full-width words. */
      @if(in_array($displaySeries ?? '', ['CR','DR','CCR','CDR','BOR','BOP'],true))
      #edit-voucher-form > .counter-edit-field,
      #edit-voucher-form > .bank-counter-edit-field{order:3!important}
      @endif
      @if(in_array($displaySeries ?? '', ['CCR','CDR'],true))
      #edit-voucher-form > .row > .col-sm-12 > .row > :has(#edit_amount){order:7!important}
      @endif

      @if(in_array($displaySeries ?? '', ['CR','DR','CCR','CDR','BOR','BOP'],true))
      #edit-voucher-form .voucher-edit-words-field{
          order:10!important;grid-column:1 / -1!important;width:100%!important;max-width:none!important
      }
      #edit-voucher-form .voucher-edit-words-field .voucher-words-output{
          background:#000!important;color:#fff!important;-webkit-text-fill-color:#fff!important;font-size:16px!important;font-weight:750!important
      }
      @if(in_array($displaySeries ?? '', ['CCR','CDR'],true))
      #edit-voucher-form .customer-detail > :has(#edit_payment_type){display:none!important}
      @endif
      @endif
      @if(in_array($displaySeries ?? '', ['CR','DR','BOR','BOP'],true))
      #edit-voucher-form > .customer-detail > :has(#edit_payment_type){order:7!important}
      #edit-voucher-form > .row > .col-sm-12 > .row > :has(#edit_amount){order:8!important}
      #edit-voucher-form .customer-detail > :has(#edit_t_number),
      #edit-voucher-form .customer-detail > :has(#edit_bank_id),
      #edit-voucher-form .customer-detail > :has(#edit_passing_date),
      #edit-voucher-form .customer-detail > #edit-cheque-purpose-group,
      #edit-voucher-form .customer-detail > :has(#edit_passing_status){display:none!important}
      @endif
      @media(max-width:760px){#edit-voucher-form{grid-template-columns:repeat(2,minmax(0,1fr))}}
      @media(max-width:530px){#edit-voucher-form{grid-template-columns:minmax(0,1fr)}}
    </style>
    {{-- Modal Update --}}
    <div class="modal fade" id="modal-edit">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-secondary">
                    <h4 class="modal-title" id="modal-edit-title">Edit Voucher</h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form id="edit-voucher-form" action="{{ route('ledger.update') }}" method="POST"
                        enctype="multipart/form-data">
                        @csrf
                        @method('PUT')
                        <div class="counter-edit-field" style="display:none;">
                            <label class="fbox" id="edit_counter_account_label" for="edit_counter_account">Opposite Posting Account</label>
                            <select class="js-tomselect" id="edit_counter_account" name="counter_account_id" disabled>
                                <option value="">Select opposite account</option>
                                @foreach(($partyaccounts ?? collect()) as $accountOption)
                                    <option value="{{ $accountOption->id }}">
                                        {{ $accountOption->headAccounting?->name ?? '' }} /
                                        {{ $accountOption->subheadAccounting?->name ?? '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="bank-counter-edit-field" style="display:none;">
                            <label class="fbox" id="edit_bank_counter_account_label" for="edit_bank_counter_account">Bank Account</label>
                            <input type="text" id="edit_bank_counter_account" class="form-control" readonly>
                            <small class="text-muted">Linked verified bank source: bank account changes require audited source correction, not ordinary voucher Edit.</small>
                        </div>
                        <div class="row">

                            <div class="col-sm-12">
                                <div class="row">
                                    <div class="col-sm-4">
                                        <div class="input-group">
                                            <label class="fbox">Voucher No</label>
                                            <div class="input-group">
                                                <input type="text" value="1" name="action" hidden />
                                                <input id="edit_voucher_number" type="text" class="form-control"
                                                    name="edit_voucher_number" autocomplete="off" readonly>

                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-sm-8">
                                        <div class="input-group">
                                            <label class="fbox">Date</label>
                                            <div class="input-group">
                                                <input type="text" id="edit_date" name="date"
                                                    class="date_database form-control" data-input>
                                                @error('date')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>

                        <div class="row">
                            <div class="col-sm-12">
                                <div class="row">
                                    <div class="col-sm-6">
                                        <div class="input-group">
                                            <label class="fbox">Account Type</label>
                                            <div class="input-group">
                                                <select class="js-tomselect" placeholder=" " name="acct_type"
                                                    id="edit_acct_type">
                                                    <option value="">Select Account Type</option>
                                                    @foreach ($accountTypes as $accountType)
                                                        <option value="{{ $accountType->id }}">{{ $accountType->name }}</option>
                                                    @endforeach
                                                </select>
                                                @error('projects_id')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-sm-6">
                                        <div class="input-group">
                                            <label class="fbox">Accounts</label>
                                            <div class="input-group">
                                                <select class="js-tomselect" placeholder=" " name="accounts_id"
                                                    id="edit_accounts_id">
                                                    <option value=""></option>
                                                    @foreach ($headaccounts as $v)
                                                        <option value="{{ $v->head_accounting_id }}">
                                                            {{ $v->headAccounting->name ?? '' }}
                                                        </option>
                                                    @endforeach
                                                    {{-- @foreach ($headaccounts as $v)
                                                    <option value="{{ $v->id }}">{{ $v->name }}</option>
                                                    @endforeach --}}
                                                </select>
                                                @error('accounts_id')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>

                                </div>
                            </div>
                            <div class="col-sm-12">
                                <div class="row">
                                    <div class="col-sm-12">
                                        <div class="input-group">
                                            <label class="fbox">Child Account</label>
                                            <div class="input-group">
                                                <select class="js-tomselect" placeholder=" " name="subaccounts_id"
                                                    id="edit_subaccounts_id">
                                                    <option value=""></option>
                                                    @foreach ($partyaccounts as $v)
                                                        @php
                                                            $balance = $v->balance ?? 0;
                                                            $balanceClass =
                                                                $balance < 0 ? 'text-danger' : 'text-success';
                                                        @endphp
                                                        <option value="{{ $v->subhead_accounting_id }}">
                                                            {{ $v->subheadAccounting->name ?? '' }} &
                                                            @if ($v->projectBankAccount)
                                                                Bank: {{ $v->projectBankAccount->bank_name }} / {{ $v->projectBankAccount->account_title }} &
                                                            @endif
                                                            Balance = <span
                                                                class="{{ $balanceClass }}">{{ $v->balance_display ?? number_format($balance, 2) }}</span>
                                                        </option>
                                                    @endforeach
                                                </select>
                                                @error('subaccounts_id')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-sm-4">
                                        <div class="input-group">
                                            <label class="fbox">Amount</label>
                                            <div class="input-group">
                                                <input id="edit_amount" oninput="formatAmount(this)" type="text"
                                                    class="form-control @error('amount') is-invalid @enderror"
                                                    placeholder="Amount" name="amount" value="{{ old('amount') }}">
                                                @error('amount')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-sm-4 voucher-edit-words-field">
                                        <label for="edit_amount_words" class="fbox">Amount in Words</label>
                                        <input id="edit_amount_words" class="form-control voucher-words-output"
                                            type="text" value="" placeholder="Amount in words will appear automatically" disabled readonly>
                                    </div>

                                </div>
                            </div>
                        </div>
                        <div class="customer-detail row">

                            {{-- <div class="mb-3 col-sm-6">
                                <div class="input-group">
                                    <label class="fbox">Customer</label>
                                    <div class="input-group">
                                        <select class="js-tomselect" placeholder=" " name="customer_id" id="e_customer_id">
                                            <option value="">Select Customer</option>
                                            @foreach ($customers as $v)
                                            <option value="{{ $v->id }}" data-phone="{{ $v->mobile_number }}"
                                                data-nic_number="{{ $v->nic_number }}"
                                                data-home_address="{{ $v->home_address }}">
                                                {{ $v->first_name }} {{ $v->last_name }}
                                                {{ $v->relate }} {{ $v->father_name }} -
                                                {{ $v->phone_number }}</option>
                                            @endforeach
                                        </select>
                                        @error('customer_id')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            <div class="mb-3 col-sm-6">
                                <div class="input-group">
                                    <label class="fbox">Plot No.</label>
                                    <div class="input-group">
                                        <select class="js-tomselect" placeholder=" " name="plot_id" id="e_plot_id">
                                            <option value=""></option>
                                            @foreach ($plots as $v)
                                            @php
                                            $plotType = $v->type == 1 ? 'R- ' : 'C- ';
                                            $plotName = $plotType . $v->name;
                                            @endphp
                                            <option value="{{ $v->plot_id }}">
                                                {{ $plotName ?? '' }}
                                            </option>
                                            @endforeach
                                        </select>
                                        @error('plot_id')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div> --}}
                            <div class="mb-3 col-sm-3">
                                <div class="input-group">
                                    <label class="fbox">Voucher Type</label>
                                    <div class="input-group">
                                        <input id="edit_voucher_type" type="text" class="form-control"
                                            name="edit_voucher_type" autocomplete="off" readonly>
                                    </div>
                                </div>
                            </div>
                            <div class="mb-3 col-sm-3">
                                <div class="input-group">
                                    <label class="fbox">Payment Type</label>
                                    <div class="input-group">
                                        <select class="js-tomselect" placeholder=" " name="payment_type"
                                            id="edit_payment_type">
                                            <option value="">Select Payment Type</option>
                                             @unless($isBankVoucherSeries)<option value="1">Cash</option>@endunless
                                             <option value="2">Online</option>
                                             <option value="3">Cheque</option>
                                        </select>
                                        @error('payment_type')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            <div class="mb-3 col-sm-3">
                                <div class="input-group edit-bank-field" style="display: none">
                                    <label class="fbox" id="edit_t_number_label">Number</label>
                                    <div class="input-group">
                                        <input id="edit_t_number" type="text"
                                            class="form-control @error('t_number') is-invalid @enderror"
                                            placeholder="Number" name="t_number"
                                            value="{{ old('t_number') }}">
                                        @error('amount')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            <div class="mb-3 col-sm-3">
                                <div class="input-group edit-bank-field" style="display: none">
                                    <label class="fbox">Bank</label>
                                    <div class="input-group">
                                        <select class="js-tomselect" placeholder=" " name="bank_id" id="edit_bank_id">
                                            <option value="">Bank</option>

                                            @foreach (getPakistanBanks() as $v)
                                                <option value="{{ $v['id'] }}">{{ $v['name'] }}
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>

                                </div>
                            </div>
                            <div class="mb-3 col-sm-3">
                                <div class="input-group edit-bank-field" style="display: none">
                                    <label class="fbox">Passing Date</label>
                                    <div class="input-group">
                                        <input type="text" name="passing_date" class="date form-control"
                                            id="edit_passing_date" data-input>
                                        @error('passing_date')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            <div class="mb-3 col-sm-6" id="edit-cheque-purpose-group" style="display:none">
                                <label class="fbox" for="edit_cheque_purpose">Cheque purpose</label>
                                <input id="edit_cheque_purpose" type="text" class="form-control" maxlength="500" placeholder="Purpose of this cheque">
                            </div>
                            <div class="mb-3 col-sm-3">
                                <div class="input-group" id="edit_passing_status_group" style="display: none">
                                    <label class="fbox">Status</label>
                                    <div class="input-group">
                                        <select class="js-tomselect" placeholder=" " name="passing_status"
                                            id="edit_passing_status">
                                            <option value="">Select Status</option>
                                            <option value="0">Pending</option>
                                            <option value="1">Pass</option>
                                            <option value="2">Return</option>
                                            <option value="3">Cheque Bounce</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-sm-12">
                                <div class="input-group">
                                    <label class="fbox">Description / Narration</label>
                                    <div class="input-group">
                                        <textarea id="edit_detail" class="form-control @error('detail') is-invalid @enderror" placeholder="Detail"
                                            name="detail" style=" height: 150px;" maxlength="255">{{ old('detail') }}</textarea>
                                        @error('detail')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                </div>
                            </div>
                        </div>

                        <div class="voucher-edit-reason">
                            <label class="fbox" for="edit_reason">Reason for Edit *</label>
                            <textarea class="form-control" id="edit_reason" name="edit_reason" rows="2"
                                minlength="3" maxlength="220" required placeholder="Explain why this financial voucher is being corrected"></textarea>
                        </div>
                        <div class="modal-footer justify-content-between">
                            <input type="hidden" name="id" id="edit_id">
                            <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                            <button type="submit" class="btn btn-primary" id="edit-update-button">Update</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    {{-- Modal delete --}}
    <div class="modal fade" id="modal-delete">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title">Delete Voucher</h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form action="{{ route('ledger.destroy') }}" method="POST" enctype="multipart/form-data"
                        id="cashVoucherDeleteForm">
                        @csrf
                        @method('DELETE')
                        <p class="modal-text" data-default-text="Deactivate this voucher? Ledger history will not be physically deleted.">Deactivate this voucher? Ledger history will not be physically deleted. <b id="delete-data"></b></p>
                        <label for="cash-voucher-delete-reason">Reason (required)</label>
                        <textarea name="delete_reason" id="cash-voucher-delete-reason" class="form-control" rows="3" maxlength="500" required></textarea>
                        <input type="hidden" name="id" id="did">
                </div>
                <div class="modal-footer justify-content-between">
                    <button type="button" class="btn btn-default" data-dismiss="modal">No</button>
                    <button type="submit" class="btn btn-danger">Yes</button>
                </div>
                </form>
            </div>
        </div>
    </div>
@endsection
