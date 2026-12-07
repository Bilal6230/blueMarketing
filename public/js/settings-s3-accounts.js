/* S3 Settings: only jQuery, no page navigations, source-of-truth server rows. */
(function($){
'use strict';
$(function(){
 var $root=$('#s3-account-workspace'),$modal=$('#s3-account-modal'),$form=$('#s3-account-form');
 if(!$root.length||!$modal.length||!$form.length)return;
 $modal.appendTo('body');
 var busy=false,currentType='bank';
 // Each Subhead option carries the actual project-scoped mapping ID. Never
 // reconstruct financial mapping identities from separate numeric IDs.
 var $head=$form.find('#s3-head-account'),$subhead=$form.find('#s3-subhead-account'),
     $mapping=$form.find('[name=account_mapping_id]');
 var coaOptions=$subhead.find('option[value!=""]').map(function(){
  return {id:String(this.value),head:String($(this).attr('data-head-id')),
    subhead:String($(this).attr('data-subhead-id')),label:$(this).text()};
 }).get();
 // Match voucher selectors: searchable Tom Select, with native-select fallback.
 // Dropdowns live at body level so they are not clipped by the scrollable modal.
 var headTs=null,subheadTs=null;
 function setValue($select,value){
  var ts=$select[0]&&$select[0].tomselect;
  if(ts)ts.setValue(String(value||''),true);
  else $select.val(String(value||''));
 }
 function populateSubheads(headId,chosenMapping){
  var head=String(headId||''),requested=String(chosenMapping||'');
  var options=coaOptions.filter(function(item){return !head||item.head===head;});
  if(!options.some(function(item){return item.id===requested;}))requested='';
  if(subheadTs){
   subheadTs.clear(true);
   subheadTs.clearOptions();
   subheadTs.addOptions(options.map(function(item){
    return {value:item.id,text:item.label,head:item.head,subhead:item.subhead};
   }));
   subheadTs.refreshOptions(false);
   subheadTs.setValue(requested,true);
  }else{
   $subhead.empty().append($('<option>',{value:'',text:'Select Subhead Account'}));
   $.each(options,function(_,item){
    $subhead.append($('<option>',{value:item.id,text:item.label,
     'data-head-id':item.head,'data-subhead-id':item.subhead}));
   });
   $subhead.val(requested);
  }
  $mapping.val(requested);
 }
 function selectMapping(mappingId){
  var id=String(mappingId||'');
  var item=coaOptions.find(function(option){return option.id===id;});
  setValue($head,item?item.head:'');
  populateSubheads(item?item.head:'',item?item.id:'');
 }
 function headChanged(value){
  var next=String(value||''),previous=String($mapping.val()||'');
  populateSubheads(next,previous);
 }
 function subheadChanged(value){
  var id=String(value||''),item=coaOptions.find(function(option){return option.id===id;});
  if(item){
   setValue($head,item.head);
   populateSubheads(item.head,item.id);
  }else $mapping.val('');
 }
 if(window.TomSelect){
  headTs=new TomSelect($head[0],{
   create:false,allowEmptyOption:false,maxItems:1,placeholder:'Select Head Account',
   dropdownParent:'body',dropdownClass:'ts-dropdown s3-coa-dropdown',onChange:headChanged
  });
  subheadTs=new TomSelect($subhead[0],{
   create:false,allowEmptyOption:false,maxItems:1,placeholder:'Select Subhead Account',
   dropdownParent:'body',dropdownClass:'ts-dropdown s3-coa-dropdown',onChange:subheadChanged
  });
 }else{
  $head.on('change',function(){headChanged($(this).val());});
  $subhead.on('change',function(){subheadChanged($(this).val());});
 }
 populateSubheads('','');

 function notify(message,failed){$.blueUiFeedback.notify(failed?'error':'success',message);}
 function error(xhr){
  var errors=(xhr.responseJSON||{}).errors||{};
  if(errors.account_mapping_id){errors=Object.assign({},errors,{s3_subhead:errors.account_mapping_id});delete errors.account_mapping_id;}
  $.blueValidationFeedback.showErrors($form,errors);
  $.blueUiFeedback.notify('error',$.financeVoucherFeedback.error(xhr,'Unable to save account.'));
 }
 function resourceUrl(kind,id,status){
  return String($root.attr(status?'data-status':'data-detail')).replace('/bank/','/'+kind+'/')
     .replace('987654321',encodeURIComponent(id));
 }
 function formMode(type,account){
  currentType=type;
  $.blueValidationFeedback.clear($form);
  $form[0].reset();
  $form.find('[name=bank_name],[name=account_title]').prop('required',type==='bank');
  $form.find('input[name=bank_account_id],input[name=cash_account_id]').val('').prop('disabled',true);
  $form.find('.s3-bank-only :input').prop('disabled',type!=='bank');
  $form.find('.s3-bank-only').toggle(type==='bank');
  $form.find('[name=display_title]').val('');
  selectMapping('');
  $form.find('[name=is_active]').val('1');
  if(account){
   $form.find('[name='+type+'_account_id]').prop('disabled',false).val(account.id);
   $.each(['display_title','bank_name','account_title','branch','is_active'],function(_,key){
    if(account[key]!==undefined)$form.find('[name='+key+']').val(key==='is_active'?(account[key]?'1':'0'):String(account[key]));
   });
   selectMapping(account.account_mapping_id);
   $('#s3-bank-number-note').text(account.account_number_last4?'Saved number ends '+account.account_number_last4+'; leave blank to keep.':'No saved number.');
  }else{
   $('#s3-bank-number-note').text('Encrypted when saved.');
  }
  $('#s3-account-title').text((account?'Edit ':'Configure ')+(type==='bank'?'Bank':'Cash')+' Account');
  $form.attr('action',type==='bank'?$form.data('bank-url'):$form.data('cash-url'));
  $modal.modal('show');
 }
 $form.data('bank-url',$form.attr('data-bank-url')).data('cash-url',$form.attr('data-cash-url'));
 function refreshTables(){
  var stops=['bank','cash'].map(type=>$.blueTableSkeleton.begin($('#s3-'+type+'-table tbody'),{directory:true}));
  return $.ajax({url:window.location.pathname+'?tab=bank-accounts',method:'GET',dataType:'html',
   headers:{Accept:'text/html','X-Requested-With':'XMLHttpRequest'}})
  .done(function(html){
   var $doc=$('<div>').append($.parseHTML(html,document,false));
   ['bank','cash'].forEach(function(type){
    var $fresh=$doc.find('#s3-'+type+'-table tbody'),$old=$('#s3-'+type+'-table tbody');
    if($fresh.length&&$old.length){
     if($.blueActionMenu)$.blueActionMenu.close();
     $old.empty().append($fresh.children());
     $('#s3-'+type+'-count').text($old.children('tr[data-id]').length+' accounts');
     $(document).trigger('s3:table-updated',[type]);
    }
   });
  }).fail(function(){notify('Saved, but table refresh failed. Reload the page to see the new data.',true);}).always(function(){stops.forEach(stop=>stop());});
 }
 $root.on('click','[data-s3-new]',function(){formMode($(this).attr('data-s3-new'),null);})
  .on('click','.s3-edit',function(){
   if(busy)return;
   var type=$(this).attr('data-type'),id=$(this).attr('data-id');
   busy=true;
   $.ajax({url:resourceUrl(type,id,false),type:'GET',dataType:'json',
     headers:{Accept:'application/json'}})
    .done(function(data){formMode(type,data.account);})
    .fail(error).always(function(){busy=false;});
  }).on('click','.s3-status',function(){
   if(busy)return;
   var $button=$(this),type=$button.attr('data-type'),id=$button.attr('data-id'),next=$button.attr('data-active');
   busy=true;$button.prop('disabled',true);
   function finish(){busy=false;$button.prop('disabled',false);}
   function send(){
    $.ajax({url:resourceUrl(type,id,true),type:'POST',dataType:'json',
      data:{_token:$form.find('[name=_token]').val(),is_active:next},
      headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}})
    .done(function(data){notify(data.message||'Status updated.',false);refreshTables();})
    .fail(function(xhr){$.blueUiFeedback.failure($(),xhr,'Unable to change account status.');}).always(finish);
   }
   $.blueUiFeedback.confirm({title:next==='1'?'Activate account?':'Deactivate account?',text:'Existing financial history will be preserved.',confirmText:'Apply'}).then(function(ok){if(ok)send();else finish();},finish);
  });
 $form.on('submit',function(event){
  event.preventDefault();event.stopImmediatePropagation();
  if(busy)return;
  if(!$.blueUiFeedback.validate($form))return;
  if(!$mapping.val()){
   $.blueValidationFeedback.showErrors($form,{s3_subhead:['Select a valid project account mapping.']});
   notify('Select a valid project Head and Subhead Account mapping.',true);return;
  }
  busy=true;var $button=$form.find('[type=submit]').prop('disabled',true);
  function finish(){busy=false;$button.prop('disabled',false);}
  $.blueUiFeedback.confirm({title:'Save account?',text:'Save this project account?',confirmText:'Save'}).then(function(ok){
   if(!ok){finish();return;}
   var payload=$form.serializeArray().filter(item=>!['s3_head','s3_subhead'].includes(item.name));
   $.ajax({url:$form.attr('action'),type:'POST',data:$.param(payload),dataType:'json',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}})
    .done(function(data){$modal.modal('hide');notify(data.message||'Account saved.',false);refreshTables();})
    .fail(error).always(finish);
  },finish);
 });
 function directory(type){
  var $table=$('#s3-'+type+'-table'),$card=$table.closest('.s3-card'),$body=$table.children('tbody');
  if(!$table.length)return;
  var cols=$table.find('thead th').length,filters={},sort=-1,desc=false,page=1,pageSize=25,widget=null,
    active=-1,exports=null;
  var $footer=$('<div>',{'class':'bm-account-footer'}),
      $summary=$('<small>',{'class':'text-muted'}),
      $size=$('<select>',{'aria-label':'Rows per page'}),
      $reset=$('<button>',{type:'button','class':'btn btn-outline-secondary btn-sm',text:'Reset filters'}),
      $pages=$('<div>',{'class':'bm-account-pages'});
  [10,25,50,100].forEach(function(n){$size.append($('<option>',{value:n,text:n,selected:n===25}));});
  $footer.append($('<div>',{'class':'bm-account-footer-left'}).append($summary,$size,$reset),$pages);
  $card.append($footer);
  function dataRows(){return $body.find('tr[data-id]').toArray();}
  function val(row,i){return $.trim($(row).children('td').eq(i).text()).replace(/\\s+/g,' ');}
  function selectedRows(){
   return dataRows().filter(function(row){
    return Object.keys(filters).every(function(i){return $.financeVoucherComponents.matchesFilter(val(row,Number(i)),filters[i]);});
   }).sort(function(a,b){
    if(sort<0)return 0;
    var aV=val(a,sort),bV=val(b,sort),cmp=aV.localeCompare(bV,undefined,{numeric:true,sensitivity:'base'});
    return desc?-cmp:cmp;
   });
  }
  function enhance(){
   $body.find('td.blue-actions-cell').each(function(){
    var $cell=$(this);
    $cell.children('.s3-edit').attr('data-blue-action-label','Edit');
    $cell.children('.s3-status').attr('data-blue-action-label',function(){return $(this).text();});
   });
   if($.blueActionMenu)$.blueActionMenu.enhance($body.find('.blue-actions-cell'));
  }
  function render(){
   var matches=selectedRows(),total=matches.length;
   page=Math.max(1,Math.min(page,Math.max(1,Math.ceil(total/pageSize))));
   var start=(page-1)*pageSize,shown=matches.slice(start,start+pageSize);
   matches.forEach(function(row){$body.append(row);});
   dataRows().forEach(function(row){$(row).toggle(shown.includes(row));});
   $body.find('tr.s3-empty').remove();
   if(!total)$body.append($('<tr>',{'class':'s3-empty'}).append($('<td>',{colspan:cols,'class':'text-muted text-center p-3',text:dataRows().length?'No matching accounts.':'No accounts configured.'})));
   enhance();if(exports)exports.refresh();
   dataRows().forEach(function(row){$(row).toggle(shown.includes(row));});
   $summary.text('Showing '+(total?start+1:0)+'–'+Math.min(total,start+pageSize)+' of '+total+' records');
   if($.blueVoucherPagination)$.blueVoucherPagination.render({container:$pages,summary:$summary,total:total,length:pageSize,start:start,buttonClass:'dv-page-btn',
    onPage:function(s){page=Math.floor(s/pageSize)+1;render();}});
  }
  $table.find('thead th').each(function(i){
   if(i===cols-1)return;
   var name=$.trim($(this).text());
   $(this).append($('<button>',{type:'button','class':'bm-account-col','data-col':i,'aria-label':'Sort or filter '+name})
     .append($('<i>',{'class':'fas fa-caret-down'})));
  });
  widget=$.financeVoucherComponents&&$.financeVoucherComponents.createFilter?$.financeVoucherComponents.createFilter({kind:'heading',accent:'#2563eb'}):null;
  $table.on('click','.bm-account-col',function(event){
   event.preventDefault();event.stopPropagation();
   if(!widget)return;
   var i=Number($(this).attr('data-col'));active=i;
   widget.setTitle($.trim($(this).closest('th').text()));
   var kind=$.financeVoucherComponents.filterKind($(this).closest('th').text(),$(this).closest('th').attr('data-filter'));
   if(kind==='choices'){
    var values=$.financeVoucherComponents.choiceValues(dataRows(),row=>val(row,i)),selected=Array.isArray(filters[i])?filters[i]:values;
    values=$.financeVoucherComponents.choiceValues(values.concat(selected),v=>v);
    widget.choices(values,selected,function(next){if(next.length===values.length)delete filters[i];else filters[i]=next;page=1;render();});
   }else widget.search(filters[i]||'',function(q){if(q)filters[i]=q;else delete filters[i];page=1;render();},'Search column...');
   widget.position($(this));
  });
  if(widget){
   widget.$popup.find('.bm-col-asc,.bm-col-desc').on('click',function(){
    if(active<0)return;sort=active;desc=$(this).hasClass('bm-col-desc');page=1;widget.close();render();
   });
   widget.$popup.find('.bm-col-clear').on('click',function(){
    if(active<0)return;delete filters[active];if(sort===active)sort=-1;page=1;widget.close();render();
   });
  }
  $size.on('change',function(){pageSize=Number($(this).val())||25;page=1;render();});
  $reset.on('click',function(){filters={};sort=-1;desc=false;page=1;pageSize=25;$size.val('25');if(widget)widget.close();render();});
  exports=$.blueModernDirectoryTools.mount({card:$card,table:$table,title:type==='bank'?'Bank Accounts':'Cash Accounts',strictReport:true,getRows:function(){return selectedRows().map(row=>$(row).children('td').map(function(){return $.trim($(this).text());}).get());}});
    $(document).on('s3:table-updated',function(_,updated){if(updated===type){page=1;render();}});
  render();
 }
 directory('bank');directory('cash');
});
})(window.jQuery);
