@extends('admin.layouts.master')
@section('title', 'Cheque Management')
@section('content')
<style>
    html.cheque-register-active,body.cheque-register-active {height:100%;overflow:hidden!important}
    body.cheque-register-active .main-footer {position:fixed!important;bottom:0;left:0;right:0;z-index:10;margin-bottom:0!important}
    .main-content.page-content:has(> .cheque-register-page) {height:auto!important;min-height:0!important;max-height:none!important;overflow:hidden!important;padding:0!important;margin-bottom:0!important}
    .cheque-register-page .cheque-table-panel{margin-bottom:0!important}
    .cheque-live-summary{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:8px;flex-shrink:0;margin:0 0 9px}
    .cheque-live-summary .cheque-kpi{background:#fff;border:1px solid #b9e1c6;border-left:3px solid #168348;border-radius:8px;padding:6px 10px;min-width:0}
    .cheque-live-summary .cheque-kpi-title{display:block;font-size:12px;color:#536271;font-weight:700}
    .cheque-live-summary .cheque-kpi-value{display:block;font-size:15px;font-weight:700;color:#174b31;overflow-wrap:anywhere}
    .cheque-live-summary .cheque-kpi-count{font-size:11px;color:#607080}
    @media(max-width:850px){.cheque-live-summary{grid-template-columns:repeat(2,minmax(0,1fr))}
      .cheque-live-summary .cheque-kpi{padding:4px 7px}}

    .cheque-register-page { --cheque-green:var(--bm-success); --cheque-border:#b9e1c6; height:var(--cheque-height,calc(100dvh - 165px)); max-height:var(--cheque-height,calc(100dvh - 165px)); min-height:0; display:flex; flex-direction:column; overflow:hidden; }
    .cheque-register-page .cheque-filter-row { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1fr) minmax(0,1.15fr) minmax(0,.9fr) minmax(0,.95fr) minmax(0,1.25fr) auto; align-items:end; column-gap:10px; row-gap:8px; margin:0; width:100%; }
    .cheque-register-page .cheque-filter-row > div { min-width:0; width:100%; padding:0; margin:0!important; max-width:none; }
    .cheque-register-page .cheque-filter-row .form-control { width:100%; min-width:0; }
    .cheque-register-page .cheque-filter-row .cheque-filter-actions { display:flex; align-items:center; justify-content:flex-end; padding:0; gap:5px; white-space:nowrap; height:31px; }
    .cheque-register-page .cheque-filter-row .cheque-filter-actions .btn { height:31px; }
    .cheque-register-page .cheque-filter-row .ts-wrapper{width:100%;min-width:0}
    .cheque-register-page .cheque-filter-row .ts-control{min-height:31px;padding:4px 8px;border-radius:4px;font-size:var(--bm-font-sm)}
    @media(max-width:1199px){.cheque-register-page .cheque-filter-row {grid-template-columns:repeat(3,minmax(0,1fr));}.cheque-register-page .cheque-filter-row .cheque-filter-actions{justify-content:flex-start;}}
    @media(max-width:650px){.cheque-register-page .cheque-filter-row {grid-template-columns:repeat(2,minmax(0,1fr));}}
    .cheque-register-page > .container-fluid {display:flex;flex-direction:column;flex:1;min-height:0;}
    .cheque-register-page .cheque-heading,.cheque-register-page .cheque-filter-panel {flex-shrink:0;}
    .cheque-register-page .cheque-table-panel {display:flex;flex-direction:column;flex:1;min-height:0;margin-bottom:0;}
    .cheque-register-page .cheque-table-panel > .table-responsive {flex:1;min-height:80px;max-height:none;overflow:auto;}
    .cheque-register-page .cheque-table-panel > .d-flex:last-child {flex-shrink:0;}
    .cheque-filter-actions {display:flex;align-items:end;gap:5px;padding-bottom:8px;}
    #cheque-intake-form .is-invalid {border-color:#dc3545!important;box-shadow:0 0 0 .1rem rgba(220,53,69,.12);}
    #cheque-intake-form .cheque-field-error {display:block;color:#dc3545;font-size:var(--bm-font-xs);margin-top:4px;}
    #cheque-intake-form .cheque-upload {border:1px dashed #8cbea0;border-radius:7px;background:#f4faf6;padding:6px 10px;text-align:center;cursor:pointer;min-height:61px;height:61px;overflow:hidden;}
    #cheque-intake-form .cheque-upload .fa-cloud-upload-alt { display:inline-block!important; margin:0 6px 0 0!important; font-size:var(--bm-font-md); }
    #cheque-intake-form .cheque-upload .cheque-file-name { margin:0!important; max-height:17px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
    #cheque-intake-form .cheque-upload small { line-height:13px; font-size:10px; }
    #cheque-intake-form textarea[name=purpose] { min-height:61px; resize:vertical; }
    .cheque-status-badge{display:inline-block;border-radius:4px;padding:3px 6px;font-size:var(--bm-font-xs);font-weight:700;text-transform:capitalize}
    .cheque-status-cleared{background:#198754;color:white}.cheque-status-returned{background:#ffc107;color:#242424}.cheque-status-rejected{background:#dc3545;color:white}
    .cheque-status-withdrawn{background:#0d6efd;color:white}.cheque-status-correction-pending{background:#fef3c7;color:#92400e;border:1px solid #f59e0b}.cheque-status-received,.cheque-status-issued{background:#6c757d;color:white}.cheque-status-pending_clearing{background:#17a2b8;color:white}
    .cheque-direction-badge{display:inline-block;min-width:44px;padding:3px 8px;border-radius:4px;text-align:center;font-size:var(--bm-font-xs);font-weight:800;letter-spacing:.3px}
    .cheque-direction-in{background:#e2f4e9;color:#086d39;border:1px solid #7cc99a}
    .cheque-direction-out{background:#fff0e6;color:#a34400;border:1px solid #f4b37f}
    /* CR-style TomSelect: never show the underlying native select alongside its generated control. */
    .cheque-register-page select.tomselected,
    #cheque-create-modal select.tomselected,
    #cheque-action-modal select.tomselected {display:none!important;visibility:hidden!important;position:absolute!important;width:1px!important;height:1px!important;}
    .cheque-register-page .ts-wrapper,
    #cheque-create-modal .ts-wrapper,
    #cheque-action-modal .ts-wrapper {display:block;width:100%;min-width:0}
    .cheque-register-page .ts-control,
    #cheque-create-modal .ts-control,
    #cheque-action-modal .ts-control {width:100%;box-sizing:border-box}
    #cheque-create-modal .modal-body {overflow-y:auto;}
    #cheque-create-modal .ts-wrapper,#cheque-action-modal .ts-wrapper{width:100%;min-width:0}
    #cheque-create-modal .ts-control,#cheque-action-modal .ts-control{min-height:31px;padding:4px 8px;border-radius:4px;font-size:var(--bm-font-md)}
    #cheque-intake-form .ts-wrapper.is-invalid .ts-control{border-color:#dc3545!important}
    .swal2-container {z-index:20000!important;}
    #cheque-intake-form .cheque-upload:hover,#cheque-intake-form .cheque-upload:focus-within {background:#e9f7ed;border-color:var(--bm-success);}
    #cheque-intake-form .cheque-upload.is-invalid {border-color:#dc3545;}
    #cheque-intake-form .cheque-file {position:absolute;width:1px;height:1px;opacity:0;overflow:hidden;}
    #cheque-intake-form .cheque-file-name {display:block;font-size:var(--bm-font-sm);overflow-wrap:anywhere;}

    .cheque-register-page .cheque-heading { background: #eaf7ee; border-bottom: 2px solid var(--cheque-green); padding: 12px 15px; }
    .cheque-register-page .cheque-heading h4 { color: #087a38; font-size:var(--bm-font-lg); font-weight: 700; }
    .cheque-register-page .cheque-filter-panel, .cheque-register-page .cheque-table-panel { border: 1px solid var(--cheque-border); border-top: 3px solid var(--cheque-green); border-radius: 12px; background: #fff; padding: 12px; margin-bottom: 10px; }
    .cheque-register-page .cheque-table-panel th { background: var(--bm-panel-tint); border-bottom: 2px solid var(--cheque-green); white-space: nowrap; }
    .cheque-register-page .cheque-table-panel td { vertical-align: middle; }
    .cheque-register-page #cheque-register-table th:last-child{width:72px;min-width:72px;text-align:center}
    .cheque-register-page .cheque-table-panel .table { margin-bottom: 0; }
    .cheque-register-page .cheque-table-panel .form-control-sm { min-width: 85px; }
    .cheque-register-page .cheque-table-panel tbody tr:nth-child(even) { background: #f7fbf8; }

    .cheque-register-page .cheque-table-panel { margin-bottom:0; }
    .cheque-register-page .cheque-table-panel thead th { position: sticky; top: 0; z-index: 1; }
    .cheque-register-page .cheque-number { color: #087b39; font-weight: 700; }
    .cheque-register-page .cheque-filter-label { font-size:var(--bm-font-sm); font-weight: 700; margin-bottom: 5px; }
    #cheque-create-modal .modal-dialog { max-width: 970px; }
    #cheque-create-modal .modal-header { background: #eaf7ee; border-bottom: 2px solid var(--bm-success); }
    #cheque-create-modal .modal-title { color: #087a38; font-weight: 700; }
    #cheque-create-modal label { font-size:var(--bm-font-sm); font-weight: 700; }
    #cheque-create-modal .modal-body { max-height: 75vh; overflow-y: auto; }
    #cheque-toast { position: fixed; top: 90px; right: 20px; z-index: 2100; min-width: 260px; max-width: 400px; display: none; }

.cheque-live-summary .cheque-kpi-voucher-incomplete.is-incomplete{background:#fff0f0;border-color:#ec9999;border-left-color:#cf2737}
.cheque-live-summary .cheque-kpi-voucher-incomplete.is-incomplete .cheque-kpi-value{color:#a31e2b}
.cheque-live-summary .cheque-kpi-voucher-incomplete.is-complete{background:#e8f7ed;border-color:#93d4a6;border-left-color:#18854b}
.cheque-live-summary .cheque-kpi-voucher-incomplete.is-complete .cheque-kpi-value{color:#12663b}
.bm-bank-voucher-status{display:inline-block;min-width:76px;text-align:center;padding:4px 7px;border-radius:6px;font-size:12px;font-weight:750}
.bm-bank-voucher-pending{background:#fee2e2;color:#991b1b;border:1px solid #fca5a5}
.bm-bank-voucher-partial{background:#fef3c7;color:#92400e;border:1px solid #fcd34d}
.bm-bank-voucher-completed{background:#dcfce7;color:#166534;border:1px solid #86efac}
.bm-bank-voucher-not_ready{background:#f1f5f9;color:#64748b;border:1px solid #e2e8f0}
@media(max-width:1100px){.cheque-live-summary{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:850px){.cheque-live-summary{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:480px){.cheque-live-summary{grid-template-columns:1fr}}


.cheque-register-page .bm-voucher-status-toolbar{display:inline-flex;align-items:center;gap:7px;margin-right:12px}
.cheque-register-page .bm-voucher-status-toolbar label{font-size:12px;font-weight:700;margin:0;white-space:nowrap}
.cheque-register-page select.bm-voucher-status-visible{display:inline-block!important;width:142px!important;min-width:130px;height:31px!important;background:#fff;cursor:pointer}
.cheque-register-page .bm-voucher-status-heading{min-width:145px}
.cheque-register-page .bm-voucher-status-trigger{border:1px solid #afd4bd;border-radius:5px;padding:3px 6px;margin-left:5px;background:#f1faf4;color:#168348;cursor:pointer}
.cheque-register-page .bm-voucher-status-trigger:hover,.cheque-register-page .bm-voucher-status-trigger[aria-expanded="true"]{background:#d9f2e1}
.bm-voucher-status-popup{position:fixed;z-index:12000;width:205px;background:white;border:1px solid #b9d7c7;box-shadow:0 9px 27px #17382a33;border-radius:8px;padding:12px}
.bm-voucher-status-popup label{display:block;font-size:12px;font-weight:700;margin-bottom:7px}
.bm-voucher-status-popup select{width:100%;height:34px;border:1px solid #aecdbd;border-radius:5px;background:white;font-size:12px}
</style>
<div class="content-wrapper bm-ui cheque-register-page">
    <div class="container-fluid px-2 pt-2">
        <div class="cheque-heading bm-page-heading d-flex align-items-center justify-content-between flex-wrap">
            <div><h4 class="mb-0">Cheque Management</h4><small class="text-muted">Selected project records · Receiving Register</small></div>
            <x-finance.voucher-directory-actions>
                @can('finance cheque create')
                    <button type="button" class="btn btn-success btn-sm" id="cheque-add-btn"><i class="fas fa-plus mr-1"></i> Add Cheque</button>
                @endcan
            </x-finance.voucher-directory-actions>
        </div>
        <div class="cheque-filter-panel bm-card bm-filter mt-2">
            <form id="cheque-filter-form" autocomplete="off">
                <div class="row cheque-filter-row">
                    <div class="col-lg-2 col-md-4 mb-2"><label class="cheque-filter-label" for="cheque-from">From</label><input type="date" id="cheque-from" name="from" class="form-control form-control-sm"></div>
                    <div class="col-lg-2 col-md-4 mb-2"><label class="cheque-filter-label" for="cheque-to">To</label><input type="date" id="cheque-to" name="to" class="form-control form-control-sm"></div>
                    <div class="col-lg-2 col-md-4 mb-2"><label class="cheque-filter-label" for="cheque-customer">Child Account</label><select name="account_mapping_id" id="cheque-customer" class="js-tomselect form-select form-select-sm"><option value="">All child accounts</option>@foreach($accountMappings as $account)<option value="{{ $account['id'] }}">{{ $account['head_name'] }} / {{ $account['subhead_name'] }}</option>@endforeach</select></div>
                    <div class="col-lg-2 col-md-4 mb-2"><label class="cheque-filter-label" for="cheque-direction-filter">Direction</label><select name="direction" id="cheque-direction-filter" class="js-tomselect form-select form-select-sm"><option value="">All directions</option><option value="in">IN — Received</option><option value="out">OUT — Issued</option></select></div>
                    <div class="col-lg-2 col-md-4 mb-2"><label class="cheque-filter-label" for="cheque-status">Status</label><select name="status" id="cheque-status" class="js-tomselect form-select form-select-sm"><option value="">All statuses</option><option value="received">Received</option><option value="issued">Issued</option><option value="pending_clearing">Pending Clearing</option><option value="cleared">Cleared</option><option value="returned">Returned</option><option value="rejected">Rejected</option><option value="withdrawn">Withdrawn</option></select></div>
                    <div class="col-lg-2 col-md-8 mb-2"><label class="cheque-filter-label" for="cheque-search">Search</label><input name="search" id="cheque-search" class="form-control form-control-sm" placeholder="Cheque number, bank, person, purpose"></div>
                    <div class="col-lg-2 col-md-4 mb-2 cheque-filter-actions"><button type="submit" class="btn btn-success btn-sm"><i class="fas fa-filter mr-1"></i> Apply</button><button type="button" id="cheque-reset" class="btn btn-outline-secondary btn-sm">Reset</button></div>
                </div>
                <div class="d-flex align-items-center flex-wrap mt-1" style="gap:8px">
                    <label class="cheque-filter-label mb-0" for="cheque-link-filter">Voucher Links</label>
                    <select id="cheque-link-filter" name="link_status" class="form-control form-control-sm" style="width:190px">
                        <option value="">All sources</option><option value="linked">Linked (including released)</option><option value="unlinked">Never linked</option>
                    </select>
                    <small class="text-muted">Linked counts include historical released / voided allocations.</small>
                </div>
            </form>
        </div>
        <div class="cheque-live-summary" id="cheque-live-summary" aria-live="polite">
            <div class="cheque-kpi"><span class="cheque-kpi-title">Filtered Cheques</span><span class="cheque-kpi-value" id="cheque-kpi-total">—</span><span class="cheque-kpi-count" id="cheque-kpi-total-count">Loading...</span></div>
            <div class="cheque-kpi"><span class="cheque-kpi-title">Cleared</span><span class="cheque-kpi-value" id="cheque-kpi-cleared">—</span><span class="cheque-kpi-count" id="cheque-kpi-cleared-count">Loading...</span></div>
            <div class="cheque-kpi"><span class="cheque-kpi-title">Pending Clearing</span><span class="cheque-kpi-value" id="cheque-kpi-pending">—</span><span class="cheque-kpi-count" id="cheque-kpi-pending-count">Loading...</span></div>
            <div class="cheque-kpi cheque-kpi-voucher-incomplete is-incomplete" id="cheque-kpi-voucher-box" title="Verified sources with incomplete active voucher allocations"><span class="cheque-kpi-title">Partial / Pending</span><span class="cheque-kpi-value" id="cheque-kpi-voucher-incomplete">—</span><span class="cheque-kpi-count" id="cheque-kpi-voucher-incomplete-count">Loading...</span></div>
    <div class="cheque-kpi"><span class="cheque-kpi-title">Returned / Rejected</span><span class="cheque-kpi-value" id="cheque-kpi-exception">—</span><span class="cheque-kpi-count" id="cheque-kpi-exception-count">Loading...</span></div>
        </div>
        <div class="cheque-table-panel bm-card">
            <div class="d-flex align-items-center justify-content-between mb-2 flex-wrap">
                <div class="d-flex align-items-center"><strong class="mr-2">Show</strong><select id="cheque-per-page" class="js-tomselect form-select form-select-sm mr-2" style="width:80px"><option value="10">10</option><option value="25" selected>25</option><option value="50">50</option><option value="100">100</option></select><span>entries</span></div>
                <div class="bm-voucher-status-toolbar"><label for="cheque-voucher-status-visible">Voucher Status</label><select id="cheque-voucher-status-visible" class="form-control form-control-sm bm-voucher-status-visible" aria-label="Filter Voucher Status"><option value="">All</option><option value="pending">Pending</option><option value="partial">Partial</option><option value="completed">Completed</option></select></div><div><label class="mb-0" for="cheque-quick-search">Search: </label><input id="cheque-quick-search" class="form-control form-control-sm d-inline-block ml-1" style="width:190px" placeholder="Search cheques"></div>
            </div>
            <div class="table-responsive">
                <table class="table bm-table table-sm table-bordered table-hover" id="cheque-register-table">
                    <thead>
                        <tr><th>#</th><th>Received Date</th><th>Cheque #</th><th>Direction</th><th>Bank</th><th>Received From / Issued To</th><th>Purpose</th><th>Amount</th><th>Status</th><th class="bm-voucher-status-heading">Voucher Status <button type="button" id="cheque-voucher-status-trigger" class="bm-voucher-status-trigger" title="Filter Voucher Status" aria-label="Filter Voucher Status" aria-expanded="false"><i class="fas fa-filter"></i></button></th><th>Slip</th><th>Actions</th></tr>
                        <tr class="cheque-column-filters">
                            <th></th>
                            <th><input type="date" class="form-control form-control-sm" data-column="received_date" aria-label="Filter received date"></th>
                            <th><input class="form-control form-control-sm" data-column="cheque_number" placeholder="Cheque number"></th>
                            <th><select class="form-control form-control-sm" data-column="direction" aria-label="Filter cheque direction"><option value="">All directions</option><option value="in">IN</option><option value="out">OUT</option></select></th>
                            <th><input class="form-control form-control-sm" data-column="bank_name" placeholder="Bank"></th>
                            <th><input class="form-control form-control-sm" data-column="received_from" placeholder="Party"></th>
                            <th><input class="form-control form-control-sm" data-column="purpose" placeholder="Purpose"></th>
                            <th><input type="number" min="0" step="0.01" class="form-control form-control-sm" data-column="amount" placeholder="Exact amount"></th>
                            <th><select class="form-control form-control-sm" data-column="status" aria-label="Filter cheque status"><option value="">All statuses</option><option value="received">Received</option><option value="issued">Issued</option><option value="pending_clearing">Pending Clearing</option><option value="cleared">Cleared</option><option value="returned">Returned</option><option value="rejected">Rejected</option><option value="withdrawn">Withdrawn</option></select></th><th><select class="form-control form-control-sm" data-column="voucher_status" aria-label="Filter voucher status"><option value="">All Voucher Statuses</option><option value="pending">Pending</option><option value="partial">Partial</option><option value="completed">Completed</option></select></th>
                            <th></th><th></th>
                        </tr>
                    </thead>
                    <tbody id="cheque-table-body"><tr><td colspan="12" class="text-center text-muted py-4">Loading cheques...</td></tr></tbody>
                </table>
            </div>
            <div class="d-flex justify-content-between align-items-center flex-wrap mt-2">
                <small id="cheque-count" class="text-muted">Loading...</small>
                <div class="btn-group btn-group-sm" id="cheque-pagination"></div>
            </div>
        </div>
    </div>
</div>

@if(auth()->user()->can('finance cheque create') || auth()->user()->can('finance cheque edit') || auth()->user()->can('finance cheque correct'))
<div class="modal fade" id="cheque-create-modal" tabindex="-1" role="dialog" aria-labelledby="cheque-create-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" role="document"><div class="modal-content">
        <div class="modal-header"><h5 class="modal-title" id="cheque-create-title">Add New Cheque</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button></div>
        <form id="cheque-intake-form" action="{{ route('finance.cheques.store') }}" method="POST" enctype="multipart/form-data" novalidate>
            @csrf
            <div class="modal-body">
                <div class="row">
                    <div class="form-group col-md-4"><label>Cheque Number *</label><input class="form-control form-control-sm" name="cheque_number" maxlength="100" required></div>
                    <div class="form-group col-md-4"><label>Cheque Title *</label><input class="form-control form-control-sm" name="cheque_title" maxlength="200" required></div>
                    <div class="form-group col-md-4"><label>Cheque Direction *</label><select class="js-tomselect form-select form-select-sm" name="direction" id="cheque-direction" required>
                        <option value="in">In — Cheque Received</option><option value="out">Out — Cheque Issued</option>
                    </select></div>
                    <div class="form-group col-md-4"><label>Cheque Date *</label><input class="form-control form-control-sm" type="date" name="cheque_date" required></div>
                    <div class="form-group col-md-4"><label>Receiving Date *</label><input class="form-control form-control-sm" type="date" name="received_date" value="{{ date('Y-m-d') }}" required></div>
                    <div class="form-group col-md-4"><label>Amount (Rs.) *</label><input class="form-control form-control-sm" name="amount" type="number" min="0.01" max="9999999999999.99" step="0.01" inputmode="decimal" required placeholder="0.00"></div>
                    <div class="form-group col-md-4"><label>Bank Name *</label><input class="form-control form-control-sm" name="bank_name" maxlength="150" required></div>
                    <div class="form-group col-md-4"><label>Branch</label><input class="form-control form-control-sm" name="branch" maxlength="150"></div>
                    <div class="form-group col-md-4"><label>Received From *</label><input class="form-control form-control-sm" name="received_from" maxlength="150" required></div>
                    <div class="form-group col-md-4"><label>Head Account *</label>
                        <select class="js-tomselect form-select form-select-sm" name="head_accounting_id" id="cheque-head-account" required>
                            <option value="">Select Head Account</option>@foreach($headAccounts as $head)<option value="{{ $head['head_id'] }}">{{ $head['head_name'] }}</option>@endforeach
                        </select></div>
                    <div class="form-group col-md-4"><label>Child Account *</label>
                        <select class="js-tomselect form-select form-select-sm" name="subhead_accounting_id" id="cheque-child-account" required>
                            <option value="">Select Child Account</option>
                            @foreach($accountMappings as $account)<option value="{{ $account['subhead_id'] }}" data-head="{{ $account['head_id'] }}">{{ $account['subhead_name'] }} — {{ $account['head_name'] }}</option>@endforeach
                        </select></div>
                    <div class="form-group col-md-8"><label>Purpose / Description *</label><textarea class="form-control form-control-sm" name="purpose" rows="2" maxlength="500" required></textarea></div>
                    <div class="form-group col-md-4"><label for="cheque-attachment">Cheque Image / PDF</label>
                        <div id="cheque-upload" class="cheque-upload"><label for="cheque-attachment" class="w-100 mb-0" style="cursor:pointer">
                            <i class="fas fa-cloud-upload-alt fa-lg d-block mb-2 text-success"></i>
                            <strong class="text-success">Choose cheque file</strong>
                            <span id="cheque-file-name" class="cheque-file-name text-muted mt-1">No file selected</span>
                            <small class="d-block text-muted">JPG, PNG, PDF · Max 5 MB</small>
                        </label><input id="cheque-attachment" class="cheque-file" type="file" name="attachment" accept=".jpg,.jpeg,.png,.pdf"></div>
                    </div>
                </div>
<div id="cheque-replacement-reason-wrap" class="form-group d-none mt-3">
<label for="cheque-replacement-reason">Reason for replacing linked/verified cheque *</label>
<textarea id="cheque-replacement-reason" name="reason" class="form-control" rows="3" minlength="3" maxlength="500" placeholder="Explain why this verified source and its linked vouchers must be replaced"></textarea>
<small class="text-muted">Mandatory 3–500 characters. Original audit evidence is retained.</small>
</div>
                <small class="text-muted">Receiving record only — no bank clearance or accounting voucher is posted.</small>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancel</button><button type="submit" id="cheque-save" class="btn btn-success">Save Cheque</button></div>
        </form>
    </div></div>
</div>
@endif

<div class="modal fade" id="cheque-action-modal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" role="document"><div class="modal-content">
        <div class="modal-header" style="background:#eaf7ee;border-bottom:2px solid #168348">
            <h5 class="modal-title font-weight-bold text-success" id="cheque-action-title">Cheque Action</h5>
            <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
        </div>
        <form id="cheque-action-form" novalidate>
            @csrf
            <input type="hidden" name="action" id="cheque-action-kind">
            <div class="modal-body">
                <p class="text-muted mb-2">Original cheque: <strong id="cheque-action-number"></strong></p>
                <div class="form-group">
                    <label>Original Cheque Amount (Fixed)</label>
                    <input type="text" id="cheque-action-amount" class="form-control" readonly>
                    <small class="text-muted">The amount is read directly from the original cheque and cannot be changed.</small>
                </div>
                <div class="row">
                    <div class="form-group col-md-6"><label for="cheque-action-date">Clearing / Withdrawal Date *</label>
                        <input type="date" class="form-control" name="action_date" id="cheque-action-date" required></div>
                    <div class="form-group col-md-6" id="cheque-clearing-account-group">
                        <label for="cheque-action-bank-account">Deposit Bank Account *</label>
                        <select id="cheque-action-bank-account" name="bank_account_id" class="js-tomselect form-select">
                            <option value="">Select bank account</option>
                            @foreach($bankAccounts as $account)
                                <option value="{{ $account->id }}">{{ $account->bank_name }} / {{ $account->account_title }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="form-group col-md-6" id="cheque-action-bank-name-group"><label for="cheque-action-bank-name">Bank Name *</label>
                        <input class="form-control" id="cheque-action-bank-name" name="bank_name" maxlength="150"></div>
                    <div class="form-group col-md-6" id="cheque-action-branch-group"><label for="cheque-action-branch">Branch</label>
                        <input class="form-control" id="cheque-action-branch" name="branch" maxlength="150"></div>
                    <div class="form-group col-md-6 cheque-withdrawal-only"><label for="cheque-action-collector">Person Who Collected *</label>
                        <input class="form-control" id="cheque-action-collector" name="collector_name" maxlength="150"></div>
                    <div class="form-group col-md-6 cheque-withdrawal-only"><label for="cheque-action-cnic">Collector CNIC (if applicable)</label>
                        <input class="form-control" id="cheque-action-cnic" name="collector_cnic" maxlength="15" placeholder="XXXXX-XXXXXXX-X"></div>
                    <div class="form-group col-12"><label for="cheque-action-remarks">Remarks</label>
                        <textarea class="form-control" id="cheque-action-remarks" name="remarks" rows="2" maxlength="2000"></textarea></div>
                </div>
                <div id="cheque-action-errors" class="text-danger small" role="alert"></div>
                <p class="small text-muted mb-0">This action changes the cheque's workflow status only. No accounting voucher or bank posting will be created.</p>
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancel</button><button type="submit" id="cheque-action-submit" class="btn btn-success">Confirm Action</button></div>
        </form>
    </div></div>
</div>

<div class="modal fade" id="cheque-finalize-modal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" role="document"><div class="modal-content">
        <div class="modal-header" style="background:#eaf7ee;border-bottom:2px solid #168348">
            <h5 class="modal-title text-success">Cheque Clearing Decision</h5>
            <button type="button" class="close" data-dismiss="modal"><span aria-hidden="true">&times;</span></button>
        </div>
        <form id="cheque-finalize-form" enctype="multipart/form-data" novalidate>
            @csrf
            <div class="modal-body">
                <p>Cheque <strong id="cheque-finalize-number"></strong> — Original Amount:
                    <strong id="cheque-finalize-amount"></strong> (fixed)</p>
                <input type="hidden" name="decision" id="cheque-finalize-decision">
                <div class="form-group"><label>Decision Date *</label>
                    <input name="action_date" id="cheque-finalize-date" type="date" class="form-control" required></div>
                <div id="cheque-finalize-cleared">
                    <div class="alert alert-warning">
                        <span id="cheque-finalize-verification-message">Bank statement se cheque ki entry verify karne ke baad hi confirm karein.</span>
                    </div>
                    <div class="form-group"><label>Bank Statement Reference *</label>
                        <input name="bank_statement_reference" id="cheque-finalize-reference" maxlength="150" class="form-control"></div>
                    <div class="custom-control custom-checkbox mb-3">
                        <input type="checkbox" class="custom-control-input" name="bank_statement_verified"
                            value="1" id="cheque-finalize-verified">
                        <label class="custom-control-label" for="cheque-finalize-verified">
                            Maine bank statement/account audit se credit amount verify kar li hai *
                        </label>
                    </div>
                </div>
                <div id="cheque-finalize-rejected" style="display:none">
                    <div class="form-group"><label>Return / Rejection Reason *</label>
                        <textarea class="form-control" name="reason" id="cheque-finalize-reason" maxlength="1000" rows="2"></textarea></div>
                    <div class="form-group"><label>Bank Memo / Attachment * (PDF, JPG, PNG; max 5 MB)</label>
                        <input type="file" name="bank_memo" id="cheque-finalize-memo" class="form-control-file" accept=".pdf,.jpg,.jpeg,.png"></div>
                </div>
                <div class="form-group"><label>Remarks</label>
                    <textarea name="remarks" class="form-control" maxlength="2000" rows="2"></textarea></div>
                <div class="small text-danger" id="cheque-finalize-errors" role="alert"></div>
                <small class="text-muted">Is action se koi accounting voucher ya ledger posting create nahi hogi.</small>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success" id="cheque-finalize-save">Continue</button>
            </div>
        </form>
    </div></div>
</div>
<div class="modal fade" id="cheque-history-modal" tabindex="-1" role="dialog" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg" role="document"><div class="modal-content">
        <div class="modal-header" style="background:#eaf7ee;border-bottom:2px solid #168348">
            <h5 class="modal-title text-success">Cheque Lifecycle History</h5>
            <button type="button" class="close" data-dismiss="modal"><span aria-hidden="true">&times;</span></button>
        </div>
        <div class="modal-body">
            <p id="cheque-history-heading" class="font-weight-bold"></p>
            <div class="table-responsive" style="max-height:60vh;overflow:auto">
                <table class="table table-sm table-bordered">
                    <thead><tr><th>Date / Actor</th><th>Action</th><th>Status</th><th>Bank / Ref</th><th>Reason / Remarks / Memo</th></tr></thead>
                    <tbody id="cheque-history-rows"></tbody>
                </table>
            </div>
            <div id="cheque-cascade-impact" class="alert alert-light border small" role="status">Loading linked-voucher change impact...</div>
            <h6 class="mt-3 font-weight-bold">Linked Voucher Allocations</h6>
  <a id="cheque-linked-vouchers-print" class="btn btn-sm btn-outline-primary mb-2" target="_blank" rel="noopener" href="#" aria-label="Print linked voucher allocation history"><i class="fas fa-print mr-1"></i> Print Linked History</a>
            <div class="table-responsive" style="max-height:35vh;overflow:auto">
                <table class="table table-sm table-bordered">
                    <thead><tr><th>Voucher</th><th class="text-right">Amount (Rs.)</th><th>Approval</th><th>Allocated At</th><th>Release / Void</th></tr></thead>
                    <tbody id="cheque-linked-voucher-rows"></tbody>
                </table>
            </div>
        </div>
    </div></div>
</div>
<div id="cheque-toast" class="alert alert-success shadow" role="status" aria-live="polite"></div>
@endsection
@push('script')
<script src="{{ asset('js/finance-bank-linked-history.js') }}?v=1"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
$(function () {
    'use strict';
    var currentPage=1, listRequest=null, saveBusy=false, searchTimer=null, listSeq=0;
    var $form=$('#cheque-intake-form'), $create=$('#cheque-create-modal');
    var bankEditUrl=@json(route('finance.bank-management.edit',['method'=>'cheque','id'=>'__SOURCE_ID__']));
    var bankUpdateUrl=@json(route('finance.bank-management.update',['method'=>'cheque','id'=>'__SOURCE_ID__']));
    var bankDeleteUrl=@json(route('finance.bank-management.delete',['method'=>'cheque','id'=>'__SOURCE_ID__']));
    var editingChequeId=null,editingChequeReplacement=false,editingChequeCorrection=false;
    var actionUrlTemplate=@json(route('finance.cheques.action',['id'=>'__CHEQUE_ID__']));
    var finalizeUrlTemplate=@json(route('finance.cheques.finalize',['id'=>'__CHEQUE_ID__']));
    var historyUrlTemplate=@json(route('finance.cheques.history',['id'=>'__CHEQUE_ID__']));
 var linkedPrintUrlTemplate=@json(route('finance.bank_source.linked_print',['method'=>'cheque','source'=>'__CHEQUE_ID__']));
    var finalizeBusy=false,finalizeTarget=null;
    var actionBusy=false;
    var actionTarget=null;
    var slipUrlTemplate=@json(route('finance.cheques.slip',['id'=>'__CHEQUE_ID__']));
    function slipUrl(id){return slipUrlTemplate.replace('__CHEQUE_ID__',String(id));}
    $('html,body').addClass('cheque-register-active');
    function fitPage() {
        var $page=$('.cheque-register-page');
        if (!$page.length || !$page.offset()) return;
        // Subtract the real footer height: the document itself must not scroll.
        var footerHeight=$('.main-footer').outerHeight() || 40;
        var available=$(window).height()-$page.offset().top-footerHeight-2;
        $page.css('--cheque-height',Math.max(200,available)+'px');
    }
    fitPage();
    $(window).on('resize.chequeRegister',fitPage);
    function toast(message,error) {
        if (window.toastr && $.isFunction(window.toastr.error)) {
            if (error) window.toastr.error(message); else window.toastr.success(message);
        } else {
            $('#cheque-toast').toggleClass('alert-success',!error).toggleClass('alert-danger',!!error).text(message)
                .stop(true,true).fadeIn(150).delay(3500).fadeOut(200);
        }
    }
    function fieldError($input,message) {
        var $group=$input.closest('.form-group');
        $input.addClass('is-invalid').attr('aria-invalid','true');
        $input.next('.ts-wrapper').addClass('is-invalid');
        if ($input.is('[type=file]')) $('#cheque-upload').addClass('is-invalid');
        $group.find('.cheque-field-error').remove();
        $('<small>').addClass('cheque-field-error').text(message).appendTo($group);
    }
    function clearError($input) {
        $input.removeClass('is-invalid').removeAttr('aria-invalid');
        $input.next('.ts-wrapper').removeClass('is-invalid');
        $input.closest('.form-group').find('.cheque-field-error').remove();
        if ($input.is('[type=file]')) $('#cheque-upload').removeClass('is-invalid');
    }
    function clearErrors() {
        $form.find('.is-invalid').removeClass('is-invalid').removeAttr('aria-invalid');
        $form.find('.ts-wrapper.is-invalid').removeClass('is-invalid');
        $form.find('.cheque-field-error').remove();
        $('#cheque-upload').removeClass('is-invalid');
    }
    function validate() {
        clearErrors();
        var valid=true, first=null;
        $form.find('input[name],select[name],textarea[name]').not('[type=hidden]').each(function () {
            var $f=$(this), val=$.trim(String($f.val()||'')), error='';
            if ($f.prop('required') && !val) error='This field is required.';
            else if (val && $f.prop('validity') && !$f.prop('validity').valid) error=$f.is('[type=number]')?'Enter a valid amount (greater than zero, max 2 decimals).':'Enter a valid value.';
            if (error) { fieldError($f,error);valid=false;if(!first)first=$f; }
        });
        var $amount=$form.find('[name=amount]');
        if (!$amount.hasClass('is-invalid') && !(Number($amount.val())>0)) {
            fieldError($amount,'Enter a valid amount greater than zero.');valid=false;if(!first)first=$amount;
        }
        var $file=$('#cheque-attachment'), files=$file.prop('files');
        if (files && files.length) {
            if (!/\.(jpg|jpeg|png|pdf)$/i.test(files[0].name) || files[0].size>5*1024*1024) {
                fieldError($file,'Only JPG, PNG or PDF up to 5MB is allowed.');
                valid=false;if(!first)first=$('#cheque-upload');
            }
        }
        if(first)first.trigger('focus');
        return valid;
    }
    $form.on('input change','input[name],select[name],textarea[name]',function(){
        if($(this).hasClass('is-invalid'))clearError($(this));
    });
    $('#cheque-attachment').on('change',function(){
        var files=$(this).prop('files');
        $('#cheque-file-name').text(files&&files.length?files[0].name:'No file selected');
    });
    function resetForm() {
        editingChequeId=null;editingChequeReplacement=false;editingChequeCorrection=false;
        $form.find('[name=cheque_number],[name=bank_name]').prop('readonly',false);
  $('#cheque-replacement-reason-wrap').addClass('d-none');
  $('#cheque-replacement-reason').prop('required',false).val('');
        $form.attr('action',@json(route('finance.cheques.store')));
        $('#cheque-create-title').text('Add New Cheque');
        $('#cheque-save').text('Save Cheque');
        $('#cheque-attachment').prop('disabled',false);
        $form.trigger('reset');
        $form.find('[name=received_date]').val(@json(date('Y-m-d')));
        $('#cheque-file-name').text('No file selected');
        clearErrors();
        setTs($('#cheque-direction'),'in');
        setTs($head,'');
        refreshChildren('',false);
        $('#cheque-direction').trigger('change');
    }
    function filters(page) {
        var result={page:page,per_page:$('#cheque-per-page').val()};
        $.each($('#cheque-filter-form').serializeArray(),function(_,item){if(item.value)result[item.name]=item.value;});
        var quick=$.trim($('#cheque-quick-search').val());
        if(quick)result.search=quick;
        $('.cheque-column-filters [data-column]').each(function(){
            var val=$.trim($(this).val());if(val)result[$(this).data('column')]=val;
        });
        return result;
    }
    function row(r,index) {
        var $tr=$('<tr>');
        $('<td>').text(index).appendTo($tr);
        $('<td>').text(r.received_date||'').appendTo($tr);
        $('<td>').addClass('cheque-number').text(r.cheque_number||'').appendTo($tr);
        var direction=(r.direction||'in').toLowerCase()==='out'?'out':'in';
        $('<td>').append($('<span>').addClass('cheque-direction-badge cheque-direction-'+direction)
            .text(direction.toUpperCase()).attr('title',direction==='in'?'Cheque received':'Cheque issued')).appendTo($tr);
        $('<td>').text(r.bank_name||'').appendTo($tr);
        $('<td>').text(r.received_from||'').appendTo($tr);
        $('<td>').text(r.purpose||'').appendTo($tr);
        var amount=Number(r.amount);
        $('<td>').addClass('text-right').text(Number.isFinite(amount)?amount.toLocaleString('en-PK',{minimumFractionDigits:2,maximumFractionDigits:2}):'0.00').appendTo($tr);
        var $statusCell=$('<td>');
        if(r.correction_pending){
            $('<span class="cheque-status-badge cheque-status-correction-pending">')
                .text('Repl. Pending')
                .attr('title','Bank status: '+String(r.status||'—')+'; correction request #'+r.correction_request_id+' is awaiting approval')
                .appendTo($statusCell);
        }else{
            $('<span>').addClass('cheque-status-badge cheque-status-'+(r.status||'received'))
                .text((r.status||'received').replace(/_/g,' ')).appendTo($statusCell);
        }
        $statusCell.appendTo($tr);
  var voucherStatus=String(r.voucher_status||'not_ready');
  $('<td>').append($('<span>').addClass('bm-bank-voucher-status bm-bank-voucher-'+voucherStatus)
    .text(voucherStatus==='not_ready'?'—':voucherStatus.charAt(0).toUpperCase()+voucherStatus.slice(1))
    .attr('title',voucherStatus==='not_ready'?'Bank source not verified':'Voucher allocation: '+voucherStatus))
    .appendTo($tr);
        var $slip=$('<td>').addClass('text-nowrap');
        if(@json(auth()->user()->can('finance cheque print'))) {
        $('<a>').addClass('btn btn-sm btn-outline-success mr-1').attr({
            href:slipUrl(r.id)+'?size=a5&print=1',target:'_blank',rel:'noopener',title:'A5 receipt'
        }).text('A5 Print').appendTo($slip);
        $('<a>').addClass('btn btn-sm btn-outline-primary').attr({
            href:slipUrl(r.id)+'?size=pos80&print=1',target:'_blank',rel:'noopener',title:'POS 80mm receipt'
        }).text('POS 80').appendTo($slip);
        }
        $slip.appendTo($tr);
        var $actions=$('<td>').addClass('blue-actions-cell');
        if(!r.correction_pending && (r.status==='received'||r.status==='issued')) {
            if(@json(auth()->user()->can('finance cheque clear')))
            $('<button type="button">').addClass('btn btn-sm btn-outline-success mr-1 cheque-action')
                .attr('data-id',r.id).attr('data-cheque',r.cheque_number)
                .attr('data-amount',r.amount).attr('data-direction',r.direction||'in').attr('data-kind','clearing').text('Send for Clearing').appendTo($actions);
            if((r.direction||'in')==='in' && @json(auth()->user()->can('finance cheque withdraw'))) {
                $('<button type="button">').addClass('btn btn-sm btn-outline-primary cheque-action')
                    .attr('data-id',r.id).attr('data-cheque',r.cheque_number)
                    .attr('data-amount',r.amount).attr('data-kind','withdrawal').text('Direct Withdrawal').appendTo($actions);
            }
        } else if(!r.correction_pending && r.status==='pending_clearing') {
            var decisionPermissions={cleared:@json(auth()->user()->can('finance cheque clear')),returned:@json(auth()->user()->can('finance cheque return')),rejected:@json(auth()->user()->can('finance cheque reject'))};
            $.each([['cleared','Mark Cleared','success'],['returned','Returned / Bounced','warning'],['rejected','Rejected / Memo','danger']],function(_,item){
                if(!decisionPermissions[item[0]])return;
                $('<button type="button">').addClass('btn btn-sm btn-outline-'+item[2]+' mr-1 cheque-finalize')
                    .attr({'data-id':r.id,'data-cheque':r.cheque_number,'data-amount':r.amount,'data-direction':r.direction||'in','data-decision':item[0]})
                    .text(item[1]).appendTo($actions);
            });
        }
        if(!r.correction_pending && @json(auth()->user()->can('finance cheque edit')) &&
            !@json(auth()->user()->can('finance cheque correct')) &&
            (r.status==='received'||r.status==='issued') && Number(r.linked_voucher_count||0)===0){
            $('<button type="button">').addClass('btn btn-sm btn-outline-primary mr-1 cheque-edit-source')
             .attr('data-id',r.id).text(r.status==='cleared'?'Replace':'Edit').appendTo($actions);
        }
        if(!r.correction_pending && @json(auth()->user()->can('finance cheque correct'))) {
            $('<button type="button" class="btn btn-sm btn-outline-info mr-1 cheque-correct-source">')
                .attr('data-id',r.id).text(Number(r.linked_voucher_count||0)>0?'Replace & Reverify':'Edit').appendTo($actions);
        }
        if(!r.correction_pending && @json(auth()->user()->can('finance cheque delete')) &&
          (r.status==='received'||r.status==='issued'||
           (r.status==='cleared' && @json(auth()->user()->can('finance cheque delete')) &&
            @json(\App\Services\Finance\VoucherApproverAccess::isSuperAdmin(auth()->user()))))){
            $('<button type="button">').addClass('btn btn-sm btn-outline-danger mr-1 cheque-delete-source')
             .attr('data-id',r.id).text('Delete').appendTo($actions);
        }
        if(@json(auth()->user()->can('finance cheque history')) && Number(r.linked_voucher_count||0)>0){
            $('<button type="button">').addClass('btn btn-sm btn-outline-primary cheque-history mr-1')
                .attr({'data-id':r.id,'data-cheque':r.cheque_number,'title':'Open linked voucher allocation history'})
                .text('Vouchers ('+Number(r.linked_voucher_count)+')').appendTo($actions);
        }
        if(@json(auth()->user()->can('finance cheque history')))
        $('<button type="button">').addClass('btn btn-sm btn-outline-secondary cheque-history')
            .attr({'data-id':r.id,'data-cheque':r.cheque_number}).text('History').appendTo($actions);
        $actions.appendTo($tr);
        return $tr;
    }
    function pagination(data){
  var $nav=$('#cheque-pagination').removeClass('btn-group btn-group-sm');
  var page=Math.max(1,Number(data.current_page)||1);
  var length=Math.max(1,Number(data.per_page)||25);
  $.blueVoucherPagination.render({
    container:$nav,summary:'#cheque-count',total:Number(data.total)||0,
    length:length,start:(page-1)*length,
    buttonClass:'dv-page-btn fvc-page-btn',
    onPage:function(start){load(Math.floor(start/length)+1);}
  });
 }
     function showChequeSummary(summary) {
        if(!summary){$('#cheque-live-summary .cheque-kpi-value').text('—');$('#cheque-live-summary .cheque-kpi-count').text('Unavailable');return;}
        function fmt(value){return 'Rs '+Number(value||0).toLocaleString('en-PK',{minimumFractionDigits:2,maximumFractionDigits:2});}
        $.each([
            ['total',summary.amount,summary.count],
            ['cleared',summary.cleared_amount,summary.cleared_count],
            ['pending',summary.pending_amount,summary.pending_count],
            ['exception',summary.exception_amount,summary.exception_count]
        ],function(_,entry){
            $('#cheque-kpi-'+entry[0]).text(fmt(entry[1]));
            $('#cheque-kpi-'+entry[0]+'-count').text(Number(entry[2]||0).toLocaleString('en-PK')+' records');
        });
   var incomplete=Number(summary.voucher_incomplete_count||0);
   $('#cheque-kpi-voucher-incomplete').text(incomplete.toLocaleString('en-PK'));
   $('#cheque-kpi-voucher-incomplete-count').text('Pending '+Number(summary.voucher_pending_count||0)+' · Partial '+Number(summary.voucher_partial_count||0));
   $('#cheque-kpi-voucher-box').toggleClass('is-incomplete',incomplete>0).toggleClass('is-complete',incomplete===0);
    }
    function load(page) {
        currentPage=page;
        var seq=++listSeq;
        if(listRequest)listRequest.abort();
        $.blueTableSkeleton.show($('#cheque-table-body'),{rows:10,columns:12,tone:'credit'});
        $('#cheque-count').text('Loading records...');
        $('#cheque-live-summary .cheque-kpi-count').text('Updating...');
        $('#cheque-pagination').empty();
        listRequest=$.ajax({url:@json(route('finance.cheques.data')),method:'GET',data:filters(page),dataType:'json'})
        .done(function(data){
            if(seq!==listSeq)return;
            $.blueTableSkeleton.clear($('#cheque-table-body'));
            showChequeSummary(data.summary);
            $.blueActionMenu.close();
            var $body=$('#cheque-table-body').empty();
            $.each(data.data||[],function(i,r){$body.append(row(r,((data.current_page-1)*data.per_page)+i+1));});
            if(!(data.data||[]).length)$body.append($('<tr>').append($('<td colspan="12" class="text-center text-muted py-4">').text('No matching cheques found.')));
            $.blueActionMenu.enhance($('#cheque-table-body > tr > td.blue-actions-cell'));
            pagination(data);
        }).fail(function(xhr,status){
            if(status==='abort'||seq!==listSeq)return;
            $.blueTableSkeleton.clear($('#cheque-table-body'));
            $('#cheque-table-body').empty().append($('<tr>').append($('<td colspan="12" class="text-center text-danger py-4">').text('Unable to load cheque records.')));
            $('#cheque-count').text('Could not load records');
            showChequeSummary(null);
            toast('Cheque list could not be loaded.',true);
        });
    }
    $('#cheque-add-btn').on('click',function(){resetForm();$('#bank-linked-correct-button').remove();$create.modal('show');});
    
  (function(){
    var $canonical=$('.cheque-column-filters [data-column="voucher_status"]');
    var $visible=$('#cheque-voucher-status-visible');
    var $trigger=$('#cheque-voucher-status-trigger');
    var $popup=null;
    $visible.on('change',function(){
      $canonical.val(this.value).trigger('change');
      if($popup)$popup.find('select').val(this.value);
      $trigger.toggleClass('is-active',!!this.value);
    });
    function closePopup(){if($popup){$popup.remove();$popup=null;}$trigger.attr('aria-expanded','false');}
    $trigger.on('click',function(event){
      event.preventDefault();event.stopPropagation();
      if($popup){closePopup();return;}
      $popup=$('<div>',{'class':'bm-voucher-status-popup',role:'dialog','aria-label':'Filter Voucher Status'}).append($('<label>',{text:'Voucher Status'}));
      var $select=$('<select>',{'aria-label':'Voucher Status options','class':'form-control form-control-sm'});
      $.each([['','All'],['pending','Pending'],['partial','Partial'],['completed','Completed']],function(_,entry){$select.append($('<option>',{value:entry[0],text:entry[1]}));});
      $select.val($visible.val()).on('change',function(){$visible.val(this.value).trigger('change');closePopup();});
      $popup.append($select).appendTo('body');
      var rect=$trigger[0].getBoundingClientRect();
      $popup.css({top:Math.max(8,Math.min(rect.bottom+4,window.innerHeight-100))+'px',left:Math.max(8,Math.min(rect.left,window.innerWidth-214))+'px'});
      $trigger.attr('aria-expanded','true');$select.trigger('focus');
    });
    $(document).on('mousedown.bmchequeVoucherFilter',function(e){if(!$(e.target).closest('.bm-voucher-status-popup,#cheque-voucher-status-trigger').length)closePopup();})
      .on('keydown.bmchequeVoucherFilter',function(e){if(e.key==='Escape')closePopup();});
    $canonical.on('change',function(){$visible.val(this.value);$trigger.toggleClass('is-active',!!this.value);});
  })();
$('#cheque-filter-form').on('submit',function(e){e.preventDefault();load(1);});
    $('#cheque-reset').on('click',function(){
        $('#cheque-filter-form').trigger('reset');
        setTs($('#cheque-customer'),'');
        setTs($('#cheque-direction-filter'),'');
        setTs($('#cheque-status'),'');
        $('#cheque-link-filter').val('');
        $('#cheque-quick-search').val('');
        $('.cheque-column-filters [data-column]').val('');
   $('#cheque-voucher-status-visible').val('');
        load(1);
    });
    $('#cheque-per-page').on('change',function(){load(1);});
    $('#cheque-quick-search,.cheque-column-filters [data-column]').on('input',function(){clearTimeout(searchTimer);searchTimer=setTimeout(function(){load(1);},300);});
    // Reuse the same SweetAlert2 dialogs as the CR voucher. Keep the cheque form open behind them.
    $form.on('submit',function(e){
        e.preventDefault();
        if(saveBusy) return;
        if(!validate()) {
            if($.isFunction(window.Swal && window.Swal.fire)) {
                window.Swal.fire({icon:'warning',title:'Validation error',text:'Please correct the highlighted fields.'});
            }
            return;
        }
        if(editingChequeCorrection){
            var reason=$.trim($('#cheque-replacement-reason').val());
            if(reason.length<3 || reason.length>500){toast('Correction reason must be 3–500 characters.',true);return;}
            var chosen=$.grep(mappingOptions,function(item){
                return String(item.head_id)===String($('#cheque-head-account').val())
                    && String(item.subhead_id)===String($('#cheque-child-account').val());
            })[0];
            if(!chosen){toast('Select a valid project account.',true);return;}
            var changes={};
            $.each(['cheque_number','bank_name','direction','cheque_title','cheque_date',
                'received_date','amount','branch','received_from','purpose'],function(_,field){
                changes[field]=$form.find('[name="'+field+'"]').val();
            });
            changes.account_mapping_id=chosen.id;
            $(document).trigger('bank-source-reissue-submit',[{
                method:'cheque',id:editingChequeId,changes:changes,reason:reason,
                modalSelector:'#cheque-create-modal',reloadSelector:'#cheque-filter-form'
            }]);
            return;
        }
        if(editingChequeReplacement){
            var reason=$.trim($('#cheque-replacement-reason').val());
            if(reason.length<3 || reason.length>500){
                $('#cheque-replacement-reason').addClass('is-invalid').trigger('focus');
                toast('Replacement reason must be 3–500 characters.',true);
                return;
            }
            $('#cheque-replacement-reason').removeClass('is-invalid');
        }
        if(!window.Swal || !$.isFunction(window.Swal.fire)) {
            toast('Confirmation dialog is unavailable. Please reload the page.',true);
            return;
        }
        window.Swal.fire({
            icon:'question',
            title:'Confirm Cheque Receiving',
            text:editingChequeReplacement
                ?'Original linked vouchers will be voided; a NEW cheque reference must complete bank clearance again.'
                :(editingChequeId?'Update this unlinked cheque?':'Save this cheque receiving record?'),
            showCancelButton:true,
            confirmButtonText:'Yes, Save Cheque',
            cancelButtonText:'Cancel',
            confirmButtonColor:'#168348',
            allowOutsideClick:false
        }).then(function(result){
            if(!result.isConfirmed || saveBusy) return;
            saveBusy=true;
            $('#cheque-save').prop('disabled',true);
            var payload=new FormData($form[0]);
            if(editingChequeId){
                payload.append('_method','PUT');
                if(editingChequeReplacement)payload.set('reason',$.trim($('#cheque-replacement-reason').val()));
                var selected=$.grep(mappingOptions,function(item){
                    return String(item.head_id)===String($('#cheque-head-account').val())
                        && String(item.subhead_id)===String($('#cheque-child-account').val());
                })[0];
                if(!selected){toast('Select a valid project account.',true);saveBusy=false;$('#cheque-save').prop('disabled',false);return;}
                payload.set('account_mapping_id',String(selected.id));
            }
            $.ajax({
                url:$form.attr('action'),method:'POST',data:payload,
                processData:false,contentType:false,dataType:'json',headers:{Accept:'application/json'}
            }).done(function(data){
                toast(data.message||'Cheque saved successfully.',false);
                // Leave the modal visible behind the SweetAlert popup.
                window.Swal.fire({icon:'success',title:'Cheque Saved Successfully',
                    text:data.message||'Cheque received.',confirmButtonText:'OK'}).then(function(){
                    $create.modal('hide');
                    resetForm();
                });
                load(1);
            }).fail(function(xhr){
                var msg='Unable to save cheque. Please try again.';
                if(xhr.status===419) msg='Session expired. Refresh and try again.';
                else if(xhr.status===403) msg='You do not have permission to create cheques.';
                else if(xhr.responseJSON) {
                    msg=xhr.responseJSON.message||msg;
                    if(xhr.responseJSON.errors) $.each(xhr.responseJSON.errors,function(name,messages){
                        var $field=$form.find('[name="'+name+'"]');
                        if($field.length) fieldError($field,messages[0]||msg);
                        msg=messages[0]||msg;
                    });
                }
                toast(msg,true);
                window.Swal.fire({icon:'error',title:'Cheque Not Saved',text:msg,confirmButtonText:'OK'});
            }).always(function(){
                saveBusy=false;
                $('#cheque-save').prop('disabled',false);
            });
        });
    });
    // CR Voucher project mapping. Child selection resolves its Head automatically.
    var mappingOptions=@json($accountMappings);
    var $head=$('#cheque-head-account'),$child=$('#cheque-child-account');
    function initChequeTomSelects() {
        if (typeof window.TomSelect === 'undefined') {
            toast('TomSelect is unavailable; reload the page.',true);
            return;
        }
        $('#cheque-filter-form select,#cheque-per-page,#cheque-intake-form select,#cheque-action-form select').each(function(){
            if(this.tomselect)return;
            var el=this;
            // Keep modal menus inside the modal, otherwise Bootstrap's focus trap
            // blocks the searchable input when the dropdown is appended to body.
            new TomSelect(this,{
                persist:false,create:false,maxItems:1,allowEmptyOption:true,
                onChange:function(){ $(el).trigger('change'); }
            });
        });
    }
    function setTs($el,value) {
        var ts=$el[0]&&$el[0].tomselect;
        if(ts)ts.setValue(String(value||''),true);
        else $el.val(String(value||''));
    }
    function refreshChildren(headId,keep){
        var old=keep?String($child.val()||''):'';
        var ts=$child[0]&&$child[0].tomselect;
        if(ts){ts.clear(true);ts.clearOptions();}
        $child.empty().append($('<option>').val('').text('Select Child Account'));
        if(ts)ts.addOption({value:'',text:'Select Child Account'});
        $.each(mappingOptions,function(_,item){
            if(!headId||String(item.head_id)===String(headId)){
                var label=item.subhead_name+' — '+item.head_name;
                $child.append($('<option>').val(String(item.subhead_id)).text(label));
                if(ts)ts.addOption({value:String(item.subhead_id),text:label});
            }
        });
        var valid=old&&$child.find('option').filter(function(){return $(this).val()===old;}).length;
        setTs($child,valid?old:'');
        if(ts)ts.refreshOptions(false);
    }
    $head.on('change',function(){
        if($head.data('syncing'))return;
        refreshChildren($head.val(),false);
    });
    $child.on('change',function(){
        var child=$child.val();if(!child)return;
        var matches=$.grep(mappingOptions,function(x){return String(x.subhead_id)===String(child);});
        if(!matches.length)return;
        var current=$.grep(matches,function(x){return String(x.head_id)===String($head.val());})[0]||matches[0];
        if(String($head.val())!==String(current.head_id)){
            $head.data('syncing',true);
            setTs($head,current.head_id);
            $head.removeData('syncing');
            refreshChildren(current.head_id,true);
            setTs($child,child);
        }
    });
    $('#cheque-direction').on('change',function(){
        $form.find('[name=received_from]').closest('.form-group').find('label')
            .text($(this).val()==='out'?'Issued To *':'Received From *');
    });
    initChequeTomSelects();
    $('#cheque-table-body').on('click','.cheque-edit-source,.cheque-correct-source',function(){
        var correctionMode=$(this).hasClass('cheque-correct-source');
        var id=String($(this).attr('data-id'));
        $.ajax({url:bankEditUrl.replace('__SOURCE_ID__',id),dataType:'json'})
         .done(function(response){
            if(!response.cascade_impact||!response.cascade_impact.can_edit_directly){
                if(!correctionMode && !(response.cascade_impact &&
                    (response.cascade_impact.requires_cascade || response.data.status==='cleared') &&
                    @json(\App\Services\Finance\VoucherApproverAccess::isSuperAdmin(auth()->user())))){
                    toast(response.cascade_impact&&response.cascade_impact.reason||'Source is linked or verified.',true);return;
                }
            }
            resetForm();editingChequeId=id;editingChequeCorrection=correctionMode;
            var record=response.data;
            editingChequeReplacement=!correctionMode && (!!response.cascade_impact.requires_cascade || record.status==='cleared');
  $('#cheque-replacement-reason-wrap').toggleClass('d-none',!(editingChequeReplacement||editingChequeCorrection));
  $('#cheque-replacement-reason-wrap label').text(editingChequeCorrection?'Reason for updating or replacing this cheque *':'Reason for replacing linked/verified cheque *');
  $('#cheque-replacement-reason').prop('required',editingChequeReplacement||editingChequeCorrection);
    $('#cheque-replacement-reason').attr('placeholder',editingChequeCorrection
      ? 'Explain correction. Linked cheques require a NEW cheque number / bank reference and fresh bank clearance.'
      : 'Explain why this verified instrument must be genuinely replaced.');
            $form.attr('action',bankUpdateUrl.replace('__SOURCE_ID__',id));
            $('#cheque-create-title').text(editingChequeCorrection?'Edit / Replace Cheque':(editingChequeReplacement?'Replace Cleared Linked Cheque':'Edit Cheque'));
            $form.find('[name=cheque_number],[name=bank_name]').prop('readonly',false);
            $('#cheque-save').text(editingChequeCorrection?'Review Update / Reverify':(editingChequeReplacement?'Replace & Reverify':'Update Cheque'));
            // Keep TomSelect enabled for validation; verified direction is enforced by the backend.
            $('#cheque-attachment').prop('disabled',true);

            $.each(['cheque_number','cheque_title','cheque_date','received_date','amount','bank_name',
                'branch','received_from','purpose'],function(_,field){
                $form.find('[name="'+field+'"]').val(record[field]||'');
            });
            setTs($('#cheque-direction'),record.direction);
            var mapping=$.grep(mappingOptions,function(item){return Number(item.id)===Number(record.account_mapping_id);})[0];
            if(mapping){
                setTs($head,mapping.head_id);refreshChildren(mapping.head_id,false);
                setTs($child,mapping.subhead_id);
            }
            $create.modal('show');
         }).fail(function(xhr){toast(xhr.responseJSON&&xhr.responseJSON.message||'Unable to open cheque editor.',true);});
    });
    $('#cheque-table-body').on('click','.cheque-delete-source',function(){
        var id=String($(this).attr('data-id'));
        if(!window.Swal)return;
        window.Swal.fire({title:'Withdraw Cheque Source?',text:'Linked voucher postings will be voided and their allocations released in one transaction. Bank evidence remains.',
            input:'textarea',inputPlaceholder:'Reason (3–500 characters)',showCancelButton:true,
            confirmButtonText:'Withdraw',confirmButtonColor:'#d33',inputValidator:function(value){
                if(!value||value.trim().length<3)return 'Enter a reason of at least 3 characters.';
            }}).then(function(result){
                if(!result.isConfirmed)return;
                $.ajax({url:bankDeleteUrl.replace('__SOURCE_ID__',id),method:'DELETE',
                    data:{_token:$form.find('[name="_token"]').val(),reason:result.value},dataType:'json'})
                .done(function(data){toast(data.message||'Cheque source withdrawn.',false);load(1);})
                .fail(function(xhr){toast(xhr.responseJSON&&xhr.responseJSON.message||'Cheque withdrawal blocked.',true);});
            });
        });
    // Bank-clearing / direct-withdrawal workflows. No accounting postings are made here.
    @if(auth()->user()->can('finance cheque clear') || auth()->user()->can('finance cheque withdraw') || auth()->user()->can('finance cheque return') || auth()->user()->can('finance cheque reject'))
    $('#cheque-table-body').on('click','.cheque-action',function(){
        var $button=$(this),kind=$button.attr('data-kind');
        actionTarget={id:$button.attr('data-id'),kind:kind};
        var $modal=$('#cheque-action-modal'),$form=$('#cheque-action-form');
        $form.trigger('reset');
        var bankTs=$('#cheque-action-bank-account')[0]&&$('#cheque-action-bank-account')[0].tomselect;
        if(bankTs)bankTs.clear(true);
        $('#cheque-action-errors').empty();
        $('#cheque-action-kind').val(kind);
        $('#cheque-action-title').text(kind==='clearing'?'Send Cheque for Bank Clearing':'Direct Bank Withdrawal');
        $('#cheque-action-number').text($button.attr('data-cheque'));
        $('#cheque-action-amount').val(Number($button.attr('data-amount')).toLocaleString('en-PK',{minimumFractionDigits:2,maximumFractionDigits:2}));
        $('#cheque-action-date').val(@json(date('Y-m-d')));
        var incoming=($button.attr('data-direction')||'in')!=='out';
        actionTarget.direction=incoming?'in':'out';
        $('#cheque-clearing-account-group').toggle(kind==='clearing'&&incoming);
        var bankSelect=$('#cheque-action-bank-account');
        var bankDisabled=kind!=='clearing'||!incoming;
        bankSelect.prop('disabled',bankDisabled);
        if(bankSelect[0]&&bankSelect[0].tomselect){
            if(bankDisabled)bankSelect[0].tomselect.disable();
            else bankSelect[0].tomselect.enable();
        }
        $('.cheque-withdrawal-only,#cheque-action-bank-name-group,#cheque-action-branch-group').toggle(kind==='withdrawal');
        $modal.modal('show');
    });
    $('#cheque-action-form').on('submit',function(e){
        e.preventDefault();
        if(actionBusy || !actionTarget)return;
        var $form=$(this),kind=actionTarget.kind;
        var bankId=$('#cheque-action-bank-account').val(),date=$('#cheque-action-date').val();
        var bankName=$.trim($('#cheque-action-bank-name').val()),collector=$.trim($('#cheque-action-collector').val());
        var errors=[];
        if(!date)errors.push('Action date is required.');
        if(kind==='clearing'&&actionTarget.direction==='in'&&!bankId)errors.push('Select the receiving bank account.');
        if(kind==='withdrawal'&&!bankName)errors.push('Bank name is required.');
        if(kind==='withdrawal'&&!collector)errors.push('Collector name is required.');
        if(errors.length){$('#cheque-action-errors').text(errors.join(' '));return;}
        if(!window.Swal || !$.isFunction(window.Swal.fire)){toast('Confirmation dialog unavailable.',true);return;}
        window.Swal.fire({
            icon:'warning',title:'Confirm Cheque Action',
            text:kind==='clearing'?'Submit this cheque for bank clearing? It will remain unposted until clearance is verified.':'Confirm this cheque was withdrawn directly from the bank? This records withdrawal but does not post an accounting voucher.',
            showCancelButton:true,confirmButtonText:'Yes, Confirm',cancelButtonText:'Cancel',confirmButtonColor:'#168348'
        }).then(function(result){
            if(!result.isConfirmed || actionBusy)return;
            actionBusy=true;
            $('#cheque-action-submit').prop('disabled',true);
            $.ajax({
                url:actionUrlTemplate.replace('__CHEQUE_ID__',String(actionTarget.id)),
                method:'POST',data:$form.serialize(),dataType:'json',headers:{Accept:'application/json'}
            }).done(function(data){
                $('#cheque-action-modal').modal('hide');
                toast(data.message||'Cheque status updated.',false);
                load(1);
                window.Swal.fire({icon:'success',title:'Action Recorded',text:data.message||'Cheque updated.'});
            }).fail(function(xhr){
                var message=xhr.responseJSON&&xhr.responseJSON.message?xhr.responseJSON.message:'Unable to update cheque.';
                if(xhr.responseJSON&&xhr.responseJSON.errors){
                    $.each(xhr.responseJSON.errors,function(_,messages){message=messages[0]||message;return false;});
                }
                $('#cheque-action-errors').text(message);
                toast(message,true);
                window.Swal.fire({icon:'error',title:'Action Not Saved',text:message});
            }).always(function(){actionBusy=false;$('#cheque-action-submit').prop('disabled',false);});
        });
    });
    @endif
    // Milestone 01.4 — history, mandatory bank verification and terminal status decisions.
    $('#cheque-table-body').on('click','.cheque-history',function(){
        var id=$(this).attr('data-id'), number=$(this).attr('data-cheque');
        $('#cheque-history-heading').text('Cheque #'+number);
        var $body=$('#cheque-history-rows').empty();
        $.bankLinkedHistory.loading($('#cheque-linked-voucher-rows'));
        $('<tr>').append($('<td colspan="5">').text('Loading history...')).appendTo($body);
        $('#cheque-linked-vouchers-print').attr('href',linkedPrintUrlTemplate.replace('__CHEQUE_ID__',encodeURIComponent(id)));
        $('#cheque-history-modal').modal('show');
        $.ajax({url:historyUrlTemplate.replace('__CHEQUE_ID__',id),dataType:'json'}).done(function(result){
            $body.empty();
            $.bankLinkedHistory.render($('#cheque-linked-voucher-rows'),result.linked_vouchers||[]);
            var impact=result.cascade_impact||{};
            $('#cheque-cascade-impact').removeClass('alert-light alert-success alert-warning')
                .addClass(impact.can_edit_directly?'alert-success':'alert-warning')
                .text(impact.reason||'The linked-voucher correction impact could not be verified.');

            var events=result.events||[];
            if(!events.length){
                $('<tr>').append($('<td colspan="5">').text('Cheque received. No bank lifecycle actions recorded yet.')).appendTo($body);
            }
            $.each(events,function(_,e){
                var $row=$('<tr>');
                $('<td>').text((e.created_at||e.action_date)+' / '+(e.actor_name||'User #'+e.actor_id)).appendTo($row);
                $('<td>').text(e.action||'').appendTo($row);
                $('<td>').text((e.from_status||'')+' → '+(e.to_status||'')).appendTo($row);
                $('<td>').text([e.bank_name,e.bank_statement_reference].filter(Boolean).join(' / ')).appendTo($row);
                var $details=$('<td>');
                $details.text([e.reason,e.remarks,e.verification_confirmed_at?'Bank verified: '+e.verification_confirmed_at:''].filter(Boolean).join(' | '));
                if(e.has_memo&&e.memo_url) $('<a>').addClass('d-block').attr({href:e.memo_url,target:'_blank',rel:'noopener'}).text('Download Bank Memo').appendTo($details);
                $details.appendTo($row);$body.append($row);
            });
        }).fail(function(){
            $.bankLinkedHistory.failed($('#cheque-linked-voucher-rows'));
            $body.empty().append($('<tr>').append($('<td colspan="5" class="text-danger">').text('Could not load cheque history.')));
        });
    });
    @if(auth()->user()->can('finance cheque clear') || auth()->user()->can('finance cheque return') || auth()->user()->can('finance cheque reject'))
    $('#cheque-table-body').on('click','.cheque-finalize',function(){
        var $btn=$(this),decision=$btn.attr('data-decision');
        finalizeTarget={id:$btn.attr('data-id'),decision:decision};
        $('#cheque-finalize-form').trigger('reset');
        $('#cheque-finalize-errors').empty();
        $('#cheque-finalize-decision').val(decision);
        var direction=$btn.attr('data-direction')||'in';
        $('#cheque-finalize-verification-message').text(direction==='out'
            ?'Outgoing cheque ki bank statement debit entry verify karein. Bank se amount deduct hua ho, tab confirm karein.'
            :'Incoming cheque ki bank statement credit entry verify karein. Bank mein amount receive hua ho, tab confirm karein.');
        $('#cheque-finalize-date').val(@json(date('Y-m-d')));
        $('#cheque-finalize-number').text($btn.attr('data-cheque'));
        $('#cheque-finalize-amount').text(Number($btn.attr('data-amount')).toLocaleString('en-PK',{minimumFractionDigits:2,maximumFractionDigits:2}));
        $('#cheque-finalize-cleared').toggle(decision==='cleared');
        $('#cheque-finalize-rejected').toggle(decision!=='cleared');
        $('#cheque-finalize-save').text(decision==='cleared'?'Verify and Mark Cleared':(decision==='returned'?'Mark Returned / Bounced':'Mark Rejected / Memo'));
        $('#cheque-finalize-modal').modal('show');
    });
    $('#cheque-finalize-form').on('submit',function(e){
        e.preventDefault();
        if(!finalizeTarget||finalizeBusy)return;
        var decision=finalizeTarget.decision,errors=[];
        if(!$('#cheque-finalize-date').val())errors.push('Decision date is required.');
        if(decision==='cleared'){
            if(!$.trim($('#cheque-finalize-reference').val()))errors.push('Bank statement reference is required.');
            if(!$('#cheque-finalize-verified').prop('checked'))errors.push('Bank statement verification is required.');
        }else{
            if(!$.trim($('#cheque-finalize-reason').val()))errors.push('Return/rejection reason is required.');
            var files=$('#cheque-finalize-memo').prop('files');
            if(!files||!files.length)errors.push('Bank memo attachment is required.');
            else if(files[0].size>5*1024*1024||!/\.(pdf|jpe?g|png)$/i.test(files[0].name))errors.push('Bank memo must be PDF/JPG/PNG under 5 MB.');
        }
        if(errors.length){$('#cheque-finalize-errors').text(errors.join(' '));return;}
        if(!window.Swal||!$.isFunction(window.Swal.fire)){toast('Confirmation dialog unavailable.',true);return;}
        window.Swal.fire({
            icon:decision==='cleared'?'warning':'question',
            title:decision==='cleared'?'Bank Statement Verification':'Confirm Cheque Decision',
            text:decision==='cleared'
                ?$('#cheque-finalize-verification-message').text()
                :'Confirm cheque status as '+decision+'? The original cheque amount will remain unchanged.',
            showCancelButton:true,confirmButtonText:decision==='cleared'?'OK – Confirm Cheque Cleared':'Yes, Confirm',
            cancelButtonText:decision==='cleared'?'Cancel – Do Not Confirm':'Cancel',
            confirmButtonColor:'#168348',allowOutsideClick:false
        }).then(function(result){
            if(!result.isConfirmed||finalizeBusy)return;
            finalizeBusy=true;
            $('#cheque-finalize-save').prop('disabled',true);
            var formData=new FormData($('#cheque-finalize-form')[0]);
            $.ajax({
                url:finalizeUrlTemplate.replace('__CHEQUE_ID__',String(finalizeTarget.id)),
                method:'POST',data:formData,processData:false,contentType:false,
                dataType:'json',headers:{Accept:'application/json'}
            }).done(function(response){
                toast(response.message||'Cheque status updated.',false);
                $('#cheque-finalize-modal').modal('hide');
                load(1);
                window.Swal.fire({icon:'success',title:'Cheque Status Updated',text:response.message||'Saved'});
            }).fail(function(xhr){
                var msg=xhr.responseJSON&&xhr.responseJSON.message?xhr.responseJSON.message:'Unable to finalize cheque.';
                if(xhr.responseJSON&&xhr.responseJSON.errors)$.each(xhr.responseJSON.errors,function(_,messages){msg=messages[0]||msg;return false;});
                $('#cheque-finalize-errors').text(msg);
                toast(msg,true);
                window.Swal.fire({icon:'error',title:'Cheque Not Updated',text:msg});
            }).always(function(){finalizeBusy=false;$('#cheque-finalize-save').prop('disabled',false);});
        });
    });
    @endif
    load(1);
});
</script>
@include('admin.finance.voucher.bank_linked_correction_script')
@endpush
