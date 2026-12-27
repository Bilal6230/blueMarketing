@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<style>
.crm-dashboard-page .crm-dashboard-top{flex:0 0 auto;padding:8px 12px;border-bottom:1px solid #c4d2e3;background:#f8fbff;max-height:35%;overflow:auto}
.crm-dashboard-metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:6px;margin-top:0}
.crm-dashboard-metric{background:#fff;border:1px solid #c4d2e3;border-radius:6px;padding:7px;text-align:left;color:#173a75;font-size:12px}
.crm-dashboard-metric strong{display:block;font-size:20px}
.crm-dashboard-metric.active{border-color:#2563eb;box-shadow:inset 0 0 0 1px #2563eb}
.crm-dashboard-page .bm-account-table th{position:sticky;top:0;z-index:2}
.crm-dashboard-page .bm-account-footer{flex:0 0 auto!important;min-height:36px}
.crm-dashboard-tabs{display:flex;flex:1 1 0%;min-height:0;overflow:hidden}
.crm-dashboard-tabs>.tab-pane.active{display:flex;flex-direction:column;flex:1 1 0%;min-height:0;min-width:0}
.crm-dashboard-tabs>#crm-role-pane.active,.crm-dashboard-tabs>#crm-recovery-pane.active{overflow:auto;display:block}
.crm-dashboard-tabs #crm-leads-pane>.bm-account-table-wrap{flex:1 1 0%;min-height:0;overflow:auto}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts crm-dashboard-page">
<div class="content-header">
    <div class="container-fluid d-flex align-items-center">
        <h1 class="m-0">CRM Dashboard</h1>
        <div class="ml-auto">
            <a class="btn btn-outline-primary btn-sm" href="{{ route('crm.management.index') }}">Management Q&amp;A</a>
            @if(\App\Support\Crm\AiMonitoring::allowed(auth()->user(), (int) getSelectedTown()))
                <a class="btn btn-outline-primary btn-sm" href="{{ route('crm.monitor.index') }}">AI Monitoring</a>
            @endif
            <a class="btn btn-outline-primary btn-sm" href="{{ route('crm.kpi.index') }}">KPI Reports</a>
            @can('read accounting')
                <a class="btn btn-outline-primary btn-sm" href="{{ route('crm.billing.index') }}">Recurring Billing</a>
            @endcan
            @can('update setting')
                <a class="btn btn-outline-primary btn-sm" href="{{ route('crm.automation.index') }}">Automation</a>
            @endcan
            <a class="btn btn-outline-primary btn-sm" href="{{ route('crm.campaigns.index') }}">Campaigns &amp; Segmentation</a>
            <a class="btn btn-outline-primary btn-sm" href="{{ route('crm.tickets.index') }}">Tickets</a>
            <a class="btn btn-outline-primary btn-sm" href="{{ route('crm.pipeline') }}">Sales Pipeline</a>
            <a class="btn btn-outline-primary btn-sm" href="{{ route('crm.lead.index') }}">Back to Leads</a>
        </div>
    </div>
</div>
<section class="content"><div class="container-fluid"><div class="card bm-account-card" id="crm-dashboard" data-url="{{ route('crm.dashboard',[],false) }}">
<ul class="nav nav-tabs px-2 pt-2 flex-shrink-0" role="tablist">
<li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#crm-leads-pane" role="tab" aria-selected="true">Lead Overview</a></li>
<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#crm-role-pane" role="tab" aria-selected="false">Role Dashboards</a></li>
@if(($recoveryTotals ?? null)!==null)<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#crm-recovery-pane" role="tab" aria-selected="false">Recovery</a></li>@endif
</ul>
<div class="tab-content crm-dashboard-tabs">
<div class="tab-pane active" id="crm-leads-pane" role="tabpanel">
<div class="crm-dashboard-top">
<div class="crm-dashboard-metrics" role="group" aria-label="Dashboard counts">
@foreach(['all'=>'Total leads','new'=>'New status','won'=>'Converted (Closed Won)','lost'=>'Lost (Closed Lost)','due'=>'Due today','overdue'=>'Overdue','unscheduled'=>'Unscheduled','scheduled'=>'Scheduled','recovery'=>'Recovery-linked leads'] as $key=>$label)
<button type="button" class="crm-dashboard-metric" data-metric="{{ $key }}" aria-pressed="false" disabled>{{ $label }}<strong>—</strong></button>
@endforeach
</div><small class="d-block text-muted mt-1">Created date filters the lead cohort; stages and follow-ups reflect current state. Recovery-linked counts active finalized bookings, not outstanding balances. If Unavailable, booking, booking report and accounting read permissions are required. Discontinued, tickets and service projects: not integrated yet.</small></div>
<div class="px-3 py-1 small text-muted" id="crm-dashboard-status" role="status">Loading dashboard…</div>
<div class="table-responsive bm-account-table-wrap"><table class="table table-bordered bm-account-table" id="crm-dashboard-table"><thead><tr>
@foreach(['id'=>'Lead ID','name'=>'Name','employee'=>'Assigned employee','department'=>'Department','business'=>'Business type','campaign'=>'Campaign','source'=>'Source','status'=>'Call status','stage'=>'Pipeline stage','created_at'=>'Created','follow_up'=>'Follow-up','actions'=>'Actions'] as $key=>$heading)
<th data-key="{{ $key }}"><span>{{ $heading }}</span>@if($key!=='actions')<button type="button" class="bm-account-col" aria-label="Sort or filter {{ $heading }}" aria-expanded="false"><i class="fas fa-caret-down" aria-hidden="true"></i></button>@endif</th>
@endforeach
</tr></thead><tbody>@include('admin.partials.table-skeleton-rows',['rowCount'=>10,'columnWidths'=>[45,100,90,80,80,70,70,80,80,70,80,45]])</tbody></table></div>
<div class="bm-account-footer"><div class="bm-account-footer-left"><small id="crm-dashboard-count">Loading records…</small><select id="crm-dashboard-length" aria-label="Rows per page">@foreach([10,25,50,100] as $size)<option value="{{ $size }}" @selected($size===25)>{{ $size }}</option>@endforeach</select><button type="button" id="crm-dashboard-reset" class="btn btn-outline-secondary btn-sm">Reset filters</button></div><div class="bm-account-pages" id="crm-dashboard-pages"></div></div>
</div>
<div class="tab-pane p-3" id="crm-role-pane" role="tabpanel">@include('admin.crm.role_dashboard')</div>
@if(($recoveryTotals ?? null)!==null)<div class="tab-pane p-3" id="crm-recovery-pane" role="tabpanel">
<h6>Recovery overview — authorized project bookings (unfiltered)</h6>
<div class="d-flex flex-wrap small mt-1">
@foreach(['overdue'=>'Overdue','due_today'=>'Due today','upcoming'=>'Upcoming','credit'=>'Excess receipts','review'=>'Review required'] as $key=>$label)
<div class="mr-3 mb-1">{{ $label }}: <strong>{{ $recoveryTotals[$key] }}</strong></div>
@endforeach
</div><small class="text-muted">Oldest-due projection; review cases excluded. Refresh page for updated amounts. Use Recovery-linked leads and Open Work for drill-down.</small>

</div>@endif
</div>
</div></div></section></div>
@endsection
@push('script')
<script src="{{ asset('js/crm-role-dashboard.js') }}?v=2"></script>
<script src="{{ asset('js/crm-dashboard.js') }}?v=2"></script>
@endpush
