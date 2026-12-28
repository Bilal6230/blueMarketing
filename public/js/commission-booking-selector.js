(function($){
'use strict';
if(!$)return;
$(function(){
 var $select=$('#bookingAgreement'),$context=$('#cvBookingContext');
 if(!$select.length)return;
 // This editor lives in its own iframe; keep the child dialog in that document.
 // Detach from the voucher form/fieldset so no detail control submits the CV.
 var $modal=$('#cvAgreementDetailModal').appendTo(document.body);
 var $show=$('#cvShowAgreementDetail'),$summary=$('#cvAgreementSummary'),request=null,generation=0;
 var $available=$('#cvAvailableCommission'),availabilityRequest=null,availabilityGeneration=0;
 var $automatic=$('#cvAutomaticBookingCommission'),$general=$('#cvGeneralCommissionLines'),$amount=$('#cvBookingCommissionAmount');
 var revisionVersion=null;
 function showAutomatic(selected,$option){
   if(!$automatic.length)return;
   $automatic.toggleClass('d-none',!selected);
   $general.toggleClass('d-none',selected);
   $general.find(':input').each(function(){var $field=$(this);$field.prop('disabled',selected);if(this.tomselect){if(selected)this.tomselect.disable();else this.tomselect.enable();}});
   $amount.prop('disabled',!selected).removeAttr('max').removeData('verifiedAvailable').val('');
   $('#cvAgreedCommission').val($option.attr('data-agreed')||'—');
   $('#cvAutomaticDealer').val($option.attr('data-dealer')||'');
   $('#cvCreatedCommission,#cvRemainingCommission').val('—');
   $('#cvBookingCommissionMessage').text('');
   $('#cvInlineHistoryRows').empty();
   $('#cvRevisionFields').addClass('d-none');
   $('#cvRevisionReason').val('');
   $('#cvRevisionToggle').prop('disabled',true);
   revisionVersion=null;
 }
 function renderAutomatic(response){
   if(!$automatic.length)return;
   var fmt=function(v){return v===null||v===undefined?'—':Number(v).toLocaleString('en-PK',{minimumFractionDigits:2,maximumFractionDigits:2});};
   $('#cvAgreedCommission').val(fmt(response.agreed));
   $('#cvCreatedCommission').val(fmt(response.created));
   $('#cvRemainingCommission').val(fmt(response.remaining));
   if(!$amount.val())$amount.val(response.available===null?'':response.available);
   var canCreate=response.available!==null&&Number(response.available)>0;
   $amount.data('verifiedAvailable',canCreate?response.available:'0').attr('max',canCreate?response.available:'0');
   if(response.message)$('#cvBookingCommissionMessage').text(response.message);
   else if(!canCreate)$('#cvBookingCommissionMessage').text('No recovery-based commission capacity is available.');
   var $rows=$('#cvInlineHistoryRows').empty();
   (response.rows||[]).forEach(function(row){
      var $tr=$('<tr>');[row.number,row.date,fmt(row.credit),row.state].forEach(function(v){$tr.append($('<td>').text(v||'—'));});$rows.append($tr);
   });
   if(!$rows.children().length)$rows.append($('<tr>').append($('<td>',{colspan:4,text:'No linked vouchers.'})));
   $('#cvInlineHistoryCount').text('('+Number(response.total||0)+')');
   revisionVersion=response.revision_version;
   $('#cvRevisionToggle').prop('disabled',!revisionVersion);
   $('#cvProposedAgreement').val(response.agreed);
 }
 $('#cvRevisionToggle').on('click',function(){$('#cvRevisionFields').toggleClass('d-none');});
 $('#cvRequestRevision').on('click',function(){
   var $button=$(this),url=$select.find('option:selected').attr('data-revision-url');
   var proposed=$('#cvProposedAgreement').val(),reason=$.trim($('#cvRevisionReason').val());
   if(!revisionVersion||!url||!proposed||!reason){$.cvActionFeedback.invalid('Enter proposed agreement amount and a reason.');return;}
   var version=revisionVersion;
   $.cvActionFeedback.confirm('Submit changed agreement for independent approval?').then(function(ok){
     if(!ok||version!==revisionVersion)return;
     $button.prop('disabled',true);
     $.ajax({url:url,type:'POST',dataType:'json',headers:{Accept:'application/json'},
       data:{_token:$('#journalForm [name="_token"]').val(),expected_version:version,commission_type:'fixed',basis:'fixed',amount:proposed,reason:reason}})
       .done(function(response){
          $.cvActionFeedback.show('success',response.message||'Revision submitted for approval.');
          $('#cvRevisionFields').addClass('d-none');refreshAvailability();
       }).fail(function(xhr){$.cvActionFeedback.server(xhr,$('#journalForm'),'Revision could not be submitted.');})
       .always(function(){$button.prop('disabled',false);});
   });
 });

 function refreshAvailability(){
   var token=++availabilityGeneration;
   if(availabilityRequest){availabilityRequest.abort();availabilityRequest=null;}
   var url=$select.find('option:selected').attr('data-summary-url');
   if(!$select.val()||!url){$available.addClass('d-none').empty();return;}
   // Revoke the previous verified limit while a newer quote is pending.
   // Native submit must never reuse an older limit after a failed refresh.
   $amount.removeData('verifiedAvailable').removeAttr('max');
   revisionVersion=null;$('#cvRevisionToggle').prop('disabled',true);
   $available.removeClass('d-none text-success text-warning').addClass('text-muted').text('Available: …');
   availabilityRequest=$.ajax({url:url,data:{availability:1},dataType:'json',cache:false})
     .done(function(response){
       if(token!==availabilityGeneration)return;
       renderAutomatic(response);
       var value=response.available;
       if(value===null||value===undefined){
         $available.removeClass('text-muted').addClass('text-warning').text('Available: unverified');return;
       }
       $available.removeClass('text-muted').addClass('text-success').text('Available: Rs. '+Number(value).toLocaleString('en-PK',{minimumFractionDigits:2,maximumFractionDigits:2}));
     }).fail(function(xhr,status){
       if(token===availabilityGeneration&&status!=='abort'){$available.removeClass('text-muted').addClass('text-warning').text('Available: unavailable');$('#cvBookingCommissionMessage').text('Unable to verify available commission. Reopen this agreement to retry.');}
     });
 }
 function resetSummary(){
   ++generation;
   if(request){request.abort();request=null;}
   $summary.empty().addClass('d-none').attr('aria-busy','false');
 }
 function loadSummary(page){
   var token=++generation;
   if(request)request.abort();
   var url=$select.find('option:selected').attr('data-summary-url');
   if(!url||!$select.val()){$summary.empty().addClass('d-none').attr('aria-busy','false');return;}
   $summary.removeClass('d-none').attr('aria-busy','true').empty().append($('<div>',{'class':'text-muted py-2',text:'Loading agreement and commission history...'}));
   request=$.ajax({url:url,data:{page:page||1},dataType:'html',cache:false})
     .done(function(html){if(token===generation)$summary.html(html);})
     .fail(function(xhr,status){
       if(token!==generation||status==='abort')return;
       var message=xhr.status===403?'You do not have permission to view this agreement.':xhr.status===404?'Agreement is no longer available.':'Unable to load commission position. Please retry.';
       $summary.empty().append($('<div>',{'class':'alert alert-warning py-2',text:message}))
         .append($('<button>',{type:'button','class':'btn btn-outline-primary btn-sm cv-agreement-page','data-page':1,text:'Retry'}));
     }).always(function(){if(token===generation)$summary.attr('aria-busy','false');});
 }
 $summary.on('click','.cv-agreement-page',function(){loadSummary(Number($(this).attr('data-page'))||1);});
 function refresh(){
   var $option=$select.find('option:selected');
   var selected=!!$select.val();
   $context.toggleClass('d-none',!selected);
   ['booking','plot','customer','dealer'].forEach(function(key){
     $context.find('[data-cv-context="'+key+'"]').text(selected?($option.attr('data-'+key)||'Unavailable'):'');
   });
   $('#cvHistoricalNotice').toggleClass('d-none',!selected||$option.attr('data-historical')!=='1');
   $show.prop('disabled',!selected);
   showAutomatic(selected,$option);
   resetSummary();
   refreshAvailability();
   if($modal.hasClass('show'))$modal.modal('hide');
 }
 $show.on('click.cvAgreementDetail',function(){
   if(!$select.val())return;
   $modal.modal('show');
   loadSummary(1);
   refreshAvailability();
 });
 $modal.on('hidden.bs.modal.cvAgreementDetail',function(){
   resetSummary();
   if(!$show.prop('disabled'))$show.trigger('focus');
 });
 $select.on('change.cvBookingContext',refresh);
 if($.financeVoucherFeedback && !$select[0].tomselect)$.financeVoucherFeedback.enhanceSelects($select);
 if($select[0].tomselect){
   var control=$select[0].tomselect;
   $(control.wrapper).removeClass('form-control');
   if($select.closest('fieldset').prop('disabled'))control.disable();
 }
 refresh();
});
})(window.jQuery);
