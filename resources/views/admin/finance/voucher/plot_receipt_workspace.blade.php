@extends('admin.layouts.master')
@section('title','Plot Receive Payment')
@section('content')
<style>
/* Plot-specific modal allocation UI; directory shell is globally defined. */
/* Shared error feedback remains above the stacked verified-source picker. */
.swal2-container{z-index:20000!important}
#toast-container{z-index:20001!important}
#plotReceiptApp #prTable td:nth-child(3){color:var(--voucher-accent);font-weight:700}
#plotReceiptCreateModal .modal-body label{font-size:.83rem;font-weight:700}
#plotReceiptCreateModal .pr-bookings{max-height:300px;overflow:auto}
#plotReceiptCreateModal .pr-bookings thead th{position:sticky;top:0;background:#eaf2ff;z-index:1}
#plotReceiptCreateModal .pr-picked{background:#eaf3ff}
#plotReceiptCreateModal .pr-total{font-size:1.3rem;font-weight:700;color:var(--voucher-accent)}
#plotReceiptCreateModal .pr-stat{background:#f4f8fd;border:1px solid #dce6f2;border-radius:8px;padding:9px}
#plotReceiptCreateModal .pr-muted{color:#64748b}
#prTotalWords:disabled{background:#f1f5f9;color:#20364d;font-size:15px;font-weight:600;opacity:1}
</style>
<div class="container-fluid bm-ui bm-voucher-directory bm-voucher-workspace pr-page" id="plotReceiptApp"
 style="--voucher-accent:#1769e0;--voucher-tint:#eaf2ff"
 data-options-url="{{ route('finance.voucher.plot-receipt.options') }}"
 data-number-preview-url="{{ route('finance.voucher.plot-next-number','PPR') }}"
 data-history-url="{{ route('finance.voucher.plot-receipt.history') }}"
 data-post-url="{{ route('finance.voucher.plot-receipt.post') }}"
 data-details-base="{{ url('admin/finance/voucher/plot-receipt') }}"
 data-print-base="{{ url('admin/finance/voucher/plot-receipt') }}"
 data-legacy-print-base="{{ url('admin/booking/plot/voucher/print') }}"
 data-legacy-edit-base="{{ url('admin/finance/voucher/plot-receipt/legacy') }}"
 data-void-base="{{ url('admin/finance/voucher/plot-receipt') }}">
 <div class="bm-voucher-heading pr-heading d-flex align-items-center justify-content-between">
  <div><h2>Plot Receive Payment</h2><div class="bm-voucher-subtitle pr-subtitle">Selected project records · Full voucher Edit</div></div>
  <div class="d-flex align-items-center" style="gap:6px">
   <a href="{{ route('finance.daily-vouchers.approvals.index', ['type'=>'PPR']) }}" class="btn btn-outline-primary btn-sm">Approvals</a>
   <a href="{{ route('dashboard') }}" class="btn btn-outline-secondary btn-sm">Dashboard</a>
   @if(auth()->user()?->can('finance plot-receipt create') || auth()->user()?->can('create plot') || auth()->user()?->can('add slip'))
   <button type="button" id="prNewVoucher" class="btn btn-primary btn-sm" data-toggle="modal" data-target="#prOriginalCreateModal"><i class="fas fa-plus mr-1"></i> New voucher</button>
   @endif
  </div>
 </div>
    <form id="prFilterForm" class="d-none" aria-hidden="true"></form>
 <x-finance.voucher-table-card class="pr-table-card">
  <div class="bm-records-toolbar d-flex align-items-center justify-content-between px-2 py-1"><label class="fvc-page-size"><span>Rows</span><select id="prLength" class="form-control form-control-sm"><option>10</option><option selected>25</option><option>50</option><option>100</option></select></label><button type="button" class="btn btn-outline-secondary btn-sm" id="prResetFilters">Reset Filters</button></div>
  <div id="prListError" class="alert alert-danger d-none m-2" role="alert"></div>
  <div class="bm-voucher-table-scroll pr-table-wrap">
   <table id="prTable" class="table bm-table bm-voucher-table table-bordered table-hover table-sm w-100">
    <colgroup><col style="width:48px"><col style="width:115px"><col style="width:140px"><col style="width:200px"><col style="width:115px"><col><col style="width:120px"><col style="width:100px"><col style="width:80px"></colgroup>
    <thead><tr><th>#</th>
     @foreach(['date'=>'Date','number'=>'Voucher #','customer'=>'Customer','plot'=>'Plot #','detail'=>'Details','amount'=>'Amount','status'=>'Status'] as $field=>$label)
     <th class="dv-filter-heading" data-field="{{ $field }}"><span>{{ $label }}</span><button type="button" class="dv-excel-trigger" data-column="{{ $field }}" aria-label="Sort or filter {{ $label }}" aria-expanded="false" aria-haspopup="dialog" title="Sort and filter {{ $label }}"><i class="fas fa-caret-down" aria-hidden="true"></i></button></th>
     @endforeach
     <th>Actions</th>
    </tr></thead>
    <tbody id="prHistoryRows" aria-busy="true">@include('admin.partials.table-skeleton-rows', ['columnWidths' => [40, 70, 72, 75, 64, 82, 66, 58, 48]])</tbody>
   </table>
  </div>
  <div class="bm-voucher-table-footer pr-footer"><span id="prSummary" class="bm-voucher-count pr-count">Loading records…</span><div id="prPages" class="d-flex align-items-center flex-wrap" style="gap:4px"></div></div>
 </x-finance.voucher-table-card>
</div>
@endsection

