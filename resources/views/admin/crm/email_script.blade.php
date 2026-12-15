<script>
$(function(){
 const $pane=$('#crm-email'),$rows=$('#crm-email-rows'),$state=$('#crm-email-state'),$form=$('#crm-email-form');
 let page=1,last=1,busy=false,dirty=false,key=null,seq=0;
 function load(){
  const n=++seq;$rows.empty();$state.text('Loading email...');
  return $.getJSON(@json(route('crm.email.history',['lead'=>$data->id])),{page}).done(r=>{
   if(n!==seq)return;
   page=r.page;last=r.last_page;$state.text(r.rows.length?'':'No email messages.');
   r.rows.forEach(a=>{
    const $item=$('<div class="border rounded p-2 mb-2">');
    $item.append($('<strong>').text(a.subject),$('<small class="d-block text-muted">').text(a.direction+' · '+a.status+' · '+a.at),
      $('<small class="d-block text-muted">').text('Thread '+a.thread.slice(0,12)),
      $('<div>').css({'white-space':'pre-wrap','overflow-wrap':'anywhere'}).text(a.body));
    for(let i=0;i<a.attachments;i++)$item.append($('<a class="btn btn-outline-primary btn-sm mr-1">').attr('href',@json(route('crm.email.download',['message'=>0,'index'=>0])).replace(/0\/attachment\/0$/,a.id+'/attachment/'+i)).text('Attachment '+(i+1)));
    if($form.length)$item.append($('<button type="button" class="btn btn-outline-primary btn-sm mr-1">').text('Reply').on('click',()=>{
     if(busy)return;$form.find('[name=reply_to]').val(a.id);$form.find('[name=subject]').val('Re: '+a.subject.replace(/^Re:\s*/i,'').slice(0,196));$('#crm-email-reply').text('Reply to: '+a.subject);dirty=true;key=null;
    }));
    if(a.can_send)$item.append($('<button type="button" class="btn btn-outline-primary btn-sm">').text(a.transport==='smtp'?'Send test email':'Sandbox send').on('click',()=>{
     if(busy||!$.blueUiFeedback)return;busy=true;
     $.blueUiFeedback.confirm({title:a.transport==='smtp'?'Send real email to approved test recipient?':'Send to array sandbox only?',confirmText:a.transport==='smtp'?'Send test email':'Sandbox send'}).then(ok=>{
      if(!ok)return;
      return $.ajax({url:@json(route('crm.email.send',['message'=>0])).replace(/0\/send$/,a.id+'/send'),method:'POST',data:{_token:@json(csrf_token()),transport:a.transport},headers:{Accept:'application/json'}})
       .then(()=>{load();$.blueUiFeedback.notify('success',a.transport==='smtp'?'Gmail SMTP accepted the email. Check the recipient inbox.':'Sandbox email recorded; no customer delivery.');},()=>{load();$.blueUiFeedback.notify('error','Send unavailable. Check status before proceeding; do not resend an uncertain message.');});
     }).finally(()=>{busy=false;});
    }));
    $rows.append($item);
   });
   $('#crm-email-prev').prop('disabled',page<=1);$('#crm-email-next').prop('disabled',page>=last);
  }).fail(()=>{if(n===seq){$rows.empty();$state.text('Email history unavailable or access denied.');}});
 }
 $('a[href="#crm-email"]').on('shown.bs.tab',load);
 $('#crm-email-prev').on('click',()=>{if(!busy&&page>1){page--;load();}});
 $('#crm-email-next').on('click',()=>{if(!busy&&page<last){page++;load();}});
 $form.on('input change','input,textarea,select',()=>{dirty=true;key=null;});
 $('#crm-email-template').on('change',function(){$form.find('[name=body]').prop('required',this.value==='custom').prop('disabled',this.value!=='custom');});
 $('#crm-email-clear').on('click',()=>{$form.find('[name=reply_to]').val('');$('#crm-email-reply').empty();key=null;dirty=true;});
 $form.on('submit',function(e){
  e.preventDefault();if(busy||!$.blueUiFeedback||!$.blueUiFeedback.validate($form)||!window.crypto?.randomUUID)return;
  key=key||crypto.randomUUID();
  const data=new FormData(this);data.append('key',key);busy=true;const $button=$form.find(':submit').prop('disabled',true);
  $.blueUiFeedback.confirm({title:'Prepare email for configured transport?',confirmText:'Prepare'}).then(ok=>{
   if(!ok)return;
   return $.ajax({url:@json(route('crm.email.prepare',['lead'=>$data->id])),method:'POST',data,processData:false,contentType:false,headers:{Accept:'application/json'}})
    .then(()=>{$form[0].reset();$form.find('[name=body]').prop('disabled',false).prop('required',true);$('#crm-email-reply').empty();key=null;dirty=false;page=1;load();$.blueUiFeedback.notify('success','Prepared; not sent.');},x=>$.blueUiFeedback.failure($form,x,'Email preparation failed.'));
  }).finally(()=>{busy=false;$button.prop('disabled',false);});
 });
 if($.blueModuleSync)$.blueModuleSync.register('crm-email-history',()=> $pane.hasClass('active')?load():$.Deferred().resolve().promise(),()=>!busy&&!dirty);
});
</script>
