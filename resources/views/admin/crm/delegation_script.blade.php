<script>
$(function(){
 const $modal=$('#crm-delegation-modal'),$list=$('#crm-delegation-list'),$form=$('#crm-delegation-form');
 const feedback=()=>!!($.blueUiFeedback&&$.blueValidationFeedback&&window.Swal);
 function refresh(page=1){
  return $.getJSON($list.data('url'),{page}).done(function(r){
   $list.empty();const $table=$('<table class="table table-sm table-bordered">').append('<thead><tr><th>Lead</th><th>Employee</th><th>Level</th><th>Ends</th><th>Status</th><th>Action</th></tr></thead>');
   const $body=$('<tbody>');
   r.data.forEach(a=>{const $tr=$('<tr>');[a.lead_id,a.employee_id,a.level,a.ends_at,a.status].forEach(v=>$tr.append($('<td>').text(v)));
    const $td=$('<td>');if(a.may_revoke)$td.append($('<button type="button" class="btn btn-sm btn-outline-danger crm-delegation-revoke">Revoke</button>').data('id',a.id));$tr.append($td);$body.append($tr);});
   $list.append($table.append($body));if(!r.data.length)$list.append($('<p>').text('No delegations.'));
   if(r.current_page>1)$list.append($('<button type="button" class="btn btn-sm btn-default mr-2">Previous</button>').on('click',()=>refresh(r.current_page-1)));
   if(r.current_page<r.last_page)$list.append($('<button type="button" class="btn btn-sm btn-default">Next</button>').on('click',()=>refresh(r.current_page+1)));
  }).fail(()=>{$list.text('Delegations could not be loaded.');});
 }
 $modal.on('shown.bs.modal',()=>{if($.financeVoucherFeedback&&window.TomSelect)$.financeVoucherFeedback.enhanceSelects($form.find('select'));refresh();});
 $form.on('change','[name=scope]',function(){$('#crm-delegation-selected').toggle(this.value==='selected').find('select').prop('disabled',this.value!=='selected');});
 $form.on('submit',function(e){
  e.preventDefault();if($form.data('busy'))return;
  if(!feedback()||!window.crypto?.randomUUID){$list.text('Required action feedback unavailable.');return;}
  const bad=$form.find('[name=employee_id],[name=ends_at],[name=starts_at],select[name="lead_ids[]"]:enabled').filter(function(){const v=$(this).val();return !v||!v.length;});
  if(bad.length){$.blueValidationFeedback.showFields(bad.toArray().map(field=>({field,message:'Required field.'})));$.blueUiFeedback.notify('error','Complete required fields.');return;}
  if(!$form.find('[name=request_key]').val())$form.find('[name=request_key]').val(crypto.randomUUID());
  const data=$form.serializeArray().map(a=>{if(['starts_at','ends_at'].includes(a.name))a.value=a.value.replace('T',' ')+':00';return a;});
  $form.data('busy',true);const $button=$form.find(':submit').prop('disabled',true);const finish=()=>{$form.data('busy',false);$button.prop('disabled',false);};
  $.blueUiFeedback.confirm({title:'Grant temporary access?',confirmText:'Yes, Grant'}).then(ok=>{
   if(!ok){finish();return;}$.blueUiFeedback.processing();
   $.ajax({url:$form.attr('action'),method:'POST',data,dataType:'json',headers:{Accept:'application/json'}}).done(r=>{$form.find('[name=request_key]').val('');refresh();$.blueUiFeedback.notify('success',r.message);}).fail(x=>$.blueUiFeedback.failure($form,x,'Delegation failed.')).always(finish);
  },finish);
 });
 $list.on('click','.crm-delegation-revoke',function(){
  if(!feedback()){$list.text('Required action feedback unavailable.');return;}const $b=$(this).prop('disabled',true);
  $.blueUiFeedback.confirm({title:'Revoke temporary access?',confirmText:'Yes, Revoke'}).then(ok=>{
   if(!ok){$b.prop('disabled',false);return;}$.ajax({url:$list.data('url')+'/'+$b.data('id'),method:'DELETE',data:{_token:'{{ csrf_token() }}'},headers:{Accept:'application/json'}}).done(r=>{refresh();$.blueUiFeedback.notify('success',r.message);}).fail(x=>$.blueUiFeedback.failure($(),x,'Revoke failed.')).always(()=>$b.prop('disabled',false));
  },()=>$b.prop('disabled',false));
 });
 if($.blueModuleSync)$.blueModuleSync.register('crm-delegation-modal',()=> $modal.hasClass('show')?refresh():$.Deferred().resolve().promise(),()=>!$form.data('busy')&&!$('.swal2-container:visible').length);
});
</script>