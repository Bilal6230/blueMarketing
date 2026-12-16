@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}?v=2">
<style>#crm-automation-page .campaign-tabs{flex:1;min-height:0;display:flex;flex-direction:column}#crm-automation-page .campaign-tabs>.active{display:flex;flex:1;min-height:0;flex-direction:column}#crm-automation-page .bm-account-card{min-height:0}
#crm-automation-editor select.tomselected,#crm-automation-editor select.ts-hidden-accessible{position:absolute!important;width:1px!important;height:1px!important;padding:0!important;margin:0!important;border:0!important;clip:rect(0,0,0,0)!important;overflow:hidden!important}
#crm-automation-editor .ts-wrapper{display:block!important;box-sizing:border-box!important;width:100%!important;max-width:100%!important;min-width:0;flex:1 1 100%!important;background:transparent!important;border:0!important;border-radius:0!important;padding:0!important;margin:0!important;height:auto!important;min-height:0!important;box-shadow:none!important}
#crm-automation-editor .ts-wrapper .ts-control{box-sizing:border-box;width:100%;min-height:calc(2.25rem + 2px);padding:.375rem .75rem;border:1px solid #ced4da;border-radius:.25rem;background:#fff;font-size:1rem;line-height:1.5}
#crm-automation-editor .ts-wrapper.single .ts-control,#crm-automation-editor .ts-wrapper.multi .ts-control{padding-right:2rem;position:relative}
#crm-automation-editor .ts-wrapper .ts-control:after{content:"";position:absolute;right:12px;top:50%;width:0;height:0;border:5px solid transparent;border-top-color:#6c757d;transform:translateY(-25%);pointer-events:none}
#crm-automation-editor .ts-wrapper.focus .ts-control{border-color:#80bdff}
#crm-automation-editor .ts-wrapper .ts-control>input{font:inherit;min-width:1rem}
#crm-automation-editor .ts-wrapper.multi .ts-control>div{margin:2px 4px 2px 0;max-width:100%;white-space:normal;overflow-wrap:anywhere}
#crm-automation-editor .ts-wrapper.disabled .ts-control{background:#e9ecef}
#crm-automation-editor .ts-wrapper.is-invalid .ts-control,#crm-automation-editor select.is-invalid + .ts-wrapper .ts-control{border-color:#dc3545!important}
#crm-automation-editor .ts-dropdown{z-index:1060}
</style>
@endpush

@section('content')
<div id="crm-automation-page" class="content-wrapper bm-modern-accounts bm-user-directory" data-url="{{ route('crm.automation.index',[],false) }}" data-test="{{ route('crm.automation.test',[],false) }}">
<div class="content-header"><div class="container-fluid d-flex align-items-center"><h1 class="m-0">CRM Automation</h1><a class="btn btn-outline-primary btn-sm ml-auto" href="{{ route('crm.dashboard') }}">CRM Dashboard</a></div></div>
<section class="content"><div class="container-fluid">
<ul class="nav nav-tabs" role="tablist"><li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#rules-pane" role="tab">Rules</a></li><li class="nav-item"><a class="nav-link" data-toggle="tab" href="#history-pane" role="tab">Execution History</a></li></ul>
<div class="tab-content campaign-tabs">
@foreach(['rules'=>['Name','Trigger','Condition','Recipient','Action','Status','Actions'],'history'=>['Rule','Trigger','Result','Date','Message']] as $kind=>$headings)
<div class="tab-pane {{ $kind==='rules'?'active':'' }}" id="{{ $kind }}-pane" role="tabpanel"><div class="card bm-account-card" data-automation-directory="{{ $kind }}">
<div class="p-2 d-flex align-items-center"><small class="text-muted" data-directory-message>Loading authorized records…</small>@if($kind==='rules')<button type="button" class="btn btn-success btn-sm ml-auto" id="automation-new"><i class="fas fa-plus"></i> New Rule</button>@endif</div>
<div class="table-responsive bm-account-table-wrap"><table class="table table-bordered bm-account-table"><thead><tr>@foreach($headings as $heading)<th @if($heading==='Actions') data-filter="none" @endif>{{ $heading }}</th>@endforeach</tr></thead><tbody>@include('admin.partials.table-skeleton-rows',['rowCount'=>10,'columnWidths'=>array_fill(0,count($headings),65)])</tbody></table></div>
</div></div>
@endforeach
</div></div></section></div>
<div class="modal fade bm-user-modal" id="crm-automation-editor" tabindex="-1" aria-labelledby="automation-title"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
<form action="{{ route('crm.automation.store') }}" method="POST" data-ajax="off" novalidate>@csrf
<div class="modal-header"><h5 class="modal-title" id="automation-title">Automation Rule</h5><button class="close" type="button" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body"><input name="reference" type="hidden"><input name="version" type="hidden" value="0"><input name="action" type="hidden" value="internal_notification">
<div class="row"><div class="form-group col-md-8"><label>Name *</label><input name="name" required maxlength="120" class="form-control"></div>
<div class="form-group col-md-4"><label>Status</label><select name="enabled" class="form-control"><option value="0">Disabled</option><option value="1">Enabled</option></select></div>
<div class="form-group col-md-6"><label>Trigger *</label><select name="trigger" required class="form-control">@foreach(\App\Support\Crm\Automation::TRIGGERS as $code=>$label)<option value="{{ $code }}">{{ $label }}</option>@endforeach</select></div>
<div class="form-group col-md-6"><label>Condition</label><select name="condition" class="form-control">@foreach(\App\Support\Crm\Automation::CONDITIONS as $code=>$label)<option value="{{ $code }}">{{ $label }}</option>@endforeach</select></div>
<div class="form-group col-md-6" id="automation-condition-value"><label>Condition value *</label><select name="condition_value" class="form-control"><option value="">Select value</option>@foreach(['source','business_type','priority'] as $key)@foreach($catalog[$key]??[] as $code=>$option)<option data-condition="{{ $key }}" value="{{ $code }}">{{ $option['label'] }}</option>@endforeach @endforeach</select></div>
<div class="form-group col-md-6"><label>Recipient *</label><select name="recipient" class="form-control">@foreach(\App\Support\Crm\Automation::RECIPIENTS as $code=>$label)<option value="{{ $code }}">{{ $label }}</option>@endforeach</select></div>
<div class="form-group col-12"><label>Action</label><div class="form-control bg-light">Internal notification</div></div>
<div class="form-group col-12"><label>Notification template *</label><textarea name="template" required maxlength="500" rows="3" class="form-control"></textarea><small class="text-muted">Internal staff only. Do not include confidential customer data.</small></div>
</div><div id="automation-test-result" role="status" class="small text-muted"></div></div>
<div class="modal-footer"><button type="button" class="btn btn-outline-primary mr-auto" id="automation-test">Test Rule</button><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
</form></div></div></div>
@endsection
@push('script')
<script src="{{ asset('js/blue-multi-directory.js') }}?v=3"></script>
<script src="{{ asset('js/crm-automation.js') }}?v=1"></script>
@endpush
