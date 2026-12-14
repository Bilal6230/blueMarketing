<script>
$(function(){
 const $modal=$('#crm-observations'),$form=$('#crm-observation-form'),$list=$('#crm-observation-list');
 const endpoint=@json(route('crm.observations.index'));let initialized=false,page=1;
 const ready=()=>$.blueUiFeedback&&$.blueValidationFeedback&&$.blueUiFeedback.available();
 function options(name,items){
  const $s=$form.find('[name="'+name+'"]');if(!$s.length)return;
  if($s[0].tomselect)$s[0].tomselect.destroy();
  $s.empty();if(!$s.prop('multiple'))$s.append(new Option('Select employee',''));
  items.forEach(a=>$s.append(new Option(a.label,a.value)));
 }
 function refresh(p=1){
  page=p;return $.getJSON(endpoint,{page:p}).done(r=>{
   if(!initialized&&r.may_manage){
    const people=r.employees.map(a=>({value:a.id,label:a.name}));
    options('employee_id',people);options('employees[]',people);
    options('departments[]',r.departments.map(a=>({value:a,label:a})));
    options('businesses[]',Object.entries(r.businesses).map(([value,a])=>({value,label:a.label})));
    if($.financeVoucherFeedback&&window.TomSelect)$.financeVoucherFeedback.enhanceSelects($form.find('select'));
    initialized=true;
   }
   $list.empty();
   const $table=$('<table class="table table-sm table-bordered">').append('<thead><tr><th>Observer</th><th>Scope</th><th>Status</th><th>Audit</th><th>Action</th></tr></thead>'),$body=$('<tbody>');
   r.rows.data.forEach(a=>{const $tr=$('<tr>');[a.employee_id,[a.employees.join(', '),a.departments.join(', '),a.businesses.join(', ')].filter(Boolean).join(' / '),a.status,a.reason+' — granted by #'+a.granted_by+(a.revoked_by?' / revoked by #'+a.revoked_by+': '+a.revoke_reason:'')].forEach(v=>$tr.append($('<td>').text(v)));
    const $action=$('<td>');if(a.may_revoke)$action.append($('<button type="button" class="btn btn-sm btn-outline-danger crm-observation-revoke">Revoke</button>').data('id',a.id));$tr.append($action);$body.append($tr);});
   $list.append($('<div class="table-responsive">').append($table.append($body)));
   if(!r.rows.data.length)$list.append($('<p>').text('No observation grants.'));
   if(p>1)$list.append($('<button type="button" class="btn btn-default btn-sm mr-2">Previous</button>').on('click',()=>refresh(p-1)));
   if(p<r.rows.last_page)$list.append($('<button type="button" class="btn btn-default btn-sm">Next</button>').on('click',()=>refresh(p+1)));
  }).fail(()=>$list.text('Observation access could not be loaded.'));
 }
 $modal.on('shown.bs.modal',()=>{initialized=false;refresh();});
 $form.on('submit.crmObservation',function(e){
  e.preventDefault();e.stopImmediatePropagation();if($form.data('busy'))return;
  if(!ready()||!window.crypto?.randomUUID){$list.text('Required action feedback unavailable.');return;}
  const errors={},reason=$.trim($form.find('[name=reason]').val()||'');
  if(!$form.find('[name=employee_id]').val())errors.employee_id=['Select an observer.'];
  if(!['employees','departments','businesses'].some(n=>($form.find('[name="'+n+'[]"]').val()||[]).length))errors['employees[]']=['Select at least one scope.'];
  if(reason.length<3||reason.length>1000)errors.reason=['Enter a reason of 3–1000 characters.'];
  $.blueValidationFeedback.clear($form);
  if(Object.keys(errors).length){$.blueValidationFeedback.showErrors($form,errors);$.blueUiFeedback.notify('error',Object.values(errors).flat().join(' '),'Validation failed');return;}
  const fingerprint=JSON.stringify($form.serializeArray().filter(a=>a.name!=='request_key'));
  if($form.data('fingerprint')!==fingerprint){$form.find('[name=request_key]').val(crypto.randomUUID());$form.data('fingerprint',fingerprint);}
  const $b=$form.find(':submit').prop('disabled',true);$form.data('busy',true);
  $.blueUiFeedback.confirm({title:'Grant observation access?',confirmText:'Grant'}).then(ok=>{
   if(!ok)return;return $.ajax({url:$form.attr('action'),method:'POST',data:$form.serialize(),headers:{Accept:'application/json'}}).then(r=>{
    $form.removeData('fingerprint');$form.find('[name=request_key]').val('');refresh();$.blueUiFeedback.notify('success',r.message);
   },x=>$.blueUiFeedback.failure($form,x,'Observation grant failed.'));
  }).finally(()=>{$b.prop('disabled',false);$form.data('busy',false);});
 });
 $list.on('click','.crm-observation-revoke',function(){
  if(!ready()||typeof $.blueUiFeedback.prompt!=='function'){$list.text('Required action feedback unavailable. Refresh the page.');return;}
  if($modal.data('revoking'))return;
  const $b=$(this).prop('disabled',true);
  $modal.data('revoking',true);
  $.blueUiFeedback.prompt({
   target:$modal[0],focusCancel:false,title:'Revoke observation access?',input:'textarea',
   inputLabel:'Reason *',inputAttributes:{maxlength:1000},confirmText:'Revoke',
   inputValidator:v=>{const reason=$.trim(v||'');return reason.length<3||reason.length>1000?'Enter a reason of 3–1000 characters.':undefined;},
   submit:v=>$.ajax({url:endpoint+'/'+$b.data('id'),method:'DELETE',
    data:{_token:@json(csrf_token()),reason:$.trim(v)},headers:{Accept:'application/json'}})
  }).then(r=>{
   if(r===null)return;
   if(r.success!==true){$.blueUiFeedback.notify('error',r.message||'Revoke failed.');return;}
   refresh(page);$.blueUiFeedback.notify('success',r.message);
  }).finally(()=>{$b.prop('disabled',false);$modal.data('revoking',false);});
 });
 if($.blueModuleSync)$.blueModuleSync.register('crm-observations',()=> $modal.hasClass('show')?refresh(page):$.Deferred().resolve().promise(),()=>!$form.data('busy')&&!$modal.data('revoking')&&!$('.swal2-container:visible').length);
});
</script>