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
   resetSummary();
   if($modal.hasClass('show'))$modal.modal('hide');
 }
 $show.on('click.cvAgreementDetail',function(){
   if(!$select.val())return;
   $modal.modal('show');
   loadSummary(1);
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