@section('modal')
<div class="modal fade" id="plotReceiptCreateModal" tabindex="-1" role="dialog" aria-labelledby="prCreateTitle" aria-hidden="true">
 <div class="modal-dialog modal-xl modal-dialog-scrollable" role="document"><div class="modal-content">
  <div class="modal-header"><h5 id="prCreateTitle" class="modal-title">New Plot Receive Payment</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close"><span>&times;</span></button></div>
  <div class="modal-body">
   <div id="prAlert" class="alert d-none" role="status"></div>
   <div class="form-row">
    <div class="form-group col-md-6"><label for="prNumber">Voucher No.</label><input id="prNumber" class="form-control" maxlength="64" value="{{ $nextVoucherNumber }}" readonly aria-readonly="true"></div>
    <div class="form-group col-md-6"><label for="prDate">Date</label><input id="prDate" type="date" class="form-control" value="{{ now()->toDateString() }}"></div>
    <div class="form-group col-md-6"><label for="prCustomer">Customer</label><select id="prCustomer" class="form-control"><option value="">Loading customers…</option></select></div>
    <div class="form-group col-md-6"><label for="prAccount">Debit Account (Cash / Bank)</label><select id="prAccount" class="form-control"><option value="">Select active project account</option>@foreach($accounts as $account)<option value="{{ $account->id }}" data-cash="{{ in_array((int)$account->id,$activeCashCounterIds ?? [],true) ? 1 : 0 }}" data-bank="{{ in_array((int)$account->id,$activeBankCounterIds ?? [],true) ? 1 : 0 }}">{{ $account->headAccounting?->name }}{{ $account->subheadAccounting?->name ? ' / '.$account->subheadAccounting->name : '' }}</option>@endforeach</select></div>
    <div class="form-group col-md-6"><label for="prTypedPayment">Payment Type <span class="text-danger">*</span></label>
      <select id="prTypedPayment" class="form-control">
       <option value="1">Cash</option>
       <option value="2">Online — Confirmed</option>
       <option value="3">Cheque — Cleared</option>
      </select>
    </div>
    <div class="form-group col-md-6 pr-typed-verified d-none">
      <label>Verified Cheque / Online Source <span class="text-danger">*</span></label>
      <div class="input-group">
       <input id="prTypedPassedLabel" class="form-control" readonly placeholder="Choose confirmed or cleared source">
       <div class="input-group-append"><button type="button" id="prTypedOpenPassedPicker" class="btn btn-outline-primary">Choose Source</button></div>
      </div>
      <input type="hidden" id="prTypedPassedId" value="">
      <input type="hidden" id="prTypedPassedMethod" value="">
      <small class="text-muted">For verified payments choose a project bank receiving account. Allocations cannot exceed remaining source balance.</small>
    </div>

    <div class="form-group col-12"><label for="prNarration">Description / Narration</label><textarea id="prNarration" class="form-control" rows="2" maxlength="2000" placeholder="Payment details"></textarea></div>
   </div>
   <div class="d-flex align-items-center justify-content-between mb-2"><label for="prSearch" class="mb-0">Allocate to one or more active plot bookings</label><input id="prSearch" class="form-control form-control-sm" style="max-width:240px" placeholder="Search plots"></div>
   <div class="table-responsive pr-bookings"><table class="table table-bordered table-hover table-sm mb-0"><thead><tr><th style="width:45px">Select</th><th>Plot / Booking</th><th>Customer</th><th>Receivable account</th><th style="width:150px">Allocate amount</th></tr></thead><tbody id="prBookingRows"><tr><td colspan="5" class="text-center text-muted p-3">Select customer to load bookings.</td></tr></tbody></table></div>
   <div class="pr-stat mt-3"><small>Receipt total (allocated): </small><span class="pr-total" id="prTotal">0.00</span><div class="form-group mt-2 mb-1"><label for="prTotalWords">Amount in Words</label><input id="prTotalWords" type="text" class="form-control voucher-words-output" placeholder="Total in words" disabled readonly></div><div class="small text-muted"><span id="prSelected">0</span> plots selected · choose at least 1</div></div>
   <small class="d-block text-muted mt-2">Each plot allocation updates its mapped account. Current Edit retains the original allocation count.</small>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary btn-sm" data-dismiss="modal">Cancel</button><button id="prPost" type="button" class="btn btn-primary btn-sm" disabled><i class="fas fa-check-circle mr-1"></i> Post receipt</button></div>
 </div></div>
</div>
@include('admin.finance.voucher.original_ppr_create_modal')
@include('admin.finance.voucher.legacy_ppr_edit_modal')
<div class="modal fade" id="prDetailsModal" tabindex="-1" role="dialog" aria-labelledby="prDetailsTitle" aria-hidden="true">
 <div class="modal-dialog modal-lg modal-dialog-scrollable" role="document"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="prDetailsTitle">Receipt details</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close"><span>&times;</span></button></div>
  <div class="modal-body" id="prDetailsBody"></div>
 </div></div>
</div>
@can('finance plot-receipt edit')
<div class="modal fade" id="prNarrationModal" tabindex="-1" role="dialog" aria-labelledby="prNarrationTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered"><div class="modal-content fvc-modern-modal">
  <div class="modal-header"><h5 class="modal-title" id="prNarrationTitle">Edit voucher narration</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close"><span>&times;</span></button></div>
  <form id="prNarrationForm" novalidate><div class="modal-body">
   <p class="small text-muted">Narration only; financial postings, amounts, allocations and plot inventory are unchanged.</p>
   <label for="prNarrationValue">Narration</label><textarea id="prNarrationValue" name="narration" class="form-control" maxlength="2000" rows="4" required></textarea>
   <div id="prNarrationError" class="alert alert-danger d-none mt-2"></div>
  </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary btn-sm" data-dismiss="modal">Cancel</button>
   <button id="prNarrationSubmit" class="btn btn-primary btn-sm" type="submit">Save narration</button></div></form>
 </div></div>
</div>
@endcan
@can('finance plot-receipt delete')
<div class="modal fade" id="prDeleteModal" tabindex="-1" role="dialog" aria-label="Delete voucher">
 <div class="modal-dialog modal-dialog-centered"><div class="modal-content fvc-modern-modal">
  <div class="modal-header"><h5 class="modal-title">Delete voucher</h5><button type="button" class="close" data-dismiss="modal"><span>&times;</span></button></div>
  <form id="prDeleteForm" novalidate><div class="modal-body">
   <p class="small text-muted">The voucher is archived, not permanently erased. Linked financial entries are offset to keep balances consistent.</p>
   <label for="prDeleteReason">Reason</label><textarea id="prDeleteReason" name="reason" class="form-control" required minlength="3" maxlength="200" rows="3"></textarea>
   <div id="prDeleteError" class="alert alert-danger d-none mt-2" role="alert"></div>
  </div><div class="modal-footer">
   <button type="button" class="btn btn-outline-secondary btn-sm" data-dismiss="modal">Cancel</button>
   <button id="prDeleteSubmit" type="submit" class="btn btn-danger btn-sm">Delete voucher</button>
  </div></form>
 </div></div>
</div>
@endcan
@can('finance plot-receipt reverse')
<div class="modal fade" id="prVoidModal" tabindex="-1" role="dialog" aria-labelledby="prVoidTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered"><div class="modal-content fvc-modern-modal">
  <div class="modal-header"><h5 id="prVoidTitle" class="modal-title">Reverse Plot Receipt</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close"><span>&times;</span></button></div>
  <form id="prVoidForm" novalidate><div class="modal-body">
   <p class="text-muted small">This preserves the original posting and creates exact reversing entries.</p>
   <label for="prVoidReason">Reason</label><textarea id="prVoidReason" name="reason" class="form-control" required minlength="3" maxlength="200" rows="3"></textarea>
   <label for="prVoidDate" class="mt-2">Effective date</label><input id="prVoidDate" name="effective_date" type="date" class="form-control" required value="{{ now()->toDateString() }}">
   <div id="prVoidError" class="alert alert-danger d-none mt-2" role="alert"></div>
  </div><div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancel</button>
   <button id="prVoidSubmit" type="submit" class="btn btn-danger">Reverse voucher</button></div></form>
 </div></div>
</div>
@endcan
@endsection

