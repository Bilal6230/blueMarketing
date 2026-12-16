(function($){
'use strict';
$(function(){
 const $root=$('#crm-kpi-page');if(!$root.length)return;
 const $form=$('#crm-kpi-filter'),url=$root.attr('data-url'),dirs={};
 let data=null,loading=false,selected=null,applied=$form.serialize();
 $('body').addClass('bm-account-directory-page');
 let $popup=$(),targetBusy=false;
 const $target=$('#kpi-target-form'),$targetModal=$('#kpi-target-modal');
 $targetModal.on('show.bs.modal',()=>{if(loading)return false;$target[0].reset();['from','to','employee'].forEach(k=>$target.find('[name='+k+']').val($form.find('[name='+k+']').val()));});
 $target.on('submit',function(e){e.preventDefault();e.stopImmediatePropagation();if(targetBusy||loading||!this.checkValidity())return;
  if(!$.blueUiFeedback||!$.blueUiFeedback.available()||!$.blueUiFeedback.validate($target))return;
  targetBusy=true;const $b=$target.find(':submit').prop('disabled',true),release=()=>{targetBusy=false;$b.prop('disabled',false);};
  $.blueUiFeedback.confirm({title:'Save or replace activity target?',confirmText:'Save'}).then(ok=>{if(!ok){release();return;}$.blueUiFeedback.processing();
   $.ajax({url:$target.attr('action'),method:'POST',data:$target.serialize(),dataType:'json',headers:{Accept:'application/json'}}).done(r=>{$targetModal.modal('hide');load(false).then(()=>$.blueUiFeedback.notify('success',r.message),()=>$.blueUiFeedback.notify('warning','Saved; refresh failed.')).always(release);}).fail(x=>{$.blueUiFeedback.failure($target,x,'Target could not be saved.');release();});
  },release);
 });
 function closeFilter(){$popup.remove();$popup=$();}
 function serverFilter(key,$button){
  closeFilter();if(loading)return;
  const names=key==='date'?['from','to']:[key];
  $popup=$('<div class="card p-3 shadow" role="dialog" aria-label="Report scope filter">').css({position:'fixed',zIndex:1060,width:260,top:$button[0].getBoundingClientRect().bottom,left:Math.max(8,Math.min($button[0].getBoundingClientRect().left,window.innerWidth-275))}).appendTo('body');
  names.forEach(name=>{const $original=$form.find('[name='+name+']'),$control=$original.clone().val($original.val());$popup.append($('<label>').text(name==='from'?'From':name==='to'?'To':name),$control);});
  const $apply=$('<button type="button" class="btn btn-primary btn-sm mt-2">Apply</button>'),$clear=$('<button type="button" class="btn btn-outline-secondary btn-sm mt-2">Clear</button>');
  $popup.append($apply,$clear);$apply.on('click',()=>{if($popup.find(':input').toArray().some(x=>!x.checkValidity()))return;const f=$popup.find('[name=from]').val(),t=$popup.find('[name=to]').val();if(f&&t&&(f>t||(Date.parse(t)-Date.parse(f))/86400000>366)){if($.blueUiFeedback)$.blueUiFeedback.notify('warning','Invalid date range.');return;}names.forEach(n=>$form.find('[name='+n+']').val($popup.find('[name='+n+']').val()));closeFilter();applied=$form.serialize();selected=null;load(false);});
  $clear.on('click',()=>{names.forEach(n=>{const $x=$form.find('[name='+n+']');$x.val(key==='date'?$x[0].defaultValue:'');});closeFilter();applied=$form.serialize();selected=null;load(false);});
 }
 $(document).on('click.crmKpiScope',e=>{if(!$(e.target).closest($popup).length&&!$(e.target).closest('[data-server-filter]').length)closeFilter();}).on('keydown.crmKpiScope',e=>{if(e.key==='Escape')closeFilter();});
 function scopeLabel(n){return $form.find('[name='+n+'] option:selected').text()||'All';}
 $root.find('[data-kpi-directory]').each(function(){
  const $card=$(this),kind=$card.attr('data-kpi-directory');
  dirs[kind]=$.blueMultiDirectory.mount($card,kind==='summary'?'CRM KPI Summary':'CRM KPI Evidence',{markState:true,serverFilter:kind==='summary'?serverFilter:null,onRender:()=>{if($.blueActionMenu)$.blueActionMenu.enhance($card.find('.blue-actions-cell'));}});
 });
 function render(kind,rows){
  const $card=$root.find('[data-kpi-directory='+kind+']'),$wrap=$card.find('.bm-account-table-wrap'),top=$wrap.scrollTop(),left=$wrap.scrollLeft(),$source=$('<table><tbody></tbody></table>');
  rows.forEach(r=>{
   const $tr=$('<tr>'),values=kind==='summary'?[data.from+' — '+data.to,scopeLabel('business'),scopeLabel('source'),scopeLabel('campaign'),scopeLabel('employee'),r.group,r.metric,r.value,r.definition]:[r.reference,r.label,r.value];
   values.forEach(v=>$tr.append($('<td>').text(v===null?'Unavailable':v??'—')));
   if(kind==='summary'){
    const $a=$('<td class="blue-actions-cell">');
    if((data.details[r.key]||[]).length)$a.append($('<button type="button" class="btn btn-outline-primary btn-sm" data-blue-action-label="Source evidence">').attr('data-evidence',r.key).text('Evidence'));
    else $a.text('—');
    $tr.append($a);
   }
   $source.find('tbody').append($tr);
  });
  dirs[kind].replace($source);$wrap.scrollTop(top).scrollLeft(left);
 }
 function evidence(){
  const metric=data?.rows.find(r=>r.metric===selected);
  render('evidence',metric?(data.details[metric.key]||[]):[]);
  $root.find('[data-kpi-directory=evidence] [data-directory-message]').text(metric?metric.metric+' — '+metric.definition:'Select Evidence from a KPI row.');
 }
 function load(silent){
  if(loading)return $.Deferred().reject().promise();loading=true;
  const stops=[];
  if(!silent)$root.find('[data-kpi-directory]').each(function(){stops.push($.blueTableSkeleton.begin($(this).find('tbody'),{rows:10,columns:$(this).find('th').length,directory:true}));});
  return $.ajax({url,data:applied,dataType:'json',headers:{Accept:'application/json'},cache:false}).done(r=>{
   stops.forEach(f=>f());data=r;render('summary',r.rows);evidence();
   $root.find('[data-kpi-directory=summary] [data-directory-message]').text(r.from+' to '+r.to+' — current snapshots are labelled separately. Unavailable means insufficient evidence.');
  }).fail(x=>{
   stops.forEach(f=>f());data=null;render('summary',[]);render('evidence',[]);
   $root.find('[data-directory-message]').text('Report unavailable or access denied.');
   if(!silent&&$.blueUiFeedback)$.blueUiFeedback.failure($form,x,'Report could not be loaded.');
  }).always(()=>{loading=false;});
 }
 $form.on('submit',function(e){e.preventDefault();if(loading)return;if(!this.checkValidity()){this.reportValidity();return;}applied=$form.serialize();selected=null;load(false);});
 $root.on('click','[data-evidence]',function(){const r=data?.rows.find(x=>x.key===$(this).attr('data-evidence'));if(!r)return;selected=r.metric;evidence();$root.find('a[href="#kpi-evidence"]').tab('show');});
 if($.blueModuleSync)$.blueModuleSync.register('crm-kpi',()=>load(true),()=>!loading&&!targetBusy&&!$popup.length&&!$targetModal.hasClass('show'));
 load(false);
});
})(jQuery);
