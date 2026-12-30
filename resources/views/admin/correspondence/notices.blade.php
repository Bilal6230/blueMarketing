@extends('admin.layouts.master')
@section('title','Automatic Notices & Circulars')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}?v=2">
<link rel="stylesheet" href="{{ asset('template/admin/plugins/summernote/summernote-lite.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/correspondence-editor.css') }}?v=3">
<style>
#noticeComposeModal .modal-dialog{width:calc(100vw - 48px)!important;max-width:1440px!important;margin:0 auto!important;min-height:100%!important;padding:24px 0}
#noticeComposeModal .modal-content{height:min(82dvh,820px)!important;max-height:calc(100dvh - 96px)!important;display:flex;overflow:hidden}
#noticeComposeModal .modal-header,#noticeComposeModal .modal-footer{flex:0 0 auto}
#noticeComposeModal .modal-body{flex:1 1 auto;min-height:0;max-height:none!important;overflow:hidden!important;padding:14px 18px;background:#f4f7fb}
#noticeComposeModal .notice-compose-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:16px;height:100%;min-height:0}
#noticeComposeModal .notice-compose-pane{min-width:0;min-height:0;display:flex;flex-direction:column;background:#fff;border:1px solid #cbd9e8;border-radius:8px;overflow:hidden}
#noticeComposeModal .notice-pane-title{font-weight:700;color:#173b64;background:#eaf1fa;border-bottom:1px solid #cbd9e8;padding:10px 14px;flex:none}
#noticeComposeModal .notice-editor-fields{padding:12px;overflow:auto;flex:1;min-height:0}
#noticeComposeModal .form-group{margin-bottom:10px}
#noticeComposeModal label{font-size:13px;font-weight:650;color:#344d6c}
#noticeComposeModal .form-control{font-size:13px}
#noticeComposeModal .notice-preview-toolbar{display:flex;align-items:center;gap:8px;padding:10px 12px;border-bottom:1px solid #dbe4ef;flex:none}
#noticeComposeModal #noticeComposeFrame{flex:1 1 auto;min-height:0;width:100%;height:auto;border:0;background:#fff}
#noticeComposeModal #noticeComposeFrame[hidden]{display:none}
#noticeComposeModal #noticeComposeEmpty{flex:1;display:grid;place-content:center;text-align:center;color:#64748b;padding:24px}
#noticeComposeModal #noticeComposeEmpty[hidden]{display:none}
#noticeComposeModal #noticeComposeResult{padding:8px 12px;flex:none;max-height:72px;overflow:auto;font-size:13px}
#noticeComposeModal .notice-footer-info{margin-right:auto;color:#526780;font-size:13px}
#noticeVariablesModal .modal-dialog{max-width:1000px!important;width:calc(100vw - 48px)!important}
#noticeVariablesModal .modal-body{overflow:auto}
#noticeVariablesModal thead th{position:sticky;top:0;background:#eaf1fa;z-index:1}
#noticeVariablesModal .table td,#noticeVariablesModal .table th{padding:8px 12px;font-size:13px}
@media(max-width:850px){#noticeComposeModal .modal-dialog{width:calc(100vw - 20px)!important;margin:0 auto!important;padding:10px 0}#noticeComposeModal .modal-content{height:82dvh!important;max-height:calc(100dvh - 40px)!important}#noticeComposeModal .notice-compose-grid{display:flex;flex-direction:column;height:auto}#noticeComposeModal .modal-body{overflow:auto!important}#noticeComposeModal .notice-editor-fields{overflow:visible}#noticeComposeModal .notice-preview-pane{min-height:460px}#noticeComposeModal #noticeComposeFrame{min-height:350px}}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts bm-user-directory" id="noticeAudience" data-can-notice-generate="{{ auth()->user()->can('correspondence notice generate') ? 1 : 0 }}" data-can-notice-print="{{ auth()->user()->can('correspondence notice print') ? 1 : 0 }}" data-can-template-view="{{ auth()->user()->can('correspondence template view') ? 1 : 0 }}" data-can-profile-view="{{ auth()->user()->can('correspondence profile view') ? 1 : 0 }}" data-print="{{ route('correspondence.notices.printBatch') }}" data-profiles="{{ route('correspondence.profiles.index') }}" data-compose="{{ route('correspondence.notices.compose') }}" data-templates="{{ route('correspondence.templates.index') }}" data-variables="{{ route('correspondence.notices.variables') }}" data-selection="{{ route('correspondence.notices.selection') }}" data-csrf="{{ csrf_token() }}" data-url="{{ route('correspondence.notices.audience') }}">
<div class="content-header"><div class="container-fluid"><div class="row mb-2"><div class="col-sm-6"><h1 class="m-0">Automatic Notices &amp; Circulars</h1></div><div class="col-sm-6"><ol class="breadcrumb float-sm-right"><li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Dashboard</a></li><li class="breadcrumb-item active">Notice Audience</li></ol></div></div></div></div>
<section class="content"><div class="container-fluid"><div class="row"><div class="col-12"><div class="card bm-account-card">
<div class="bm-modern-export-toolbar bm-export-placeholder">
@foreach(['Copy','CSV','Excel','PDF','Print','Column Visibility'] as $label)<button type="button" class="bm-modern-export-btn" disabled>{{ $label }}</button>@endforeach
<div class="bm-user-toolbar-actions">@if(auth()->user()->hasAnyRole(['admin','superadmin']) && auth()->user()->can('read setting') && auth()->user()->can('update setting'))<a href="{{ route('setting.index',['tab'=>'financial-account-mapping','notice_fines'=>1]) }}" class="btn btn-sm btn-outline-primary mr-2">Fine Type Mapping</a>@endif<a href="{{ route('correspondence.notices.register') }}" class="btn btn-sm btn-outline-primary mr-2">Notice Register</a><button @cannot('correspondence notice generate') style="display:none!important" @endcannot type="button" id="noticeCompose" class="btn btn-sm btn-success mr-2" disabled><i class="fas fa-plus"></i> Generate notice</button><button @cannot('correspondence notice generate') style="display:none!important" @endcannot type="button" id="noticeVariables" class="btn btn-sm btn-outline-primary mr-2" disabled>Preview variables</button><button @cannot('correspondence notice generate') style="display:none!important" @endcannot type="button" id="noticeValidate" class="btn btn-sm btn-outline-primary mr-2" disabled>Validate selection</button><button @cannot('correspondence notice generate') style="display:none!important" @endcannot type="button" id="noticeClearSelection" class="btn btn-sm btn-outline-secondary mr-2" disabled>Clear selection</button><small id="noticeSelected" class="mr-2" aria-live="polite">Selected: 0</small><button type="button" class="btn btn-sm btn-outline-primary mr-2" id="noticeGeneral" aria-pressed="false">General Circular</button><small class="text-muted mr-2" id="noticeAsOf">Current ledger evidence</small><button type="button" id="noticeReload" class="btn btn-sm btn-outline-primary"><i class="fas fa-sync-alt mr-1"></i> Refresh</button></div>
</div>
<div class="card-body table-responsive bm-account-table-wrap">
<table id="noticeTable" class="table table-bordered bm-account-table"><thead><tr><th class="text-center"><span>Selection</span> <input type="checkbox" id="noticeSelectAll" aria-label="Select all eligible filtered recipients across pages" title="Select all eligible filtered recipients across pages" disabled></th>
@foreach(['booking_id'=>'Booking ID','plot_no'=>'Plot No','block_name'=>'Block','customer_name'=>'Customer Name','phone'=>'Phone Number','plot_size'=>'Plot Size','booking_date'=>'Booking Date','sale_cents'=>'Total Amount','paid_cents'=>'Verified Paid','transferred_credit_cents'=>'Transferred Credit','pending_cents'=>'Pending Payment','due_cents'=>'Due Amount','short_cents'=>'Short Amount','fine_outstanding_cents'=>'Outstanding Fine','oldest_unpaid_date'=>'Oldest Unpaid Date','overdue_days'=>'Overdue Days','upcoming_cents'=>'Upcoming Amount','next_unpaid_date'=>'Next Unpaid Date','evidence_status'=>'Ledger Status'] as $key=>$label)
<th><span>{{ $label }}</span><button type="button" class="bm-account-col" data-key="{{ $key }}" aria-label="Sort or filter {{ $label }}" aria-expanded="false"><i class="fas fa-caret-down"></i></button></th>
@endforeach
</tr></thead><tbody id="noticeRows">
@for($i=0;$i<6;$i++)<tr class="bm-cell-skeleton-row" aria-hidden="true">@for($j=0;$j<19;$j++)<td><span class="bm-cell-skeleton"></span></td>@endfor</tr>@endfor
</tbody></table></div>
<div class="bm-account-footer"><div class="bm-account-footer-left"><small id="noticeCount" class="text-muted">Loading records...</small><select id="noticeSize" aria-label="Rows per page">@foreach([10,25,50,100] as $size)<option value="{{ $size }}" @selected($size===25)>{{ $size }}</option>@endforeach</select><button id="noticeReset" type="button" class="btn btn-sm btn-outline-secondary">Reset filters</button></div><div class="bm-account-pages" id="noticePages"></div></div>
</div></div></div></div></section></div>
<div class="modal fade bm-user-modal" id="noticeVariablesModal" tabindex="-1" role="dialog" aria-labelledby="noticeVariablesTitle">
<div class="modal-dialog modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="noticeVariablesTitle">Actual Notice Variables</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body"><p class="text-muted">Preview only. Notice number is reserved at issuance. Due date defaults to an unpaid installment date; an explicit deadline overrides it. Report-only amounts are not verified for issuance.</p>
<div class="form-group"><label for="noticeDeadline">Payment deadline (optional)</label><input type="date" id="noticeDeadline" class="form-control" min="{{ now()->toDateString() }}"></div>
<div class="table-responsive"><table class="table table-bordered table-striped"><thead><tr><th>Variable</th><th>Actual value</th></tr></thead><tbody id="noticeVariableRows"></tbody></table></div></div>
<div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button></div>
</div></div></div>
<div class="modal fade bm-user-modal" id="noticeComposeModal" tabindex="-1" aria-labelledby="noticeComposeTitle">
<div class="modal-dialog modal-xl modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="noticeComposeTitle">Compose notice</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body">
<div class="notice-compose-grid"><section class="notice-compose-pane"><div class="notice-pane-title">Notice editor</div><div class="notice-editor-fields">
<div class="row"><div class="col-md-6 form-group"><label for="noticeTemplate">Existing template</label><select id="noticeTemplate" class="form-control"><option value="">Custom notice</option></select>
@can('correspondence template view')
<small class="form-text text-muted">More built-in templates are available from <a href="{{ route('correspondence.prototype') }}" target="_blank" rel="noopener">Letterhead Editor → Template Manager</a>. @can('correspondence template create') Use Install missing default notices in the selected project. @endcan</small>
@endcan
</div><div class="col-md-6 form-group"><label for="noticeSubject">Subject</label><input id="noticeSubject" class="form-control" maxlength="250"></div></div>
<div class="form-group"><label for="noticeCategory">Notice type</label><select id="noticeCategory" class="form-control" required>@foreach(\App\Services\Correspondence\NoticeRequest::FINANCIAL_CATEGORIES as $category)<option value="{{ $category }}">{{ $category }}</option>@endforeach<option value="General Circular">General Circular</option><option value="Possession Notice">Possession Notice</option><option value="Development Charges Notice">Development Charges Notice</option></select></div>
<div class="form-group"><label for="noticeIssueDeadline">Payment deadline (optional)</label><input id="noticeIssueDeadline" type="date" class="form-control" min="{{ now()->toDateString() }}"></div>
<div class="form-group"><label>Insert variable</label><select id="noticeTag" class="form-control"><option value="">Choose variable</option>
@foreach(\App\Services\Correspondence\TemplateContent::TAGS as $tag)
<option value="{{ $tag }}">{{ $tag }}</option>
@endforeach
</select></div><div class="mb-2"><button type="button" id="noticeRTL" class="btn btn-sm btn-outline-primary">Urdu RTL</button> <button type="button" id="noticeLTR" class="btn btn-sm btn-outline-primary">English LTR</button></div><div id="noticeBody"></div>
</div></section><section class="notice-compose-pane notice-preview-pane"><div class="notice-pane-title" id="noticePreviewTitle">Recipient preview</div><div class="notice-preview-toolbar"><button type="button" id="noticePreviewPrev" class="btn btn-sm btn-outline-primary" disabled>Previous</button><select id="noticePreviewRecipient" class="form-control form-control-sm" aria-label="Preview recipient" disabled></select><button type="button" id="noticePreviewNext" class="btn btn-sm btn-outline-primary" disabled>Next</button></div><div id="noticeComposeResult" role="status"></div>
<div id="noticePrintSettings" class="p-2 border-bottom" hidden>
<div class="form-row"><div class="col-7"><label for="noticePrintProfile">Letterhead profile</label><select id="noticePrintProfile" class="form-control form-control-sm"><option value="">Custom settings</option></select></div><div class="col-5"><label for="noticePrintSize">Paper size</label><select id="noticePrintSize" class="form-control form-control-sm">@foreach(['a4'=>'A4','legal'=>'Legal','letter'=>'Letter','executive'=>'Executive','custom'=>'Custom'] as $k=>$v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select></div></div>
<div class="form-row mt-2" id="noticePrintDimensions" hidden><div class="col"><label>Width (mm)</label><input id="noticePrintW" type="number" min="100" max="500" value="210" class="form-control form-control-sm"></div><div class="col"><label>Height (mm)</label><input id="noticePrintH" type="number" min="100" max="500" value="297" class="form-control form-control-sm"></div></div>
<div class="form-row mt-2">@foreach(['Top'=>25,'Right'=>20,'Bottom'=>25,'Left'=>20,'Font'=>12,'Line'=>1.6] as $k=>$v)<div class="col"><label for="noticePrint{{ $k }}">{{ $k }}{{ in_array($k,['Top','Right','Bottom','Left'])?' mm':'' }}</label><input id="noticePrint{{ $k }}" type="number" step="0.1" value="{{ $v }}" class="form-control form-control-sm"></div>@endforeach</div>
<div class="d-flex flex-wrap align-items-center mt-2"><label class="mr-3"><input type="checkbox" id="noticePrintSerial"> Header serial</label><label class="mr-3"><input type="checkbox" id="noticePrintDate"> Header date</label><label><input type="checkbox" id="noticePrintQr"> Plot ledger QR</label></div>
<div class="d-flex flex-wrap" style="gap:6px"><button @cannot('correspondence notice print') style="display:none!important" @endcannot type="button" id="noticePaperPreview" class="btn btn-sm btn-outline-primary">Paper preview</button><button @cannot('correspondence notice print') style="display:none!important" @endcannot type="button" id="noticeSinglePdf" class="btn btn-sm btn-outline-primary">Current PDF</button><button @cannot('correspondence notice print') style="display:none!important" @endcannot type="button" id="noticeBulkPdf" class="btn btn-sm btn-primary">All notices PDF</button></div><small id="noticePdfLink" class="d-block mt-1"></small></div><div id="noticeComposeEmpty"><i class="far fa-file-alt fa-2x mb-3"></i><strong>Notice preview</strong><span>Click Preview selected to review each recipient.</span></div><iframe id="noticeComposeFrame" sandbox title="Actual recipient preview" hidden></iframe></section></div>
</div><div class="modal-footer"><span id="noticeComposeCount" class="notice-footer-info"></span><button type="button" id="noticeActualPreview" class="btn btn-outline-primary">Preview selected</button><button type="button" id="noticeIssue" class="btn btn-success" disabled>Generate</button><button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button></div>
</div></div></div>
@endsection
@push('script')
<script src="{{ asset('template/admin/plugins/summernote/summernote-lite.min.js') }}"></script>
<script src="{{ asset('js/correspondence-notices.js') }}?v=2026-12-30-104"></script>
@endpush
