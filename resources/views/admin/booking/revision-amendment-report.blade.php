@extends('admin.layouts.master')
@section('title','Revision & Amendment Report')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<style>
.bm-revision-amendment-report .bm-account-table td{white-space:nowrap}
#revision-amendment-report-detail .modal-content{max-height:calc(100dvh - 48px);display:flex;flex-direction:column}
#revision-amendment-report-detail .modal-body{min-height:0;overflow:auto}
#revision-amendment-report-detail th{position:sticky;top:0;background:#e8f0fa;z-index:1}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts bm-revision-amendment-report" data-account-kind="revision-amendment-report">
<div class="content-header"><div class="container-fluid"><div class="row mb-2 align-items-center"><div class="col-sm-8"><h1 class="m-0">Revision & Amendment Report</h1><small>{{ $project->project }} · Recorded revision and amendment events · PKR</small></div><div class="col-sm-4 text-right"><a href="{{ route('booking.financial-dashboard') }}" class="btn btn-outline-primary btn-sm">Financial Dashboard</a></div></div></div></div>
<section class="content"><div class="container-fluid"><div class="row"><div class="col-12"><div class="card bm-account-card">
<div class="bm-modern-export-toolbar bm-export-placeholder">@foreach(['Copy','CSV','Excel','PDF','Print','Column Visibility'] as $label)<button type="button" class="bm-modern-export-btn" disabled>{{ $label }}</button>@endforeach</div>
<div class="px-3 py-2 small text-muted">Each row is a recorded audit event. Requested and rejected commission amounts are proposals, not posted financial movements. Booking labels reflect available current identity.</div>
<div class="card-body table-responsive bm-account-table-wrap"><table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
<thead><tr>@foreach(['Audit ID','Date','Booking','Plot','Customer','Category','Operation','Status','Previous Amount','Proposed / Updated Amount','Difference','Actor ID','Action'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
<tbody>
@foreach($rows as $row)
<tr>@foreach(['id','date','booking','plot','customer','category','operation','status'] as $key)<td>{{ $row[$key] }}</td>@endforeach
@foreach(['before','after','delta'] as $key)<td class="text-right">{{ $row[$key]===null?'—':number_format((float)$row[$key],2) }}</td>@endforeach
<td>{{ $row['actor']??'—' }}</td><td class="blue-actions-cell"><button type="button" class="btn btn-outline-primary btn-sm revision-amendment-report-detail" data-id="{{ $row['id'] }}">Details</button></td></tr>
@endforeach
</tbody></table></div><div class="bm-account-footer bm-account-footer-placeholder"><small>Loading records...</small></div>
</div></div></div></div></section>
<div class="modal fade" id="revision-amendment-report-detail" tabindex="-1" aria-labelledby="revision-amendment-report-title"><div class="modal-dialog modal-xl modal-dialog-centered"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="revision-amendment-report-title">Revision Details</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body"><table class="table table-bordered bm-account-table"><thead><tr>@foreach(['Field','Recorded Value'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead><tbody id="revision-amendment-report-rows"></tbody></table></div>
<div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button></div>
</div></div></div>
</div>
@endsection
@section('js')
<script src="{{ asset('js/modern-account-directory.js') }}?v=revision-amendment-report1"></script>
<script>
$(function(){
 const rows=@json($rows);
 $('.bm-revision-amendment-report').on('click','.revision-amendment-report-detail',function(){
  const row=rows.find(r=>String(r.id)===String($(this).data('id')));if(!row)return;
  $('#revision-amendment-report-title').text('Audit #'+row.id+' — '+row.operation);
  const $body=$('#revision-amendment-report-rows').empty();
  Object.entries(row).forEach(([k,v])=>$body.append($('<tr>').append($('<td>').text(k.replaceAll('_',' ')),$('<td>').css('white-space','pre-wrap').text(v==null?'—':String(v)))));
  $('#revision-amendment-report-detail').modal('show');
 });
});
</script>
@endsection
