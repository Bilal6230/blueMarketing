<script>
$(function(){
 const $modal=$('#crm-access-request-modal'),$form=$('#crm-access-request-form');
 $(document).on('click','.bm-request-lead,.crm-request-access',function(){
  if(!$.blueUiFeedback||!window.Swal||!window.crypto?.randomUUID){return;}
  $form[0].reset();$form.find('[name=record_id]').val($(this).data('id'));$form.find('[name=request_key]').val(crypto.randomUUID());$modal.modal('show');
 });
 $form.on('submit',function(e){
  e.preventDefault();if($form.data('busy'))return;
  if(!$.blueUiFeedback||!$.blueValidationFeedback||!window.Swal)return;
  const $reason=$form.find('[name=reason]');
  if($.trim($reason.val()).length<3){$.blueValidationFeedback.showFields([{field:$reason[0],message:'Enter a reason of at least 3 characters.'}]);$.blueUiFeedback.notify('error','Enter a valid reason.');return;}
  $form.data('busy',true);const $button=$form.find(':submit').prop('disabled',true);
  const finish=()=>{$form.data('busy',false);$button.prop('disabled',false);};
  $.blueUiFeedback.confirm({title:'Submit access request?',confirmText:'Yes, Request'}).then(function(ok){
   if(!ok){finish();return;}$.blueUiFeedback.processing();
   $.ajax({url:$form.attr('action'),method:'POST',data:$form.serialize(),dataType:'json',headers:{Accept:'application/json'}})
    .done(function(resp){$modal.modal('hide');$.blueUiFeedback.notify('success',resp.message);$(document).trigger('bm:account-refresh',[true]);})
    .fail(xhr=>$.blueUiFeedback.failure($form,xhr,'Request could not be submitted.')).always(finish);
  },finish);
 });
});
</script>