@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}?v=2">
<style>.bm-dealer-revisions .bm-account-table thead th{position:sticky;top:0;z-index:2}.bm-dealer-revisions .modal-dialog{max-width:1000px;width:calc(100% - 32px)}.bm-dealer-revisions .modal-body{max-height:70vh;overflow:auto}.bm-dealer-revisions .bm-account-card{min-height:0!important}.bm-dealer-revisions .revision-history{white-space:normal;overflow-wrap:anywhere}</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts bm-user-directory bm-dealer-revisions" data-account-kind="dealer-revision">
<div class="content-header"><div class="container-fluid"><h1 class="m-0">{{ $title }}</h1></div></div>
<section class="content"><div class="container-fluid"><div class="row"><div class="col-12"><div class="card bm-account-card">
<div class="bm-modern-export-toolbar bm-export-placeholder">
@foreach(['Copy','CSV','Excel','PDF','Print','Column Visibility'] as $label)
<button type="button" class="bm-modern-export-btn" disabled>{{ $label }}</button>
@endforeach
</div>
<div class="card-body table-responsive bm-account-table-wrap"><table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory"><thead><tr><th>#</th><th>Booking</th><th>Plot</th><th>Dealer</th><th>Type</th><th>Basis</th><th>Agreed Amount</th><th>Action</th></tr></thead><tbody>
@include('admin.partials.table-skeleton-rows', ['rowCount'=>10,'columnWidths'=>[45,75,70,85,65,70,75,45]])
@foreach($rows as $row)
<tr><td>{{ $loop->iteration }}</td><td>{{ $row->final_booking_number??$row->booking_id }}</td><td>{{ $row->plot_name }}</td><td>{{ $row->dealer_name }}</td><td>{{ ucfirst($row->commission_type) }}</td><td>{{ ucfirst(str_replace('_',' ',$row->basis)) }}</td><td>{{ number_format($row->agreed_amount,2) }}</td><td class="blue-actions-cell"><button type="button" class="btn btn-sm btn-outline-primary revision-open" data-blue-action-label="View / revise agreement" data-blue-action-type="view" data-url="{{ route('booking.dealer-revisions.show',$row->id) }}"><i class="fas fa-eye"></i></button></td></tr>
@endforeach
@foreach($missing??[] as $row)
<tr><td>{{ $rows->count()+$loop->iteration }}</td><td>{{ $row->final_booking_number??$row->id }}</td><td>{{ $row->plot_name }}</td><td>{{ $row->dealer_name??'No dealer assigned' }}</td><td><span class="badge badge-warning">No agreement</span></td><td>—</td><td>—</td><td class="blue-actions-cell"><button type="button" class="btn btn-sm btn-outline-primary revision-open" data-blue-action-label="Add initial agreement" data-url="{{ route('booking.dealer-revisions.initial',$row->id) }}"><i class="fas fa-plus"></i> Add agreement</button></td></tr>
@endforeach
</tbody></table></div><div class="bm-account-footer bm-account-footer-placeholder"><small>Loading records...</small></div></div></div></div></div></section>
<div class="modal fade" id="dealer-revision-modal" tabindex="-1" role="dialog" aria-label="Dealer agreement revision" data-backdrop="static"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Dealer agreement</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div><div class="modal-body"></div><div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Close</button></div></div></div></div>
</div>
@endsection
@section('js')
<script src="{{ asset('js/modern-account-directory.js') }}?v=revision1"></script>
<script src="{{ asset('js/dealer-agreement-revisions.js') }}?v=3"></script>
@endsection
