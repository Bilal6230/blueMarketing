/* Party Account form assistance: native 13-digit validation and optional Head TS. */
(function($){
'use strict';
$(function(){
 var $scope=$('.bm-modern-accounts[data-account-kind="subhead"]');
 if(!$scope.length)return;
 function initHead(){
  var input=document.getElementById('party-create-head');
  if(!input || input.tomselect || !window.TomSelect)return;
  new TomSelect(input,{create:false,maxItems:1,allowEmptyOption:true,
   placeholder:'Select Head Account (optional)',dropdownParent:'body',dropdownClass:'ts-dropdown party-head-dropdown'});
 }
 // Modern account directory moves the source form into its Bootstrap modal.
 initHead();
 var $forms=$scope.find('form').add($('#modal-edit form'));
 // Keep the optional fields optional for every Head Account, regardless of
 // a previous selection/validation state. The shared directory validates and
 // displays native errors through SweetAlert/toast/sound.
 $forms.find('[name="phone"]').prop('required',false).each(function(){this.setCustomValidity('');});
 $forms.on('input.partyNic change.partyNic','[name="cnic"]',function(){
  var value=String($(this).val()||'').trim();
  // Do not truncate pasted dashed CNICs or silently discard invalid letters.
  this.setCustomValidity(value && !/^(?:[0-9]{13}|[0-9]{5}-[0-9]{7}-[0-9])$/.test(value)
    ? 'Enter a valid 13-digit CNIC with or without dashes, or leave blank.' : '');
 });
 $forms.on('input.partyPhone change.partyPhone','[name="phone"]',function(){
  this.required=false;
  this.setCustomValidity('');
 });
 $forms.on('reset.partyNic',function(){
  $(this).find('[name="cnic"],[name="phone"]').each(function(){this.setCustomValidity('');});
 });

});
})(window.jQuery);
