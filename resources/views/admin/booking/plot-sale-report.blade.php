@extends('admin.layouts.master')
@section('title','Plot & Sale Report')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<style>
.bm-plot-sale-report .bm-account-table td{white-space:nowrap}
#plot-sale-report-detail .modal-content{max-height:calc(100dvh - 48px);display:flex;flex-direction:column}
#plot-sale-report-detail .modal-body{min-height:0;overflow:auto}
#plot-sale-report-detail th{position:sticky;top:0;background:#e8f0fa;z-index:1}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts bm-plot-sale-report" data-account-kind="plot-sale-report">
<div class="content-header"><div class="container-fluid"><div class="row mb-2 align-items-center"><div class="col-sm-8"><h1 class="m-0">Plot & Sale Report</h1><small>{{ $project->project }} · Current inventory and finalized sales · PKR</small></div><div class="col-sm-4 text-right"><a href="{{ route('booking.financial-dashboard') }}" class="btn btn-outline-primary btn-sm">Financial Dashboard</a></div></div></div></div>
<section class="content"><div class="container-fluid"><div class="row"><div class="col-12"><div class="card bm-account-card">
<div class="bm-modern-export-toolbar bm-export-placeholder">@foreach(['Copy','CSV','Excel','PDF','Print','Column Visibility'] as $label)<button type="button" class="bm-modern-export-btn" disabled>{{ $label }}</button>@endforeach</div>
<div class="px-3 py-2 small text-muted">Inventory status and current finalized sale balances. Draft and cancelled sales excluded; custody mismatches and partial evidence are marked for review.</div>
<div class="card-body table-responsive bm-account-table-wrap"><table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
<thead><tr>@foreach(['Plot ID','Plot Name','Type','Size','Status','Bookings','Sale Value','Recovery','Transferred Credit','Outstanding','Excess Recovery','Reconciliation','Action'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
<tbody>
@foreach($rows as $row)
<tr><td>{{ $row['id'] }}</td><td>{{ $row['name'] }}</td><td>{{ $row['type'] }}</td><td>{{ $row['size'] }}</td><td>{{ $row['status'] }}</td><td>{{ $row['bookings'] }}</td>
@foreach(['sale','recovery','transferred_credit','outstanding','excess'] as $key)<td class="text-right">{{ number_format((float)$row[$key],2) }}</td>@endforeach
<td>{{ count($row['issues'])?'Incomplete':'Verified' }}</td>
<td class="blue-actions-cell"><button type="button" class="btn btn-outline-primary btn-sm plot-sale-report-detail" data-id="{{ $row['id'] }}">Details</button></td></tr>
@endforeach
</tbody></table></div><div class="bm-account-footer bm-account-footer-placeholder"><small>Loading records...</small></div>
</div></div></div></div></section>
<div class="modal fade" id="plot-sale-report-detail" tabindex="-1" aria-labelledby="plot-sale-report-title"><div class="modal-dialog modal-xl modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="plot-sale-report-title">Plot Sale Details</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body"><table class="table table-bordered bm-account-table"><thead><tr>@foreach(['Booking Number','Customer','Booking Date','Sale','Recovery','Transferred Credit','Outstanding','Excess','Evidence'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead><tbody id="plot-sale-report-rows"></tbody></table></div>
<div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button></div>
</div></div></div>
</div>
@endsection
@section('js')
<script src="{{ asset('js/modern-account-directory.js') }}?v=report-m08"></script>
<script>
$(function(){
 const rows=@json($rows);
 $('.bm-plot-sale-report').on('click','.plot-sale-report-detail',function(){
  const row=rows.find(r=>String(r.id)===String($(this).data('id')));if(!row)return;
  $('#plot-sale-report-title').text(row.name+' — Booking Details');
  const $body=$('#plot-sale-report-rows').empty();
  if(!row.details.length)$body.append($('<tr>').append($('<td>',{colspan:9,text:'No current finalized sale.'})));
  row.details.forEach(d=>{
   const $tr=$('<tr>');
   [d.number,d.customer,d.date,d.sale,d.recovery,d.transferred_credit,d.outstanding,d.excess,d.issue||'Verified'].forEach(v=>$tr.append($('<td>').text(v==null?'Unavailable':v)));
   $body.append($tr);
  });
  row.issues.forEach(issue=>$body.append($('<tr>').append($('<td>',{colspan:9,class:'text-warning',text:issue}))));
  $('#plot-sale-report-detail').modal('show');
 });
});
</script>
@endsection
