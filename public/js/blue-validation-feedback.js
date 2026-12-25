(function($){
'use strict';
if(!$||$.blueValidationFeedback)return;
let audio=null,last=0;
function unlock(){
 try{
  const Context=window.AudioContext||window.webkitAudioContext;
  if(!Context)return null;
  audio=audio||new Context();
  if(audio.state==='suspended')audio.resume().catch(()=>{});
  if($.blueAppMedia)$.blueAppMedia.prepare(audio);
  return audio;
 }catch(e){return null;}
}
$(document).one('pointerdown.blueValidation keydown.blueValidation touchstart.blueValidation',unlock);
function tone(success=false){
 if(Date.now()-last<180)return;
 last=Date.now();
 const context=unlock();if(!context)return;
 const play=function(){
  if(!success&&$.blueAppMedia&&$.blueAppMedia.play(context,'error')!==null)return;
  try{
   $.each([0,0.17],function(index,delay){
    const osc=context.createOscillator(),gain=context.createGain(),t=context.currentTime+delay;
    osc.type='triangle';
    osc.frequency.setValueAtTime(success?(index===0?520:660):(index===0?660:520),t);
    osc.frequency.exponentialRampToValueAtTime(success?(index===0?660:880):(index===0?400:310),t+0.14);
    gain.gain.setValueAtTime(0.0001,t);
    gain.gain.exponentialRampToValueAtTime(0.14,t+0.018);
    gain.gain.exponentialRampToValueAtTime(0.0001,t+0.15);
    osc.connect(gain);gain.connect(context.destination);osc.start(t);osc.stop(t+0.16);
   });
  }catch(e){}
 };
 if(context.state==='running')play();else context.resume().then(play).catch(()=>{});
}
function invalid($field,playSound=true){
 if(!$field.length)return;
 const $control=$field[0].tomselect?$($field[0].tomselect.wrapper):$field.hasClass('select2-hidden-accessible')?$field.next('.select2'):$field;
 $field.attr('aria-invalid','true').addClass('is-invalid');
 $control.addClass('is-invalid').removeClass('blue-validation-shake');
 setTimeout(()=> $control.addClass('blue-validation-shake'),0);
 setTimeout(()=> $control.removeClass('blue-validation-shake'),440);
 if(playSound)tone();
}
function control($field){
 return $field[0]&&$field[0].tomselect?$($field[0].tomselect.wrapper):$field.hasClass('select2-hidden-accessible')?$field.next('.select2'):$field;
}
function clearField($field){
 if(!$field.length)return;
 var $visible=control($field);
 $field.removeClass('is-invalid').removeAttr('aria-invalid');
 $visible.removeClass('is-invalid blue-validation-shake voucher-error-shake');
 $field.data('blue-field-error')?.remove();
 $field.removeData('blue-field-error');

}
function clear($form){$form.find(':input').each(function(){var $field=$(this);if(!$field.data('blue-field-error'))return;
 var value=$field.val();if(value===null||value===''||(Array.isArray(value)&&!value.length)||(!Array.isArray(value)&&!String(value).trim()))return;
 if(this.validity&&!this.validity.valid)return;
 clearField($field);});}
function fieldError($field,message){
 clearField($field);
 var $visible=control($field),$error=$('<small>',{'class':'blue-field-error text-danger d-block',text:String(message||'Invalid value')});
 // Place feedback outside the horizontal control group (including icon addons).
 // Keep the original input and its flex sizing untouched.
 var $group=$visible.parent('.input-group,.stock-line-field');
 var $anchor=$group.length?$group:$visible;
 $anchor.after($error);
 $field.data('blue-field-error',$error);invalid($field,false);
}
function showFields(fields){
 var $first=$(),count=0;
 fields.forEach(function(entry){
  var $field=$(entry.field);
  if(!$field.length)return;
  fieldError($field,entry.message);
  if(!count)$first=$field;count++;
 });
 if(count){
  tone();
  var $visible=control($first),$pane=$visible.closest('.tab-pane');
  if($pane.length&&!$pane.hasClass('active')&&$pane.attr('id')&&$.fn.tab){
   var id='#'+$pane.attr('id');
   $('[data-toggle="tab"],[data-toggle="pill"]').filter(function(){return $(this).attr('href')===id||$(this).attr('data-target')===id;}).first().tab('show');
  }
  if($first[0].tomselect)$first[0].tomselect.focus();
  else if($first.hasClass('select2-hidden-accessible'))$visible.find('.select2-selection').trigger('focus');
  else $first.trigger('focus');
 }
 return count;
}
function showErrors($form,errors){
 var $fields=$form.find(':input'),fields=[];
 $.each(errors||{},function(name,messages){
  var bracket=name.replace(/\.([^.]*)/g,'[$1]');
  var $field=$fields.filter(function(){return this.name===name||this.name===bracket;}).first();
  if(!$field.length){
   var indexed=name.match(/^([^.]+)\.(\d+)$/);
   var arrayName=(indexed?indexed[1]:name)+'[]';
   $field=$fields.filter(function(){return this.name===arrayName;}).eq(indexed?Number(indexed[2]):0);
  }
  fields.push({field:$field,message:Array.isArray(messages)?messages[0]:messages});
 });
 return showFields(fields);
}
function validate($form){
 clear($form);
 var errors={},arrayIndices=Object.create(null);
 $form.find(':input').each(function(){
  var name=this.name;
  if(name&&name.endsWith('[]')){
   var key=name.slice(0,-2);
   var index=arrayIndices[key]||0;
   arrayIndices[key]=index+1;
   name=key+'.'+index;
  }
  if(this.name&&this.willValidate){
   if(this.required&&typeof this.value==='string'&&!this.value.trim())errors[name]=this.validationMessage||'This field is required.';
   else if(!this.validity.valid)errors[name]=this.validationMessage||'Please check this field.';
  }
 });
 if(Object.keys(errors).length){showErrors($form,errors);return false;}
 return true;
}
$(document).on('input.blueField change.blueField',':input',function(){if($(this).data('blue-field-error'))clearField($(this));});
$.blueValidationFeedback={invalid,tone,clear,clearField,showErrors,showFields,validate};
})(jQuery);
