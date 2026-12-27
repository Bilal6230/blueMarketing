@extends('admin.layouts.master')
@section('title','Online Transaction Management')
@section('content')
<style>
html.online-page-active,body.online-page-active{height:100%;overflow:hidden!important}
body.online-page-active .main-footer{position:fixed!important;bottom:0;left:0;right:0;z-index:10;margin-bottom:0!important}
.main-content.page-content:has(> .online-register-page){height:auto!important;min-height:0!important;max-height:none!important;overflow:hidden!important;padding:0!important;margin-bottom:0!important}
.online-register-page{--online-green:var(--bm-success);--online-border:#b9e1c6;height:var(--online-height,calc(100dvh - 165px));max-height:var(--online-height,calc(100dvh - 165px));min-height:0;display:flex;flex-direction:column;overflow:hidden}
.online-register-page>.container-fluid{display:flex;flex-direction:column;flex:1;min-height:0}
.online-heading{background:#eaf7ee;border-bottom:2px solid var(--online-green);padding:12px 15px;flex-shrink:0}
.online-heading h4{font-size:var(--bm-font-lg);font-weight:700;color:#087a38}
.online-filter,.online-table{border:1px solid var(--online-border);border-top:3px solid var(--online-green);border-radius:12px;background:white;padding:12px;margin-bottom:9px}
.online-filter{flex-shrink:0}
.online-live-summary{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:8px;flex-shrink:0;margin-bottom:9px}
.online-live-summary .online-kpi{min-width:0;background:#fff;border:1px solid var(--online-border);border-left:3px solid var(--bm-success);border-radius:8px;padding:6px 10px}
.online-live-summary .online-kpi-title{display:block;font-size:12px;color:#536271;font-weight:700}
.online-live-summary .online-kpi-value{display:block;font-size:15px;color:#174b31;font-weight:700;overflow-wrap:anywhere}
.online-live-summary .online-kpi-count{display:block;font-size:11px;color:#607080}
@media(max-width:850px){.online-live-summary{grid-template-columns:repeat(2,minmax(0,1fr))}.online-live-summary .online-kpi{padding:4px 7px}}

.online-filter-row{display:grid;grid-template-columns:repeat(2,minmax(0,1fr)) minmax(0,1.2fr) repeat(2,minmax(0,.9fr)) minmax(0,1.2fr) auto;gap:10px;align-items:end}
.online-filter-row>div{min-width:0}
.online-filter label{display:block;font-size:var(--bm-font-sm);font-weight:700;margin-bottom:5px}
.online-filter-actions{display:flex;gap:5px;align-items:end;height:31px;white-space:nowrap}
.online-table{flex:1;min-height:0;display:flex;flex-direction:column;margin-bottom:0}
.online-table>.table-responsive{flex:1;min-height:80px;overflow:auto}
.online-table>.d-flex:last-child{flex-shrink:0}
.online-table .table{margin-bottom:0}
.online-table thead th{position:sticky;top:0;z-index:1;background:var(--bm-panel-tint);border-bottom:2px solid var(--bm-success);white-space:nowrap}
.online-table thead .online-column-filters th{top:32px;background:var(--bm-panel-tint);z-index:2;padding:4px}
.online-table thead .online-column-filters input,.online-table thead .online-column-filters select{display:block;width:100%;min-width:74px;height:27px!important;min-height:27px!important;max-height:27px!important;font-size:var(--bm-font-xs);padding:3px 5px;line-height:18px;margin:0;box-sizing:border-box}
.online-table thead .online-column-filters th{height:36px!important;max-height:36px!important;vertical-align:middle!important}
.online-table thead .online-column-filters select.online-native-column-select{appearance:auto!important;-webkit-appearance:menulist!important;background:white!important;cursor:pointer}
.online-table thead .online-column-filters .ts-wrapper{display:none!important}
.online-table thead .online-column-filters th:nth-child(2){min-width:126px}
.online-table thead .online-column-filters th:nth-child(3){min-width:110px}
.online-table thead .online-column-filters th:nth-child(5),.online-table thead .online-column-filters th:nth-child(6),.online-table thead .online-column-filters th:nth-child(7),.online-table thead .online-column-filters th:nth-child(8){min-width:145px}
.online-table thead .online-column-filters th:nth-child(9){min-width:95px}
.online-table td{vertical-align:middle}
.online-table thead th:last-child{width:72px;min-width:72px;text-align:center}
.online-table tbody tr:nth-child(even){background:#f7fbf8}
.online-ref{font-weight:700;color:#087a38}
.online-badge{display:inline-block;padding:3px 7px;border-radius:4px;font-size:var(--bm-font-xs);font-weight:700}
.online-receipt{background:#e0f4e9;color:#087139;border:1px solid #96d3ae}
.online-payment{background:#ffebdd;color:#995000;border:1px solid #f0bc93}
.online-pending{background:#6c757d;color:white}
.online-confirmed{background:var(--bm-success);color:white}
.online-register-page .ts-wrapper{width:100%;min-width:0}
.online-register-page .ts-control{min-height:31px;border-radius:4px;padding:4px 9px;font-size:var(--bm-font-sm)}
#online-entry-modal .ts-wrapper{width:100%;min-width:0}
#online-entry-modal .ts-control{min-height:31px;border-radius:4px;padding:4px 9px;font-size:var(--bm-font-md)}
.online-register-page select.tomselected,#online-entry-modal select.tomselected{display:none!important;position:absolute!important;width:1px!important;height:1px!important}
#online-entry-modal .modal-dialog{max-width:970px}
#online-confirm-modal .modal-header,#online-history-modal .modal-header{background:#eaf7ee;border-bottom:2px solid var(--bm-success)}
#online-confirm-modal .modal-title,#online-history-modal .modal-title{color:#087a38;font-weight:700}
#online-confirm-modal .modal-body label{font-size:var(--bm-font-sm);font-weight:700}
.online-confirm-error{font-size:var(--bm-font-sm);color:#dc3545}
.online-history-table{max-height:55vh;overflow:auto}
.online-history-table thead th{position:sticky;top:0;background:#eaf7ee}

#online-entry-modal .modal-header{background:#eaf7ee;border-bottom:2px solid var(--bm-success)}
#online-entry-modal .modal-title{color:#087a38;font-weight:700}
#online-entry-modal label{font-size:var(--bm-font-sm);font-weight:700}
#online-entry-modal .modal-body{max-height:75vh;overflow-y:auto}
#online-entry-form .is-invalid,#online-entry-form .ts-wrapper.is-invalid .ts-control{border-color:#dc3545!important}
.online-upload{min-height:66px;border:1px dashed #8cbea0;border-radius:7px;background:#f3faf5;padding:9px;text-align:center;cursor:pointer}
.online-upload input{position:absolute;opacity:0;width:1px;height:1px}
.online-upload label{cursor:pointer;display:block}
#online-toast{position:fixed;top:85px;right:20px;z-index:2200;display:none;max-width:390px}
.swal2-container{z-index:20000!important}
@media(max-width:1199px){.online-filter-row{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:650px){.online-filter-row{grid-template-columns:repeat(2,minmax(0,1fr))}}

.online-live-summary .online-kpi-voucher-incomplete.is-incomplete{background:#fff0f0;border-color:#ec9999;border-left-color:#cf2737}
.online-live-summary .online-kpi-voucher-incomplete.is-incomplete .online-kpi-value{color:#a31e2b}
.online-live-summary .online-kpi-voucher-incomplete.is-complete{background:#e8f7ed;border-color:#93d4a6;border-left-color:#18854b}
.online-live-summary .online-kpi-voucher-incomplete.is-complete .online-kpi-value{color:#12663b}
.bm-bank-voucher-status{display:inline-block;min-width:76px;text-align:center;padding:4px 7px;border-radius:6px;font-size:12px;font-weight:750}
.bm-bank-voucher-pending{background:#fee2e2;color:#991b1b;border:1px solid #fca5a5}
.bm-bank-voucher-partial{background:#fef3c7;color:#92400e;border:1px solid #fcd34d}
.bm-bank-voucher-completed{background:#dcfce7;color:#166534;border:1px solid #86efac}
.bm-bank-voucher-not_ready{background:#f1f5f9;color:#64748b;border:1px solid #e2e8f0}
@media(max-width:1100px){.online-live-summary{grid-template-columns:repeat(3,minmax(0,1fr))}}
@media(max-width:850px){.online-live-summary{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:480px){.online-live-summary{grid-template-columns:1fr}}


</style>
<div class="content-wrapper bm-ui online-register-page">
 <div class="container-fluid px-2 pt-2">
  <div class="online-heading bm-page-heading d-flex justify-content-between align-items-center flex-wrap">
   <div><h4 class="mb-0">Online Transaction Management</h4><small class="text-muted">Selected project records · Pending Source Register</small></div>
   <x-finance.voucher-directory-actions>
    @can('finance online create')<button class="btn btn-success btn-sm" type="button" id="online-add"><i class="fas fa-plus mr-1"></i> Add Transaction</button>@endcan
   </x-finance.voucher-directory-actions>
  </div>
  <div class="online-filter bm-card bm-filter mt-2 d-none" hidden aria-hidden="true">
   <form id="online-filters" autocomplete="off">
    <div class="online-filter-row">
     <div><label for="online-from">From</label><input type="date" name="from" id="online-from" class="form-control form-control-sm"></div>
     <div><label for="online-to">To</label><input type="date" name="to" id="online-to" class="form-control form-control-sm"></div>
     <div><label for="online-account-filter">Child Account</label><select id="online-account-filter" name="account_mapping_id" class="js-tomselect form-select form-select-sm"><option value="">All accounts</option>@foreach($mappings as $account)<option value="{{ $account['id'] }}">{{ $account['head_name'] }} / {{ $account['child_name'] }}</option>@endforeach</select></div>
     <div><label for="online-type-filter">Type</label><select id="online-type-filter" name="type" class="js-tomselect form-select form-select-sm"><option value="">All types</option><option value="receipt">Receipt (IN)</option><option value="payment">Payment (OUT)</option></select></div>
     <div><label for="online-status-filter">Status</label><select id="online-status-filter" name="status" class="js-tomselect form-select form-select-sm"><option value="">All statuses</option><option value="pending">Pending</option><option value="confirmed">Confirmed</option><option value="rejected">Rejected</option><option value="withdrawn">Withdrawn</option></select></div>
     <div><label for="online-search">Search</label><input name="search" id="online-search" class="form-control form-control-sm" placeholder="Reference, bank, party, purpose"></div>
     <div class="online-filter-actions"><button type="submit" class="btn btn-success btn-sm">Apply</button><button type="button" class="btn btn-outline-secondary btn-sm" id="online-reset">Reset</button></div>
    </div>
    <div class="d-flex align-items-center flex-wrap mt-1" style="gap:8px">
     <label for="online-link-filter" class="mb-0 font-weight-bold">Voucher Links</label>
     <select id="online-link-filter" name="link_status" class="form-control form-control-sm" style="width:190px">
      <option value="">All sources</option><option value="linked">Linked (including released)</option><option value="unlinked">Never linked</option>
     </select>
     <small class="text-muted">Linked counts include historical released / voided allocations.</small>
    </div>
   </form>
  </div>
  <div class="online-live-summary" id="online-live-summary" aria-live="polite">
   <div class="online-kpi"><span class="online-kpi-title">Filtered Transactions</span><span class="online-kpi-value" id="online-kpi-total">—</span><span class="online-kpi-count" id="online-kpi-total-count">Loading...</span></div>
   <div class="online-kpi"><span class="online-kpi-title">Confirmed</span><span class="online-kpi-value" id="online-kpi-confirmed">—</span><span class="online-kpi-count" id="online-kpi-confirmed-count">Loading...</span></div>
   <div class="online-kpi"><span class="online-kpi-title">Pending</span><span class="online-kpi-value" id="online-kpi-pending">—</span><span class="online-kpi-count" id="online-kpi-pending-count">Loading...</span></div>
   <div class="online-kpi online-kpi-voucher-incomplete is-incomplete" id="online-kpi-voucher-box" title="Verified sources with incomplete active voucher allocations"><span class="online-kpi-title">Partial / Pending</span><span class="online-kpi-value" id="online-kpi-voucher-incomplete">—</span><span class="online-kpi-count" id="online-kpi-voucher-incomplete-count">Loading...</span></div>
    <div class="online-kpi"><span class="online-kpi-title">Receipt IN / Payment OUT</span><span class="online-kpi-value" id="online-kpi-direction">—</span><span class="online-kpi-count" id="online-kpi-direction-count">Loading...</span></div>
  </div>
  <div class="online-table bm-card">
   <div class="d-flex justify-content-between align-items-center mb-2 flex-wrap">
    <div class="d-flex align-items-center"><strong class="mr-2">Show</strong><select id="online-per-page" class="js-tomselect form-select form-select-sm mr-2" style="width:80px"><option value="10">10</option><option value="25" selected>25</option><option value="50">50</option><option value="100">100</option></select><span>entries</span></div>
    <div><label for="online-quick-search" class="mb-0">Search:</label><input id="online-quick-search" class="form-control form-control-sm ml-1 d-inline-block" style="width:185px" placeholder="Search transactions"></div>
   </div>
   <div class="table-responsive">
    <table id="online-register-table" class="table bm-table table-bordered table-hover table-sm">
     <thead>
      <tr><th>#</th><th>Date</th><th>Transaction Ref</th><th>Type</th><th>Sending Bank</th><th>Receiving Bank</th><th>Sender / Receiver</th><th>Purpose</th><th>Amount</th><th>Status</th><th>Voucher Status</th><th data-export="exclude">Proof</th><th>Actions</th></tr>
      <tr class="online-column-filters d-none" hidden aria-hidden="true">
       <th></th>
       <th><input type="date" class="form-control form-control-sm" data-column="transaction_date" aria-label="Filter by transaction date"></th>
       <th><input type="text" class="form-control form-control-sm" data-column="reference" placeholder="Filter" aria-label="Filter transaction reference" maxlength="120"></th>
       <th><select class="form-control form-control-sm online-native-column-select" data-column="type" aria-label="Filter transaction type"><option value="">All</option><option value="receipt">IN</option><option value="payment">OUT</option></select></th>
       <th><input type="text" class="form-control form-control-sm" data-column="sending_bank" placeholder="Filter" aria-label="Filter sending bank" maxlength="150"></th>
       <th><input type="text" class="form-control form-control-sm" data-column="receiving_bank" placeholder="Filter" aria-label="Filter receiving bank" maxlength="150"></th>
       <th><input type="text" class="form-control form-control-sm" data-column="party" placeholder="Filter" aria-label="Filter sender or receiver" maxlength="150"></th>
       <th><input type="text" class="form-control form-control-sm" data-column="purpose" placeholder="Filter" aria-label="Filter purpose" maxlength="150"></th>
       <th><input type="number" class="form-control form-control-sm" data-column="amount" placeholder="Amount" aria-label="Filter exact amount" min="0" step="0.01"></th>
       <th><select class="form-control form-control-sm online-native-column-select" data-column="status" aria-label="Filter status"><option value="">All</option><option value="pending">Pending</option><option value="confirmed">Confirmed</option><option value="rejected">Rejected</option><option value="withdrawn">Withdrawn</option></select></th><th><select class="form-control form-control-sm online-native-column-select" data-column="voucher_status" aria-label="Filter voucher status"><option value="">All Voucher Statuses</option><option value="pending">Pending</option><option value="partial">Partial</option><option value="completed">Completed</option></select></th>
       <th></th><th></th>
      </tr>
     </thead>
     <tbody id="online-rows">@include('admin.partials.table-skeleton-rows', ['rowCount'=>10,'columnWidths'=>[45,70,80,55,75,75,90,90,65,60,60,45,45]])</tbody>
    </table>
   </div>
   <div class="d-flex justify-content-between align-items-center mt-2"><small class="text-muted" id="online-count">Loading...</small><div id="online-pages" class="btn-group btn-group-sm"></div></div>
  </div>
 </div>
</div>
@if(auth()->user()->can('finance online create') || auth()->user()->can('finance online edit') || auth()->user()->can('finance online correct'))
<div class="modal fade" id="online-entry-modal" tabindex="-1" role="dialog" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered modal-lg" role="document"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title">Add Online Transaction</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close"><span>&times;</span></button></div>
  <form id="online-entry-form" method="POST" action="{{ route('finance.online.store') }}" enctype="multipart/form-data" novalidate>@csrf
   <div class="modal-body"><div class="row">
    <div class="form-group col-md-4"><label>Transaction Type *</label><select id="online-entry-type" name="type" class="js-tomselect form-select form-select-sm" required><option value="receipt">Receipt (IN)</option><option value="payment">Payment (OUT)</option></select></div>
    <div class="form-group col-md-4"><label>Transaction ID / Reference *</label><input name="reference" class="form-control form-control-sm" maxlength="120" required placeholder="e.g. TXN-2026-123"></div>
    <div class="form-group col-md-4"><label>Transaction Date *</label><input type="date" name="transaction_date" class="form-control form-control-sm" required value="{{ date('Y-m-d') }}"></div>
    <div class="form-group col-md-4"><label>Sending Bank *</label><input name="sending_bank" class="form-control form-control-sm" required maxlength="150"></div>
    <div class="form-group col-md-4"><label>Sending Account *</label><input name="sending_account" class="form-control form-control-sm" required maxlength="150"></div>
    <div class="form-group col-md-4"><label>Sender Account Title *</label><input name="sender_name" class="form-control form-control-sm" required maxlength="150"></div>
    <div class="form-group col-md-4" id="online-project-receiving-bank-wrap">
     <label for="online-project-receiving-bank">Receiving Bank (Project) *</label>
     <select id="online-project-receiving-bank" name="receiving_bank_profile_id" class="js-tomselect form-select form-select-sm" required>
      <option value="">Select configured receiving bank</option>
      @foreach($receivingBanks as $bank)<option value="{{ $bank['id'] }}">{{ $bank['bank_name'] }} — {{ $bank['display_title'] }}</option>@endforeach
     </select>
     <small class="text-muted">Use a bank from Cash and Bank Accounts in System Settings. The customer's Head / Child Account remains separate.</small>
    </div>
    <div class="form-group col-md-4" id="online-external-receiving-bank-wrap"><label>Receiving Bank *</label><input name="receiving_bank" class="form-control form-control-sm" required maxlength="150"></div>
    <div class="form-group col-md-4"><label>Receiving Account *</label><input name="receiving_account" class="form-control form-control-sm" required maxlength="150"></div>
    <div class="form-group col-md-4"><label>Receiver Account Title *</label><input name="receiver_name" class="form-control form-control-sm" required maxlength="150"></div>
    <div class="form-group col-md-4"><label>Amount (Rs.) *</label><input type="number" min="0.01" step="0.01" name="amount" class="form-control form-control-sm" required placeholder="0.00"></div>
    <div class="form-group col-md-4"><label>Head Account *</label><select id="online-head" name="head_accounting_id" class="js-tomselect form-select form-select-sm" required><option value="">Select Head</option>@foreach($heads as $head)<option value="{{ $head['head_id'] }}">{{ $head['head_name'] }}</option>@endforeach</select></div>
    <div class="form-group col-md-4"><label>Child Account *</label><select id="online-child" name="subhead_accounting_id" class="js-tomselect form-select form-select-sm" required><option value="">Select Child</option>@foreach($mappings as $account)<option value="{{ $account['child_id'] }}">{{ $account['child_name'] }} — {{ $account['head_name'] }}</option>@endforeach</select></div>
    <div class="form-group col-md-8"><label>Description / Purpose *</label><textarea name="purpose" class="form-control form-control-sm" maxlength="500" rows="2" required></textarea></div>
    <div class="form-group col-md-4"><label>Supporting Proof (PDF / JPG / PNG, max 5 MB)</label><div class="online-upload"><label for="online-proof"><i class="fas fa-cloud-upload-alt text-success"></i> <strong class="text-success">Choose file</strong><span id="online-file-name" class="d-block small text-muted">No file selected</span></label><input type="file" name="proof" id="online-proof" accept=".pdf,.jpg,.jpeg,.png"></div></div>
   </div>
   <div id="online-replacement-reason-wrap" class="form-group d-none mt-3">
    <label for="online-replacement-reason">Reason for replacing verified transaction *</label>
    <textarea id="online-replacement-reason" name="reason" class="form-control" rows="3" minlength="3" maxlength="500" placeholder="Why must this verified source and its linked vouchers be replaced?"></textarea>
    <small class="text-muted">Mandatory 3–500 characters. Original bank and voucher evidence is retained.</small>
   </div>
   <div id="online-errors" class="text-danger small" role="alert"></div>
   <small class="text-muted">Saving only creates a Pending source. No bank posting or accounting voucher will be generated.</small>
   </div>
   <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancel</button><button type="submit" id="online-save" class="btn btn-success">Save Transaction</button></div>
  </form>
 </div></div>
</div>
@endif
<div class="modal fade" id="online-history-modal" tabindex="-1" role="dialog" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered modal-lg" role="document"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title">Online Transaction History</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close"><span>&times;</span></button></div>
  <div class="modal-body"><p class="font-weight-bold" id="online-history-ref"></p>
   <div id="online-eligibility-status" class="alert alert-light border small" role="status">Loading source eligibility...</div>
   <div class="table-responsive online-history-table"><table class="table table-sm table-bordered">
    <thead><tr><th>Time / Actor</th><th>From → To</th><th>Bank Statement Ref</th><th>Verification Date</th><th>Original Amount</th><th>Remarks</th></tr></thead>
    <tbody id="online-history-rows"></tbody></table></div>
   <div id="online-cascade-impact" class="alert alert-light border small" role="status">Loading linked-voucher change impact...</div>
   <h6 class="mt-3 font-weight-bold">Linked Voucher Allocations</h6>
  <a id="online-linked-vouchers-print" class="btn btn-sm btn-outline-primary mb-2" target="_blank" rel="noopener" href="#" aria-label="Print linked voucher allocation history"><i class="fas fa-print mr-1"></i> Print Linked History</a>
   <div class="table-responsive online-history-table"><table class="table table-sm table-bordered">
    <thead><tr><th>Voucher</th><th class="text-right">Amount (Rs.)</th><th>Approval</th><th>Allocated At</th><th>Release / Void</th></tr></thead>
    <tbody id="online-linked-voucher-rows"></tbody></table></div>
  </div>
 </div></div>
</div>
@can('finance online confirm')
<div class="modal fade" id="online-confirm-modal" tabindex="-1" role="dialog" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered" role="document"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title">Confirm Online Transaction</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close"><span>&times;</span></button></div>
  <form id="online-confirm-form" novalidate>@csrf
   <div class="modal-body">
    <p><strong>Reference:</strong> <span id="online-confirm-ref"></span></p>
    <p><strong>Amount (fixed):</strong> Rs. <span id="online-confirm-amount"></span></p>
    <div id="online-confirm-notice" class="alert alert-warning small"></div>
    <div class="form-group"><label for="online-verify-date">Bank Verification Date *</label>
     <input type="date" id="online-verify-date" name="verification_date" class="form-control form-control-sm" required></div>
    <div class="form-group"><label for="online-statement-reference">Bank Statement / Audit Reference *</label>
     <input id="online-statement-reference" name="statement_reference" class="form-control form-control-sm" maxlength="150" required></div>
    <div class="custom-control custom-checkbox mb-3">
     <input type="checkbox" class="custom-control-input" id="online-verified" name="statement_verified" value="1" required>
     <label class="custom-control-label" for="online-verified">Maine bank statement / account audit mein payment verify ki hai *</label>
    </div>
    <div class="form-group"><label for="online-verify-remarks">Verification Remarks (optional)</label>
     <textarea name="remarks" id="online-verify-remarks" maxlength="2000" rows="2" class="form-control form-control-sm"></textarea></div>
    <div class="online-confirm-error" id="online-confirm-errors" role="alert"></div>
    <small class="text-muted">Confirmation sirf status/audit update karegi. Bank voucher ya ledger posting nahi hogi.</small>
   </div>
   <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-dismiss="modal">Cancel</button>
    <button class="btn btn-success" id="online-confirm-submit" type="submit">Verify & Confirm</button></div>
  </form>
 </div></div>
</div>
@endcan
<div id="online-toast" class="alert" role="status"></div>
@endsection
@push('script')
<script src="{{ asset('js/finance-bank-linked-history.js') }}?v=1"></script>
<script>
$(function(){
 'use strict';
 $('html,body').addClass('online-page-active');
 var $entry=$('#online-entry-form'),$modal=$('#online-entry-modal'),$rows=$('#online-rows');
 var request=null,sequence=0,busy=false,searchTimer=null,confirmBusy=false,confirmRecord=null;
 var confirmUrlTemplate=@json(route('finance.online.confirm',['id'=>'__ONLINE_ID__']));
 var rejectUrlTemplate=@json(route('finance.online.reject',['id'=>'__ONLINE_ID__']));
 var historyUrlTemplate=@json(route('finance.online.history',['id'=>'__ONLINE_ID__']));
 var linkedPrintUrlTemplate=@json(route('finance.bank_source.linked_print',['method'=>'online','source'=>'__ONLINE_ID__']));
 var bankMutationUrl=@json(route('finance.bank-management.update',['method'=>'online','id'=>'__SOURCE_ID__']));
 var bankMutationEditUrl=@json(route('finance.bank-management.edit',['method'=>'online','id'=>'__SOURCE_ID__']));
 var bankMutationDeleteUrl=@json(route('finance.bank-management.delete',['method'=>'online','id'=>'__SOURCE_ID__']));
 var editingOnlineId=null,editingOnlineReplacement=false,editingOnlineCorrection=false;
 var mappings=@json($mappings);
 var receivingBanks=@json($receivingBanks);
 function fit(){
  var $page=$('.online-register-page');
  if(!$page.length||!$page.offset())return;
  var footer=$('.main-footer').outerHeight()||40;
  $page.css('--online-height',Math.max(230,$(window).height()-$page.offset().top-footer-1)+'px');
 }
 fit();$(window).on('resize.onlinePage',fit);
 function toast(message,error){
  if($.blueUiFeedback)$.blueUiFeedback.notify(error?'error':'success',message,error?'Action failed':undefined);
  else $('#online-toast').toggleClass('alert-danger',!!error).toggleClass('alert-success',!error)
     .text(message).stop(true,true).fadeIn(150).delay(3500).fadeOut(200);
 }
 function tsSet($field,value){
  if(!$field.length)return;
  var ts=$field[0].tomselect;
  if(ts)ts.setValue(String(value||''),true);else $field.val(String(value||''));
 }
 function initSelects(){
  if(typeof window.TomSelect==='undefined'){toast('TomSelect failed to load. Refresh the page.',true);return;}
  $('#online-filters select,#online-per-page,#online-entry-modal select').each(function(){
   if(this.tomselect)return;
   var el=this;
   new TomSelect(el,{persist:false,create:false,maxItems:1,allowEmptyOption:true,
    onChange:function(){$(el).trigger('change');}});
  });
 }
 function children(headId,keep){
  var $field=$('#online-child'),old=keep?String($field.val()||''):'';
  var ts=$field.length?$field[0].tomselect:null;
  if(ts){ts.clear(true);ts.clearOptions();}
  $field.empty().append($('<option>').val('').text('Select Child'));
  if(ts)ts.addOption({value:'',text:'Select Child'});
  $.each(mappings,function(_,item){
   if(!headId||String(item.head_id)===String(headId)){
    var text=item.child_name+' — '+item.head_name;
    $field.append($('<option>').val(String(item.child_id)).text(text));
    if(ts)ts.addOption({value:String(item.child_id),text:text});
   }
  });
  var exists=old&&$field.find('option').filter(function(){return $(this).val()===old;}).length;
  tsSet($field,exists?old:'');
  if(ts)ts.refreshOptions(false);
 }
 $('#online-head').on('change',function(){if(!$(this).data('syncing'))children($(this).val(),false);});
 $('#online-child').on('change',function(){
  var value=$(this).val();if(!value)return;
  var $head=$('#online-head'),match=$.grep(mappings,function(item){
   return String(item.child_id)===String(value)&&(!$head.val()||String(item.head_id)===String($head.val()));
  })[0]||$.grep(mappings,function(item){return String(item.child_id)===String(value);})[0];
  if(match&&String($head.val())!==String(match.head_id)){
   $head.data('syncing',true);tsSet($head,match.head_id);$head.removeData('syncing');
   children(match.head_id,true);tsSet($('#online-child'),value);
  }
 });
 initSelects();
 function selectReceivingBank(){
  var receipt=$('#online-entry-type').val()==='receipt';
  var $bank=$entry.find('[name=receiving_bank]'),$account=$entry.find('[name=receiving_account]');
  var $profile=$('#online-project-receiving-bank');
  $('#online-project-receiving-bank-wrap').toggleClass('d-none',!receipt);
  $('#online-external-receiving-bank-wrap').toggleClass('d-none',receipt);
  $profile.prop('required',receipt);
  $bank.prop('required',!receipt);
  if(!receipt){tsSet($profile,'');$bank.prop('readonly',false);$account.prop('readonly',false);return;}
  var chosen=receivingBanks.find(function(bank){return String(bank.id)===String($profile.val());});
  $bank.val(chosen?chosen.bank_name:'').prop('readonly',true);
  $account.val(chosen?chosen.display_title:'').prop('readonly',true);
 }
 $('#online-entry-type').on('change.receivingBank',function(){
  tsSet($('#online-project-receiving-bank'),'');
  $entry.find('[name=receiving_bank],[name=receiving_account]').val('');
  selectReceivingBank();
 });
 $('#online-project-receiving-bank').on('change.receivingBank',selectReceivingBank);
 function clearErrors(){
  if($.blueValidationFeedback)$.blueValidationFeedback.clear($entry);
  $entry.find('.is-invalid').removeClass('is-invalid').removeAttr('aria-invalid');
  $entry.find('.ts-wrapper.is-invalid').removeClass('is-invalid');
  $('#online-errors').empty();
 }
 function validate(){
  clearErrors();
  var errors={};
  $entry.find('input[name],select[name],textarea[name]').not('[type=hidden]').each(function(){
   var $f=$(this),val=$.trim(String($f.val()||'')),msg='';
   if($f.prop('required')&&!val)msg='This field is required.';
   else if(val&&this.validity&&!this.validity.valid)msg='Please enter a valid value.';
   if(msg)errors[$f.attr('name')]=msg;
  });
  var $amount=$entry.find('[name=amount]'),num=Number($amount.val());
  if(!$amount.hasClass('is-invalid')&&(!Number.isFinite(num)||num<=0)){
   errors.amount='Enter a positive amount.';
  }
  var files=$('#online-proof').prop('files');
  if(files&&files.length&&(!/\.(pdf|jpg|jpeg|png)$/i.test(files[0].name)||files[0].size>5*1024*1024)){
   errors[$('#online-proof').attr('name')]='Proof must be PDF/JPG/PNG and at most 5 MB.';
  }
  if(Object.keys(errors).length){
   if($.blueValidationFeedback)$.blueValidationFeedback.showErrors($entry,errors);
   toast('Please correct the highlighted fields.',true);return false;
  }
  return true;
 }
 $('#online-proof').on('change',function(){
  var files=$(this).prop('files');
  $('#online-file-name').text(files&&files.length?files[0].name:'No file selected');
 });
 function resetEntry(){
  editingOnlineId=null;editingOnlineReplacement=false;editingOnlineCorrection=false;
  $entry.find('[name=reference]').prop('readonly',false);
  $('#online-replacement-reason-wrap').addClass('d-none');
  $('#online-replacement-reason').prop('required',false).val('');
  $entry.attr('action',@json(route('finance.online.store')));
  $modal.find('.modal-title').text('Add Online Transaction');
  $('#online-save').text('Save Transaction');
  $('#online-proof').prop('disabled',false);
  $entry.trigger('reset');
  tsSet($('#online-entry-type'),'receipt');
  tsSet($('#online-project-receiving-bank'),'');
  selectReceivingBank();
  tsSet($('#online-head'),'');
  children('',false);
  $('#online-file-name').text('No file selected');
  clearErrors();
 }
 $('#online-add').on('click',function(){resetEntry();$('#bank-linked-correct-button').remove();$modal.modal('show');});
 function filters(page){
  var payload={page:page,per_page:$('#online-per-page').val()};
  $.each($('#online-filters').serializeArray(),function(_,f){if(f.value)payload[f.name]=f.value;});
  var quick=$.trim($('#online-quick-search').val());
  if(quick)payload.search=quick;
  $('.online-column-filters [data-column]').each(function(){
   var value=$.trim(String($(this).val()||''));
   if(value)payload['column_'+$(this).attr('data-column')]=value;
  });
  return payload;
 }
 function renderRow(x,idx){
  var $r=$('<tr>');
  $('<td>').text(idx).appendTo($r);
  $('<td>').text(x.transaction_date||'').appendTo($r);
  $('<td>').addClass('online-ref').text(x.reference||'').appendTo($r);
  $('<td>').append($('<span>').addClass('online-badge online-'+x.type).text(x.type==='receipt'?'Receipt IN':'Payment OUT')).appendTo($r);
  $('<td>').text(x.sending_bank||'').appendTo($r);
  $('<td>').text(x.receiving_bank||'').appendTo($r);
  $('<td>').text((x.sender_name||'')+' / '+(x.receiver_name||'')).appendTo($r);
  $('<td>').text(x.purpose||'').appendTo($r);
  $('<td>').addClass('text-right').text(Number(x.amount).toLocaleString('en-PK',{minimumFractionDigits:2,maximumFractionDigits:2})).appendTo($r);
  var $statusCell=$('<td>');
  if(x.correction_pending){
   $('<span class="online-badge">').css({background:'#fef3c7',color:'#92400e',border:'1px solid #f59e0b'})
    .text('Repl. Pending')
    .attr('title','Bank status: '+String(x.status||'—')+'; request #'+x.correction_request_id)
    .appendTo($statusCell);
  }else{
   $('<span>').addClass('online-badge online-'+x.status).text(x.status||'pending').appendTo($statusCell);
  }
  $statusCell.appendTo($r);
  var voucherStatus=String(x.voucher_status||'not_ready');
  $('<td>').append($('<span>').addClass('bm-bank-voucher-status bm-bank-voucher-'+voucherStatus)
    .text(voucherStatus==='not_ready'?'—':voucherStatus.charAt(0).toUpperCase()+voucherStatus.slice(1))
    .attr('title',voucherStatus==='not_ready'?'Bank source not verified':'Voucher allocation: '+voucherStatus))
    .appendTo($r);
  var $proof=$('<td>');
  if(@json(auth()->user()->can('finance online print')) && x.has_proof && x.proof_url)$('<a>').attr({href:x.proof_url,target:'_blank',rel:'noopener'}).text('Download').addClass('btn btn-outline-primary btn-sm').appendTo($proof);
  else $proof.addClass('text-muted').text('—');
  $proof.appendTo($r);
  var $actions=$('<td>').addClass('blue-actions-cell');
  @can('finance online reject')
  if(!x.correction_pending && x.status==='pending' && Number(x.linked_voucher_count||0)===0){
   $('<button type="button">').addClass('btn btn-outline-danger btn-sm mr-1 online-reject-button')
    .attr('data-id',x.id).text('Reject').appendTo($actions);
  }
  @endcan
  @can('finance online confirm')
  if(!x.correction_pending && x.status==='pending' && @json(auth()->user()->can('finance online confirm'))){
   $('<button type="button">').addClass('btn btn-outline-success btn-sm mr-1 online-confirm-button')
    .attr({'data-id':x.id,'data-reference':x.reference,'data-amount':x.amount,
     'data-type':x.type,'data-date':x.transaction_date})
    .text('Confirm').appendTo($actions);
  }
  @endcan
  if(!x.correction_pending && @json(auth()->user()->can('finance online edit')) &&
      !@json(auth()->user()->can('finance online correct')) &&
      x.status==='pending' && Number(x.linked_voucher_count||0)===0){
   $('<button type="button">').addClass('btn btn-outline-primary btn-sm mr-1 online-edit-button')
    .attr('data-id',x.id).text(x.status==='confirmed'?'Replace':'Edit').appendTo($actions);
  }
  if(!x.correction_pending && ['pending','confirmed'].indexOf(x.status)!==-1 && @json(auth()->user()->can('finance online correct'))) {
    $('<button type="button" class="btn btn-outline-info btn-sm mr-1 online-correct-source">')
     .attr('data-id',x.id).text(Number(x.linked_voucher_count||0)>0?'Replace & Reverify':'Edit').appendTo($actions);
  }
  if(!x.correction_pending && @json(auth()->user()->can('finance online delete')) &&
     (x.status==='pending' || (x.status==='confirmed' &&
       @json(auth()->user()->can('finance online delete')) && @json(\App\Services\Finance\VoucherApproverAccess::isSuperAdmin(auth()->user()))))){
   $('<button type="button">').addClass('btn btn-outline-danger btn-sm mr-1 online-delete-button')
    .attr('data-id',x.id).text('Delete').appendTo($actions);
  }
  if(@json(auth()->user()->can('finance online history')) && Number(x.linked_voucher_count||0)>0){
   $('<button type="button">').addClass('btn btn-outline-primary btn-sm mr-1 online-history-button')
    .attr({'data-id':x.id,'data-reference':x.reference,'title':'Open linked voucher allocation history'})
    .text('Vouchers ('+Number(x.linked_voucher_count)+')').appendTo($actions);
  }
  if(@json(auth()->user()->can('finance online history')))
  $('<button type="button">').addClass('btn btn-outline-secondary btn-sm online-history-button')
   .attr({'data-id':x.id,'data-reference':x.reference}).text('History').appendTo($actions);
  $actions.appendTo($r);
  return $r;
 }
 function pageLinks(data){
  var $nav=$('#online-pages').removeClass('btn-group btn-group-sm');
  var page=Math.max(1,Number(data.current_page)||1);
  var length=Math.max(1,Number(data.per_page)||25);
  $.blueVoucherPagination.render({
    container:$nav,summary:'#online-count',total:Number(data.total)||0,
    length:length,start:(page-1)*length,
    buttonClass:'btn btn-sm dv-page-btn fvc-page-btn',
    onPage:function(start){load(Math.floor(start/length)+1);}
  });
 }
  function showOnlineSummary(summary){
  if(!summary){
   $('#online-live-summary .online-kpi-value').text('—');
   $('#online-live-summary .online-kpi-count').text('Unavailable');
   return;
  }
  function money(value){return 'Rs '+Number(value||0).toLocaleString('en-PK',{minimumFractionDigits:2,maximumFractionDigits:2});}
  function count(value){return Number(value||0).toLocaleString('en-PK')+' records';}
  $.each([
   ['total',summary.amount,summary.count],
   ['confirmed',summary.confirmed_amount,summary.confirmed_count],
   ['pending',summary.pending_amount,summary.pending_count]
  ],function(_,item){
   $('#online-kpi-'+item[0]).text(money(item[1]));
   $('#online-kpi-'+item[0]+'-count').text(count(item[2]));
  });
  $('#online-kpi-direction').text('IN '+money(summary.receipt_amount)+' / OUT '+money(summary.payment_amount));
  $('#online-kpi-direction-count').text('IN '+count(summary.receipt_count)+' · OUT '+count(summary.payment_count));
    var incomplete=Number(summary.voucher_incomplete_count||0);
   $('#online-kpi-voucher-incomplete').text(incomplete.toLocaleString('en-PK'));
   $('#online-kpi-voucher-incomplete-count').text('Pending '+Number(summary.voucher_pending_count||0)+' · Partial '+Number(summary.voucher_partial_count||0));
   $('#online-kpi-voucher-box').toggleClass('is-incomplete',incomplete>0).toggleClass('is-complete',incomplete===0);
}
 function load(page){
  var seq=++sequence;
  if(request)request.abort();
  $.blueTableSkeleton.show($rows,{rows:10,columns:13,tone:'neutral',directory:true,widths:[45,70,80,55,75,75,90,90,65,60,60,45,45]});
  $('#online-count').text('Loading records...');$('#online-pages').empty();
  $('#online-live-summary .online-kpi-count').text('Updating...');
  request=$.ajax({url:@json(route('finance.online.data')),dataType:'json',data:filters(page)})
   .done(function(data){
    if(seq!==sequence)return;
    $.blueTableSkeleton.clear($rows);
    showOnlineSummary(data.summary);
    $.blueActionMenu.close();
    $rows.empty();
    $.each(data.data||[],function(i,x){$rows.append(renderRow(x,(data.current_page-1)*data.per_page+i+1));});
    if(!(data.data||[]).length)$rows.append($('<tr>').append($('<td colspan="13" class="text-center text-muted py-4">').text('No matching online transactions.')));
    $.blueActionMenu.enhance($rows.find('> tr > td.blue-actions-cell'));
    pageLinks(data);
   }).fail(function(xhr,status){
    if(status==='abort'||seq!==sequence)return;
    $.blueTableSkeleton.clear($rows);
    $rows.empty().append($('<tr>').append($('<td colspan="13" class="text-danger text-center py-4">').text('Unable to load online transactions.')));
    $('#online-count').text('Could not load records.');
    showOnlineSummary(null);
    toast('Online register could not be loaded.',true);
   });
 }
 
  
$('#online-filters').on('submit',function(e){e.preventDefault();load(1);});
 $('#online-reset').on('click',function(){
  $('#online-filters').trigger('reset');
  $.each(['#online-account-filter','#online-type-filter','#online-status-filter'],function(_,id){tsSet($(id),'');});
  $('#online-quick-search').val('');
  $('#online-link-filter').val('');
  $('.online-column-filters [data-column]').val('');
   
  load(1);
 });
 $('.online-column-filters').on('input change','[data-column]',function(){
  var el=this;
  clearTimeout(searchTimer);
  if($(el).is('select,[type=date]'))load(1);
  else searchTimer=setTimeout(function(){load(1);},300);
 });
 $('#online-per-page').on('change',function(){load(1);});
 $('#online-quick-search').on('input',function(){
  clearTimeout(searchTimer);searchTimer=setTimeout(function(){load(1);},300);
 });
 $entry.on('submit',function(e){
  e.preventDefault();if(busy)return;
  if(!$.blueUiFeedback||!$.blueValidationFeedback){toast('Shared validation and confirmation are unavailable. Refresh the page before saving.',true);return;}
  if(!validate())return;
  if(editingOnlineCorrection){
   var reason=$.trim($('#online-replacement-reason').val());
   if(reason.length<3 || reason.length>500){$.blueValidationFeedback.showErrors($entry,{reason:'Enter a correction reason of 3–500 characters.'});toast('Please correct the highlighted fields.',true);return;}
   var account=$.grep(mappings,function(m){
    return String(m.head_id)===String($('#online-head').val())
     && String(m.child_id)===String($('#online-child').val());
   })[0];
   if(!account){$.blueValidationFeedback.showErrors($entry,{account_mapping_id:'Select a valid project account.'});toast('Please correct the highlighted fields.',true);return;}
   var changes={};
   $.each(['reference','type','transaction_date','amount','sending_bank',
    'sending_account','receiving_bank','receiving_account','receiving_bank_profile_id','sender_name',
    'receiver_name','purpose'],function(_,field){
    changes[field]=$entry.find('[name="'+field+'"]').val();
   });
   changes.account_mapping_id=account.id;
   $(document).trigger('bank-source-reissue-submit',[{
    method:'online',id:editingOnlineId,changes:changes,reason:reason,
    modalSelector:'#online-entry-modal',reloadSelector:'#online-filters'
   }]);
   return;
  }
  if(editingOnlineReplacement){
   var reason=$.trim($('#online-replacement-reason').val());
   if(reason.length<3 || reason.length>500){
    $.blueValidationFeedback.showErrors($entry,{reason:'Enter a replacement reason of 3–500 characters.'});
    toast('Replacement reason must be 3–500 characters.',true);
    return;
   }
  }
  if(!$.blueUiFeedback.available()){toast('Confirmation popup unavailable.',true);return;}
  busy=true;$('#online-save').prop('disabled',true);
  $.blueUiFeedback.confirm({
   icon:'question',title:'Confirm Online Transaction',
   text:editingOnlineReplacement
    ?'Linked vouchers will be voided and allocations released. A NEW pending reference must be bank-verified again.'
    :(editingOnlineId?'Update this unlinked Pending transaction?':'Save this Pending transaction?'),
   confirmButtonText:'Yes, Save Pending',cancelButtonText:'Cancel',confirmButtonColor:'#168348'
  }).then(function(confirmed){
   if(!confirmed){busy=false;$('#online-save').prop('disabled',false);return;}
   var payload=new FormData($entry[0]);
   if(editingOnlineId){
    payload.append('_method','PUT');
    if(editingOnlineReplacement)payload.set('reason',$.trim($('#online-replacement-reason').val()));
    var head=$('#online-head').val(),child=$('#online-child').val();
    var account=$.grep(mappings,function(m){return String(m.head_id)===String(head)&&String(m.child_id)===String(child);})[0];
    if(!account){$.blueValidationFeedback.showErrors($entry,{account_mapping_id:'Select a valid project account.'});toast('Please correct the highlighted fields.',true);busy=false;$('#online-save').prop('disabled',false);return;}
    payload.set('account_mapping_id',String(account.id));
   }
   $.ajax({
    url:$entry.attr('action'),method:'POST',data:payload,
    processData:false,contentType:false,dataType:'json',headers:{Accept:'application/json'}
   }).done(function(data){
    load(1);
    $.blueUiFeedback.notify('success',data.message||'Online transaction saved.','Transaction saved').then(function(){
     $modal.modal('hide');resetEntry();
    });
   }).fail(function(xhr){
    var msg=xhr.responseJSON&&xhr.responseJSON.message?xhr.responseJSON.message:'Unable to save online transaction.';
    $.blueUiFeedback.failure($entry,xhr,msg);
   }).always(function(){busy=false;$('#online-save').prop('disabled',false);});
  });
 });
 // Source edit is permitted only before bank confirmation and before any
 // historical allocation or claim; the server repeats all checks under lock.
 $rows.on('click','.online-edit-button,.online-correct-source',function(){
  var correctionMode=$(this).hasClass('online-correct-source');
  var id=String($(this).attr('data-id'));
  $.ajax({url:bankMutationEditUrl.replace('__SOURCE_ID__',id),dataType:'json'})
   .done(function(response){
    if(!response.cascade_impact||!response.cascade_impact.can_edit_directly){
     if(!correctionMode && !(response.cascade_impact &&
       (response.cascade_impact.requires_cascade || response.data.status==='confirmed') &&
       @json(\App\Services\Finance\VoucherApproverAccess::isSuperAdmin(auth()->user())))){
      toast(response.cascade_impact&&response.cascade_impact.reason||'Source cannot be edited.',true);return;
     }
    }
    resetEntry();editingOnlineId=id;editingOnlineCorrection=correctionMode;
    
    var record=response.data;
    editingOnlineReplacement=!correctionMode && (!!response.cascade_impact.requires_cascade || record.status==='confirmed');

    $('#online-replacement-reason-wrap').toggleClass('d-none',!(editingOnlineReplacement||editingOnlineCorrection));
    $('#online-replacement-reason-wrap label').text(editingOnlineCorrection?'Reason for updating or replacing transaction *':'Reason for replacing verified transaction *');
    $('#online-replacement-reason').prop('required',editingOnlineReplacement||editingOnlineCorrection);
    $('#online-replacement-reason').attr('placeholder',editingOnlineCorrection
      ? 'Explain correction. Linked transactions require a NEW unique reference and fresh confirmation.'
      : 'Explain why this verified instrument must be genuinely replaced.');
    $entry.attr('action',bankMutationUrl.replace('__SOURCE_ID__',id));
    $modal.find('.modal-title').text(editingOnlineCorrection?'Edit / Replace Online Transaction':(editingOnlineReplacement?'Replace Linked Online Transaction':'Edit Online Transaction'));
    $entry.find('[name=reference]').prop('readonly',false);
    $('#online-save').text(editingOnlineCorrection?'Review Update / Reverify':(editingOnlineReplacement?'Replace & Reverify':'Update Transaction'));
    // Type remains readable in TomSelect; backend disallows verified direction mutation.
    $('#online-proof').prop('disabled',true);
    $.each(['reference','transaction_date','amount','sending_bank','sending_account',
     'receiving_bank','receiving_account','sender_name','receiver_name','purpose'],function(_,field){
     $entry.find('[name="'+field+'"]').val(record[field]||'');
    });
    tsSet($('#online-entry-type'),record.type);
    if(record.type==='receipt'){
      var snapshot=String(record.receiving_account||'');
      var identity=snapshot.match(/^\[Project bank #(\d+)\/(\d+)\] /);
      var matching=receivingBanks.filter(function(bank){
        return identity?String(bank.id)===identity[1]:bank.bank_name===record.receiving_bank && [bank.display_title,bank.account_title].includes(snapshot);
      });
      tsSet($('#online-project-receiving-bank'),matching.length===1?matching[0].id:'');
      selectReceivingBank();
    }else selectReceivingBank();
    var mapping=$.grep(mappings,function(m){return Number(m.id)===Number(record.account_mapping_id);})[0];
    if(mapping){tsSet($('#online-head'),mapping.head_id);children(mapping.head_id,false);tsSet($('#online-child'),mapping.child_id);}
    $modal.modal('show');
   }).fail(function(xhr){toast(xhr.responseJSON&&xhr.responseJSON.message||'Cannot load source for editing.',true);});
 });
 $rows.on('click','.online-delete-button',function(){
  var $button=$(this),id=String($button.attr('data-id'));
  if($button.data('busy'))return;
  if(!$.blueUiFeedback||!$.blueUiFeedback.available()){toast('Confirmation dialog unavailable. Refresh the page before continuing.',true);return;}
  $button.data('busy',true).prop('disabled',true);
  $.blueUiFeedback.prompt({title:'Withdraw Online Transaction?',text:'Verified linked vouchers will be voided and allocations released atomically. Original evidence is retained.',
   input:'textarea',inputPlaceholder:'Required reason (3–500 characters)',showCancelButton:true,
   confirmButtonText:'Withdraw',confirmButtonColor:'#d33',inputValidator:function(value){
    if(!value||value.trim().length<3)return 'Please enter a reason of at least 3 characters.';
   },submit:function(reason){return $.ajax({url:bankMutationDeleteUrl.replace('__SOURCE_ID__',id),method:'DELETE',
    data:{_token:$entry.find('[name="_token"]').val(),reason:reason},dataType:'json',headers:{Accept:'application/json'}});}
  }).then(function(response){
    if(response===null){$button.data('busy',false).prop('disabled',false);return;}
    $.blueUiFeedback.notify('success',response.message||'Source withdrawn.');load(1);
    $button.data('busy',false).prop('disabled',false);
   }).catch(function(){$button.data('busy',false).prop('disabled',false);});
 });
 @can('finance online reject')
 $rows.on('click','.online-reject-button',function(){
  var $button=$(this),id=String($button.attr('data-id'));
  if($button.data('busy')||!$.blueUiFeedback||!$.blueUiFeedback.available())return;
  $button.data('busy',true).prop('disabled',true);
  $.blueUiFeedback.prompt({title:'Reject Pending Online Transaction?',text:'This records the rejection and keeps the original transaction for audit. No voucher will be created.',
   input:'textarea',inputPlaceholder:'Required reason',showCancelButton:true,confirmButtonText:'Reject',
   inputValidator:function(value){if(!value||value.trim().length<3||value.trim().length>500)return 'Enter a reason of 3–500 characters.';},
   submit:function(reason){return $.ajax({url:rejectUrlTemplate.replace('__ONLINE_ID__',id),method:'POST',
    data:{_token:$entry.find('[name="_token"]').val(),reason:reason},dataType:'json',headers:{Accept:'application/json'}});}
  }).then(function(response){if(response!==null){$.blueUiFeedback.notify('success',response.message||'Source rejected.');load(1);}
   $button.data('busy',false).prop('disabled',false);
  }).catch(function(){$button.data('busy',false).prop('disabled',false);});
 });
 @endcan
 // 02.2: read-only project-scoped history for all records.
 $rows.on('click','.online-history-button',function(){
  var $button=$(this),id=String($button.attr('data-id'));
  $('#online-history-ref').text('Reference: '+($button.attr('data-reference')||''));
  $('#online-eligibility-status').removeClass('alert-success alert-warning').addClass('alert-light')
   .text('Checking confirmed-source eligibility...');
  var $body=$('#online-history-rows').empty();
  $.bankLinkedHistory.loading($('#online-linked-voucher-rows'));
  $('<tr>').append($('<td colspan="6" class="text-center">').text('Loading history...')).appendTo($body);
  $('#online-linked-vouchers-print').attr('href',linkedPrintUrlTemplate.replace('__ONLINE_ID__',encodeURIComponent(id)));
  $('#online-history-modal').modal('show');
  $.ajax({url:historyUrlTemplate.replace('__ONLINE_ID__',id),dataType:'json'})
   .done(function(result){
    $body.empty();
    $.bankLinkedHistory.render($('#online-linked-voucher-rows'),result.linked_vouchers||[]);
    var impact=result.cascade_impact||{};
    $('#online-cascade-impact').removeClass('alert-light alert-success alert-warning')
      .addClass(impact.can_edit_directly?'alert-success':'alert-warning')
      .text(impact.reason||'The linked-voucher correction impact could not be verified.');

    var eligibility=result.eligibility||{};
    $('#online-eligibility-status')
      .removeClass('alert-light alert-success alert-warning')
      .addClass(eligibility.eligible?'alert-success':'alert-warning')
      .text((eligibility.eligible?'Eligible for future bank voucher: ':'Not eligible: ')+(eligibility.reason||'Verification pending.')+' No posting is performed here.');
    var events=result.events||[];
    if(!events.length){
     $('<tr>').append($('<td colspan="6" class="text-muted text-center">')
      .text('Pending source recorded. No bank confirmation yet.')).appendTo($body);
    }
    $.each(events,function(_,e){
     var $tr=$('<tr>');
     $('<td>').text((e.confirmed_at||'')+' / '+(e.actor_name||'User #'+e.actor_id)).appendTo($tr);
     $('<td>').text(e.from_status+' → '+e.to_status).appendTo($tr);
     $('<td>').text(e.statement_reference||'').appendTo($tr);
     $('<td>').text(e.verification_date||'').appendTo($tr);
     $('<td>').addClass('text-right').text(Number(e.original_amount).toLocaleString('en-PK',{minimumFractionDigits:2,maximumFractionDigits:2})).appendTo($tr);
     $('<td>').text(e.remarks||'—').appendTo($tr);
     $body.append($tr);
    });
   }).fail(function(xhr){
    var msg=xhr.responseJSON&&xhr.responseJSON.message?xhr.responseJSON.message:'Unable to load history.';
    $('#online-eligibility-status').removeClass('alert-success').addClass('alert-warning').text('Eligibility could not be checked.');
    $.bankLinkedHistory.failed($('#online-linked-voucher-rows'));
    $body.empty().append($('<tr>').append($('<td colspan="6" class="text-danger">').text(msg)));
   });
 });
 @can('finance online confirm')
 $rows.on('click','.online-confirm-button',function(){
  var $button=$(this);
  confirmRecord={id:String($button.attr('data-id')),type:$button.attr('data-type'),
   reference:$button.attr('data-reference'),amount:$button.attr('data-amount'),date:$button.attr('data-date')};
  var $form=$('#online-confirm-form');
  $form.trigger('reset');
  $('#online-confirm-errors').empty();
  $('#online-confirm-ref').text(confirmRecord.reference);
  $('#online-confirm-amount').text(Number(confirmRecord.amount).toLocaleString('en-PK',{minimumFractionDigits:2,maximumFractionDigits:2}));
  $('#online-verify-date').val(@json(date('Y-m-d'))).attr('min',confirmRecord.date);
  $('#online-confirm-notice').text(confirmRecord.type==='receipt'
   ?'Receipt IN: bank statement par receiving bank mein credit entry confirm karein. Sirf actual received amount verify hone par Confirm karein.'
   :'Payment OUT: bank statement par sending bank se debit entry confirm karein. Sirf actual deducted amount verify hone par Confirm karein.');
  $('#online-confirm-modal').modal('show');
 });
 $('#online-confirm-form').on('submit',function(e){
  e.preventDefault();
  if(confirmBusy||!confirmRecord)return;
  var errors=[],fieldErrors={};
  var date=$('#online-verify-date').val(),reference=$.trim($('#online-statement-reference').val());
  if(!date){errors.push('Verification date is required.');fieldErrors.verification_date='Verification date is required.';}
  if(date&&date<confirmRecord.date){errors.push('Verification date cannot be earlier than transaction date.');fieldErrors.verification_date='Date cannot be earlier than the transaction.';}
  if(!reference){errors.push('Bank statement reference is required.');fieldErrors.statement_reference='Bank statement reference is required.';}
  if(!$('#online-verified').prop('checked')){errors.push('Bank statement verification is mandatory.');fieldErrors.statement_verified='Bank statement verification is mandatory.';}
  if(errors.length){$('#online-confirm-errors').text(errors.join(' '));$.blueValidationFeedback.showErrors($('#online-confirm-form'),fieldErrors);toast('Please correct the highlighted fields.',true);return;}
  $('#online-confirm-errors').empty();
  if(!$.blueUiFeedback||!$.blueUiFeedback.available()){toast('Confirmation dialog unavailable.',true);return;}
  confirmBusy=true;$('#online-confirm-submit').prop('disabled',true);
  $.blueUiFeedback.confirm({
   icon:'warning',title:'Verify Bank Statement Before Confirmation',
   text:confirmRecord.type==='receipt'
    ?'Kya aap ne bank statement se verify kar liya hai ke amount relevant bank account mein credit ho chuka hai?'
    :'Kya aap ne bank statement se verify kar liya hai ke amount relevant bank account se debit ho chuka hai?',
   confirmButtonText:'Yes, Bank Verified',cancelButtonText:'Cancel',
   confirmButtonColor:'#168348',allowOutsideClick:false
  }).then(function(confirmed){
   if(!confirmed){confirmBusy=false;$('#online-confirm-submit').prop('disabled',false);return;}
   $.ajax({
    url:confirmUrlTemplate.replace('__ONLINE_ID__',confirmRecord.id),method:'POST',
    data:$('#online-confirm-form').serialize(),dataType:'json',headers:{Accept:'application/json'}
   }).done(function(data){
    toast(data.message||'Transaction confirmed.',false);
    $('#online-confirm-modal').modal('hide');
    load(1);
   }).fail(function(xhr){
    var msg=xhr.responseJSON&&xhr.responseJSON.message?xhr.responseJSON.message:'Unable to confirm online transaction.';
    $('#online-confirm-errors').text(msg);
    $.blueUiFeedback.failure($('#online-confirm-form'),xhr,msg);
   }).always(function(){confirmBusy=false;$('#online-confirm-submit').prop('disabled',false);});
  });
 });
 @endcan
 load(1);
});
</script>
@include('admin.finance.voucher.bank_linked_correction_script')
@endpush
