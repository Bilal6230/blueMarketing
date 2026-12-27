@extends('admin.layouts.master')
@section('title','Dealer-wise Report')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<style>
.bm-dealer-report .bm-account-table th{position:sticky;top:0;z-index:2}
.bm-dealer-report .bm-account-table td{white-space:nowrap}
.bm-dealer-report .bm-account-table td:nth-child(n+4):nth-child(-n+13){text-align:right;font-variant-numeric:tabular-nums}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts bm-dealer-report" data-account-kind="dealer-report">
<div class="content-header"><div class="container-fluid"><div class="row mb-2 align-items-center"><div class="col-sm-8"><h1 class="m-0">Dealer-wise Report</h1><small>{{ $project->project }} · Current lifetime position · PKR</small></div><div class="col-sm-4 text-right"><a href="{{ route('booking.financial-dashboard') }}" class="btn btn-outline-primary btn-sm">Financial Dashboard</a></div></div></div></div>
<section class="content"><div class="container-fluid"><div class="row"><div class="col-12"><div class="card bm-account-card">
<div class="bm-modern-export-toolbar bm-export-placeholder">@foreach(['Copy','CSV','Excel','PDF','Print','Column Visibility'] as $label)<button type="button" class="bm-modern-export-btn" disabled>{{ $label }}</button>@endforeach</div>
<div class="px-3 py-2 small text-muted">Includes inactive dealers with existing liabilities. Bookings include the actual booked dealer and authorized agreements; co-dealer sale values are full booking values, not additive across dealers. Commission amounts require actual agreements and verified postings. Pending and held allocations do not reduce posted outstanding. Partial evidence is marked for review.</div>
<div class="card-body table-responsive bm-account-table-wrap"><table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
<thead><tr>@foreach(['Dealer ID','Dealer Name','Status','Bookings','Sale Value','Agreements','Agreed Commission','Approved CV','Posted Payments','Outstanding','Pending','Held','Available','Reconciliation','Action'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
<tbody>
@for($i=0;$i<5;$i++)<tr class="bm-cell-skeleton-row" aria-hidden="true">@for($j=0;$j<15;$j++)<td><span class="bm-cell-skeleton"></span></td>@endfor</tr>@endfor
@foreach($rows as $row)
<tr><td>{{ $row['code'] }}</td><td>{{ $row['name'] }}</td><td>{{ $row['status'] }}</td><td>{{ $row['bookings'] }}</td><td>{{ number_format((float)$row['sale'],2) }}</td><td>{{ $row['agreements'] }}</td>
@foreach(['agreed','credit','posted','outstanding','pending','held','available'] as $key)<td>{{ number_format((float)$row[$key],2) }}</td>@endforeach
<td>{{ !$row['complete']?'Incomplete':($row['issues']||($row['difference']!==null&&bccomp($row['difference'],'0',2)!==0)?'Review notes':'Reconciled') }}</td>
<td class="blue-actions-cell"><a class="btn btn-outline-primary btn-sm" href="{{ route('dealers.history',$row['id']) }}">History</a></td></tr>
@endforeach
</tbody></table></div><div class="bm-account-footer bm-account-footer-placeholder"><small>Loading records...</small></div>
</div></div></div></div></section></div>
@endsection
@section('js')
<script src="{{ asset('js/modern-account-directory.js') }}?v=report-m08"></script>
@endsection
