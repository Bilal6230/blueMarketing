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
function outcome(icon,message,title,target){
 var text=String(message||'Unable to complete the action.');
 if(window.toastr&&typeof window.toastr[icon]==='function')window.toastr[icon](text,undefined,{escapeHtml:true});
 if($.blueValidationFeedback)$.blueValidationFeedback.tone(icon==='success');
 if(!available()){fallback(text);return Promise.resolve(false);}
 return window.Swal.fire({target:target||'body',icon:icon,title:title|| (icon==='success'?'Success':'Error'),text:text,heightAuto:false,allowOutsideClick:false,allowEscapeKey:false,confirmButtonText:'OK'}).then(function(result){return !!result.isConfirmed;});
}
function confirm(options){
 if(!available()){fallback('Confirmation is unavailable. Refresh the page before saving.');return Promise.resolve(false);}
 return window.Swal.fire({target:options.target||'body',icon:options.icon||'warning',heightAuto:false,title:options.title||'Confirm action',text:options.html&&options.html.nodeType===1?undefined:(options.text||'Do you want to continue?'),html:options.html&&options.html.nodeType===1?options.html:undefined,showCancelButton:true,confirmButtonText:options.confirmText||'Confirm',cancelButtonText:options.cancelText||'Cancel',confirmButtonColor:options.confirmButtonColor||undefined,allowOutsideClick:options.allowOutsideClick,focusCancel:true}).then(function(result){return !!result.isConfirmed;});
}
// Ordinary create handlers opt in explicitly. No global confirmation is
// bypassed; the assistant bridge consumes only a one-shot reviewed approval
// for this exact form during its own native submission event.
function confirmForm(form,options,actionKey){
 var el=$(form)[0];
 if(available()&&el&&$.blueAssistantForms?.consumeApproved(el,actionKey))return Promise.resolve(true);
 return confirm(options);
}
function reportForm(form,actionKey,status,message){
 var el=$(form)[0];
 if(el&&$.blueAssistantForms)$.blueAssistantForms.reportResult(el,actionKey,status,message);
}
function reportFormFailure(form,actionKey,xhr,message){
 var status=Number(xhr?.status||0);
 if(status===403)return reportForm(form,actionKey,'error','You do not have permission to perform this action.');
 if(!status||status>=500)return reportForm(form,actionKey,'unknown','The server did not confirm whether the form was saved. Check the original page before retrying.');
 var detail=xhr?.responseJSON?.message;
 return reportForm(form,actionKey,'error',typeof detail==='string'&&detail.trim()?detail:message);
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
function mappingFailure(xhr){
 if(!xhr||xhr.status!==409||typeof xhr.getResponseHeader!=='function')return null;
 var raw=xhr.getResponseHeader('X-Blue-Mapping-Settings');
 if(!raw)return null;
 var url;
 try{url=new URL(raw,window.location.origin);}catch(_){return null;}
 if(url.origin!==window.location.origin||url.searchParams.get('tab')!=='financial-account-mapping'||!url.searchParams.has('mapping'))return null;
 var text=String((xhr.responseJSON||{}).message||'Financial account mapping is required.');
 if(!available()){
  var $item=$('<div>',{'class':'alert alert-danger',role:'alert'}).text(text+' ');
  $item.append($('<a>',{href:url.href,text:'Go to Settings','class':'btn btn-sm btn-primary'}));$('body').append($item);
  return Promise.resolve();
 }
 return window.Swal.fire({icon:'error',text:text,heightAuto:false,showCancelButton:true,confirmButtonText:'Go to Settings',cancelButtonText:'Close',focusCancel:true}).then(function(result){
  if(result.isConfirmed)window.top.location.href=url.href;
 });
}
function failure($form,xhr,message){
 var recovery=mappingFailure(xhr);if(recovery)return recovery;
 var data=xhr&&xhr.responseJSON||{};
 if($.blueValidationFeedback)$.blueValidationFeedback.showErrors($form,data.errors||{});
 var safe=$.financeVoucherFeedback?$.financeVoucherFeedback.error(xhr,message):message;
 return notify('error',safe||'Unable to complete the action.',xhr&&xhr.status===422?'Validation failed':undefined);
}
$.blueUiFeedback={available,notify,outcome,confirm,confirmForm,reportForm,reportFormFailure,processing,prompt,validate,failure,mappingFailure};
})(jQuery);
