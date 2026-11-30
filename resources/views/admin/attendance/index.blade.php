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

/* CR/DR-style screen height: panel stretches to the app footer while only rows scroll. */
.attendance-page{height:calc(100dvh - 160px);min-height:350px;overflow:hidden}
.attendance-page>.content{height:100%;min-height:0;padding-bottom:8px}
.attendance-page>.content>.container-fluid{height:100%;min-height:0;display:flex;flex-direction:column}
.attendance-page .at-heading{flex:none}
.attendance-page .at-panel{flex:1 1 auto;min-height:0;display:flex;flex-direction:column;overflow:hidden;border-top-color:#088441}
.attendance-page .at-panel-head{flex:none;background:#f0faf4;border-bottom-color:#9cbfb0}
.attendance-page .at-counter{background:#e7f7ed;color:#086b37;border-color:#a8d5bc}
.attendance-page .at-toolrow{flex:none;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:8px 12px;background:#fff;border-bottom:1px solid var(--at-line)}
.attendance-page .at-toolrow-label{font-size:13px;font-weight:650;color:#244365}
.attendance-page .at-toolrow select{width:auto;min-width:75px;height:32px;border:1px solid #bbcbdc;border-radius:5px;font-size:13px;background:#fff;margin:0 5px}
.attendance-page .at-toolrow .at-range{font-size:12px;color:#63798c;font-weight:600}
.attendance-page .at-filter-hidden{display:none!important}
.attendance-page .at-table-wrap{flex:1 1 auto;min-height:0;max-height:none;overflow:auto;overscroll-behavior:contain}
.attendance-page .at-header-filter{width:100%;border:0;background:transparent;padding:0;display:flex;align-items:center;justify-content:space-between;gap:7px;font:inherit;color:inherit;font-weight:inherit;text-align:left;cursor:pointer}
.attendance-page .at-header-filter .at-chevron{font-size:11px;color:#068445;transition:transform .12s}
.attendance-page .at-header-filter[aria-expanded=true] .at-chevron{transform:rotate(180deg)}
.attendance-page .at-header-filter:hover{color:#087f43}
.attendance-page .at-header-filter:focus-visible{outline:2px solid #13834e;outline-offset:3px}
.attendance-page .at-footer{flex:none}
.at-column-filter-popover{position:fixed;z-index:1060;width:285px;max-width:calc(100vw - 18px);border:1px solid #bed0d9;border-radius:8px;background:#fff;box-shadow:0 9px 30px rgba(18,42,70,.22);padding:13px}
.at-column-filter-popover[hidden]{display:none!important}
.at-column-filter-popover .at-popup-title{font-size:14px;font-weight:750;color:#173e61;border-bottom:1px solid #dce5ef;padding-bottom:8px;margin-bottom:10px}
.at-column-filter-popover label{display:block;font-size:12px;font-weight:700;color:#3a4f64;margin-bottom:5px}
.at-column-filter-popover input,.at-column-filter-popover select{display:block;width:100%;height:35px;font-size:13px;border:1px solid #b6c8d9;border-radius:5px;padding:5px 8px;background:#fff;margin-bottom:10px}
.at-column-filter-popover .at-popup-actions{display:flex;justify-content:flex-end;gap:7px;margin-top:7px}
.at-column-filter-popover .at-popup-actions .btn{font-size:12px;padding:5px 11px}
@media(max-width:850px){.attendance-page{height:calc(100dvh - 160px)}.attendance-page .at-toolrow{flex-wrap:wrap}.attendance-page .at-range{width:100%}}
@media(max-width:520px){.attendance-page .at-panel-head{padding:10px}.attendance-page .at-table{min-width:690px}.attendance-page .at-heading{gap:6px;margin-bottom:8px}.attendance-page .at-heading h3{font-size:20px}.attendance-page .at-footer{align-items:center}}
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

                <div class="at-toolrow">
                    <label class="at-toolrow-label" for="at-per-page">Show
                        <select id="at-per-page" name="per_page" form="attendance-filters">
                            @foreach([25, 50, 100] as $pageSize)
                                <option value="{{ $pageSize }}" @selected((int)request('per_page', 25) === $pageSize)>{{ $pageSize }}</option>
                            @endforeach
                        </select>
                        entries
                    </label>
                    <span class="at-range">
                        <i class="far fa-calendar-alt mr-1"></i>
                        {{ \Carbon\Carbon::parse($from)->format('d M Y') }} – {{ \Carbon\Carbon::parse($to)->format('d M Y') }}
                        @if(request()->filled('employee_profile_id')) · Staff filtered @endif
                    </span>
                </div>
                <form method="GET" action="{{ route('attendance.index') }}" data-ajax-form id="attendance-filters" class="at-filter-hidden">
                    <input type="hidden" name="from" value="{{ $from }}">
                    <input type="hidden" name="to" value="{{ $to }}">
                    @if($canManage)
                        <input type="hidden" name="employee_profile_id" value="{{ request('employee_profile_id') }}">
                    @endif
                </form>

                <div class="at-table-wrap" role="region" aria-label="Employee attendance records" tabindex="0">
                    <table class="table at-table" aria-describedby="attendance-list-status">
                        <thead>
                            <tr>
                                <th style="min-width:190px">
                                    @if($canManage)
                                        <button type="button" class="at-header-filter" data-at-filter="employee" aria-expanded="false" aria-controls="at-filter-employee-popup">
                                            <span>Employee @if(request()->filled('employee_profile_id'))<i class="fas fa-filter ml-1"></i>@endif</span>
                                            <i class="fas fa-caret-down at-chevron" aria-hidden="true"></i>
                                        </button>
                                    @else
                                        Employee
                                    @endif
                                </th>
                                <th style="min-width:125px">
                                    <button type="button" class="at-header-filter" data-at-filter="date" aria-expanded="false" aria-controls="at-filter-date-popup">
                                        <span>Date <i class="fas fa-filter ml-1" aria-hidden="true"></i></span>
                                        <i class="fas fa-caret-down at-chevron" aria-hidden="true"></i>
                                    </button>
                                </th>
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

{{-- Popovers are appended to <body> at runtime; card scrolling never clips them. --}}
<div id="at-filter-date-popup" class="at-column-filter-popover" role="dialog" aria-label="Date column filter" hidden>
    <div class="at-popup-title">Date Filter</div>
    <label for="at-date-from">From Date</label>
    <input id="at-date-from" type="date" value="{{ $from }}">
    <label for="at-date-to">To Date</label>
    <input id="at-date-to" type="date" value="{{ $to }}">
    <div class="at-popup-actions">
        <button class="btn btn-outline-secondary at-filter-clear" type="button" data-clear="date">Clear</button>
        <button class="btn btn-success at-filter-apply" type="button" data-apply="date">Apply</button>
    </div>
</div>
@if($canManage)
<div id="at-filter-employee-popup" class="at-column-filter-popover" role="dialog" aria-label="Employee column filter" hidden>
    <div class="at-popup-title">Employee Filter</div>
    <label for="at-employee-search">Search Staff</label>
    <input id="at-employee-search" type="search" placeholder="Search staff name or code..." autocomplete="off">
    <label for="at-employee-select">Select Employee</label>
    <select id="at-employee-select">
        <option value="">All staff employees</option>
        @foreach($employees as $employee)
            <option value="{{ $employee->id }}" @selected((string)request('employee_profile_id') === (string)$employee->id)>
                {{ $employee->displayName() }} ({{ $employee->employee_code }})
            </option>
        @endforeach
    </select>
    <div class="at-popup-actions">
        <button class="btn btn-outline-secondary at-filter-clear" type="button" data-clear="employee">Clear</button>
        <button class="btn btn-success at-filter-apply" type="button" data-apply="employee">Apply</button>
    </div>
</div>
@endif

@push('script')
<script>
$(function(){
    'use strict';
    var $panel=$('.attendance-page');
    if(!$panel.length)return;
    var $form=$('#attendance-filters'),$buttons=$panel.find('[data-at-filter]');
    function fitAttendanceCard(){
        // Top navbar height can vary by viewport and layout settings.
        // Measure the actual page top and visible app footer at runtime.
        var element=$panel.get(0),footer=document.querySelector('.main-footer');
        if(!element)return;
        var top=element.getBoundingClientRect().top;
        var footerHeight=footer?footer.getBoundingClientRect().height:38;
        var available=Math.floor(window.innerHeight-top-footerHeight-7);
        if(available>320)$panel.css('height',available+'px');
        else $panel.css('height','350px');
    }
    fitAttendanceCard();
    var $date=$('#at-filter-date-popup').appendTo('body');
    var $employee=$('#at-filter-employee-popup').appendTo('body');
    function closeFilters(){
        $date.add($employee).prop('hidden',true);
        $buttons.attr('aria-expanded','false');
    }
    function submitFilters(){
        closeFilters();
        // A normal GET preserves server-side project/employee permission checks.
        // Use the existing AJAX form adapter if installed; otherwise GET navigation.
        $form.find('input[name=from]').val($('#at-date-from').val());
        $form.find('input[name=to]').val($('#at-date-to').val());
        if($employee.length)$form.find('input[name=employee_profile_id]').val($('#at-employee-select').val());
        var form=$form.get(0);
        if(form && form.reportValidity())$form.trigger('submit');
    }
    $buttons.on('click',function(event){
        event.stopPropagation();
        var $button=$(this),type=$button.data('at-filter');
        var $popup=type==='date'?$date:$employee,open=$popup.prop('hidden');
        closeFilters();
        if(!open)return;
        // Fixed coordinates anchored to the column header, kept inside viewport.
        $popup.prop('hidden',false);
        var rect=this.getBoundingClientRect(),width=$popup.outerWidth();
        var left=Math.max(9,Math.min(rect.left,window.innerWidth-width-9));
        var below=rect.bottom+6,available=window.innerHeight-below;
        var top=available>$popup.outerHeight()+12?below:Math.max(9,rect.top-$popup.outerHeight()-6);
        $popup.css({top:top+'px',left:left+'px'});
        $button.attr('aria-expanded','true');
        $popup.find('input:visible').first().trigger('focus');
    });
    $date.add($employee).on('click',function(event){event.stopPropagation();});
    $date.add($employee).on('click','.at-filter-apply',function(){
        var type=$(this).attr('data-apply');
        if(type==='date'&&(!$('#at-date-from').val()||!$('#at-date-to').val()||$('#at-date-from').val()>$('#at-date-to').val())){
            if(window.toastr)toastr.error('Select a valid date range.');
            else alert('Select a valid date range.');
            return;
        }
        submitFilters();
    });
    $date.add($employee).on('click','.at-filter-clear',function(){
        if($(this).attr('data-clear')==='employee'){
            $('#at-employee-select').val('');
        }else{
            // Reset date range to this month's beginning through today.
            var now=new Date(),year=now.getFullYear(),month=String(now.getMonth()+1).padStart(2,'0');
            var day=String(now.getDate()).padStart(2,'0');
            $('#at-date-from').val(year+'-'+month+'-01');
            $('#at-date-to').val(year+'-'+month+'-'+day);
        }
        submitFilters();
    });
    $('#at-employee-search').on('input',function(){
        var query=$.trim($(this).val()||'').toLowerCase();
        $('#at-employee-select option').each(function(){
            if(!this.value)return;
            $(this).prop('hidden',!$(this).text().toLowerCase().includes(query));
        });
    });
    $('#at-per-page').on('change',function(){submitFilters();});
    $(document).on('click.atAttendanceFilters',function(){closeFilters();});
    $(document).on('keydown.atAttendanceFilters',function(event){if(event.key==='Escape')closeFilters();});
    $('.at-table-wrap').on('scroll',closeFilters);
    $(window).on('resize.atAttendanceFilters scroll.atAttendanceFilters',function(){
        closeFilters();fitAttendanceCard();
    });
});
</script>
@endpush
@endsection
