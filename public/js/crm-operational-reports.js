(function($){
'use strict';
$(function(){
 const $scope=$('#crmOperationalScope'),$form=$('#crmOperationalTargetForm,#crmOperationalReferralForm'),$modal=$('#crmOperationalTarget,#crmOperationalReferral');
 if(!$scope.length)return;
 const originalReport=$scope.find('[name=report]').val();
 $scope.find('[name=report]').on('change',function(){
   if(originalReport==='overall'||$(this).val()==='overall'){
     $scope.find('[name=employee],[name=monitor],[name=source],[name=priority]').val('');
   }
 });
 // A report selection changes only the visible report, and applies the current date/filter scope explicitly.
 $scope.on('submit',function(e){
   const from=$scope.find('[name=from]').val(),to=$scope.find('[name=to]').val();
   if(from>to || (Date.parse(to)-Date.parse(from))/86400000>366){
     e.preventDefault();
     if($.blueUiFeedback)$.blueUiFeedback.outcome('error','Select a valid date range of at most 367 days.');
   }
 });
 if(!$form.length)return;
 let busy=false;
 $form.find('[name=metric]').on('change',function(){
   $form.find('[name=target]').attr({step:this.value==='sale_value'?'0.01':'1',min:this.value==='sale_value'?'0.01':'1'});
 });
 $form.on('submit',function(e){
   e.preventDefault();e.stopImmediatePropagation();
   if(busy||!$.blueUiFeedback||!$.blueUiFeedback.available())return;
   if(!$.blueUiFeedback.validate($form)){if(window.toastr)window.toastr.error('Please correct the highlighted fields.');return;}
   busy=true;
   const $button=$form.find(':submit').prop('disabled',true);
   const release=()=>{busy=false;$button.prop('disabled',false);};
   $.blueUiFeedback.confirm({title:$form.is('#crmOperationalReferralForm')?'Record verified dealer referral?':'Save or replace employee target?',confirmText:'Save'}).then(ok=>{
     if(!ok){release();return;}$.blueUiFeedback.processing();
     $.ajax({url:$form.attr('action'),method:'POST',data:$form.serialize(),dataType:'json',headers:{Accept:'application/json'}})
       .done(r=>{$modal.modal('hide');$.blueUiFeedback.outcome('success',r.message).then(()=>window.location.reload());})
       .fail(xhr=>{
         const errors=xhr.responseJSON?.errors||{}, message=$.financeVoucherFeedback?$.financeVoucherFeedback.error(xhr,'Record could not be saved.'):'Record could not be saved.';
         if(Object.keys(errors).length){$.blueUiFeedback.failure($form,xhr,'Record could not be saved.');if(window.toastr)window.toastr.error(message,undefined,{escapeHtml:true});}
         else $.blueUiFeedback.outcome('error',message);
         release();
       });
   },release);
 });
});
})(jQuery);