@section('js')
<script src="{{ asset('js/finance/verified-source-narration.js') }}"></script>
<script>
(function($){
 'use strict';
 $(function(){
 var $root=$('#plotReceiptApp');if(!$root.length)return;
 var bookings=[],history=[],page=1,filters={from:'',to:'',customer:'',search:''},busy=false,pendingKey=null,editReceiptId=null,editAllocations=[];
 var sort='date',direction='desc',columns=null;
 var escapeText=function(value){return $('<div>').text(value == null?'':String(value)).html();};
 var money=function(n){return (Number(n)||0).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});};
 var key=function(){return 'plotreceipt'+Date.now().toString(36)+Math.random().toString(36).slice(2,14);};
 var notify=function(kind,message){
  var target=$('#prPassedPickerModal').hasClass('show')?document.getElementById('prPassedPickerModal'):undefined;
  return $.blueUiFeedback.outcome(kind==='danger'?'error':kind,message,undefined,target);
 };
 var ajax=function(url,method,data){
  return $.ajax({url:url,type:method||'GET',dataType:'json',
   data:method==='POST'?JSON.stringify(data):undefined,
   contentType:method==='POST'?'application/json':undefined,
   headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-TOKEN':$('meta[name="csrf-token"]').attr('content')}});
 };
 var getValue=function(row,field){
  var map={date:row.date,number:row.number,customer:row.customer,plot:row.plot,detail:row.narration,
   amount:row.amount,status:row.legacy
    ?(row.approval_status==='approved'?'Posted':'Pending approval')
    :row.approval_draft_id
    ?(row.approval_status==='rejected'?'Rejected':'Pending')
    :(row.reversed?'Reversed':'Posted')};
  return String(map[field]==null?'':map[field]);
 };
 var selected=function(){
  return $('.pr-check:checked').map(function(){var id=Number($(this).val());return bookings.find(function(b){return b.booking_id===id;})||null;}).get().filter(Boolean);
 };
 var updateOriginalPprWords=function(){
  var n=Number($('#prOriginalAmount').val()),words='';
  if(n>0&&Number.isFinite(n)&&window.numberToWords&&typeof numberToWords.toWords==='function')words=numberToWords.toWords(n);
  $('#prOriginalAmountWords').val(words);
 };
 $(document).on('input change','#prOriginalAmount',updateOriginalPprWords);
 $(document).on('shown.bs.modal','#prOriginalCreateModal',updateOriginalPprWords);
 var recalc=function(){
  var rows=selected(),sum=0,valid=rows.length>=1;
  rows.forEach(function(b){var amount=Number($('.pr-amount[data-amount="'+b.booking_id+'"]').val())||0;sum+=amount;if(amount<=0)valid=false;});
  $('#prTotal').text(money(sum));if (window.numberToWords&&typeof numberToWords.toWords==='function')$('#prTotalWords').val(sum>0?numberToWords.toWords(sum):'');$('#prSelected').text(rows.length);
  valid=valid&&$.trim($('#prNumber').val())!==''&&$('#prDate').val()
   &&$('#prCustomer').val()&&$('#prAccount').val()
   &&$.trim($('#prNarration').val())!=='';
  var typedBank=['2','3'].includes(String($('#prTypedPayment').val()));
  if(typedBank){
   valid=valid && !!$('#prTypedPassedId').val()
      && !!$('#prTypedPassedMethod').val()
      && Number.isFinite(prTypedRemaining) && sum<=prTypedRemaining;
  }
  $('#prPost').prop('disabled',busy);
  return {rows:rows,sum:sum,valid:!!valid};
 };
 var drawBookings=function(){
  var customer=Number($('#prCustomer').val()),term=$.trim($('#prSearch').val()).toLowerCase();
  var rows=bookings.filter(function(b){return b.customer_id===customer&&(!term||(b.plot+' '+b.customer+' '+b.booking_id).toLowerCase().includes(term));});
  var $body=$('#prBookingRows').empty();
  if(!rows.length){$body.append($('<tr>').append($('<td>',{colspan:5,'class':'text-center text-muted p-3',text:'No eligible active bookings found.'})));recalc();return;}
  rows.forEach(function(b){
   var $tr=$('<tr>'),$check=$('<input>',{'type':'checkbox','class':'pr-check',value:b.booking_id,'aria-label':'Select plot '+b.plot});
   $tr.append($('<td>').append($check));
   $tr.append($('<td>').append($('<strong>').text(b.plot),$('<small>',{'class':'d-block text-muted',text:'Booking #'+b.booking_id})));
   $tr.append($('<td>').text(b.customer));
   $tr.append($('<td>').text(b.receivable_account_id?'COA #'+b.receivable_account_id:'No mapped account'));
   $tr.append($('<td>').append($('<input>',{'type':'number','class':'form-control form-control-sm pr-amount','data-amount':b.booking_id,min:'0.01',step:'0.01',placeholder:'0.00',disabled:!b.receivable_account_id})));
   $body.append($tr);
  });
  if(editReceiptId){
   editAllocations.forEach(function(a){
    $('.pr-check').filter(function(){return Number($(this).val())===Number(a.booking_id);})
     .prop('checked',true).closest('tr').addClass('pr-picked');
    $('.pr-amount[data-amount="'+a.booking_id+'"]').val(a.amount);
   });
  }
  recalc();
 };
 var filtered=function(){
  var quick=$.trim($('#prQuickSearch').val()).toLowerCase();
  var rows=history.filter(function(r){
   var hay=[r.number,r.date,r.customer,r.plot,r.narration,r.amount].join(' ').toLowerCase();
   return (!filters.from||r.date>=filters.from)&&(!filters.to||r.date<=filters.to)
    &&(!filters.customer||r.customer===filters.customer)
    &&(!filters.search||hay.includes(filters.search))
    &&(!quick||hay.includes(quick));
  });
  return columns?columns.filterRows(rows,getValue):rows;
 };
 var drawHistory=function(){
  var rows=filtered(),length=Number($('#prLength').val())||25,totalPages=Math.max(1,Math.ceil(rows.length/length));
  page=Math.min(page,totalPages);var start=(page-1)*length,visible=rows.slice(start,start+length);
  if($.blueActionMenu)$.blueActionMenu.close();
  var $body=$('#prHistoryRows').empty();
  if(!visible.length)$body.append($('<tr>').append($('<td>',{colspan:9,'class':'text-center text-muted py-4',text:'No matching plot receipts'})));
  visible.forEach(function(r,index){
   var $row=$('<tr>');
   $row.append($('<td>').text(start+index+1),$('<td>').text(r.date));
   $row.append($('<td>').append($('<strong>').text(r.number)));
   $row.append($('<td>').text(r.customer),$('<td>').text(r.plot||'—'),$('<td>').text(r.narration));
   var status=r.legacy ? (r.approval_status==='approved'?'Posted':'Pending approval') : r.approval_draft_id
      ?(r.approval_status==='rejected'?'Rejected':'Pending')
      :(r.reversed?'Reversed':'Posted');
   $row.append($('<td>',{'class':'text-right'}).text(money(r.amount)),$('<td>').text(status));
   if(r.approval_draft_id){
    $row.append($('<td>',{'class':'blue-actions-cell'}).text(status==='Pending'
      ?'Awaiting approval':'No posting'));
    $body.append($row);return;
   }
   if(r.legacy){
    if(!r.print_source_id){
     $row.append($('<td>',{'class':'blue-actions-cell'}).text('Print source unavailable'));
     $body.append($row);return;
    }
    var $legacyActions=$('<td>',{'class':'blue-actions-cell'});
    @can('finance ppr print')
    $legacyActions.append($('<a>',{'class':'btn btn-sm btn-outline-primary',target:'_blank',rel:'noopener',
      href:$root.attr('data-legacy-print-base')+'/'+encodeURIComponent(r.print_source_id),
      'data-blue-action-label':'View / Print','data-blue-action-type':'print',html:'<i class="fas fa-print" aria-hidden="true"></i>'}));
    @endcan
    @can('finance ppr edit')
    $legacyActions.append($('<button>',{type:'button','class':'btn btn-sm btn-outline-primary pr-legacy-edit','data-blue-action-label':'Edit voucher',text:'Edit voucher'}).data('receipt',r));
    @endcan
    @can('finance ppr delete')
    $legacyActions.append($('<button>',{type:'button','class':'btn btn-sm btn-outline-danger pr-legacy-delete','data-blue-action-label':'Delete voucher',text:'Delete'}).data('receipt',r));
    @endcan
    $row.append($legacyActions);$body.append($row);return;
   }
   var $actions=$('<td>',{'class':'blue-actions-cell'}).append($('<button>',{'type':'button','class':'btn btn-sm btn-outline-primary pr-detail','data-id':r.id,text:'Details'}));
   @can('finance plot-receipt edit')
   if(!r.reversed)$actions.append($('<button>',{'type':'button','class':'btn btn-sm btn-outline-primary pr-edit ml-1','data-id':r.id,text:'Edit voucher'}));
   @endcan
      @can('finance plot-receipt delete')
   if(!r.reversed)$actions.append($('<button>',{'type':'button','class':'btn btn-sm btn-outline-danger pr-delete ml-1','data-id':r.id,text:'Delete'}));
   @endcan
   @can('finance plot-receipt reverse')
   if(r.can_reverse)$actions.append($('<button>',{'type':'button','class':'btn btn-sm btn-outline-danger pr-void ml-1','data-id':r.id,text:'Reverse'}));
   @endcan
   $row.append($actions);
   $body.append($row);
  });
  if($.blueActionMenu)$.blueActionMenu.enhance($body.find('td.blue-actions-cell'));
  
  $.blueVoucherPagination.render({container:'#prPages',summary:'#prSummary',
   total:rows.length,length:length,start:start,buttonClass:'bm-voucher-page-btn',
   onPage:function(next){page=Math.floor(next/length)+1;drawHistory();}});
 };
 var loadHistory=function(){
  $('#prListError').addClass('d-none').empty();
  $('#prHistoryRows > .bm-cell-skeleton-row').remove();
  var stop=$.blueTableSkeleton.begin('#prHistoryRows',{rows:10,columns:9,directory:true,widths:[40,70,72,75,64,82,66,58,48]});
  return ajax($root.attr('data-history-url'),'GET').done(function(res){
   history=res.data||[];var names={};
   history.forEach(function(r){if(r.customer)names[r.customer]=true;});
   var $filter=$('#prFilterCustomer'),chosen=$filter.val();
   $filter.empty().append($('<option>',{value:'',text:'All customers'}));
   Object.keys(names).sort().forEach(function(name){$filter.append($('<option>',{value:name,text:name}));});
   $filter.val(chosen||'');drawHistory();
   
  }).fail(function(xhr){
   var message=$.financeVoucherFeedback.error(xhr,'Unable to load receipts.');
   $('#prListError').removeClass('d-none').text(message);
   if(!history.length)drawHistory();
  }).always(function(){stop();$('#prHistoryRows').removeAttr('aria-busy');});
 };
 // Existing legacy PPR records use the same source-verified edit/delete
 // guards in this canonical register, not a second Receive Payment page.
 @can('finance ppr edit')
 var $legacyForm=$('#prLegacyEditForm'),$legacyModal=$('#prLegacyEditModal'),legacyBusy=false,legacyRow=null,legacySequence=0;
 function legacyFields(){
  var method=String($legacyForm.find('[name=payment_type]').val());
  $legacyForm.find('[data-bank-field]').toggle(method!=='1').find(':input').prop('disabled',method==='1').prop('required',method!=='1');
  $legacyForm.find('[data-cheque-field]').toggle(method==='3').find(':input').prop('disabled',method!=='3').prop('required',method==='3');
 }
 $legacyForm.on('change','[name=payment_type]',legacyFields);
 $root.on('click','.pr-legacy-edit',function(){
  if(legacyBusy)return;var row=$(this).data('receipt'),sequence=++legacySequence;
  legacyRow=null;$legacyForm[0].reset();$legacyForm.find(':submit').prop('disabled',true);
  $('#prLegacyNumber').val(row.number);$('#prLegacyCustomer').val(row.customer);$('#prLegacyPlot').val(row.plot);
  $legacyModal.modal('show');
  ajax($root.attr('data-legacy-edit-base')+'/'+encodeURIComponent(row.print_source_id),'GET').done(function(values){
   if(sequence!==legacySequence)return;legacyRow=row;
   $.each(values,function(key,value){$legacyForm.find('[name="'+key+'"]').val(value==null?'':String(value));});
   legacyFields();$legacyForm.find(':submit').prop('disabled',false);
  }).fail(function(xhr){if(sequence===legacySequence){$legacyModal.modal('hide');notify('danger',$.financeVoucherFeedback.error(xhr,'Unable to load receipt.'));}});
 });
 $legacyModal.on('hidden.bs.modal',function(){legacySequence++;legacyRow=null;});
 $legacyForm.on('submit',function(e){
  e.preventDefault();if(legacyBusy||!legacyRow||!$.blueUiFeedback.validate($legacyForm))return;
  var row=legacyRow,fields=$legacyForm.serialize();legacyBusy=true;$legacyForm.find(':submit').prop('disabled',true);
  $.blueUiFeedback.confirm({title:'Update receipt?',text:'The existing receipt correction and approval policy will apply.',confirmText:'Update'}).then(function(ok){
   if(!ok){legacyBusy=false;$legacyForm.find(':submit').prop('disabled',false);return;}
   $.ajax({url:$root.attr('data-legacy-edit-base')+'/'+encodeURIComponent(row.print_source_id),type:'POST',data:fields,dataType:'json',headers:{Accept:'application/json'}})
    .done(function(res){$legacyModal.modal('hide');notify('success',res.message);loadHistory();})
    .fail(function(xhr){if(xhr.status===422&&xhr.responseJSON?.errors)$.blueValidationFeedback.showErrors($legacyForm,xhr.responseJSON.errors);notify('danger',$.financeVoucherFeedback.error(xhr,'Receipt update failed.'));})
    .always(function(){legacyBusy=false;$legacyForm.find(':submit').prop('disabled',false);});
  },function(){legacyBusy=false;$legacyForm.find(':submit').prop('disabled',false);});
 });
 @endcan
 @can('finance ppr delete')
 var legacyDeleteBusy=false;
 $root.on('click','.pr-legacy-delete',function(){
  if(legacyDeleteBusy||!window.Swal)return;var row=$(this).data('receipt');legacyDeleteBusy=true;
  Swal.fire({title:'Delete receipt?',text:'The existing financial guards retain posted history.',icon:'warning',input:'textarea',inputPlaceholder:'Reason',showCancelButton:true,confirmButtonText:'Delete',inputValidator:function(value){return $.trim(value||'').length<3?'Enter a reason (at least 3 characters).':undefined;}}).then(function(result){
   if(!result.isConfirmed){legacyDeleteBusy=false;return;}
   $.ajax({url:@json(route('booking.customer.destroy')),type:'DELETE',data:{id:row.print_source_id,delete_reason:$.trim(result.value),_token:$('meta[name="csrf-token"]').attr('content')},dataType:'json',headers:{Accept:'application/json'}})
    .done(function(res){notify('success',res.message);loadHistory();})
    .fail(function(xhr){notify('danger',$.financeVoucherFeedback.error(xhr,'Receipt deletion failed.'));})
    .always(function(){legacyDeleteBusy=false;});
  },function(){legacyDeleteBusy=false;});
 });
 @endcan
 var loadBookings=function(){
  return ajax($root.attr('data-options-url'),'GET').done(function(res){
   bookings=res.data||[];var customers={};
   bookings.forEach(function(b){customers[b.customer_id]=b.customer;});
   var $select=$('#prCustomer').empty().append($('<option>',{value:'',text:'Select customer'}));
   Object.keys(customers).sort(function(a,b){return customers[a].localeCompare(customers[b]);})
     .forEach(function(id){$select.append($('<option>',{value:id,text:customers[id]}));});
   drawBookings();
  }).fail(function(xhr){notify('danger',xhr.responseJSON&&xhr.responseJSON.message||'Unable to load bookings');});
 };
 var showDetails=function(id){
  $('#prDetailsTitle').text('Receipt details');$('#prDetailsBody').text('Loading…');
  $('#prDetailsModal').modal('show');
  ajax($root.attr('data-details-base')+'/'+encodeURIComponent(id),'GET').done(function(res){
   var item=res.receipt,items=res.allocations||[],$body=$('#prDetailsBody').empty();
   $('#prDetailsTitle').text(item.receipt_number+' · '+item.receipt_date);
   $body.append($('<p>').append($('<b>').text('Customer: '),$('<span>').text(item.customer+'   Total: '+money(item.amount))));
   $body.append($('<p>').text(item.narration));
   var $table=$('<table>',{'class':'table table-sm table-bordered'}),$tbody=$('<tbody>');
   $table.append($('<thead>').append($('<tr>').append($('<th>').text('Plot'),$('<th>').text('Booking'),$('<th>').text('Allocated'),$('<th>').text('Print'))));
   items.forEach(function(v){
    var url=$root.attr('data-print-base')+'/'+encodeURIComponent(id)+'/plots/'+encodeURIComponent(v.plot_id)+'/print';
    $tbody.append($('<tr>').append($('<td>').text(v.plot_name),$('<td>').text('#'+v.booking_id),
     $('<td>').text(money(v.amount)),$('<td>').append($('<a>',{'class':'btn btn-sm btn-outline-primary',href:url,target:'_blank',rel:'noopener',text:'Print receipt'}))));
   });
   $body.append($('<div>',{'class':'table-responsive'}).append($table.append($tbody)));
  }).fail(function(xhr){$('#prDetailsBody').text(xhr.responseJSON&&xhr.responseJSON.message||'Unable to load details');});
 };
 columns=$.blueVoucherColumnFilters.init({
  clientRows:true,initialOptions:{head:[],subhead:[],account_relations:[]},
  formSelector:'#prFilterForm',quickSearchSelector:'#prQuickSearch',
  triggerSelector:'#plotReceiptApp .dv-excel-trigger',tableWrapSelector:'.pr-table-wrap',
  getStart:function(){return (page-1)*(Number($('#prLength').val())||25);},
  getLength:function(){return Number($('#prLength').val())||25;},
  getSortColumn:function(){return sort;},getSortDirection:function(){return direction;},
  onSort:function(field,dir){sort=field;direction=dir;},
  onChange:function(){page=1;drawHistory();},
  choicesFor:function(field){return Array.from(new Set(history.map(function(r){return getValue(r,field);}))).sort();}
 });
 $('#prLength').on('change',function(){page=1;drawHistory();});
 $('#prResetFilters').on('click',function(){sort='date';direction='desc';columns.reset();page=1;drawHistory();});
 
 @can('finance plot-receipt edit')
 $('#prHistoryRows').on('click','.pr-edit',function(){
  var id=$(this).attr('data-id');
  $('#prListError').addClass('d-none').text('');
  ajax($root.attr('data-details-base')+'/'+encodeURIComponent(id),'GET').done(function(result){
   var receipt=result.receipt;
   editReceiptId=Number(id);editAllocations=result.allocations||[];pendingKey=null;
   editAllocations.forEach(function(allocation){
    var mapped=bookings.find(function(b){return Number(b.booking_id)===Number(allocation.booking_id);});
    if(mapped && allocation.receivable_account_id)mapped.receivable_account_id=Number(allocation.receivable_account_id);
   });
   $('#prNumber').val(receipt.receipt_number);$('#prDate').val(String(receipt.receipt_date).slice(0,10));
   $('#prCustomer').val(String(receipt.customer_id));$('#prAccount').val(String(receipt.cash_account_id));
   $('#prNarration').val(receipt.narration);$('#prSearch').val('').prop('disabled',true);
   $('#prCreateTitle').text('Edit Plot Receive Payment');$('#prPost').text('Save voucher');
   drawBookings();$('#plotReceiptCreateModal').modal('show');
  }).fail(function(xhr){
   $('#prListError').removeClass('d-none').text(xhr.responseJSON&&xhr.responseJSON.message||'Unable to load full voucher');
  });
 });
 @endcan

 @can('finance plot-receipt edit')
  $('#prHistoryRows').on('click','.pr-narration',function(){
   var id=$(this).attr('data-id'),record=history.find(function(row){return String(row.id)===String(id);});
   if(!record)return;
   $('#prNarrationForm').data('source-id',id);
   $('#prNarrationValue').val(record.narration||'');
   $('#prNarrationError').addClass('d-none').text('');
   $('#prNarrationModal').modal('show');
  });
  $('#prNarrationForm').on('submit',function(event){
   event.preventDefault();
   var $form=$(this),id=$form.data('source-id'),$button=$('#prNarrationSubmit');
   if(!id||$button.prop('disabled')||!$.blueUiFeedback.validate($form))return;
   $button.prop('disabled',true);
  $.blueUiFeedback.confirm({title:'Update voucher narration?',confirmText:'Update'}).then(function(confirmed){
   if(!confirmed){$button.prop('disabled',false);return;}
   $.ajax({
    url:$root.attr('data-details-base')+'/'+encodeURIComponent(id)+'/narration',
    type:'PATCH',contentType:'application/json',dataType:'json',
    headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-TOKEN':$('meta[name="csrf-token"]').attr('content')},
    data:JSON.stringify({narration:$.trim($('#prNarrationValue').val())})
   }).done(function(response){
   if(response.status==='error'){$.blueUiFeedback.notify('error',response.message||'Voucher action failed.');return;}
    $('#prNarrationModal').modal('hide');
    notify('success',response.message||'Narration updated');loadHistory();
   }).fail(function(xhr){
   $.blueUiFeedback.failure($form,xhr,'The voucher action failed.');
    $('#prNarrationError').removeClass('d-none').text(xhr.responseJSON&&xhr.responseJSON.message||'Unable to update narration');
   }).always(function(){$button.prop('disabled',false);});
  },function(){$button.prop('disabled',false);});
  });
  @endcan
  $('#prHistoryRows').on('click','.pr-detail',function(){showDetails($(this).attr('data-id'));});
 @can('finance plot-receipt delete')
 $('#prHistoryRows').on('click','.pr-delete',function(){
  $('#prDeleteForm').data('source-id',$(this).attr('data-id'));
  $('#prDeleteReason').val('');$('#prDeleteError').addClass('d-none').text('');
  $('#prDeleteModal').modal('show');
 });
 $('#prDeleteForm').on('submit',function(event){
  event.preventDefault();
  var $form=$(this),id=$form.data('source-id'),$button=$('#prDeleteSubmit');
  if(!id||$button.prop('disabled')||!$.blueUiFeedback.validate($form))return;
  $button.prop('disabled',true);
  $.blueUiFeedback.confirm({title:'Delete plot voucher?',confirmText:'Delete'}).then(function(confirmed){
   if(!confirmed){$button.prop('disabled',false);return;}
  $.ajax({
   url:$root.attr('data-details-base')+'/'+encodeURIComponent(id),
   type:'DELETE',contentType:'application/json',dataType:'json',
   headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-TOKEN':$('meta[name="csrf-token"]').attr('content')},
   data:JSON.stringify({reason:$.trim($('#prDeleteReason').val())})
  }).done(function(response){
   if(response.status==='error'){$.blueUiFeedback.notify('error',response.message||'Voucher action failed.');return;}
   $('#prDeleteModal').modal('hide');
   notify('success',response.message||'Voucher deleted');
   loadHistory();
  }).fail(function(xhr){
   $.blueUiFeedback.failure($form,xhr,'The voucher action failed.');
   $('#prDeleteError').removeClass('d-none').text(xhr.responseJSON&&xhr.responseJSON.message||'Unable to delete voucher');
  }).always(function(){$button.prop('disabled',false);});
  },function(){$button.prop('disabled',false);});
 });
@endcan
 @can('finance plot-receipt reverse')
 $('#prHistoryRows').on('click','.pr-void',function(){
  $('#prVoidForm').data('source-id',$(this).attr('data-id')).data('request-key',key());
  $('#prVoidReason').val('');$('#prVoidError').addClass('d-none').text('');
  $('#prVoidModal').modal('show');
 });
 $('#prVoidForm').on('submit',function(event){
  event.preventDefault();
  var $form=$(this),id=$form.data('source-id'),$button=$('#prVoidSubmit');
  if(!id||$button.prop('disabled')||!$.blueUiFeedback.validate($form))return;
  $button.prop('disabled',true);
  $.blueUiFeedback.confirm({title:'Reverse plot voucher?',confirmText:'Reverse'}).then(function(confirmed){
   if(!confirmed){$button.prop('disabled',false);return;}
  ajax($root.attr('data-void-base')+'/'+encodeURIComponent(id)+'/reverse','POST',{
   reason:$.trim($('#prVoidReason').val()),effective_date:$('#prVoidDate').val(),request_key:$form.data('request-key')
  }).done(function(response){
   if(response.status==='error'){$.blueUiFeedback.notify('error',response.message||'Voucher action failed.');return;}
   $('#prVoidModal').modal('hide');notify('success',response.message||'Receipt reversed');loadHistory();
  }).fail(function(xhr){
   $.blueUiFeedback.failure($form,xhr,'The voucher action failed.');
   var message=xhr.responseJSON&&xhr.responseJSON.message||'Unable to reverse this receipt';
   $('#prVoidError').removeClass('d-none').text(message);
  }).always(function(){$button.prop('disabled',false);});
  },function(){$button.prop('disabled',false);});
 });
 @endcan
 // Original single-booking PPR form uses the existing booking source writer.
 var fillOriginalCustomers=function(){
  var names={},$customers=$('#prOriginalCustomer').empty();
  $customers.append($('<option>',{value:'',text:'Select customer'}));
  bookings.forEach(function(b){names[b.customer_id]=b.customer;});
  Object.keys(names).sort(function(a,b){return names[a].localeCompare(names[b]);}).forEach(function(id){
   $customers.append($('<option>',{value:id,text:names[id]}));
  });
  $('#prOriginalPlot').empty().append($('<option>',{value:'',text:'Select plot'}));
 };
 $('#prOriginalCustomer').on('change',function(){
  var id=Number($(this).val()),seen={};
  var $plots=$('#prOriginalPlot').empty().append($('<option>',{value:'',text:'Select plot'}));
  bookings.filter(function(b){return Number(b.customer_id)===id;}).forEach(function(b){
   if(seen[b.plot_id])return;seen[b.plot_id]=true;
   $plots.append($('<option>',{value:b.plot_id,text:b.plot+' · Booking #'+b.booking_id}));
  });
 });
 var prVerifiedRows=[],prVerifiedTimer=null,prVerifiedRequest=null;
 var prPickerTarget='original',prTypedRemaining=null,prOriginalMapping=null;
 var clearTypedPprSource=function(){
  $('#prTypedPassedId,#prTypedPassedMethod,#prTypedPassedLabel').val('');
  prTypedRemaining=null;
 };
 var clearPprBankSource=function(){
  prVerifiedRows=[];prOriginalMapping=null;
  $('#prOriginalCounterAccount').val('');
  $('#prOriginalForm [name="amount"]').removeAttr('max');
  $('#prOriginalForm [name="bank_id"],#prOriginalForm [name="t_number"],#prOriginalForm [name="passing_date"],#prOriginalForm [name="cheque_purpose"]').val('');
  $('#prPassedId,#prPassedMethod,#prPassedLabel').val('');
 };
 var loadPprBankSources=function(){
  var selectedPayment=String(prPickerTarget==='typed'
    ?$('#prTypedPayment').val():$('#prOriginalPayment').val());
  var method=selectedPayment==='2'?'online':(selectedPayment==='3'?'cheque':'');
  var customer=Number(prPickerTarget==='typed'?$('#prCustomer').val():$('#prOriginalCustomer').val());
  if(!method||!customer)return;
  if(prVerifiedRequest&&prVerifiedRequest.readyState!==4)prVerifiedRequest.abort();
  var $tbody=$('#prPassedRows').empty().append($('<tr>').append($('<td>',{colspan:5,'class':'text-center text-muted',text:'Loading verified sources…'})));
  $('#prApplyPassed').prop('disabled',true);
  prVerifiedRequest=$.ajax({
   url:@json(url('admin/finance/voucher/passed-sources')),
   type:'GET',dataType:'json',headers:{Accept:'application/json'},
   data:{method:method,direction:'receipt',voucher_series:'PPR',customer_id:customer,search:$('#prPassedSearch').val()}
  }).done(function(result){
   prVerifiedRows=result.data||[];
   $tbody.empty();
   if(!prVerifiedRows.length)$tbody.append($('<tr>').append($('<td>',{colspan:5,'class':'text-center text-muted',text:'No eligible verified source with remaining balance.'})));
   $.each(prVerifiedRows,function(_,item){
    var $row=$('<tr>');
    $row.append($('<td>').append($('<input>',{type:'radio',name:'prPassedChoice',value:item.id,'aria-label':'Select source '+item.reference})));
    $row.append($('<td>').text(item.reference||'—'));
    $row.append($('<td>').text(item.passing_date||'—'));
    $row.append($('<td>').text(item.remaining_amount||'0.00'));
    $row.append($('<td>').text(item.bank||'—'));
    $tbody.append($row);
   });
  }).fail(function(xhr,status){
   if(status==='abort')return;
   $tbody.empty();
   notify('danger',(xhr.responseJSON||{}).message||'Unable to load verified sources.');
  });
 };
 $('#prOriginalPayment').on('change.pprBankPicker',function(){
  prPickerTarget='original';
  $.financeVerifiedSourceNarration.set($('#prOriginalForm [name="detail"]'),null);
  clearPprBankSource();
  $('#prPassedSearch').val('');
  if(['2','3'].includes(String($(this).val())) && Number($('#prOriginalCustomer').val())>0){
   $('#prPassedPickerModal').modal('show');
  }
 });
 $('#prOpenPassedPicker').on('click',function(){
  prPickerTarget='original';
  if(['2','3'].includes(String($('#prOriginalPayment').val())))$('#prPassedPickerModal').modal('show');
 });
 function filterTypedFunding(){
  var bank=String($('#prTypedPayment').val())!=='1',$account=$('#prAccount');
  $account.find('option').each(function(){var $o=$(this);if(!$o.val())return;
   var allowed=Number($o.attr(bank?'data-bank':'data-cash'))===1;
   $o.prop('disabled',!allowed).toggleClass('d-none',!allowed);
  });
  if($account.find('option:selected').prop('disabled'))$account.val('');
 }
 filterTypedFunding();
 $('#prTypedPayment').on('change',function(){
  filterTypedFunding();
  prPickerTarget='typed';
  $.financeVerifiedSourceNarration.set($('#prNarration'),null);
  clearTypedPprSource();
  $('.pr-typed-verified').toggleClass('d-none',String($(this).val())==='1');
  if(['2','3'].includes(String($(this).val())) && !editReceiptId && Number($('#prCustomer').val())>0){
   $('#prPassedSearch').val('');$('#prPassedPickerModal').modal('show');
  }
  pendingKey=null;recalc();
 });
 $('#prTypedOpenPassedPicker').on('click',function(){
  prPickerTarget='typed';
  if(['2','3'].includes(String($('#prTypedPayment').val())))
   $('#prPassedPickerModal').modal('show');
 });
 $('#prPassedPickerModal').on('show.bs.modal',function(event){
  var customer=Number(prPickerTarget==='typed'?$('#prCustomer').val():$('#prOriginalCustomer').val());
  if(!customer){event.preventDefault();notify('danger','Select a customer before choosing a verified source.');return;}
  $(this).css('z-index',1065);
  loadPprBankSources();
 }).on('shown.bs.modal',function(){
  $('.modal-backdrop').last().css('z-index',1060);
  $('body').addClass('modal-open');
 }).on('hidden.bs.modal',function(){
  if($('#prOriginalCreateModal').hasClass('show')
     || $('#plotReceiptCreateModal').hasClass('show'))$('body').addClass('modal-open');
 });
 $('#prPassedSearch').on('input',function(){
  clearTimeout(prVerifiedTimer);
  prVerifiedTimer=setTimeout(loadPprBankSources,250);
 });
 $('#prPassedRows').on('change','input[name="prPassedChoice"]',function(){
  $('#prApplyPassed').prop('disabled',!$(this).val());
 });
 $('#prApplyPassed').on('click',function(){
  var id=$('#prPassedRows input[name="prPassedChoice"]:checked').val();
  var item=prVerifiedRows.find(function(row){return String(row.id)===String(id);});
  if(!item)return;
  var mapping=String(item.funding_account_mapping_id||'');
  var $posting=prPickerTarget==='typed'?$('#prAccount'):$('#prOriginalCounterAccount');
  var $mapped=$posting.find('option').filter(function(){
   return mapping && String(this.value)===mapping && !this.disabled;
  });
  if(!$mapped.length || !@json($activeBankCounterIds ?? []).map(String).includes(mapping)){
   notify('danger',item.funding_error||'Verified source has no active project bank posting account. Check its bank mapping in Settings.');
   return;
  }
  var narration=$.financeVerifiedSourceNarration.set($('#prOriginalForm [name="detail"]'),item);
  if(!narration.ok){
   notify('danger',narration.message);
   return;
  }
  if(prPickerTarget==='typed'){
   var typedNarration=$.financeVerifiedSourceNarration.set($('#prNarration'),item);
   if(!typedNarration.ok){
    notify('danger',typedNarration.message);
    return;
   }
   $('#prTypedPassedId').val(item.id);$('#prTypedPassedMethod').val(item.method);
   $('#prTypedPassedLabel').val((item.method==='online'?'Online: ':'Cheque: ')+
      item.reference+' · Available '+item.remaining_amount);
   $posting.val(mapping).trigger('change');
   prTypedRemaining=Number(item.remaining_amount);
   $('#prPassedPickerModal').modal('hide');
   pendingKey=null;recalc();
   return;
  }
  prOriginalMapping=mapping;
  $posting.val(mapping).trigger('change');
  $('#prPassedId').val(item.id);$('#prPassedMethod').val(item.method);
  $('#prPassedLabel').val((item.method==='online'?'Online: ':'Cheque: ')+item.reference+' · Available '+item.remaining_amount);
  $('#prOriginalForm [name="t_number"]').val(item.reference);
  $('#prOriginalForm [name="passing_date"]').val(String(item.passing_date||'').slice(0,10));
  // PPR slip reference remains its own unique receipt identity. The bank
  // instrument reference is recorded separately as t_number + immutable claim.
  // The slip reference is a separate, required operator-supplied identity.
  // Do NOT copy a project-specific voucher preview here: it can collide
  // with another project's PPR slip in the global legacy ledger lookup.
  $('#prOriginalForm [name="amount"]').val(item.remaining_amount).attr('max',item.remaining_amount);
  // Preserve typed PPR narration. The verified source evidence has been
  // appended once, not replaced with the management purpose.
  if(item.method==='cheque')$('#prOriginalForm [name="cheque_purpose"]').val(item.purpose||'');
  var $bank=$('#prOriginalForm [name="bank_id"]'),bankText=String(item.bank||'').trim().toLowerCase();
  if(bankText){
   var option=$bank.find('option').filter(function(){return $(this).text().trim().toLowerCase()===bankText;}).first();
   if(option.length)$bank.val(option.val()).trigger('change');
  }
  $('#prPassedPickerModal').modal('hide');
 });
 $('#prOriginalPayment').on('change',function(){
  var bank=String($(this).val())!=='1',cheque=String($(this).val())==='3';
  $('.pr-original-bank').toggleClass('d-none',!bank);
  $('.pr-original-cheque').toggleClass('d-none',!cheque);
  // Keep the opposite posting account limited to Cash for cash receipts
  // and active selected-project Banks for cleared Cheque/Online receipts.
  var $counter=$('#prOriginalCounterAccount');
  $counter.find('option').each(function(){
   var $option=$(this);
   if(!$option.val())return;
   var allowed=bank?Number($option.attr('data-bank'))===1
                   :Number($option.attr('data-cash'))===1;
   $option.prop('disabled',!allowed).toggleClass('d-none',!allowed);
  });
  if($counter.find('option:selected').prop('disabled')){
   $counter.val('').trigger('change');
  }
  $('#prOriginalForm [name="t_number"],#prOriginalForm [name="bank_id"],#prOriginalForm [name="passing_date"]').prop('required',bank);
  $('#prOriginalForm [name="cheque_purpose"]').prop('required',cheque);
 });
 $('#prNewVoucher').on('click.originalPpr',function(){
  $('#prOriginalForm').removeData('saved');$('#prOriginalSave').prop('disabled',false);$('#prOriginalForm')[0].reset();$('#prOriginalError').addClass('d-none').text('');
  fillOriginalCustomers();$('#prOriginalPayment').trigger('change');
  ajax($root.attr('data-number-preview-url'),'GET').done(function(data){
   $('#prOriginalNumber').val(data.voucher_number);
  }).fail(function(){
   notify('danger','Cannot refresh PPR number.');
  });
 });
 $('#prOriginalForm').on('submit',function(event){
  event.preventDefault();
  var $form=$(this),$save=$('#prOriginalSave');
  if($save.prop('disabled')||!$.blueUiFeedback.validate($form))return;
  var bankPayment=['2','3'].includes(String($('#prOriginalPayment').val()));
  if(bankPayment&&(!$('#prPassedId').val()||!$('#prPassedMethod').val()||String($('#prOriginalCounterAccount').val())!==prOriginalMapping)){
   notify('danger','Select a cleared Cheque or confirmed Online transaction before saving.');return;
  }

  $save.prop('disabled',true);
  $('#prOriginalError').addClass('d-none');
  $.blueUiFeedback.confirm({title:'Save plot receipt?',confirmText:'Yes, Save'}).then(function(confirmed){
  if(!confirmed){$save.prop('disabled',false);return;}
  $.ajax({url:$form.attr('action'),type:'POST',data:$form.serialize(),dataType:'json',
   headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}})
   .done(function(response){
    $form.data('saved',true);
    notify('success',response.message||'PPR voucher saved.').then(function(ok){if(ok){$('#prOriginalCreateModal').modal('hide');loadHistory();}});
   }).fail(function(xhr){
    $.blueValidationFeedback.showErrors($form,(xhr.responseJSON||{}).errors||{});
    notify('danger',$.financeVoucherFeedback.error(xhr,'PPR voucher could not be saved.'));
   }).always(function(){$save.prop('disabled',!!$form.data('saved'));});
  },function(){$save.prop('disabled',false);});
 });
 $('#prOriginalCustomer').on('change.pprParty',function(){
  clearPprBankSource();
  $.financeVerifiedSourceNarration.set($('#prOriginalForm [name="detail"]'),null);
 });
 $('#prCustomer').on('change',function(){
  if(!editReceiptId){
   clearTypedPprSource();
   $.financeVerifiedSourceNarration.set($('#prNarration'),null);
  }
  drawBookings();
 });
 $('#prSearch').on('input',drawBookings);
 $('#prBookingRows').on('change','.pr-check',function(){$(this).closest('tr').toggleClass('pr-picked',$(this).prop('checked'));recalc();})
  .on('input','.pr-amount',recalc);
 $('#prNumber,#prDate,#prAccount,#prNarration').on('input change',recalc);
 $('#plotReceiptCreateModal').on('show.bs.modal',function(){$('#prPost').removeData('saved');$('#prAlert').addClass('d-none');recalc();});
 $('#prPost').on('click',function(){
  if(busy||$('#prPost').data('saved'))return;var state=recalc();
  if(!state.valid){var fields=[];['prDate','prCustomer','prAccount','prNarration'].forEach(function(id){var $f=$('#'+id);if(!$.trim($f.val()))fields.push({field:$f,message:'This field is required.'});});
   state.rows.forEach(function(row){var $f=$('.pr-amount[data-amount="'+row.booking_id+'"]');if(!(Number($f.val())>0))fields.push({field:$f,message:'Enter a positive amount.'});});
   if(fields.length)$.blueValidationFeedback.showFields(fields);else $.blueValidationFeedback.tone();
   notify('danger','Complete the required fields and select valid plot allocations and bank source before saving.');return;}
  busy=true;recalc();
  $.blueUiFeedback.confirm({title:editReceiptId?'Update plot receipt?':'Post plot receipt?',confirmText:editReceiptId?'Yes, Update':'Yes, Save'}).then(function(confirmed){
  if(!confirmed){busy=false;recalc();return;}
  if(!pendingKey)pendingKey=key();
  var payload={customer_id:Number($('#prCustomer').val()),receipt_number:$.trim($('#prNumber').val()),
   date:$('#prDate').val(),amount:state.sum.toFixed(2),cash_account_id:Number($('#prAccount').val()),
   narration:$.trim($('#prNarration').val()),request_key:pendingKey,
   payment_type:Number($('#prTypedPayment').val())||1,
   passed_source_method:$('#prTypedPassedMethod').val()||null,
   passed_source_id:$('#prTypedPassedId').val()?Number($('#prTypedPassedId').val()):null,
   allocations:state.rows.map(function(row){return {booking_id:row.booking_id,plot_id:row.plot_id,
    receivable_account_id:row.receivable_account_id,
    amount:Number($('.pr-amount[data-amount="'+row.booking_id+'"]').val()).toFixed(2)};})};
  var url=editReceiptId?$root.attr('data-details-base')+'/'+editReceiptId:$root.attr('data-post-url');
  $.ajax({url:url,type:editReceiptId?'PATCH':'POST',contentType:'application/json',dataType:'json',
   headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest','X-CSRF-TOKEN':$('meta[name="csrf-token"]').attr('content')},
   data:JSON.stringify(payload)}).done(function(res){
   var wasEdit=!!editReceiptId;
   pendingKey=null;editReceiptId=null;editAllocations=[];
   $('#prPost').data('saved',true);
   notify('success',res.message||(wasEdit?'Plot Receipt updated.':'Plot Receipt posted.')).then(function(ok){if(ok){$('#plotReceiptCreateModal').modal('hide');$('#prNumber,#prNarration,#prCustomer,#prSearch').val('');drawBookings();loadHistory();}});
  }).fail(function(xhr){
   var error=xhr.responseJSON||{};
   notify('danger',error.message||Object.values(error.errors||{}).flat().join(' ')||'Receipt was rejected');
  }).always(function(){busy=false;recalc();});
  },function(){busy=false;recalc();});
 });
 loadBookings();loadHistory();
 });
})(jQuery);
</script>
@endsection
