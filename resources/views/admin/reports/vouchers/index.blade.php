@extends('admin.layouts.master')
@section('title', $title)
@section('content')
@php($registerSkeletonWidths = [40, 72, 68, 70, 84, 66, 62, 54])
<style>
body.jv-directory-active{overflow:hidden!important}
.main-content.page-content:has(> .jv-page){height:auto!important;min-height:0!important;overflow:visible!important;padding-bottom:0!important}
.jv-page{padding:8px 10px;background:#edf3ff;height:var(--jv-viewport-height,calc(100dvh - 155px))!important;max-height:var(--jv-viewport-height,calc(100dvh - 155px))!important;min-height:0!important;display:flex;flex-direction:column;gap:8px;overflow:hidden!important;box-sizing:border-box}
.jv-head{flex:0 0 auto}
.jv-head{background:#e8f0ff;border-bottom:2px solid #0673f9;border-radius:8px;display:flex;align-items:center;justify-content:space-between;padding:11px 14px;gap:10px}
.jv-head h4{margin:0;font-size:19px;font-weight:700;color:#0861d4}
.jv-head small{color:#6c7d91;font-size:13px}
.jv-card{flex:1 1 auto;min-height:0;display:flex;flex-direction:column;padding:8px;overflow:hidden}
.jv-table-wrap{min-height:0;flex:1 1 auto;overflow:hidden;display:flex;flex-direction:column}
.jv-record-scroll{flex:1 1 auto;min-height:0;overflow-y:auto;overflow-x:auto;overscroll-behavior:contain}
.jv-record-scroll .jv-table{margin-bottom:0}
.jv-card .dataTables_wrapper>.d-flex{flex:0 0 auto}
.jv-card .dataTables_wrapper>.jv-footer{flex:0 0 auto;min-height:35px;background:#fff}
.jv-table{width:100%!important;margin:0}
.jv-table thead tr:first-child th{position:sticky;top:0;z-index:3}
.jv-actions{display:flex;flex-wrap:nowrap;gap:4px;align-items:center}
.jv-actions .btn{padding:4px 8px;white-space:nowrap;font-size:13px}
.jv-footer{border-top:1px solid #dde6f4;padding-top:8px}
.jv-footer .dataTables_info,.jv-footer .dataTables_paginate{font-size:13px}
.jv-card .dataTables_wrapper{display:flex;flex-direction:column;flex:1 1 auto;min-height:0;overflow:hidden}
.jv-card .dataTables_wrapper>.row{margin-left:0;margin-right:0}
.jv-card .dataTables_processing{z-index:5}
.jv-modal .modal-dialog{max-width:min(1180px,96vw);width:96vw;height:calc(100vh - 48px);margin:24px auto}
.jv-modal .modal-content{height:100%;overflow:hidden}
.jv-modal .modal-header{background:#e9f1ff;border-bottom:2px solid #0676ff;padding:10px 14px}
.jv-modal .modal-header .modal-title{font-size:17px;color:#0861d4;font-weight:700}
.jv-modal .modal-body{padding:0;min-height:0;position:relative}
.jv-modal iframe{width:100%;height:100%;border:0;display:block}
.jv-modal .jv-load{position:absolute;inset:0;background:#fff;z-index:2;display:flex;align-items:center;justify-content:center;gap:9px;color:#1764c3}
.jv-modal .jv-load.d-none{display:none!important}
.jv-modal .modal-footer{padding:7px 12px}
.jv-page .btn-primary{background:#087cfa;border-color:#087cfa}
.jv-page .btn,.jv-card .dataTables_length,.jv-card .dataTables_filter{font-size:13px}
.jv-page .badge-warning{background:#f5b51e;color:#231d12}

.jv-table{border-collapse:separate;border-spacing:0}
.jv-filter-heading{white-space:nowrap}
</style>
<div class="content-wrapper bm-ui bm-voucher-directory jv-page" style="--voucher-accent:#087cfa;--voucher-tint:#e7efff">
 <div class="jv-head">
  <div><h4>{{ $title }}</h4><small>Selected project records · {{ \App\Services\Finance\FinanceWorkflowAccess::normalErpMode() ? 'Standard voucher register' : 'Approval-aware voucher register' }}</small></div>
  <x-finance.voucher-directory-actions :approvals="true">
   @if($type !== 'SV' && auth()->user()?->can('finance '.strtolower($type).' create'))
                    <button type="button" id="jv-add" class="btn btn-primary btn-sm"><i class="fas fa-plus mr-1"></i> New {{ $type }} Voucher</button>
                    @endif
  </x-finance.voucher-directory-actions>
 </div>
 @if(session('success'))<div class="alert alert-success m-0" role="status">{{ session('success') }}</div>@endif
 @if($errors->any())<div class="alert alert-danger m-0">{{ $errors->first() }}</div>@endif
 <x-finance.voucher-table-card class="jv-card">
  @include('admin.partials.table-export-placeholder')
  <div id="jv-list-error" class="alert alert-warning d-none" role="alert"></div>
  <div class="jv-table-wrap">
   <table id="jv-directory" class="table table-sm table-bordered table-hover jv-table" data-skeleton-widths='@json($registerSkeletonWidths)'>
    <thead>
     <tr>
      @foreach(['id'=>'ID','voucher_number'=>'Voucher #','reference'=>'Reference','date'=>'Date','description'=>'Description','total_debit'=>'Amount'] as $field=>$title)
      <th class="jv-filter-heading"><span>{{ $title }}</span><button type="button" class="bm-column-heading-trigger" data-field="{{ $field }}" data-col="{{ $loop->index }}" aria-label="Sort or filter {{ $title }}" aria-haspopup="dialog" aria-expanded="false"><i class="fas fa-caret-down"></i></button></th>
      @endforeach
      @if(in_array($type,['JV','SV'],true))<th class="jv-filter-heading"><span>Status</span><button type="button" class="bm-column-heading-trigger" data-field="approval_status" data-col="6" aria-label="Filter status" aria-haspopup="dialog" aria-expanded="false"><i class="fas fa-caret-down"></i></button></th>@endif
      <th>Actions</th>
     </tr>
    </thead><tbody>
      @include('admin.partials.table-skeleton-rows', ['columnWidths' => $registerSkeletonWidths])
    </tbody>
   </table>
  </div>
 </x-finance.voucher-table-card>
</div>
<div class="modal fade jv-modal" id="jv-entry" tabindex="-1" role="dialog" aria-hidden="true">
 <div class="modal-dialog" role="document"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="jv-entry-title">{{ $type === 'SV' ? 'Sales Voucher' : 'Journal Voucher' }}</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close"><span>&times;</span></button></div>
  <div class="modal-body"><div class="jv-load" id="jv-loading"><span class="spinner-border spinner-border-sm"></span> Loading voucher form...</div><iframe id="jv-entry-frame" title="Journal Voucher Form" src="about:blank"></iframe></div>
  <div class="modal-footer"><a id="jv-open-tab" class="btn btn-sm btn-outline-primary" target="_blank" rel="noopener">Open in new tab</a><button class="btn btn-sm btn-secondary" type="button" data-dismiss="modal">Close</button></div>
 </div></div>
</div>
<div class="modal fade" id="deleteModal" tabindex="-1" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered"><div class="modal-content">
  <div class="modal-header bg-danger text-white"><h5 class="modal-title">{{ $type === 'SV' ? 'Delete Sales Voucher' : 'Reverse Journal Voucher' }}</h5><button class="close text-white" type="button" data-dismiss="modal"><span>&times;</span></button></div>
  <form id="deleteForm" method="POST" novalidate>
   @csrf @method('DELETE')
   <input type="hidden" name="request_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
   <div class="modal-body">
    <p class="text-muted mb-3">{{ $type === 'SV' ? 'Pending vouchers are withdrawn without posting. Posted vouchers are archived with their accounting history preserved.' : 'This reverses posted accounting entries while preserving their history.' }}</p>
    <div class="form-group mb-3">
     <label for="jv-reversal-date" class="font-weight-bold">{{ $type === 'SV' ? 'Effective Date *' : 'Reversal Date *' }}</label>
     <input type="date" id="jv-reversal-date" name="effective_date" value="{{ now()->toDateString() }}" class="form-control" required>
    </div>
    <div class="form-group mb-0">
     <label for="jv-reversal-reason" class="font-weight-bold">Reason *</label>
     <textarea id="jv-reversal-reason" name="reason" maxlength="200" rows="3" class="form-control" placeholder="{{ $type === 'SV' ? 'Reason for deletion' : 'Explain the reversal' }}" required></textarea>
    </div>
   </div>
   <div class="modal-footer d-flex justify-content-end">
    <button type="button" class="btn btn-outline-secondary btn-sm" data-dismiss="modal">Cancel</button>
    <button class="btn btn-danger btn-sm" type="submit">{{ $type === 'SV' ? 'Confirm Delete' : 'Confirm Reversal' }}</button>
   </div>
  </form>
 </div></div>
</div>
@endsection
@section('js')
<script>
$(function(){
 'use strict';
 var $table=$('#jv-directory'),timer=null,table=null,entryUrl='';
 var filterText={},dateRange={from:'',to:''},statusChoices=['Pending','Approved','Rejected','Posted'];
 var selectedStatuses=statusChoices.slice(),$activeFilter=null;
 var filter=$.financeVoucherComponents.createFilter({kind:'heading'});
 var initialOrder=[[0,'desc']];
 $('body').addClass('jv-directory-active');
 function fitJournalDirectory(){
  var $page=$('.jv-page'),top=$page.offset().top;
  var footer=$('.main-footer:visible').first().outerHeight()||38;
  var available=Math.max(320,$(window).height()-top-footer-3);
  $page.css('--jv-viewport-height',available+'px');
 }
 fitJournalDirectory();
 $(window).on('resize.journalDirectory',fitJournalDirectory);
 var baseUrl=@json($type==='SV'?route('sales.voucher.index'):route('journal.voucher.index'));
 var createUrl=@json($type==='SV'?route('sales.voucher.create'):route('journal.voucher.create'));
 function esc(value){return $('<div>').text(value==null?'':String(value)).html();}
 function reloadFilters(){
  clearTimeout(timer);
  timer=setTimeout(function(){table.ajax.reload(null,true);},240);
 }
 $table.find('tbody .bm-cell-skeleton-row').remove();
 if($.financeVoucherFeedback)$.financeVoucherFeedback.bindTableSkeleton($table);
 table=$table.DataTable({
  processing:false,serverSide:true,autoWidth:false,pageLength:25,
  order:initialOrder,orderCellsTop:true,
  dom:'rt<"jv-footer"ip>',
  ajax:{url:baseUrl,type:'GET',error:function(xhr){
   if(xhr.statusText==='abort')return;
   $.financeVoucherFeedback.tableSkeleton($table,false);
   $('#jv-list-error').text($.financeVoucherFeedback.error(xhr,'Voucher records could not be loaded.')).removeClass('d-none');
  },data:function(req){
   $('#jv-list-error').addClass('d-none').empty();
   req.columns[0].search.value=filterText.id||'';
   req.excel_text=$.extend({},filterText);
   delete req.excel_text.id;
   req.excel_date_from=dateRange.from;
   req.excel_date_to=dateRange.to;
   if(!selectedStatuses.length)req.excel_status_empty=1;
   else if(selectedStatuses.length!==statusChoices.length)req.excel_values={approval_status:selectedStatuses};
  }},
  columns:[
   {data:'id',name:'id'},
   {data:'voucher_number',name:'voucher_number',render:$.fn.dataTable.render.text()},
   {data:'reference',name:'reference',render:$.fn.dataTable.render.text()},
   {data:'date',name:'date',render:$.fn.dataTable.render.text()},
   {data:'description',name:'description',render:$.fn.dataTable.render.text()},
   {data:'total_debit',name:'total_debit',className:'text-right',render:function(v){return Number(v||0).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});}},
   @if(in_array($type,['JV','SV'],true))
   {data:'approval_status',orderable:false,searchable:false,render:function(value,renderType,row){
    if(renderType!=='display')return value||'';
    var colors={pending:'warning',approved:'success',rejected:'danger',posted:'secondary'};
    var key=String(value||'posted').toLowerCase();
    var title=row.approval_approver?'Assigned to '+row.approval_approver:'';
    if(row.approval_reason)title+=' · '+row.approval_reason;
    return '<span class="badge badge-'+(colors[key]||'secondary')+'" title="'+esc(title)+'">'+esc(value||'Posted')+'</span>';
   }},
   @endif
   {data:'actions',orderable:false,searchable:false,render:function(html){return html||'';}}
  ],
  drawCallback:function(){
   $table.find('td .btn-group').removeClass('btn-group').addClass('jv-actions');
   $table.find('td .jv-actions .btn').each(function(){
    var $b=$(this);
    if($b.hasClass('btn-warning'))$b.removeClass('btn-warning').addClass('btn-outline-primary').attr('title','Edit voucher').html('<i class="fas fa-edit"></i>');
    if($b.hasClass('btn-danger'))$b.removeClass('btn-danger').addClass('btn-outline-danger').attr('title','Reverse voucher').html('<i class="fas fa-undo"></i>');
    if($b.hasClass('btn-info'))$b.removeClass('btn-info').addClass('btn-outline-primary').attr('title','Print voucher').html('<i class="fas fa-print"></i>');
   });
   $.blueVoucherRegisterActions.enhance($table);
  },
  language:{emptyTable:'No vouchers found.',processing:'Loading vouchers...'}
 });
 // DataTables creates its toolbar and pagination outside the table.
 // Scroll only the rows/header region; toolbar and pagination remain visible.
 $table.wrap('<div class="jv-record-scroll"></div>');
 fitJournalDirectory();
 function closeFilter(){
  filter.close();
  if($activeFilter)$activeFilter.attr('aria-expanded','false');
  $activeFilter=null;
 }
 function updateFilterButtons(){
  $table.find('.bm-column-heading-trigger').each(function(){
   var $button=$(this),field=$button.data('field');
   var active=field==='date'?dateRange.from||dateRange.to:
    field==='approval_status'?selectedStatuses.length!==statusChoices.length:filterText[field];
   $button.toggleClass('bm-column-active',!!active);
  });
 }
 $table.on('click','.bm-column-heading-trigger',function(event){
  event.preventDefault();event.stopPropagation();
  var $button=$(this),field=$button.data('field'),same=$activeFilter&&$activeFilter.is($button);
  closeFilter();
  if(same)return;
  $activeFilter=$button.attr('aria-expanded','true');
  var $heading=$button.closest('th');
  filter.setTitle($heading.find('span').first().text());
  filter.$sort.toggle(field!=='approval_status');
  switch($.financeVoucherComponents.filterKind($heading.find('span').first().text())){
   case 'date':
    filter.dates(dateRange,function(key,value){
     var candidate=$.extend({},dateRange);
     candidate[key]=value;
     var invalid=candidate.from&&candidate.to&&candidate.from>candidate.to;
     filter.$control.find('.fvc-date-input').toggleClass('is-invalid',!!invalid);
     if(invalid)return;
     dateRange=candidate;updateFilterButtons();reloadFilters();
    });
    break;
   case 'choices':
    filter.choices(statusChoices,selectedStatuses,function(values){
     selectedStatuses=values;updateFilterButtons();reloadFilters();
    });
    break;
   default:
    filter.search(filterText[field],function(value){
     filterText[field]=$.trim(value);updateFilterButtons();reloadFilters();
    });
    filter.$control.find('input').attr('maxlength',100);
  }
  filter.position($button);
  filter.$control.find('input[type="search"]').first().trigger('focus');
 });
 filter.$sort.on('click','button',function(){
  if(!$activeFilter)return;
  var column=Number($activeFilter.data('col'));
  closeFilter();clearTimeout(timer);table.order([[column,$(this).data('direction')]]).draw();
 });
 filter.$clear.on('click',function(){
  if(!$activeFilter)return;
  var field=$activeFilter.data('field'),column=Number($activeFilter.data('col'));
  if(field==='date')dateRange={from:'',to:''};
  else if(field==='approval_status')selectedStatuses=statusChoices.slice();
  else delete filterText[field];
  if(table.order()[0]?.[0]===column)table.order(initialOrder);
  closeFilter();updateFilterButtons();reloadFilters();
 });
 $(document).on('pointerdown.jvFilter',function(event){
  if(!$(event.target).closest(filter.$popup).length&&!$(event.target).closest('.bm-column-heading-trigger').length)closeFilter();
 }).on('keydown.jvFilter',function(event){
  if(event.key==='Escape'&&$activeFilter){$activeFilter.trigger('focus');closeFilter();}
 });
 $('.jv-record-scroll').on('scroll',closeFilter);
 var $reset=$('<button>',{type:'button','class':'btn btn-sm btn-outline-secondary',text:'Reset Filters'}).on('click',function(){
  filterText={};dateRange={from:'',to:''};selectedStatuses=statusChoices.slice();
  table.order(initialOrder);closeFilter();updateFilterButtons();reloadFilters();
 });
 $.financeVoucherComponents.attachDataTablePager($table);
 $('.jv-card .fvc-pagination-footer').first().append($reset);
 $.blueModernDirectoryTools.mountServerTable({
  table:$table,api:table,card:'.jv-card',title:@json($type === 'SV' ? 'Sales Voucher Register' : 'Journal Voucher Register'),
  readRow:function(row){
   return [row.id,row.voucher_number,row.reference,row.date,row.description,Number(row.total_debit||0).toFixed(2),row.approval_status];
  }
 });
 function openEntry(url,title){
  entryUrl=url;var separator=url.indexOf('?')>=0?'&':'?';
  $('#jv-entry-title').text(title);
  $('#jv-open-tab').attr('href',url);
  $('#jv-loading').addClass('d-none');
  if($.financeVoucherFeedback)$.financeVoucherFeedback.skeleton($('#jv-entry .modal-body'),true);
  $('#jv-entry-frame').attr('src',url+separator+'embed=1');
  $('#jv-entry').modal('show');
 }
 $('#jv-add').on('click',function(){openEntry(createUrl,@json($type==='SV'?'Add New Sales Voucher':'Add New Journal Voucher'));});
 $table.on('click','a[href*="/journal-vouchers/"],a[href*="/journal-voucher/"]',function(e){
  // The real edit route is /admin/journal-vouchers/{id}/edit (plural).
  // Handle only the JV page; print links remain unchanged.
  if($(this).attr('target')==='_blank')return;
  var url=$(this).attr('href');
  if(!url || url.indexOf('/edit')===-1)return;
  e.preventDefault();
  // Inspect edit authorization before embedding. Laravel's exception screen
  // must NEVER be rendered as a nested voucher form on HTTP 403/409/404.
  var label=url.indexOf('resubmit=1')!==-1?
    'Revise & Resubmit Rejected Journal Voucher':'Edit Journal Voucher';
  $.ajax({url:url,type:'GET',headers:{Accept:'application/json'}})
   .done(function(){openEntry(url,label);})
   .fail(function(xhr){
    var message=$.financeVoucherFeedback?
      $.financeVoucherFeedback.error(xhr,'This voucher cannot be edited in its current state.'):
      'This voucher cannot be edited in its current state.';
    if($.financeVoucherFeedback)$.financeVoucherFeedback.toast('error',message);
   });
 });
 $('#jv-entry-frame').on('load',function(){
  if(!entryUrl)return;
  if($.financeVoucherFeedback)$.financeVoucherFeedback.skeleton($('#jv-entry .modal-body'),false);
  try{
   var $doc=$(this).contents(),$form=$doc.find('#journalForm');
   // Nested master layout has its own global preloader. Remove it in embed mode.
   $doc.find('#load_screen,.preloader').hide();
   // The nested page must not inherit AdminLTE's collapsed sidebar offset.
   $doc.find('body').removeClass('sidebar-mini sidebar-collapse layout-fixed layout-navbar-fixed');
   $doc.find('.main-content.page-content,.content-wrapper').css({'margin-left':'0','margin-right':'0','width':'100%','max-width':'100%'});
   $doc.find('.content-wrapper > .content > .container-fluid').css({'margin-left':'0','margin-right':'0','padding-left':'0','padding-right':'0'});
   if($doc.find('.alert-success').length){
    $('#jv-entry').modal('hide');table.ajax.reload(null,false);return;
   }
   // Native form redirects back to index after create. Do not leave an index inside the modal.
   if(!$form.length){
    var $success=$doc.find('.alert-success');
    if($success.length){$('#jv-entry').modal('hide');table.ajax.reload(null,false);return;}
    $('#jv-loading').removeClass('d-none').html('<span class="text-danger">Voucher form failed to render. Use Open in new tab.</span>');return;
   }
   $('#jv-loading').addClass('d-none');
  }catch(ex){$('#jv-loading').removeClass('d-none').html('<span class="text-danger">Form unavailable. Open in a new tab.</span>');}
 });
 // Close the iframe modal and refresh exactly once after an AJAX save.
 // Dismissal without saving never triggers a list query or a skeleton.
 $(document).on('finance:journal-saved.fvc',function(_,response){
  $.blueUiFeedback.notify('success',(response&&response.message)||'Journal Voucher saved.');
  $('#jv-entry').modal('hide');
  table.ajax.reload(null,false);
 });
 $('#jv-entry').on('hidden.bs.modal',function(){
  entryUrl='';
  if($.financeVoucherFeedback)$.financeVoucherFeedback.skeleton($('#jv-entry .modal-body'),false);
  $('#jv-entry-frame').attr('src','about:blank');
  $('#jv-loading').addClass('d-none').text('Loading voucher form...');
 });
 $table.on('click','.delete-btn',function(){
  var id=$(this).data('id');
  $('#deleteForm').attr('action',@json(route('journal.voucher.delete',':id')).replace(':id',id));
  $('#deleteModal').modal('show');
 });
 $('#deleteForm').on('submit.fvcJournalReverse',function(event){
  event.preventDefault();
  var $form=$(this),$button=$form.find('button[type="submit"]');
  if($form.data('fvc-busy'))return;
  if(!$.blueUiFeedback||!$.blueValidationFeedback){if($.blueUiFeedback)$.blueUiFeedback.notify('error','Shared confirmation and validation are unavailable. Refresh before reversing.');return;}
  $.blueValidationFeedback.clear($form);
  if(!$.blueUiFeedback.validate($form))return;
  if(!$.blueUiFeedback.available()){ $.blueUiFeedback.notify('error','Confirmation is unavailable. Refresh before reversing.');return; }
  $form.data('fvc-busy',true);$button.prop('disabled',true);
  var deleting=@json($type==='SV');
  $.blueUiFeedback.confirm({title:deleting?'Delete Sales Voucher?':'Reverse Journal Voucher?',text:deleting?'Withdraw or archive this voucher using its current lifecycle state?': 'Post the reversal for this voucher on the selected effective date?',confirmText:deleting?'Confirm Delete':'Confirm Reversal'}).then(function(confirmed){
   if(!confirmed){$form.data('fvc-busy',false);$button.prop('disabled',false);return;}
   $.ajax({url:$form.attr('action'),type:'POST',data:$form.serialize(),dataType:'json',headers:{Accept:'application/json'}}).done(function(response){
    if(response&&response.status==='success'){
     $('#deleteModal').modal('hide');$.blueUiFeedback.notify('success',response.message||'Voucher action completed.');table.ajax.reload(null,false);
    }else $.blueUiFeedback.notify('error','The voucher action was not confirmed by the server.');
   }).fail(function(xhr){$.blueUiFeedback.failure($form,xhr,'Voucher cannot be reversed in its current status.');}).always(function(){
    $form.data('fvc-busy',false);$button.prop('disabled',false);
   });
  },function(){$form.data('fvc-busy',false);$button.prop('disabled',false);});
 });
});
</script>
@endsection
