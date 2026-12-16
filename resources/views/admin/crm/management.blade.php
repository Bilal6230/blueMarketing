@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}?v=2">
<style>
#crm-management .tab-content{flex:1;min-height:0;display:flex;flex-direction:column}
#crm-management .tab-content>.active{display:flex;flex:1;min-height:0;flex-direction:column}
#crm-management .qa-summary{flex:0 0 auto;display:flex;align-items:center;gap:8px;padding:7px 10px;background:#f4f8ff;border-bottom:1px solid #cbd9e9;min-width:0}
#crm-management #qa-answer{font-size:13px;font-weight:600;color:#193d73;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;flex:1;min-width:0}
#crm-management .qa-summary .btn{flex-shrink:0}
.crm-management-modal textarea.form-control{height:auto!important;min-height:100px;resize:vertical}
.crm-management-modal .select2-container{width:100%!important;max-width:100%}
.crm-management-modal .select2-selection--multiple{min-height:40px;height:auto!important}
.crm-management-modal .select2-selection--single{min-height:40px}
.crm-management-modal .select2-container--bootstrap4 .select2-selection{border-color:#b9cbe1;border-radius:7px;font-size:13px}
.crm-management-modal .select2-container--bootstrap4 .select2-selection--single .select2-selection__rendered{line-height:38px}
#qa-answer-details{white-space:pre-wrap;overflow-wrap:anywhere}
</style>
@endpush
@section('content')
<div id="crm-management" class="content-wrapper bm-modern-accounts bm-user-directory" data-url="{{ route('crm.management.index',[],false) }}">
<div class="content-header"><div class="container-fluid d-flex align-items-center"><h1 class="m-0">Management Q&amp;A &amp; Accountability</h1><div class="ml-auto d-flex flex-wrap align-items-center" style="gap:4px">
@if($canManage)
<button type="button" class="btn btn-primary btn-sm" data-toggle="modal" data-target="#qa-question-editor"><i class="fas fa-question-circle mr-1"></i>Ask a question</button>
<button type="button" class="btn btn-success btn-sm" data-toggle="modal" data-target="#qa-note-editor">Add internal note</button>@endif @if($canTarget)<button type="button" class="btn btn-primary btn-sm" data-toggle="modal" data-target="#qa-target-editor">Activity target</button>@endif <a class="btn btn-outline-primary btn-sm" href="{{ route('crm.dashboard') }}">CRM Dashboard</a></div></div></div>
<section class="content"><div class="container-fluid">
<ul class="nav nav-tabs">@if($canManage)<li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#qa-report">Management Q&amp;A</a></li>@endif<li class="nav-item"><a class="nav-link {{ !$canManage?'active':'' }}" data-toggle="tab" href="#qa-notes">Internal notes &amp; mentions</a></li></ul>
<div class="tab-content">
@if($canManage)
<div id="qa-report" class="tab-pane active">
<div class="card bm-account-card" data-qa-directory="evidence"><div class="qa-summary"><div id="qa-answer" role="status">Ask a question to see authorized evidence.</div><button id="qa-details-button" type="button" class="btn btn-outline-primary btn-sm" data-toggle="modal" data-target="#qa-details" hidden>Answer details</button></div><div class="table-responsive bm-account-table-wrap"><table class="table table-bordered bm-account-table"><thead><tr><th>Reference</th><th data-sort="numeric">Value</th><th data-filter="none">Actions</th></tr></thead><tbody></tbody></table></div></div>
</div>
@endif
<div id="qa-notes" class="tab-pane {{ !$canManage?'active':'' }}"><div class="card bm-account-card" data-qa-directory="notes"><div class="table-responsive bm-account-table-wrap"><table class="table table-bordered bm-account-table"><thead><tr><th>Reference</th><th>Author</th><th data-filter="date">Created</th><th>Internal note</th><th data-filter="none">Actions</th></tr></thead><tbody>@include('admin.partials.table-skeleton-rows',['rowCount'=>10,'columnWidths'=>[50,80,90,180,45]])</tbody></table></div></div></div>
</div></div></section></div>
@if($canManage)
<div class="modal fade bm-user-modal crm-management-modal" id="qa-question-editor" tabindex="-1" aria-labelledby="qa-question-title">
<div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content">
<form id="qa-question" action="{{ route('crm.management.answer') }}" method="POST" data-ajax="off" novalidate>@csrf
<div class="modal-header"><h5 class="modal-title" id="qa-question-title">Ask a reporting question</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body">
<div class="form-group"><label for="qa-text">Question</label><input id="qa-text" name="question" maxlength="200" required class="form-control" placeholder="How many new leads?"></div>
@include('admin.crm.management_scope',['prefix'=>'qa-query'])
<div class="small text-muted mb-2">Examples: What is the conversion rate? How many overdue follow-ups? Show activity target achievement.</div>
<div class="text-danger qa-error" role="alert"></div>
</div>
<div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Ask</button></div>
</form></div></div></div>
<div class="modal fade bm-user-modal crm-management-modal" id="qa-details" tabindex="-1" aria-labelledby="qa-details-title"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="qa-details-title">Answer and report scope</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body"><div id="qa-answer-details"></div></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button></div>
</div></div></div>
@endif
@if($canTarget)
<div class="modal fade bm-user-modal crm-management-modal" id="qa-target-editor" tabindex="-1" aria-labelledby="qa-target-title"><div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content"><form action="{{ route('crm.management.target') }}" method="POST" data-ajax="off" novalidate>@csrf
<div class="modal-header"><h5 class="modal-title" id="qa-target-title">Configure activity target</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body">@include('admin.crm.management_scope',['prefix'=>'qa-target'])
<div class="form-group"><label for="qa-target-number">Structured activity target</label><input id="qa-target-number" class="form-control" type="number" name="target" min="1" max="99999999" required></div><small class="text-muted">Saving replaces the target for this exact scope and date range. Employee-only targets also appear in KPI Reports.</small><div class="text-danger qa-error" role="alert"></div></div>
<div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div></form></div></div></div>
@endif
@if($canManage)
<div class="modal fade bm-user-modal crm-management-modal" id="qa-note-editor" tabindex="-1" aria-labelledby="qa-note-title"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form action="{{ route('crm.management.note') }}" method="POST" data-ajax="off" novalidate>@csrf
<div class="modal-header"><h5 class="modal-title" id="qa-note-title">Add internal accountability note</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body"><input type="hidden" name="request_key"><div class="form-group"><label for="qa-lead">Lead ID</label><input type="number" class="form-control" name="lead" id="qa-lead" min="1" required></div>
<div class="form-group"><label for="qa-note-text">Internal note</label><textarea class="form-control" id="qa-note-text" name="note" rows="4" minlength="3" maxlength="2000" required></textarea></div>
<div class="form-group"><label for="qa-mentions">@mentions</label><select id="qa-mentions" name="mentions[]" class="form-control qa-search-select" multiple data-placeholder="Search and select employees">@foreach($options['employees'] as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select><small class="text-muted">Mentioned users must already have access to this lead. Notes are visible only to the author and mentioned users with current record access.</small></div><div class="text-danger qa-error" role="alert"></div></div>
<div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div></form></div></div></div>
@endif
@endsection
@push('script')
<script src="{{ asset('js/blue-multi-directory.js') }}?v=4"></script>
<script src="{{ asset('js/crm-management.js') }}?v=2"></script>
@endpush
