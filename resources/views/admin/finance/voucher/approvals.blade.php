@extends('admin.layouts.master')
@section('title','Voucher Approval Dashboard')
@section('content')
<style>
.vap-page{padding:12px;background:#f0f5fb;min-height:calc(100vh - 125px)}
.vap-heading{background:#e9f7ed;border-bottom:2px solid var(--bm-success);border-radius:7px;padding:12px 15px;margin-bottom:12px}
.vap-heading h4{font-size:var(--bm-font-lg);color:#087840;font-weight:700;margin:0}
.vap-card{border:1px solid #c2e3ce;border-top:3px solid var(--bm-success);border-radius:10px;background:#fff;margin-bottom:12px;overflow:hidden}
.vap-card-head{padding:10px 13px;border-bottom:1px solid #dcebe1;display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:8px}
.vap-table-wrap{max-height:46vh;overflow:auto}
.vap-table{margin:0}
.vap-table thead th{background:var(--bm-panel-tint);position:sticky;top:0;z-index:1;border-bottom:2px solid var(--bm-success);white-space:nowrap}
.vap-table td{vertical-align:middle;white-space:nowrap}
.vap-table tbody tr:nth-child(even){background:#f6fbf8}
.vap-card-footer{padding:9px 13px;border-top:1px solid #edf2ee}
.vap-table th:last-child{width:75px;min-width:75px;text-align:center}
.vap-modal .modal-header{background:#e9f7ed;border-bottom:2px solid var(--bm-success)}
.vap-modal .modal-title{color:#087840;font-weight:700}
.vap-event{font-size:var(--bm-font-sm);padding:4px 7px;border-left:2px solid #abd9bb;margin:3px 0;background:#f7faf8;white-space:normal}
.vap-status{display:inline-block;min-width:65px;border-radius:4px;text-align:center;padding:3px 7px;font-size:var(--bm-font-xs);font-weight:700}
.vap-status.pending{background:#fef3d3;color:#775400}
.vap-status.approved{background:#dcf4e5;color:#076235}
.vap-status.rejected{background:#fee5e7;color:#9c1c2d}
.vap-detail-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px 18px}
.vap-detail-grid>div{display:flex;gap:8px;min-width:0;font-size:var(--bm-font-md);border-bottom:1px solid #edf1f4;padding:5px 0}
.vap-detail-grid strong{min-width:130px}.vap-detail-grid span{overflow-wrap:anywhere}
.vap-detail-wide{grid-column:1/-1}
.vap-lines th{background:#eaf4fc}
.vap-voucher-no{white-space:nowrap;font-weight:700;color:#087840}
@media(max-width:650px){.vap-detail-grid{grid-template-columns:1fr}}
.vap-error{color:#c52a39;font-size:var(--bm-font-sm)}
.vap-alert{position:fixed;top:78px;right:20px;max-width:420px;z-index:2200;display:none}
.swal2-container{z-index:20000!important}
</style>
<div class="content-wrapper bm-ui vap-page">
 <div class="container-fluid">
  <div class="vap-heading bm-page-heading d-flex justify-content-between align-items-center flex-wrap">
   <div><h4>Voucher Approval Dashboard</h4><small class="text-muted">Project #{{ (int)getSelectedTown() }} · CR, CP, CCR, CDR, BOR, BOP, JV &amp; SV approvals · {{ \App\Services\Finance\VoucherApproverAccess::isSuperAdmin(auth()->user()) ? 'Super Admin: all project requests' : 'Assigned requests only' }}</small></div>
   <a href="{{ route('finance.voucher-settings.index') }}" class="btn btn-outline-success btn-sm"><i class="fas fa-cog mr-1"></i> Voucher Settings</a>
  </div>
  <div class="alert alert-info small mb-3">
   New vouchers with approval ON remain inactive until the assigned approver or a Super Admin explicitly approves.
   Rejected vouchers remain inactive. Existing voucher posting checks, project isolation and approval history are retained.
  </div>
  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

  <div class="vap-card bm-card">
   <div class="vap-card-head"><strong>Pending Approval Queue</strong>
    <div><span class="badge badge-warning mr-2">{{ $queue->total() }} Pending</span>
     <button class="btn btn-sm btn-outline-secondary vap-refresh" type="button">Refresh</button>
    </div>
   </div>
   <div class="table-responsive vap-table-wrap">
    <table id="vap-queue-table" class="table bm-table table-sm table-bordered table-hover vap-table">
     <thead><tr><th>#</th><th>Submitted</th><th>Voucher No</th><th>Submitted By</th><th>Assigned Approver</th><th>Status</th><th>Reason for Revision / Edit</th><th>Actions</th></tr></thead>
     <tbody>
     @if(request()->ajax())
     @forelse($queue as $item)
      <tr id="vap-row-{{ $item->id }}">
       <td>{{ $item->id }}</td>
       <td>{{ $item->created_at?->format('d-M-Y H:i') }}</td>
       <td class="vap-voucher-no">{{ $voucherDetails[$item->id]['number'] ?? '—' }}</td>
       <td>{{ $item->submitter?->name ?? 'User #'.$item->submitted_by }}</td>
       <td>{{ $item->assignedApprover?->name ?? 'User #'.$item->assigned_approver_id }}</td>
       <td><span class="vap-status pending">Pending</span></td>
       @php
          $revisionEvent = $item->events->reverse()->first(fn($event) => in_array($event->event, ['revision_from_approved','revision_from_rejected','resubmitted','legacy_cash_correction','same_source_edit'], true));
          $revisionData = $revisionEvent ? json_decode((string)$revisionEvent->remarks, true) : null;
          $revisionReason = is_array($revisionData) ? ($revisionData['revision_reason'] ?? null) : null;
       @endphp
       <td style="min-width:180px;max-width:330px;white-space:normal">{{ $revisionReason ?: '—' }}</td>
       <td class="blue-actions-cell">
         @if(\App\Services\Finance\VoucherApproverAccess::mayDecide(auth()->user(),(int)$item->project_id,(int)$item->assigned_approver_id,(int)$item->submitted_by))
          <button type="button" class="btn btn-sm btn-outline-success vap-decision"
           data-url="{{ route('finance.daily-vouchers.approvals.decide',[$item,'approve']) }}"
           data-action="approve" data-id="{{ $item->id }}" data-type="{{ $item->voucher_type }}"
           data-source="{{ $voucherDetails[$item->id]['number'] ?? '—' }}">Approve</button>
          <button type="button" class="btn btn-sm btn-outline-danger vap-decision"
           data-url="{{ route('finance.daily-vouchers.approvals.decide',[$item,'reject']) }}"
           data-action="reject" data-id="{{ $item->id }}" data-type="{{ $item->voucher_type }}"
           data-source="{{ $voucherDetails[$item->id]['number'] ?? '—' }}">Reject</button>
         @endif
         <button type="button" class="btn btn-sm btn-outline-secondary vap-history" data-target="#vap-events-{{ $item->id }}">Details / History</button>
        <div id="vap-events-{{ $item->id }}" class="d-none">
         @include('admin.finance.voucher.partials.approval_detail', ['item'=>$item])
        </div>
       </td>
      </tr>
     @empty
      <tr><td colspan="8" class="text-center text-muted py-4">No pending voucher approvals.</td></tr>
     @endforelse
     @else
      @include('admin.partials.table-skeleton-rows', ['rowCount'=>10,'columnWidths'=>[45,70,80,85,85,60,95,70]])
     @endif
     </tbody>
    </table>
   </div>
   <div class="vap-card-footer">{{ $queue->links() }}</div>
  </div>

  <div class="vap-card bm-card">
   <div class="vap-card-head"><strong>Recent Approval History</strong><span class="text-muted small">Last 50 decisions · Read-only</span></div>
   <div class="table-responsive vap-table-wrap"><table id="vap-history-table" class="table bm-table table-sm table-bordered table-hover vap-table">
    <thead><tr><th>Decided At</th><th>Voucher No</th><th>Submitted By</th><th>Decision</th><th>Assigned Approver</th><th>Rejection Reason</th><th>Revision / Edit Reason</th><th>Audit</th></tr></thead>
    <tbody>
     @if(request()->ajax())
     @forelse($history as $item)
      <tr>
       <td>{{ $item->decided_at?->format('d-M-Y H:i:s') }}</td>
       <td class="vap-voucher-no">{{ $voucherDetails[$item->id]['number'] ?? '—' }}</td>
       <td>{{ $item->submitter?->name ?? 'User #'.$item->submitted_by }}</td>
       @php
          $latestEdit = $editDecisions[$item->id] ?? null;
          $editRejected = $latestEdit && $latestEdit->status === 'rejected';
       @endphp
       <td>
        @if($editRejected)
         <span class="vap-status rejected">Edit Rejected</span>
         <small class="text-muted d-block">Original {{ ucfirst($item->status) }}</small>
        @elseif($latestEdit && $latestEdit->status === 'applied')
         <span class="vap-status approved">Edit Approved</span>
        @else
         <span class="vap-status {{ $item->status }}">{{ ucfirst($item->status) }}</span>
        @endif
       </td>
       <td>{{ $item->assignedApprover?->name ?? 'User #'.$item->assigned_approver_id }}</td>
       <td style="max-width:280px;white-space:normal">{{ $item->rejection_reason ?: '—' }}</td>
       @php
          $historyEvent = $item->events->reverse()->first(fn($event) => in_array($event->event, ['revision_from_approved','revision_from_rejected','resubmitted','legacy_cash_correction','same_source_edit'], true));
          $historyData = $historyEvent ? json_decode((string)$historyEvent->remarks, true) : null;
       @endphp
       <td style="max-width:280px;white-space:normal">{{ is_array($historyData) ? ($historyData['revision_reason'] ?? '—') : '—' }}</td>
       <td class="blue-actions-cell">
        <button type="button" class="btn btn-outline-secondary btn-sm vap-history" data-target="#vap-events-{{ $item->id }}">Details / History</button>
        <div id="vap-events-{{ $item->id }}" class="d-none">
         @include('admin.finance.voucher.partials.approval_detail', ['item'=>$item])
        </div>
       </td>
      </tr>
     @empty
      <tr><td colspan="8" class="text-muted text-center py-4">No completed decisions yet.</td></tr>
     @endforelse
     @else
      @include('admin.partials.table-skeleton-rows', ['rowCount'=>10,'columnWidths'=>[70,85,85,70,85,95,95,70]])
     @endif
    </tbody>
   </table></div>
  </div>
 </div>
</div>
<div class="modal fade vap-modal" id="vap-decision-modal" tabindex="-1" aria-hidden="true" role="dialog">
 <div class="modal-dialog modal-dialog-centered" role="document"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="vap-decision-title">Approval Decision</h5>
   <button class="close" type="button" data-dismiss="modal" aria-label="Close"><span>&times;</span></button></div>
  <form id="vap-decision-form">@csrf
   <div class="modal-body">
    <p class="mb-2" id="vap-source"></p>
    <div id="vap-decision-note" class="alert alert-warning small"></div>
    <div class="form-group" id="vap-reason-group">
     <label for="vap-reason">Rejection Reason *</label>
     <textarea class="form-control" id="vap-reason" name="reason" rows="3" maxlength="1000" placeholder="Minimum 2 characters"></textarea>
     <small class="vap-error" id="vap-reason-error" role="alert"></small>
    </div>
    <small class="text-muted">Only the assigned approver can act. Decisions and actor/time are recorded in audit history.</small>
   </div>
   <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancel</button>
    <button type="submit" class="btn btn-success" id="vap-submit">Confirm Decision</button></div>
  </form>
 </div></div>
</div>
<div class="modal fade vap-modal" id="vap-history-modal" tabindex="-1" aria-hidden="true" role="dialog">
 <div class="modal-dialog modal-dialog-centered modal-xl" role="document"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title">Voucher Details &amp; Approval History</h5><button class="close" type="button" data-dismiss="modal" aria-label="Close"><span>&times;</span></button></div>
  <div class="modal-body"><div id="vap-history-content"></div></div>
  <div class="modal-footer"><button class="btn btn-outline-secondary" type="button" data-dismiss="modal">Close</button></div>
 </div></div>
</div>
<div class="alert vap-alert" id="vap-alert" role="status"></div>
@endsection
@push('script')
<script>
$(function(){
 'use strict';
 var selected=null,busy=false,refreshSequence=0,initialLoad=true;
 $.blueActionMenu.enhance($('.vap-table td.blue-actions-cell'));
 function toast(msg,failed){
  if($.blueUiFeedback)$.blueUiFeedback.notify(failed?'error':'success',msg,failed?'Action failed':undefined);
  else $('#vap-alert').removeClass('alert-success alert-danger').addClass(failed?'alert-danger':'alert-success').text(msg).show();
 }
 function refreshApprovalPage(url,allowPrevious){
  var sequence=++refreshSequence,target=url||window.location.href;
  var $queue=$('#vap-queue-table'),$history=$('#vap-history-table');
  var stopQueue=$.blueTableSkeleton.begin($queue.find('tbody'),{rows:10,columns:8,directory:true});
  var stopHistory=$.blueTableSkeleton.begin($history.find('tbody'),{rows:10,columns:8,directory:true});
  return $.ajax({url:target,method:'GET',dataType:'html',cache:false,headers:{Accept:'text/html','X-Requested-With':'XMLHttpRequest'}})
   .done(function(html){
    if(sequence!==refreshSequence){stopQueue();stopHistory();return;}
    var $page=$('<div>').append($.parseHTML(html,document,false));
    var $sourceQueue=$page.find('#vap-queue-table tbody'),$sourceHistory=$page.find('#vap-history-table tbody');
    if(!$sourceQueue.length||!$sourceHistory.length){stopQueue();stopHistory();toast('Unable to refresh voucher approvals.',true);return;}
    var parsed=new URL(target,window.location.href),activePage=Number(parsed.searchParams.get('page')||1);
    if(allowPrevious!==false&&activePage>1&&$sourceQueue.find('td[colspan]').length){
     stopQueue();stopHistory();parsed.searchParams.set('page',String(activePage-1));refreshApprovalPage(parsed.toString(),false);return;
    }
    $queue.find('tbody').empty().append($sourceQueue.children().clone());
    $history.find('tbody').empty().append($sourceHistory.children().clone());
    var $sourceCard=$page.find('#vap-queue-table').closest('.vap-card');
    $queue.closest('.vap-card').find('.vap-card-head .badge').first().text($sourceCard.find('.vap-card-head .badge').first().text());
    $queue.closest('.vap-card').find('.vap-card-footer').html($sourceCard.find('.vap-card-footer').html());
    $.blueActionMenu.enhance($('.vap-table td.blue-actions-cell'));
    stopQueue();stopHistory();
    if(target!==window.location.href)window.history.pushState({},'',target);
    initialLoad=false;
   }).fail(function(){
    if(sequence!==refreshSequence){stopQueue();stopHistory();return;}
    stopQueue();stopHistory();
    if(initialLoad){
     $queue.find('tbody').html('<tr><td colspan="8" class="text-center text-danger py-4">Unable to load voucher approvals. Use Refresh to try again.</td></tr>');
     $history.find('tbody').html('<tr><td colspan="8" class="text-center text-danger py-4">Unable to load approval history.</td></tr>');
    }
    toast('Unable to refresh voucher approvals.',true);
   });
 }
 $('.vap-page').on('click','.vap-history',function(){
  var $template=$($(this).attr('data-target'));
  var $content=$('#vap-history-content').empty();
  if(!$template.length||!$template.children().length){
   $('<p>').addClass('text-muted').text('No history available.').appendTo($content);
  }else $template.children().clone().removeClass('d-none').appendTo($content);
  $('#vap-history-modal').modal('show');
 });
 $('.vap-page').on('click','.vap-decision',function(){
  var $b=$(this);
  selected={url:$b.attr('data-url'),type:$b.attr('data-type'),
   action:$b.attr('data-action'),source:$b.attr('data-source'),id:$b.attr('data-id')};
  $('#vap-source').text(selected.source);
  $('#vap-reason-error').text('');
  if($.blueValidationFeedback)$.blueValidationFeedback.clearField($('#vap-reason'));
  $('#vap-reason').val('');
  $('#vap-reason-group').toggle(selected.action==='reject');
  $('#vap-decision-title').text(selected.action==='approve'?'Approve Voucher':'Reject Voucher');
  $('#vap-decision-note').text(selected.action==='approve'
   ?'Approval will activate the existing guarded voucher posting. This action cannot be repeated.'
   :'Rejecting will keep the voucher posting inactive. A reason is mandatory.');
  $('#vap-submit').toggleClass('btn-success',selected.action==='approve')
   .toggleClass('btn-danger',selected.action==='reject').text(selected.action==='approve'?'Approve & Post':'Reject Voucher');
  $('#vap-decision-modal').modal('show');
 });
 $('#vap-decision-form').on('submit',function(e){
  e.preventDefault();if(busy||!selected)return;
  var $form=$(this),$reason=$('#vap-reason'),reason=$.trim($reason.val());
  if(selected.action==='reject'&&reason.length<2){
   var validationMessage='Provide a rejection reason with at least 2 characters.';
   $('#vap-reason-error').text(validationMessage);
   $.blueValidationFeedback.showErrors($form,{reason:validationMessage});
   $.blueUiFeedback.notify('error',validationMessage,'Validation failed');return;
  }
  $('#vap-reason-error').text('');
  if(!$.blueUiFeedback||!$.blueUiFeedback.available()){toast('Confirmation dialog unavailable.',true);return;}
  busy=true;var $submit=$('#vap-submit').prop('disabled',true);
  $.blueUiFeedback.confirm({icon:'warning',
   title:selected.action==='approve'?'Confirm Voucher Approval?':'Confirm Voucher Rejection?',
   text:selected.action==='approve'
    ?'This will activate the selected voucher under the existing guarded approval workflow.'
    :'This will reject the voucher; posting remains inactive.',
   confirmText:selected.action==='approve'?'Yes, Approve':'Yes, Reject',
   cancelText:'Cancel',confirmButtonColor:selected.action==='approve'?'#168348':'#bd293b'
  }).then(function(confirmed){
   if(!confirmed){busy=false;$submit.prop('disabled',false);return;}
   $.ajax({url:selected.url,method:'POST',data:{_token:$form.find('[name=_token]').val(),reason:reason},
    dataType:'json',headers:{Accept:'application/json'}})
    .done(function(response){
     $('#vap-decision-modal').modal('hide');
     $.blueUiFeedback.notify('success',response.message||'Voucher decision recorded.');
     refreshApprovalPage(window.location.href);
    }).fail(function(xhr){
     var message='Unable to process voucher.';
     if(xhr.responseJSON&&xhr.responseJSON.errors&&xhr.responseJSON.errors.reason){
      message=xhr.responseJSON.errors.reason[0]||message;$('#vap-reason-error').text(message);
     }
     $.blueUiFeedback.failure($form,xhr,message);
    }).always(function(){busy=false;$submit.prop('disabled',false);});
  }).catch(function(){busy=false;$submit.prop('disabled',false);});
 });
 $('#vap-decision-form').on('input change','#vap-reason',function(){
  $('#vap-reason-error').text('');if($.blueValidationFeedback)$.blueValidationFeedback.clearField($(this));
 });
 $('.vap-page').on('click','.vap-refresh,.vap-card-footer a',function(event){
  event.preventDefault();refreshApprovalPage($(this).attr('href')||window.location.href);
 });
 refreshApprovalPage(window.location.href);
});
</script>
@include('admin.finance.voucher.bank_linked_correction_script')
@endpush
