/* Decorative expression controller. No requests, dependencies beyond jQuery,
 * or timers while idle. The task assistant owns all actual operations. */
(function($){
'use strict';
const states=new Set(['idle','thinking','listening','success','error']);
const transient=new Set(['success','error']);
const $document=$(document),$window=$(window);
let timer=null,version=0,state='idle';
function render(){
 const $root=$('#erp-assistant');
 if(!$root.length)return;
 $root.attr('data-ai-expression',state);
 $root.find('[data-ai-mascot]').attr('data-ai-expression',state);
 if(document.hidden)$root.attr('data-ai-paused','');
 else $root.removeAttr('data-ai-paused');
}
function setState(next,force){
 if(!states.has(next))return;
 // AJAX .always() typically emits idle just after done/fail has emitted an
 // outcome. Do not erase that outcome before the user has seen it.
 if(next==='idle'&&transient.has(state)&&!force)return;
 clearTimeout(timer);timer=null;
 const current=++version;
 state=next;render();
 if(transient.has(next)){
  timer=setTimeout(()=>{
   if(current!==version)return;
   timer=null;state='idle';render();
  },2700);
 }
}
$document.on('erp:assistant:expression.robinMascot',function(e,next,force){setState(next,force===true);});
$document.on('visibilitychange.robinMascot',render);
$window.on('pagehide.robinMascot',function(){
 clearTimeout(timer);timer=null;++version;state='idle';render();
});
$window.on('pageshow.robinMascot',render);
$(render);
})(jQuery);
