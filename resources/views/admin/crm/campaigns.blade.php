@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}?v=2">
<style>#crm-campaign-page .campaign-tabs{flex:1;min-height:0;display:flex;flex-direction:column}#crm-campaign-page .campaign-tabs>.active{display:flex;flex:1;min-height:0;flex-direction:column}#crm-campaign-page .bm-account-card{min-height:0}</style>
@endpush
@section('content')
<div id="crm-campaign-page" class="content-wrapper bm-modern-accounts bm-user-directory" data-url="{{ route('crm.campaigns.index',[],false) }}" data-manage="{{ $canManage?1:0 }}">
<div class="content-header"><div class="container-fluid d-flex align-items-center"><h1 class="m-0">Campaigns &amp; Segmentation</h1><a class="btn btn-outline-primary btn-sm ml-auto" href="{{ route('crm.dashboard') }}">CRM Dashboard</a></div></div>
<section class="content"><div class="container-fluid">
<ul class="nav nav-tabs" role="tablist"><li class="nav-item"><a class="nav-link active" data-toggle="tab" href="#campaign-pane" role="tab">Campaigns</a></li><li class="nav-item"><a class="nav-link" data-toggle="tab" href="#segment-pane" role="tab">Segmentation</a></li></ul>
<div class="tab-content campaign-tabs">
@foreach(['campaign'=>['Code','Name','Platform','Source','Manager','Start date','End date','Status',...($canManage?['Budget','Spend']:[]),'Target','Linked leads','Closed Won','Actions'],'segment'=>['Code','Name','Criteria','Tags','Matching leads','Actions']] as $kind=>$headings)
<div id="{{ $kind }}-pane" class="tab-pane {{ $kind==='campaign'?'active':'' }}" role="tabpanel">
<div class="card bm-account-card" data-campaign-directory="{{ $kind }}">
<div class="p-2 d-flex align-items-center"><small class="text-muted" data-directory-message>Loading authorized records…</small>@if($canManage)<button type="button" class="btn btn-success btn-sm ml-auto" data-new-kind="{{ $kind }}"><i class="fas fa-plus"></i> {{ $kind==='campaign'?'New Campaign':'New Segment' }}</button>@endif</div>
<div class="table-responsive bm-account-table-wrap"><table class="table table-bordered bm-account-table"><thead><tr>@foreach($headings as $heading)<th @if($heading==='Actions') data-filter="none" @elseif(in_array($heading,['Budget','Spend','Target','Linked leads','Closed Won','Matching leads'])) data-sort="numeric" @endif>{{ $heading }}</th>@endforeach</tr></thead><tbody>@include('admin.partials.table-skeleton-rows',['rowCount'=>10,'columnWidths'=>array_fill(0,count($headings),65)])</tbody></table></div>
</div></div>
@endforeach
</div></div></section></div>
@if($canManage)
<div class="modal fade bm-user-modal" id="crm-campaign-editor" tabindex="-1" aria-labelledby="crm-campaign-title"><div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
<form action="{{ route('crm.campaigns.store') }}" method="POST" data-ajax="off" novalidate>@csrf
<div class="modal-header"><h5 class="modal-title" id="crm-campaign-title">Configuration</h5><button class="close" type="button" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body"><input type="hidden" name="kind"><input type="hidden" name="version" value="0">
<div class="row"><div class="form-group col-md-6" data-kind="campaign"><label>Existing campaign code *</label><select name="campaign_code" class="form-control">@foreach($catalog['campaign'] as $code=>$option)<option value="{{ $code }}">{{ $option['label'] }} ({{ $code }})</option>@endforeach</select><small class="text-muted">Create new codes in the existing CRM catalog.</small></div>
<div class="form-group col-md-6" data-kind="segment"><label>Segment code *</label><input name="segment_code" pattern="[a-z][a-z0-9_]{0,39}" maxlength="40" class="form-control"></div>
<div class="form-group col-md-6"><label>Name *</label><input name="name" required maxlength="120" class="form-control"></div>
<div class="form-group col-md-6" data-kind="campaign"><label>Platform *</label><input name="platform" required maxlength="100" class="form-control"></div>
<div class="form-group col-md-6" data-kind="campaign"><label>Source *</label><select name="source" required class="form-control">@foreach($catalog['source'] as $code=>$option)@if($option['active'])<option value="{{ $code }}">{{ $option['label'] }}</option>@endif @endforeach</select></div>
<div class="form-group col-md-6" data-kind="campaign"><label>Manager</label><select name="manager_id" class="form-control"><option value="">Unassigned</option>@foreach($employees as $employee)<option value="{{ $employee->id }}">{{ $employee->name }}</option>@endforeach</select></div>
<div class="form-group col-md-6" data-kind="campaign"><label>Status *</label><select name="status" required class="form-control">@foreach(\App\Support\Crm\Campaigns::STATES as $state)<option value="{{ $state }}">{{ ucfirst($state) }}</option>@endforeach</select></div>
@foreach(['start_date'=>'Start date','end_date'=>'End date'] as $key=>$label)<div class="form-group col-md-6" data-kind="campaign"><label>{{ $label }}</label><input type="date" name="{{ $key }}" class="form-control" @if($key==='start_date') required @endif></div>@endforeach
@foreach(['budget'=>'Budget','spend'=>'Actual spend','target'=>'Lead target'] as $key=>$label)<div class="form-group col-md-4" data-kind="campaign"><label>{{ $label }}</label><input name="{{ $key }}" class="form-control" inputmode="decimal" value="0" required></div>@endforeach
<div class="form-group col-12" data-kind="campaign"><label>Audience description</label><textarea name="audience" maxlength="500" class="form-control"></textarea></div>
@foreach(['crm_business_type'=>'business_type','crm_source'=>'source','crm_category'=>'category','crm_product'=>'product','crm_campaign'=>'campaign','crm_priority'=>'priority','crm_stage'=>'stage'] as $field=>$catalogKey)
<div class="form-group col-md-6" data-kind="segment"><label>{{ ucwords(str_replace('_',' ',$catalogKey)) }}</label><select multiple data-criterion="{{ $field }}" class="form-control">@foreach($catalog[$catalogKey] as $code=>$option)<option value="{{ $code }}">{{ $option['label'] }}</option>@endforeach</select></div>
@endforeach
<div class="form-group col-12" data-kind="segment"><label>Cities (comma separated)</label><input data-city class="form-control" maxlength="500"></div>
<div class="form-group col-12" data-kind="segment"><label>Group tags (comma separated)</label><input name="tags" maxlength="500" class="form-control"><small class="text-muted">Tags label the saved segment; no customer data is changed.</small></div>
</div></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
</form></div></div></div>
@endif
@endsection
@push('script')
<script src="{{ asset('js/blue-multi-directory.js') }}?v=3"></script>
<script src="{{ asset('js/crm-campaigns.js') }}?v=1"></script>
@endpush
