/* One shared inbox for navbar and floating bell. Pusher sends invalidations only. */
/* Shared module refresh: opaque invalidations, authorized page-owned reads.
 * A page registers only its own refresh callback; no server data is trusted from Pusher.
 * Keep polling independent of inbox read/mute state and provider availability. */
(function($){
'use strict';
const modules=new Map();
function request(entry){
 if(document.hidden||navigator.onLine===false||entry.running||!entry.ready()) {entry.dirty=true;return;}
 entry.dirty=false;entry.running=true;
 let result;
 try{result=entry.refresh();}catch(_){entry.running=false;entry.dirty=true;return;}
 $.when(result).fail(()=>{entry.failed=true;}).always(()=>{entry.running=false;if(entry.failed){entry.failed=false;entry.dirty=true;return;}if(entry.dirty)queue(entry);});
}
function queue(entry){
 clearTimeout(entry.timer);
 entry.timer=setTimeout(()=>request(entry),350);
}
function signal(){modules.forEach(entry=>{entry.dirty=true;queue(entry);});}
$.blueModuleSync={
 register(name,refresh,ready){
  if(modules.has(name))return;
  const entry={refresh,ready:ready||(()=>true),running:false,dirty:false,timer:null};
  modules.set(name,entry);
 },
 invalidate:signal
};
$(document).on('bm:module-invalidated.blueModuleSync',signal)
 .on('visibilitychange.blueModuleSync',()=>{if(!document.hidden)signal();})
 .on('hidden.bs.modal.blueModuleSync focusout.blueModuleSync',()=>{modules.forEach(entry=>{if(entry.dirty)queue(entry);});});
$(window).on('focus.blueModuleSync online.blueModuleSync',signal);
setInterval(()=>{if(!document.hidden)signal();},30000);
})(jQuery);

