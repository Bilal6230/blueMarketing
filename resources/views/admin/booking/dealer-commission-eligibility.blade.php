@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}?v=2">
<style>
.bm-dealer-eligibility .bm-account-table thead th{position:sticky;top:0;z-index:2;white-space:nowrap}
.bm-dealer-eligibility .bm-account-table td{white-space:nowrap}
.bm-dealer-eligibility .bm-account-card{min-height:0!important}
.bm-dealer-eligibility .modal-dialog{max-width:1000px;width:calc(100% - 32px)}
.bm-dealer-eligibility .modal-body{max-height:70vh;overflow:auto}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts bm-user-directory bm-dealer-eligibility" data-account-kind="dealer-eligibility">
<div class="content-header"><div class="container-fluid"><h1 class="m-0">{{ $title }}</h1><small class="text-muted">Verified booking recovery and commission commitments. A dash means unavailable, not zero. Recovery is per booking, not additive across dealers.</small> <button type="button" class="btn btn-outline-primary btn-sm eligibility-refresh">Refresh</button></div></div>
<section class="content"><div class="container-fluid"><div class="row"><div class="col-12"><div class="card bm-account-card">
<div class="bm-modern-export-toolbar bm-export-placeholder">@foreach(['Copy','CSV','Excel','PDF','Print','Column Visibility'] as $label)<button type="button" class="bm-modern-export-btn" disabled>{{ $label }}</button>@endforeach</div>
<div class="card-body table-responsive bm-account-table-wrap">
<table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
<thead><tr><th>#</th><th>Booking</th><th>Plot</th><th>Dealer</th><th>Sale amount</th><th>Confirmed recovery</th><th>Threshold %</th><th>Agreed</th><th>Eligible</th><th>Approved CV</th><th>Pending CV</th><th>Available</th><th>Excess</th><th>Eligibility state</th><th>Action</th></tr></thead>
<tbody>
@for($i=0;$i<6;$i++)<tr class="bm-cell-skeleton-row" aria-hidden="true">@for($j=0;$j<15;$j++)<td><span class="bm-cell-skeleton"></span></td>@endfor</tr>@endfor
@foreach($rows as $row)
<tr><td>{{ $loop->iteration }}</td><td>{{ $row->final_booking_number??$row->booking_id }}</td><td>{{ $row->plot_name }}</td><td>{{ $row->dealer_name }}</td>
@foreach(['sale','paid','threshold','agreed','eligible','approved','pending','available','excess'] as $key)
@php
$value=$row->evidence[$key]??($key==='agreed'?$row->agreed_amount:null);
@endphp
<td class="text-right {{ $key==='excess' && $value!==null && bccomp((string)$value,'0',2)>0?'text-danger font-weight-bold':'' }}">{{ $value===null?'—':number_format((float)$value,$key==='threshold'?4:2) }}</td>
@endforeach
<td>{{ $row->evidence['state'] }}</td><td class="blue-actions-cell"><button type="button" class="btn btn-sm btn-outline-primary eligibility-open" data-blue-action-label="View eligibility evidence" data-blue-action-type="view" data-url="{{ route('booking.dealer-eligibility.show',$row->id) }}"><i class="fas fa-eye"></i></button></td></tr>
@endforeach
</tbody></table></div><div class="bm-account-footer bm-account-footer-placeholder"><small>Loading records...</small></div></div></div></div></div></section>
<div class="modal fade" id="dealer-eligibility-modal" tabindex="-1" role="dialog" aria-label="Commission eligibility evidence"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Commission eligibility evidence</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div><div class="modal-body"></div><div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Close</button></div></div></div></div>
</div>
@endsection
@section('js')
<script src="{{ asset('js/modern-account-directory.js') }}?v=eligibility1"></script>
<script src="{{ asset('js/dealer-commission-eligibility.js') }}?v=1"></script>
@endsection
