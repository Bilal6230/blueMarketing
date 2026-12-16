@if(!empty($agencyProject['project']))
<script>
$(function(){
 let busy=false;
 $(document).on('submit.crmDelivery','#crm-delivery-form',function(e){
  e.preventDefault();e.stopImmediatePropagation();
  const $form=$(this),$button=$form.find(':submit');
  if(busy)return;
  if(!$.blueUiFeedback||!$.blueValidationFeedback||!$.blueUiFeedback.available()){
   if(!$form.find('.delivery-feedback-error').length)$form.find('.modal-body').prepend($('<div class="alert alert-danger delivery-feedback-error" role="alert">').text('Action feedback unavailable. Reload before saving.'));
   return;
  }
  if(!$.blueUiFeedback.validate($form))return;
  busy=true;$button.prop('disabled',true);
  const release=()=>{busy=false;$button.prop('disabled',false);};
  $.blueUiFeedback.confirm({title:'Move delivery stage?',confirmText:'Yes, Save'}).then(function(ok){
   if(!ok){release();return;}
   $.blueUiFeedback.processing();
   $.ajax({url:$form.attr('action'),method:'POST',data:$form.serialize(),dataType:'json',headers:{Accept:'application/json'}}).done(function(resp){
    if(resp.success!==true){$.blueUiFeedback.notify('error','Stage update not confirmed.');release();return;}
    $('#crm-delivery-modal').one('hidden.bs.modal',function(){
     $.ajax({url:window.location.pathname+window.location.search,cache:false,dataType:'html'}).done(function(html){
      const $next=$('<div>').append($.parseHTML(html,document,false)), $content=$next.find('#crm-agency-content'),$modal=$next.find('#crm-delivery-modal'),$timeline=$next.find('#timeline');
      if(!$content.length||!$modal.length){$('#crm-delivery-open').prop('disabled',true);$.blueUiFeedback.notify('warning','Saved. Refresh the page before another change.');return;}
      $('#crm-agency-content').replaceWith($content);$('#crm-delivery-modal').replaceWith($modal);
      if($timeline.length)$('#timeline').html($timeline.html());
      $.blueUiFeedback.notify('success',resp.message);
     }).fail(function(){$('#crm-delivery-open').prop('disabled',true);$.blueUiFeedback.notify('warning','Saved. Refresh the page before another change.');}).always(release);
    }).modal('hide');
   }).fail(function(xhr){$.blueUiFeedback.failure($form,xhr,'Delivery stage could not be updated.');release();});
  },release);
 });
});
</script>
@endif
