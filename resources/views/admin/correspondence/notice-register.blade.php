@extends('admin.layouts.master')
@section('title','Notice Register')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}">
<style>
#noticeRegister .bm-account-table-wrap{flex:1 1 0%!important;height:0!important;min-height:0!important;overflow:auto!important}
#noticeRegister .notice-summary{display:grid;grid-template-columns:repeat(5,minmax(0,1fr));gap:8px;margin-bottom:10px}
#noticeRegister .notice-summary button{background:white;border:1px solid #cbd9e8;border-radius:7px;padding:10px;text-align:left;color:#173b64}
#noticeRegister .notice-summary button.active{border-color:#2563eb;background:#eaf1fa}
#noticeRegister .notice-summary strong{display:block;font-size:20px}
#noticeRegister .notice-history-heading{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:8px}
#noticeRegister .notice-history-heading h1{margin:0}
#noticeRegister .notice-history-links{display:flex;align-items:center;justify-content:flex-end;flex-wrap:wrap;gap:6px;margin-left:auto}
#noticeRegister .notice-register-actions{margin-left:auto;display:flex;gap:6px}
#noticeDetailsModal .modal-dialog{max-width:1100px;width:calc(100vw - 48px)}
#noticeDetailsModal .modal-body{max-height:65vh;overflow:auto}
#noticeDetailsModal .notice-detail-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px}
#noticeDetailsModal iframe{width:100%;height:350px;border:1px solid #ccd7e5}
@media(max-width:800px){#noticeRegister .notice-summary{grid-template-columns:repeat(2,1fr)}#noticeDetailsModal .notice-detail-grid{grid-template-columns:1fr}}
</style>
@endpush
@section('content')
<div id="noticeRegister" data-can-whatsapp="{{ \App\Services\Communication\WhatsAppAccess::allows(auth()->user(), (int) getSelectedTown(), 'correspondence notice dispatch', 'correspondence notice print') ? 1 : 0 }}" data-can-consent="{{ auth()->user()->can('update lead') ? 1 : 0 }}" data-can-notice-print="{{ auth()->user()->can('correspondence notice print') ? 1 : 0 }}" data-can-notice-dispatch="{{ auth()->user()->can('correspondence notice dispatch') ? 1 : 0 }}" data-can-notice-view="{{ auth()->user()->can('correspondence notice view') ? 1 : 0 }}" data-can-notice-generate="{{ auth()->user()->can('correspondence notice generate') ? 1 : 0 }}" class="content-wrapper bm-modern-accounts bm-user-directory" data-plot="{{ $historyPlot ?? '' }}" data-url="{{ route('correspondence.notices.records') }}" data-print="{{ route('correspondence.notices.printBatch') }}" data-csrf="{{ csrf_token() }}">
<div class="content-header"><div class="container-fluid notice-history-heading"><h1>{{ isset($historyPlot) ? 'Notice History — Plot '.$historyPlotName : 'Notice Register' }}</h1>
@isset($historyPlot)<div class="notice-history-links"><a href="{{ route('project.plot.history',$historyPlot) }}" class="btn btn-sm btn-outline-primary">Plot Booking History</a>
@can('correspondence notice view')<a href="{{ route('correspondence.notices.register') }}" class="btn btn-sm btn-outline-primary">All Notices</a>@endcan
</div>@endisset
</div></div>
<section class="content"><div class="container-fluid"><div class="notice-summary">
@foreach(['All','Generated','Printed','Dispatched','Delivered'] as $status)
<button type="button" data-summary="{{ $status }}" class="{{ $status==='All'?'active':'' }}"><span>{{ $status==='All'?'Total notices':$status }}</span><strong>—</strong></button>
@endforeach
</div><div class="card bm-account-card">
<div class="bm-modern-export-toolbar bm-export-placeholder"><div class="notice-register-actions bm-user-toolbar-actions">
@if(auth()->user()->can('correspondence notice generate') && auth()->user()->can('correspondence notice view'))<a class="btn btn-sm btn-success" href="{{ route('correspondence.notices.page') }}">Generate notices</a>@endif
@if(\App\Services\Communication\WhatsAppAccess::allows(auth()->user(), (int) getSelectedTown(), 'correspondence notice dispatch', 'correspondence notice print'))
<button type="button" id="nrBulkWhatsApp" class="btn btn-sm btn-outline-success">Prepare selected (0)</button>@endif
<button id="nrRefresh" class="btn btn-sm btn-outline-primary">Refresh</button></div></div>
<div class="card-body table-responsive bm-account-table-wrap"><table id="nrTable" class="table table-bordered bm-account-table"><thead><tr>
@foreach(['serial'=>'Notice No','issue_date'=>'Date','plot_no'=>'Plot','recipient'=>'Customer','category'=>'Type','subject'=>'Subject','Total_Amount'=>'Total Amount','Paid_Amount'=>'Paid Amount','Short_Amount'=>'Short Amount','Total_Fine'=>'Fine','Due_Date'=>'Due Date','status'=>'Status','courier'=>'Courier','tracking'=>'Tracking No'] as $key=>$label)
<th><span>{{ $label }}</span><button class="bm-account-col" type="button" data-key="{{ $key }}" aria-label="Sort or filter {{ $label }}"><i class="fas fa-caret-down"></i></button></th>
@endforeach
<th>Action</th></tr></thead><tbody id="nrRows">
@for($i=0;$i<6;$i++)<tr class="bm-cell-skeleton-row">
@for($j=0;$j<15;$j++)<td><span class="bm-cell-skeleton"></span></td>@endfor
</tr>@endfor
</tbody></table></div>
<div class="bm-account-footer"><div class="bm-account-footer-left"><small id="nrCount">Loading records...</small><select id="nrSize" aria-label="Rows per page">
@foreach([10,25,50,100] as $size)<option value="{{ $size }}" @selected($size===25)>{{ $size }}</option>@endforeach
</select><button id="nrReset" class="btn btn-sm btn-outline-secondary">Reset filters</button></div><div id="nrPages" class="bm-account-pages"></div></div>
</div></div></section></div>
<div class="modal fade bm-user-modal" id="noticeDetailsModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Notice details &amp; audit</h5><button class="close" data-dismiss="modal" aria-label="Close">&times;</button></div><div class="modal-body"><div class="notice-detail-grid"><div><div id="nrDetails"></div><h6>Audit history</h6><div id="nrEvents"></div><h6>Saved PDFs</h6><div id="nrPdfs"></div></div><iframe id="nrFrame" sandbox title="Saved notice"></iframe></div></div><div class="modal-footer"><button class="btn btn-secondary" data-dismiss="modal">Close</button></div></div></div></div>
<div class="modal fade bm-user-modal" id="noticeDispatchModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Update notice status</h5><button class="close" data-dismiss="modal" aria-label="Close">&times;</button></div><form id="nrDispatchForm" novalidate><div class="modal-body"><label>Status</label><select name="status" class="form-control mb-2" required></select><div id="nrMethod" hidden><label>Dispatch method</label><select name="method" class="form-control mb-2"><option value="Hand">Hand delivery</option><option value="Courier">Courier</option></select><div id="nrCourier" hidden><label>Courier company</label><input name="courier" maxlength="100" class="form-control mb-2"><label>Tracking number</label><input name="tracking" maxlength="100" class="form-control mb-2"></div></div><div id="nrDelivery" hidden><label>Delivery date</label><input type="date" name="delivery_date" class="form-control mb-2"><label>Delivery evidence (PDF / JPG / PNG)</label><input type="file" id="nrProof" accept=".pdf,.jpg,.jpeg,.png" multiple class="form-control mb-2"><small>Up to three files, 2 MB each / 4 MB total.</small></div><label>Note (optional)</label><textarea name="note" maxlength="500" class="form-control"></textarea></div><div class="modal-footer"><button type="submit" class="btn btn-primary">Update</button><button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button></div></form></div></div></div>
<div class="modal fade bm-user-modal" id="nrWhatsAppModal" tabindex="-1" aria-labelledby="nrWaTitle"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" id="nrWaTitle">WhatsApp — manual dispatch</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div><div class="modal-body"><p id="nrWaStatus" role="status"></p><p class="small">Use only verified customer consent and the individual saved PDF. Open the chat, download and attach the PDF manually, verify the recipient again, then send in WhatsApp. Confirm only after actually sending. No automated delivery or read receipt.</p><div id="nrWaActions" class="d-flex flex-wrap" style="gap:8px"></div>
@can('update lead')<form id="nrWaConsent" novalidate class="mt-3" style="display:none"><h6>Record customer consent decision</h6><label for="nrWaDecision">Decision</label><select id="nrWaDecision" name="decision" class="form-control mb-2" required><option value="">Select decision</option><option value="opt_in">Opt in</option><option value="opt_out">Opt out</option></select><label for="nrWaEvidence">Verified evidence reference</label><input id="nrWaEvidence" name="evidence" class="form-control mb-2" required maxlength="120" pattern="[A-Za-z0-9][A-Za-z0-9_.:\-]{0,119}"><small class="text-muted">Reference independently verified customer evidence; never enter phone numbers, CNIC or message text.</small><div class="form-check mt-2"><input type="checkbox" id="nrWaAttested" name="attested" class="form-check-input" required><label class="form-check-label" for="nrWaAttested">I verified the customer's explicit decision and evidence.</label></div><button type="submit" class="btn btn-primary btn-sm mt-2">Record decision</button></form>@endcan
</div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button></div></div></div></div>
@endsection
@push('script')
<script src="{{ asset('js/correspondence-attachments.js') }}?v=1"></script>
<script src="{{ asset('js/correspondence-notice-register.js') }}?v=104"></script>
@endpush
