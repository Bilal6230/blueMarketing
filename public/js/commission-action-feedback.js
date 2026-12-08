(function($){
'use strict';
if(!$)return;
function show(type,message){return $.blueUiFeedback.notify(type,message);}
function invalid(message,$fields){
 if($fields&&$fields.length){
  $.blueValidationFeedback.showFields($fields.toArray().map(function(field){return {field:field,message:message};}));
 }
 return $.blueUiFeedback.notify('warning',message,'Validation failed');
}
function validate($form){
 const $rows=$form.find('#journalTable tbody tr');let debit=0,credit=0,$bad=$();
 const $description=$form.find('[name=description]');
 if(!$.trim($description.val())){invalid('Description is required.',$description);return false;}
 $rows.each(function(){const $r=$(this),$d=$r.find('[name="debit[]"]'),$c=$r.find('[name="credit[]"]'),d=Number($d.val()||0),c=Number($c.val()||0);
 $r.find('.account-select,.sub-account-select').each(function(){if(!$(this).val())$bad=$bad.add(this);});
 if(!Number.isFinite(d)||!Number.isFinite(c)||d<0||c<0||(d>0)===(c>0))$bad=$bad.add($d).add($c);
 debit+=Math.round(d*100);credit+=Math.round(c*100);});
 if($bad.length){invalid('Select accounts and enter exactly one positive amount per line.',$bad);return false;}
 if($rows.length<2||debit<=0||debit!==credit){invalid('Debit and Credit must be greater than zero and equal.',$rows.find('[name="debit[]"],[name="credit[]"]'));return false;}
 return true;
}
$.cvActionFeedback={show,invalid,server:function(xhr,$form,message){return $.blueUiFeedback.failure($form,xhr,message);},validate,
 confirm:function(title){return $.blueUiFeedback.confirm({title:title});},loading:$.blueUiFeedback.processing};
})(jQuery);
