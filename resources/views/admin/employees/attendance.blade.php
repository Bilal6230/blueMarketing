@extends('admin.layouts.master')

@section('content')
<style>
[data-ajax-panel="attendance-review-panel"] .card{border:1px solid #e3eaf4;border-radius:15px;box-shadow:0 8px 24px rgba(26,48,83,.06);overflow:hidden}[data-ajax-panel="attendance-review-panel"] .card-header{background:linear-gradient(110deg,#f5f9ff,#fff)}[data-ajax-panel="attendance-review-panel"] .form-control{border-radius:8px;min-height:34px;height:34px;font-size:.88rem}[data-ajax-panel="attendance-review-panel"] .table{font-size:.82rem}[data-ajax-panel="attendance-review-panel"] .table thead{background:#eff5fc;color:#304a6c}[data-ajax-panel="attendance-review-panel"] .btn{border-radius:8px;font-weight:600}[data-ajax-panel="attendance-review-panel"] .attendance-snapshot-list{max-height:58vh;overflow:auto}[data-ajax-panel="attendance-review-panel"] .attendance-widget{padding:.65rem!important;min-height:84px!important}[data-ajax-panel="attendance-review-panel"] .attendance-widget h4{font-size:1.25rem;margin-bottom:.2rem}[data-ajax-panel="attendance-review-panel"] .attendance-widget p{font-size:.78rem;margin:0}
@media screen and (min-width:768px){.bm-employee-workspace{height:calc(100dvh - 100px);min-height:0!important;display:flex;flex-direction:column;overflow:hidden}.bm-employee-workspace>.content{flex:1;min-height:0;overflow:hidden}.bm-employee-workspace [data-ajax-panel="attendance-review-panel"]{height:100%;display:flex;flex-direction:column;min-height:0;overflow:auto}.bm-employee-workspace .content-header{padding:8px 12px}.bm-employee-workspace .content-header h1{font-size:18px;font-weight:700}.bm-employee-workspace .card{margin-bottom:8px;border-radius:8px}.bm-employee-workspace .card-body{padding:8px 12px}.bm-employee-workspace .form-group{margin-bottom:4px}.bm-employee-workspace .small-box{margin-bottom:6px;min-height:0!important}.bm-employee-workspace .small-box .inner{padding:8px 12px}.bm-employee-workspace .small-box h4{font-size:18px;margin:0}.bm-employee-workspace .small-box p{margin:0;font-size:12px}.bm-employee-workspace .alert{padding:6px 10px;margin-bottom:8px;font-size:12px}.bm-employee-workspace .bm-employee-list{flex:1 0 180px;min-height:0;display:flex;flex-direction:column;overflow:hidden}.bm-employee-workspace .bm-employee-list>.card-body{flex:1;min-height:0;max-height:none;overflow:auto;padding:0}.bm-employee-workspace .bm-table thead th{position:sticky;top:0;z-index:2;background:#e8f0fa}.bm-employee-workspace .bm-table{margin-bottom:0}.bm-employee-workspace .bm-table td,.bm-employee-workspace .bm-table th{font-size:13px;border:1.5px solid var(--fvd-table-border,#c4d2e0)}.bm-employee-workspace .bm-table tbody tr:nth-child(even){background:#f4f7fa}.bm-employee-workspace .bm-employee-footer{padding:6px 10px;border-top:1px solid #d9e4ef}.bm-employee-workspace .bm-employee-footer nav{margin:0}.bm-employee-workspace .payroll-slip__body{padding:10px}.bm-employee-workspace .payroll-slip{margin-bottom:10px;flex-shrink:0}}
</style>
<div class="content-wrapper bm-employee-workspace">
    <section class="content-header"><div class="container-fluid d-flex justify-content-between align-items-center">
        <div><h1>Employee Attendance Review</h1><div class="text-muted">Project {{ $projectId }} · {{ $month }}</div></div>
        <div>@can('read payroll')<a class="btn btn-outline-success mr-2" href="{{ route('employee-payroll.preview', ['month' => $month]) }}">Payroll Preview</a>@endcan @can('read employee')<a class="btn btn-outline-primary" href="{{ route('staff.index') }}">Staff &amp; Employees</a>@endcan</div>
    </div></section>
    <section class="content"><div class="container-fluid" data-ajax-panel="attendance-review-panel">
        @if (session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
        @if (session('warning'))<div class="alert alert-warning d-flex flex-wrap justify-content-between align-items-center"><span>{{ session('warning') }}</span>@can('read employee')<a class="btn btn-sm btn-outline-dark ml-2" href="{{ route('staff.index') }}">Open Staff &amp; Employees</a>@endcan</div>@endif
        @if ($errors->any())<div class="alert alert-danger"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <div class="card"><div class="card-body d-flex flex-wrap justify-content-between align-items-end">
            <form method="GET" action="{{ route('employee-attendance.index') }}" class="form-inline mb-2">
                <label for="month" class="mr-2">Month</label><input id="month" class="form-control mr-2" type="month" name="month" value="{{ $month }}">
                <button class="btn btn-outline-primary">View</button>
            </form>
            @if ($canSnapshot && $hasProfiles)
                <form method="POST" action="{{ route('employee-attendance.prepare') }}" novalidate data-shared-confirm="Prepare attendance month?" class="mb-2">@csrf
                    <input type="hidden" name="month" value="{{ $month }}">
                    <button class="btn btn-primary btn-sm">Prepare month</button>
                </form>
            @elseif ($canSnapshot)
                @can('read employee')<a class="btn btn-outline-primary mb-2" href="{{ route('staff.index') }}">Set up staff first</a>@endcan
            @endif
            @if ($canSnapshot && $canReview && $hasProfiles)
                <form method="POST" action="{{ route('employee-attendance.refresh-unreviewed') }}" novalidate data-shared-confirm="Refresh only unreviewed attendance from punches?" class="mb-2">
                    @csrf
                    <input type="hidden" name="month" value="{{ $month }}">
                    <button class="btn btn-outline-success btn-sm" type="submit">
                        Refresh Unreviewed from Punches
                    </button>
                </form>
            @endif
        </div></div>
        <div class="row">
            @foreach (['unreviewed' => 'Needs review', 'present' => 'Present', 'absent' => 'Absent', 'leave' => 'Leave', 'half_day' => 'Half day', 'short_leave' => 'Short leave', 'holiday' => 'Holiday', 'weekly_off' => 'Weekly off'] as $key => $label)
                <div class="col-6 col-md-3 col-xl mb-2"><div class="small-box bg-light mb-0 attendance-widget"><div class="inner"><h4>{{ (int) ($counts[$key] ?? 0) }}</h4><p>{{ $label }}</p></div></div></div>
            @endforeach
        </div>
        @if ($unreviewed > 0)<div class="small text-warning mb-2"><i class="fas fa-exclamation-triangle"></i> {{ $unreviewed }} day(s) need review before payroll.</div>@endif
        <div class="card bm-card bm-employee-list"><div class="card-header"><strong>Attendance snapshots</strong></div><div class="card-body table-responsive attendance-snapshot-list">
            <table class="table bm-table table-bordered table-striped"><thead><tr><th>Date</th><th>Employee</th><th>Department / Designation</th><th>Punch in</th><th>Punch out</th><th>Source events</th><th>Status</th><th>Review</th></tr></thead><tbody>
            @forelse ($records as $record)
                <tr>
                    <td>{{ $record->work_date->format('Y-m-d') }}</td>
                    <td>{{ $record->employee?->displayName() ?? $record->user?->name ?? 'Employee unavailable' }}<br><small>{{ $record->employee?->employee_code }}</small></td>
                    <td>{{ $record->employee?->department?->name ?? '—' }} / {{ $record->employee?->designation?->name ?? '—' }}</td>
                    <td>{{ $record->punch_in?->format('H:i:s') ?? '—' }}</td><td>{{ $record->punch_out?->format('H:i:s') ?? '—' }}</td>
                    <td>{{ count($record->source_punch_ids ?? []) }} punch(es)</td>
                    <td><span class="badge badge-{{ $record->status === 'unreviewed' ? 'warning' : 'success' }}">{{ str_replace('_', ' ', ucfirst($record->status)) }}</span>
                        @if ($record->review_reason)<br><small>{{ $record->review_reason }}</small>@endif
                    </td>
                    <td>
                        @if ($canReview)
                            <form method="POST" action="{{ route('employee-attendance.review', $record->id) }}" novalidate data-shared-confirm="Save attendance review?" class="d-flex" style="min-width:280px">@csrf @method('PATCH')
                                <select class="form-control form-control-sm mr-1" name="status" required>
                                    <option value="">Select status</option>
                                    @foreach (['present', 'absent', 'leave', 'half_day', 'short_leave', 'holiday', 'weekly_off'] as $status)
                                        <option value="{{ $status }}" @selected($record->status === $status)>{{ str_replace('_', ' ', ucfirst($status)) }}</option>
                                    @endforeach
                                </select>
                                <input class="form-control form-control-sm mr-1" name="reason" maxlength="500" placeholder="Review reason" required>
                                <button class="btn btn-sm btn-outline-primary">Save</button>
                            </form>
                        @else — @endif
                    </td>
                </tr>
            @empty <tr><td colspan="8" class="text-center text-muted">No snapshots for this month. Prepare attendance to capture existing punch events.</td></tr> @endforelse
            </tbody></table>
        </div><div class="bm-employee-footer">{{ $records->links() }}</div></div>
    </div></section>
</div>
@endsection
