(function($){
'use strict';
$(function(){
 const $root=$('#crm-tickets-page');if(!$root.length)return;
 const url=$root.attr('data-url'),$body=$('#crm-ticket-rows'),$create=$('#crm-ticket-create'),$view=$('#crm-ticket-view'),$change=$('#crm-ticket-change');
 let page=1,length=25,busy=false,current=null,seq=0,xhr=null,delay=null,filters={},sort='reference',dir='desc',active=null;
 const fields=['reference','customer','subject','category','priority','status','assignee','department','due_date'];
 const $table=$body.closest('table'),$card=$table.closest('.bm-account-card'),$wrap=$table.closest('.table-responsive');
 const widget=$.financeVoucherComponents.createFilter({kind:'heading'});
 $('body').addClass('bm-account-directory-page');
 function params(){return {q:$('#crm-ticket-search').val(),status:$('#crm-ticket-status').val(),page,length,filters:JSON.stringify(filters),sort,dir};}
 function closeFilter(){widget.close();if(active)active.button.attr('aria-expanded','false');active=null;}
 function filterLoad(){clearTimeout(delay);delay=setTimeout(()=>{page=1;load();},180);}
 $table.on('click','.bm-account-col',function(e){e.stopPropagation();const $b=$(this),key=$b.closest('th').attr('data-key');if(active&&active.key===key){closeFilter();return;}closeFilter();active={key,button:$b};$b.attr('aria-expanded','true');widget.setTitle($b.closest('th').find('span').text());widget.search(filters[key]||'',v=>{if(v)filters[key]=v;else delete filters[key];filterLoad();});widget.position($b);});
 widget.$popup.find('.bm-col-asc,.bm-col-desc').on('click',function(){if(!active)return;sort=active.key;dir=$(this).hasClass('bm-col-desc')?'desc':'asc';closeFilter();page=1;load();});
 widget.$popup.find('.bm-col-clear').on('click',()=>{if(!active)return;delete filters[active.key];if(sort===active.key){sort='reference';dir='desc';}closeFilter();page=1;load();});
 $(document).on('click.crmTicketFilters',e=>{if(!$(e.target).closest(widget.$popup).length&&!$(e.target).closest('.bm-account-col').length)closeFilter();}).on('keydown.crmTicketFilters',e=>{if(e.key==='Escape')closeFilter();});
 const tools=$.blueModernDirectoryTools.mount({card:$card,table:$table,title:'CRM Tickets',strictReport:true,getRows:async()=>{const snapshot=params(),out=[];let total=null,p=1;do{const r=await $.ajax({url,data:{...snapshot,page:p,length:100},dataType:'json',headers:{Accept:'application/json'},cache:false});if(!Array.isArray(r.rows)||!Number.isSafeInteger(r.total)||r.page!==p)throw Error('Records changed during export. Retry.');if(total===null)total=r.total;if(total!==r.total||(!r.rows.length&&out.length<total))throw Error('Records changed during export. Retry.');r.rows.forEach(t=>out.push(fields.map(k=>['category','priority','status'].includes(k)?pretty(t[k]):t[k]??'').concat('')));p++;}while(out.length<total);if(out.length!==total)throw Error('Export count mismatch.');return out;}});
 function pretty(v){return String(v??'—').replace(/_/g,' ').replace(/^./,c=>c.toUpperCase());}
 function uuid(){if(!window.crypto||!crypto.randomUUID){$.blueUiFeedback.notify('error','Secure request identity unavailable.');return null;}return crypto.randomUUID();}
 function load(silent=false){
  let n=++seq;if(xhr&&xhr.readyState!==4)xhr.abort();if(!silent)$('#crm-ticket-message').text('Loading tickets…');
  const top=$wrap.scrollTop(),left=$wrap.scrollLeft();
  const stop=silent?()=>{}:$.blueTableSkeleton.begin($body,{rows:10,columns:10,directory:true});
  xhr=$.ajax({url,data:params(),dataType:'json',headers:{Accept:'application/json'},cache:false});
  return xhr.done(function(r){if(n!==seq)return;stop();$body.empty();page=r.page;
   r.rows.forEach(function(t){
    const $tr=$('<tr>');['reference','customer','subject','category','priority','status','assignee','department','due_date'].forEach(k=>$tr.append($('<td>').text(['status','priority','category'].includes(k)?pretty(t[k]):t[k]??'—')));
    $tr.append($('<td class="blue-actions-cell">').append($('<button type="button" class="btn btn-outline-primary btn-sm" data-blue-action-label="View ticket" data-blue-action-type="view">').attr('data-ticket-ref',t.reference).text('View')));$body.append($tr);
   });
   if(!r.rows.length)$body.append($('<tr>').append($('<td colspan="10" class="text-center text-muted">').text('No authorized tickets found.')));
   if($.blueActionMenu){$.blueActionMenu.close();$.blueActionMenu.enhance($body.find('.blue-actions-cell'));}
   $.blueVoucherPagination.render({container:$('#crm-ticket-pages'),summary:$('#crm-ticket-count'),total:r.total,length,start:(page-1)*length,onPage:(_,p)=>{page=p;load();}});
   if(tools)tools.refresh();$wrap.scrollTop(top).scrollLeft(left);
   $table.find('th[data-key]').each(function(){const key=$(this).attr('data-key');$(this).attr('aria-sort',sort===key?(dir==='asc'?'ascending':'descending'):'none').find('button').toggleClass('is-filtered',!!filters[key]||sort===key);});
   $('#crm-ticket-message').text('');
  }).fail(function(_,status){if(n!==seq||status==='abort')return;stop();$body.empty();$('#crm-ticket-message').text('Tickets unavailable or access denied.');}).always(stop);
 }
 function detail(ref,silent=false){
  if(busy)return;busy=true;current=null;
  if(!silent)$('#crm-ticket-details').empty().append($('<div role="status" class="text-muted py-3">').text('Loading ticket details…'));
  if(!silent)$('#crm-ticket-history').empty();$('#crm-ticket-note,#crm-ticket-assign,#crm-ticket-move').hide();if(!silent)$view.modal('show');
  return $.ajax({url:url+'/'+encodeURIComponent(ref),dataType:'json',headers:{Accept:'application/json'},cache:false}).done(function(t){
   current=t;const $details=$('#crm-ticket-details').empty(),$history=$('#crm-ticket-history').empty();
   [['Reference',t.reference],['Customer',t.customer],['Subject',t.subject],['Details',t.description],['Priority',pretty(t.priority)],['Status',pretty(t.status)],['Assigned employee',t.assignee],['Department',t.department],['Due date',t.due_date],['Resolution',t.resolution]].forEach(([k,v])=>$details.append($('<div class="mb-2">').append($('<strong>').text(k+': '),document.createTextNode(String(v??'—')))));
   t.history.slice().reverse().forEach(e=>{const $item=$('<div class="border-bottom pb-2 mb-2">');$item.append($('<strong>').text(pretty(e.event)+(e.visibility?' — '+pretty(e.visibility):'')),$('<small class="d-block text-muted">').text((e.at||'')+' · Employee #'+e.actor_id));
    if(e.from!==undefined)$item.append($('<div>').text(pretty(e.from)+' → '+pretty(e.to)));if(e.body)$item.append($('<div>').text(e.body));$history.append($item);});
   $('#crm-ticket-note').toggle(t.can_update&&t.status!=='closed');$('#crm-ticket-assign').toggle(t.can_update&&t.can_manage&&t.status!=='closed');$('#crm-ticket-move').toggle(t.can_update&&next(t).length>0); 
  }).fail(x=>{current=null;$('#crm-ticket-history').empty();$('#crm-ticket-details').text('Ticket unavailable or access denied.');if(!silent)$.blueUiFeedback.failure($(),x,'Ticket unavailable.');}).always(()=>{busy=false;});
 }
 function next(t){return ({open:['in_progress','resolved'],reopened:['in_progress','resolved'],in_progress:['resolved'],resolved:t.can_manage?['closed','reopened']:[],closed:t.can_manage?['reopened']:[]})[t.status]||[];}
 function change(action){
  if(busy||!current)return;const key=uuid();if(!key)return;
  const $form=$change.find('form');$form[0].reset();$.blueValidationFeedback.clear($form);
  $form.attr('action',url+'/'+encodeURIComponent(current.reference));
  $form.find('[name=action]').val(action);$form.find('[name=version]').val(current.version);$form.find('[name=request_key]').val(key);
  $form.find('[data-ticket-field]').each(function(){const enabled=$(this).attr('data-ticket-field')===action;$(this).toggle(enabled).find(':input').prop('disabled',!enabled).prop('required',enabled);});
  if(action==='status'){const $s=$form.find('[name=status]').empty();next(current).forEach(x=>$s.append($('<option>').val(x).text(pretty(x))));}
  $('#crm-ticket-change-title').text({note:'Add Note',status:'Update Status',assign:'Reassign Ticket'}[action]);
  $view.one('hidden.bs.modal',()=>$change.modal('show')).modal('hide');
 }
 $('#crm-ticket-new').on('click',function(){if(busy)return;const key=uuid();if(!key)return;const $f=$create.find('form');$f[0].reset();$.blueValidationFeedback.clear($f);$f.find('[name=request_key]').val(key);$create.modal('show');});
 $body.on('click','[data-ticket-ref]',function(){detail($(this).attr('data-ticket-ref'));});
 $('#crm-ticket-note').on('click',()=>change('note'));$('#crm-ticket-move').on('click',()=>change('status'));$('#crm-ticket-assign').on('click',()=>change('assign'));
 $create.add($change).find('form').on('submit',function(e){
  e.preventDefault();e.stopImmediatePropagation();if(busy)return;const $f=$(this),$button=$f.find(':submit');
  if(!$.blueUiFeedback||!$.blueValidationFeedback||!$.blueUiFeedback.available()){if(!$f.find('.ticket-feedback-error').length)$f.find('.modal-body').prepend($('<div class="alert alert-danger ticket-feedback-error" role="alert">').text('Action feedback unavailable. Reload before saving.'));return;}if(!$.blueUiFeedback.validate($f))return;
  busy=true;$button.prop('disabled',true);
  const release=()=>{busy=false;$button.prop('disabled',false);};
  const creating=$f.closest('#crm-ticket-create').length===1,confirmation={title:'Save ticket?',confirmText:'Save'};
  (creating?$.blueUiFeedback.confirmForm($f,confirmation,'create-crm-ticket'):$.blueUiFeedback.confirm(confirmation)).then(function(ok){if(!ok){release();return;}$.blueUiFeedback.processing();
   $.ajax({url:$f.attr('action'),method:'POST',data:$f.serialize(),dataType:'json',headers:{Accept:'application/json'}}).done(function(r){if(r.success!==true){if(creating)$.blueUiFeedback.reportForm($f,'create-crm-ticket','error','Ticket save not confirmed.');$.blueUiFeedback.notify('error','Save not confirmed.');release();return;}if(creating)$.blueUiFeedback.reportForm($f,'create-crm-ticket','success',r.message||'Ticket created.');$f.closest('.modal').modal('hide');load().then(()=>$.blueUiFeedback.notify('success',r.message),()=>$.blueUiFeedback.notify('warning','Saved, but list refresh failed.')).always(release);}).fail(x=>{if(creating)$.blueUiFeedback.reportFormFailure($f,'create-crm-ticket',x,'Unable to save ticket. Check the validation or error message.');$.blueUiFeedback.failure($f,x,'Ticket could not be saved.');release();});
  },release);
 });
 $('#crm-ticket-search').on('input',()=>{clearTimeout(delay);delay=setTimeout(()=>{page=1;load();},250);});
 $('#crm-ticket-status').on('change',()=>{page=1;load();});$('#crm-ticket-length').on('change',function(){length=Number(this.value);page=1;load();});
 $('#crm-ticket-reset').on('click',()=>{$('#crm-ticket-search,#crm-ticket-status').val('');page=1;length=25;filters={};sort='reference';dir='desc';closeFilter();$('#crm-ticket-length').val('25');load();});
 if($.blueModuleSync)$.blueModuleSync.register('crm-tickets',()=>{const ref=$view.hasClass('show')&&current?current.reference:null;return load(true).then(()=>ref&&$view.hasClass('show')?detail(ref,true):undefined);},()=>!busy&&!active&&(!xhr||xhr.readyState===4)&&!$create.hasClass('show')&&!$change.hasClass('show')&&!$('.swal2-container:visible,.fvc-open:visible').length&&!$root.find('input:focus,select:focus,textarea:focus').length);
 load();
 $view.on('hidden.bs.modal',()=>{current=null;});
 const initial=new URLSearchParams(location.search).get('ticket');if(initial&&/^[0-9A-HJKMNP-TV-Z]{26}$/.test(initial))detail(initial);
});
})(jQuery);
