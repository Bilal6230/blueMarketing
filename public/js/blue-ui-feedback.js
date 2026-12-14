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
 return window.Swal.fire({icon:options.icon||'warning',heightAuto:false,title:options.title||'Confirm action',text:options.text||'Do you want to continue?',showCancelButton:true,confirmButtonText:options.confirmText||'Confirm',cancelButtonText:options.cancelText||'Cancel',confirmButtonColor:options.confirmButtonColor||undefined,allowOutsideClick:options.allowOutsideClick,focusCancel:true}).then(function(result){return !!result.isConfirmed;});
}
function processing(message){
 if(!available())return;
 return window.Swal.fire({title:message||'Processing…',heightAuto:false,showConfirmButton:false,
  allowOutsideClick:false,allowEscapeKey:false,didOpen:function(){window.Swal.showLoading();}});
}
function prompt(options){
 if(!available()){fallback('Confirmation is unavailable. Refresh the page before saving.');return Promise.resolve(null);}
 var validator=options.inputValidator;
 return window.Swal.fire({icon:options.icon||'warning',heightAuto:false,title:options.title||'Confirm action',text:options.text||undefined,
  target:options.target||'body',input:options.input||'textarea',inputLabel:options.inputLabel||undefined,inputPlaceholder:options.inputPlaceholder||undefined,
  inputAttributes:options.inputAttributes||{},showCancelButton:true,confirmButtonText:options.confirmText||'Confirm',
  cancelButtonText:options.cancelText||'Cancel',focusCancel:options.focusCancel!==false,confirmButtonColor:options.confirmButtonColor||undefined,
  didOpen:function(){$(window.Swal.getInput()).on('input.blueUiPrompt',function(){$(this).removeClass('is-invalid blue-validation-shake').removeAttr('aria-invalid');});},
  inputValidator:function(value){var message=validator?validator(value):null;if(message&&$.blueValidationFeedback){var $input=$(window.Swal.getInput());$input.addClass('is-invalid blue-validation-shake').attr('aria-invalid','true');$.blueValidationFeedback.tone();setTimeout(function(){$input.removeClass('blue-validation-shake');},440);}return message;},
  preConfirm:options.submit?function(value){return Promise.resolve(options.submit(value)).catch(function(xhr){
   var data=xhr&&xhr.responseJSON||{},errors=data.errors||{},message=errors.reason&&errors.reason[0]||data.message||'Unable to complete this action.';
   if(xhr&&xhr.status===422){var $input=$(window.Swal.getInput());$input.addClass('is-invalid blue-validation-shake').attr('aria-invalid','true');if($.blueValidationFeedback)$.blueValidationFeedback.tone();setTimeout(function(){$input.removeClass('blue-validation-shake');},440);}
   window.Swal.showValidationMessage(message);return false;
  });}:undefined
 }).then(function(result){return result.isConfirmed?result.value:null;});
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
$.blueUiFeedback={available,notify,confirm,processing,prompt,validate,failure};
})(jQuery);
