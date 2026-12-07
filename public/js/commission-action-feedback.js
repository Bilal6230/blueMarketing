(function($){
'use strict';
if(!$)return;
function available(){if(window.Swal&&typeof Swal.fire==='function')return true;
 if(!$('.cv-feedback-unavailable').length)$('body').prepend($('<div>',{class:'alert alert-danger cv-feedback-unavailable',text:'Confirmation unavailable. Refresh before saving.'}));return false;}
function show(type,message){return available()?Swal.fire({icon:type,title:type==='success'?'Completed':type==='warning'?'Validation error':'Operation failed',text:String(message||'Please review the voucher.')}):Promise.resolve();}
function invalid(message,$fields){
 if($fields&&$fields.length){$fields.each(function(){
  const $field=$(this),$visible=this.tomselect?$(this.tomselect.wrapper):$field;
  $.blueValidationFeedback?.invalid($field,false);
  $visible.next('.cv-inline-error').remove();
  $('<small>',{class:'text-danger d-block cv-inline-error',text:message}).insertAfter($visible);
 });}
 $.blueValidationFeedback?.tone();
 return show('warning',message);
}
function server(xhr,$form,message){
 const errors=xhr.responseJSON?.errors||{};let $fields=$();
 $.each(errors,function(key){const [name,index]=key.split('.');
  let $matches=$form.find(':input').filter(function(){return this.name===name||this.name===name+'[]';});
  $fields=$fields.add(index!==undefined&&/^\d+$/.test(index)?$matches.eq(Number(index)):$matches);
 });
 if(Object.keys(errors).length)return invalid(Object.values(errors).map(v=>v[0]).join(' '),$fields);
 return show('error',$.financeVoucherFeedback?.error(xhr,message)||message);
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
$(document).on('input change','#journalForm :input,#deleteForm :input',function(){
 const $f=$(this),$v=this.tomselect?$(this.tomselect.wrapper):$f;$f.removeClass('is-invalid').removeAttr('aria-invalid');$v.removeClass('is-invalid').next('.cv-inline-error').remove();
});
$('<style>').text('@keyframes blueValidationShake{0%,100%{transform:translateX(0)}20%,60%{transform:translateX(-5px)}40%,80%{transform:translateX(5px)}}.blue-validation-shake{animation:blueValidationShake .38s ease-in-out}.ts-wrapper.is-invalid .ts-control{border-color:#dc3545!important}@media(prefers-reduced-motion:reduce){.blue-validation-shake{animation:none}}').appendTo('head');
$.cvActionFeedback={show,invalid,server,validate,confirm:title=>available()?Swal.fire({icon:'question',title,showCancelButton:true,confirmButtonText:'Confirm'}).then(r=>r.isConfirmed):Promise.resolve(false),loading:()=>available()&&Swal.fire({title:'Processing...',allowOutsideClick:false,allowEscapeKey:false,didOpen:()=>Swal.showLoading()})};
})(jQuery);
