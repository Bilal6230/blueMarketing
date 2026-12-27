/* Shared realtime read coordinator. A healthy, authorized Pusher subscription
 * replaces all timed network reads; payloads select existing registered reads only. */
(function($){
'use strict';
const modules=new Map(), knownTopics=new Set(['inbox','tasks','recurrences','attendance','crm','booking','proposal','dealer','payroll','finance','plots','branding','capture','distribution','management']);
let healthy=false,paused=false,stopped=false,fallbackTimer=null,lastResume=-Infinity;
function active(){return !stopped&&!paused&&!document.hidden&&navigator.onLine!==false;}
function topicsFor(name){
 if(name==='employee-tasks')return ['tasks'];
 if(name==='task-recurrences')return ['recurrences'];
 if(name==='attendance')return ['attendance'];
 if(name.startsWith('payroll-'))return ['payroll','attendance'];
 if(['crm-dashboard','crm-customer-profile','directory-crm-customers'].includes(name))return ['crm','booking','proposal','finance'];
 if(name==='crm-capture-settings')return ['capture'];
 if(name==='crm-distribution')return ['distribution','capture'];
 if(name==='crm-management-notes')return ['management','crm'];
 if(name.startsWith('crm-')||['directory-lead','directory-lead-approvals'].includes(name))return ['crm'];
 if(name==='directory-booking-draft')return ['booking'];
 if(name==='directory-booking-proposal')return ['proposal','booking'];
 if(name==='directory-dealer-revision')return ['dealer'];
 if(name.includes('voucher')||name.includes('finance'))return ['finance'];
 // Unknown existing page registration remains compatible with opaque legacy
 // invalidations, but never reads merely because a transport is healthy.
 return ['page'];
}
function clearEntry(entry){clearTimeout(entry.timer);entry.timer=null;}
function clearFallback(){clearTimeout(fallbackTimer);fallbackTimer=null;}
function scheduleFallback(){
 clearFallback();
 if(healthy||!active()||modules.size===0)return;
 const next=Math.min(...[...modules.values()].map(entry=>entry.nextPoll));
 fallbackTimer=setTimeout(function(){
  fallbackTimer=null;
  if(healthy||!active())return;
  const now=Date.now();
  modules.forEach(entry=>{if(entry.nextPoll<=now){entry.nextPoll=now+entry.fallbackMs;mark(entry);}});
  scheduleFallback();
 },Math.max(0,next-Date.now()));
}
function queue(entry,delay=350){
 if(entry.disposed||!active()||!entry.dirty||entry.running||entry.timer!==null)return;
 entry.timer=setTimeout(()=>{entry.timer=null;request(entry);},delay);
}
function request(entry){
 if(entry.disposed||!active()||!entry.dirty||entry.running)return;
 let ready=false;
 try{ready=entry.ready();}catch(_){}
 // A genuine invalidation can arrive during a save or open editor. Wait
 // locally (no network) rather than losing it or reloading the active form.
 if(!ready){queue(entry,750);return;}
 entry.dirty=false;entry.running=true;entry.nextPoll=Date.now()+entry.fallbackMs;
 let result;
 try{result=entry.refresh();}catch(_){entry.running=false;entry.dirty=true;scheduleFallback();return;}
 let failed=false;
 $.when(result).fail(()=>{failed=true;}).always(()=>{
  entry.running=false;
  if(failed){entry.dirty=true;} // retained for real events/fallback/resume, not an endless retry loop
  else if(entry.dirty)queue(entry);
  scheduleFallback();
 });
}
function mark(entry){entry.dirty=true;queue(entry);}
function drain(){modules.forEach(entry=>{if(entry.dirty)queue(entry);});}
function reconcile(){modules.forEach(mark);}
function invalidate(topic){
 const legacy=topic==null;
 if(!legacy&&!knownTopics.has(topic))return; // never trust a payload as a URL
 modules.forEach(entry=>{
  if(legacy?!entry.special:(entry.topics.has(topic)))mark(entry);
 });
}
function connection(value){
 value=value===true;
 if(stopped||value===healthy)return;
 healthy=value;
 if(value){clearFallback();reconcile();} // one catch-up after authenticated subscribe/re-subscribe
 else {
  // Start the fallback interval from loss of the active subscription, rather
  // than issuing immediate repeated requests during a reconnection burst.
  const now=Date.now();
  modules.forEach(entry=>{entry.nextPoll=now+entry.fallbackMs;});
  scheduleFallback();
 }
 $(document).trigger('bm:realtime-health',[healthy]);
}
function resume(networkReconnect=false){
 if(!active())return;
 if(networkReconnect||!healthy){
  const now=Date.now();
  if(now-lastResume>500){lastResume=now;reconcile();}
 }else drain(); // focus/visibility never mark a healthy idle page dirty
 scheduleFallback();
}
$.blueModuleSync={
 register(name,refresh,ready,options={}){
  if(modules.has(name)||stopped)return;
  const fallbackMs=Number(options.fallbackMs)||30000;
  modules.set(name,{refresh,ready:ready||(()=>true),topics:new Set(options.topics||topicsFor(name)),
   special:options.special===true,fallbackMs:Math.max(1000,fallbackMs),nextPoll:Date.now()+Math.max(1000,fallbackMs),
   running:false,dirty:false,timer:null});
  scheduleFallback();
 },
 unregister(name){const entry=modules.get(name);if(entry){entry.disposed=true;clearEntry(entry);modules.delete(name);scheduleFallback();}},
 invalidate,connection,isConnected:()=>healthy&&!stopped,
 stop(){
  stopped=true;healthy=false;clearFallback();modules.forEach(clearEntry);
 }
};
$(document).on('bm:module-invalidated.blueModuleSync',(_event,topic)=>invalidate(topic))
 .on('visibilitychange.blueModuleSync',()=>{
  if(document.hidden){clearFallback();modules.forEach(clearEntry);}
  else resume();
 })
 .on('hidden.bs.modal.blueModuleSync focusout.blueModuleSync',drain);
$(window).on('focus.blueModuleSync',()=>resume())
 .on('online.blueModuleSync',()=>resume(true))
 .on('offline.blueModuleSync',()=>{clearFallback();modules.forEach(clearEntry);})
 .on('pagehide.blueModuleSync',()=>{paused=true;clearFallback();modules.forEach(clearEntry);})
 .on('pageshow.blueModuleSync',event=>{
  if(event.originalEvent&&event.originalEvent.persisted){paused=false;resume(true);}
 });
})(jQuery);
