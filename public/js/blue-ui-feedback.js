/* Shared outcome and confirmation service. No implicit mutations. */
(function($){
'use strict';
if(!$||$.blueUiFeedback)return;
function available(){return !!(window.Swal&&typeof window.Swal.fire==='function');}
function fallback(message){
 var $item=$('<div>',{'class':'alert alert-danger blue-ui-feedback-fallback',role:'alert',text:message});
 $('body').append($item);$item.delay(6500).fadeOut(200,function(){$item.remove();});
}
function notify(icon,message,title){
 var text=String(message||'Operation failed. Please try again.');
 if(available())return window.Swal.fire({icon:icon,title:title||undefined,text:text,heightAuto:false});
 fallback(text);return Promise.resolve();
}
function confirm(options){
 if(!available()){fallback('Confirmation is unavailable. Refresh the page before saving.');return Promise.resolve(false);}
 return window.Swal.fire({icon:'warning',heightAuto:false,title:options.title||'Confirm action',text:options.text||'Do you want to continue?',showCancelButton:true,confirmButtonText:options.confirmText||'Confirm',cancelButtonText:'Cancel',focusCancel:true}).then(function(result){return !!result.isConfirmed;});
}
function validate($form){
 if(!$.blueValidationFeedback){fallback('Validation is unavailable. Refresh the page before saving.');return false;}
 if($.blueValidationFeedback.validate($form))return true;
 notify('error','Please correct the highlighted fields.','Validation failed');return false;
}
function failure($form,xhr,message){
 var data=xhr&&xhr.responseJSON||{};
 if($.blueValidationFeedback)$.blueValidationFeedback.showErrors($form,data.errors||{});
 var safe=$.financeVoucherFeedback?$.financeVoucherFeedback.error(xhr,message):message;
 return notify('error',safe||'Unable to complete the action.',xhr&&xhr.status===422?'Validation failed':undefined);
}
$.blueUiFeedback={available,notify,confirm,validate,failure};
})(jQuery);
