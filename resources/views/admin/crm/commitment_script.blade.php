@if(($commitments ?? null)!==null)
<script>
$(function(){
 const $pane=$('#crm-commitments'),$create=$('#crm-commitment-create-form'),$close=$('#crm-commitment-close-form');
 let busy=false, refreshRequired=false;
 function enhance(){if($.blueActionMenu)$.blueActionMenu.enhance($pane.find('.blue-actions-cell'));}
 enhance();
 function refresh(){
  const $list=$('#crm-commitment-list'),$body=$list.find('tbody');
  const stop=$.blueTableSkeleton?$.blueTableSkeleton.begin($body,{rows:Math.max(1,Math.min(10,$body.children().length)),columns:9,directory:true}):()=>{};
  return $.ajax({url:window.location.pathname+window.location.search,method:'GET',dataType:'html',cache:false}).then(function(html){
   const $next=$('<div>').append($.parseHTML(html,document,false)),$rows=$next.find('#crm-commitment-list tbody'),$timeline=$next.find('#timeline');
   if(!$rows.length)throw new Error('Commitment list unavailable');
   stop();$body.html($rows.html());enhance();
   if($timeline.length)$('#timeline').html($timeline.html());
   const key=$next.find('#crm-commitment-create-form [name=request_key]').val();
   if(key)$create.find('[name=request_key]').val(key);
  }).always(stop);
 }
 $pane.on('click','.crm-commitment-close',function(){
  $close[0].reset();$close.attr('action',$(this).attr('data-url'));$('#crm-commitment-close-modal').modal('show');
 });
 $create.add($close).on('submit.crmCommitment',function(e){
  e.preventDefault();e.stopImmediatePropagation();
  if(busy||refreshRequired)return;
  const $form=$(this),$button=$form.find(':submit'),creating=$form.is($create);
  if(!$.blueUiFeedback||!$.blueValidationFeedback||!$.blueUiFeedback.available()){
   if(!$form.find('.crm-feedback-unavailable').length)$form.find('.modal-body').prepend($('<div class="alert alert-danger crm-feedback-unavailable" role="alert">').text('Action feedback unavailable. Reload the page before saving.'));
   return;
  }
  if(!$.blueUiFeedback.validate($form))return;
  busy=true;$button.prop('disabled',true);
  function release(){busy=false;$button.prop('disabled',refreshRequired);}
  $.blueUiFeedback.confirm({title:creating?'Save commitment?':'Close commitment?',confirmText:creating?'Yes, Save':'Yes, Close'}).then(function(ok){
   if(!ok){release();return;}
   $.blueUiFeedback.processing();
   $.ajax({url:$form.attr('action'),method:'POST',data:$form.serialize(),dataType:'json',headers:{Accept:'application/json'}})
    .done(function(resp){
     if(resp.success!==true){$.blueUiFeedback.notify('error','Commitment action was not confirmed.');release();return;}
     $form.closest('.modal').modal('hide');$form[0].reset();
     refresh().then(function(){$.blueUiFeedback.notify('success',resp.message);},function(){
      refreshRequired=true;$pane.find('button').prop('disabled',true);
      $.blueUiFeedback.notify('warning','Saved successfully, but the list could not refresh. Reopen the page before creating another commitment.');
     }).always(release);
    }).fail(function(xhr){$.blueUiFeedback.failure($form,xhr,'Commitment could not be saved.');release();});
  },release);
 });
});
</script>
@endif
