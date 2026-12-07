/* S4: modern Settings prefix editor, with legacy numbering still fail-closed. */
(function($){
'use strict';
$(function(){
 var $tab=$('#voucher-settings'),$modal=$('#s4-display-modal'),$form=$('#s4-display-form');
 if(!$tab.length||!$modal.length||!$form.length)return;
 $modal.appendTo('body');
 $('#s4-prefix-confirm').appendTo('body');
 var $series=$form.find('[name=series]'),$prefix=$form.find('[name=prefix]'),
     $start=$form.find('[name=start_number]'),$state=$('#s4-prefix-state'),
     $previewUrl=$tab.find('.s4-shell').attr('data-s4-prefix-preview-url'),
     busy=false,ready=false,serial=0,prefixTimer=null,prefixRequest=null;
 function lookupPrefix(){
  ready=false;
  var series=$series.val(),prefix=$.trim($prefix.val()).toUpperCase(),version=++serial;
  $start.prop('disabled',true);
  if(!/^[A-Z][A-Z0-9]{1,11}$/.test(prefix)){
   $state.removeClass('alert-success alert-info').addClass('alert-warning').text('Use 2–12 uppercase characters, beginning with a letter.');
   return;
  }
  $state.removeClass('alert-success alert-warning').addClass('alert-info').text('Checking saved voucher numbers...');
  if(prefixRequest)prefixRequest.abort();
  prefixRequest=$.ajax({url:$previewUrl,method:'GET',data:{series:series,prefix:prefix},dataType:'json'});
  prefixRequest.done(function(data){
   if(version!==serial)return;
   if(data.conflict){
    $state.removeClass('alert-info alert-success').addClass('alert-warning')
      .text('This prefix belongs to another voucher type in this project.');
    return;
   }
   ready=true;
   $start.val(data.next_number).prop('disabled',!!data.existing);
   $state.removeClass('alert-warning alert-info').addClass('alert-success')
     .text(data.existing
      ?'Existing prefix: next voucher '+prefix+'-'+data.next_number+'. Starting number cannot be changed.'
      :'New prefix: next voucher '+prefix+'-'+data.next_number+'. You can choose a starting number.');
  }).fail(function(xhr,status){
   if(status==='abort'||version!==serial)return;
   $state.removeClass('alert-info alert-success').addClass('alert-warning')
    .text(xhr.responseJSON?.message||'Unable to verify the voucher prefix. Save is disabled.');
  });
 }
 $prefix.on('input',function(){
  var normalized=String($(this).val()||'').toUpperCase().replace(/[^A-Z0-9]/g,'').slice(0,12);
  $(this).val(normalized);
  if(prefixTimer)clearTimeout(prefixTimer);
  ++serial;if(prefixRequest)prefixRequest.abort();ready=false;$start.prop('disabled',true);
  prefixTimer=setTimeout(lookupPrefix,300);
 });

 function notify(message,failed){$.blueUiFeedback.notify(failed?'error':'success',message);}
 function fillSeries(series){
  $.blueValidationFeedback.clear($form);
  $series.val(series||$series.find('option').first().val());
  $prefix.val($series.find('option:selected').attr('data-prefix')||$series.val());
  if(prefixTimer)clearTimeout(prefixTimer);
  lookupPrefix();
 }
 $series.on('change',function(){fillSeries($(this).val());});
 $tab.on('click','#s4-configure',function(){fillSeries();$modal.modal('show');});
 $tab.on('click','.s4-edit',function(){fillSeries($(this).attr('data-s4-edit'));$modal.modal('show');});
 $form.on('submit',function(e){
  e.preventDefault();e.stopImmediatePropagation();
  if(busy)return;
  if(!$.blueUiFeedback.validate($form))return;
  if(!ready){notify('Wait until the prefix has been verified.',true);return;}
  busy=true;var $button=$form.find('button[type=submit]').prop('disabled',true);
  function finish(){busy=false;$button.prop('disabled',false);}
  function send(){

   $.ajax({url:$form.attr('action'),method:'POST',data:$form.serialize(),
    dataType:'json',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}})
   .done(function(data){
    if(data.success===false){notify(data.message||'Unable to save prefix.',true);return;}
    var series=String(data.series||$series.val()),prefix=String(data.prefix||$prefix.val());
    $tab.find('tr[data-s4-series]').filter(function(){return $(this).attr('data-s4-series')===series;})
     .find('.s4-current-prefix').text(prefix);
    $series.find('option:selected').attr('data-prefix',prefix);
    $start.val(data.next_number||$start.val());
    $modal.modal('hide');
    $tab.trigger('s4:updated');notify(data.message||'Prefix configuration saved.',false);
   }).fail(function(xhr){$.blueUiFeedback.failure($form,xhr,'Unable to save prefix.');}).always(finish);
  }
  $.blueUiFeedback.confirm({title:'Save voucher series?',text:'Apply this verified prefix configuration?',confirmText:'Save'}).then(function(ok){if(ok)send();else finish();},finish);
 });

 // Availability is a project-scoped control; never hide history or re-number vouchers.
 $tab.on('change','.s4-availability-toggle',function(){
  var $toggle=$(this),next=this.checked,old=!next,
      series=String($toggle.attr('data-s4-availability')||''),
      $label=$toggle.siblings('.s4-availability-label');
  if($toggle.data('busy')){$toggle.prop('checked',old);return;}
  // Cancel and closing the dialog must leave the persisted switch unchanged.
  $toggle.prop('checked',old);
  $toggle.prop('disabled',true).data('busy',true);
  function finish(){$toggle.prop('disabled',false).data('busy',false);}
  $.blueUiFeedback.confirm({title:next?'Activate Voucher?':'Deactivate Voucher?',text:(next?'Activate ':'Deactivate ')+series+' for the selected project? Existing history is unchanged.',confirmText:'Apply'}).then(function(ok){
   if(!ok){finish();return;}
   $.ajax({url:$tab.find('.s4-shell').attr('data-s4-status-url'),method:'POST',
    data:{_token:$tab.find('.s4-shell').attr('data-s4-token'),series:series,is_active:next?'1':'0'},dataType:'json',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}
   }).done(function(data){$toggle.prop('checked',!!data.is_active);$label.text(data.is_active?'Active':'Inactive');$tab.trigger('s4:updated');notify(data.message||'Voucher availability updated.',false);})
   .fail(function(xhr){$toggle.prop('checked',old);$.blueUiFeedback.failure($(),xhr,'Unable to change voucher availability.');}).always(finish);
  },finish);
 });

 // Users-style directory actions, exports, sortable column popovers and pagination.
 (function directory(){
  var $table=$('#s4-directory-table'),$card=$table.closest('.s4-directory'),
      $body=$table.find('tbody'),$footer=$card.find('.s4-list-footer');
  if(!$table.length)return;
  var rows=$body.find('tr[data-s4-series]').toArray(),filters={},sortCol=-1,descending=false,
      page=1,pageSize=25,cols=$table.find('thead th').length,widget=null,active=-1,exporter=null;
  var $summary=$('<small>',{'class':'text-muted'}),$size=$('<select>',{'aria-label':'Rows per page'}),
      $reset=$('<button>',{type:'button','class':'btn btn-outline-secondary btn-sm',text:'Reset filters'}),
      $pages=$('<div>',{'class':'bm-account-pages'});
  [10,25,50,100].forEach(function(n){$size.append($('<option>',{value:n,text:n,selected:n===25}));});
  $footer.append($('<div>',{'class':'bm-account-footer-left'}).append($summary,$size,$reset),$pages);
  function textAt(row,col){return $.trim($(row).children('td').eq(col).text()).replace(/\s+/g,' ');}
  function matches(){
   return rows.filter(function(row){
    return Object.keys(filters).every(function(col){
     return $.financeVoucherComponents.matchesFilter(textAt(row,Number(col)),filters[col]);
    });
   }).sort(function(a,b){
    if(sortCol<0)return 0;
    var result=textAt(a,sortCol).localeCompare(textAt(b,sortCol),undefined,{numeric:true,sensitivity:'base'});
    return descending?-result:result;
   });
  }
  function render(){
   if($.blueActionMenu)$.blueActionMenu.close();
   var items=matches(),total=items.length;
   page=Math.max(1,Math.min(page,Math.max(1,Math.ceil(total/pageSize))));
   var start=(page-1)*pageSize,visible=items.slice(start,start+pageSize);
   items.forEach(row=>$body.append(row));
   rows.forEach(function(row){$(row).toggle(visible.indexOf(row)!==-1);});
   $body.children('.s4-empty').remove();
   if(!total)$body.append($('<tr>',{'class':'s4-empty'})
    .append($('<td>',{colspan:cols,'class':'text-muted text-center py-3',text:'No matching vouchers found.'})));
   if($.blueActionMenu)$.blueActionMenu.enhance($body.find('.blue-actions-cell'));
   if(exporter)exporter.refresh();
   rows.forEach(row=>$(row).toggle(visible.includes(row)));
   $summary.text('Showing '+(total?start+1:0)+'–'+Math.min(total,start+pageSize)+' of '+total+' records');
   if($.blueVoucherPagination)$.blueVoucherPagination.render({
    container:$pages,summary:$summary,total:total,length:pageSize,start:start,buttonClass:'dv-page-btn',
    onPage:function(n){page=Math.floor(n/pageSize)+1;render();}
   });
   $table.find('.bm-account-col').each(function(){
    var n=Number($(this).attr('data-col'));
    $(this).toggleClass('is-filtered',!!filters[n]||sortCol===n);
   });
  }
  $table.find('thead th').each(function(col){
   if(col===cols-1)return;
   var title=$.trim($(this).text());
   $(this).append($('<button>',{type:'button','class':'bm-account-col','data-col':col,
    'aria-haspopup':'dialog','aria-label':'Sort or filter '+title})
    .append($('<i>',{'class':'fas fa-caret-down','aria-hidden':'true'})));
  });
  widget=$.financeVoucherComponents&&$.financeVoucherComponents.createFilter
    ?$.financeVoucherComponents.createFilter({kind:'heading',accent:'#2563eb'}):null;
  $table.on('click','.bm-account-col',function(event){
   event.preventDefault();event.stopPropagation();
   if(!widget)return;
   active=Number($(this).attr('data-col'));
   var label=$.trim($(this).closest('th').text());
   widget.setTitle(label);
   var col=active,kind=$.financeVoucherComponents.filterKind(label,$(this).closest('th').attr('data-filter'));
   if(kind==='choices'){
    var values=$.financeVoucherComponents.choiceValues(rows,row=>textAt(row,col)),selected=Array.isArray(filters[col])?filters[col]:values;
    values=$.financeVoucherComponents.choiceValues(values.concat(selected),v=>v);
    widget.choices(values,selected,function(next){if(next.length===values.length)delete filters[col];else filters[col]=next;page=1;render();});
   }else widget.search(filters[col]||'',function(value){if(value)filters[col]=value;else delete filters[col];page=1;render();},'Search '+label+'...');
   widget.position($(this));
  });
  if(widget){
   widget.$popup.find('.bm-col-asc,.bm-col-desc').on('click',function(){
    if(active<0)return;
    sortCol=active;descending=$(this).hasClass('bm-col-desc');page=1;widget.close();render();
   });
   widget.$popup.find('.bm-col-clear').on('click',function(){
    if(active<0)return;delete filters[active];if(sortCol===active)sortCol=-1;
    page=1;widget.close();render();
   });
  }
  $size.on('change',function(){pageSize=Number($(this).val())||25;page=1;render();});
  $reset.on('click',function(){
   filters={};sortCol=-1;descending=false;page=1;pageSize=25;$size.val('25');
   if(widget)widget.close();render();
  });
  exporter=$.blueModernDirectoryTools.mount({card:$card,table:$table,title:'Voucher Display',strictReport:true,getRows:()=>matches().map(row=>$(row).children('td').map(function(){return $.trim($(this).text());}).get())});
  $tab.on('s4:updated',render);
  $(document).on('click.s4Filters',function(e){if(widget&&!$(e.target).closest(widget.$popup).length&&!$(e.target).closest('.bm-account-col').length)widget.close();});
  render();
 })();
});
})(window.jQuery);
