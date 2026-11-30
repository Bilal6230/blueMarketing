@extends('admin.layouts.master')

@section('content')
<style>
/* Shared finance-style listing: scrolling stays on the attendance card,
   not the entire document or a clipped table. */
.attendance-page{--at-line:#aebfd2;--at-dark:#17395e;--at-blue:#196be8;font-size:14px}
.attendance-page .at-heading{display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:10px;margin-bottom:14px}
.attendance-page .at-heading h3{font-size:23px;font-weight:700;color:var(--at-dark);margin:0 0 4px}
.attendance-page .at-heading .at-subtitle{color:#667b91;font-size:13px}
.attendance-page .at-panel{border:1.5px solid var(--at-line);border-top:3px solid #1a73ea;border-radius:11px;background:#fff;box-shadow:0 4px 15px rgba(30,62,105,.07);overflow:hidden}
.attendance-page .at-panel-head{background:#f5f9fe;border-bottom:1.5px solid var(--at-line);padding:12px 16px;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px}
.attendance-page .at-panel-head h4{font-size:16px;font-weight:750;color:var(--at-dark);margin:0}
.attendance-page .at-counter{font-weight:750;font-size:13px;color:#174c9d;background:#e4efff;border:1px solid #b8d0f4;padding:5px 11px;border-radius:6px}
.attendance-page .at-filter-area{padding:13px 15px 10px;background:#fff;border-bottom:1.5px solid var(--at-line)}
.attendance-page .at-filter-grid{display:grid;grid-template-columns:minmax(145px,1fr) minmax(145px,1fr) minmax(220px,2fr) auto;align-items:end;gap:10px}
.attendance-page .at-filter-grid.at-no-employee{grid-template-columns:minmax(145px,1fr) minmax(145px,1fr) auto}
.attendance-page .at-field label{font-size:13px;font-weight:700;color:#294466;margin:0 0 5px}
.attendance-page .at-field .form-control{height:39px;border:1.5px solid #b2c3d5;border-radius:6px;color:#273f58;font-size:14px;background:#fff}
.attendance-page .at-field .form-control:focus{border-color:#2879ea;box-shadow:0 0 0 2px rgba(40,121,234,.13)}
.attendance-page .at-actions{display:flex;gap:7px;align-items:center}
.attendance-page .at-actions .btn{min-height:39px;white-space:nowrap;font-size:13px;font-weight:650}
.attendance-page .at-meta{font-size:12px;color:#6b8097;margin-top:9px;display:flex;flex-wrap:wrap;align-items:center;gap:8px}
.attendance-page .at-table-wrap{max-height:min(58vh,650px);min-height:220px;overflow:auto;overscroll-behavior:contain}
.attendance-page .at-table{margin:0;border-collapse:separate;border-spacing:0;width:100%;font-size:14px}
.attendance-page .at-table thead th{position:sticky;top:0;z-index:2;background:#e8f1fa!important;color:#173c61;font-size:13px;font-weight:750;letter-spacing:.1px;border-top:0;border-bottom:2px solid #2672da!important;border-right:1px solid var(--at-line);padding:11px 12px;white-space:nowrap}
.attendance-page .at-table tbody td{vertical-align:middle;border-top:0;border-bottom:1px solid #c4d0de;border-right:1px solid #c4d0de;padding:10px 12px;color:#23384f}
.attendance-page .at-table thead th:last-child,.attendance-page .at-table tbody td:last-child{border-right:0}
.attendance-page .at-table tbody tr:nth-child(odd){background:#fff}
.attendance-page .at-table tbody tr:nth-child(even){background:#eff5fb}
.attendance-page .at-table tbody tr:hover{background:#e2efff}
.attendance-page .at-person{font-weight:700;color:#173e70}
.attendance-page .at-staff-code{font-size:12px;color:#677b8e;font-weight:500;margin-top:2px}
.attendance-page .at-time{font-weight:650;font-variant-numeric:tabular-nums}
.attendance-page .at-hours{font-variant-numeric:tabular-nums;font-weight:700}
.attendance-page .at-pill{display:inline-flex;align-items:center;white-space:nowrap;border-radius:5px;padding:4px 9px;font-size:12px;font-weight:700;border:1px solid transparent}
.attendance-page .at-pill-complete{background:#e6f5ec;color:#147344;border-color:#abdcc1}
.attendance-page .at-pill-open{background:#fff3d8;color:#946000;border-color:#ecd191}
.attendance-page .at-empty{padding:42px 15px!important;color:#6c7f95!important;text-align:center}
.attendance-page .at-footer{border-top:1.5px solid var(--at-line);padding:11px 15px;background:#f7faff;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px}
.attendance-page .at-footer-label{color:#4e647b;font-size:13px}
.attendance-page .at-footer nav{margin:0}
.attendance-page .at-footer .pagination{margin:0;gap:3px}
.attendance-page .at-footer .page-link{border:1px solid #a9bfd7;border-radius:5px!important;font-weight:650;font-size:13px;min-width:34px;text-align:center;color:#1758b4}
.attendance-page .at-footer .page-item.active .page-link{background:#176be5;border-color:#176be5;color:#fff}
.attendance-page .at-footer .page-item.disabled .page-link{opacity:.6;color:#718399}
@media(max-width:900px){.attendance-page .at-filter-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.attendance-page .at-field-employee{grid-column:1/-1}.attendance-page .at-actions{grid-column:1/-1}.attendance-page .at-filter-grid.at-no-employee{grid-template-columns:repeat(2,minmax(0,1fr))}.attendance-page .at-table-wrap{max-height:57vh}.attendance-page .at-heading h3{font-size:21px}}
@media(max-width:520px){.attendance-page .at-actions .btn{flex:1}.attendance-page .at-table{min-width:690px}.attendance-page .at-panel-head{padding:11px}.attendance-page .at-footer{align-items:flex-start}}
</style>

<div class="content-wrapper attendance-page">
    <section class="content pt-3">
        <div class="container-fluid">
            <div class="at-heading">
                <div>
                    <h3>Employee Attendance</h3>
                    <div class="at-subtitle">Project #{{ $projectId }} · Employee-wise daily attendance records</div>
                </div>
                @can('update setting')
                    <a href="{{ route('setting.index', ['tab'=>'attendance-machine']) }}" class="btn btn-outline-primary btn-sm">
                        <i class="fas fa-cog mr-1"></i> Attendance Machine Settings
                    </a>
                @endcan
            </div>
            @php
                $canManage = auth()->user()->hasAnyRole(['admin', 'superadmin']);
                $showingFrom = $punches->total() ? $punches->firstItem() : 0;
                $showingTo = $punches->total() ? $punches->lastItem() : 0;
            @endphp

            <div class="at-panel" data-ajax-panel="attendance-records-panel">
                <div class="at-panel-head">
                    <h4><i class="fas fa-calendar-check mr-2 text-primary"></i>Attendance Records</h4>
                    <span class="at-counter">{{ number_format($punches->total()) }} records</span>
                </div>

                <form method="GET" data-ajax-form class="at-filter-area" id="attendance-filters">
                    <div class="at-filter-grid {{ $canManage ? '' : 'at-no-employee' }}">
                        <div class="at-field">
                            <label for="at-date-from">From Date</label>
                            <input id="at-date-from" type="date" name="from" class="form-control" value="{{ $from }}" required>
                        </div>
                        <div class="at-field">
                            <label for="at-date-to">To Date</label>
                            <input id="at-date-to" type="date" name="to" class="form-control" value="{{ $to }}" required>
                        </div>
                        @if($canManage)
                            <div class="at-field at-field-employee">
                                <label for="at-employee">Staff Employee</label>
                                <select id="at-employee" name="employee_profile_id" class="form-control">
                                    <option value="">All staff employees</option>
                                    @foreach($employees as $employee)
                                        <option value="{{ $employee->id }}" @selected((string)request('employee_profile_id') === (string)$employee->id)>
                                            {{ $employee->displayName() }} ({{ $employee->employee_code }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        @endif
                        <div class="at-actions">
                            <button type="submit" class="btn btn-primary"><i class="fas fa-filter mr-1"></i> Apply Filters</button>
                            <a href="{{ route('attendance.index') }}" class="btn btn-outline-secondary"><i class="fas fa-undo mr-1"></i> Reset</a>
                        </div>
                    </div>
                    <div class="at-meta">
                        <i class="far fa-calendar-alt"></i>
                        Showing attendance between <strong>{{ \Carbon\Carbon::parse($from)->format('d M Y') }}</strong> and <strong>{{ \Carbon\Carbon::parse($to)->format('d M Y') }}</strong>.
                        <span>Open punch means no punch-out has been recorded yet; it does not confirm the employee is currently on duty.</span>
                    </div>
                </form>

                <div class="at-table-wrap" role="region" aria-label="Employee attendance records" tabindex="0">
                    <table class="table at-table" aria-describedby="attendance-list-status">
                        <thead>
                            <tr>
                                <th style="min-width:190px">Employee</th>
                                <th style="min-width:125px">Date</th>
                                <th style="min-width:125px">Punch In</th>
                                <th style="min-width:125px">Punch Out</th>
                                <th style="min-width:100px">Hours</th>
                                <th style="min-width:125px">Punch Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($punches as $punch)
                                @php
                                    $in = \Carbon\Carbon::parse($punch->punch_in);
                                    $out = $punch->punch_out ? \Carbon\Carbon::parse($punch->punch_out) : null;
                                    $minutes = $out ? max(0, $in->diffInMinutes($out)) : null;
                                @endphp
                                <tr>
                                    <td>
                                        <div class="at-person">{{ $punch->employee?->displayName() ?? $punch->user?->name ?? 'Employee unavailable' }}</div>
                                        @if($punch->employee?->employee_code)
                                            <div class="at-staff-code">{{ $punch->employee->employee_code }}</div>
                                        @endif
                                    </td>
                                    <td>{{ $in->format('d M Y') }}</td>
                                    <td><span class="at-time">{{ $in->format('h:i A') }}</span></td>
                                    <td><span class="at-time">{{ $out ? $out->format('h:i A') : '—' }}</span></td>
                                    <td class="at-hours">{{ $minutes === null ? '—' : number_format($minutes / 60, 2) }}</td>
                                    <td>
                                        @if($out)
                                            <span class="at-pill at-pill-complete"><i class="fas fa-check-circle mr-1"></i> Punch Out Recorded</span>
                                        @else
                                            <span class="at-pill at-pill-open"><i class="far fa-clock mr-1"></i> Open Punch</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="at-empty">
                                    <i class="far fa-calendar-times fa-2x d-block mb-2"></i>
                                    No attendance records found for these filters.
                                </td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="at-footer" id="attendance-list-status">
                    <div class="at-footer-label">Showing <strong>{{ $showingFrom }}–{{ $showingTo }}</strong> of <strong>{{ number_format($punches->total()) }}</strong> records</div>
                    @if($punches->hasPages())
                        <div class="at-pagination">{{ $punches->onEachSide(1)->links('pagination::bootstrap-4') }}</div>
                    @else
                        <div class="at-footer-label">Page 1 of 1</div>
                    @endif
                </div>
            </div>
        </div>
    </section>
</div>
@endsection
