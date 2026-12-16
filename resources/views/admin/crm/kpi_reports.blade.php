@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}?v=2">
<style>#crm-kpi-page .campaign-tabs{flex:1;min-height:0;display:flex;flex-direction:column}#crm-kpi-page .campaign-tabs>.active{display:flex;flex:1;min-height:0;flex-direction:column}#crm-kpi-page .bm-account-card{min-height:0}
#crm-kpi-filter select.tomselected,#crm-kpi-filter select.ts-hidden-accessible{position:absolute!important;width:1px!important;height:1px!important;padding:0!important;margin:0!important;border:0!important;clip:rect(0,0,0,0)!important;overflow:hidden!important}
#crm-kpi-filter .ts-wrapper{display:block!important;box-sizing:border-box!important;width:100%!important;max-width:100%!important;min-width:0;flex:1 1 100%!important;background:transparent!important;border:0!important;border-radius:0!important;padding:0!important;margin:0!important;height:auto!important;min-height:0!important;box-shadow:none!important}
#crm-kpi-filter .ts-wrapper .ts-control{box-sizing:border-box;width:100%;min-height:calc(2.25rem + 2px);padding:.375rem .75rem;border:1px solid #ced4da;border-radius:.25rem;background:#fff;font-size:1rem;line-height:1.5}
#crm-kpi-filter .ts-wrapper.single .ts-control,#crm-kpi-filter .ts-wrapper.multi .ts-control{padding-right:2rem;position:relative}
#crm-kpi-filter .ts-wrapper .ts-control:after{content:"";position:absolute;right:12px;top:50%;width:0;height:0;border:5px solid transparent;border-top-color:#6c757d;transform:translateY(-25%);pointer-events:none}
#crm-kpi-filter .ts-wrapper.focus .ts-control{border-color:#80bdff}
#crm-kpi-filter .ts-wrapper .ts-control>input{font:inherit;min-width:1rem}
#crm-kpi-filter .ts-wrapper.multi .ts-control>div{margin:2px 4px 2px 0;max-width:100%;white-space:normal;overflow-wrap:anywhere}
#crm-kpi-filter .ts-wrapper.disabled .ts-control{background:#e9ecef}
#crm-kpi-filter .ts-wrapper.is-invalid .ts-control,#crm-kpi-filter select.is-invalid + .ts-wrapper .ts-control{border-color:#dc3545!important}
#crm-kpi-filter .ts-dropdown{z-index:1060}
</style>
@endpush

@section('content')
<div id="crm-kpi-page" class="content-wrapper bm-modern-accounts bm-user-directory" data-url="{{ route('crm.kpi.index',[],false) }}">
<div class="content-header"><div class="container-fluid d-flex align-items-center"><h1 class="m-0">CRM KPI Reports</h1>@if($canTarget)<button type="button" class="btn btn-success btn-sm ml-auto mr-2" data-toggle="modal" data-target="#kpi-target-modal">Activity Target</button>@endif<a class="btn btn-outline-primary btn-sm {{ $canTarget?'':'ml-auto' }}" href="{{ route('crm.dashboard') }}">CRM Dashboard</a></div></div>
<section class="content"><div class="container-fluid">
<form id="crm-kpi-filter" class="d-none" novalidate><div class="row">
<div class="col-md-2 form-group"><label>From</label><input type="date" name="from" class="form-control" value="{{ now()->startOfMonth()->toDateString() }}" required></div>
<div class="col-md-2 form-group"><label>To</label><input type="date" name="to" class="form-control" value="{{ now()->toDateString() }}" required></div>
@foreach(['business'=>'business_type','source'=>'source','campaign'=>'campaign'] as $key=>$kind)
<div class="col-md-2 form-group"><label>{{ ucfirst($key) }}</label><select class="form-control" name="{{ $key }}"><option value="">All</option>@foreach($catalog[$kind] as $code=>$item)<option value="{{ $code }}">{{ $item['label'] }}</option>@endforeach</select></div>
@endforeach
<div class="col-md-2 form-group"><label>Employee</label><select class="form-control" name="employee"><option value="">All authorized</option>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></div>
</div><div><button class="btn btn-primary btn-sm" type="submit">Apply date and scope</button></div></form>
<ul class="nav nav-tabs"><li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#kpi-summary">KPI Summary</a></li><li class="nav-item"><a class="nav-link" data-toggle="tab" href="#kpi-evidence">Source Evidence</a></li></ul>
<div class="tab-content campaign-tabs">
@foreach(['summary'=>['Date Range','Business Type','Source','Campaign','Employee','Category','Metric','Value','Definition','Actions'],'evidence'=>['Reference','Description','Value']] as $kind=>$headings)
<div id="kpi-{{ $kind }}" class="tab-pane {{ $kind==='summary'?'active':'' }}"><div class="card bm-account-card" data-kpi-directory="{{ $kind }}">
<div class="p-2"><small data-directory-message class="text-muted">Loading authorized metrics…</small></div>
<div class="table-responsive bm-account-table-wrap"><table class="table table-bordered bm-account-table"><thead><tr>@foreach($headings as $heading)<th @if($kind==='summary' && in_array($heading,['Date Range','Business Type','Source','Campaign','Employee'])) data-filter="search" data-server-filter="{{ ['Date Range'=>'date','Business Type'=>'business','Source'=>'source','Campaign'=>'campaign','Employee'=>'employee'][$heading] }}" @elseif($heading==='Actions') data-filter="none" @endif>{{ $heading }}</th>@endforeach</tr></thead><tbody>@include('admin.partials.table-skeleton-rows',['rowCount'=>10,'columnWidths'=>array_fill(0,count($headings),65)])</tbody></table></div>
</div></div>
@endforeach
</div></div></section></div>
@if($canTarget)
<div class="modal fade bm-user-modal" id="kpi-target-modal" tabindex="-1" aria-labelledby="kpi-target-title"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
<form id="kpi-target-form" action="{{ route('crm.kpi.target') }}" method="POST" data-ajax="off">@csrf
<div class="modal-header"><h5 id="kpi-target-title" class="modal-title">Activity Target</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body">
<div class="form-group"><label>Employee *</label><select name="employee" class="form-control" required><option value="">Select employee</option>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></div>
<div class="form-group"><label>From *</label><input type="date" name="from" class="form-control" required></div>
<div class="form-group"><label>To *</label><input type="date" name="to" class="form-control" required></div>
<div class="form-group"><label>Structured activity target *</label><input type="number" name="target" min="1" max="99999999" step="1" class="form-control" required><small class="text-muted">Saving replaces the target for this employee and exact period.</small></div>
</div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
</form></div></div></div>
@endif
@endsection
@push('script')
<script src="{{ asset('js/blue-multi-directory.js') }}?v=4"></script>
<script src="{{ asset('js/crm-kpi-reports.js') }}?v=3"></script>
@endpush
