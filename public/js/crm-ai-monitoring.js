(function($){
'use strict';
$(function(){
 const $root=$('#crm-monitor-page');if(!$root.length)return;
 const url=$root.attr('data-url'),dirs={},$modal=$('#monitor-editor'),$form=$modal.find('form');
 let data=null,loading=false,busy=false,range={},$popup=$();
 $('body').addClass('bm-account-directory-page');
 function close(){ $popup.remove();$popup=$(); }
 function dateFilter(key,$button){
  close();if(loading)return;
  const rect=$button[0].getBoundingClientRect();
  $popup=$('<div class="card p-2 shadow" role="dialog" aria-label="Review date range">').css({position:'fixed',top:rect.bottom,left:Math.max(8,Math.min(rect.left,window.innerWidth-265)),width:250,zIndex:1060}).appendTo('body');
  ['from','to'].forEach(k=>$popup.append($('<label>').text(k==='from'?'From':'To'),$('<input type="date" class="form-control">').attr('name',k).val(range[k]||data?.[k]||'')));
  $popup.on('change','input',()=>{const from=$popup.find('[name=from]').val(),to=$popup.find('[name=to]').val();if(!from||!to||from>to||(Date.parse(to)-Date.parse(from))/86400000>366)return;range={from,to};load(false);});
  $popup.append($('<button type="button" class="btn btn-outline-secondary btn-sm mt-2">Clear</button>').on('click',()=>{range={};close();load(false);}));
 }
 $(document).on('click.monitorScope',e=>{if(!$(e.target).closest($popup).length&&!$(e.target).closest('[data-server-filter]').length)close();}).on('keydown.monitorScope',e=>{if(e.key==='Escape')close();});
 $root.find('[data-monitor-directory]').each(function(){
  const $card=$(this),kind=$card.attr('data-monitor-directory');
  dirs[kind]=$.blueMultiDirectory.mount($card,kind==='evidence'?'CRM Review Evidence':'CRM Summary History',{markState:true,serverFilter:kind==='evidence'?dateFilter:null});
 });
 function render(kind,rows){
  if(!dirs[kind])return;
  const $card=$root.find('[data-monitor-directory='+kind+']'),$wrap=$card.find('.bm-account-table-wrap'),top=$wrap.scrollTop(),left=$wrap.scrollLeft(),$source=$('<table><tbody></tbody></table>');
  rows.forEach(r=>{
   const $tr=$('<tr>'),values=kind==='evidence'?[r.reference,data.from+' — '+data.to,r.flag.replace(/_/g,' '),r.reason,r.activities]:[r.frequency,r.from,r.to,r.state,r.summary];
   values.forEach(v=>$tr.append($('<td>').text(v??'—')));
   if(kind==='evidence'){$tr.append($('<td>').append($('<a class="btn btn-outline-primary btn-sm" title="Open lead evidence" aria-label="Open lead evidence">').attr('href',r.url).append($('<i class="fas fa-external-link-alt">'))));}
   $source.find('tbody').append($tr);
  });
  dirs[kind].replace($source);$wrap.scrollTop(top).scrollLeft(left);
 }
 function load(silent){
  if(loading)return $.Deferred().reject().promise();loading=true;const stops=[];
  if(!silent)$root.find('[data-monitor-directory]').each(function(){stops.push($.blueTableSkeleton.begin($(this).find('tbody'),{rows:10,columns:$(this).find('th').length,directory:true}));});
  return $.ajax({url,data:range,dataType:'json',headers:{Accept:'application/json'},cache:false}).done(r=>{stops.forEach(f=>f());data=r;render('evidence',r.rows);render('audit',r.audit);$('#monitor-summary').text(r.summary.summary+' Overdue and SLA flags reflect current state.');}).fail(()=>{stops.forEach(f=>f());data=null;render('evidence',[]);render('audit',[]);$('#monitor-summary').text('Review unavailable or access denied.');}).always(()=>{loading=false;});
 }
 $('#monitor-settings').on('click',()=>{if(busy||loading||!data?.can_manage)return;$.blueValidationFeedback.clear($form);$('#monitor-error').empty();const c=data.configuration;['enabled','provider'].forEach(k=>$form.find('[name='+k+']').val(c[k]?'1':'0'));['frequency','version'].forEach(k=>$form.find('[name='+k+']').val(c[k]));$modal.modal('show');});
 $form.on('submit',function(e){e.preventDefault();e.stopImmediatePropagation();if(busy||loading)return;if(!$.blueUiFeedback||!$.blueUiFeedback.available()){$('#monitor-error').text('Action feedback unavailable. Reload before saving.');return;}if(!$.blueUiFeedback.validate($form))return;
  busy=true;const $b=$form.find(':submit').prop('disabled',true),release=()=>{busy=false;$b.prop('disabled',false);};
  $.blueUiFeedback.confirm({title:'Save monitoring settings?',confirmText:'Save'}).then(ok=>{if(!ok){release();return;}$.blueUiFeedback.processing();$.ajax({url:$form.attr('action'),method:'POST',data:$form.serialize(),dataType:'json',headers:{Accept:'application/json'}}).done(r=>{if(!r.success){$.blueUiFeedback.notify('error','Save not confirmed.');release();return;}$modal.modal('hide');load(false).then(()=>$.blueUiFeedback.notify('success',r.message),()=>$.blueUiFeedback.notify('warning','Saved; refresh failed.')).always(release);}).fail(x=>{$.blueUiFeedback.failure($form,x,'Settings could not be saved.');release();});},release);
 });
 if($.blueModuleSync)$.blueModuleSync.register('crm-monitor',()=>load(true),()=>!loading&&!busy&&!$popup.length&&!$modal.hasClass('show'));
 load(false);
});
})(jQuery);
