@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}?v=2">
<style>
.bm-policy .policy-summary{display:flex;align-items:center;gap:12px;flex-wrap:wrap;margin:0 0 12px;padding:10px 14px;background:#fff;border:1px solid #c4d2e3;border-radius:8px;font-size:14px}
.bm-policy .policy-summary strong{color:#173a75;font-size:17px}.bm-policy .policy-summary .policy-help{flex:1 1 260px;font-size:13px;color:#526b87}
.bm-policy .bm-account-table thead th{position:sticky;top:0;z-index:2}
.bm-policy .bm-account-table td:nth-child(6){white-space:normal;min-width:220px;overflow-wrap:anywhere}
.bm-policy .bm-account-table th:nth-child(2){min-width:140px}
.bm-policy .modal-dialog{max-width:660px;width:calc(100% - 32px)}
.bm-policy .modal-body{overflow:auto;max-height:65vh}
.bm-policy .modal .form-control{font-size:14px}
.bm-policy .policy-note{font-size:13px;background:#eef5ff;border:1px solid #c5d7ed;padding:10px;border-radius:5px}
.bm-policy .bm-account-card{min-height:0!important}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts bm-user-directory bm-policy" data-account-kind="dealer-policy">
<div class="content-header"><div class="container-fluid"><div class="d-flex justify-content-between align-items-center">
<h1 class="m-0">{{ $title }}</h1>
@can('update dealer commission policy')
<button type="button" class="btn btn-success btn-sm" id="policy-update"><i class="fas fa-plus mr-1"></i> New Policy</button>
@endcan
</div></div></div>
<section class="content"><div class="container-fluid">
<div class="policy-summary">
<div><small class="text-muted d-block">Project</small><strong>{{ $project->project }}</strong></div>
<div class="border-left pl-3"><small class="text-muted d-block">Current recovery threshold</small><strong id="policy-current">{{ isset($state['current']['threshold'])?$state['current']['threshold'].'%':'Not configured' }}</strong></div>
<div class="border-left pl-3"><small class="text-muted d-block">Effective from</small><strong id="policy-effective">{{ $state['current']['changed_at']??'—' }}</strong></div><div class="policy-help">New approvals capture the current policy. Existing approved bookings retain their original policy.</div>
</div>
<div class="row"><div class="col-12"><div class="card bm-account-card">
<div class="bm-modern-export-toolbar bm-export-placeholder" aria-label="Table export toolbar loading">
@foreach(['Copy','CSV','Excel','PDF','Print','Column Visibility'] as $label)
<button type="button" class="bm-modern-export-btn" disabled>{{ $label }}</button>
@endforeach
</div>
<div class="card-body table-responsive bm-account-table-wrap">
<table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
<thead><tr><th>Revision</th><th>Threshold</th><th>Changed by (ID)</th><th>Changed Date</th><th>Status</th><th>Reason</th><th>Action</th></tr></thead>
<tbody id="policy-history">
@for($i=0;$i<6;$i++)
<tr class="bm-cell-skeleton-row" aria-hidden="true">
@for($j=0;$j<7;$j++)
<td><span class="bm-cell-skeleton"></span></td>
@endfor
</tr>
@endfor
@foreach(array_reverse($state['history']) as $row)
<tr><td>{{ $row['revision'] }}</td><td>{{ $row['threshold'] }}%</td><td>{{ $row['actor_id'] }}</td><td>{{ $row['changed_at'] }}</td><td>{{ ($row['action']??'set')==='deactivate'?'Deactivation':(($state['current']['revision']??null)===$row['revision']?'Current':'Historical') }}</td><td>{{ $row['reason'] }}</td>
<td class="blue-actions-cell">
<button type="button" class="btn btn-sm btn-outline-primary policy-row-view" data-blue-action-label="View policy" data-blue-action-type="view" data-revision="{{ $row['revision'] }}"><i class="fas fa-eye"></i></button>
@can('update dealer commission policy')
@if(($state['current']['revision']??null)===$row['revision'])
<button type="button" class="btn btn-sm btn-outline-danger policy-row-delete" data-blue-action-label="Deactivate current policy" data-blue-action-type="delete" data-revision="{{ $row['revision'] }}" data-url="{{ route('booking.commission-policy.destroy',$row['revision']) }}"><i class="fas fa-ban"></i></button>
@endif
@endcan
</td>
</tr>
@endforeach
</tbody></table></div>
<div class="bm-account-footer bm-account-footer-placeholder"><div class="bm-account-footer-left"><small class="text-muted">Loading records...</small><select disabled aria-label="Rows per page"><option>25</option></select><button type="button" class="btn btn-outline-secondary btn-sm" disabled>Reset filters</button></div><div class="bm-account-pages"><button type="button" class="dv-page-btn" disabled>1</button></div></div>
</div></div></div></div></section>
@can('update dealer commission policy')
<div class="modal fade" id="policy-editor" tabindex="-1" role="dialog" aria-labelledby="policy-editor-title" data-backdrop="static">
<div class="modal-dialog modal-dialog-centered" role="document"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="policy-editor-title">New Commission Policy</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<form id="policy-form" action="{{ route('booking.commission-policy.update') }}" method="POST">
@csrf
@method('PUT')
<input type="hidden" name="expected_version" value="{{ $version }}">
<div class="modal-body">
<p id="policy-editor-note" class="policy-note">Commission becomes proportionally eligible as confirmed customer recovery approaches this percentage of the sale value. Existing approved bookings are not silently changed.</p>
<div class="mb-3 text-muted">Current policy: <strong id="policy-modal-current">—</strong></div><div class="form-group"><label for="policy-threshold">Recovery threshold (%)</label><input id="policy-threshold" class="form-control" name="threshold" type="number" min="0.0001" max="100" step="0.0001" required value=""></div>
<div class="form-group mb-0"><label for="policy-reason">Reason for change</label><textarea id="policy-reason" class="form-control" name="reason" maxlength="1000" rows="3" required></textarea></div>
<div id="policy-feedback" role="alert" class="mt-2"></div><button type="button" id="policy-review" class="btn btn-sm btn-outline-primary mt-2 d-none">Review latest policy</button>
</div><div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Cancel</button><button class="btn btn-primary btn-sm" type="submit">Save policy</button></div>
</form></div></div></div>
@endcan
<input type="hidden" id="policy-state-url" value="{{ route('booking.commission-policy.index') }}">
<div class="modal fade" id="policy-view" tabindex="-1" role="dialog" aria-labelledby="policy-view-title">
<div class="modal-dialog modal-dialog-centered" role="document"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title" id="policy-view-title">Policy revision details</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body"><dl class="row mb-0" id="policy-view-details"></dl><div id="policy-view-feedback" role="status"></div></div>
<div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Close</button></div>
</div></div></div>
</div>
@endsection
@section('js')
<script src="{{ asset('js/modern-account-directory.js') }}?v=policy1"></script>
<script src="{{ asset('js/dealer-commission-policy.js') }}?v=4"></script>
@endsection
