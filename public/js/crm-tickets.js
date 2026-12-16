(function($){
'use strict';
$(function(){
 const $root=$('#crm-tickets-page');if(!$root.length)return;
 const url=$root.attr('data-url'),$body=$('#crm-ticket-rows'),$create=$('#crm-ticket-create'),$view=$('#crm-ticket-view'),$change=$('#crm-ticket-change');
 let page=1,length=25,busy=false,current=null,seq=0,xhr=null,delay=null;
 function pretty(v){return String(v??'—').replace(/_/g,' ').replace(/^./,c=>c.toUpperCase());}
 function uuid(){if(!window.crypto||!crypto.randomUUID){$.blueUiFeedback.notify('error','Secure request identity unavailable.');return null;}return crypto.randomUUID();}
 function load(){
  let n=++seq;if(xhr)xhr.abort();$('#crm-ticket-message').text('Loading tickets…');
  const stop=$.blueTableSkeleton.begin($body,{rows:10,columns:10,directory:true});
  xhr=$.ajax({url,data:{q:$('#crm-ticket-search').val(),status:$('#crm-ticket-status').val(),page,length},dataType:'json',headers:{Accept:'application/json'},cache:false});
  return xhr.done(function(r){if(n!==seq)return;stop();$body.empty();if(r.total&&page>Math.ceil(r.total/length)){page=Math.ceil(r.total/length);load();return;}
   r.rows.forEach(function(t){
    const $tr=$('<tr>');['reference','customer','subject','category','priority','status','assignee','department','due_date'].forEach(k=>$tr.append($('<td>').text(['status','priority','category'].includes(k)?pretty(t[k]):t[k]??'—')));
    $tr.append($('<td class="blue-actions-cell">').append($('<button type="button" class="btn btn-outline-primary btn-sm" data-blue-action-label="View ticket" data-blue-action-type="view">').attr('data-ticket-ref',t.reference).text('View')));$body.append($tr);
   });
   if(!r.rows.length)$body.append($('<tr>').append($('<td colspan="10" class="text-center text-muted">').text('No authorized tickets found.')));
   if($.blueActionMenu)$.blueActionMenu.enhance($body.find('.blue-actions-cell'));
   $.blueVoucherPagination.render({container:$('#crm-ticket-pages'),summary:$('#crm-ticket-count'),total:r.total,length,start:(page-1)*length,onPage:(_,p)=>{page=p;load();}});
   $('#crm-ticket-message').text('');
  }).fail(function(_,status){if(n!==seq||status==='abort')return;stop();$body.empty();$('#crm-ticket-message').text('Tickets unavailable or access denied.');}).always(stop);
 }
 function detail(ref){
  if(busy)return;busy=true;current=null;
  $('#crm-ticket-details').empty().append($('<div role="status" class="text-muted py-3">').text('Loading ticket details…'));
  $('#crm-ticket-history').empty();$('#crm-ticket-note,#crm-ticket-assign,#crm-ticket-move').hide();$view.modal('show');
  $.ajax({url:url+'/'+encodeURIComponent(ref),dataType:'json',headers:{Accept:'application/json'},cache:false}).done(function(t){
   current=t;const $details=$('#crm-ticket-details').empty(),$history=$('#crm-ticket-history').empty();
   [['Reference',t.reference],['Customer',t.customer],['Subject',t.subject],['Details',t.description],['Priority',pretty(t.priority)],['Status',pretty(t.status)],['Assigned employee',t.assignee],['Department',t.department],['Due date',t.due_date],['Resolution',t.resolution]].forEach(([k,v])=>$details.append($('<div class="mb-2">').append($('<strong>').text(k+': '),document.createTextNode(String(v??'—')))));
   t.history.slice().reverse().forEach(e=>{const $item=$('<div class="border-bottom pb-2 mb-2">');$item.append($('<strong>').text(pretty(e.event)+(e.visibility?' — '+pretty(e.visibility):'')),$('<small class="d-block text-muted">').text((e.at||'')+' · Employee #'+e.actor_id));
    if(e.from!==undefined)$item.append($('<div>').text(pretty(e.from)+' → '+pretty(e.to)));if(e.body)$item.append($('<div>').text(e.body));$history.append($item);});
   $('#crm-ticket-note').toggle(t.can_update&&t.status!=='closed');$('#crm-ticket-assign').toggle(t.can_update&&t.can_manage&&t.status!=='closed');$('#crm-ticket-move').toggle(t.can_update&&next(t).length>0); 
  }).fail(x=>{$('#crm-ticket-details').text('Ticket unavailable or access denied.');$.blueUiFeedback.failure($(),x,'Ticket unavailable.');}).always(()=>{busy=false;});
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
  if(!$.blueUiFeedback.available()||!$.blueUiFeedback.validate($f))return;
  busy=true;$button.prop('disabled',true);
  const release=()=>{busy=false;$button.prop('disabled',false);};
  $.blueUiFeedback.confirm({title:'Save ticket?',confirmText:'Save'}).then(function(ok){if(!ok){release();return;}$.blueUiFeedback.processing();
   $.ajax({url:$f.attr('action'),method:'POST',data:$f.serialize(),dataType:'json',headers:{Accept:'application/json'}}).done(function(r){if(r.success!==true){$.blueUiFeedback.notify('error','Save not confirmed.');release();return;}$f.closest('.modal').modal('hide');load().then(()=>$.blueUiFeedback.notify('success',r.message),()=>$.blueUiFeedback.notify('warning','Saved, but list refresh failed.')).always(release);}).fail(x=>{$.blueUiFeedback.failure($f,x,'Ticket could not be saved.');release();});
  },release);
 });
 $('#crm-ticket-search').on('input',()=>{clearTimeout(delay);delay=setTimeout(()=>{page=1;load();},250);});
 $('#crm-ticket-status').on('change',()=>{page=1;load();});$('#crm-ticket-length').on('change',function(){length=Number(this.value);page=1;load();});
 $('#crm-ticket-reset').on('click',()=>{$('#crm-ticket-search,#crm-ticket-status').val('');page=1;length=25;$('#crm-ticket-length').val('25');load();});load();
 const initial=new URLSearchParams(location.search).get('ticket');if(initial&&/^[0-9A-HJKMNP-TV-Z]{26}$/.test(initial))detail(initial);
});
})(jQuery);
