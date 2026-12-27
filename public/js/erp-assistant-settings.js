(function($){
'use strict';
$(function(){
 const $form=$('#erp-assistant-config');if(!$form.length)return;
 const $save=$form.find('[type=submit]'),$status=$form.find('[data-ai-settings-status]'),$provider=$form.find('[name=provider]'),$mode=$form.find('[name=mode]'),$key=$form.find('[name=api_key]');
 let current=null,busy=false,loading=false;
 const $model=$form.find('[name=model]'),$speech=$form.find('[name=speech]'),$enabled=$form.find('[name=enabled]');
 const speechOptions=$speech.find('option').map(function(){return {value:this.value,text:this.textContent};}).get();
 function currentProviderLabel(){return $provider.find('option:selected').text()||'Provider';}
 function displayName(value){
  const name=value||'Robin';
  $form.find('[data-assistant-display-name]').text(name);

 }
 function update(){
  const provider=$provider.val(),liveMode=$mode.val()==='live',live=liveMode&&$enabled.val()==='1',retained=current&&current.provider===provider&&current.has_key;
  const label=currentProviderLabel();
  $form.find('label[for=ai-key]').text(label+' API key'+(live&&!retained?' *':''));
  $form.find('label[for=ai-model]').text(label+' Model ID *');
  $model.attr('placeholder','Enter exact model ID from '+label+' console');
  $key.prop('required',live&&!retained).attr('placeholder',retained?'Configured — leave blank to retain':'Enter '+label+' API key');
  // Rebuild the choices, rather than presenting incompatible speech providers.
  const selected=$speech.val()||current?.speech||'browser';
  const available=speechOptions.filter(o=>o.value==='browser'||o.value===provider);
  $speech.empty();available.forEach(o=>$speech.append($('<option>').val(o.value).text(o.text)));
  $speech.val(available.some(o=>o.value===selected)?selected:'browser');
  // Mock mode sends no credentials/requests. Keep saved provider configuration
  // intact so the operator can return to Live without re-entering credentials.
  const showProvider=liveMode||!current;
  $provider.closest('.form-group').toggle(showProvider);
  $model.closest('.form-group').toggle(showProvider);
  $key.closest('.form-group').toggle(showProvider);
  $speech.closest('.form-group').toggle(showProvider);
  $form.find('[name=daily_limit]').closest('.form-group').toggle(showProvider);
 }
 function load(){
  if(busy||loading)return;
  loading=true;$save.prop('disabled',true);$status.text('Loading…');
  $.getJSON($form.attr('action')).done(function(v){
   current=v;displayName(v.name);['revision','name','mode','provider','model','speech','daily_limit'].forEach(k=>$form.find('[name='+k+']').val(v[k]));
   $mode.val(v.mode==='mock'&&v.mock_allowed?'mock':'live');$form.find('[name=enabled]').val((v.enabled??v.mode!=='disabled')?'1':'0');
   $form.find('[name=mode] option[value=mock]').prop('disabled',!v.mock_allowed);$key.val('');update();
   $status.text('');$save.prop('disabled',false);
   if(!$save.length)$form.find(':input').not('[data-dismiss]').prop('disabled',true);
  }).fail(function(){$status.text('Settings unavailable. Reopen AI Integration to retry.');}).always(()=>{loading=false;});
 }
 $provider.on('change',function(){
  $key.val('');const same=current&&$provider.val()===current.provider;
  $model.val(same?current.model:'');if(same)$speech.val(current.speech);update();
 });
 $mode.on('change',function(){
  if($mode.val()==='mock'&&current){
   $provider.val(current.provider);$model.val(current.model);$speech.val(current.speech);$key.val('');
   $form.find('[name=daily_limit]').val(current.daily_limit);
  }
  update();
 });
 $form.find('[name=enabled]').on('change',update);
 $form.on('submit',function(e){
  e.preventDefault();if(!$save.length||busy||loading||!current||!$.blueUiFeedback||!$.blueUiFeedback.validate($form))return;
  busy=true;$(document).trigger('erp:assistant:settings-busy',[true]);$save.prop('disabled',true);
  $.blueUiFeedback.confirm({title:'Save AI assistant settings?',...($mode.val()==='live'&&$enabled.val()==='1'?{text:'Live mode sends commands, speech or selected document text to the configured provider. Use test data with free keys; provider charges may apply.'}:{}),confirmText:'Save'}).then(function(ok){
   if(!ok)return;
   return $.ajax({url:$form.attr('action'),method:'POST',data:$form.serialize(),dataType:'json',headers:{Accept:'application/json'}})
    .then(function(){ const name=$form.find('[name=name]').val()||'Robin';displayName(name);$key.val('');$.blueUiFeedback.notify('success','AI settings saved. Refresh this page to show '+name+' if your role permits it.');$(document).trigger('erp:assistant:reload');$(document).trigger('erp:assistant:settings-saved');current=null; },
      function(xhr){$.blueUiFeedback.failure($form,xhr,'Unable to save assistant settings.');});
  }).finally(function(){busy=false;$(document).trigger('erp:assistant:settings-busy',[false]);$save.prop('disabled',false);if(!current)load();});
 });
 $(document).on('erp:assistant:settings-open',load);
 if(!$form.prop('hidden')&&$form.closest('.modal.show').length)load();
});
})(jQuery);
