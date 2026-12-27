@extends(request()->header('X-Booking-Workspace') === 'fragment' ? 'admin.booking.partials.workspace-fragment-layout' : 'admin.layouts.master')
@section('title', 'Draft Booking & Approval Queue')
@push('style')
<style data-plot-workspace-style>
.bm-draft-directory .bm-account-table thead th{position:sticky;top:0;z-index:2}
.bm-draft-directory .bm-draft-toolbar{margin-left:auto;display:flex;gap:8px;align-items:center}
.bm-draft-directory .modal-dialog{max-width:1140px;width:calc(100% - 32px)}
.bm-draft-directory .modal-body{max-height:70vh;overflow:auto}
.bm-draft-directory .draft-edit-section{padding:12px;border:1px solid #becfe0;margin:8px 0}
.bm-draft-directory .modal-body form{margin-bottom:12px;padding:12px;border:1px solid #dce6f1;border-radius:6px}
.bm-draft-directory .bm-booking-tabs{gap:4px;flex-wrap:wrap;border-bottom:1px solid #c3d5eb;margin-bottom:12px}
.bm-draft-directory .bm-booking-tabs .nav-link{font-size:14px;font-weight:600;color:#315477;padding:10px 12px}
.bm-draft-directory .bm-booking-tabs .nav-link.active{color:#174ea6;box-shadow:inset 0 3px #2563eb}
.bm-draft-directory .draft-fields-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px 10px}
.bm-draft-directory .draft-correction-form .tab-pane{padding:12px;border:1px solid #c3d5eb;border-radius:6px}
.bm-draft-directory .draft-price-summary{background:#eef5ff;padding:10px;border-radius:6px}
@media(max-width:991px){.bm-draft-directory .draft-fields-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:575px){.bm-draft-directory .draft-fields-grid{grid-template-columns:1fr}}
.bm-draft-directory .draft-fields-grid>.form-group{min-width:0;margin:0}
.bm-draft-directory .draft-fields-grid label{display:block;margin-bottom:4px}
.bm-draft-directory .draft-fields-grid .form-control{width:100%;min-width:0}
.bm-draft-directory .draft-correction-footer{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:12px;align-items:end;margin-top:12px}
.bm-draft-directory .draft-reason-field{grid-column:auto}
.bm-draft-directory .draft-source-group[hidden]{display:none!important}
.bm-draft-directory .draft-review-modal .draft-fields-grid>div{min-width:0;overflow-wrap:anywhere}
.bm-draft-directory #draft-queue-modals .modal-dialog{max-width:1360px;width:calc(100% - 36px)}
.bm-draft-directory #draft-queue-modals .modal-body{max-height:calc(100dvh - 180px)}
@media(max-width:767px){.bm-draft-directory .draft-reason-field{grid-column:auto}.bm-draft-directory .draft-correction-footer{grid-template-columns:1fr}}
.bm-draft-directory #draft-queue-modals .modal-body{padding:10px 14px}
.bm-draft-directory #draft-queue-modals .modal-body form{padding:9px;margin-bottom:8px}
.bm-draft-directory #draft-queue-modals .draft-edit-section{padding:8px;margin:5px 0}
.bm-draft-directory #draft-queue-modals .draft-correction-form .tab-pane{padding:8px}
.bm-draft-directory #draft-queue-modals .form-control{height:32px;padding:4px 8px;font-size:13px}
.bm-draft-directory #draft-queue-modals label{margin-bottom:3px;font-size:13px}
.bm-draft-directory #draft-queue-modals .bm-booking-tabs{margin-bottom:8px}
.bm-draft-directory #draft-queue-modals .bm-booking-tabs .nav-link{padding:7px 10px}
.bm-draft-directory #draft-queue-modals .draft-correction-footer{margin-top:8px}
.bm-draft-directory .draft-payment-grid .draft-payment-actions{grid-column:1/-1;justify-content:flex-end}
.bm-draft-directory .draft-payment-grid .draft-payment-actions .btn{min-width:100px}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts bm-user-directory bm-draft-directory" data-booking-tab="draft" data-account-kind="booking-draft">
<div class="content-header"><div class="container-fluid"><div class="row"><div class="col-sm-8"><div class="bm-booking-heading"><h1 class="m-0">Plot Management</h1>@include('admin.booking.partials.workspace-tabs',['activeBookingTab'=>'draft'])</div></div></div></div></div>
<section class="content"><div class="container-fluid"><div class="row"><div class="col-12">
<div class="card bm-account-card">
<div class="bm-modern-export-toolbar bm-export-placeholder" aria-label="Table export toolbar loading">
@foreach(['Copy','CSV','Excel','PDF','Print','Column Visibility'] as $label)
<button type="button" class="bm-modern-export-btn" disabled>{{ $label }}</button>
@endforeach
<div class="bm-draft-toolbar">
@can('approve booking draft')
@can('finance dr create')
<button type="button" class="btn btn-outline-primary btn-sm" data-toggle="modal" data-target="#draft-refunds-modal">Cancelled booking refunds</button>
@endcan
@endcan
</div>
</div>
<div class="card-body table-responsive bm-account-table-wrap">
<table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
<thead><tr><th>#</th><th>Draft</th><th>Customer</th><th>Plot</th><th>Booking Date</th><th>Amount</th><th>Status</th><th>Action</th></tr></thead>
<tbody>
@include('admin.partials.table-skeleton-rows', ['rowCount'=>10,'columnWidths'=>[45,75,85,75,70,65,55,45]])
@foreach($drafts as $draft)
<tr><td>{{ $loop->iteration }}</td><td>{{ $draft->draft_number }}</td><td>{{ $draft->buyer_snapshot['buyer_name'] ?? trim(($draft->customer?->first_name ?? '').' '.($draft->customer?->last_name ?? '')) }}</td><td>{{ $draft->plot?->name }}</td><td>{{ substr((string)$draft->booking_date,0,10) }}</td><td>{{ $draft->total_price }}</td><td>{{ ucfirst($draft->lifecycle_status) }}</td><td class="blue-actions-cell">
@if(auth()->user()->can('print booking'))
<a class="btn btn-sm btn-outline-primary" data-blue-action-label="Print draft" data-blue-action-type="print" target="_blank" rel="noopener" href="{{ route('booking.documents.preview',['draft',$draft->id]) }}"><i class="fas fa-print"></i></a>
@endif
<button type="button" class="btn btn-sm btn-outline-primary" data-blue-action-label="View draft" data-blue-action-type="view" data-toggle="modal" data-target="#draft-modal-{{ $draft->id }}"><i class="fas fa-eye"></i></button><button type="button" class="btn btn-sm btn-outline-success" data-blue-action-label="Review / Decision" data-blue-action-type="view" data-toggle="modal" data-target="#draft-review-{{ $draft->id }}"><i class="fas fa-clipboard-check"></i></button>@if($draftAdvanceHistory->get($draft->id,collect())->isNotEmpty())<button type="button" class="btn btn-sm btn-outline-primary" data-blue-action-label="Historical Advance Payments" data-blue-action-type="view" data-toggle="modal" data-target="#draft-advance-{{ $draft->id }}"><i class="fas fa-wallet"></i></button>@endif @if($pendingByDraft->get($draft->id,collect())->isNotEmpty() && auth()->user()->can('update booking') && auth()->user()->can('finance cr create'))<button type="button" class="btn btn-sm btn-outline-primary" data-blue-action-label="Historical Bank Reservations" data-blue-action-type="view" data-toggle="modal" data-target="#draft-bank-{{ $draft->id }}"><i class="fas fa-university"></i></button>@endif</td></tr>
@endforeach
</tbody></table></div>
<div class="bm-account-footer bm-account-footer-placeholder"><div class="bm-account-footer-left"><small class="text-muted">Loading records...</small><select disabled aria-label="Rows per page"><option>25</option></select><button type="button" class="btn btn-outline-secondary btn-sm" disabled>Reset filters</button></div><div class="bm-account-pages"><button type="button" class="dv-page-btn" disabled>1</button></div></div>
</div></div></div></div></section>
<div id="draft-queue-modals">
<script type="application/json" id="draft-bank-candidates">@json($pendingCandidates)</script>
@foreach($drafts as $draft)
<div class="modal fade" id="draft-modal-{{ $draft->id }}" tabindex="-1" role="dialog" aria-label="Draft booking actions"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title">{{ $draft->draft_number }} — {{ ucfirst($draft->lifecycle_status) }}</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body"><p><strong>Sale amount:</strong> {{ $draft->total_price }}</p>
@if(in_array($draft->lifecycle_status,['draft','returned'],true) && auth()->user()->can('update booking'))
@include('admin.booking.partials.draft-editor')
@endif
</div><div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Close</button></div>
</div></div></div>
@include('admin.booking.partials.draft-review')
@include('admin.booking.partials.draft-advance')
@if(auth()->user()->can('update booking') && auth()->user()->can('finance cr create'))
@include('admin.booking.partials.draft-bank')
@endif
@endforeach
<div class="modal fade" id="draft-refunds-modal" tabindex="-1" role="dialog" aria-label="Cancelled booking refunds"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Cancelled final bookings</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div><div class="modal-body">
@can('approve booking draft')
@can('finance dr create')
<h5>Cancelled final bookings — Refunds</h5>
@foreach($refundBookings as $refund)
<div class="border p-2 mb-2">
<strong>{{ $refund->final_booking_number }}</strong>
@php($state=$refundStates[$refund->id]??null)
@if($state)
<div class="draft-fields-grid my-2">
@foreach(['Original payable'=>$state['payable'],'Refunded'=>$state['refunded'],'Remaining refund'=>$state['remaining']] as $label=>$amount)
<div class="draft-price-summary"><small class="d-block">{{ $label }}</small><strong>{{ number_format((float)$amount,2) }}</strong></div>
@endforeach
</div>
@else
<div class="alert alert-warning">Refund accounting requires reconciliation. Posting unavailable.</div>
@endif
@if($state && bccomp($state['remaining'],'0',2)>0)
<form method="POST" action="{{ route('booking.final.refund',$refund->id) }}">
@csrf
<input type="hidden" name="kind" value="refund">
<input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}">
<div class="draft-fields-grid draft-payment-grid">
<div class="form-group"><label>Payment method</label><select name="method" class="form-control form-control-sm draft-method"><option value="cash">Cash</option><option value="online">Verified Online</option><option value="cheque">Cleared Cheque</option></select></div>
<div class="form-group"><label>Refund amount</label><input name="amount" type="number" min="0.01" step="0.01" required max="{{ $state['remaining'] }}" class="form-control form-control-sm"></div>
<div class="form-group"><label>Date</label><input name="date" type="date" value="{{ now()->toDateString() }}" required class="form-control form-control-sm"></div>
<div class="form-group draft-source-group" hidden><label>Verified source</label><select name="instrument_id" class="form-control form-control-sm draft-instrument" disabled hidden><option value="">Select verified source</option></select></div>
<div class="form-group draft-reason-field"><label>Refund reason</label><input name="reason" maxlength="300" required placeholder="Refund reason" class="form-control form-control-sm"></div>
<div class="d-flex align-items-end justify-content-end draft-payment-actions"><button type="submit" class="btn btn-sm btn-outline-primary">Post refund</button></div>
</div>
</form>
@endif
<div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr><th>Date</th><th>Method</th><th>Amount</th><th>Reference</th><th>Reason</th></tr></thead><tbody>@forelse($refundHistory->get($refund->id,collect()) as $event)<tr><td>{{ $event->new_values['date']??'—' }}</td><td>{{ ucfirst($event->new_values['method']??'cash') }}</td><td>{{ $event->new_values['amount']??'—' }}</td><td>{{ $event->new_values['reference']??'—' }}</td><td>{{ $event->reason }}</td></tr>@empty<tr><td colspan="5" class="text-muted text-center">No refund transactions recorded.</td></tr>@endforelse</tbody></table></div></div>
@endforeach
@endcan
@endcan

</div><div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Close</button></div></div></div></div>
</div></div>
@endsection

@section('js')
@include('admin.booking.partials.workspace-scripts')
@endsection
