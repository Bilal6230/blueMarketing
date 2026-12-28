@extends('admin.layouts.master')
@section('title',$title)
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<style>
#crmOperationalReports .report-scope{display:flex;align-items:end;gap:.5rem;flex-wrap:wrap;padding:.5rem .7rem}
#crmOperationalReports .report-scope label{font-size:.78rem;font-weight:600;display:block;margin-bottom:.15rem}
#crmOperationalReports .report-scope select,#crmOperationalReports .report-scope input{max-width:15rem}
#crmOperationalReports .report-definitions{max-height:5.5rem;overflow:auto;flex-shrink:0;background:#f5f8fc;color:#30415a}
#crmOperationalReports .bm-account-card{display:flex;flex:1 1 auto;min-height:0;flex-direction:column}
#crmOperationalReports .bm-account-table-wrap{min-height:0;overflow:auto}
#crmOperationalReports th,#crmOperationalReports td{white-space:normal;min-width:7rem;max-width:25rem;overflow-wrap:anywhere}
#crmOperationalReports .report-scope select{min-width:7rem}
#crmOperationalReports .report-scope .form-group{margin:0}
</style>
@endpush
@section('content')
<div id="crmOperationalReports" class="content-wrapper bm-modern-accounts" data-account-kind="crm-operational-report" data-report-title="{{ $title }} — {{ $project->project }} ({{ $from }} to {{ $to }})">
 <div class="content-header"><div class="container-fluid"><div class="row align-items-center">
  <div class="col"><h1 class="m-0">{{ $title }}</h1><small class="text-muted">CRM Reports · {{ $project->project }} · Pakistan time</small></div>
  <div class="col-auto">
   @if($report==='dealer' && $canReferral)<button type="button" class="btn btn-sm btn-success" data-toggle="modal" data-target="#crmOperationalReferral">Record Dealer Referral</button>@endif
   @if($report==='targets' && $canTarget)<button type="button" class="btn btn-sm btn-success" data-toggle="modal" data-target="#crmOperationalTarget">Set Employee Target</button>@endif
  </div>
 </div></div></div>
 <section class="content"><div class="container-fluid"><div class="row"><div class="col-12"><div class="card bm-account-card">
 <form class="report-scope" method="GET" action="{{ route('report.crm-insights.index') }}" data-ajax="off" id="crmOperationalScope">
  <input type="hidden" name="project" value="{{ $project->id }}">
  <div class="form-group"><label for="crm-report">Report</label><select class="form-control form-control-sm" id="crm-report" name="report">
   @foreach($reports as $key=>$label)<option value="{{ $key }}" @selected($report===$key)>{{ $label }}</option>@endforeach
  </select></div>
  <div class="form-group"><label for="crm-project">Project (change in top selector)</label><input id="crm-project" class="form-control form-control-sm" readonly value="{{ $project->project }}"></div>
  <div class="form-group"><label for="crm-from">From</label><input id="crm-from" type="date" class="form-control form-control-sm" name="from" value="{{ $from }}" required></div>
  <div class="form-group"><label for="crm-to">To</label><input id="crm-to" type="date" class="form-control form-control-sm" name="to" value="{{ $to }}" required></div>
  @foreach(['employee'=>['Employee',$employeeOptions,$employee], 'monitor'=>[$report==='overall'?'Team (manager)':'Monitor',$monitorOptions,$monitor],'source'=>['Source',$sources,$source],'priority'=>['Priority',$priorities,$priority]] as $key=>[$label,$options,$value])
   @continue($report==='overall' && in_array($key,['source','priority']))
   <div class="form-group"><label for="crm-{{ $key }}">{{ $label }}</label><select id="crm-{{ $key }}" class="form-control form-control-sm" name="{{ $key }}"><option value="">All authorized</option>
    @foreach($options as $val=>$text)<option value="{{ $val }}" @selected((string)$val===(string)$value)>{{ $text }}</option>@endforeach
   </select></div>
  @endforeach
  @if($report==='untouched')<div class="form-group"><label for="crm-days">Untouched days</label><input id="crm-days" class="form-control form-control-sm" type="number" name="days" min="1" max="365" value="{{ $days }}"></div>@endif
  <button type="submit" class="btn btn-primary btn-sm">Apply</button>
  <a class="btn btn-outline-secondary btn-sm" href="{{ route('report.crm-insights.index',['report'=>$report]) }}">Reset scope</a>
 </form>
 <div class="report-definitions px-3 py-2 small">
  @foreach($notes as $note)<div>{{ $note }}</div>@endforeach
  @if(!$bookingAllowed && in_array($report,['overall','targets','dealer','visits','funnel']))<div><strong>Booking data unavailable:</strong> requires existing booking/report/accounting permissions.</div>@endif
  <div>Unavailable = required evidence or permission is absent; it does not mean zero.</div>
 </div>
 @include('admin.partials.table-export-placeholder')
 <div class="card-body table-responsive bm-account-table-wrap">
  <table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
   <thead><tr>@foreach($columns as $label)<th @if(in_array($label,['Employee','Monitor','Priority','Status','CRM status','Lead source','Activity type'])) data-filter="choices" @endif>{{ $label }}</th>@endforeach</tr></thead>
   <tbody>
    @include('admin.partials.table-skeleton-rows',['rowCount'=>10,'columnWidths'=>array_fill(0,count($columns),65)])
    @foreach($rows as $record)<tr>@foreach($record as $value)<td>{{ $value===null?'Unavailable':$value }}</td>@endforeach</tr>@endforeach
   </tbody>
  </table>
 </div>
 <div class="bm-account-footer bm-account-footer-placeholder"><small>Loading records…</small></div>
 </div></div></div></div></section>
