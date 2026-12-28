@extends('admin.layouts.master')

@section('content')
<style>
.payroll-slip{border:1px solid #cbd5e1;border-radius:8px;margin-bottom:18px;background:#fff;overflow:hidden}.payroll-slip__head{background:#13243a;color:#fff;padding:12px 16px;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}.payroll-slip__body{padding:16px}.payroll-slip__totals{font-size:1.1rem;font-weight:700;background:#eef4fa}.payroll-slip table{margin-bottom:0}@media print{.main-sidebar,.main-header,.main-footer,.payroll-actions,.payroll-filter,.content-header{display:none!important}.content-wrapper{margin:0!important;padding:0!important;min-height:0!important}.payroll-slip{break-inside:avoid;page-break-inside:avoid;box-shadow:none!important}.payroll-slip:not(:last-child){page-break-after:always}}
@media screen and (min-width:768px){.bm-employee-workspace{height:calc(100dvh - 100px);min-height:0!important;display:flex;flex-direction:column;overflow:hidden}.bm-employee-workspace>.content{flex:1;min-height:0;overflow:hidden}.bm-employee-workspace [data-ajax-panel="payroll-run-panel"]{height:100%;display:flex;flex-direction:column;min-height:0;overflow:auto}.bm-employee-workspace .content-header{padding:8px 12px}.bm-employee-workspace .content-header h1{font-size:18px;font-weight:700}.bm-employee-workspace .card{margin-bottom:8px;border-radius:8px}.bm-employee-workspace .card-body{padding:8px 12px}.bm-employee-workspace .form-group{margin-bottom:4px}.bm-employee-workspace .small-box{margin-bottom:6px;min-height:0!important}.bm-employee-workspace .small-box .inner{padding:8px 12px}.bm-employee-workspace .small-box h4{font-size:18px;margin:0}.bm-employee-workspace .small-box p{margin:0;font-size:12px}.bm-employee-workspace .alert{padding:6px 10px;margin-bottom:8px;font-size:12px}.bm-employee-workspace .bm-employee-list{flex:1 0 180px;min-height:0;display:flex;flex-direction:column;overflow:hidden}.bm-employee-workspace .bm-employee-list>.card-body{flex:1;min-height:0;max-height:none;overflow:auto;padding:0}.bm-employee-workspace .bm-table thead th{position:sticky;top:0;z-index:2;background:#e8f0fa}.bm-employee-workspace .bm-table{margin-bottom:0}.bm-employee-workspace .bm-table td,.bm-employee-workspace .bm-table th{font-size:13px;border:1.5px solid var(--fvd-table-border,#c4d2e0)}.bm-employee-workspace .bm-table tbody tr:nth-child(even){background:#f4f7fa}.bm-employee-workspace .bm-employee-footer{padding:6px 10px;border-top:1px solid #d9e4ef}.bm-employee-workspace .bm-employee-footer nav{margin:0}.bm-employee-workspace .payroll-slip__body{padding:10px}.bm-employee-workspace .payroll-slip{margin-bottom:10px;flex-shrink:0}}
</style>
<div class="content-wrapper bm-employee-workspace"><section class="content-header"><div class="container-fluid d-flex justify-content-between align-items-center flex-wrap"><div><h1 data-payroll-run-title>Salary Sheet #{{ $run->run_number }}</h1><div class="text-muted" data-payroll-run-status>Project {{ $projectId }} · {{ $run->payroll_month }} · {{ ucfirst(str_replace('_', ' ', $run->status)) }}</div></div><div class="payroll-actions"><a class="btn btn-outline-primary" href="{{ route('employee-payroll.preview', ['month' => $run->payroll_month]) }}">Back to payroll</a> <button class="btn btn-secondary" onclick="window.print()">Print slips</button></div></div></section>
<section class="content"><div class="container-fluid" data-ajax-panel="payroll-run-panel">
    <div data-payroll-sheet-version data-number="{{ $run->run_number }}" data-status="{{ ucfirst(str_replace('_',' ',$run->status)) }}" class="card payroll-actions"><div class="card-body">
        <strong>Salary Sheet #{{ $run->run_number }} · {{ $run->payroll_month }}</strong>
        <div>Gross {{ number_format((float)$run->gross_total,2) }} · Proposed net {{ number_format((float)$run->net_total,2) }}</div>
        @if($journalId)<div class="text-success">Approved salary JV #{{ $journalId }}. No payment created automatically.</div>@elseif($run->status==='approved')<div class="text-muted">Historical approved sheet; no automatic JV link.</div>@endif
        @if($canApproveSheet)
            <form class="mt-2" method="POST" action="{{ route('employee-payroll.approve',$run->id) }}" novalidate data-shared-confirm="Approve and lock this salary sheet and post the balanced Salary JV? No payment will be made.">@csrf<input type="hidden" name="expected_snapshot" value="{{ $run->snapshot_hash }}"><button class="btn btn-success">Approve &amp; post salary JV</button></form>
        @elseif($run->status==='pending_approval')<div class="text-muted">Approval requires a current ready sheet and an independent payroll / JV approver.</div>@endif
        @if($canRework)
            <details class="mt-2"><summary>Rebuild from latest attendance and employment terms</summary><p class="small text-muted">A new version will replace this candidate; previous deduction edits are retained in history but not carried forward. Review again before approval.</p>
            <form method="POST" action="{{ route('employee-payroll.snapshot') }}" novalidate data-shared-confirm="Rebuild this sheet from current source data? Review deductions again.">@csrf
                <input type="hidden" name="month" value="{{ $run->payroll_month }}"><input type="hidden" name="replace_run_id" value="{{ $run->id }}"><input type="hidden" name="expected_snapshot" value="{{ $run->snapshot_hash }}">
                <label>Reason</label><input class="form-control" name="reason" maxlength="500" required><button class="btn btn-outline-primary mt-2">Rebuild salary sheet</button></form></details>
        @endif
    </div></div>
    @if(session('success'))<div class="alert alert-success payroll-actions">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger payroll-actions">{{ $errors->first() }}</div>@endif
    <div class="card payroll-filter"><div class="card-body"><form method="GET" class="form-row align-items-end">
        <div class="form-group col-md-4"><label>Employee</label><select class="form-control" name="employee"><option value="">All employees</option>@foreach($employees as $employee)<option value="{{ $employee['id'] }}" @selected((string)($filters['employee'] ?? '') === (string)$employee['id'])>{{ $employee['name'] }}</option>@endforeach</select></div>
        <div class="form-group col-md-3"><label>Department</label><select class="form-control" name="department"><option value="">All departments</option>@foreach($departments as $department)<option value="{{ $department }}" @selected(($filters['department'] ?? '') === $department)>{{ $department }}</option>@endforeach</select></div>
        <div class="form-group col-md-3"><label>Designation</label><select class="form-control" name="designation"><option value="">All designations</option>@foreach($designations as $designation)<option value="{{ $designation }}" @selected(($filters['designation'] ?? '') === $designation)>{{ $designation }}</option>@endforeach</select></div>
        <div class="form-group col-md-2"><button class="btn btn-primary btn-block">Filter slips</button></div>
    </form></div></div>
    <div data-payroll-live-slips>
    @forelse($items as $item) @php($s = $item->data)
        <article class="payroll-slip"><header class="payroll-slip__head"><div><strong>{{ $s['employee'] }}</strong> · {{ $s['code'] }}<br><small>{{ $s['department'] }} / {{ $s['designation'] }}</small></div><div>{{ $run->payroll_month }} · Run #{{ $run->run_number }}</div></header><div class="payroll-slip__body">
            <div class="table-responsive"><table class="table bm-table table-bordered table-sm"><tbody>
                <tr><th>Basic salary</th><td class="text-right">{{ number_format($s['basic'] / 100, 2) }}</td><th>Allowances</th><td class="text-right">{{ number_format($s['allowances'] / 100, 2) }}</td></tr>
                <tr><th>Other additions</th><td class="text-right">{{ number_format($s['other_additions'] / 100, 2) }}</td><th>Overtime</th><td class="text-right">{{ number_format($s['overtime_addition'] / 100, 2) }}</td></tr>
                <tr><th>Attendance deductions</th><td class="text-right">{{ number_format($s['attendance_deductions'] / 100, 2) }}</td><th>Late fines</th><td class="text-right">{{ number_format($s['late_fine'] / 100, 2) }}</td></tr>
                <tr><th>Early departure</th><td class="text-right">{{ number_format($s['early_departure_deduction'] / 100, 2) }}</td><th>Other deductions</th><td class="text-right">{{ number_format($s['other_deductions'] / 100, 2) }}</td></tr>
                <tr><th>Task fine</th><td class="text-right">{{ number_format(($s['task_fine']??0)/100,2) }}</td><th>Evidence</th><td class="text-right">{{ count($s['source_task_fines']??[]) }} missed deadline(s)</td></tr>
                <tr><th>Gross</th><td class="text-right">{{ number_format($s['gross'] / 100, 2) }}</td><th>Net salary</th><td class="text-right payroll-slip__totals">{{ number_format($s['net'] / 100, 2) }}</td></tr>
            </tbody></table></div><small class="text-muted">Attendance: @foreach($s['counts'] as $status => $count){{ ucfirst(str_replace('_',' ',$status)) }} {{ $count }}@if(!$loop->last) · @endif @endforeach</small>
            @if(!empty($s['source_task_fines']))<details class="mt-2"><summary>Task fine evidence</summary>@foreach($s['source_task_fines'] as $fine)<div class="small">Task #{{ $fine['task_id'] }} · Due {{ $fine['due_date'] }} · Proposed fine {{ number_format($fine['amount_cents']/100,2) }}</div>@endforeach</details>@endif
            @foreach(($s['flags']??[]) as $flag)<div class="text-warning small">{{ $flag }}</div>@endforeach
            @if(isset($s['deduction_review']))<details class="mt-2"><summary>Reviewed by {{ $reviewActors[$s['deduction_review']['actor_id']]??'Employee unavailable' }}</summary><div class="small text-muted">Reason: {{ $s['deduction_review']['reason'] }}</div>
                @foreach(\App\Services\Attendance\PayrollSheet::DEDUCTIONS as $key=>$label)@if(($s['deduction_review']['before'][$key]??0)!==($s['deduction_review']['after'][$key]??0))
                    <div class="small">{{ $label }}: {{ number_format(($s['deduction_review']['before'][$key]??0)/100,2) }} → {{ number_format(($s['deduction_review']['after'][$key]??0)/100,2) }}</div>@endif @endforeach</details>@endif
            @if($canRework && isset($s['base_calculation_hash']))
            <details class="payroll-actions mt-2"><summary class="text-primary font-weight-bold">Rework deductions</summary>
                <form method="POST" action="{{ route('employee-payroll.rework',$run->id) }}" novalidate data-shared-confirm="Save revised deductions as a new salary sheet version?">@csrf
                    <input type="hidden" name="employee_profile_id" value="{{ $item->employee_profile_id }}"><input type="hidden" name="expected_snapshot" value="{{ $run->snapshot_hash }}">
                    <div class="form-row mt-2">@foreach(\App\Services\Attendance\PayrollSheet::DEDUCTIONS as $key=>$label)
                    <div class="form-group col-md-3"><label>{{ $label }}</label><input class="form-control" type="number" name="{{ $key }}" min="0" step=".01" required value="{{ number_format(($s[$key]??0)/100,2,'.','') }}"></div>@endforeach
                    <div class="form-group col-md-9"><label>Reason for deduction revision</label><input class="form-control" name="reason" required maxlength="500"></div><div class="form-group col-md-3 align-self-end"><button class="btn btn-primary btn-block">Save reviewed deductions</button></div></div>
                </form>
            </details>@endif
            @php($links = $paymentLinks->get($item->id, collect()))
            @php($paidCents = $links->sum(fn ($link) => (int) round((float) $link->amount * 100)))
            <div class="mt-3 payroll-actions"><strong>Paid: {{ number_format($paidCents / 100, 2) }}</strong> · Remaining: {{ number_format(max(0, (int) $s['net'] - $paidCents) / 100, 2) }}
                @foreach($links as $link)<div class="small text-muted">CP source #{{ $link->customer_ledger_id }} · {{ number_format((float) $link->amount, 2) }} · {{ $link->created_at }}</div>@endforeach
                @if($canLinkPayment && $paidCents < (int) $s['net'])
                    <form class="form-row align-items-end mt-2" method="POST" action="{{ route('employee-payroll.payment.link', ['runId' => $run->id]) }}" novalidate data-shared-confirm="Link this posted CP payment to the payroll slip?">@csrf
                        <input type="hidden" name="payroll_run_item_id" value="{{ $item->id }}">
                        <div class="form-group col-md-4"><label for="cp-{{ $item->id }}">Posted CP source ID</label><input id="cp-{{ $item->id }}" class="form-control" type="number" min="1" name="customer_ledger_id" required></div>
                        <div class="form-group col-md-4"><label for="amount-{{ $item->id }}">Amount</label><input id="amount-{{ $item->id }}" class="form-control" type="number" min="0.01" step="0.01" max="{{ number_format(((int) $s['net'] - $paidCents) / 100, 2, '.', '') }}" name="amount" required></div>
                        <div class="form-group col-md-4"><button class="btn btn-primary">Link CP payment</button></div>
                    </form>
                @endif
            </div>
        </div></article>
    @empty<div class="alert alert-info">No payroll slips match these filters.</div>@endforelse
    </div>
</div></section></div>
@endsection
@push('script')
<script>
$(function(){
    $(document).on('ajax:panel-updated.payroll',function(){
        var $v=$('[data-payroll-sheet-version]');
        if($v.length){$('[data-payroll-run-title]').text('Salary Sheet #'+$v.attr('data-number'));$('[data-payroll-run-status]').text($v.attr('data-status'));}
    });
    function ready(){return !$('.modal:visible,.swal2-container:visible').length
        && !$('[data-payroll-live-slips] :input:focus').length
        && !$('[data-payroll-live-slips] :input').toArray().some(el=>el.value!==el.defaultValue && (el.tagName==='INPUT'||el.tagName==='TEXTAREA'))
        && !$('[data-payroll-live-slips] button:disabled').length;}
    if($.blueModuleSync)$.blueModuleSync.register('payroll-slip-detail',function(){
        return $.ajax({url:location.href,dataType:'html',cache:false}).done(function(html){
            if(!ready())return;
            var doc=new DOMParser().parseFromString(html,'text/html'),fresh=doc.querySelector('[data-payroll-live-slips]'),status=doc.querySelector('[data-payroll-run-status]'),version=doc.querySelector('[data-payroll-sheet-version]');
            if(!fresh||!status||!version)return;
            var $panel=$('[data-ajax-panel="payroll-run-panel"]'),top=$panel.scrollTop();
            $('[data-payroll-live-slips]').replaceWith(fresh);$('[data-payroll-run-status]').text(status.textContent);$('[data-payroll-sheet-version]').replaceWith(version);
            $panel.scrollTop(top);
        });
    },ready);
});
</script>
@endpush
