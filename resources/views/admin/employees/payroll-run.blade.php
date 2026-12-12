@extends('admin.layouts.master')

@section('content')
<style>
.payroll-slip{border:1px solid #cbd5e1;border-radius:8px;margin-bottom:18px;background:#fff;overflow:hidden}.payroll-slip__head{background:#13243a;color:#fff;padding:12px 16px;display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap}.payroll-slip__body{padding:16px}.payroll-slip__totals{font-size:1.1rem;font-weight:700;background:#eef4fa}.payroll-slip table{margin-bottom:0}@media print{.main-sidebar,.main-header,.main-footer,.payroll-actions,.payroll-filter,.content-header{display:none!important}.content-wrapper{margin:0!important;padding:0!important;min-height:0!important}.payroll-slip{break-inside:avoid;page-break-inside:avoid;box-shadow:none!important}.payroll-slip:not(:last-child){page-break-after:always}}
@media screen and (min-width:768px){.bm-employee-workspace{height:calc(100dvh - 100px);min-height:0!important;display:flex;flex-direction:column;overflow:hidden}.bm-employee-workspace>.content{flex:1;min-height:0;overflow:hidden}.bm-employee-workspace [data-ajax-panel="payroll-run-panel"]{height:100%;display:flex;flex-direction:column;min-height:0;overflow:auto}.bm-employee-workspace .content-header{padding:8px 12px}.bm-employee-workspace .content-header h1{font-size:18px;font-weight:700}.bm-employee-workspace .card{margin-bottom:8px;border-radius:8px}.bm-employee-workspace .card-body{padding:8px 12px}.bm-employee-workspace .form-group{margin-bottom:4px}.bm-employee-workspace .small-box{margin-bottom:6px;min-height:0!important}.bm-employee-workspace .small-box .inner{padding:8px 12px}.bm-employee-workspace .small-box h4{font-size:18px;margin:0}.bm-employee-workspace .small-box p{margin:0;font-size:12px}.bm-employee-workspace .alert{padding:6px 10px;margin-bottom:8px;font-size:12px}.bm-employee-workspace .bm-employee-list{flex:1 0 180px;min-height:0;display:flex;flex-direction:column;overflow:hidden}.bm-employee-workspace .bm-employee-list>.card-body{flex:1;min-height:0;max-height:none;overflow:auto;padding:0}.bm-employee-workspace .bm-table thead th{position:sticky;top:0;z-index:2;background:#e8f0fa}.bm-employee-workspace .bm-table{margin-bottom:0}.bm-employee-workspace .bm-table td,.bm-employee-workspace .bm-table th{font-size:13px;border:1.5px solid var(--fvd-table-border,#c4d2e0)}.bm-employee-workspace .bm-table tbody tr:nth-child(even){background:#f4f7fa}.bm-employee-workspace .bm-employee-footer{padding:6px 10px;border-top:1px solid #d9e4ef}.bm-employee-workspace .bm-employee-footer nav{margin:0}.bm-employee-workspace .payroll-slip__body{padding:10px}.bm-employee-workspace .payroll-slip{margin-bottom:10px;flex-shrink:0}}
</style>
<div class="content-wrapper bm-employee-workspace"><section class="content-header"><div class="container-fluid d-flex justify-content-between align-items-center flex-wrap"><div><h1>Payroll Run #{{ $run->run_number }}</h1><div class="text-muted" data-payroll-run-status>Project {{ $projectId }} · {{ $run->payroll_month }} · {{ ucfirst(str_replace('_', ' ', $run->status)) }}</div></div><div class="payroll-actions"><a class="btn btn-outline-primary" href="{{ route('employee-payroll.preview', ['month' => $run->payroll_month]) }}">Back to payroll</a> <button class="btn btn-secondary" onclick="window.print()">Print slips</button></div></div></section>
<section class="content"><div class="container-fluid" data-ajax-panel="payroll-run-panel">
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
                <tr><th>Gross</th><td class="text-right">{{ number_format($s['gross'] / 100, 2) }}</td><th>Net salary</th><td class="text-right payroll-slip__totals">{{ number_format($s['net'] / 100, 2) }}</td></tr>
            </tbody></table></div><small class="text-muted">Attendance: @foreach($s['counts'] as $status => $count){{ ucfirst(str_replace('_',' ',$status)) }} {{ $count }}@if(!$loop->last) · @endif @endforeach</small>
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
    function ready(){return !$('.modal:visible,.swal2-container:visible').length
        && !$('[data-payroll-live-slips] :input:focus').length
        && !$('[data-payroll-live-slips] :input').toArray().some(el=>el.value!==el.defaultValue && (el.tagName==='INPUT'||el.tagName==='TEXTAREA'))
        && !$('[data-payroll-live-slips] button:disabled').length;}
    if($.blueModuleSync)$.blueModuleSync.register('payroll-slip-detail',function(){
        return $.ajax({url:location.href,dataType:'html',cache:false}).done(function(html){
            if(!ready())return;
            var doc=new DOMParser().parseFromString(html,'text/html'),fresh=doc.querySelector('[data-payroll-live-slips]'),status=doc.querySelector('[data-payroll-run-status]');
            if(!fresh||!status)return;
            var $panel=$('[data-ajax-panel="payroll-run-panel"]'),top=$panel.scrollTop();
            $('[data-payroll-live-slips]').replaceWith(fresh);$('[data-payroll-run-status]').text(status.textContent);
            $panel.scrollTop(top);
        });
    },ready);
});
</script>
@endpush
