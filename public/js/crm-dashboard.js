$(function(){
'use strict';
const $root=$('#crm-dashboard'),$table=$('#crm-dashboard-table'),$body=$table.find('tbody'),$status=$('#crm-dashboard-status');
if(!$root.length)return;
$('body').addClass('bm-account-directory-page');
let page=1,length=25,metric='all',filters={},sort='id',dir='desc',seq=0,xhr=null,timer=null,active=null;
const url=$root.attr('data-url'),fields=['id','name','employee','department','business','campaign','source','status','stage','created_at','follow_up'];
const choices=['name','employee','department','business','campaign','source','status','stage'],dates=['created_at','follow_up'];
const widget=$.financeVoucherComponents.createFilter({kind:'heading',accent:'#2563eb'});
function closeFilter(){widget.close();if(active)active.button.attr('aria-expanded','false');active=null;}
function ready(){return (!xhr||xhr.readyState===4)&&!active&&!$('.modal.show,.swal2-container:visible').length;}
function refresh(){clearTimeout(timer);timer=setTimeout(()=>{page=1;load();},180);}
$table.on('click','.bm-account-col',function(e){
 e.stopPropagation();const $btn=$(this),$th=$btn.closest('th'),key=$th.attr('data-key');
 if(active&&active.key===key){closeFilter();return;}
 closeFilter();active={key,button:$btn};$btn.attr('aria-expanded','true');widget.setTitle($th.find('span').first().text());
 if(choices.includes(key))widget.remoteChoices(filters[key]||{exclude:true,values:[]},(search,p)=>$.ajax({url,data:{choice:key,search,choice_page:p},dataType:'json',headers:{Accept:'application/json'}}),next=>{if(next.exclude&&!next.values.length)delete filters[key];else filters[key]=next;refresh();});
 else if(dates.includes(key))widget.dates(filters[key]||{},(which,value)=>{filters[key]={...filters[key],[which]:value};if(!filters[key].from&&!filters[key].to)delete filters[key];refresh();});
 else widget.search(filters[key]||'',value=>{if(value)filters[key]=value;else delete filters[key];refresh();});
 widget.position($btn);widget.$control.find('input,select').first().trigger('focus');
});
widget.$popup.find('.bm-col-asc,.bm-col-desc').on('click',function(){if(!active)return;sort=active.key;dir=$(this).hasClass('bm-col-desc')?'desc':'asc';closeFilter();page=1;load();});
widget.$popup.find('.bm-col-clear').on('click',()=>{if(!active)return;delete filters[active.key];if(sort===active.key){sort='id';dir='desc';}closeFilter();page=1;load();});
$(document).on('click.crmDashboard',e=>{if(!$(e.target).closest(widget.$popup).length&&!$(e.target).closest('.bm-account-col').length)closeFilter();}).on('keydown.crmDashboard',e=>{if(e.key==='Escape')closeFilter();});
function load(silent=false){
 clearTimeout(timer);const n=++seq;if(xhr&&xhr.readyState!==4)xhr.abort();
 const stop=silent?()=>{}:$.blueTableSkeleton.begin($body,{rows:10,columns:12,directory:true});
 if(!silent)$status.text('Loading dashboard…');
 xhr=$.ajax({url,data:{filters:JSON.stringify(filters),sort,dir,metric,page,length},dataType:'json',headers:{Accept:'application/json'},cache:false});
 return xhr.done(r=>{
  if(n!==seq||(silent&&active))return;
  page=r.page;length=r.length;
  $root.find('[data-metric]').each(function(){const k=$(this).attr('data-metric'),v=r.counts[k];$(this).prop('disabled',v===null).toggleClass('active',metric===k).attr('aria-pressed',String(metric===k)).find('strong').text(v===null?'Unavailable':Number(v).toLocaleString());});
  const $wrap=$body.closest('.table-responsive'),top=$wrap.scrollTop(),left=$wrap.scrollLeft();
  const nodes=r.rows.map(row=>{
   const $tr=$('<tr>');fields.forEach(k=>$tr.append($('<td>').text(row[k]===null||row[k]===''?'—':row[k])));
   $tr.append($('<td>',{class:'blue-actions-cell'}).append($('<a>',{href:row.work_url,class:'btn btn-outline-primary btn-sm','data-blue-action-label':'Open Work','data-blue-action-type':'view',text:'Open Work'})));return $tr[0];
  });
  stop();$body.empty().append(nodes);
  if(!nodes.length)$body.append($('<tr>').append($('<td>',{colspan:12,class:'text-center text-muted',text:'No authorized records match these filters.'})));
  if($.blueActionMenu)$.blueActionMenu.enhance($body.find('.blue-actions-cell'));
  $wrap.scrollTop(silent?top:0).scrollLeft(left);
  $table.find('th[data-key]').each(function(){const key=$(this).attr('data-key');$(this).attr('aria-sort',sort===key?(dir==='asc'?'ascending':'descending'):'none').find('button').toggleClass('is-filtered',!!filters[key]||sort===key);});
  $.blueVoucherPagination.render({container:$('#crm-dashboard-pages'),summary:$('#crm-dashboard-count'),total:r.total,length,start:(page-1)*length,onPage:(_,p)=>{page=p;load();}});
  $status.text($root.find('[data-metric="'+metric+'"]').clone().children().remove().end().text().trim()+' — matching lead records');
 }).fail((x,status)=>{if(n!==seq||status==='abort')return;$status.text('Dashboard could not be refreshed.');if(!silent)$.blueUiFeedback.failure($root,x,'Dashboard could not be loaded.');}).always(stop);
}
$('#crm-dashboard-reset').on('click',()=>{filters={};sort='id';dir='desc';metric='all';page=1;length=25;$('#crm-dashboard-length').val('25');closeFilter();load();});
$root.on('click','[data-metric]',function(){metric=$(this).attr('data-metric');page=1;closeFilter();load();});
$('#crm-dashboard-length').on('change',function(){length=Number(this.value);page=1;closeFilter();load();});
if($.blueModuleSync)$.blueModuleSync.register('crm-dashboard',()=>load(true),ready);
load();
});
