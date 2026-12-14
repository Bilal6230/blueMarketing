$(function(){
'use strict';
const $root=$('#crm-dashboard'),$form=$('#crm-dashboard-filters'),$body=$('#crm-dashboard-table tbody'),$status=$('#crm-dashboard-status');
if(!$root.length)return;
let page=1,length=25,metric='all',filters={},seq=0,xhr=null,initialized=false;
const url=$root.attr('data-url'),fields=['id','name','employee','business','campaign','source','status','stage','created_at','follow_up'];
function editing(){return !!($form.find(':focus').length||$('.modal.show,.swal2-container:visible,.ts-dropdown:visible').length);}
function ready(){return (!xhr||xhr.readyState===4)&&!editing();}
function selected(){const result={};$form.serializeArray().forEach(item=>{if(item.value!=='')result[item.name]=item.value;});return result;}
function options(data){
 Object.entries(data).forEach(([key,values])=>{
  const $select=$form.find('[name="'+key+'"]'),value=$select.val()||filters[key]||'';
  if($select[0].tomselect)$select[0].tomselect.destroy();
  $select.empty().append($('<option>',{value:'',text:'All'}));
  values.forEach(item=>$select.append($('<option>',{value:item.value,text:item.label})));
  if(value&&!values.some(item=>String(item.value)===String(value)))$select.append($('<option>',{value,text:'Previously selected'}));
  $select.val(value);
 });
 if($.financeVoucherFeedback&&window.TomSelect)$.financeVoucherFeedback.enhanceSelects($form.find('select'));
}
function load(silent=false){
 const n=++seq;if(xhr&&xhr.readyState!==4)xhr.abort();
 const stop=silent?()=>{}:$.blueTableSkeleton.begin($body,{rows:10,columns:11,directory:true});
 if(!silent)$status.text('Loading dashboard…');
 xhr=$.ajax({url,data:{...filters,metric,page,length},dataType:'json',headers:{Accept:'application/json'},cache:false});
 return xhr.done(r=>{
  if(n!==seq||(silent&&editing()))return;
  if(!initialized||!silent){options(r.options);initialized=true;}
  page=r.page;length=r.length;
  $root.find('[data-metric]').each(function(){const k=$(this).attr('data-metric'),v=r.counts[k];$(this).prop('disabled',v===null).toggleClass('active',metric===k).attr('aria-pressed',String(metric===k)).find('strong').text(v===null?'Unavailable':Number(v).toLocaleString());});
  const top=$body.closest('.table-responsive').scrollTop();
  const nodes=r.rows.map(row=>{
   const $tr=$('<tr>');fields.forEach(k=>$tr.append($('<td>').text(row[k]??'—')));
   $tr.append($('<td>',{class:'blue-actions-cell'}).append($('<a>',{href:row.work_url,class:'btn btn-outline-primary btn-sm','data-blue-action-label':'Open Work','data-blue-action-type':'view',text:'Open Work'})));
   return $tr[0];
  });
  $body.empty().append(nodes);
  if(!nodes.length)$body.append($('<tr>').append($('<td>',{colspan:11,class:'text-center text-muted',text:'No authorized records match these filters.'})));
  if($.blueActionMenu)$.blueActionMenu.enhance($body.find('.blue-actions-cell'));
  $body.closest('.table-responsive').scrollTop(silent?top:0);
  $.blueVoucherPagination.render({container:$('#crm-dashboard-pages'),summary:$('#crm-dashboard-count'),total:r.total,length,start:(page-1)*length,buttonClass:'bm-account-page',onPage:(_,p)=>{page=p;load();}});
  $status.text($root.find('[data-metric="'+metric+'"]').clone().children().remove().end().text().trim()+' — matching lead records');
 }).fail((x,status)=>{if(n!==seq||status==='abort')return;$status.text('Dashboard could not be refreshed.');if(!silent)$.blueUiFeedback.failure($form,x,'Dashboard could not be loaded.');}).always(stop);
}
$form.on('submit',function(e){e.preventDefault();filters=selected();page=1;load();});
$('#crm-dashboard-reset').on('click',()=>{$form[0].reset();$form.find('select').each(function(){if(this.tomselect)this.tomselect.clear(true);});filters={};metric='all';page=1;load();});
$root.on('click','[data-metric]',function(){metric=$(this).attr('data-metric');page=1;load();});
$('#crm-dashboard-length').on('change',function(){length=Number(this.value);page=1;load();});
if($.blueModuleSync)$.blueModuleSync.register('crm-dashboard',()=>load(true),ready);
load();
});
