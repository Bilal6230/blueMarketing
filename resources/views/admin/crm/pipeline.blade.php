@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<style>
.crm-pipeline-board{display:flex;gap:12px;overflow:auto;min-height:0;flex:1;padding:12px}
.crm-pipeline-lane{flex:0 0 260px;background:#f3f7fd;border:1px solid #c4d2e3;border-top:3px solid #2563eb;border-radius:7px;padding:10px;overflow:auto}
.crm-pipeline-lane h6{font-size:14px;color:#173a75}
.crm-pipeline-item{background:white;border:1px solid #c4d2e3;border-radius:6px;padding:10px;margin-bottom:8px;font-size:14px}
.crm-pipeline-item[draggable=true]{cursor:grab}
.crm-pipeline-lane.drag-over{outline:2px solid #2563eb;outline-offset:-2px}
#pipeline-editor select.tomselected,#pipeline-editor select.ts-hidden-accessible{position:absolute!important;width:1px!important;height:1px!important;clip:rect(0,0,0,0)!important;overflow:hidden!important;padding:0!important;border:0!important}
#pipeline-editor .ts-wrapper{width:100%!important;background:transparent!important;border:0!important;padding:0!important;height:auto!important;box-shadow:none!important}
#pipeline-editor .ts-control{border:1px solid #ced4da;border-radius:.25rem;min-height:38px;background:white}
#pipeline-editor .ts-wrapper.is-invalid .ts-control,#pipeline-editor select.is-invalid+.ts-wrapper .ts-control{border-color:#dc3545!important}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts">
<div class="content-header px-3"><div class="d-flex align-items-center"><h1>Sales Pipeline</h1><a class="btn btn-outline-primary btn-sm ml-auto" href="{{ route('crm.lead.index') }}">Back to Leads</a></div></div>
<section class="content"><div class="container-fluid"><div class="card bm-account-card">
<div class="card-header d-flex align-items-center"><input id="pipeline-search" class="form-control form-control-sm" style="max-width:240px" placeholder="Search lead name"><button id="pipeline-refresh" class="btn btn-outline-primary btn-sm ml-2">Refresh</button></div>
<div id="pipeline-status" role="status" class="px-3 py-1 text-muted small">Loading opportunities…</div>
<div id="pipeline-board" class="crm-pipeline-board" aria-live="polite" data-url="{{ route('crm.pipeline',[],false) }}" data-list-url="{{ route('crm.pipeline.data',[],false) }}" data-csrf="{{ csrf_token() }}" data-initial="{{ json_encode($initial, JSON_THROW_ON_ERROR) }}">
@foreach([''=>['label'=>'Unclassified']]+$initial['stages'] as $code=>$stage)
<section class="crm-pipeline-lane"><h6>{{ $stage['label'] }}</h6>
@foreach($initial['rows'] as $row)
@if(($row['stage']??'')===$code)
<article class="crm-pipeline-item"><strong>{{ $row['name'] }}</strong><div class="text-muted small">#{{ $row['id'] }} · Value {{ $row['value']??'—' }}</div><div>Probability {{ $row['probability']??'—' }}% · {{ $row['closing_date']??'—' }}</div></article>
@endif
@endforeach
</section>
@endforeach
</div>
<div class="card-footer d-flex align-items-center"><small id="pipeline-count"></small><div class="ml-auto"><button id="pipeline-prev" class="btn btn-default btn-sm">Previous</button> <button id="pipeline-next" class="btn btn-default btn-sm">Next</button></div></div>
</div></div></section></div>
<div class="modal fade" id="pipeline-editor" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
<form novalidate><div class="modal-header"><h5 class="modal-title">Update Opportunity</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
<div class="modal-body">
<div class="form-group"><label>Stage</label><select name="stage" class="form-control"></select></div>
<div class="row"><div class="col-6 form-group"><label>Expected Value</label><input name="value" class="form-control" inputmode="decimal"></div><div class="col-6 form-group"><label>Probability (%)</label><input name="probability" type="number" min="0" max="100" class="form-control"></div></div>
<div class="form-group"><label>Expected Closing Date</label><input type="date" name="closing_date" class="form-control"></div>
<div class="form-group"><label>Reason (required for closure)</label><textarea name="reason" maxlength="1000" class="form-control"></textarea></div>
</div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Close</button><button class="btn btn-primary" type="submit">Save</button></div></form>
</div></div></div>
@endsection
@push('script')
<script src="{{ asset('js/crm-sales-pipeline.js') }}?v=2"></script>
@endpush
