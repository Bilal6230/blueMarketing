@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}?v=2">
<style>
.bm-proposals .bm-account-table thead th{position:sticky;top:0;z-index:2}
.bm-proposals .modal-dialog{max-width:1000px;width:calc(100% - 32px)}
.bm-proposals .modal-body{max-height:70vh;overflow:auto}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts bm-user-directory bm-proposals" data-account-kind="booking-proposal">
<div class="content-header"><div class="container-fluid"><div class="row"><div class="col-sm-12"><div class="d-flex justify-content-between align-items-center"><h1 class="m-0">{{ $title }}</h1>@can('create booking proposal')<button class="btn btn-success btn-sm bm-proposal-edit" data-url="{{ route('booking.proposals.create') }}"><i class="fas fa-plus"></i> New Proposal</button>@endcan</div></div></div></div></div>
<section class="content"><div class="container-fluid"><div class="row"><div class="col-12">
<div class="card bm-account-card">
<div class="bm-modern-export-toolbar bm-export-placeholder" aria-label="Table export toolbar loading">
@foreach(['Copy','CSV','Excel','PDF','Print','Column Visibility'] as $label)
<button type="button" class="bm-modern-export-btn" disabled>{{ $label }}</button>
@endforeach
</div>
<div class="card-body table-responsive bm-account-table-wrap">
<table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
<thead><tr><th>#</th><th>Proposal</th><th>Customer</th><th>Plot</th><th>Created Date</th><th>Valid Until Date</th><th>Amount</th><th>Status</th><th>Action</th></tr></thead>
<tbody>
@for($i=0;$i<6;$i++)
<tr class="bm-cell-skeleton-row" aria-hidden="true">@for($j=0;$j<9;$j++)<td><span class="bm-cell-skeleton"></span></td>@endfor</tr>
@endfor
@foreach($proposals as $proposal)
<tr><td>{{ $loop->iteration }}</td><td>{{ $proposal->number() }}</td><td>{{ $proposal->snapshot['buyer']['name'] ?? '—' }}</td><td>{{ $proposal->snapshot['plot']['name'] ?? '—' }}</td><td>{{ $proposal->created_at?->toDateString() }}</td><td>{{ $proposal->valid_until?->toDateString() }}</td><td>{{ $proposal->total_price }}</td><td>{{ ucfirst($proposal->status) }}</td><td class="blue-actions-cell"><button type="button" class="btn btn-sm btn-outline-primary bm-proposal-view" data-blue-action-label="View proposal" data-blue-action-type="view" data-url="{{ route('booking.proposals.show',$proposal->id) }}"><i class="fas fa-eye"></i></button>@if(auth()->user()->can('update booking proposal') && $proposal->status==='draft' && !$proposal->converted_booking_id)<button type="button" class="btn btn-sm btn-outline-primary bm-proposal-edit" data-blue-action-label="Edit proposal" data-blue-action-type="edit" data-url="{{ route('booking.proposals.edit',$proposal->id) }}"><i class="fas fa-edit"></i></button>@endif
</td></tr>
@endforeach
</tbody></table></div>
<div class="bm-account-footer bm-account-footer-placeholder"><div class="bm-account-footer-left"><small class="text-muted">Loading records...</small><select disabled aria-label="Rows per page"><option>25</option></select><button type="button" class="btn btn-outline-secondary btn-sm" disabled>Reset filters</button></div><div class="bm-account-pages"><button type="button" class="dv-page-btn" disabled>1</button></div></div>
</div></div></div></div></section>
<div class="modal fade" id="proposal-detail-modal" tabindex="-1" role="dialog" aria-labelledby="proposal-detail-title"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h5 id="proposal-detail-title" class="modal-title">Proposal Details</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div><div class="modal-body" aria-live="polite"></div><div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Close</button></div></div></div></div>
<div class="modal fade" id="proposal-editor-modal" tabindex="-1" role="dialog" aria-label="Proposal editor" data-backdrop="static"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Proposal Editor</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div><div class="modal-body"></div></div></div></div>
</div>
@endsection
@section('js')
<script>
$(function(){
    var $modal=$('#proposal-detail-modal'),$body=$modal.find('.modal-body'),pending=null;
    $(document).on('click','.bm-proposal-view',function(){
        if(pending)pending.abort();
        $body.empty().append($('<p>',{text:'Loading proposal...',role:'status'}));
        $modal.modal('show');
        pending=$.ajax({url:$(this).attr('data-url'),method:'GET',dataType:'html'})
            .done(function(html){$body.html(html);})
            .fail(function(xhr,status){if(status!=='abort')$body.empty().append($('<p>',{'class':'text-danger',text:'Unable to load proposal. Check permissions and try again.'}));});
    });
    $modal.on('hide.bs.modal',function(){if(pending)pending.abort();pending=null;$body.empty();});
});
</script>
<script src="{{ asset('js/modern-account-directory.js') }}"></script>
<script src="{{ asset('js/booking-proposal-editor.js') }}"></script>
@endsection
