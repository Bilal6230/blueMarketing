@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<style>
.crm-dashboard-page .crm-dashboard-top{flex:0 0 auto;padding:10px 12px;border-bottom:1px solid #c4d2e3;background:#f8fbff;max-height:45%;overflow:auto}
.crm-dashboard-filters{display:grid;grid-template-columns:repeat(auto-fit,minmax(135px,1fr));gap:7px}
.crm-dashboard-filters label{font-size:12px;margin-bottom:3px}
.crm-dashboard-metrics{display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:6px;margin-top:10px}
.crm-dashboard-metric{background:#fff;border:1px solid #c4d2e3;border-radius:6px;padding:7px;text-align:left;color:#173a75;font-size:12px}
.crm-dashboard-metric strong{display:block;font-size:20px}
.crm-dashboard-metric.active{border-color:#2563eb;box-shadow:inset 0 0 0 1px #2563eb}
.crm-dashboard-page .bm-account-table th{position:sticky;top:0;z-index:2}
.crm-dashboard-page .bm-account-footer{flex:0 0 auto!important;min-height:36px}
.crm-dashboard-page select.tomselected,.crm-dashboard-page select.ts-hidden-accessible{position:absolute!important;width:1px!important;height:1px!important;clip:rect(0,0,0,0)!important;overflow:hidden!important}
.crm-dashboard-page .ts-wrapper{border:0!important;padding:0!important;background:transparent!important;box-shadow:none!important}
.crm-dashboard-page .ts-control{border:1px solid #ced4da;border-radius:.25rem;min-height:31px}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts crm-dashboard-page">
<div class="content-header"><div class="container-fluid d-flex align-items-center"><h1 class="m-0">CRM Dashboard</h1><div class="ml-auto"><a class="btn btn-outline-primary btn-sm" href="{{ route('crm.pipeline') }}">Sales Pipeline</a> <a class="btn btn-outline-primary btn-sm" href="{{ route('crm.lead.index') }}">Back to Leads</a></div></div></div>
<section class="content"><div class="container-fluid"><div class="card bm-account-card" id="crm-dashboard" data-url="{{ route('crm.dashboard',[],false) }}">
<div class="crm-dashboard-top"><form id="crm-dashboard-filters" novalidate><div class="crm-dashboard-filters">
<div><label for="crm-from">Lead created from</label><input id="crm-from" type="date" name="from" class="form-control form-control-sm"></div>
<div><label for="crm-to">Lead created to</label><input id="crm-to" type="date" name="to" class="form-control form-control-sm"></div>
@foreach(['employee'=>'Assigned employee','department'=>'Department','business'=>'Business type','campaign'=>'Campaign','source'=>'Lead source','status'=>'Call status'] as $key=>$label)
<div><label for="crm-filter-{{ $key }}">{{ $label }}</label><select id="crm-filter-{{ $key }}" name="{{ $key }}" class="form-control form-control-sm"><option value="">All</option>@if($key==='status')@foreach(\App\Services\Crm\FollowUpStatus::VALUES as $status)<option value="{{ $status }}">{{ Setting::getCallStatus($status) }}</option>@endforeach @endif</select></div>
@endforeach
</div><div class="mt-2 d-flex align-items-center"><button type="submit" class="btn btn-primary btn-sm mr-2">Apply filters</button><button type="button" id="crm-dashboard-reset" class="btn btn-outline-secondary btn-sm">Reset</button><small class="ml-auto text-muted">Date filters lead creation; stages and follow-ups reflect current state.</small></div></form>
<div class="crm-dashboard-metrics" role="group" aria-label="Dashboard counts">
@foreach(['all'=>'Total leads','new'=>'New status','won'=>'Converted (Closed Won)','lost'=>'Lost (Closed Lost)','due'=>'Due today','overdue'=>'Overdue','unscheduled'=>'Unscheduled','scheduled'=>'Scheduled','recovery'=>'Recovery-linked leads'] as $key=>$label)
<button type="button" class="crm-dashboard-metric" data-metric="{{ $key }}" aria-pressed="false" disabled>{{ $label }}<strong>—</strong></button>
@endforeach
</div><small class="d-block text-muted mt-1">Recovery-linked counts leads with active finalized bookings, not outstanding balances. Discontinued, tickets and service projects: not integrated yet.</small></div>
<div class="px-3 py-1 small text-muted" id="crm-dashboard-status" role="status">Loading dashboard…</div>
<div class="table-responsive bm-account-table-wrap"><table class="table table-bordered bm-account-table" id="crm-dashboard-table"><thead><tr>
@foreach(['Lead ID','Name','Assigned employee','Business type','Campaign','Source','Call status','Pipeline stage','Created','Follow-up','Actions'] as $heading)<th>{{ $heading }}</th>@endforeach
</tr></thead><tbody>@include('admin.partials.table-skeleton-rows',['rowCount'=>10,'columnWidths'=>[45,100,90,80,70,70,80,80,70,80,45]])</tbody></table></div>
<div class="bm-account-footer"><div class="bm-account-footer-left"><small id="crm-dashboard-count">Loading records…</small><select id="crm-dashboard-length" aria-label="Rows per page">@foreach([10,25,50,100] as $size)<option value="{{ $size }}" @selected($size===25)>{{ $size }}</option>@endforeach</select></div><div class="bm-account-pages" id="crm-dashboard-pages"></div></div>
</div></div></section></div>
@endsection
@push('script')
<script src="{{ asset('js/crm-dashboard.js') }}?v=1"></script>
@endpush
