@extends('admin.layouts.master')
@section('title','Commission Voucher Report')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<style>
.bm-commission-voucher-report .bm-account-table td{white-space:nowrap}
#commission-voucher-report-detail .modal-content{max-height:calc(100dvh - 48px);display:flex;flex-direction:column}
#commission-voucher-report-detail .modal-body{min-height:0;overflow:auto}
#commission-voucher-report-detail th{position:sticky;top:0;background:#e8f0fa;z-index:1}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts bm-commission-voucher-report" data-account-kind="commission-voucher-report">
<div class="content-header"><div class="container-fluid"><div class="row mb-2 align-items-center"><div class="col-sm-8"><h1 class="m-0">Commission Voucher Report</h1><small>{{ $project->project }} · Recorded CV lifecycle and verified dealer credits · PKR</small></div><div class="col-sm-4 text-right"><a href="{{ route('booking.financial-dashboard') }}" class="btn btn-outline-primary btn-sm">Financial Dashboard</a></div></div></div></div>
<section class="content"><div class="container-fluid"><div class="row"><div class="col-12"><div class="card bm-account-card">
<div class="bm-modern-export-toolbar bm-export-placeholder">@foreach(['Copy','CSV','Excel','PDF','Print','Column Visibility'] as $label)<button type="button" class="bm-modern-export-btn" disabled>{{ $label }}</button>@endforeach</div>
<div class="px-3 py-2 small text-muted">Voucher amount is the recorded header amount, not a payable balance. Verified dealer credits and reserved credits are separate; withdrawn and reversed vouchers remain visible. Review notes identify incomplete evidence.</div>
<div class="card-body table-responsive bm-account-table-wrap"><table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
<thead><tr>@foreach(['Voucher ID','Voucher Number','Date','Reference','Status','Voucher Amount','Verified Dealer Credit','Reserved Dealer Credit','Evidence','Action'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
<tbody>
@foreach($rows as $row)
<tr>@foreach(['id','number','date','reference','status'] as $key)<td>{{ $row[$key] }}</td>@endforeach
@foreach(['amount','verified','reserved'] as $key)<td class="text-right">{{ number_format((float)$row[$key],2) }}</td>@endforeach
<td>{{ $row['issues']?'Review required':'No issues reported' }}</td>
<td class="blue-actions-cell"><button type="button" class="btn btn-outline-primary btn-sm commission-voucher-report-detail" data-id="{{ $row['id'] }}">Details</button></td></tr>
@endforeach
</tbody></table></div><div class="bm-account-footer bm-account-footer-placeholder"><small>Loading records...</small></div>
</div></div></div></div></section>
<div class="modal fade" id="commission-voucher-report-detail" tabindex="-1" aria-labelledby="commission-voucher-report-title"><div class="modal-dialog modal-xl modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="commission-voucher-report-title">Commission Voucher Details</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body"><p id="cv-report-description" class="text-muted"></p><table class="table table-bordered bm-account-table"><thead><tr>@foreach(['Detail ID','Account ID','Dealer','Booking','Agreement','Debit','Credit','Description','Evidence'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead><tbody id="commission-voucher-report-rows"></tbody></table></div>
<div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button></div>
</div></div></div>
</div>
@endsection
@section('js')
<script src="{{ asset('js/modern-account-directory.js') }}?v=commission-voucher-report1"></script>
<script>
$(function(){
 const rows=@json($rows);
 $('.bm-commission-voucher-report').on('click','.commission-voucher-report-detail',function(){
  const row=rows.find(r=>String(r.id)===String($(this).data('id')));if(!row)return;
  $('#commission-voucher-report-title').text(row.number+' — '+row.status);
  $('#cv-report-description').text(row.description||'');
  const $body=$('#commission-voucher-report-rows').empty();
  const money=v=>v==null?'—':Number(v).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
  if(!row.details.length)$body.append($('<tr>').append($('<td>',{colspan:9,text:'No recorded lines.'})));
  row.details.forEach(d=>{
   const $tr=$('<tr>');
   [d.id,d.account,d.dealer,d.booking,d.agreement,money(d.debit),money(d.credit),d.description,d.evidence].forEach(v=>$tr.append($('<td>').text(v==null?'—':v)));
   $body.append($tr);
  });
  row.issues.forEach(issue=>$body.append($('<tr>').append($('<td>',{colspan:9,class:'text-warning',text:issue}))));
  $('#commission-voucher-report-detail').modal('show');
 });
});
</script>
@endsection
