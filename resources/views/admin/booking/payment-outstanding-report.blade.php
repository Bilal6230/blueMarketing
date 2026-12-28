@extends('admin.layouts.master')
@section('title','Payment & Outstanding Report')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<style>
.bm-payment-outstanding-report .bm-account-table td{white-space:nowrap}
#payment-outstanding-report-detail .modal-content{max-height:calc(100dvh - 48px);display:flex;flex-direction:column}
#payment-outstanding-report-detail .modal-body{min-height:0;overflow:auto}
#payment-outstanding-report-detail th{position:sticky;top:0;background:#e8f0fa;z-index:1}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts bm-payment-outstanding-report" data-account-kind="payment-outstanding-report">
<div class="content-header"><div class="container-fluid"><div class="row mb-2 align-items-center"><div class="col-sm-8"><h1 class="m-0">Payment & Outstanding Report</h1><small>{{ $project->project }} · Customer receivables and dealer commission balances · PKR</small></div><div class="col-sm-4 text-right"><a href="{{ route('booking.financial-dashboard') }}" class="btn btn-outline-primary btn-sm">Financial Dashboard</a></div></div></div></div>
<section class="content"><div class="container-fluid">
@php
    $customerDue=collect($customers)->reduce(fn($sum,$row)=>bcadd($sum,$row['outstanding'],2),'0.00');
    $incompleteCustomers=collect($customers)->sum('incomplete');
