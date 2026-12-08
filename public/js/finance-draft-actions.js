(function($){
'use strict';
if(!$)return;
function mount(options){
 var $root=$('.bm-modern-draft'),$form=$('#editForm'),$delete=$('#draftDeleteForm'),$changes=$('#viewChangesModal');
 if(!$root.length||$root.data('blue-draft-actions-mounted'))return;
 $root.data('blue-draft-actions-mounted',true);
 function alertMissing(){
  if(window.Swal&&typeof window.Swal.fire==='function')window.Swal.fire({icon:'error',title:'Action unavailable',text:'Shared confirmation and validation components did not load. Refresh before trying again.'});
 }
 function canAct(){if(!$.blueUiFeedback||!$.blueValidationFeedback){alertMissing();return false;}return true;}
 function fail($source,xhr,message){if($.blueUiFeedback)$.blueUiFeedback.failure($source,xhr,message);else alertMissing();}
 function validateDraft($source){
  if(!canAct())return false;
  $.blueValidationFeedback.clear($source);
  if(!$.blueUiFeedback.validate($source))return false;
  var errors={},value=function(name){return $.trim(String($source.find('[name="'+name+'"]').val()||''));};
  [['date','Select a date.'],['acct_type','Select an account type.'],['accounts_id','Select a head account.'],['subaccounts_id','Select a subhead account.'],['amount','Enter an amount greater than zero.'],['detail','Enter voucher details.']].forEach(function(item){if(!value(item[0]))errors[item[0]]=item[1];});
  var amount=Number(value('amount').replace(/,/g,''));if(value('amount')&&(!Number.isFinite(amount)||amount<=0))errors.amount='Enter an amount greater than zero.';
  var paymentType=value('payment_type');if(paymentType!=='1'){
   [['t_number','Enter the transaction or cheque number.'],['bank_id','Select a bank.'],['passing_date','Select the passing date.']].forEach(function(item){if(!value(item[0]))errors[item[0]]=item[1];});
  }
  if(Object.keys(errors).length){$.blueValidationFeedback.showErrors($source,errors);$.blueUiFeedback.notify('error','Please correct the highlighted fields before continuing.','Validation failed');return false;}
  return true;
 }
 function refreshRegister(){ $(document).trigger('finance:draft-saved'); }
 // The register owns these handlers; no global removal of other modules' events.
 $(document).on('click.blueDraftActions','.btn-view-changes',function(event){
  event.preventDefault();if($changes.data('blue-decision-busy'))return;var $button=$(this),newValues=$button.data('new')||{},oldValues=$button.data('old')||{},submittedBy=$button.data('submitted_by')||'Unknown User',recordId=$button.data('record_id')||$button.data('id'),$body=$('#changesTableBody'),$footer=$changes.find('.modal-footer');
  if(typeof newValues==='string'){try{newValues=JSON.parse(newValues);}catch(_){newValues={};}}
  if(typeof oldValues==='string'){try{oldValues=JSON.parse(oldValues);}catch(_){oldValues={};}}
  $body.empty();$footer.find('.btn-approve,.btn-reject').remove();
  if(Object.keys(newValues).length===1&&String(newValues.is_active)==='0'){
   var $row=$('<tr>'),$cell=$('<td>',{colspan:3,class:'text-center text-danger fw-bold'});
   $cell.append($('<span>',{text:'User '}),$('<span>',{class:'text-primary',text:submittedBy}),$('<span>',{text:' has requested to delete this voucher.'}));
   if(newValues.delete_reason)$cell.append($('<br>'),$('<strong>',{text:'Reason: '}),$('<span>',{text:String(newValues.delete_reason)}));
   $body.append($row.append($cell));
  }else{
   $.each(newValues,function(key,newValue){var $row=$('<tr>');$row.append($('<td>').append($('<strong>',{text:key})),$('<td>',{text:oldValues[key]===null||oldValues[key]===undefined?'N/A':String(oldValues[key])}),$('<td>',{class:'text-primary fw-semibold',text:newValue===null||newValue===undefined?'N/A':String(newValue)}));$body.append($row);});
  }
  if(options.canApprove)$footer.prepend($('<button>',{type:'button','class':'btn btn-outline-success btn-approve',text:'Approve','data-id':recordId,'data-table':'draft_ledgers'}));
  if(options.canReject)$footer.prepend($('<button>',{type:'button','class':'btn btn-outline-danger btn-reject',text:'Reject','data-id':recordId,'data-table':'draft_ledgers'}));
  $changes.find('.modal-title').text('Pending changes submitted by '+submittedBy);$changes.modal('show');
 });
 function decide($button,action){
  var approve=action==='approve';
  if(!canAct()||$changes.data('blue-decision-busy')||(approve?!options.canApprove:!options.canReject))return;
  var id=$button.data('id'),table=$button.data('table'),$buttons=$changes.find('.btn-approve,.btn-reject');
  $changes.data('blue-decision-busy',true);$buttons.prop('disabled',true);
  function finish(){$changes.removeData('blue-decision-busy');$buttons.prop('disabled',false);}
  $.blueUiFeedback.confirm({title:approve?'Approve draft change?':'Reject draft change?',text:approve?'Apply the permitted draft change?':'Reject this draft change?',confirmText:approve?'Yes, Approve':'Yes, Reject'}).then(function(confirmed){
   if(!confirmed){finish();return;}
   $.ajax({url:(approve?options.approveUrl:options.rejectUrl).replace('ID_PLACEHOLDER',encodeURIComponent(id)),type:'POST',data:{_token:options.csrf,table:table},dataType:'json',headers:{Accept:'application/json'}})
    .done(function(response){if(!response||response.status!=='success'){fail($(),{responseJSON:response},'Unable to process the draft change.');return;}$changes.modal('hide');$.blueUiFeedback.notify('success',response.message|| (approve?'Draft change approved.':'Draft change rejected.'));refreshRegister();})
    .fail(function(xhr){fail($(),xhr,'Unable to process the draft change.');})
    .always(finish);
  },finish);
 }
 $(document).on('click.blueDraftActions','.btn-approve',function(event){event.preventDefault();decide($(this),'approve');})
  .on('click.blueDraftActions','.btn-reject',function(event){event.preventDefault();decide($(this),'reject');});

 // Draft updates and posting from the editor share one confirmation, lock and AJAX lifecycle.
 $form.on('submit.blueDraftActions',function(event){
  event.preventDefault();var $source=$(this);if($source.data('fvc-busy')||!validateDraft($source))return;
  $source.data('fvc-busy',true);
  var $submitButtons=$source.find('button[type="submit"]');$submitButtons.prop('disabled',true);
  function finishSubmit(){$source.data('fvc-busy',false);$submitButtons.prop('disabled',false);}
  // The clicked submit button determines the endpoint for this attempt only.
  // Cancelling Save as Voucher cannot turn a later Update into a posting.
  var posting=$(event.originalEvent&&event.originalEvent.submitter).is('[data-draft-post]');
  var actionUrl=posting?$source.attr('data-voucher-post-url'):$source.attr('action');
  if(!actionUrl){finishSubmit();alertMissing();return;}
  $.blueUiFeedback.confirm({title:posting?'Save voucher?':'Update draft voucher?',text:posting?'Submit this voucher using the existing posting workflow?':'Save these draft changes?',confirmText:posting?'Yes, Save Voucher':'Yes, Update'}).then(function(confirmed){
   var $buttons=$source.find('button[type="submit"]'),$modalBody=$('#modal-edit .modal-body');
   if(!confirmed){finishSubmit();return;}
   $buttons.prop('disabled',true);
   if($.financeVoucherFeedback)$.financeVoucherFeedback.skeleton($modalBody,true);
   $.ajax({url:actionUrl,type:'POST',data:new FormData($source[0]),processData:false,contentType:false,dataType:'json',headers:{Accept:'application/json'}})
    .done(function(response){if(!response||response.status!=='success'){fail($source,{responseJSON:response},'Unable to save the voucher.');return;}$.blueUiFeedback.notify('success',response.message||(posting?'Voucher saved.':'Draft updated.'));$('#modal-edit').modal('hide');refreshRegister();})
    .fail(function(xhr){fail($source,xhr,'Unable to save the voucher.');})
    .always(function(){finishSubmit();if($.financeVoucherFeedback)$.financeVoucherFeedback.skeleton($modalBody,false);});
  },finishSubmit);
 });

 // Delete is a soft archive in the existing controller; confirmation precedes its AJAX request.
 $delete.off('submit.blueDraftActions').on('submit.blueDraftActions',function(event){
  event.preventDefault();var $source=$(this);if($source.data('busy'))return;if(!canAct())return;
  $source.data('busy',true);
  var id=$source.find('[name="id"]').val();if(!id||Number(id)<1){$source.data('busy',false);$.blueUiFeedback.notify('error','Select a draft voucher before deleting.');return;}
  $.blueUiFeedback.confirm({title:'Delete draft voucher?',text:'The draft will be archived; posted financial records are not hard-deleted.',confirmText:'Yes, Delete'}).then(function(confirmed){
   var $buttons=$source.find('button[type="submit"]');
   if(!confirmed){$source.data('busy',false);return;}
   $buttons.prop('disabled',true);
   $.ajax({url:$source.attr('action'),type:'POST',data:$source.serialize(),dataType:'json',headers:{Accept:'application/json'}})
    .done(function(response){if(!response||response.status!=='success'){fail($source,{responseJSON:response},'Unable to archive the draft.');return;}$('#modal-delete').modal('hide');$.blueUiFeedback.notify('success',response.message||'Draft voucher archived.');refreshRegister();})
    .fail(function(xhr){fail($source,xhr,'Unable to archive the draft.');})
    .always(function(){$source.data('busy',false);$buttons.prop('disabled',false);});
  });
 });
}
$.blueFinanceDraftActions={mount:mount};
})(jQuery);
