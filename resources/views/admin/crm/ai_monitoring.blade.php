@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}?v=2">
<style>#crm-monitor-page .tab-content{flex:1;min-height:0;display:flex;flex-direction:column}#crm-monitor-page .tab-content>.active{display:flex;flex:1;min-height:0;flex-direction:column}#crm-monitor-page .bm-account-card{min-height:0}</style>
@endpush
@section('content')
<div id="crm-monitor-page" class="content-wrapper bm-modern-accounts bm-user-directory" data-url="{{ route('crm.monitor.index',[],false) }}">
<div class="content-header"><div class="container-fluid d-flex align-items-center"><h1 class="m-0">AI Monitoring</h1><div class="ml-auto">@if($canManage)<button type="button" class="btn btn-success btn-sm" id="monitor-settings">Settings</button>@endif <a class="btn btn-outline-primary btn-sm" href="{{ route('crm.dashboard') }}">CRM Dashboard</a></div></div></div>
<section class="content"><div class="container-fluid">
<div class="small text-muted px-2 py-1" role="status" id="monitor-summary">Loading authorized review evidence…</div>
<ul class="nav nav-tabs"><li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#monitor-evidence">Review Evidence</a></li>@if($canManage)<li class="nav-item"><a class="nav-link" data-toggle="tab" href="#monitor-audit">Summary History</a></li>@endif</ul>
<div class="tab-content">
@foreach(($canManage?['evidence'=>['Reference','Date Range','Review indicator','Evidence','Activities','Actions'],'audit'=>['Frequency','From','To','Status','Summary']]:['evidence'=>['Reference','Date Range','Review indicator','Evidence','Activities','Actions']]) as $kind=>$headings)
<div id="monitor-{{ $kind }}" class="tab-pane {{ $kind==='evidence'?'active':'' }}"><div class="card bm-account-card" data-monitor-directory="{{ $kind }}">
<div class="table-responsive bm-account-table-wrap"><table class="table table-bordered bm-account-table"><thead><tr>@foreach($headings as $heading)<th @if($heading==='Actions') data-filter="none" @elseif($heading==='Date Range') data-server-filter="date" data-filter="date" @elseif($heading==='Activities') data-sort="numeric" @endif>{{ $heading }}</th>@endforeach</tr></thead><tbody>@include('admin.partials.table-skeleton-rows',['rowCount'=>10,'columnWidths'=>array_fill(0,count($headings),65)])</tbody></table></div>
</div></div>
@endforeach
</div></div></section></div>
@if($canManage)
<div class="modal fade bm-user-modal" id="monitor-editor" tabindex="-1" aria-labelledby="monitor-title"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
<form action="{{ route('crm.monitor.store') }}" method="POST" data-ajax="off" novalidate>@csrf
<div class="modal-header"><h5 id="monitor-title" class="modal-title">Monitoring Settings</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body"><input type="hidden" name="version" value="0">
<div class="form-group"><label>Scheduled summaries</label><select name="enabled" class="form-control"><option value="0">Disabled</option><option value="1">Enabled</option></select></div>
<div class="form-group"><label>Frequency</label><select name="frequency" class="form-control"><option value="daily">Daily</option><option value="weekly">Weekly</option><option value="monthly">Monthly</option></select></div>
<div class="form-group"><label>Summary provider</label><select name="provider" class="form-control"><option value="0">Local evidence summary</option><option value="1">AI aggregate summary</option></select><small class="text-muted">Only aggregate counts are sent to a configured provider. No notes, contacts or employee identities.</small></div>
<div class="small text-muted">Review indicators never establish misconduct or trigger employee actions.</div><div class="text-danger" role="alert" id="monitor-error"></div></div>
<div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
</form></div></div></div>
@endif
@endsection
@push('script')
<script src="{{ asset('js/blue-multi-directory.js') }}?v=4"></script>
<script src="{{ asset('js/crm-ai-monitoring.js') }}?v=1"></script>
@endpush
