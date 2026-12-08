@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<style>
.bm-cheque-history .bm-cheque-context{flex:0 0 auto;padding:10px 14px;background:#f4f8ff;border-bottom:1px solid #becfe0}
.bm-cheque-history .bm-cheque-events{max-height:25vh;overflow:auto}
.bm-cheque-history .bm-cheque-events th{position:sticky;top:0;z-index:1}
</style>
@if(request()->boolean('history_modal'))
<style>
html,body,body .wrapper{height:100%!important;min-height:0!important;overflow:hidden!important;background:#fff!important}
body .main-header,body .main-sidebar,body .main-footer,body .control-sidebar,
body #bm-menu-source,body #bm-capsule-flyout,body #bm-sidebar-edge,body #bm-sidebar-toggle{display:none!important}
body .main-content.page-content{margin:0!important;padding:0!important;width:100%!important;max-width:100%!important;height:100dvh!important;min-height:0!important;overflow:hidden!important}
body.bm-account-directory-page .content-wrapper.bm-cheque-history,
body .content-wrapper.bm-cheque-history{margin:0!important;padding:8px!important;width:100%!important;max-width:100%!important;height:100dvh!important;max-height:100dvh!important;min-height:0!important}
body .bm-cheque-history .content-header a{display:none!important}
</style>
@endif
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts bm-cheque-history" data-account-kind="cheque-history">
 <div class="content-header"><div class="container-fluid"><div class="row align-items-center"><div class="col-sm-8"><h1 class="m-0">Cheque History Report</h1><small>Cheque No. {{ $ledger->t_number }}</small></div><div class="col-sm-4 text-right"><a href="{{ route('report.check') }}" class="btn btn-sm btn-outline-primary">Back to Reports</a></div></div></div></div>
 <section class="content"><div class="container-fluid"><div class="row"><div class="col-12"><div class="card bm-account-card">
 <div class="bm-cheque-context"><div class="row"><div class="col-md-4"><strong>Customer:</strong> {{ $ledger->customer_list?->first_name ?? '—' }} {{ $ledger->customer_list?->last_name }}</div><div class="col-md-4"><strong>Phone:</strong> {{ $ledger->customer_list?->phone_number ?? '—' }}</div><div class="col-md-4"><strong>Plot:</strong> {{ $ledger->plot_list ? Setting::getPlotTypeShort($ledger->plot_list->type).' - '.$ledger->plot_list->name : '—' }}</div></div><div><strong>Purpose:</strong> {{ $ledger->cheque_purpose ?: 'Not recorded for this cheque.' }}</div>
 <button type="button" class="btn btn-sm btn-outline-primary mt-2" data-toggle="modal" data-target="#chequeHistoryEvents">Lifecycle events ({{ isset($lifecycleEvents) ? $lifecycleEvents->count() : 0 }})</button></div>
 <div class="bm-modern-export-toolbar bm-export-placeholder">@foreach(['Copy','CSV','Excel','PDF','Print','Column Visibility'] as $label)<button type="button" class="bm-modern-export-btn" disabled>{{ $label }}</button>@endforeach</div>
 <div class="card-body table-responsive bm-account-table-wrap"><table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
 <thead><tr>@foreach(['#','Passing Date','Status','Description Note','Bank Name','Account','Last Updated Date'] as $label)<th @if(in_array($label,['Status','Bank Name','Account'])) data-filter="choices" @endif>{{ $label }}</th>@endforeach</tr></thead>
 <tbody>@include('admin.partials.table-skeleton-rows', ['rowCount'=>10,'columnWidths'=>[45,75,65,90,75,85,75]])
 @foreach ($checkHistory ?? [] as $index => $history)
                            <tr>
                                <td>{{ $index + 1 }}</td>
                                <td>{{ $history['passing_date'] ?? '—' }}</td>
                                
                                <td>
                                    <span class="badge {{ collect(check_status())->firstWhere('id', $history['passing_status'])['badge'] ?? 'badge-secondary' }}" style="width: 80px">
                                        {{ collect(check_status())->firstWhere('id', $history['passing_status'])['name'] ?? 'Unknown' }}
                                    </span>
                                </td>
                                <td>{{ $history['description_note'] }}</td>
                                <td>{{ $history['bank_name'] }}</td>
                                
                                <!-- Fetch Head Account and Sub Account Names using Credit Account ID -->
                                <td >
                                    <div class="d-flex flex-column">
                                        <span class="font-weight-bold">{{ getHeadAccountNameById($history['credit_account_id']) }}</span>
                                        <small class="text-muted">{{ getSubAccountNameById($history['credit_account_id']) }}</small>
                                    </div>
                                </td>
                                
                                
                                <td>{{ $history['updated_at'] ?? '—' }}</td>
                            </tr>
                            @endforeach</tbody></table></div>
 <div class="bm-account-footer bm-account-footer-placeholder"><small>Loading records...</small></div>
 </div></div></div></div></section>
 <div class="modal fade" id="chequeHistoryEvents" tabindex="-1" aria-labelledby="chequeHistoryEventsTitle"><div class="modal-dialog modal-xl modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" id="chequeHistoryEventsTitle">Cheque Lifecycle Events</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div><div class="modal-body" style="max-height:65vh;overflow:auto"><table class="table table-bordered bm-account-table"><thead><tr><th>Date</th><th>Event</th><th>Transition</th><th>Purpose</th><th>Note</th></tr></thead><tbody>
 @forelse($lifecycleEvents ?? [] as $event)<tr><td>{{ $event->created_at }}</td><td>{{ ucwords(str_replace('_',' ',$event->event_type)) }}</td><td>{{ $event->from_status ?? '—' }} → {{ $event->to_status ?? '—' }}</td><td>{{ $event->purpose ?: '—' }}</td><td>{{ $event->note ?: '—' }}</td></tr>@empty<tr><td colspan="5" class="text-muted text-center">No lifecycle events recorded yet.</td></tr>@endforelse
 </tbody></table></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button></div></div></div></div>
</div>
@endsection
@section('js')
<script src="{{ asset('js/modern-account-directory.js') }}?v=phase11-cheque-history"></script>
@endsection
