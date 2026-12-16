@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}?v=2">
<style>#crm-billing-page .campaign-tabs{flex:1;min-height:0;display:flex;flex-direction:column}#crm-billing-page .campaign-tabs>.active{display:flex;flex:1;min-height:0;flex-direction:column}#crm-billing-page .bm-account-card{min-height:0}
#crm-billing-editor select.tomselected,#crm-billing-editor select.ts-hidden-accessible{position:absolute!important;width:1px!important;height:1px!important;padding:0!important;margin:0!important;border:0!important;clip:rect(0,0,0,0)!important;overflow:hidden!important}
#crm-billing-editor .ts-wrapper{display:block!important;box-sizing:border-box!important;width:100%!important;max-width:100%!important;min-width:0;flex:1 1 100%!important;background:transparent!important;border:0!important;border-radius:0!important;padding:0!important;margin:0!important;height:auto!important;min-height:0!important;box-shadow:none!important}
#crm-billing-editor .ts-wrapper .ts-control{box-sizing:border-box;width:100%;min-height:calc(2.25rem + 2px);padding:.375rem .75rem;border:1px solid #ced4da;border-radius:.25rem;background:#fff;font-size:1rem;line-height:1.5}
#crm-billing-editor .ts-wrapper.single .ts-control,#crm-billing-editor .ts-wrapper.multi .ts-control{padding-right:2rem;position:relative}
#crm-billing-editor .ts-wrapper .ts-control:after{content:"";position:absolute;right:12px;top:50%;width:0;height:0;border:5px solid transparent;border-top-color:#6c757d;transform:translateY(-25%);pointer-events:none}
#crm-billing-editor .ts-wrapper.focus .ts-control{border-color:#80bdff}
#crm-billing-editor .ts-wrapper .ts-control>input{font:inherit;min-width:1rem}
#crm-billing-editor .ts-wrapper.multi .ts-control>div{margin:2px 4px 2px 0;max-width:100%;white-space:normal;overflow-wrap:anywhere}
#crm-billing-editor .ts-wrapper.disabled .ts-control{background:#e9ecef}
#crm-billing-editor .ts-wrapper.is-invalid .ts-control,#crm-billing-editor select.is-invalid + .ts-wrapper .ts-control{border-color:#dc3545!important}
#crm-billing-editor .ts-dropdown{z-index:1060}
</style>
@endpush


@section('content')
<div id="crm-billing-page" class="content-wrapper bm-modern-accounts bm-user-directory" data-url="{{ route('crm.billing.index',[],false) }}" data-prepare="{{ route('crm.billing.prepare',[],false) }}">
<div class="content-header"><div class="container-fluid d-flex align-items-center"><h1 class="m-0">Recurring Billing</h1><a class="btn btn-outline-primary btn-sm ml-auto" href="{{ route('crm.dashboard') }}">CRM Dashboard</a></div></div>
<section class="content"><div class="container-fluid">
<ul class="nav nav-tabs" role="tablist"><li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#billing-schedules" role="tab">Schedules</a></li><li class="nav-item"><a class="nav-link" data-toggle="tab" href="#billing-history" role="tab">Billing History</a></li></ul>
<div class="tab-content campaign-tabs">
@foreach(['schedules'=>['Customer','Service','Frequency','Fee','Start date','Next due','Status','Actions'],'history'=>['Customer','Service','Period','Due date','Fee','Invoice reference','Status','Paid','Outstanding','Excess','Payment status','Receipts']] as $kind=>$headings)
<div class="tab-pane {{ $kind==='schedules'?'active':'' }}" id="billing-{{ $kind }}" role="tabpanel"><div class="card bm-account-card" data-billing-directory="{{ $kind }}">
<div class="p-2 d-flex align-items-center"><small class="text-muted" data-directory-message>Loading authorized records…</small>@if($kind==='schedules'&&$canManage)<button type="button" class="btn btn-success btn-sm ml-auto" id="billing-new"><i class="fas fa-plus"></i> New Schedule</button>@endif</div>
<div class="table-responsive bm-account-table-wrap"><table class="table table-bordered bm-account-table"><thead><tr>@foreach($headings as $heading)<th @if($heading==='Actions') data-filter="none" @endif>{{ $heading }}</th>@endforeach</tr></thead><tbody>@include('admin.partials.table-skeleton-rows',['rowCount'=>10,'columnWidths'=>array_fill(0,count($headings),65)])</tbody></table></div>
</div></div>
@endforeach
</div></div></section></div>
@if($canManage)
<div class="modal fade bm-user-modal" id="crm-billing-editor" tabindex="-1" aria-labelledby="billing-title"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
<form action="{{ route('crm.billing.store') }}" method="POST" data-ajax="off" novalidate>@csrf
<div class="modal-header"><h5 class="modal-title" id="billing-title">Billing Schedule</h5><button class="close" type="button" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body"><input name="reference" type="hidden"><input name="version" type="hidden" value="0">
<div class="row">
<div class="form-group col-md-6"><label>CRM lead number *</label><input name="lead_id" required type="number" min="1" class="form-control"><small class="text-muted">Authorized Digital Agency customer.</small></div>
<div class="form-group col-md-6"><label>Service *</label><select name="service" required class="form-control"><option value="">Select service</option>@foreach($services as $code=>$option)@if($option['active'])<option value="{{ $code }}">{{ $option['label'] }}</option>@endif @endforeach</select></div>
<div class="form-group col-md-6"><label>Frequency *</label><select name="frequency" class="form-control">@foreach(\App\Support\Crm\RecurringBilling::FREQUENCIES as $code=>$months)<option value="{{ $code }}">{{ ucfirst($code) }}</option>@endforeach</select></div>
<div class="form-group col-md-6"><label>Fee *</label><input name="fee" required inputmode="decimal" class="form-control"></div>
<div class="form-group col-md-6"><label>Start date *</label><input name="start_date" required type="date" class="form-control"></div>
<div class="form-group col-md-6"><label>Status</label><select name="status" class="form-control"><option value="paused">Paused</option><option value="active">Active</option><option value="ended">Ended</option></select></div>
</div><small class="text-muted">Due periods use the existing Sales Voucher approval and posting workflow. Configure service accounts in Financial Account Mapping first.</small><div class="text-danger" role="alert" id="billing-error"></div></div>
<div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
</form></div></div></div>
@endif
@endsection
@push('script')
<script src="{{ asset('js/blue-multi-directory.js') }}?v=3"></script>
<script src="{{ asset('js/crm-recurring-billing.js') }}?v=3"></script>
@endpush
