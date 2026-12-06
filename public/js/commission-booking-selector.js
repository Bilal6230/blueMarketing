(function($){
'use strict';
if(!$)return;
$(function(){
 var $select=$('#bookingAgreement'),$context=$('#cvBookingContext');
 if(!$select.length)return;
 function refresh(){
   var $option=$select.find('option:selected');
   var selected=!!$select.val();
   $context.toggleClass('d-none',!selected);
   ['booking','plot','customer','dealer'].forEach(function(key){
     $context.find('[data-cv-context="'+key+'"]').text(selected?($option.attr('data-'+key)||'Unavailable'):'');
   });
   $('#cvHistoricalNotice').toggleClass('d-none',!selected||$option.attr('data-historical')!=='1');
 }
 $select.on('change.cvBookingContext',refresh);
 if($.financeVoucherFeedback)$.financeVoucherFeedback.enhanceSelects($select);
 refresh();
});
})(window.jQuery);
