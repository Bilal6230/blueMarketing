@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}?v=2">
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts" id="crm-tickets-page" data-url="{{ route('crm.tickets.index',[],false) }}">
<div class="content-header"><div class="container-fluid d-flex align-items-center"><h1 class="m-0">CRM Tickets</h1><div class="ml-auto"><a href="{{ route('crm.dashboard') }}" class="btn btn-outline-primary btn-sm">CRM Dashboard</a>
@if($canCreate)<button type="button" id="crm-ticket-new" class="btn btn-success btn-sm"><i class="fas fa-plus"></i> New Ticket</button>@endif</div></div></div>
<section class="content"><div class="container-fluid"><div class="card bm-account-card">
<div class="p-2 d-flex flex-wrap align-items-center" style="gap:8px"><input id="crm-ticket-search" class="form-control form-control-sm w-auto" placeholder="Subject or ticket reference" aria-label="Search tickets">
<select id="crm-ticket-status" class="form-control form-control-sm w-auto" aria-label="Filter status"><option value="">All statuses</option>@foreach(\App\Support\Crm\Tickets::STATES as $state)<option value="{{ $state }}">{{ ucwords(str_replace('_',' ',$state)) }}</option>@endforeach</select>
<button type="button" class="btn btn-outline-secondary btn-sm" id="crm-ticket-reset">Reset filters</button></div>
<div id="crm-ticket-message" role="status" class="px-2 small text-muted"></div>
<div class="table-responsive bm-account-table-wrap"><table class="table table-bordered bm-account-table"><thead><tr>@foreach(['reference'=>'Reference','customer'=>'Customer','subject'=>'Subject','category'=>'Category','priority'=>'Priority','status'=>'Status','assignee'=>'Assigned employee','department'=>'Department','due_date'=>'Due date','actions'=>'Actions'] as $key=>$heading)<th data-key="{{ $key }}"><span>{{ $heading }}</span>@if($key!=='actions')<button type="button" class="bm-account-col" aria-label="Sort or filter {{ $heading }}" aria-expanded="false"><i class="fas fa-caret-down"></i></button>@endif</th>@endforeach</tr></thead><tbody id="crm-ticket-rows">@include('admin.partials.table-skeleton-rows',['rowCount'=>10,'columnWidths'=>[90,80,90,65,55,55,85,65,70,40]])</tbody></table></div>
<div class="bm-account-footer"><div class="bm-account-footer-left"><small id="crm-ticket-count"></small><select id="crm-ticket-length" aria-label="Rows per page">@foreach([10,25,50,100] as $size)<option value="{{ $size }}" @selected($size===25)>{{ $size }}</option>@endforeach</select></div><div id="crm-ticket-pages" class="bm-account-pages"></div></div>
</div></div></section></div>
@if($canCreate)
<div class="modal fade bm-user-modal" id="crm-ticket-create" tabindex="-1" aria-labelledby="crm-ticket-create-title"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
<form method="POST" action="{{ route('crm.tickets.store') }}" data-ajax="off" novalidate>@csrf
<div class="modal-header"><h5 class="modal-title" id="crm-ticket-create-title">New Ticket</h5><button class="close" type="button" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body"><input name="request_key" type="hidden">
<div class="row">
<div class="form-group col-md-6"><label>CRM lead number *</label><input name="lead_id" type="number" min="1" required class="form-control"><small class="text-muted">Use the lead number from CRM Lead Setup.</small></div>
<div class="form-group col-md-6"><label>Assigned employee *</label><select name="assigned_to" required class="form-control"><option value="">Select employee</option>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></div>
<div class="form-group col-md-4"><label>Category *</label><select name="category" required class="form-control">@foreach($categories as $code=>$label)<option value="{{ $code }}">{{ $label }}</option>@endforeach</select></div>
<div class="form-group col-md-4"><label>Priority *</label><select name="priority" required class="form-control">@foreach(\App\Support\Crm\Tickets::PRIORITIES as $priority)<option value="{{ $priority }}" @selected($priority==='medium')>{{ ucfirst($priority) }}</option>@endforeach</select></div>
<div class="form-group col-md-4"><label>Due date</label><input type="date" name="due_date" class="form-control"></div>
<div class="form-group col-12"><label>Subject *</label><input name="subject" maxlength="255" required class="form-control"></div>
<div class="form-group col-12"><label>Details *</label><textarea name="description" maxlength="5000" required rows="4" class="form-control"></textarea></div>
</div></div><div class="modal-footer"><button type="button" data-dismiss="modal" class="btn btn-secondary">Cancel</button><button type="submit" class="btn btn-primary">Save Ticket</button></div>
</form></div></div></div>
@endif
<div class="modal fade" id="crm-ticket-view" tabindex="-1" aria-labelledby="crm-ticket-view-title"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5 id="crm-ticket-view-title" class="modal-title">Ticket Details</h5><button class="close" type="button" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body"><div id="crm-ticket-details"></div><h6 class="mt-3">Activity history</h6><div id="crm-ticket-history"></div></div>
<div class="modal-footer"><button type="button" class="btn btn-outline-primary" id="crm-ticket-note">Add Note</button><button type="button" class="btn btn-outline-primary" id="crm-ticket-move">Update Status</button><button type="button" class="btn btn-outline-primary" id="crm-ticket-assign">Reassign</button><button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button></div>
</div></div></div>
<div class="modal fade" id="crm-ticket-change" tabindex="-1" aria-labelledby="crm-ticket-change-title"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><form method="POST" data-ajax="off" novalidate>@csrf
<div class="modal-header"><h5 id="crm-ticket-change-title" class="modal-title">Update Ticket</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body"><input type="hidden" name="action"><input type="hidden" name="version"><input type="hidden" name="request_key">
<div class="form-group" data-ticket-field="note"><label>Note visibility</label><select name="visibility" class="form-control"><option value="internal">Internal — staff only</option><option value="customer">Customer-facing draft</option></select></div>
<div class="form-group" data-ticket-field="status"><label>New status</label><select name="status" class="form-control"></select></div>
<div class="form-group" data-ticket-field="assign"><label>Assigned employee</label><select name="assigned_to" class="form-control"><option value="">Select employee</option>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></div>
<div class="form-group"><label>Note / reason / resolution *</label><textarea name="body" required maxlength="4000" rows="4" class="form-control"></textarea></div>
</div><div class="modal-footer"><button type="button" data-dismiss="modal" class="btn btn-secondary">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
</form></div></div></div>
@endsection
@push('script')
<script src="{{ asset('js/crm-tickets.js') }}?v=4"></script>
@endpush
