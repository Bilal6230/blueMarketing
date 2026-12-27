@extends('admin.layouts.master')
@section('title',$title)
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<style>
.bm-task-reports .bm-account-table th{position:sticky;top:0;z-index:2}
.bm-task-reports .bm-account-table td{white-space:nowrap}
.bm-task-reports .task-reports-filter{display:flex;gap:.5rem;align-items:end;flex-wrap:wrap;padding:.5rem .75rem}
.bm-task-reports .task-reports-filter label{font-size:.75rem;margin-bottom:0;display:block}
.bm-task-reports .task-reports-filter .form-control{min-width:126px;max-width:210px}
.bm-task-reports .task-report-nav{flex-wrap:wrap;gap:.3rem;padding:.5rem .75rem}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts bm-task-reports" data-account-kind="task-report" data-report-title="{{ $title }} - Project {{ $project->id }} - {{ $input['from'] }} to {{ $input['to'] }}">
<div class="content-header"><div class="container-fluid"><h1 class="m-0">{{ $title }}</h1><small>{{ $project->project }} · Report as of {{ $now->format('Y-m-d H:i:s') }}</small></div></div>
<section class="content"><div class="container-fluid"><div class="row"><div class="col-12"><div class="card bm-account-card">
<nav class="d-flex task-report-nav" aria-label="Task reports">
@foreach($reports as $key=>$label)
<a class="btn btn-sm {{ $key===$report?'btn-primary':'btn-outline-primary' }}" href="{{ route('report.employee-tasks.index',['report'=>$key]+$input) }}" @if($key===$report) aria-current="page" @endif>{{ $label }}</a>
@endforeach
</nav>
<form method="get" class="task-reports-filter" action="{{ route('report.employee-tasks.index',['report'=>$report]) }}">
<div><label for="reportFrom">From date</label><input type="date" name="from" id="reportFrom" value="{{ $input['from'] }}" required class="form-control form-control-sm"></div>
<div><label for="reportTo">To date</label><input type="date" name="to" id="reportTo" value="{{ $input['to'] }}" required class="form-control form-control-sm"></div>
<div><label for="reportEmployee">Employee</label><select id="reportEmployee" name="employee" class="form-control form-control-sm"><option value="">All visible employees</option>@foreach($options as $employee)<option value="{{ $employee->id }}" @selected((int)($input['employee']??0)===$employee->id)>{{ $employee->name }} ({{ $employee->employee_code }})</option>@endforeach</select></div>
<div><label for="reportMonitor">Monitor</label><select id="reportMonitor" name="monitor" class="form-control form-control-sm"><option value="">All visible teams</option>@foreach($teams as $id=>$team)<option value="{{ $id }}" @selected((int)($input['monitor']??0)===$id)>{{ $team['name'] }}</option>@endforeach</select></div>
<div><label for="reportPriority">Priority</label><select id="reportPriority" name="priority" class="form-control form-control-sm"><option value="">All</option>@foreach(['low','medium','high','urgent'] as $value)<option value="{{ $value }}" @selected(($input['priority']??'')===$value)>{{ ucfirst($value) }}</option>@endforeach</select></div>
<div><label for="reportStatus">Status</label><select id="reportStatus" name="status" class="form-control form-control-sm"><option value="">All</option>@foreach(['new','pending','in_progress','completed','rework','cancelled','overdue'] as $value)<option value="{{ $value }}" @selected(($input['status']??'')===$value)>{{ ucfirst(str_replace('_',' ',$value)) }}</option>@endforeach</select></div>
@if($report==='timesheet')
<div><label for="reportPeriod">Period</label><select id="reportPeriod" name="period" class="form-control form-control-sm">@foreach(['day'=>'Daily','week'=>'Weekly','month'=>'Monthly'] as $value=>$text)<option value="{{ $value }}" @selected(($input['period']??'day')===$value)>{{ $text }}</option>@endforeach</select></div>
<div><label for="reportGroup">Group by</label><select id="reportGroup" name="group_by" class="form-control form-control-sm"><option value="task" @selected(($input['group_by']??'task')==='task')>Task</option><option value="employee" @selected(($input['group_by']??'task')==='employee')>Employee</option></select></div>
@endif
<button class="btn btn-primary btn-sm" type="submit">Show</button>
<a class="btn btn-outline-secondary btn-sm" href="{{ route('report.employee-tasks.index',['report'=>$report]) }}">Reset report</a>
</form>
<div class="px-3 py-1 small text-muted">{{ $notes }}</div>
<div class="bm-modern-export-toolbar bm-export-placeholder">@foreach(['Copy','CSV','Excel','PDF','Print','Column Visibility'] as $label)<button type="button" class="bm-modern-export-btn" disabled>{{ $label }}</button>@endforeach</div>
<div class="card-body table-responsive bm-account-table-wrap">
<table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
<thead><tr>@foreach($heads as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
<tbody>@for($i=0;$i<5;$i++)<tr class="bm-cell-skeleton-row" aria-hidden="true">@for($j=0;$j<count($heads);$j++)<td><span class="bm-cell-skeleton"></span></td>@endfor</tr>@endfor
@foreach($rows as $row)<tr>@foreach($row as $cell)<td>{{ $cell }}</td>@endforeach</tr>@endforeach
</tbody></table></div>
<div class="bm-account-footer bm-account-footer-placeholder"><small>Loading records...</small></div>
</div></div></div></div></section></div>
@endsection
@section('js')
<script src="{{ asset('js/modern-account-directory.js') }}?v=task-reports-1"></script>
@endsection