(function($){
'use strict';
$(function(){
 const root=$('#bm-notification-inbox'),panel=$('#bm-inbox-panel');
 if(!root.length||root.data('mounted')||new URLSearchParams(location.search).get('booking_modal')==='1')return;
 root.data('mounted',true);
 const triggers=root.find('.bm-inbox-trigger'),items=panel.find('.bm-inbox-items'),state=panel.find('.bm-inbox-state');
 const csrf=$('meta[name="csrf-token"]').attr('content');
 const levels=['low','medium','high','urgent'], rank=p=>levels.indexOf(p), priority=p=>levels.includes(p)?p:'medium';
 const scope=root.attr('data-alert-scope'), muteKey='bm.inbox.mute.'+scope, seenKey='bm.inbox.seen.'+scope;
 let muted=false, baseline=false, seen=new Set(), audio=null, shakeTimer=null, alertStack=null;
 try{muted=localStorage.getItem(muteKey)==='1';}catch(_){}
 const soundButton=$('<button>',{type:'button',class:'btn btn-link btn-sm bm-inbox-sound'}).insertBefore(panel.find('.bm-inbox-close'));
 function soundLabel(){soundButton.text(muted?'Sound off':'Sound on').attr('aria-pressed',String(!muted));}
 soundLabel();
 let pendingTone=null;
 async function unlock(){if(muted)return false;try{const C=window.AudioContext||window.webkitAudioContext;if(!C)return false;if(!audio||audio.state==='closed'){audio=new C();audioUntil=0;}if(audio.state!=='running')await audio.resume();if(audio.state==='running'){if($.blueAppMedia)$.blueAppMedia.prepare(audio);if(pendingTone){const args=pendingTone;pendingTone=null;tone(...args);}return true;}}catch(_){}return false;}
 $(document).on('pointerdown.bmInboxAudio keydown.bmInboxAudio',unlock);
 $(window).on('storage.bmInboxAudio',e=>{const event=e.originalEvent;if(event&&event.key===muteKey){muted=event.newValue==='1';if(muted)pendingTone=null;soundLabel();}});
 soundButton.on('click',()=>{muted=!muted;if(muted)pendingTone=null;try{localStorage.setItem(muteKey,muted?'1':'0');}catch(_){}soundLabel();unlock();});
 // Independent original motifs: [frequency, onset seconds, duration seconds].
 const melodies={
  low:{wave:'sine',notes:[[523,0,.22],[659,.23,.22],[784,.46,.42],[1047,.88,.35]]},
  medium:{wave:'triangle',notes:[[440,0,.19],[587,.20,.19],[494,.43,.27],[659,.82,.17],[587,1.02,.38]]},
  high:{wave:'triangle',notes:[[784,0,.12],[392,.15,.18],[784,.38,.12],[932,.53,.12],[659,.77,.42]]},
  urgent:{wave:'sawtooth',notes:[[440,0,.11],[880,.12,.11],[440,.24,.11],[880,.36,.11],[1047,.65,.22],[523,.91,.36]]},
  'voucher.request':{wave:'triangle',notes:[[392,0,.2],[587,.23,.35],[740,.64,.18],[587,.89,.4]]},
  'voucher.approved':{wave:'sine',notes:[[523,0,.18],[659,.18,.18],[784,.36,.18],[1047,.54,.55]]},
  'voucher.rejected':{wave:'triangle',notes:[[698,0,.3],[554,.34,.3],[370,.68,.55]]},
  'attendance.in':{wave:'sine',notes:[[392,0,.15],[494,.16,.15],[587,.32,.25],[784,.6,.45]]},
  'attendance.out':{wave:'sine',notes:[[784,0,.25],[587,.27,.2],[494,.5,.2],[392,.75,.45]]},
  'erp.request':{wave:'triangle',notes:[[349,0,.18],[523,.22,.25],[698,.52,.4]]},
  'erp.approved':{wave:'sine',notes:[[392,0,.15],[523,.18,.2],[659,.42,.45]]},
  'erp.rejected':{wave:'triangle',notes:[[587,0,.25],[440,.3,.25],[294,.6,.45]]},
  'lead.request':{wave:'triangle',notes:[[330,0,.18],[440,.22,.18],[660,.45,.25],[550,.76,.4]]},
  'lead.approved':{wave:'sine',notes:[[440,0,.15],[554,.17,.15],[659,.34,.2],[880,.56,.4]]},
  'lead.rejected':{wave:'triangle',notes:[[622,0,.2],[466,.25,.2],[311,.5,.5]]},
  'task.completed':{wave:'sine',notes:[[587,0,.18],[740,.18,.18],[880,.38,.2],[1175,.62,.4]]},
  'task.rework':{wave:'triangle',notes:[[659,0,.2],[440,.23,.2],[587,.5,.2],[494,.76,.42]]}
 };
 let audioUntil=0;
 function tone(key,group){
  if(muted)return;
  if(!audio||audio.state!=='running'){pendingTone=[key,group];unlock();return;}
  const motif=melodies[key]||melodies.medium,base=Math.max(audio.currentTime+.02,audioUntil);
  if($.blueAppMedia){const duration=$.blueAppMedia.play(audio,group,base);if(duration!==null){audioUntil=base+duration+.08;return;}}
  try{motif.notes.forEach(([hz,offset,duration])=>{
   const o=audio.createOscillator(),g=audio.createGain(),t=base+offset;
   o.type=motif.wave;o.frequency.value=hz;g.gain.setValueAtTime(.001,t);g.gain.exponentialRampToValueAtTime(motif.wave==='sawtooth' ? .09 : .18,t+.025);
   g.gain.exponentialRampToValueAtTime(.001,t+duration);
   o.connect(g);g.connect(audio.destination);o.onended=()=>{o.disconnect();g.disconnect();};o.start(t);o.stop(t+duration+.01);
  });audioUntil=base+Math.max(...motif.notes.map(n=>n[1]+n[2]))+.08;}catch(_){}
 }
 const eventStyles={'erp.request':'voucher-request','erp.approved':'voucher-approved','erp.rejected':'voucher-rejected','voucher.request':'voucher-request','voucher.approved':'voucher-approved','voucher.rejected':'voucher-rejected','attendance.in':'attendance-in','attendance.out':'attendance-out','lead.request':'lead-request','lead.approved':'lead-approved','lead.rejected':'lead-rejected','task.completed':'task-completed','task.rework':'task-rework'};
 function eventKey(n){return Object.prototype.hasOwnProperty.call(eventStyles,n.event)?n.event:priority(n.priority);}
 function toast(n){
  if(!alertStack)alertStack=$('<div>',{class:'bm-inbox-alert-stack',role:'status','aria-live':'polite'}).appendTo('body');
  const p=priority(n.priority),key=eventKey(n), box=$('<div>',{class:'bm-inbox-toast bm-priority-'+p}).attr('data-event-style',eventStyles[key]||'');
  const close=$('<button>',{type:'button',class:'bm-inbox-toast-close','aria-label':'Dismiss notification',text:'×'}).on('click',()=>box.remove());
  const link=$('<button>',{type:'button',class:'bm-inbox-toast-link'}).append($('<strong>',{text:p.toUpperCase()+' — '+n.title}),$('<span>',{text:n.message}),$('<small>',{text:'Open notification'}));
  link.on('click',()=>mutate(n,true,true));box.append(close,link);
  alertStack.append(box);while(alertStack.children().length>4)alertStack.children().first().remove();
  setTimeout(()=>box.remove(),8000);
 }
 const alertKey=n=>n.id+':'+(n.revision||'initial');
 const pendingAlerts=new Map();
 // Initial history is silent. A notification created after this page started
 // must not be swallowed by a slow initial inbox response.
 const startedAt=Date.now();
 let presenting=false;
 function claim(n){
  // Hidden tabs must never consume an alert that a visible tab can present.
  const work=()=>{
   if(document.hidden||stopped)return null;
   try{
    const stored=JSON.parse(localStorage.getItem(seenKey)||'[]'),ids=Array.isArray(stored)?stored:[];
    if(ids.includes(alertKey(n)))return false;
    localStorage.setItem(seenKey,JSON.stringify([...ids,alertKey(n)].slice(-500)));
   }catch(_){}
   return true;
  };
  return navigator.locks?navigator.locks.request(seenKey,work).catch(()=>work()):Promise.resolve(work());
 }
 async function presentAlerts(){
  if(presenting||document.hidden||stopped)return;
  presenting=true;
  try{
   let highest=null,any=false;
   const fresh=[...pendingAlerts.values()].sort((a,b)=>rank(priority(b.priority))-rank(priority(a.priority)));
   for(const n of fresh){
    if(stopped||document.hidden)break;
    const key=alertKey(n);
    if(!pendingAlerts.has(key))continue;
    const claimed=await claim(n);
    if(claimed===null)break;
    pendingAlerts.delete(key);seen.add(key);
    if(!claimed||stopped)continue;
    any=true;
    if(!highest||rank(priority(n.priority))>rank(priority(highest.priority)))highest=n;
    toast(n);
   }
   if(any&&!stopped){triggers.addClass('bm-inbox-shaking');clearTimeout(shakeTimer);shakeTimer=setTimeout(()=>triggers.removeClass('bm-inbox-shaking'),1100);tone(eventKey(highest),['high','urgent'].includes(priority(highest.priority))?'high':priority(highest.priority)==='low'?'normal':'medium');}
  }finally{
   presenting=false;
   if(seen.size>1000)seen=new Set([...seen].slice(-500));
   if(pendingAlerts.size&&!document.hidden&&!stopped)setTimeout(()=>presentAlerts().catch(()=>{}),0);
  }
 }
 async function alerts(data){
  const recent=Array.isArray(data.recent_alerts)?data.recent_alerts:[];
  for(const n of recent){
   const key=alertKey(n);
   if(n.read_at){pendingAlerts.delete(key);seen.add(key);continue;}
   if(seen.has(key))continue;
   if(!baseline){
    const created=Date.parse(n.activity_at||n.created_at||'');
    if(!Number.isFinite(created)||created<startedAt){seen.add(key);continue;}
   }
   pendingAlerts.set(key,n);
  }
  baseline=true;
  // Limit deferred alerts to the same bounded server window.
  while(pendingAlerts.size>100)pendingAlerts.delete(pendingAlerts.keys().next().value);
  await presentAlerts();
 }
 let status='all',busy=false,loading=false,dirty=false,stopped=false,connected=false,pusher=null,timer=null,filterVersion=0;
 const api=(url,method='GET',data)=>$.ajax({url,method,dataType:'json',timeout:10000,
  headers:{Accept:'application/json','X-CSRF-TOKEN':csrf},...(data?{contentType:'application/json',data:JSON.stringify(data)}:{})});
 function count(n,p){
  n=Number(n);if(!Number.isSafeInteger(n)||n<0)return;
  root.find('.bm-inbox-count').text(n).prop('hidden',n===0);
  $('#bm-inbox-float').attr('data-priority',n>0?priority(p):'none');
  triggers.attr('aria-label','Notifications — '+n+' unread');
  panel.find('.bm-inbox-all').prop('disabled',busy||n===0);
 }
 function clear(message){items.empty();$('#bm-inbox-float').attr('data-priority','none');if(alertStack)alertStack.empty();root.find('.bm-inbox-count').text('').prop('hidden',true);panel.find('.bm-inbox-all').prop('disabled',true);state.text(message);}
 function failure(xhr){
  clear([401,403,419].includes(xhr.status)?'Notification access unavailable.':'Notifications unavailable. Retrying…');
  if([401,403,419].includes(xhr.status)){stopped=true;if(pusher)pusher.disconnect();clearTimeout(timer);}
 }
 function render(data){
  count(data.unread_count,data.highest_unread_priority);items.empty();
  state.text(data.total===0?'No notifications':data.unread_count+' unread');
  (data.data||[]).forEach(n=>{
   const row=$('<div>',{class:'bm-inbox-row'}).toggleClass('is-unread',!n.read_at).attr('data-priority',priority(n.priority));
   const open=$('<button>',{type:'button',class:'bm-inbox-open'}).append($('<strong>',{text:n.title}),$('<span>',{text:n.message}));
   open.append($('<small>',{class:'bm-inbox-priority',text:priority(n.priority).toUpperCase()}));
   if(n.activity_at||n.created_at){const d=new Date(n.activity_at||n.created_at);if(!Number.isNaN(d.getTime()))open.append($('<small>',{text:d.toLocaleString()}));}
   open.on('click',()=>mutate(n,true,true));
   const toggle=$('<button>',{type:'button',class:'btn btn-outline-secondary btn-sm bm-inbox-toggle',text:n.read_at?'Unread':'Read'});
   toggle.on('click',()=>mutate(n,!n.read_at,false));row.append(open,toggle);items.append(row);
  });
 }
 function schedule(){clearTimeout(timer);if(!stopped)timer=setTimeout(()=>{refresh();},document.hidden?120000:connected?60000:30000);}
 function refresh(force=false){
  if(stopped)return;
  if(navigator.onLine===false){schedule();return;}
  if(loading||busy){dirty=true;return;}
  loading=true;dirty=false;
  const version=filterVersion,full=force||!panel.prop('hidden');
  const url=root.data('list')+'?per_page=10&status='+encodeURIComponent(status);
  api(url).done(data=>{if(version!==filterVersion){dirty=true;return;}if(full)render(data);else count(data.unread_count,data.highest_unread_priority);alerts(data).catch(()=>{});$(document).trigger('bm:inbox-refreshed',[data]);})
   .fail(failure).always(()=>{loading=false;if(dirty&&!stopped&&!busy){dirty=false;refresh();}else schedule();});
 }
 function position(){
  const rect=$('#bm-inbox-nav')[0].getBoundingClientRect();
  panel.css({top:Math.max(8,rect.bottom+6)+'px',right:Math.max(12,window.innerWidth-rect.right)+'px'});
  if(panel[0].getBoundingClientRect().left<8)panel.css('right','12px');
 }
 function close(focus=false){panel.prop('hidden',true);triggers.attr('aria-expanded','false');if(focus)$('#bm-inbox-nav').trigger('focus');}
 triggers.on('click',function(e){e.preventDefault();e.stopPropagation();if(!panel.prop('hidden')){close();return;}
  position();panel.prop('hidden',false);triggers.attr('aria-expanded','true');refresh(true);});
 panel.find('.bm-inbox-close').on('click',()=>close(true));
 $(document).on('click.bmInbox',e=>{if(!$(e.target).closest('#bm-notification-inbox').length)close();})
  .on('keydown.bmInbox',e=>{if(e.key==='Escape'&&!panel.prop('hidden'))close(true);});
 $(window).on('resize.bmInbox',()=>{if(!panel.prop('hidden'))position();})
  .on('focus.bmInbox online.bmInbox',()=>refresh());
 $(document).on('visibilitychange.bmInbox',()=>{if(!document.hidden){refresh();presentAlerts().catch(()=>{});}else schedule();});
 panel.find('.bm-inbox-filter').on('click',function(){
  status=$(this).data('status');filterVersion++;items.empty();state.text('Loading notifications…');
  panel.find('.bm-inbox-filter').removeClass('active').attr('aria-pressed','false');$(this).addClass('active').attr('aria-pressed','true');refresh(true);
 });
 function safeLink(url){try{const u=new URL(url,location.origin);return u.origin===location.origin&&u.pathname.startsWith('/admin/')?u.href:null;}catch(_){return null;}}
 async function mutate(n,read,navigate){
  if(busy||stopped)return;
  busy=true;panel.find('button').prop('disabled',true);
  try{
   if(!navigate&&!await $.blueUiFeedback.confirm({title:read?'Mark as read?':'Mark as unread?'}))return;
   await api(root.data('list')+'/'+encodeURIComponent(n.id),'PATCH',{read:read});
   if(navigate){const url=safeLink(n.url);if(url){location.assign(url);return;}}
   else $.blueUiFeedback.notify('success',read?'Marked as read.':'Marked as unread.');
  }catch(xhr){if([401,403,419].includes(xhr.status))failure(xhr);$.blueUiFeedback.notify('error','Unable to update notification.');}
  finally{busy=false;panel.find('button').prop('disabled',false);refresh(true);}
 }
 panel.find('.bm-inbox-all').on('click',async function(){
  if(busy||stopped)return;busy=true;panel.find('button').prop('disabled',true);
  try{if(await $.blueUiFeedback.confirm({title:'Mark all notifications as read?',text:'Only authorized notifications in this selected project will be updated.'})){
   await api(root.data('all'),'PATCH');$.blueUiFeedback.notify('success','Notifications marked as read.');}}
  catch(xhr){if([401,403,419].includes(xhr.status))failure(xhr);$.blueUiFeedback.notify('error','Unable to mark notifications as read.');}
  finally{busy=false;panel.find('button').prop('disabled',false);refresh(true);}
 });
 function connect(c){
  if(stopped||!window.Pusher||!c.enabled)return;
  try{
   pusher=new window.Pusher(c.key,{cluster:c.cluster,forceTLS:true,disableStats:true,
    channelAuthorization:{endpoint:root.data('auth'),transport:'ajax',headers:{'X-CSRF-TOKEN':csrf,Accept:'application/json'}}});
   const channel=pusher.subscribe(c.channel);
   channel.bind('pusher:subscription_succeeded',()=>{connected=true;refresh();$(document).trigger('bm:module-invalidated');});
   channel.bind('pusher:subscription_error',()=>{connected=false;refresh();});
   channel.bind(c.event,()=>{refresh();$(document).trigger('bm:module-invalidated');});
   channel.bind('module.changed',()=>$(document).trigger('bm:module-invalidated'));
   pusher.connection.bind('state_change',change=>{if(change.current!=='connected'){connected=false;schedule();}});
  }catch(_){connected=false;}
 }
 refresh();
 api(root.data('realtime')).done(c=>{
  if(!c.enabled||stopped)return;
  // Fixed official client version. No credentials in the script URL; polling works if CDN fails.
  if(window.Pusher){connect(c);return;}
  $.ajax({url:'https://js.pusher.com/8.4.0/pusher.min.js',dataType:'script',cache:true,timeout:10000}).done(()=>connect(c));
 });
 $(window).on('pagehide.bmInbox',()=>{clearTimeout(timer);if(pusher)pusher.disconnect();})
  .on('pageshow.bmInbox',e=>{if(e.originalEvent&&e.originalEvent.persisted&&!stopped){if(pusher)pusher.connect();refresh(true);$(document).trigger('bm:module-invalidated');}});
});
})(jQuery);
