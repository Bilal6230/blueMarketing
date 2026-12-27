<script>
$(function(){
 const $body=$('#si-table tbody'),$status=$('#service-integration-status'),$add=$('#si-add');
 const fields=@json(collect(\App\Services\Configuration\ServiceIntegrations::fields())->map(fn($group)=>collect($group)->map(fn($f)=>['secret'=>$f[2]])->all())->all());
 const profiles=@json(\App\Services\Configuration\ServiceIntegrations::smtpProfiles());
 const aiProfiles=@json(\App\Services\Configuration\AiProvider::PROVIDERS);
 const titles={ai:'AI Integration',smtp:'Email / SMTP',sms:'SMS / Twilio',pusher:'Pusher / Realtime',whatsapp:'WhatsApp Business',recaptcha:'Google reCAPTCHA',meta:'Meta Lead Integrations',email_inbound:'Email Inbound Adapter'};
 const writable=@json(auth()->user()->can('update setting'));
 const $modal=$('<div class="modal fade bm-user-modal" tabindex="-1" role="dialog" aria-labelledby="si-modal-title">').appendTo('body');
 const $dialog=$('<div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">').appendTo($modal);
 const $content=$('<div class="modal-content si-unified-content">').appendTo($dialog);
 const $header=$('<div class="modal-header">').appendTo($content);
 const $title=$('<h5 class="modal-title" id="si-modal-title">').appendTo($header);
 $header.append($('<button type="button" class="close" data-dismiss="modal" aria-label="Close">').text('×'));
 const $aiTabs=$('<div class="nav nav-pills border-bottom px-3 py-2 si-ai-tabs" role="group" aria-label="AI configuration section" hidden>').appendTo($content);
 let assistantDisplayName=$('#service-integrations').attr('data-assistant-name')||'Robin';
 const $robinTab=$('<button type="button" class="btn btn-sm mr-2" data-ai-config-section="robin"></button>').text(assistantDisplayName+' Assistant').appendTo($aiTabs);
 const $crmTab=$('<button type="button" class="btn btn-sm" data-ai-config-section="crm">CRM Monitoring</button>').appendTo($aiTabs);
 const $form=$('<form class="si-config-form" data-ajax="off">').appendTo($content);
 const $editor=$('<div class="modal-body">').appendTo($form);
 const $footer=$('<div class="modal-footer">').appendTo($form);
 const $save=$('<button type="submit" class="btn btn-primary">').text('Save configuration').appendTo($footer);
 $footer.prepend($('<button type="button" class="btn btn-secondary" data-dismiss="modal">').text('Cancel'));
 const $robinForm=$('#erp-assistant-config').appendTo($content);
 let states={},assistantState={},busy=false,assistantBusy=false,editing=null,loaded=false,loading=false,refreshRequired=false,assistantLoaded=false;
 let openAiOnLoad=$('#service-integrations').attr('data-open-ai')==='1';
 function endpoint(name,key){return name.replace('SERVICE',key);}
 const saveUrl=@json(route('setting.service-integrations.save',['key'=>'SERVICE']));
 const testUrl=@json(route('setting.service-integrations.test',['key'=>'SERVICE']));
 function load(){
  if(busy||loading)return;
  loading=true;$add.prop('disabled',true);$body.find('button').prop('disabled',true);
  $status.text('Loading service settings...');
  return $.getJSON(@json(route('setting.service-integrations.index'))).done(r=>{
   states=r.services;assistantState=r.assistant||{};assistantDisplayName=assistantState.name||assistantDisplayName;
   $robinTab.text(assistantDisplayName+' Assistant');$('[data-assistant-summary-name]').text(assistantDisplayName);
   loaded=true;refreshRequired=false;$body.empty();$status.empty();
   Object.entries(states).forEach(([key,state],index)=>{
    const ready=Object.values(state.present).every(Boolean),enabled=!['ai','sms'].includes(key)||String(state.values.enabled)==='1';
    const provider=key==='ai'?(aiProfiles[state.values.provider]||'—')+(state.values.model?' / '+state.values.model:''):key==='sms'?'Twilio':key==='smtp'?(profiles[state.values.host]?.name||state.values.host||'—'):key==='pusher'?(state.values.cluster||'—'):key==='whatsapp'?(state.values.business_account_id||'—'):key==='meta'?(state.values.graph_version||'—'):'—';
    const $tr=$('<tr>').attr('data-service',key);
    if(key==='ai'){
     const assistantMode=assistantState.unavailable?'unavailable':(assistantState.enabled===false?'disabled':assistantState.mode||'disabled'),robinReady=assistantMode==='mock'||(assistantMode==='live'&&assistantState.has_key);
     const robinProvider=(aiProfiles[assistantState.provider]||assistantState.provider||'—')+(assistantState.model?' / '+assistantState.model:'');
     $tr.append($('<td>').text(index+1),$('<td>').text(titles[key]),
       $('<td>').append($('<div>').text(assistantDisplayName+': '+(assistantMode==='unavailable'?'Unavailable':assistantMode==='disabled'?'Disabled':robinProvider)),$('<small class="text-muted">').text('CRM: '+provider)),
       $('<td>').append($('<div>').text(assistantDisplayName+': '+(assistantState.unavailable?'Unknown':assistantState.revision?'Database':'Default')),$('<small class="text-muted">').text('CRM: '+(state.source==='database'?'Database':'Environment'))),
       $('<td>').append($('<div>').append($('<span>').addClass('badge '+(robinReady?'badge-success':'badge-secondary')).text(assistantDisplayName+': '+(robinReady?(assistantMode==='mock'?'Mock':'Live'):assistantState.unavailable?'Unavailable':'Disabled / not configured'))),
          $('<div class="mt-1">').append($('<span>').addClass('badge '+(ready&&enabled?'badge-success':'badge-secondary')).text('CRM: '+(ready?(enabled?'Configured':'Disabled'):'Not configured')))),
       $('<td>').text(state.last_tested_at?'CRM: '+state.last_tested_at:'—'));
     const $actions=$('<td class="text-nowrap">');
     $actions.append($('<button type="button" class="btn btn-outline-primary btn-sm mr-1" data-configure-ai>').text(writable?'Configure AI':'View AI').on('click',()=>open('ai','robin')));
     if(writable)$actions.append($('<button type="button" class="btn btn-outline-primary btn-sm">').attr('title','Test saved CRM monitoring configuration').append($('<i class="fas fa-plug mr-1">'),'Test CRM').prop('disabled',!state.revision).on('click',()=>test(key)));
     $tr.append($actions);
    }else{
     [index+1,titles[key],provider,state.source==='database'?'Database':'Environment'].forEach(x=>$tr.append($('<td>').text(x)));
     $tr.append($('<td>').append($('<span>').addClass('badge '+(ready?'badge-success':'badge-secondary')).text(ready?(enabled?'Configured':'Disabled'):'Not configured')),$('<td>').text(state.last_tested_at||'—'));
     const $actions=$('<td class="text-nowrap">');
     if(writable){
      $actions.append($('<button type="button" class="btn btn-outline-primary btn-sm mr-1">').attr('title',state.revision?'Edit':'Add configuration').append($('<i>').addClass(state.revision?'fas fa-edit':'fas fa-plus')).on('click',()=>open(key)));
      $actions.append($('<button type="button" class="btn btn-outline-primary btn-sm">').attr('title','Test saved configuration').append($('<i class="fas fa-plug mr-1">'),'Test').prop('disabled',!state.revision).on('click',()=>test(key)));
     }
     $tr.append($actions);
    }
    $body.append($tr);
   });
   $add.prop('disabled',!writable||!Object.values(states).some(s=>!s.revision));
  }).fail(()=>{$status.text('Service settings unavailable. Retry by reopening the tab.');if(!loaded)$body.empty();refreshRequired=true;}).always(()=>{loading=false;if(openAiOnLoad&&loaded&&!refreshRequired){openAiOnLoad=false;open('ai','robin');}});
 }
 function section(which){
  if(editing!=='ai'||busy||assistantBusy)return;
  const robin=which==='robin';
  $form.prop('hidden',robin);$robinForm.prop('hidden',!robin);
  $robinTab.toggleClass('btn-primary',robin).toggleClass('btn-outline-primary',!robin).attr('aria-pressed',String(robin));
  $crmTab.toggleClass('btn-primary',!robin).toggleClass('btn-outline-primary',robin).attr('aria-pressed',String(!robin));
  if(robin&&!assistantLoaded){assistantLoaded=true;$(document).trigger('erp:assistant:settings-open');}
 }
 $robinTab.on('click',()=>section('robin'));
 $crmTab.on('click',()=>section('crm'));
 $(document).on('erp:assistant:settings-busy',(_event,value)=>{assistantBusy=!!value;});
 $(document).on('erp:assistant:settings-saved',()=>{load();});
 function open(key,aiSection){
  if(busy||assistantBusy||loading||refreshRequired||(!writable&&key!=='ai'))return;
  const available=Object.keys(states).filter(k=>!states[k].revision);
  editing=key||available[0];if(!editing)return;
  const state=states[editing];$editor.empty();$title.text(editing==='ai'?'AI Integration':(state.revision?'Edit ':'Add ')+titles[editing]);
  $aiTabs.prop('hidden',editing!=='ai');$form.prop('hidden',false);$robinForm.prop('hidden',true);
  if(!key&&available.length>1){
   const $choice=$('<select class="form-control mb-3">');
   available.forEach(k=>$choice.append($('<option>').val(k).text(titles[k])));
   $choice.val(editing).on('change',()=>open($choice.val()));
   $editor.append($('<label>').text('Service'),$choice);
  }
  const $row=$('<div class="row">').appendTo($editor);
  Object.entries(fields[editing]).forEach(([name,meta])=>{
   const $group=$('<div class="col-md-6 form-group">'),id='si-field-'+name;
   let $input;
   if(editing==='ai'&&name==='provider'){
    $input=$('<select class="form-control">').append($('<option value="">').text('Select AI provider'));
    Object.entries(aiProfiles).forEach(([k,label])=>$input.append($('<option>').val(k).text(label)));
   }else if(['ai','sms'].includes(editing)&&name==='enabled')$input=$('<select class="form-control">').append($('<option value="0">').text('Disabled'),$('<option value="1">').text('Enabled'));
   else if(editing==='smtp'&&name==='host'){
    $input=$('<select class="form-control">').append($('<option value="">').text('Select email provider'));
    Object.entries(profiles).forEach(([h,p])=>$input.append($('<option>').val(h).text(p.name+' — '+h)));
   }else if(editing==='smtp'&&name==='port')$input=$('<select class="form-control">');
   else $input=$('<input class="form-control">').attr('type',meta.secret?'password':'text');
   $input.attr({id,name,autocomplete:meta.secret?'new-password':'off'});
   if(meta.secret)$input.attr('placeholder',state.present[name]?'Configured — leave blank to retain':'Enter credential').prop('required',!state.present[name]);
   else $input.val(state.values[name]??(name==='enabled'?'0':'')).prop('required',true);
   $group.append($('<label>').attr('for',id).text(name.replace(/_/g,' ').replace(/^./,c=>c.toUpperCase())),$input);$row.append($group);
  });
  if(editing==='ai'){
   const $provider=$form.find('[name=provider]'),$model=$form.find('[name=model]'),$key=$form.find('[name=api_key]');
   const $help=$('<div class="small text-muted">').appendTo($editor);
   function updateAi(initial){const provider=$provider.val(),label=aiProfiles[provider],changed=provider!==state.values.provider;
    if(!initial){$key.val('');$model.val('');}
    $model.closest('.form-group').toggle(!!label);$key.closest('.form-group').toggle(!!label);
    $form.find('label[for=si-field-api_key]').text((label||'Provider')+' API Key');$form.find('label[for=si-field-model]').text((label||'Provider')+' Model ID');
    $key.prop('required',changed||!state.present.api_key).attr('placeholder',!changed&&state.present.api_key?'Configured — leave blank to retain':'Enter provider API key');
    $model.attr('placeholder','Enter exact model ID from provider console');
    $help.text('CRM AI Monitoring and Management Analytics only: summarizes aggregate counts and classifies restricted management metrics. Independent from '+assistantDisplayName+'. Connection tests send synthetic aggregate counts only and may incur API charges.');
   }
   $provider.on('change',()=>updateAi(false));updateAi(true);
  }
  if(editing==='sms')$editor.append($('<p class="alert alert-info small">').text('Twilio account SID, auth token and approved sender number. Sending may incur charges. No SMS is sent by configuration validation. Enable only after confirming account and destination-country support.'));
  if(editing==='smtp'){
   const $host=$form.find('[name=host]'),$port=$form.find('[name=port]'),$user=$form.find('[name=username]'),$pass=$form.find('[name=password]');
   const $help=$('<div class="alert alert-info small mb-0">').appendTo($editor);
   function update(initial){
    const p=profiles[$host.val()],changed=$host.val()!==(state.values.host||'');
    const oldPort=initial?Number(state.values.port):Number($port.val());
    $port.empty();
    (p?.ports||[]).forEach(n=>$port.append($('<option>').val(n).text(n===465?'465 — SSL/TLS':'587 — STARTTLS')));
    if(p?.ports.includes(oldPort))$port.val(oldPort);
    $form.find('label[for=si-field-host]').text('Email provider');
    $form.find('label[for=si-field-username]').text(p?.username||'SMTP username');
    $form.find('label[for=si-field-password]').text(p?.password||'SMTP password');
    if(!initial){$user.val('');$pass.val('');}
    $user.prop('readonly',!!p?.fixed_username).prop('required',changed||!state.present.username);
    if(p?.fixed_username)$user.val(p.fixed_username);
    $pass.prop('required',changed||!state.present.password);
    [$user,$pass].forEach($i=>$i.attr('placeholder',!changed&&state.present[$i.attr('name')]?'Configured — leave blank to retain':'Enter provider credential'));
    $help.text(p?.help||'Choose an email provider first.');
   }
   $host.on('change',()=>update(false));update(true);
  }
  if(!writable){$form.find(':input').not('[data-dismiss]').prop('disabled',true);}
  else $save.prop('disabled',false);
  if(editing==='ai')section(aiSection||'robin');
  $modal.modal({backdrop:'static',keyboard:false,show:true});
 }
 $form.on('submit',function(e){
  e.preventDefault();if(!writable||busy||assistantBusy||loading||refreshRequired||!editing||!$.blueUiFeedback||!$.blueUiFeedback.validate($form))return;
  const key=editing,values={};$form.serializeArray().forEach(a=>values[a.name]=a.value);
  busy=true;$save.prop('disabled',true);
  $.blueUiFeedback.confirm({title:'Save '+titles[key]+' configuration?',confirmText:'Save'}).then(ok=>{
   if(!ok)return;
   return $.ajax({url:endpoint(saveUrl,key),method:'POST',data:{_token:@json(csrf_token()),revision:states[key].revision,values},headers:{Accept:'application/json'}})
    .then(()=>{$form.find('input[type=password]').val('');editing=null;$modal.modal('hide');$.blueUiFeedback.notify('success','Configuration saved.');},x=>failure($form,x,'Configuration could not be saved.'));
  }).finally(()=>{busy=false;$save.prop('disabled',false);if(!editing)load();});
 });
 $modal.on('hide.bs.modal',function(e){if((busy&&editing)||assistantBusy)e.preventDefault();});
 $modal.on('hidden.bs.modal',()=>{$editor.empty();$robinForm.prop('hidden',true);$robinForm.find('[name=api_key]').val('');assistantLoaded=false;editing=null;});
 function failure(form,x,message){
  if(x.status===429){
   const seconds=Number(x.getResponseHeader('Retry-After'));
   $.blueUiFeedback.notify('error','Request limit reached. '+(seconds>0?'Try again in '+Math.ceil(seconds)+' seconds.':'Try again shortly.')+' No page refresh is needed.');
   return;
  }
  $.blueUiFeedback.failure(form,x,message);
 }
 function test(key){
  if(!writable||busy||assistantBusy||loading||refreshRequired||!$.blueUiFeedback)return;
  busy=true;
  $.blueUiFeedback.confirm({title:'Test saved '+(key==='ai'?'CRM Monitoring':titles[key])+' configuration?',confirmText:'Test'}).then(ok=>{
   if(!ok)return;
   return $.ajax({url:endpoint(testUrl,key),method:'POST',data:{_token:@json(csrf_token()),revision:states[key].revision},headers:{Accept:'application/json'}})
    .then(r=>$.blueUiFeedback.notify('success',r.message),x=>failure($form,x,'Connection test failed.'));
  }).finally(()=>{busy=false;load();});
 }
 $add.on('click',()=>open(null));
 $('a[href="#service-integrations"]').on('shown.bs.tab',load);
 if($('#service-integrations').hasClass('active'))load();
});
</script>
