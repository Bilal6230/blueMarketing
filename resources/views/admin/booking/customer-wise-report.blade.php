@extends('admin.layouts.master')
@section('title','Customer-wise Report')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<style>
.bm-customer-report .bm-account-table td{white-space:nowrap}
#customer-report-detail .modal-content{max-height:calc(100dvh - 48px);display:flex;flex-direction:column}
#customer-report-detail .modal-body{min-height:0;overflow:auto}
#customer-report-detail th{position:sticky;top:0;background:#e8f0fa;z-index:1}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts bm-customer-report" data-account-kind="customer-report">
<div class="content-header"><div class="container-fluid"><div class="row mb-2 align-items-center"><div class="col-sm-8"><h1 class="m-0">Customer-wise Report</h1><small>{{ $project->project }} · Current active finalized bookings · PKR</small></div><div class="col-sm-4 text-right"><a href="{{ route('booking.financial-dashboard') }}" class="btn btn-outline-primary btn-sm">Financial Dashboard</a></div></div></div></div>
<section class="content"><div class="container-fluid"><div class="row"><div class="col-12"><div class="card bm-account-card">
<div class="bm-modern-export-toolbar bm-export-placeholder">@foreach(['Copy','CSV','Excel','PDF','Print','Column Visibility'] as $label)<button type="button" class="bm-modern-export-btn" disabled>{{ $label }}</button>@endforeach</div>
<div class="px-3 py-2 small text-muted">Verified attributed receipts only. Outstanding and excess are calculated per booking, never offset across bookings. Incomplete rows contain partial verified amounts; draft and cancelled bookings are excluded.</div>
<div class="card-body table-responsive bm-account-table-wrap"><table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
<thead><tr>@foreach(['Customer ID','Customer Name','Bookings','Sale Value','Recovery','Transferred Credit','Outstanding','Excess Recovery','Reconciliation','Action'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
<tbody>
@foreach($rows as $row)
<tr><td>{{ $row['id'] }}</td><td>{{ $row['name'] }}</td><td>{{ $row['bookings'] }}</td>
@foreach(['sale','recovery','transferred_credit','outstanding','excess'] as $key)<td class="text-right">{{ number_format((float)$row[$key],2) }}</td>@endforeach
<td>{{ $row['incomplete']||!$row['identity_complete']?'Incomplete':'Verified' }}</td>
<td class="blue-actions-cell"><button type="button" class="btn btn-outline-primary btn-sm customer-report-detail" data-id="{{ $row['id'] }}">Details</button></td></tr>
@endforeach
</tbody></table></div><div class="bm-account-footer bm-account-footer-placeholder"><small>Loading records...</small></div>
</div></div></div></div></section>
<div class="modal fade" id="customer-report-detail" tabindex="-1" aria-labelledby="customer-report-title"><div class="modal-dialog modal-xl modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="customer-report-title">Customer Booking Details</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body"><table class="table table-bordered bm-account-table"><thead><tr>@foreach(['Booking ID','Plot ID','Booking Date','Sale','Recovery','Transferred Credit','Outstanding','Excess','Evidence'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead><tbody id="customer-report-rows"></tbody></table></div>
<div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button></div>
</div></div></div>
</div>
@endsection
@section('js')
<script src="{{ asset('js/modern-account-directory.js') }}?v=report-m08"></script>
<script>
$(function(){
 const rows=@json($rows);
 $('.bm-customer-report').on('click','.customer-report-detail',function(){
  const row=rows.find(r=>String(r.id)===String($(this).data('id')));if(!row)return;
  $('#customer-report-title').text(row.name+' — Booking Details');
  const $body=$('#customer-report-rows').empty();
  row.details.forEach(d=>{
   const $tr=$('<tr>');
   [d.id,d.plot_id,d.date,d.sale,d.recovery,d.transferred_credit,d.outstanding,d.excess,d.issue||'Verified'].forEach(v=>$tr.append($('<td>').text(v==null?'Unavailable':v)));
   $body.append($tr);
  });
  $('#customer-report-detail').modal('show');
 });
});
</script>
@endsection
