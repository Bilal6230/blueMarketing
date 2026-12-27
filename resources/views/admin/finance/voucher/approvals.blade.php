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
.vap-page .container-fluid{max-width:none}
.vap-summary{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:12px;margin-bottom:12px}
.vap-stat{display:flex;align-items:center;gap:12px;background:white;border:1px solid #c5d2e2;border-radius:9px;padding:12px 16px}
.vap-stat i,.vap-type-icon{display:inline-flex;align-items:center;justify-content:center;width:40px;height:40px;flex:0 0 40px;border-radius:9px;background:#def3e7;color:#087840;font-size:18px}
.vap-stat strong{display:block;color:#087840;font-size:24px;line-height:1.2}
.vap-section-title{font-size:16px;color:#24364e;margin:0}
.vap-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,520px),1fr));gap:12px;padding:12px;align-items:start}
.vap-type-card{min-width:0;max-width:660px;margin:0;box-shadow:0 2px 8px #233e5510}
.vap-type-card .vap-card-head{background:#edf8f1;flex-wrap:nowrap}
.vap-type-card .vap-table-wrap{max-height:285px}
.vap-page .vap-table{width:100%;font-size:14px;table-layout:auto}
.vap-page .vap-table th{font-size:13px;border:1.5px solid #b6c7da;border-bottom:2px solid var(--bm-success);padding:7px 8px}
.vap-page .vap-table td{border:1.5px solid #c5d2e2;padding:7px 8px;white-space:normal;overflow-wrap:anywhere}
.vap-page .vap-table tbody tr:nth-child(even){background:#edf2f6}
.vap-page .vap-table tbody tr:hover{background:#e4effa}
.vap-type-card .vap-table{width:100%;min-width:480px;table-layout:auto}
.vap-page .vap-type-card .vap-table th,.vap-page .vap-type-card .vap-table td{white-space:nowrap;overflow-wrap:normal}
.vap-page .vap-table th:last-child,.vap-page .vap-table td:last-child:not([colspan]){width:54px!important;min-width:54px!important;text-align:center;padding:5px!important}
.vap-page .vap-history.vap-eye{display:inline-flex;align-items:center;justify-content:center;width:32px;min-width:32px;height:30px;padding:0!important;white-space:nowrap;border-radius:6px;line-height:1;font-size:14px}
.vap-page #vap-history-table{table-layout:fixed!important;width:100%!important;min-width:0!important}
.vap-page #vap-history-table th,.vap-page #vap-history-table td{min-width:0!important;white-space:normal!important;overflow-wrap:anywhere}
.vap-page #vap-history-table th:nth-child(1){width:15%}
.vap-page #vap-history-table th:nth-child(2){width:5%}
.vap-page #vap-history-table th:nth-child(3){width:9%}
.vap-page #vap-history-table th:nth-child(4){width:15%}
.vap-page #vap-history-table th:nth-child(5){width:11%}
.vap-page #vap-history-table th:nth-child(6){width:15%}
.vap-page #vap-history-table th:nth-child(7),.vap-page #vap-history-table th:nth-child(8){width:auto}
.vap-page #vap-history-table th:last-child,.vap-page #vap-history-table td:last-child:not([colspan]){width:54px!important;min-width:54px!important}
.vap-page #vap-history-table td:nth-child(7),.vap-page #vap-history-table td:nth-child(8){max-width:none!important}
@media(max-width:800px){.vap-page #vap-history-table{min-width:850px!important}}
.vap-card-footer{display:flex;align-items:center;justify-content:space-between;gap:6px;flex-wrap:wrap}
.vap-card-footer .pagination{margin:0;flex-wrap:wrap}
.vap-card-footer .page-link{padding:4px 7px;font-size:12px}
.vap-modal .modal-content{max-height:90vh;display:flex;flex-direction:column}
.vap-modal .modal-body{overflow:auto;min-height:0}
#vap-history-modal .modal-dialog{max-width:min(1100px,96vw)}
#vap-history-modal .modal-footer,#vap-history-modal .modal-header{flex-shrink:0}
@media(min-width:1000px){.vap-page{height:calc(100dvh - 125px);min-height:0;overflow:auto}}
@media(max-width:700px){.vap-summary{grid-template-columns:1fr}.vap-grid{padding:8px}}
/* Compact approval workspace; preserve approved card widths and row readability. */
.vap-page{box-sizing:border-box}
.vap-page>.container-fluid{display:flex;flex-direction:column;min-height:0;height:100%;gap:8px}
.vap-page .vap-heading{display:flex!important;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;flex:0 0 auto;margin:0;padding:8px 12px}
.vap-heading h4{white-space:nowrap}
.vap-heading .vap-summary{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));align-items:stretch;gap:10px;flex:1 1 420px;min-width:0;margin:0}
.vap-heading .vap-stat{gap:10px;padding:7px 12px;min-width:0;border-radius:6px;font-size:13px;white-space:nowrap}
.vap-heading .vap-stat i{width:34px;height:34px;flex-basis:34px;font-size:16px}
.vap-heading .vap-stat strong{font-size:21px}
.vap-heading-actions{display:flex;align-items:center;gap:8px;flex-wrap:wrap;flex:0 0 auto}
.vap-heading-actions .btn{white-space:nowrap;margin:0!important}
#vap-dashboard-data{display:flex;flex-direction:column;flex:1 1 0;min-height:0;gap:8px}
#vap-dashboard-data>.vap-card{margin:0;display:flex;flex-direction:column;min-height:0}
.vap-pending-panel{flex: 1 1 62%}
.vap-history-panel{flex: 1 1 38%}
.vap-card-head{padding:5px 10px;flex:0 0 auto}
.vap-grid{padding:8px;gap:8px;overflow:auto;min-height:0;flex:1 1 auto}
.vap-type-card{display:flex;flex-direction:column;min-height:0}
.vap-type-card .vap-card-head{padding:5px 8px}
.vap-type-card .vap-type-icon{width:28px;height:28px;flex-basis:28px;font-size:14px}
.vap-type-card .vap-card-head small{line-height:1.15}
.vap-type-card .vap-table-wrap{flex:1 1 0;max-height:none;min-height:0;overflow:auto}
.vap-page .vap-table th{padding:4px 7px!important;line-height:1.25}
.vap-page .vap-table td{padding:3px 7px!important;line-height:1.3}
.vap-page .vap-table th:last-child,.vap-page .vap-table td:last-child:not([colspan]){padding:2px!important}
.vap-page .vap-history.vap-eye{width:29px;min-width:29px;height:25px}
.vap-card-footer{padding:3px 8px;min-height:27px;flex:0 0 auto}
.vap-history-panel>.vap-table-wrap{flex:1 1 0;min-height:0;max-height:none}
@media(min-width:1000px) and (min-height:500px){
 .vap-page{overflow:hidden!important}
 .vap-grid{align-items:stretch;align-content:start;grid-auto-rows:100%;box-sizing:border-box}
 .vap-type-card{height:100%;max-height:100%;min-height:0}
}
@media(max-width:1250px){.vap-heading .vap-summary{order:3;flex-basis:100%}}
@media(max-width:999px),(max-height:499px){
 .vap-page{height:auto;overflow:visible!important}
 .vap-page>.container-fluid{height:auto}
 .vap-heading .vap-summary{order:3;flex-basis:100%}
 .vap-grid{max-height:65vh;grid-auto-rows:minmax(220px,40vh);align-items:stretch}
 .vap-type-card{height:100%}
 .vap-history-panel>.vap-table-wrap{flex:auto;max-height:40vh}
}
@media(max-width:600px){.vap-heading .vap-summary{grid-template-columns:1fr}.vap-heading .vap-stat{white-space:normal}}
</style>
<div class="content-wrapper bm-ui vap-page">
 <div class="container-fluid">
  @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
  @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif
  <div class="vap-heading bm-page-heading">
   <h4>Voucher Approval Dashboard</h4>
   <div class="vap-summary">
    <div class="vap-stat"><i class="fas fa-layer-group" aria-hidden="true"></i><div>Total Pending<strong>{{ $totalPending }}</strong></div></div>
    <div class="vap-stat"><i class="fas fa-user-check" aria-hidden="true"></i><div>My Approvals<strong>{{ $myPending }}</strong></div></div>
    <div class="vap-stat"><i class="fas fa-file-alt" aria-hidden="true"></i><div>Voucher Types Active<strong>{{ count($queues) }}</strong></div></div>
   </div>
   <div class="vap-heading-actions">
    <a href="{{ route('finance.voucher-settings.index') }}" class="btn btn-outline-success btn-sm"><i class="fas fa-cog mr-1"></i> Voucher Settings</a>
   </div>
  </div>
  <div id="vap-dashboard-data">
   <div class="vap-card bm-card vap-pending-panel">
    <div class="vap-card-head"><h5 class="vap-section-title">Pending Vouchers by Type</h5><div class="d-flex align-items-center"><span class="text-muted small mr-2">{{ count($queues) }} voucher types with pending approvals</span><button class="btn btn-sm btn-outline-secondary vap-refresh" type="button"><i class="fas fa-sync-alt mr-1"></i>Refresh</button></div></div>
    @php
     $typeLabels = ['CR'=>'Credit Voucher','DR'=>'Debit Voucher','CP'=>'Cash Payment','CCR'=>'Contra Credit Voucher','CDR'=>'Contra Debit Voucher','BOR'=>'Bank Receipt','BOP'=>'Bank Payment','JV'=>'Journal Voucher','SV'=>'Sales Voucher','CV'=>'Commission Voucher','BD'=>'Bank Deposit','BW'=>'Bank Withdrawal','PPR'=>'Plot Payment Receipt','PP'=>'Plot Purchase'];
    @endphp
    <div class="vap-grid">
     @forelse($queues as $type => $family)
      <section class="vap-card vap-type-card" data-voucher-type="{{ $type }}">
       <div class="vap-card-head"><div class="d-flex align-items-center"><span class="vap-type-icon mr-2"><i class="fas fa-file-invoice" aria-hidden="true"></i></span><div><strong>{{ $type }}</strong><small class="d-block text-muted">{{ $typeLabels[$type] ?? 'Voucher' }}</small></div></div><span class="vap-status pending">{{ $family->total() }} Pending</span></div>
       <div class="table-responsive vap-table-wrap">
        <table class="table bm-table table-sm table-bordered vap-table">
         <thead><tr><th>Voucher No</th><th>Submitted By</th><th>Submitted On</th><th>Details</th></tr></thead>
         <tbody>
         @if(request()->ajax())
          @foreach($family as $item)
           <tr><td class="vap-voucher-no">{{ $voucherDetails[$item->id]['number'] ?? '—' }}</td><td>{{ $item->submitter?->name ?? 'User #'.$item->submitted_by }}</td><td>{{ $item->created_at?->format('d-M-Y H:i') }}</td><td><button type="button" class="btn btn-sm btn-outline-success vap-history vap-eye" title="Voucher details" aria-label="View voucher details" data-target="#vap-events-{{ $item->id }}"><i class="fas fa-eye" aria-hidden="true"></i></button></td></tr>
          @endforeach
         @else
          @include('admin.partials.table-skeleton-rows',['rowCount'=>min(5,$family->count()),'columnWidths'=>[65,80,85,60]])
         @endif
         </tbody>
        </table>
       </div>
       <div class="vap-card-footer"><small class="text-muted">{{ $family->firstItem() }}–{{ $family->lastItem() }} of {{ $family->total() }}</small>{{ $family->links() }}</div>
      </section>
     @empty
      <div class="text-muted py-4 px-2">No pending voucher approvals.</div>
     @endforelse
    </div>
   </div>
  <div class="vap-card bm-card vap-history-panel">
   <div class="vap-card-head"><strong>Recent Approval History</strong><span class="text-muted small">Last 50 decisions · Read-only</span></div>
   <div class="table-responsive vap-table-wrap"><table id="vap-history-table" class="table bm-table table-sm table-bordered table-hover vap-table">
    <thead><tr><th>Decided At</th><th>Type</th><th>Voucher No</th><th>Submitted By</th><th>Decision</th><th>Assigned Approver</th><th>Rejection Reason</th><th>Revision / Edit Reason</th><th>Audit</th></tr></thead>
    <tbody>
     @if(request()->ajax())
     @forelse($history as $item)
      <tr>
       <td>{{ $item->decided_at?->format('d-M-Y H:i:s') }}</td><td>{{ $item->voucher_type }}</td>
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
        <button type="button" class="btn btn-outline-success btn-sm vap-history vap-eye" title="Details / History" aria-label="View voucher details and approval history" data-target="#vap-events-{{ $item->id }}"><i class="fas fa-eye" aria-hidden="true"></i></button>

       </td>
      </tr>
     @empty
      <tr><td colspan="9" class="text-muted text-center py-4">No completed decisions yet.</td></tr>
     @endforelse
     @else
      @include('admin.partials.table-skeleton-rows', ['rowCount'=>10,'columnWidths'=>[70,50,85,85,70,85,95,95,70]])
     @endif
    </tbody>
   </table></div>
  </div>
  @if(request()->ajax())
   <div id="vap-detail-store" class="d-none">
    @foreach(collect($queues)->flatMap(fn($family)=>$family->items())->concat($history)->unique('id') as $item)
     <div id="vap-events-{{ $item->id }}">
      @include('admin.finance.voucher.partials.approval_detail',['item'=>$item])
      @if($item->status === 'pending')
       <div class="vap-detail-actions d-flex justify-content-end flex-wrap mt-3" style="gap:8px">
         @if(\App\Services\Finance\VoucherApproverAccess::mayDecide(auth()->user(),(int)$item->project_id,(int)$item->assigned_approver_id,(int)$item->submitted_by,$item->voucher_type))
          <button type="button" class="btn btn-sm btn-outline-success vap-decision"
           data-url="{{ route('finance.daily-vouchers.approvals.decide',[$item,'approve']) }}"
           data-action="approve" data-id="{{ $item->id }}" data-type="{{ $item->voucher_type }}"
           data-source="{{ $voucherDetails[$item->id]['number'] ?? '—' }}">Approve</button>
          <button type="button" class="btn btn-sm btn-outline-danger vap-decision"
           data-url="{{ route('finance.daily-vouchers.approvals.decide',[$item,'reject']) }}"
           data-action="reject" data-id="{{ $item->id }}" data-type="{{ $item->voucher_type }}"
           data-source="{{ $voucherDetails[$item->id]['number'] ?? '—' }}">Reject</button>
         @endif

       </div>
      @endif
     </div>
    @endforeach
   </div>
  @endif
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
 var selected=null,busy=false,refreshSequence=0,initialLoad=true,refreshing=false;
 // The shared bank-correction script inserts its permission-gated button on ready.
 $(function(){var $bank=$('#bank-correction-approval-open');if($bank.length)$bank.prependTo('.vap-heading-actions');});

 function toast(msg,failed){
  if($.blueUiFeedback)$.blueUiFeedback.notify(failed?'error':'success',msg,failed?'Action failed':undefined);
  else $('#vap-alert').removeClass('alert-success alert-danger').addClass(failed?'alert-danger':'alert-success').text(msg).show();
 }
 function refreshApprovalPage(url,silent=false){
  refreshing=true;
  var $bank=$('#bank-correction-approval-open');if($bank.length)$bank.prependTo('.vap-heading-actions');
  var sequence=++refreshSequence,target=url||window.location.href;
  var stops=[];
  if(!silent)$('#vap-dashboard-data .vap-table > tbody').each(function(){
   stops.push($.blueTableSkeleton.begin($(this),{rows:Math.min(5,Math.max(1,$(this).children().length)),directory:true}));
  });
  function finish(){stops.forEach(function(stop){stop();});if(sequence===refreshSequence)refreshing=false;}
  return $.ajax({url:target,method:'GET',dataType:'html',cache:false,headers:{Accept:'text/html','X-Requested-With':'XMLHttpRequest'}})
   .done(function(html){
    if(sequence!==refreshSequence)return;
    var $page=$('<div>').append($.parseHTML(html,document,false)), $incoming=$page.find('#vap-dashboard-data');
    if(!$incoming.length){if(!silent)toast('Unable to refresh voucher approvals.',true);return;}
    var $summary=$page.find('.vap-heading .vap-summary');
    if(!$summary.length){if(!silent)toast('Unable to refresh approval counters.',true);return;}
    $('.vap-heading .vap-summary').replaceWith($summary);
    var scrolls=$('#vap-dashboard-data .vap-table-wrap').map(function(){return [[$(this).scrollTop(),$(this).scrollLeft()]];}).get();
    $('#vap-dashboard-data').replaceWith($incoming);
    $('#vap-dashboard-data .vap-table-wrap').each(function(i){if(scrolls[i])$(this).scrollTop(scrolls[i][0]).scrollLeft(scrolls[i][1]);});
    if(target!==window.location.href)window.history.replaceState({},'',target);
    initialLoad=false;
   }).fail(function(){
    if(sequence!==refreshSequence||silent)return;
    if(initialLoad)$('#vap-dashboard-data .vap-table > tbody').each(function(){
      $(this).empty().append($('<tr>').append($('<td>',{colspan:$(this).closest('table').find('thead th').length,class:'text-center text-danger',text:'Unable to load. Use Refresh to retry.'})));
    });
    toast('Unable to refresh voucher approvals.',true);
   }).always(finish);
 }
 $('.vap-page').on('click','.vap-history',function(){
  var $template=$($(this).attr('data-target'));
  var $content=$('#vap-history-content').empty();
  if(!$template.length||!$template.children().length){
   $('<p>').addClass('text-muted').text('No history available.').appendTo($content);
  }else $template.children().clone().removeClass('d-none').appendTo($content);
  $('#vap-history-modal').modal('show');
 });
 $('#vap-history-modal').on('click','.vap-decision',function(){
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
  $('#vap-history-modal').one('hidden.bs.modal',function(){ $('#vap-decision-modal').modal('show'); }).modal('hide');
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
     if(!response || response.success!==true){toast('Unable to confirm voucher decision.',true);return;}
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
 if($.blueModuleSync)$.blueModuleSync.register('voucher-approvals',()=>refreshApprovalPage(window.location.href,true),
  ()=>!busy&&!refreshing&&!$('.modal.show,.modal:visible,.swal2-container:visible').length);
 refreshApprovalPage(window.location.href);
});
</script>
@include('admin.finance.voucher.bank_linked_correction_script')
@endpush
