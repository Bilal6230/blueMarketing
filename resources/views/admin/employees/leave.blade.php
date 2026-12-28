@extends('admin.layouts.master')
@section('content')
<div class="content-wrapper bm-employee-workspace">
<section class="content-header"><div class="container-fluid"><h1 class="h5">Employee Leave Requests</h1></div></section>
<section class="content"><div class="container-fluid" data-ajax-panel="employee-leave-panel">
@if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
@if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
@if($canRequest)
<div class="card"><div class="card-header d-flex justify-content-between align-items-center"><strong>New leave request</strong><button type="button" class="btn btn-sm btn-outline-primary" data-toggle="collapse" data-target="#leave-editor">Request leave</button></div>
<div class="card-body collapse" id="leave-editor"><form method="POST" action="{{ route('employee-leave.store') }}" novalidate data-shared-confirm="Submit this leave request?">@csrf
<div class="form-row"><div class="form-group col-md-3"><label>From</label><input type="date" class="form-control" name="from" required></div><div class="form-group col-md-3"><label>To</label><input type="date" class="form-control" name="to" required></div><div class="form-group col-md-3"><label>Type</label><select class="form-control" name="kind" required><option value="full_day">Full day</option><option value="half_day">Half day</option><option value="short_leave">Short leave</option></select></div><div class="form-group col-md-12"><label>Reason</label><textarea class="form-control" name="reason" maxlength="500" required rows="2"></textarea></div></div>
<button class="btn btn-primary">Submit for approval</button></form></div></div>
@endif
<div class="card"><div class="card-header"><form method="GET" action="{{ route('employee-leave.index') }}" class="form-inline"><strong class="mr-3">Leave history</strong><label class="mr-2">Status</label><select name="status" class="form-control form-control-sm mr-2"><option value="">All</option>@foreach(['pending','approved','rejected'] as $option)<option value="{{ $option }}" @selected($status===$option)>{{ ucfirst($option) }}</option>@endforeach</select><button class="btn btn-primary btn-sm">Filter</button></form></div><div class="card-body table-responsive p-0" style="max-height:60vh;overflow:auto"><table class="table table-sm table-bordered bm-table mb-0"><thead class="thead-light" style="position:sticky;top:0"><tr><th>Employee</th><th>Dates / type</th><th>Reason</th><th>Status</th><th>Decision</th>@if($canReview)<th>Action</th>@endif</tr></thead><tbody>
@forelse($rows as $row) @php($d=$row->new_values)
<tr><td>{{ $row->submittedBy?->name??'Employee' }}</td><td>{{ $d['from'] }} @if($d['from']!==$d['to'])– {{ $d['to'] }}@endif<br>{{ ucfirst(str_replace('_',' ',$d['kind'])) }}</td><td>{{ $d['reason'] }}</td><td><span class="badge badge-{{ $row->status==='approved'?'success':($row->status==='rejected'?'danger':'warning') }}">{{ ucfirst($row->status) }}</span></td><td>{{ $row->approvedBy?->name??'—' }}<br><small>{{ $row->remarks }}</small></td>
@if($canReview)<td>@if($row->status==='pending' && (int)$row->submitted_by!==(int)auth()->id())
<details><summary class="text-primary">Review request</summary><form method="POST" action="{{ route('employee-leave.decide',$row->id) }}" novalidate data-shared-confirm="Record leave decision?">@csrf<label>Decision</label><select name="decision" class="form-control form-control-sm" required><option value="approved">Approve</option><option value="rejected">Reject</option></select><label>Reason</label><input name="reason" maxlength="500" class="form-control form-control-sm" required><button class="btn btn-primary btn-sm mt-1">Save</button></form></details>@else — @endif</td>@endif</tr>
@empty<tr><td colspan="{{ $canReview?6:5 }}" class="text-center text-muted p-3">No leave requests.</td></tr>@endforelse
</tbody></table></div><div class="card-footer">{{ $rows->links() }}</div></div>
</div></section></div>
@endsection
@push('script')
<script>
$(function(){if($.blueModuleSync)$.blueModuleSync.register('employee-leave',function(){return $.ajax({url:location.href,dataType:'html'}).done(function(html){if(!ready())return;var $fresh=$(html).find('[data-ajax-panel="employee-leave-panel"]').first();if($fresh.length)$('[data-ajax-panel="employee-leave-panel"]').replaceWith($fresh);});},ready,{topics:['attendance']});
function ready(){return !$('[data-ajax-panel="employee-leave-panel"] :input:focus,.swal2-container:visible').length&&!$('[data-ajax-panel="employee-leave-panel"] details[open],#leave-editor.show').length;}});
</script>
@endpush
