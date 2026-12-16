(function($){
'use strict';
$(function(){
 const $root=$('#crm-kpi-page');if(!$root.length)return;
 const $form=$('#crm-kpi-filter'),url=$root.attr('data-url'),dirs={};
 let data=null,loading=false,selected=null,applied=$form.serialize();
 $('body').addClass('bm-account-directory-page');
 if($.financeVoucherFeedback&&window.TomSelect)$.financeVoucherFeedback.enhanceSelects($form.find('select'));
 $root.find('[data-kpi-directory]').each(function(){
  const $card=$(this),kind=$card.attr('data-kpi-directory');
  dirs[kind]=$.blueMultiDirectory.mount($card,kind==='summary'?'CRM KPI Summary':'CRM KPI Evidence',{markState:true,onRender:()=>{if($.blueActionMenu)$.blueActionMenu.enhance($card.find('.blue-actions-cell'));}});
 });
 function render(kind,rows){
  const $card=$root.find('[data-kpi-directory='+kind+']'),$wrap=$card.find('.bm-account-table-wrap'),top=$wrap.scrollTop(),left=$wrap.scrollLeft(),$source=$('<table><tbody></tbody></table>');
  rows.forEach(r=>{
   const $tr=$('<tr>'),values=kind==='summary'?[r.group,r.metric,r.value,r.definition]:[r.reference,r.label,r.value];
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
 if($.blueModuleSync)$.blueModuleSync.register('crm-kpi',()=>load(true),()=>!loading&&!$form.find(':focus').length);
 load(false);
});
})(jQuery);
