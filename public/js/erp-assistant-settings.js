(function($){
'use strict';
$(function(){
 const $form=$('#erp-assistant-config');if(!$form.length)return;
 const $save=$form.find('[type=submit]'),$status=$form.find('[data-ai-settings-status]'),$provider=$form.find('[name=provider]'),$mode=$form.find('[name=mode]'),$key=$form.find('[name=api_key]');
 let current=null,busy=false,loading=false;
 function displayName(value){
  const name=value||'Robin';
  $form.find('[data-assistant-display-name]').text(name);
  $form.find('[name=enabled] option[value="0"]').text('Inactive — disable '+name+' for everyone');
 }
 function update(){
  const provider=$provider.val(),live=$mode.val()==='live'&&$form.find('[name=enabled]').val()==='1',retained=current&&current.provider===provider&&current.has_key;
  $key.prop('required',live&&!retained).attr('placeholder',retained?'Configured — leave blank to retain':'Enter provider API key');
  $form.find('[name=speech] option').each(function(){const $o=$(this);$o.prop('disabled',$o.val()!=='browser'&&$o.val()!==provider);});
  if($form.find('[name=speech] option:selected').prop('disabled'))$form.find('[name=speech]').val('browser');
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
 $provider.on('change',function(){$key.val('');$form.find('[name=model]').val($provider.val()==='groq'?'openai/gpt-oss-20b':'gpt-6-luna');update();});
 $mode.on('change',update);$form.find('[name=enabled]').on('change',update);
 $form.on('submit',function(e){
  e.preventDefault();if(!$save.length||busy||loading||!current||!$.blueUiFeedback||!$.blueUiFeedback.validate($form))return;
  busy=true;$(document).trigger('erp:assistant:settings-busy',[true]);$save.prop('disabled',true);
  $.blueUiFeedback.confirm({title:'Save AI assistant settings?',text:'Live mode sends commands to the configured provider.',confirmText:'Save'}).then(function(ok){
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