@endphp
<div class="card mb-2"><div class="card-header py-2 d-flex align-items-center justify-content-between"><strong>Customer outstanding: PKR {{ number_format((float)$customerDue,2) }}</strong><button type="button" class="btn btn-outline-primary btn-sm ml-auto" data-toggle="modal" data-target="#po-customers">Customer details</button></div>
@if($incompleteCustomers)<div class="card-body py-1 text-warning small">{{ $incompleteCustomers }} booking(s) require review; customer outstanding is partial.</div>@endif
</div>
<div class="row"><div class="col-12"><div class="card bm-account-card">
<div class="bm-modern-export-toolbar bm-export-placeholder">@foreach(['Copy','CSV','Excel','PDF','Print','Column Visibility'] as $label)<button type="button" class="bm-modern-export-btn" disabled>{{ $label }}</button>@endforeach</div>
<div class="px-3 py-2 small text-muted">Customer outstanding and dealer commission payable represent different accounts and must not be combined. Unposted commission drafts reserve capacity but do not create a payable; pending and held payments are separate.</div>
<div class="card-body table-responsive bm-account-table-wrap"><table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
<thead><tr>@foreach(['Dealer ID','Dealer Name','Status','Approved Credit','Posted Payments','Outstanding','Reserved CV','Pending Payment','Held Payment','Available','Evidence','Action'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
<tbody>
@foreach($rows as $row)
<tr>@foreach(['code','name','status'] as $key)<td>{{ $row[$key] }}</td>@endforeach
@foreach(['credit','posted','outstanding','reserved','pending','held','available'] as $key)<td class="text-right">{{ number_format((float)$row[$key],2) }}</td>@endforeach
<td>{{ !$row['complete']||!empty($row['reservation_issues'])?'Incomplete':($row['issues']||($row['difference']!==null&&bccomp($row['difference'],'0',2)!==0)?'Review notes':'Reconciled') }}</td>
<td class="blue-actions-cell"><button type="button" class="btn btn-outline-primary btn-sm payment-outstanding-report-detail" data-id="{{ $row['id'] }}">Details</button></td></tr>
@endforeach
</tbody></table></div><div class="bm-account-footer bm-account-footer-placeholder"><small>Loading records...</small></div>
</div></div></div></div></section>
<div class="modal fade" id="po-customers" tabindex="-1" aria-label="Customer outstanding details"><div class="modal-dialog modal-xl modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title">Customer outstanding details</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body" style="max-height:70vh;overflow:auto"><div class="table-responsive"><table class="table bm-account-table table-bordered"><thead><tr>
@foreach(['Customer','Bookings','Net sale','Recovery','Transferred credit','Outstanding','Evidence'] as $label)<th>{{ $label }}</th>@endforeach
</tr></thead><tbody>@forelse($customers as $customer)<tr><td>{{ $customer['name'] }}</td><td>{{ $customer['bookings'] }}</td>
@foreach(['sale','recovery','transferred_credit','outstanding'] as $field)<td class="text-right">{{ number_format((float)$customer[$field],2) }}</td>@endforeach
<td>{{ $customer['incomplete'] ? 'Review required (partial)' : 'Verified' }}</td></tr>@empty<tr><td colspan="7">No current customer sales.</td></tr>@endforelse
</tbody></table></div></div><div class="modal-footer"><button class="btn btn-secondary" data-dismiss="modal">Close</button></div>
</div></div></div>
<div class="modal fade" id="payment-outstanding-report-detail" tabindex="-1" aria-labelledby="payment-outstanding-report-title"><div class="modal-dialog modal-xl modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="payment-outstanding-report-title">Dealer Payment & Outstanding Details</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body d-flex flex-column">
<ul class="nav nav-tabs mb-2 flex-shrink-0" role="tablist">
<li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#po-credits" role="tab">Outstanding by CV</a></li>
<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#po-reservations" role="tab">Reserved CVs</a></li>
<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#po-payments" role="tab">Payment History</a></li>
<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#po-notes" role="tab">Reconciliation</a></li>
</ul>
<div class="tab-content" style="min-height:0;overflow:auto">
<div class="tab-pane active" id="po-credits" role="tabpanel"><table class="table table-bordered bm-account-table"><thead><tr>@foreach(['CV','Detail ID','Date','Approved','Posted','Outstanding','Pending','Held','Available'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead><tbody id="po-credit-rows"></tbody></table></div>
<div class="tab-pane" id="po-reservations"><table class="table table-bordered bm-account-table"><thead><tr><th>Voucher</th><th>Date</th><th>Amount</th><th>Status</th></tr></thead><tbody id="po-reservation-rows"></tbody></table></div>
<div class="tab-pane" id="po-payments" role="tabpanel"><p class="small text-muted">One row per allocation, not per voucher. Released and rejected amounts are not current payments.</p><table class="table table-bordered bm-account-table"><thead><tr>@foreach(['Payment','Date','CV','Detail ID','Allocated','Status','Release Action','Released At','Reason'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead><tbody id="po-payment-rows"></tbody></table></div>
<div class="tab-pane" id="po-notes" role="tabpanel"><ul id="po-issues"></ul></div>
</div></div>
<div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button></div>
</div></div></div>
</div>
@endsection
@section('js')
<script src="{{ asset('js/modern-account-directory.js') }}?v=report-m08"></script>
<script>
$(function(){
 const rows=@json($rows);
 $('.bm-payment-outstanding-report').on('click','.payment-outstanding-report-detail',function(){
  const row=rows.find(r=>String(r.id)===String($(this).data('id')));if(!row)return;
  $('#payment-outstanding-report-title').text(row.code+' — '+row.name);
  const money=v=>v==null?'—':Number(v).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
  function fill(selector,records,values){
   const $body=$(selector).empty();
   if(!records.length)$body.append($('<tr>').append($('<td>',{colspan:9,text:'No recorded entries.'})));
   records.forEach(d=>{const $tr=$('<tr>');values(d).forEach(v=>$tr.append($('<td>').text(v==null?'—':v)));$body.append($tr);});
  }
  fill('#po-credit-rows',row.credits,d=>[d.number,d.id,d.date,money(d.credit),money(d.posted),money(d.outstanding),money(d.pending),money(d.held),money(d.available)]);
  fill('#po-reservation-rows',row.reserved_vouchers,d=>[d.number,d.date,money(d.credit),d.status]);
  fill('#po-payment-rows',row.payments,d=>[d.number,d.date,d.cv,d.detail_id,money(d.amount),d.status,d.release_action,d.released_at,d.release_reason]);
  const $notes=$('#po-issues').empty();
  $notes.append($('<li>').text(row.complete?'Verified totals available.':'Incomplete evidence — totals may be partial.'));
  if(row.difference!==null)$notes.append($('<li>').text('Other permanent-account net movement: PKR '+money(row.difference)));
  row.issues.concat(row.reservation_issues||[]).forEach(issue=>$notes.append($('<li>').text(issue)));
  $('#payment-outstanding-report-detail .nav-link').first().tab('show');
  $('#payment-outstanding-report-detail').modal('show');
 });
});
</script>
@endsection
