(function($){
'use strict';
$(function(){
 const $root=$('#crm-automation-page');if(!$root.length)return;
 const url=$root.attr('data-url'),$modal=$('#crm-automation-editor'),$form=$modal.find('form'),dirs={};
 const options=$form.find('[name=condition_value] option').clone();let rules=[],busy=false,loading=false;
 $('body').addClass('bm-account-directory-page');
 function pretty(v){return String(v??'—').replace(/_/g,' ').replace(/^./,c=>c.toUpperCase());}
 function label(name,value){return $form.find('[name='+name+'] option').filter(function(){return this.value===String(value);}).first().text()||pretty(value);}
 $root.find('[data-automation-directory]').each(function(){
  const $card=$(this),kind=$card.attr('data-automation-directory');
  dirs[kind]=$.blueMultiDirectory.mount($card,kind==='rules'?'CRM Automation Rules':'CRM Automation History',{markState:true,onRender:()=>{if($.blueActionMenu)$.blueActionMenu.enhance($card.find('.blue-actions-cell'));}});
 });
 function render(kind,rows){
  const $source=$('<table><tbody></tbody></table>'),$card=$root.find('[data-automation-directory='+kind+']'),$wrap=$card.find('.bm-account-table-wrap'),top=$wrap.scrollTop(),left=$wrap.scrollLeft();
  rows.forEach(r=>{
   const $tr=$('<tr>'),values=kind==='rules'?[r.name,label('trigger',r.trigger),label('condition',r.condition)+(r.condition_value?' — '+r.condition_value:''),label('recipient',r.recipient),'Internal notification',r.enabled?'Enabled':'Disabled']:[r.rule,label('trigger',r.trigger),pretty(r.result),r.at?new Date(r.at).toLocaleString('en-GB',{timeZone:'Asia/Karachi'}):'—',r.message];
   values.forEach(v=>$tr.append($('<td>').text(v??'—')));
   if(kind==='rules')$tr.append($('<td class="blue-actions-cell">').append($('<button type="button" class="btn btn-outline-primary btn-sm" data-blue-action-label="Edit" data-blue-action-type="edit">').attr('data-edit-rule',r.reference).text('Edit')));
   $source.find('tbody').append($tr);
  });
  dirs[kind].replace($source);$wrap.scrollTop(top).scrollLeft(left);
  $card.find('[data-directory-message]').text(kind==='history'?'Latest authorized execution records (up to 200).':'Rules are disabled by default.');
 }
 function load(silent){
  if(loading)return $.Deferred().reject().promise();loading=true;const stops=[];
  if(!silent)$root.find('[data-automation-directory]').each(function(){stops.push($.blueTableSkeleton.begin($(this).find('tbody'),{rows:10,columns:$(this).find('th').length,directory:true}));});
  return $.ajax({url,dataType:'json',headers:{Accept:'application/json'},cache:false}).done(r=>{stops.forEach(f=>f());rules=r.rules;render('rules',rules);render('history',r.history);}).fail(()=>{stops.forEach(f=>f());rules=[];render('rules',[]);render('history',[]);$root.find('[data-directory-message]').text('Records unavailable or access denied.');}).always(()=>{loading=false;});
 }
 function destroy(){ $form.find('select').each(function(){if(this.tomselect)this.tomselect.destroy();}); }
 function enhance(){if($.financeVoucherFeedback&&window.TomSelect)$.financeVoucherFeedback.enhanceSelects($form.find('select:visible'));}
 function condition(value){
  const $v=$form.find('[name=condition_value]'),key=$form.find('[name=condition]').val();
  if($v[0].tomselect)$v[0].tomselect.destroy();
  $v.empty().append(options.filter(function(){return !this.value||$(this).attr('data-condition')===key;}).clone()).val(value||'').prop('disabled',key==='any').prop('required',key!=='any');
  $('#automation-condition-value').toggle(key!=='any');if($modal.hasClass('show'))enhance();
 }
 function recipient(){const $r=$form.find('[name=recipient]'),ticket=String($form.find('[name=trigger]').val()).startsWith('ticket_');if(!ticket){if($r[0].tomselect)$r[0].tomselect.setValue('owner');else $r.val('owner');}}
 function newReference(){
  const alphabet='0123456789ABCDEFGHJKMNPQRSTVWXYZ';
  let t=Date.now(),prefix='';
  for(let i=0;i<10;i++){prefix=alphabet[t%32]+prefix;t=Math.floor(t/32);}
  const bytes=window.crypto.getRandomValues(new Uint8Array(16));
  return prefix+Array.from(bytes,b=>alphabet[b&31]).join('');
 }
 function open(row){
  if(busy||loading)return;destroy();$form[0].reset();$.blueValidationFeedback.clear($form);$('#automation-test-result').empty();
  $form.find('[name=reference]').val(row?.reference||newReference());$form.find('[name=version]').val(row?.version||0);
  if(row)['name','trigger','condition','recipient','template'].forEach(k=>$form.find('[name='+k+']').val(row[k]));
  $form.find('[name=enabled]').val(row?.enabled?'1':'0');condition(row?.condition_value);recipient();$('#automation-title').text(row?'Edit Rule':'New Rule');$modal.modal('show');
 }
 $modal.on('shown.bs.modal',enhance).on('hide.bs.modal',()=>{$form.find('select').each(function(){if(this.tomselect)this.tomselect.close();});});
 $form.on('change','[name=condition]',()=>condition('')).on('change','[name=trigger]',recipient);
 $('#automation-new').on('click',()=>open(null));$root.on('click','[data-edit-rule]',function(){const row=rules.find(r=>r.reference===$(this).attr('data-edit-rule'));if(row)open(row);});
 function valid(){return $.blueUiFeedback&&$.blueUiFeedback.available()&&$.blueUiFeedback.validate($form);}
 $('#automation-test').on('click',function(){
  if(busy||!valid())return;busy=true;const $b=$(this).prop('disabled',true);$('#automation-test-result').text('Testing rule…');
  $.ajax({url:$root.attr('data-test'),method:'POST',data:$form.serialize(),dataType:'json',headers:{Accept:'application/json'}}).done(r=>$('#automation-test-result').text(r.message+' Matches: '+r.matches)).fail(x=>{$('#automation-test-result').empty();$.blueUiFeedback.failure($form,x,'Test failed.');}).always(()=>{busy=false;$b.prop('disabled',false);});
 });
 $form.on('submit',function(e){e.preventDefault();e.stopImmediatePropagation();if(busy||!valid())return;
  busy=true;const $b=$form.find(':submit').prop('disabled',true),release=()=>{busy=false;$b.prop('disabled',false);};
  $.blueUiFeedback.confirm({title:'Save automation rule?',confirmText:'Yes, Save'}).then(ok=>{if(!ok){release();return;}$.blueUiFeedback.processing();
   $.ajax({url,method:'POST',data:$form.serialize(),dataType:'json',headers:{Accept:'application/json'}}).done(r=>{if(r.success!==true){$.blueUiFeedback.notify('error','Save not confirmed.');release();return;}$modal.modal('hide');load(false).then(()=>$.blueUiFeedback.notify('success',r.message),()=>$.blueUiFeedback.notify('warning','Saved; list refresh failed.')).always(release);}).fail(x=>{$.blueUiFeedback.failure($form,x,'Rule could not be saved.');release();});
  },release);
 });
 if($.blueModuleSync)$.blueModuleSync.register('crm-automation',()=>load(true),()=>!busy&&!loading&&!$modal.hasClass('show')&&!$('.swal2-container:visible').length);
 load(false);
});
})(jQuery);
