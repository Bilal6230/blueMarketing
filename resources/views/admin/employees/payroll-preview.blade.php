@extends('admin.layouts.master')

@section('content')
<style>
body:has([data-ajax-panel="payroll-preview-panel"]) .content-wrapper .card,body:has([data-ajax-panel="payroll-preview-panel"]) .small-box{border:1px solid #e3eaf4;border-radius:15px;box-shadow:0 8px 24px rgba(26,48,83,.06);overflow:hidden}body:has([data-ajax-panel="payroll-preview-panel"]) .content-wrapper .card-header{background:linear-gradient(110deg,#f5f9ff,#fff)}body:has([data-ajax-panel="payroll-preview-panel"]) .form-control{border-radius:9px}body:has([data-ajax-panel="payroll-preview-panel"]) .table thead{background:#eff5fc;color:#304a6c}
@media print {
    .main-sidebar, .main-header, .main-footer, .payroll-actions, .payroll-filter, .control-sidebar { display: none !important; }
    .content-wrapper { margin-left: 0 !important; min-height: 0 !important; padding-top: 0 !important; }
    .content-wrapper, .card, .card-body { background: #fff !important; box-shadow: none !important; }
    .card { break-inside: avoid; border: 1px solid #bbb !important; }
    .table { font-size: 9pt; }
    .table td, .table th { padding: 4px !important; }
}
@media screen and (min-width:768px){.bm-employee-workspace{height:calc(100dvh - 100px);min-height:0!important;display:flex;flex-direction:column;overflow:hidden}.bm-employee-workspace>.content{flex:1;min-height:0;overflow:hidden}.bm-employee-workspace [data-ajax-panel="payroll-preview-panel"]{height:100%;display:flex;flex-direction:column;min-height:0;overflow:auto}.bm-employee-workspace .content-header{padding:8px 12px}.bm-employee-workspace .content-header h1{font-size:18px;font-weight:700}.bm-employee-workspace .card{margin-bottom:8px;border-radius:8px}.bm-employee-workspace .card-body{padding:8px 12px}.bm-employee-workspace .form-group{margin-bottom:4px}.bm-employee-workspace .small-box{margin-bottom:6px;min-height:0!important}.bm-employee-workspace .small-box .inner{padding:8px 12px}.bm-employee-workspace .small-box h4{font-size:18px;margin:0}.bm-employee-workspace .small-box p{margin:0;font-size:12px}.bm-employee-workspace .alert{padding:6px 10px;margin-bottom:8px;font-size:12px}.bm-employee-workspace .bm-employee-list{flex:1 0 180px;min-height:0;display:flex;flex-direction:column;overflow:hidden}.bm-employee-workspace .bm-employee-list>.card-body{flex:1;min-height:0;max-height:none;overflow:auto;padding:0}.bm-employee-workspace .bm-table thead th{position:sticky;top:0;z-index:2;background:#e8f0fa}.bm-employee-workspace .bm-table{margin-bottom:0}.bm-employee-workspace .bm-table td,.bm-employee-workspace .bm-table th{font-size:13px;border:1.5px solid var(--fvd-table-border,#c4d2e0)}.bm-employee-workspace .bm-table tbody tr:nth-child(even){background:#f4f7fa}.bm-employee-workspace .bm-employee-footer{padding:6px 10px;border-top:1px solid #d9e4ef}.bm-employee-workspace .bm-employee-footer nav{margin:0}.bm-employee-workspace .payroll-slip__body{padding:10px}.bm-employee-workspace .payroll-slip{margin-bottom:10px;flex-shrink:0}}
</style>
<div class="content-wrapper bm-employee-workspace">
    <section class="content-header"><div class="container-fluid d-flex justify-content-between align-items-center flex-wrap">
        <div><h1>Monthly Payroll Preview</h1><div class="text-muted">Project {{ $projectId }} · {{ $month }} · Review salary sheets here; a Journal Voucher is created only after authorized approval.</div></div>
        <div class="payroll-actions btn-group">
            <a class="btn btn-outline-success" href="{{ route('employee-payroll.preview', array_merge(request()->query(), ['export' => 'csv'])) }}">Export CSV</a>
            <button type="button" class="btn btn-outline-secondary" onclick="window.print()">Print / Save PDF</button>
            <a class="btn btn-outline-primary" href="{{ route('employee-attendance.index', ['month' => $month]) }}">Attendance review</a>
        </div>
    </div></section>
    <section class="content"><div class="container-fluid" data-ajax-panel="payroll-preview-panel">
        @if ($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        <div class="alert alert-info"><strong>Calculation scope:</strong> salary proration follows each effective revision's selected calendar-day or scheduled-workday policy. Late-fine percentage uses the configured daily-basic-salary base; early departure supports fixed-per-day or per-minute deduction; overtime supports fixed-per-day, hourly, or basic-hourly-rate multiplier. Reviewed attendance is required; scheduled weekly offs are accepted from the effective schedule. Missing punch data or required multiplier inputs keeps the employee marked for review.</div>
        <div class="card"><div class="card-body">
            <form method="GET" action="{{ route('employee-payroll.preview') }}" class="form-row align-items-end payroll-filter">
                <div class="form-group col-md-3"><label for="month">Payroll month</label><input class="form-control" id="month" name="month" type="month" value="{{ $month }}" required></div>
                <div class="form-group col-md-5"><label for="employee_id">Employee</label><select class="form-control" id="employee_id" name="employee_id"><option value="">All employees</option>@foreach ($employees as $employee)<option value="{{ $employee['id'] }}" @selected((string) request('employee_id') === (string) $employee['id'])>{{ $employee['name'] }}</option>@endforeach</select></div>
                <div class="form-group col-md-2"><button class="btn btn-primary btn-block">Refresh preview</button></div>
            </form>
        </div></div>
        @if ($canManageProjectPolicy)
        @php
            $latestPolicy = $projectPolicies->last();
            $activePolicy = \App\Services\Attendance\ProjectPayrollPolicy::effective($projectPolicies,now()->toDateString());
            $defaultDate = $latestPolicy && $latestPolicy['effective_from'] >= now()->toDateString()
                ? \Carbon\CarbonImmutable::parse($latestPolicy['effective_from'])->addDay()->toDateString() : now()->toDateString();
        @endphp
        <div class="card payroll-actions"><div class="card-body">
            <div class="d-flex justify-content-between align-items-center flex-wrap"><div><strong>Project payroll policy</strong>
                <div class="text-muted small">@if($activePolicy) Effective {{ $activePolicy['effective_from'] }} · Auto salary sheet: {{ $activePolicy['auto_prepare']?'On':'Off' }} · Task fine: {{ $activePolicy['task']['amount'] }} @else No common policy configured. Existing staff terms apply. @endif
                    @if($latestPolicy && $latestPolicy['effective_from']>now()->toDateString()) · Scheduled change {{ $latestPolicy['effective_from'] }} @endif</div></div>
                <button type="button" class="btn btn-outline-primary btn-sm" data-toggle="collapse" data-target="#projectPayrollPolicyEditor">Configure</button></div>
            <div class="collapse mt-3" id="projectPayrollPolicyEditor">
                <p class="small text-muted">Rules apply from the effective date. Employee-specific late/early rules and positive absence deductions take precedence. Task fines apply once per missed task deadline, in its due month. Missing punches and pending leave still require review. Auto preparation creates a pending sheet, never a payment or approval.</p>
                <form method="POST" action="{{ route('employee-payroll.project-policy.save') }}" novalidate data-shared-confirm="Save new project payroll policy?">@csrf<input type="hidden" name="project_id" value="{{ $projectId }}">
                    <div class="form-row">
                        <div class="form-group col-md-3"><label>Effective from</label><input class="form-control" type="date" name="effective_from" value="{{ $defaultDate }}" min="{{ $defaultDate }}" required></div>
                        @foreach(['late'=>'Late arrival','early'=>'Early departure','task'=>'Missed task deadline'] as $key=>$label)
                            @php($fine=$latestPolicy[$key]??['method'=>'none','amount'=>'0.00'])
                            <div class="form-group col-md-3"><label>{{ $label }}</label><select name="{{ $key }}_method" class="form-control" required><option value="none" @selected($fine['method']==='none')>No fine</option><option value="fixed" @selected($fine['method']==='fixed')>{{ $key==='task'?'Fixed once per task':'Fixed per day' }}</option>@if($key!=='task')<option value="per_minute" @selected($fine['method']==='per_minute')>Per minute</option>@endif</select></div>
                            <div class="form-group col-md-2"><label>{{ $label }} amount</label><input class="form-control" name="{{ $key }}_amount" type="number" min="0" max="99999999.99" step=".01" value="{{ $fine['amount'] }}" required></div>
                        @endforeach
                        <div class="form-group col-md-4"><label>Unapproved absence (reviewed absent day)</label><select name="absence_method" class="form-control" required>@foreach(['employee'=>'Employee terms only','fixed'=>'Fixed per day','daily_salary'=>'Daily basic salary (staff proration)'] as $k=>$label)<option value="{{ $k }}" @selected(($latestPolicy['absence_method']??'employee')===$k)>{{ $label }}</option>@endforeach</select></div>
                        <div class="form-group col-md-3"><label>Fixed absence deduction</label><input class="form-control" name="absence_amount" type="number" min="0" max="99999999.99" step=".01" value="{{ $latestPolicy['absence']['amount']??'0.00' }}"></div>
                        <div class="form-group col-md-4"><label>Automatic monthly salary sheet</label><select class="form-control" name="auto_prepare" required><option value="0" @selected(!($latestPolicy['auto_prepare']??false))>Off</option>@if($canCreateSnapshot)<option value="1" @selected($latestPolicy['auto_prepare']??false)>On (pending approval)</option>@endif</select><small class="text-muted">Uses the active authorized administrator who enabled this setting.</small></div>
                        <div class="form-group col-md-10"><label>Reason</label><input class="form-control" name="reason" required maxlength="500"></div><div class="form-group col-md-2 align-self-end"><button class="btn btn-primary btn-block">Save policy</button></div>
                    </div>
                </form>
                @if($projectPolicies->isNotEmpty())<div class="table-responsive"><table class="table table-sm table-bordered bm-table"><thead><tr><th>Effective</th><th>Late</th><th>Early</th><th>Task</th><th>Absence</th><th>Auto</th><th>Reason</th></tr></thead><tbody>@foreach($projectPolicies->reverse()->take(12) as $p)<tr><td>{{ $p['effective_from'] }}</td><td>{{ str_replace('_',' ',$p['late']['method']) }} {{ $p['late']['amount'] }}</td><td>{{ str_replace('_',' ',$p['early']['method']) }} {{ $p['early']['amount'] }}</td><td>{{ $p['task']['method'] }} {{ $p['task']['amount'] }}</td><td>{{ str_replace('_',' ',$p['absence_method']) }} {{ $p['absence']['amount'] }}</td><td>{{ $p['auto_prepare']?'On':'Off' }}</td><td>{{ $p['reason'] }}</td></tr>@endforeach</tbody></table></div>@endif
            </div>
        </div></div>
        @endif
        <div class="row mb-1">
            @foreach ([['Employees ready', $totals['ready']], ['Need review', $totals['review']], ['Gross preview', number_format($totals['gross'] / 100, 2)], ['Net preview', number_format($totals['net'] / 100, 2)]] as [$label, $value])
                <div class="col-6 col-xl-3"><div class="small-box bg-light"><div class="inner"><h4>{{ $value }}</h4><p>{{ $label }}</p></div></div></div>
            @endforeach
        </div>
        @if ($canCreateSnapshot && !request('employee_id') && $rows->isNotEmpty() && !$runs->contains(fn($run)=>in_array($run->status,['pending_approval','approved'])) && $month<now()->format('Y-m'))
            <div class="card border-primary"><div class="card-body d-flex justify-content-between align-items-center flex-wrap">
                <div><strong>Consolidated salary sheet</strong><div class="text-muted">Prepare a reviewable version. Any outstanding attendance or employment flags prevent approval.</div></div>
                <form method="POST" action="{{ route('employee-payroll.snapshot') }}" novalidate data-shared-confirm="Prepare a salary sheet for review?">@csrf<input type="hidden" name="month" value="{{ $month }}"><button class="btn btn-primary">Prepare salary sheet</button></form>
            </div></div>
        @endif
        <div data-payroll-live-history>
        @if ($runs->isNotEmpty())
            <div class="card"><div class="card-header"><strong>Payroll run history · {{ $month }}</strong></div><div class="card-body table-responsive">
                <table class="table bm-table table-bordered table-sm mb-0"><thead><tr><th>Run</th><th>Status</th><th>Employees</th><th>Gross</th><th>Net</th><th>Created</th><th>Action</th></tr></thead><tbody>
                @foreach ($runs as $run)
                    <tr><td>#{{ $run->run_number }}</td><td><span class="badge badge-{{ $run->status === 'approved' ? 'success' : 'warning' }}">{{ ucfirst(str_replace('_', ' ', $run->status)) }}</span></td><td>{{ $run->employee_count }}</td><td>{{ number_format((float) $run->gross_total, 2) }}</td><td>{{ number_format((float) $run->net_total, 2) }}</td><td>{{ $run->created_at }}</td><td>
                        <a class="btn btn-sm btn-outline-primary mb-1" href="{{ route('employee-payroll.run', $run->id) }}">{{ $run->status==='pending_approval'?'Review salary sheet':'View slips' }}</a>
                        @if ($run->status==='approved')<span class="text-muted">Locked</span>@elseif($run->status==='superseded')<span class="text-muted">Previous version</span>@else<span class="text-muted">Awaiting review / approval</span>@endif
                    </td></tr>
                @endforeach
                </tbody></table>
            </div></div>
        @endif
        </div>
        <div class="card bm-card bm-employee-list"><div class="card-header"><strong>Employee-wise preview</strong></div><div class="card-body table-responsive">
            <table id="employeePayrollPreviewTable" class="table bm-table table-bordered table-striped table-sm"><thead><tr><th>Employee</th><th>Department / Designation</th><th>Attendance</th><th>Basic</th><th>Allowances / additions</th><th>Attendance deductions</th><th>Late fine</th><th>Early departure</th><th>Task fine</th><th>Overtime</th><th>Other deductions</th><th>Gross</th><th>Net preview</th><th>Readiness</th></tr></thead><tbody>
            @forelse ($rows as $row)
                <tr>
                    <td>{{ $row['employee'] }}<br><small>{{ $row['code'] }}</small></td>
                    <td>{{ $row['department'] }} / {{ $row['designation'] }}</td>
                    <td>@foreach ($row['counts'] as $status => $count){{ ucfirst(str_replace('_', ' ', $status)) }}: {{ $count }}<br>@endforeach</td>
                    <td class="text-right">{{ number_format($row['basic'] / 100, 2) }}</td>
                    <td class="text-right">{{ number_format(($row['allowances'] + $row['other_additions']) / 100, 2) }}</td>
                    <td class="text-right">{{ number_format($row['attendance_deductions'] / 100, 2) }}</td>
                    <td class="text-right">{{ number_format($row['late_fine'] / 100, 2) }}</td>
                    <td class="text-right">{{ number_format($row['early_departure_deduction'] / 100, 2) }}</td>
                    <td class="text-right">{{ number_format(($row['task_fine']??0)/100,2) }}</td>
                    <td class="text-right">{{ number_format($row['overtime_addition'] / 100, 2) }}</td>
                    <td class="text-right">{{ number_format($row['other_deductions'] / 100, 2) }}</td>
                    <td class="text-right">{{ number_format($row['gross'] / 100, 2) }}</td>
                    <td class="text-right font-weight-bold">{{ number_format($row['net'] / 100, 2) }}</td>
                    <td>@if ($row['ready'])<span class="badge badge-success">Ready for review</span>@else<span class="badge badge-warning">Review required</span>@endif
                        @foreach ($row['flags'] as $flag)<div><small>{{ $flag }}</small></div>@endforeach
                    </td>
                </tr>
            @empty<tr><td colspan="14" class="text-center text-muted">No employee profiles found in this project.</td></tr>@endforelse
            </tbody></table>
        </div></div>
    </div></section>
</div>
@push('script')
<script>
$(function(){function mountPayrollPreview(){var $table=$('#employeePayrollPreviewTable');if(!$table.length||!$.fn.DataTable||$.fn.DataTable.isDataTable($table)||$table.find('tbody td[colspan]').length)return;$table.DataTable({dom:'t',paging:false,ordering:true,autoWidth:false});$.financeVoucherComponents.attachDataTableHeadingFilters($table,{kinds:['choices','choices','text','text','text','text','text','text','text','text','text','text','text','text']});}mountPayrollPreview();$(document).on('ajaxComplete.bmPayrollPreview',mountPayrollPreview);if($.blueModuleSync)$.blueModuleSync.register('payroll-history',function(){return $.ajax({url:location.href,dataType:'html',cache:false}).done(function(html){if($('.modal:visible,.swal2-container:visible').length||$('[data-payroll-live-history] :focus').length)return;var fresh=new DOMParser().parseFromString(html,'text/html').querySelector('[data-payroll-live-history]');if(fresh)$('[data-payroll-live-history]').replaceWith(fresh);});},function(){return !$('.modal:visible,.swal2-container:visible').length&&!$('[data-payroll-live-history] :focus').length;});});
</script>
@endpush
@endsection
