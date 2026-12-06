@extends('admin.layouts.master')
@push('style')
<style>
.bm-policy .policy-grid{display:grid;grid-template-columns:minmax(300px,1fr) minmax(0,1.4fr);gap:16px;height:calc(100dvh - 190px);min-height:240px}
.bm-policy .policy-grid>.card{min-height:0;margin:0;display:flex;flex-direction:column;border-top:3px solid #2563eb}.bm-policy .card-body{min-height:0;overflow:auto}.bm-policy .card-header{flex:0 0 auto}.bm-policy .table th{position:sticky;top:0;background:#eaf1fa;z-index:1}.bm-policy .table td,.bm-policy .table th{border:1px solid #bbcbdc}.bm-policy .current-policy{font-size:28px;font-weight:700;color:#174e94}.bm-policy .form-control{border-color:#aebfd3}.bm-policy .policy-note{background:#eef5ff;border:1px solid #c5d7ed;padding:12px;border-radius:5px}.bm-policy #policy-history td{overflow-wrap:anywhere}
@media(max-width:767px){.bm-policy .policy-grid{display:flex;flex-direction:column;height:auto}.bm-policy .history-body{max-height:50vh}}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-policy"><div class="content-header"><div class="container-fluid"><h1 class="m-0">{{ $title }}</h1><small class="text-muted">{{ $project->project }}</small></div></div>
<section class="content"><div class="container-fluid"><div class="policy-grid">
<div class="card"><div class="card-header"><strong>Project commission settings</strong></div><div class="card-body">
<div class="text-muted">Current recovery threshold</div><div id="policy-current" class="current-policy">{{ isset($state['current']['threshold'])?$state['current']['threshold'].'%':'Not configured' }}</div>
<p class="policy-note">Commission becomes proportionally eligible as confirmed customer recovery approaches this percentage of the sale value. New approvals capture the current policy. Existing approved bookings are not silently changed.</p>
@can('update dealer commission policy')
<form id="policy-form" action="{{ route('booking.commission-policy.update') }}" method="POST">
@csrf
@method('PUT')
<input type="hidden" name="expected_version" value="{{ $version }}">
<div class="form-group"><label for="policy-threshold">Recovery threshold (%)</label><input id="policy-threshold" class="form-control" name="threshold" type="number" min="0.0001" max="100" step="0.0001" required value="{{ $state['current']['threshold']??'' }}"></div>
<div class="form-group"><label for="policy-reason">Reason for change</label><textarea id="policy-reason" class="form-control" name="reason" maxlength="1000" rows="3" required></textarea></div>
<button class="btn btn-primary" type="submit">Save policy</button>
<div id="policy-feedback" role="status" class="mt-2"></div></form>
@else
<p class="text-muted">You have read-only access.</p>
@endcan
</div></div>
<div class="card"><div class="card-header"><strong>Policy change history</strong></div><div class="card-body history-body p-0"><table class="table table-bordered table-striped mb-0"><thead><tr><th>Revision</th><th>Threshold</th><th>Changed by (ID)</th><th>Changed at</th><th>Reason</th></tr></thead><tbody id="policy-history">
@forelse(array_reverse($state['history']) as $row)
<tr><td>{{ $row['revision'] }}</td><td>{{ $row['threshold'] }}%</td><td>{{ $row['actor_id'] }}</td><td>{{ $row['changed_at'] }}</td><td>{{ $row['reason'] }}</td></tr>
@empty
<tr><td colspan="5">No policy configured.</td></tr>
@endforelse
</tbody></table></div></div>
</div></div></section></div>
@endsection
@section('js')
<script src="{{ asset('js/dealer-commission-policy.js') }}"></script>
@endsection
