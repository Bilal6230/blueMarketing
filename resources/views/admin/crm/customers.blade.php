@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}">
<style>
#crm-customer-profile .modal-dialog{max-width:1200px}
#crm-customer-profile .modal-body{overflow:auto;min-height:0}
#crm-customer-profile .modal-content{max-height:calc(100dvh - 48px)}
#crm-customer-profile .crm-profile-tabs{gap:4px;flex-wrap:wrap}
#crm-customer-profile .crm-profile-details{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:8px;overflow-wrap:anywhere}
#crm-customer-profile td{white-space:pre-wrap;overflow-wrap:anywhere;max-width:420px}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts" data-account-kind="crm-customers">
<div class="content-header"><div class="container-fluid"><div class="row align-items-center">
<div class="col-sm-5"><h1 class="m-0">Customers</h1></div>
<div class="col-sm-7 d-flex justify-content-end">
<form id="crm-customer-search-form" class="d-flex mr-2" role="search">
<input class="form-control form-control-sm" name="q" id="crm-customer-search" maxlength="120" value="{{ $q }}" placeholder="ID, name, phone or email" aria-label="Search customers">
<button class="btn btn-primary btn-sm ml-1" type="submit">Search</button></form>
<a class="btn btn-outline-primary btn-sm" href="{{ route('crm.lead.index') }}">All Leads</a>
</div></div></div></div>
<section class="content"><div class="container-fluid"><div class="row"><div class="col-12"><div class="card bm-account-card">
<div class="bm-modern-export-toolbar bm-export-placeholder">@foreach(['Copy','CSV','Excel','PDF','Print','Column Visibility'] as $label)<button type="button" class="bm-modern-export-btn" disabled>{{ $label }}</button>@endforeach</div>
<div class="card-body table-responsive bm-account-table-wrap">
<table id="bmAccountDirectory" class="table table-bordered bm-account-table bm-pending-directory" data-initial-skeleton="true" data-lead-total="{{ $total }}" data-lead-page="{{ $page }}" data-lead-length="{{ $length }}">
<thead><tr>@foreach(['Customer ID','Name','Phone','Email','Business Type','Lead Source','City','Actions'] as $heading)<th data-filter="{{ $heading==='Actions'?'none':'text' }}">{{ $heading }}</th>@endforeach</tr></thead>
<tbody>@include('admin.partials.table-skeleton-rows',['rowCount'=>10,'columnWidths'=>[45,100,80,90,80,70,60,45]])@include('admin.crm.customer_rows')</tbody></table></div>
<div class="bm-account-footer bm-account-footer-placeholder"><small>Loading records...</small></div>
</div></div></div></div></section></div>
@endsection
@section('modal')
<div class="modal fade" id="crm-customer-profile" tabindex="-1" aria-labelledby="crm-customer-title"><div class="modal-dialog modal-xl modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="crm-customer-title">Customer 360</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body">
<div class="crm-profile-summary mb-3"></div>
<div class="nav nav-pills crm-profile-tabs mb-3" role="group" aria-label="Profile sections">
@foreach(['overview'=>'Overview','purchases'=>'Purchases','leads'=>'Leads','activities'=>'Activities','calls'=>'Calls','proposals'=>'Proposals','recovery'=>'Recovery','timeline'=>'Timeline','tickets'=>'Tickets','chat'=>'Chat','email'=>'Email','projects'=>'Projects','invoices'=>'Invoices','documents'=>'Documents'] as $tab=>$label)
<button type="button" class="btn btn-outline-primary btn-sm crm-profile-tab" data-tab="{{ $tab }}">{{ $label }}</button>
@endforeach
</div><div class="crm-profile-content" aria-live="polite"></div>
</div><div class="modal-footer"><button class="btn btn-default crm-profile-prev" type="button">Previous</button><span class="crm-profile-page"></span><button class="btn btn-default crm-profile-next" type="button">Next</button><button type="button" class="btn btn-default" data-dismiss="modal">Close</button></div>
</div></div></div>
@endsection
@section('js')
<script src="{{ asset('js/modern-account-directory.js') }}?v=crm006"></script>
<script src="{{ asset('js/crm-customer-profile.js') }}?v=1"></script>
@endsection
