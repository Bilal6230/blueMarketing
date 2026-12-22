@extends('admin.layouts.master')
@section('title', 'Customers')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}?v=crm-profile3">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}">
<style>
#crm-customer-profile .modal-dialog{width:calc(100% - 32px);max-width:1200px;margin:16px auto;min-height:calc(100vh - 32px)}
#crm-customer-profile .modal-content{height:85vh;max-height:calc(100vh - 32px);height:85dvh;max-height:calc(100dvh - 32px);border:1px solid #c5d3e5;border-radius:12px;overflow:hidden;box-shadow:0 20px 55px #1a325030}
#crm-customer-profile .modal-header{background:#f5f9ff;border-bottom:1px solid #cbd8e8;padding:14px 20px}
#crm-customer-profile .modal-title{font-size:19px;font-weight:700;color:#193d73}
#crm-customer-profile .modal-body{display:flex;flex-direction:column;overflow:hidden;min-height:0;padding:16px 20px 0}
#crm-customer-profile .crm-profile-summary{flex:0 0 auto;max-height:25vh;overflow:auto;background:#f5f9ff;border:1px solid #dce6f1;border-radius:8px;padding:12px}
#crm-customer-profile .crm-profile-tabs{flex:0 0 auto;gap:4px;flex-wrap:nowrap;overflow-x:auto;padding:4px 2px 9px;border-bottom:1px solid #dce6f1}
#crm-customer-profile .crm-profile-tab{white-space:nowrap;flex-shrink:0;border-radius:6px}
#crm-customer-profile .crm-profile-content{flex:1 1 auto;min-height:0;overflow:auto;padding:4px 0 16px}
#crm-customer-profile .crm-profile-details{display:grid;grid-template-columns:repeat(auto-fit,minmax(165px,1fr));gap:12px;overflow-wrap:anywhere}
#crm-customer-profile .crm-profile-details strong{display:block;font-size:12px;color:#526a83}
#crm-customer-profile .crm-profile-details span{font-weight:600;font-size:14px}
#crm-customer-profile .bm-profile-directory{display:flex;flex-direction:column;min-height:0;height:100%;border:1px solid #c4d2e3;border-top:3px solid #2563eb;border-radius:8px;overflow:hidden}
#crm-customer-profile .bm-account-table thead th{position:sticky;top:0;z-index:2;white-space:nowrap}
#crm-customer-profile .bm-account-table td{white-space:nowrap}
#crm-customer-profile .bm-account-table td.crm-activity-cell{white-space:pre-wrap;min-width:240px}
#crm-customer-profile .bm-account-footer{flex-shrink:0}
#crm-customer-profile .bm-account-pages{flex-wrap:wrap}
#crm-customer-profile .crm-profile-content:has(.bm-profile-directory){overflow:hidden}
#crm-customer-profile .bm-account-table-wrap{position:relative}
body .crm-profile-filter{z-index:11070!important}
#crm-customer-profile td{white-space:pre-wrap;overflow-wrap:anywhere;max-width:420px}
#crm-customer-profile .modal-footer{flex-shrink:0;background:#fff;border-top:1px solid #d0ddec;padding:12px 20px}
@media(max-width:576px){#crm-customer-profile .modal-dialog{width:calc(100% - 16px);margin:8px auto;min-height:calc(100vh - 16px)}#crm-customer-profile .modal-content{height:calc(100dvh - 16px);max-height:calc(100dvh - 16px)}#crm-customer-profile .modal-body{padding:10px 12px 0}#crm-customer-profile .crm-profile-details{grid-template-columns:repeat(2,minmax(0,1fr))}}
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
<thead><tr>@foreach(['Customer ID','Name','Phone','Email','Business Type','Lead Source','City','Actions'] as $heading)<th data-filter="{{ $heading==='Actions'?'none':(in_array($heading,['Name','Business Type','Lead Source','City'],true)?'choices':'text') }}">{{ $heading }}</th>@endforeach</tr></thead>
<tbody>@include('admin.partials.table-skeleton-rows',['rowCount'=>10,'columnWidths'=>[45,100,80,90,80,70,60,45]])@include('admin.crm.customer_rows')</tbody></table></div>
<div class="bm-account-footer bm-account-footer-placeholder"><small>Loading records...</small></div>
</div></div></div></div></section></div>
@endsection
@section('modal')
<div class="modal fade" id="crm-customer-profile" tabindex="-1" aria-labelledby="crm-customer-title"><div class="modal-dialog modal-xl modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="crm-customer-title">Customer 360</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body">
<div class="crm-profile-summary mb-3"></div>
<div class="nav nav-pills crm-profile-tabs mb-3" role="group" aria-label="Profile sections">
@foreach(['overview'=>'Overview','purchases'=>'Purchases','leads'=>'Leads','activities'=>'Activities','calls'=>'Calls','proposals'=>'Proposals','recovery'=>'Recovery','timeline'=>'Timeline','tickets'=>'Tickets','chat'=>'Chat','email'=>'Email','projects'=>'Projects','invoices'=>'Invoices','documents'=>'Documents'] as $tab=>$label)
<button type="button" class="btn btn-outline-primary btn-sm crm-profile-tab" data-tab="{{ $tab }}">{{ $label }}</button>
@endforeach
</div><div class="crm-profile-content" aria-live="polite"></div>
</div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Close</button></div>
</div></div></div>
@endsection
@section('js')
<script src="{{ asset('js/modern-account-directory.js') }}?v=crm009-live"></script>
<script src="{{ asset('js/crm-customer-profile.js') }}?v=4"></script>
@endsection
