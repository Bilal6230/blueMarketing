(function($){
'use strict';
if(!$)return;
let audio=null,last=0;
function unlock(){
 try{
  const Context=window.AudioContext||window.webkitAudioContext;
  if(!Context)return null;
  audio=audio||new Context();
  if(audio.state==='suspended')audio.resume().catch(()=>{});
  return audio;
 }catch(e){return null;}
}
$(document).one('pointerdown.blueValidation keydown.blueValidation touchstart.blueValidation',unlock);
function tone(){
 if(Date.now()-last<180)return;
 last=Date.now();
 const context=unlock();if(!context)return;
 const play=function(){
  try{
   $.each([0,0.17],function(index,delay){
    const osc=context.createOscillator(),gain=context.createGain(),t=context.currentTime+delay;
    osc.type='triangle';
    osc.frequency.setValueAtTime(index===0?660:520,t);
    osc.frequency.exponentialRampToValueAtTime(index===0?400:310,t+0.14);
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
$.blueValidationFeedback={invalid,tone};
})(jQuery);