</div>
@if($report==='targets' && $canTarget)
<div class="modal fade bm-user-modal" id="crmOperationalTarget" tabindex="-1" aria-labelledby="crmOperationalTargetTitle"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
 <form id="crmOperationalTargetForm" method="POST" action="{{ route('report.crm-insights.target') }}" data-ajax="off" novalidate>
 @csrf
 <input type="hidden" name="project" value="{{ $project->id }}">
 <div class="modal-header"><h5 id="crmOperationalTargetTitle" class="modal-title">Set Employee Target</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
 <div class="modal-body">
  <p class="small text-muted">Choose an exact day, week, month or custom date period. Saving replaces this employee's target for the same metric and period only.</p>
  <div class="form-group"><label for="crm-target-employee">Employee *</label><select id="crm-target-employee" name="employee" class="form-control" required><option value="">Select employee</option>
   @foreach($employeeOptions as $id=>$label)<option value="{{ $id }}" @selected($id===$employee)>{{ $label }}</option>@endforeach
  </select></div>
  <div class="form-group"><label for="crm-target-metric">Metric *</label><select id="crm-target-metric" name="metric" class="form-control" required>
   @foreach($metrics as $key=>$label)@if($bookingAllowed || !in_array($key,['bookings','sale_value']))<option value="{{ $key }}">{{ $label }}</option>@endif @endforeach
  </select></div>
  <div class="row"><div class="form-group col"><label for="crm-target-from">From *</label><input id="crm-target-from" type="date" name="from" class="form-control" value="{{ $from }}" required></div>
   <div class="form-group col"><label for="crm-target-to">To *</label><input id="crm-target-to" type="date" name="to" class="form-control" value="{{ $to }}" required></div></div>
  <div class="form-group"><label for="crm-target-value">Target *</label><input id="crm-target-value" type="number" name="target" class="form-control" min="1" max="999999999999" step="1" required></div>
 </div>
 <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
 </form></div></div></div>
@endif
@endsection
@if($report==='dealer' && $canReferral)
<div class="modal fade" id="crmOperationalReferral" tabindex="-1" aria-labelledby="crmOperationalReferralTitle"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
 <form id="crmOperationalReferralForm" method="POST" action="{{ route('report.crm-insights.referral') }}" data-ajax="off" novalidate>
 @csrf
 <input type="hidden" name="project" value="{{ $project->id }}">
 <div class="modal-header"><h5 id="crmOperationalReferralTitle" class="modal-title">Record Dealer Referral</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
 <div class="modal-body">
  <p class="text-muted small">Use a verified customer's Lead ID from CRM. This records referral attribution only; existing booking broker, finance records and lead access are not changed.</p>
  <div class="form-group"><label for="crm-referral-lead">Customer Lead ID *</label><input type="number" min="1" step="1" name="lead" id="crm-referral-lead" class="form-control" required></div>
  <div class="form-group"><label for="crm-referral-dealer">Referring dealer *</label><select id="crm-referral-dealer" name="dealer" class="form-control" required><option value="">Select dealer</option><option value="0">Clear previous referral (record reason)</option>
   @foreach($dealerOptions as $id=>$label)<option value="{{ $id }}">{{ $label }}</option>@endforeach
  </select></div>
  <div class="form-group"><label for="crm-referral-reason">Evidence / reason *</label><textarea id="crm-referral-reason" name="reason" class="form-control" maxlength="500" minlength="3" required></textarea></div>
 </div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
 </form></div></div></div>
@endif
@section('js')
<script src="{{ asset('js/modern-account-directory.js') }}?v=crm-operational-report-1"></script>
<script src="{{ asset('js/crm-operational-reports.js') }}?v=2"></script>
@endsection
