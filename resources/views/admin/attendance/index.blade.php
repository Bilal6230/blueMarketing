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

/* CR/DR-style screen height: panel stretches to the app footer while only rows scroll. */
.attendance-page{height:calc(100dvh - 160px);min-height:350px;overflow:hidden}
.attendance-page>.content{height:100%;min-height:0;padding-bottom:8px}
.attendance-page>.content>.container-fluid{height:100%;min-height:0;display:flex;flex-direction:column}
.attendance-page .at-heading{flex:none}
.attendance-page .at-panel{flex:1 1 auto;min-height:0;display:flex;flex-direction:column;overflow:hidden;border-top-color:#088441}
.attendance-page .at-toolrow{flex:none;display:flex;align-items:center;justify-content:space-between;gap:12px;padding:8px 12px;background:#fff;border-bottom:1px solid var(--at-line)}
.attendance-page .at-toolrow-label{font-size:13px;font-weight:650;color:#244365}
.attendance-page .at-toolrow select{width:auto;min-width:75px;height:32px;border:1px solid #bbcbdc;border-radius:5px;font-size:13px;background:#fff;margin:0 5px}
.attendance-page .at-toolrow .at-range{font-size:12px;color:#63798c;font-weight:600}
.attendance-page .at-machine-sync{display:flex;align-items:end;justify-content:flex-end;flex-wrap:wrap;gap:6px;min-width:0}
.attendance-page .at-machine-sync label{display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:700;color:#254561;white-space:nowrap;margin:0}
.attendance-page .at-machine-sync label input{height:31px;width:127px;margin:0;font-size:12px}
.attendance-page .at-machine-sync #at-machine-device{height:32px;max-width:140px;min-width:116px;font-size:12px;margin:0}
.attendance-page .at-machine-sync .btn{height:32px;padding:4px 7px;font-size:11px;font-weight:650;white-space:nowrap}
@media(max-width:1350px){.attendance-page .at-toolrow{align-items:flex-start}.attendance-page .at-machine-sync{flex:1}}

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

.attendance-page .at-skeleton{position:absolute;inset:0;background:#fff;z-index:5;padding:12px;pointer-events:none;overflow:hidden}
.attendance-page .at-table-wrap{position:relative}
.attendance-page .at-skeleton-line{height:32px;border-radius:5px;margin:0 0 12px;background:linear-gradient(90deg,#e8eff7 25%,#f8fbff 48%,#e8eff7 75%);background-size:200% 100%;animation:at-skeleton-wave 1.15s linear infinite}
.attendance-page .at-skeleton-line:nth-child(2n){width:88%}
.attendance-page .at-skeleton-line:nth-child(3n){width:96%}
@keyframes at-skeleton-wave{0%{background-position:200% 0}100%{background-position:-200% 0}}
.attendance-page .at-panel[aria-busy=true] .at-pagination{pointer-events:none;opacity:.55}
.attendance-page .at-footer-controls{display:flex;align-items:center;gap:12px;flex-wrap:wrap}
.attendance-page .at-reset-filters{font-size:12px;font-weight:650;padding:5px 10px;border:1px solid #aebfd2;border-radius:5px;background:#fff;color:#28639a}
.attendance-page .at-reset-filters:hover{background:#e7f0f9}

</style>

<div class="content-wrapper attendance-page">
    <section class="content pt-3">
        <div class="container-fluid">
            <div class="at-heading">
                <div>
                    <h3>Employee Attendance</h3>
                    <div class="at-subtitle">{{ \App\Models\Project::whereKey($projectId)->value('project') ?? ('Project #'.$projectId) }} · Employee-wise daily attendance records</div>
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
                <div class="at-toolrow">
                    <label class="at-toolrow-label" for="at-per-page">Show
                        <select id="at-per-page" name="per_page" form="attendance-filters">
                            @foreach([25, 50, 100] as $pageSize)
                                <option value="{{ $pageSize }}" @selected((int)request('per_page', 25) === $pageSize)>{{ $pageSize }}</option>
                            @endforeach
                        </select>
                        entries
                    </label>
                    @if($machineSyncAvailable)
                    <div id="at-machine-sync" class="at-machine-sync"
                        data-sync-url="{{ route('attendance.device.sync',['device'=>987654321]) }}"
                        data-test-url="{{ route('attendance.device.test',['device'=>987654321]) }}"
                        data-users-url="{{ route('attendance.device.users',['device'=>987654321]) }}"
                        data-staff-import-url="{{ route('attendance.device.staff-import',['device'=>987654321]) }}"
                        data-preview-url="{{ route('attendance.device.preview',['device'=>987654321]) }}">
                        <select id="at-machine-device" class="form-control form-control-sm" aria-label="Attendance machine">
                            <option value="">Select machine</option>
                            @foreach($attendanceDevices as $device)
                                <option value="{{ $device->id }}" @selected($attendanceDevices->count() === 1)>{{ $device->name }}</option>
                            @endforeach
                        </select>
                        <label for="as-sync-from">From <input type="date" id="as-sync-from" class="form-control form-control-sm" value="{{ now()->startOfMonth()->toDateString() }}"></label>
                        <label for="as-sync-to">To <input type="date" id="as-sync-to" class="form-control form-control-sm" value="{{ now()->toDateString() }}"></label>
                        <button type="button" id="as-sync-preview" class="btn btn-sm btn-outline-primary" disabled><i class="fas fa-search mr-1"></i> Preview Attendance</button>
                        <button type="button" id="as-sync-import" class="btn btn-sm btn-success" disabled><i class="fas fa-download mr-1"></i> Import Attendance</button>
                    </div>
                    @else
                    <span class="at-range" id="attendanceReportRange" data-report-project="{{ $projectId }}" data-from="{{ $from }}" data-to="{{ $to }}">
                        <i class="far fa-calendar-alt mr-1"></i>
                        @if($from || $to)
                            {{ $from ? \Carbon\Carbon::parse($from)->format('d M Y') : 'Any start' }} – {{ $to ? \Carbon\Carbon::parse($to)->format('d M Y') : 'Any end' }}
                        @else
                            All dates
                        @endif
                        @if(request()->filled('employee_profile_id')) · Staff filtered @endif
                    </span>
                    @endif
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
                                            <span class="at-pill at-pill-open" title="No punch-out has been recorded yet; this does not confirm the employee is currently on duty."><i class="far fa-clock mr-1"></i> Open Punch</span>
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
                    <div class="at-footer-controls">
                        <div class="at-footer-label">Showing <strong>{{ $showingFrom }}–{{ $showingTo }}</strong> of <strong>{{ number_format($punches->total()) }}</strong> records</div>
                        <button type="button" class="at-reset-filters"><i class="fas fa-undo mr-1"></i> Reset Filters</button>
                    </div>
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
    <p class="text-muted small mb-1">Dates update automatically when a valid range is selected.</p>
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
    <p class="text-muted small mb-1">Employee selection applies automatically.</p>
</div>
@endif

@if($machineSyncAvailable)
@include('admin.attendance.machine-sync-report')
@endif

@push('script')
<script>
$(function(){
    'use strict';
    var $page=$('.attendance-page');
    if(!$page.length)return;
    var activeRequest=null,filterTimer=null,isBusy=false;
    var datePopover=$('#at-filter-date-popup').appendTo('body');
    var employeePopover=$('#at-filter-employee-popup').appendTo('body');

    var employeeSelection=null;
    function syncSelection(url){var p=new URL(url,location.href).searchParams,v=p.get('employee_choices');employeeSelection=v==='none'?[]:v?v.split(','):p.get('employee_profile_id')?[p.get('employee_profile_id')]:null;}
    syncSelection(location.href);
    var dateWidget=$.financeVoucherComponents.createFilter({kind:'heading'}),employeeWidget=$.financeVoucherComponents.createFilter({kind:'heading'});
    dateWidget.setTitle('Date Filter');employeeWidget.setTitle('Employee Filter');dateWidget.$sort.hide();employeeWidget.$sort.hide();
    function renderEmployeeChoices(){var options=employeePopover.find('option').filter(function(){return !!this.value;}).map(function(){return {id:this.value,label:$.trim($(this).text())};}).get();var selected=employeeSelection===null?options:options.filter(o=>employeeSelection.includes(o.id));employeeWidget.choices(options.map(o=>o.label),selected.map(o=>o.label),function(labels){employeeSelection=labels.length===options.length?null:options.filter(o=>labels.includes(o.label)).map(o=>o.id);$page.find('[name=employee_profile_id]').val('');applyFilters(true);});}
    function renderDateChoices(){dateWidget.dates({from:$page.find('[name=from]').val(),to:$page.find('[name=to]').val()},function(key,value){var $field=$page.find('#attendance-filters [name='+key+']'),previous=$field.val();$field.val(value);var p=params();if(p.get('from')&&p.get('to')&&p.get('from')>p.get('to')){$field.val(previous);$.blueUiFeedback.notify('warning','From Date cannot be after To Date.');renderDateChoices();return;}applyFilters(true);});}
    employeeWidget.$clear.on('click',function(){employeeSelection=null;$page.find('[name=employee_profile_id]').val('');renderEmployeeChoices();applyFilters(true);});
    dateWidget.$clear.on('click',function(){$page.find('#attendance-filters [name=from],#attendance-filters [name=to]').val('');renderDateChoices();applyFilters(true);});
    function fitAttendanceCard(){
        var element=$page.get(0),footer=document.querySelector('.main-footer');
        if(!element)return;
        var top=element.getBoundingClientRect().top;
        var footerHeight=footer?footer.getBoundingClientRect().height:38;
        var available=Math.floor(window.innerHeight-top-footerHeight-7);
        $page.css('height',available>320?available+'px':'350px');
    }
    function closeFilters(){
        datePopover.add(employeePopover).prop('hidden',true);
        dateWidget.close();employeeWidget.close();
        $page.find('[data-at-filter]').attr('aria-expanded','false');
    }
    var restoreRows=null;
    function skeleton(){
        var $body=$page.find('.at-table tbody');
        if(!restoreRows)restoreRows=$body.children().detach();
        $.blueTableSkeleton.show($body,{rows:10,columns:6,directory:true,widths:[85,75,65,65,55,80]});
        $page.find('.at-panel').attr('aria-busy','true');
    }
    function endLoading(){
        isBusy=false;
        var $body=$page.find('.at-table tbody');
        if(restoreRows){$body.empty().append(restoreRows);restoreRows=null;}
        $page.find('.at-panel').removeAttr('aria-busy');
    }
    function notifyError(){
        $.blueUiFeedback.notify('error','Attendance records could not be loaded. Please try again.');
    }
    function params(){
        var p=new URLSearchParams();
        var $form=$page.find('#attendance-filters');
        var from=$form.find('[name=from]').val(),to=$form.find('[name=to]').val();
        if(from)p.set('from',from);
        if(to)p.set('to',to);
        // Explicit blank dates must not be mistaken for a fresh page visit.
        if(!from && !to)p.set('all_dates','1');
        var employee=$form.find('[name=employee_profile_id]').val();
        if(employee)p.set('employee_profile_id',employee);
        if(employeeSelection!==null){p.delete('employee_profile_id');p.set('employee_choices',employeeSelection.length?employeeSelection.join(','):'none');}
        p.set('per_page',$page.find('#at-per-page').val()||'25');
        return p;
    }
    function fetchAttendance(url,changeHistory,keepPopup,silent=false){
        if(!keepPopup)closeFilters();
        if(activeRequest&&activeRequest.readyState!==4)activeRequest.abort();
        isBusy=true;
        $page.find('.at-load-error').remove();
        if(!silent)skeleton();
        return activeRequest=$.ajax({
            url:url,type:'GET',dataType:'html',cache:false,
            headers:{'X-Requested-With':'XMLHttpRequest'},timeout:30000
        }).done(function(markup){
            var parsed=new DOMParser().parseFromString(markup,'text/html');
            var updated=parsed.querySelector('.attendance-page .at-panel');
            if(!updated){if(!silent)notifyError();return;}
            // Only exchange table card markup. Existing header/filter event
            // handlers are delegated and survive every AJAX refresh.
            // Keep machine controls and chosen dates/device during AJAX filters.
            var machineToolbar=$page.find('#at-machine-sync').detach();
            if(machineToolbar.length)$(updated).find('#at-machine-sync').replaceWith(machineToolbar);
            restoreRows=null;
            var scrollTop=$page.find('.at-table-wrap').scrollTop(),scrollLeft=$page.find('.at-table-wrap').scrollLeft();
            $page.find('.at-panel').replaceWith(updated);
            if(silent)$page.find('.at-table-wrap').scrollTop(scrollTop).scrollLeft(scrollLeft);
            // Keep the original popup nodes so their delegated handlers remain
            // bound after every table refresh. Sync only field values/options.
            var newDate=parsed.querySelector('#at-filter-date-popup');
            var newEmployee=parsed.querySelector('#at-filter-employee-popup');
            if(newDate){
                datePopover.find('#at-date-from').val($(newDate).find('#at-date-from').val());
                datePopover.find('#at-date-to').val($(newDate).find('#at-date-to').val());
            }
            if(newEmployee){
                employeePopover.find('#at-employee-select').html($(newEmployee).find('#at-employee-select').html());
                employeePopover.find('#at-employee-search').val('');
            }
            if(!keepPopup)syncSelection(url);
            if(changeHistory)window.history.pushState({attendance:true},'',url);
            fitAttendanceCard();
        }).fail(function(xhr,status){
            if(status!=='abort'&&!silent)notifyError();
        }).always(function(){endLoading();});
    }
    function applyFilters(keepPopup){
        var p=params(),from=p.get('from'),to=p.get('to');
        if(from && to && from>to){
            $.blueUiFeedback.notify('warning','From Date cannot be after To Date.');
            return;
        }
        // URL comes exclusively from our server-rendered attendance form.
        var base=$page.find('#attendance-filters').attr('action');
        fetchAttendance(base+'?'+p.toString(),true,keepPopup===true);
    }
    function applyDate(){
        var from=datePopover.find('#at-date-from').val(),to=datePopover.find('#at-date-to').val();
        if(from && to && from>to)return;
        $page.find('#attendance-filters [name=from]').val(from);
        $page.find('#attendance-filters [name=to]').val(to);
        applyFilters();
    }

    $page.on('click','[data-at-filter]',function(event){
        event.preventDefault();event.stopPropagation();
        var isDate=$(this).attr('data-at-filter')==='date',widget=isDate?dateWidget:employeeWidget,open=widget.$popup.hasClass('fvc-open');
        closeFilters();if(open)return;
        if(isDate)renderDateChoices();else renderEmployeeChoices();
        widget.position($(this));$(this).attr('aria-expanded','true');
    });
    $page.on('change','#at-per-page',applyFilters);
    $page.on('click','.at-reset-filters',function(){
        // Reset all filters, including today's default date restriction.
        var base=$page.find('#attendance-filters').attr('action');
        employeeSelection=null;fetchAttendance(base+'?all_dates=1',true);
    });
    $page.on('click','.at-pagination a',function(event){
        event.preventDefault();
        var href=$(this).attr('href');
        if(href)fetchAttendance(href,true);
    });
    $(document).on('click.atAttendanceFilters',function(event){
        if(!$(event.target).closest('.at-column-filter-popover,.fvc-filter-popover').length)closeFilters();
    });
    $(document).on('keydown.atAttendanceFilters',function(event){
        if(event.key==='Escape')closeFilters();
    });
    $page.on('scroll','.at-table-wrap',closeFilters);
    $(window).on('resize.atAttendanceFilters scroll.atAttendanceFilters',function(){
        closeFilters();fitAttendanceCard();
    });
    $(window).on('popstate.atAttendanceFilters',function(){
        syncSelection(window.location.href);fetchAttendance(window.location.href,false);
    });
    if($.blueModuleSync)$.blueModuleSync.register('attendance',()=>fetchAttendance(window.location.href,false,true,true),
        ()=>!isBusy&&!dateWidget.$popup.hasClass('fvc-open')&&!employeeWidget.$popup.hasClass('fvc-open')
            &&!$('.modal.show,.modal:visible,.swal2-container:visible').length
            &&!$page.find('input:focus,select:focus,textarea:focus').length);
    fitAttendanceCard();
});
</script>
@endpush
@endsection
