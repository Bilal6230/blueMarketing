/* Main Account, Party Account and Joint Account: jQuery-only shared directory.
   Existing server-side financial forms, status audit and mapping handlers remain
   the source of truth. This script handles presentation and safe client filtering. */
(function($){
'use strict';
if(!$)return;
// Compact permission data is escaped as an HTML attribute. Build rows using text nodes
// for both initial load and AJAX refresh (never evaluate script from fetched HTML).
function permissionDirectoryRows(table) {
 const data=JSON.parse(table.getAttribute('data-permission-rows')||'[]');
 const canEdit=table.getAttribute('data-permission-edit')==='1',canDelete=table.getAttribute('data-permission-delete')==='1';
 return data.map(([id,name,guard,updated],index)=>{
  const row=document.createElement('tr');
  [index+1,name,guard,updated].forEach(value=>{row.insertCell().textContent=value;});
  if(canEdit||canDelete){
   const group=document.createElement('div');group.className='btn-group';
   function add(buttonClass,iconClass,action){
    const button=document.createElement('button');button.type='button';button.className=buttonClass;
    button.dataset.id=id;button.setAttribute('aria-label',action+' '+name);
    if(action==='Delete')button.dataset.name=name;
    const icon=document.createElement('i');icon.className=iconClass;button.appendChild(icon);group.appendChild(button);
   }
   if(canEdit)add('btn btn-sm btn-primary btn-edit','fas fa-pencil-alt','Edit');
   if(canDelete)add('btn btn-sm btn-danger btn-delete','fas fa-trash','Delete');
   row.insertCell().appendChild(group);
  }
  return row;
 });
}
function mount(){
 var $root=$('.bm-modern-accounts[data-account-kind]'),$table=$root.find('#bmAccountDirectory');
 if(!$root.length||!$table.length||$root.data('bmDirectoryMounted'))return;
 $root.data('bmDirectoryMounted',true);
 // The directory owns vertical scrolling; the document never grows with rows.
 $('body').addClass('bm-account-directory-page');

 var kind=$root.attr('data-account-kind'),$card=$table.closest('.bm-account-card'),
     $body=$table.find('tbody'),$header=$root.find('.content-header').first();
 var columns=$table.find('thead th').length,rows=$body.children('tr').not('.bm-cell-skeleton-row').detach().toArray();
 if(kind==='permission')rows=permissionDirectoryRows($table[0]);
 var reportKinds=['crm-leads-report','project-recovery-report','cheque-report','cheque-history','dealer-report','customer-report','plot-sale-report','revision-amendment-report','commission-voucher-report','payment-outstanding-report'];
 var reportTitle=$root.attr('data-report-title');
 var isReport=reportKinds.includes(kind)||!!reportTitle;
 var serverLead=['lead','crm-customers'].includes(kind)&&$table.is('[data-lead-total]'),leadTotal=Number($table.attr('data-lead-total'))||0,leadRequest=null,leadSequence=0;
 var currentPage=1,pageSize=25,sortColumn=reportTitle?-1:0,sortDescending=kind==='dealer-policy',filters={},dateRanges={};
 if(serverLead){
   currentPage=Number($table.attr('data-lead-page'))||1;pageSize=Number($table.attr('data-lead-length'))||25;
   // The controller validated these query values before rendering. Preserve
   // them during pagination, live refresh and subsequent column edits.
   try{filters=JSON.parse($table.attr('data-lead-query-filters')||'{}');dateRanges=JSON.parse($table.attr('data-lead-query-dates')||'{}');}catch(_){filters={};dateRanges={};}
 }
 var $newButton=$('<button>',{'class':'btn btn-primary btn-sm bm-account-new',type:'button'})
    .append($('<i>',{'class':'fas fa-plus mr-1'})).append($('<span>',{text:' New '+(kind==='head'?'Main Account':kind==='subhead'?'Party Account':'Joint Account')}));
 var $footer=$('<div>',{'class':'bm-account-footer'}),
     $summary=$('<small>',{'class':'text-muted'}),
     $size=$('<select>',{'aria-label':'Rows per page'}),
     $reset=$('<button>',{'class':'btn btn-outline-secondary btn-sm',type:'button',text:'Reset filters'}),
     $pages=$('<div>',{'class':'bm-account-pages'});
 $.each([10,25,50,100],function(_,v){$size.append($('<option>',{value:v,text:v,selected:v===pageSize}));});
 $footer.append($('<div>',{'class':'bm-account-footer-left'}).append($summary,$size,$reset),$pages);
 $card.find('.bm-account-footer-placeholder').remove();
 $card.append($footer);
 var $createSource=$root.find('.bm-account-create-source').first();
 if($createSource.length&&$createSource.find('form').length){
   var $form=$createSource.find('form').first(),$modal=$('<div>',{
     'class':'modal fade bm-account-create-modal',id:'bmAccountCreateModal',
     tabindex:-1,role:'dialog','aria-hidden':'true'
   });
   var title=kind==='head'?'New Main Account':kind==='subhead'?'New Party Account':'New Joint Account';
   var $content=$('<div>',{'class':'modal-content'}),
       $dialog=$('<div>',{'class':'modal-dialog modal-dialog-centered',role:'document'});
   $content.append($('<div>',{'class':'modal-header'})
      .append($('<h5>',{'class':'modal-title',text:title}))
      .append($('<button>',{type:'button','class':'close','data-dismiss':'modal','aria-label':'Close'})
        .append($('<span>',{'aria-hidden':'true',text:'×'}))));
   var $modalBody=$('<div>',{'class':'modal-body bm-account-creation-form'});
   $form.appendTo($modalBody);
   $content.append($modalBody);$dialog.append($content);$modal.append($dialog);
   $root.append($modal);
   $form.find('button[type=submit]').addClass('btn-sm');
   $newButton.on('click',function(){$modal.modal({backdrop:'static',keyboard:false,show:true});});
   $modal.on('shown.bs.modal',function(){
     if(!$.fn.select2)return;
     $form.find('select.select2').each(function(){
       var $select=$(this);
       if($select.hasClass('select2-hidden-accessible'))$select.select2('destroy');
       $select.select2({dropdownParent:$modal,width:'100%'});
     });
   });
   var $place=$header.find('.row').first();
   if($place.length){
     var $target=$place.children('[class*="col-sm-"]').last();
     if($target.length){
       $target.addClass('d-flex justify-content-end align-items-center');
       $target.find('ol.breadcrumb').remove();
       $target.append($newButton);
     }else $place.append($newButton);
   }else $header.append($newButton);
 }
 // Purely decorative wrapping: preserve original delegated click handlers,
 // modal flow and financial route targets. No action authorization is inferred.

 var leadCellCache=new WeakMap(),preparedLeadRows=new WeakSet();
 function cellValue(row,col){
   if(kind!=='lead')return $.trim($(row).children('td').eq(col).text()).replace(/\s+/g,' ');
   var cached=leadCellCache.get(row);
   if(!cached){cached=[];leadCellCache.set(row,cached);}
   if(cached[col]===undefined)cached[col]=(row.cells[col]?.textContent||'').trim().replace(/\s+/g,' ');
   return cached[col];
 }
 function visibleRows(){
   var list=rows.filter(function(row){
     return Object.keys(filters).every(function(key){
       return $.financeVoucherComponents.matchesFilter(cellValue(row,Number(key)),filters[key]);
     })&&Object.keys(dateRanges).every(function(key){
       var range=dateRanges[key],value=cellValue(row,Number(key)).slice(0,10);
       return (!range.from&&!range.to)||(value!==''&&(!range.from||value>=range.from)&&(!range.to||value<=range.to));
     });
   });
   if(sortColumn<0)return list;
   list.sort(function(a,b){
     var x=cellValue(a,sortColumn),y=cellValue(b,sortColumn);
     var nx=Number((isReport||kind==='dealer-eligibility')?x.replace(/,/g,''):x),ny=Number((isReport||kind==='dealer-eligibility')?y.replace(/,/g,''):y);
     var cmp=x!==''&&y!==''&&!isNaN(nx)&&!isNaN(ny)?nx-ny:x.localeCompare(y,undefined,{numeric:true,sensitivity:'base'});
     if(cmp===0)cmp=kind==='lead'?Number(cellValue(a,0))-Number(cellValue(b,0)):Number($(a).find('td').first().text())-Number($(b).find('td').first().text());
     return sortDescending?-cmp:cmp;
   });
   return list;
 }
 var widget=$.financeVoucherComponents&&$.financeVoucherComponents.createFilter
   ?$.financeVoucherComponents.createFilter({kind:'heading',accent:'#2563eb'}):null;
 var activeColumn=null,$activeButton=null;
 function closeFilter(){
   if(widget)widget.close();
   if($activeButton)$activeButton.attr('aria-expanded','false');
   activeColumn=null;$activeButton=null;
 }
 function updateButtons(){
   $table.find('.bm-account-col').each(function(){
     var n=Number($(this).data('col')),range=dateRanges[n]||{};
     $(this).toggleClass('is-filtered',!!filters[n]||!!(range.from||range.to)||sortColumn===n)
       .attr('aria-sort',sortColumn===n?(sortDescending?'descending':'ascending'):'none');
   });
 }
 function render(ready){
   if(serverLead&&ready!==true)return loadLeadPage();
   var matches=serverLead?rows:visibleRows(),total=serverLead?leadTotal:matches.length;
   if(kind==='cheque-report'){
     var cents=matches.reduce(function(sum,row){return sum+Math.round(Number(cellValue(row,8).replace(/,/g,''))*100);},0);
     $('#cheque-filter-total').text('Rs.'+(cents/100).toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2}));
   }
   pageSize=Math.max(1,Number($size.val())||25);
   currentPage=Math.max(1,Math.min(currentPage,Math.max(1,Math.ceil(total/pageSize))));
   var start=(currentPage-1)*pageSize,shown=serverLead?matches:matches.slice(start,start+pageSize);
   if($.blueActionMenu)$.blueActionMenu.close();
   $body.empty();
   if(!shown.length)$body.append($('<tr>').append($('<td>',{colspan:columns,'class':'text-center text-muted py-4',text:reportTitle?'No matching report records found':(kind==='plot'||kind==='hold-plot')?'No matching plots found':['dealer','dealer-report'].includes(kind)?'No matching dealers found':kind==='payment-outstanding-report'?'No matching dealers found':kind==='commission-voucher-report'?'No matching vouchers found':kind==='revision-amendment-report'?'No matching revisions found':kind==='plot-sale-report'?'No matching plots found':kind==='cheque-report'?'No matching payments found':kind==='cheque-history'?'No matching cheque history found':['customer-report','crm-customers'].includes(kind)?'No matching customers found':kind==='booking-draft'?'No matching drafts found':kind==='booking-proposal'?'No matching proposals found':kind==='dealer-eligibility'?'No matching commission agreements found':kind==='dealer-revision'?'No matching dealer agreements found':kind==='dealer-policy'?'No matching policy revisions found':'No matching accounts found'})));
   else {
     if(kind==='lead')prepareRows(shown);
     $.each(shown,function(_,row){$body.append(row);});
   }
   if(exportControls)exportControls.refresh();
   if($.blueActionMenu)$.blueActionMenu.enhance($body.find('td.blue-actions-cell'));
   $summary.text('Showing '+(total?start+1:0)+'–'+Math.min(total,start+pageSize)+' of '+total+' records');
   if($.blueVoucherPagination)$.blueVoucherPagination.render({
      container:$pages,summary:$summary,total:total,length:pageSize,start:start,
      buttonClass:'dv-page-btn',
      onPage:function(next){currentPage=Math.floor(next/pageSize)+1;render();}
   });
   updateButtons();
 }
 $table.find('thead th').each(function(index){
   if($.financeVoucherComponents.filterKind($(this).text(),$(this).attr('data-filter'))==='none')return;
   var $th=$(this),name=$.trim($th.text());
   $th.append($('<button>',{type:'button','class':'bm-account-col','data-col':index,
     'aria-label':'Sort or filter '+name,'aria-expanded':'false','aria-haspopup':'dialog'})
     .append($('<i>',{'class':'fas fa-caret-down','aria-hidden':'true'})));
 });
 $table.on('click','.bm-account-col',function(event){
   event.preventDefault();event.stopPropagation();
   var $btn=$(this),col=Number($btn.data('col'));
   if(activeColumn===col){closeFilter();return;}
   closeFilter();activeColumn=col;$activeButton=$btn;
   $btn.attr('aria-expanded','true');
   if(!widget)return;
   var label=$.trim($btn.closest('th').text());
   widget.setTitle(label);
   var filterKind=$.financeVoucherComponents.filterKind(label,$btn.closest('th').attr('data-filter'));
   if(serverLead&&((kind==='lead'&&[1,4,5].includes(col))||(kind==='crm-customers'&&[1,4,5,6].includes(col)))){
     widget.remoteChoices(filters[col]||{exclude:true,values:[]},function(search,page){
       return $.ajax({url:window.location.pathname,data:{filter:$('#filter').val()||'all',
         lead_choices:col,lead_choice_search:search,lead_choice_page:page,
         q:kind==='crm-customers'?$('#crm-customer-search').val():undefined},
         dataType:'json',headers:{Accept:'application/json'}});
     },function(next){
       if(next.exclude&&!next.values.length)delete filters[col];else filters[col]=next;
       currentPage=1;render();
     });
   }else if(filterKind==='choices'){
     var values=kind==='lead'&&serverLead&&col===3?['Invalid Number','Interested','Schedule Later','Not Interested','Sale Done','New Lead','Town Visit','Outside Meeting','Unknown']:$.financeVoucherComponents.choiceValues(rows,function(row){return cellValue(row,col);});
     // Keep previously selected values across AJAX refreshes even if temporarily absent.
     var selected=Array.isArray(filters[col])?filters[col]:values;
     var options=$.financeVoucherComponents.choiceValues(values.concat(selected),function(value){return value;});
     widget.choices(options,selected,function(next){
       if(next.length===options.length)delete filters[col];else filters[col]=next;
       currentPage=1;render();
     });
   }else if(filterKind==='date'){
     widget.dates(dateRanges[col]||{from:'',to:''},function(which,value){
       if(!dateRanges[col])dateRanges[col]={from:'',to:''};
       dateRanges[col][which]=value;currentPage=1;render();
     });
   }else{
     widget.search(filters[col]||'',function(value){
       if(value)filters[col]=value;else delete filters[col];
       currentPage=1;render();
     },'Search '+label+'...');
   }
   widget.position($btn);widget.$control.find('input,select').first().trigger('focus');
 });
 if(widget){
   widget.$popup.find('.bm-col-asc,.bm-col-desc').on('click',function(){
     if(activeColumn===null)return;
     sortColumn=activeColumn;sortDescending=$(this).hasClass('bm-col-desc');
     closeFilter();currentPage=1;render();
   });
   widget.$popup.find('.bm-col-clear').on('click',function(){
     if(activeColumn===null)return;
     delete filters[activeColumn];delete dateRanges[activeColumn];
     if(sortColumn===activeColumn){sortColumn=reportTitle?-1:0;sortDescending=false;}
     closeFilter();currentPage=1;render();
   });
   $(document).on('click.bmAccountingColumns',function(event){
     if(!$(event.target).closest(widget.$popup).length&&!$(event.target).closest('.bm-account-col').length)closeFilter();
   }).on('keydown.bmAccountingColumns',function(event){if(event.key==='Escape')closeFilter();});
 }
 $size.on('change',function(){currentPage=1;render();});
 $reset.on('click',function(){
   if(kind==='crm-customers')$('#crm-customer-search').val('');
   filters={};dateRanges={};sortColumn=reportTitle?-1:0;sortDescending=kind==='dealer-policy';currentPage=1;$size.val('25');closeFilter();render();
 });
 if(kind==='crm-customers')$('#crm-customer-search-form').on('submit',function(e){e.preventDefault();currentPage=1;render();});
 function prepareRows(subset){
   if(kind==='lead'&&!subset)return;
   $(subset||rows).each(function(){
     if(kind==='lead'){
       if(preparedLeadRows.has(this))return;
       preparedLeadRows.add(this);
     }
     var $cell=$(this).children('td').last();
     // The global speed-dial keeps each original approval button and its
     // delegated AJAX handler; only the display changes to a compact +.
     if(kind==='lead-approvals'){
       $cell.addClass('blue-actions-cell');
       $cell.children('.approve-btn').attr({'type':'button','data-blue-action-label':'Approve','data-blue-action-type':'approve'});
       $cell.children('.reject-btn').attr({'type':'button','data-blue-action-label':'Reject','data-blue-action-type':'reject'});
       $cell.children('.btn-view-details').attr({'type':'button','data-blue-action-label':'View Details','data-blue-action-type':'view'});
       return;
     }
     var $actions=$cell.find('.btn-edit,.btn-delete,.editBtn,.deleteBtn');
     if(!$actions.length)return;
     $cell.addClass('blue-actions-cell');
     $actions.each(function(){
       var $button=$(this);
       $button.attr('type','button');
       if(!$button.attr('data-blue-action-label'))$button.attr('data-blue-action-label',
         $button.hasClass('btn-delete')||$button.hasClass('deleteBtn')?'Delete':'Edit');
       $button.appendTo($cell);
     });
     $cell.children('.btn-group').remove();
   });
 }
 function notify(message,isError){
   $.blueUiFeedback.notify(isError?'error':'success',message);
 }
 function leadParams(page,length,exporting){
   return {filter:$('#filter').val()||'all',lead_rows:1,lead_export:exporting?1:0,
     lead_page:page,lead_length:length,lead_sort:sortColumn,lead_dir:sortDescending?'desc':'asc',
     lead_filters:JSON.stringify(filters),lead_dates:JSON.stringify(dateRanges),q:kind==='crm-customers'?$('#crm-customer-search').val():undefined};
 }
 function parseLeadRows(html){
   return $('<table>').append($('<tbody>').append($.parseHTML(html,document,false))).find('tbody > tr').toArray();
 }
 function loadLeadPage(silent=false){
   var seq=++leadSequence;
   if(leadRequest)leadRequest.abort();
   var stop=silent?()=>{}:$.blueModernDirectoryTools.skeleton($table.closest('.bm-account-table-wrap'));
   var params=leadParams(currentPage,Number($size.val())||25,false);
   var xhr=$.ajax({url:window.location.pathname,data:params,dataType:'json',
     headers:{Accept:'application/json'}});
   leadRequest=xhr;
   return xhr.then(function(result){
     if(seq!==leadSequence)return;
     if(typeof result.html!=='string'||!Number.isSafeInteger(result.total)||result.total<0||
        !Number.isSafeInteger(result.page)||result.page<1)
       throw new Error('Invalid lead directory response.');
     if(silent&&!crmReady())return;
     var $wrap=$table.closest('.bm-account-table-wrap'),top=$wrap.scrollTop(),left=$wrap.scrollLeft();
     rows=parseLeadRows(result.html);leadTotal=result.total;currentPage=result.page;
     stop();render(true);if(silent)$wrap.scrollTop(top).scrollLeft(left);
   }).catch(function(error){
     if(seq!==leadSequence||xhr.statusText==='abort')return;
     if(!silent)notify(kind==='crm-customers'?'Unable to refresh customers. Please try again.':'Unable to refresh leads. Please try again.',true);
     throw error;
   }).always(function(){
     stop();
     if(seq===leadSequence)leadRequest=null;
   });
 }
 $(document).on('erp:directory-native-query.bmDirectoryMount',function(event,key,requested,result){
   if((key!=='query-leads'||kind!=='lead'||!serverLead)&&(key!=='query-plots'||kind!=='plot'))return;
   // Reapply the validated initial GET filters even when Robin is invoked
   // again on this same URL after a human changed the table column filters.
   filters={};dateRanges={};currentPage=1;sortColumn=0;sortDescending=false;closeFilter();
   if(key==='query-leads'){
     try{filters=JSON.parse($table.attr('data-lead-query-filters')||'{}');dateRanges=JSON.parse($table.attr('data-lead-query-dates')||'{}');}
     catch(_){result.promise=Promise.resolve({ok:false,message:'Invalid lead directory filters.'});return;}
     $('#filter').val(new URLSearchParams(location.search).get('filter')||'all');
     result.promise=Promise.resolve(loadLeadPage()).then(()=>({ok:true,message:'CRM directory loaded with the requested filters.'}));
   }else{
     render(true);result.promise=Promise.resolve({ok:true,message:'Plot directory filters are applied.'});
   }
 });
 var directoryRequest=null,directorySequence=0;
 function crmReady(){return $root.attr('aria-busy')!=='true'&&!$('.modal.show,.modal:visible,.swal2-container:visible,.fvc-open:visible').length
   &&!$root.find('input:focus,select:focus,textarea:focus').length
   &&!$body.find('tr').toArray().some(row=>$(row).data('decision-busy'));}
 function reloadRows(preservePage,url,silent=false){
   if(serverLead){
     if(preservePage!==true)currentPage=1;
     return loadLeadPage(silent);
   }
   var seq=++directorySequence;
   var stopSkeleton=silent?()=>{}:$.blueModernDirectoryTools.skeleton($table.closest('.bm-account-table-wrap'));
   return directoryRequest=$.ajax({url:url||window.location.pathname+window.location.search,type:'GET',dataType:'html',
     headers:{Accept:'text/html','X-Requested-With':'XMLHttpRequest'}}).done(function(html){
     if(seq!==directorySequence||(silent&&!crmReady()))return;
     var $html=$('<div>').append($.parseHTML(html,document,['lead-approvals','booking-draft'].includes(kind)));
     var $fresh=$html.find('#bmAccountDirectory tbody tr').not('.bm-cell-skeleton-row');
     if(!$fresh.length && $html.find('#bmAccountDirectory').length===0){
       if(!silent)notify('Unable to refresh the table. Please try again.',true);return;
     }
     if(kind==='dealer'){
       var $modals=$html.find('#dealer-modals');
       if($modals.length){$root.find('#dealer-modals').find('select').each(function(){if(this.tomselect)this.tomselect.destroy();});$root.find('#dealer-modals').replaceWith($modals);}
     }
     if(kind==='booking-draft'){
       var $draftModals=$html.find('#draft-queue-modals');
       if($draftModals.length)$root.find('#draft-queue-modals').replaceWith($draftModals);
     }
     var $wrap=$table.closest('.bm-account-table-wrap'),top=$wrap.scrollTop(),left=$wrap.scrollLeft();
     rows=kind==='permission'?permissionDirectoryRows($html.find('#bmAccountDirectory')[0]):$fresh.detach().toArray();
     prepareRows();if(preservePage!==true)currentPage=1;render();if(silent)$wrap.scrollTop(top).scrollLeft(left);
   }).fail(function(xhr,status){if(!silent&&status!=='abort')notify('Table refresh failed. Please try again.',true);})
   .always(function(){stopSkeleton();if(seq===directorySequence)directoryRequest=null;});
 }
 // This adapter owns these forms only. Never intercept other modules' submit flows.
 function submitAjax($form,onSuccess,preservePage,multipart){
   var $submit=$form.find('[type=submit]').first();
   if($form.data('blue-submit-busy')||$submit.prop('disabled'))return;
   if(!$.blueUiFeedback.validate($form))return;
   var oldLabel=$submit.html(),modalId=$form.closest('.modal').attr('id'),deleting=modalId==='modal-delete',editing=modalId==='modal-edit'||String($form.find('[name=_method]').val()||'').toUpperCase()==='PUT';
   $form.data('blue-submit-busy',true);$submit.prop('disabled',true);
   function finish(){$form.removeData('blue-submit-busy');$submit.prop('disabled',false).html(oldLabel);}
   $.blueUiFeedback.confirm({title:deleting?(kind==='hold-plot'?'Confirm release':'Confirm delete'):(editing?'Confirm update':'Confirm save'),
     text:deleting?(kind==='hold-plot'?'Release this held plot?':(kind==='permission'?'Delete permission '+$.trim($('#delete-data').text())+'?':'Delete this record?')):(editing?'Update this record?':'Save these changes?'),
     confirmText:deleting?(kind==='hold-plot'?'Yes, Release':'Yes, Delete'):(editing?'Yes, Update':'Yes, Save')}).then(function(confirmed){
     if(!confirmed){finish();return;}
     $submit.text(deleting?'Processing...':(editing?'Updating...':'Saving...'));
     var config={url:$form.attr('action'),type:'POST',data:multipart?new FormData($form[0]):$form.serialize(),
       dataType:'json',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}};
     if(multipart){config.processData=false;config.contentType=false;}
     $.ajax(config).done(function(data){
       if(data.success===false){notify(data.message||'Operation failed.',true);return;}
       onSuccess();notify(data.message||'Saved successfully.',false);reloadRows(preservePage);
     }).fail(function(xhr){
       $.blueUiFeedback.failure($form,xhr,'Unable to complete this action. Please review the fields.');
     }).always(finish);
   },finish);
 }
 if($createSource.length){
   $root.find('.bm-account-create-modal form').attr('novalidate','novalidate').on('submit.bmAccount',function(event){
     event.preventDefault();
     var $form=$(this);
     submitAjax($form,function(){$root.find('.bm-account-create-modal').modal('hide');$form[0].reset();});
   });
 }
 if(kind==='head'||kind==='subhead'){
   $('#modal-edit form').attr('novalidate','novalidate').on('submit.bmAccount',function(event){
     event.preventDefault();submitAjax($(this),function(){$('#modal-edit').modal('hide');});
   });
   $('#modal-delete form').attr('novalidate','novalidate').on('submit.bmAccount',function(event){
     event.preventDefault();submitAjax($(this),function(){$('#modal-delete').modal('hide');});
   });
 }
 // Held plots use the same JSON write / in-card refresh flow, retaining filters and page.
 if(kind==='hold-plot'){
   $('#modal-tambah form,#modal-delete form').attr('novalidate','novalidate');
   $(document).on('submit.bmHoldDirectory','#modal-tambah form,#modal-delete form',function(event){
     event.preventDefault();
     var $form=$(this),$modal=$form.closest('.modal');
     submitAjax($form,function(){
       $modal.modal('hide');
       $form[0].reset();
       if($modal.attr('id')==='modal-tambah')$form.find('#plot_type').trigger('change');
     },true);
   });
 }
 // Shared no-navigation CRUD for modern User and Permission directories.
 if(kind==='user'||kind==='permission'){
   $('#modal-tambah form,#modal-edit form,#modal-delete form').attr('novalidate','novalidate').on('submit.bmDirectoryAjax',function(event){
     event.preventDefault();
     var $form=$(this),$modal=$form.closest('.modal');
     submitAjax($form,function(){
       $modal.modal('hide');
       if($modal.attr('id')==='modal-tambah')$form[0].reset();
     },true,true);
   });
   if(kind==='permission'){
     $root.find('.bm-permission-toolbar-actions a[href]').filter(function(){
       return /reload/i.test($(this).text());
     }).on('click.bmDirectoryReload',function(event){
       event.preventDefault();
       var $button=$(this);
       if($button.data('bm-busy'))return;
       $button.data('bm-busy',true).addClass('disabled').attr('aria-disabled','true');
       function finishReload(){$button.data('bm-busy',false).removeClass('disabled').removeAttr('aria-disabled');}
       $.blueUiFeedback.confirm({title:'Refresh permissions?',text:'Load missing permissions from the configured modules?',confirmText:'Yes, Refresh'}).then(function(confirmed){
         if(!confirmed){finishReload();return;}
         $.ajax({url:$button.attr('href'),type:'GET',dataType:'json',
           headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}})
         .done(function(response){notify(response.message||'Permissions refreshed.',false);reloadRows(true);})
         .fail(function(xhr){$.blueUiFeedback.failure($(),xhr,'Unable to reload permissions.');})
         .always(finishReload);
       },finishReload);
     });
   }
 }
 $(document).on('bm:account-refresh.bmDirectoryMount',function(event,preservePage){reloadRows(preservePage===true);});
 if(kind==='lead')$root.data('leadRefresh',reloadRows);
 if(['lead','crm-customers','lead-approvals','booking-draft','booking-proposal','dealer-revision'].includes(kind)&&$.blueModuleSync)$.blueModuleSync.register('directory-'+kind,
   ()=>reloadRows(true,undefined,true),()=>!leadRequest&&!directoryRequest&&crmReady());
 // Preserve permission-gated draft actions before the export mount replaces its placeholder.
 var $draftToolbar=kind==='booking-draft'?$card.find('.bm-draft-toolbar').detach():$();
 var exportControls=$.blueModernDirectoryTools&&$.blueModernDirectoryTools.mount({
   card:$card,table:$table,strictReport:isReport||serverLead,title:reportTitle|| (kind==='crm-leads-report'?'CRM Leads Report':kind==='project-recovery-report'?'Project Recovery':kind==='cheque-report'?'Bankers Check Report':kind==='cheque-history'?'Cheque History Report':kind==='head'?'Main Accounts':kind==='subhead'?'Party Accounts':kind==='joint'?'Joint Accounts':kind==='crm-customers'?'Customers':kind==='lead'?'Lead Setup':kind==='lead-approvals'?'Lead Assignment Requests':kind==='permission'?'Permissions':kind==='user'?'Users':kind==='hold-plot'?'Held Plots':kind==='plot'?'Plots List':kind==='payment-outstanding-report'?'Payment & Outstanding Report':kind==='commission-voucher-report'?'Commission Voucher Report':kind==='revision-amendment-report'?'Revision & Amendment Report':kind==='plot-sale-report'?'Plot & Sale Report':kind==='customer-report'?'Customer-wise Report':kind==='dealer-report'?'Dealer-wise Report':kind==='dealer'?'Dealer Definition':kind==='booking-draft'?'Draft Bookings':kind==='booking-proposal'?'Booking Proposals':kind==='dealer-eligibility'?'Dealer Commission Eligibility':kind==='dealer-revision'?'Dealer Agreement Revisions':kind==='dealer-policy'?'Dealer Commission Policy':'Accountants List'),
   getRows:async function(){
     if(serverLead){
       var params=leadParams(1,500,true),out=[],total=null,page=1;
       do{
         var response=await $.ajax({url:window.location.pathname,data:$.extend({},params,{lead_page:page}),
           dataType:'json',headers:{Accept:'application/json'}});
         if(typeof response.html!=='string'||!Number.isSafeInteger(response.total)||response.total<0)
           throw new Error('Invalid export response.');
         if(total===null)total=response.total;
         var batch=parseLeadRows(response.html);
         if(response.total!==total||response.page!==page||(!batch.length&&out.length<total))
           throw new Error('Lead records changed during export. Please try again.');
         batch.forEach(function(row){out.push(Array.from(row.cells).map(function(cell){return cell.textContent.trim().replace(/\s+/g,' ');}));});
         page++;
       }while(out.length<total);
       if(out.length!==total)throw new Error('Lead export count mismatch.');
       return out;
     }
     return visibleRows().map(function(row){
       return $(row).children('td').map(function(){return $.trim($(this).text()).replace(/\s+/g,' ');}).get();
     });
   }
 });
 if($draftToolbar.length){
   $draftToolbar.appendTo($card.find('.bm-modern-export-toolbar').first());
 }
 if(kind==='user'){
   var $userActions=$root.find('.bm-user-card-actions .card-title');
   var $exportBar=$card.find('.bm-modern-export-toolbar');
   if($userActions.length&&$exportBar.length){
     $userActions.appendTo($exportBar).addClass('bm-user-toolbar-actions');
     $root.find('.bm-user-card-actions').remove();
   }
 }
 if(kind==='permission'){
   var $permissionActions=$root.find('.bm-permission-card-actions .card-title');
   var $permissionBar=$card.find('.bm-modern-export-toolbar');
   if($permissionActions.length&&$permissionBar.length){
     $permissionActions.appendTo($permissionBar).addClass('bm-permission-toolbar-actions');
     $root.find('.bm-permission-card-actions').remove();
   }
 }
 prepareRows();
 $body.children('.bm-cell-skeleton-row').remove();
 $root.find('.bm-account-loading').remove();
 $table.removeClass('bm-pending-directory').css('visibility','visible');
 render(true);
 return function(){
   ++directorySequence;
   if(directoryRequest)directoryRequest.abort();
   if($.blueModuleSync&&$.blueModuleSync.unregister)$.blueModuleSync.unregister('directory-'+kind);
   closeFilter();
   if(widget)widget.$popup.remove();
   $(document).off('.bmAccountingColumns .bmDirectoryMount .bmHoldDirectory');
   if(exportControls&&exportControls.destroy)exportControls.destroy();
   $root.removeData('bmDirectoryMounted');
 };
}
$.blueAccountDirectoryMount=mount;
$(function(){if(!$('.content-wrapper[data-booking-tab]').length)mount();});
})(jQuery);
