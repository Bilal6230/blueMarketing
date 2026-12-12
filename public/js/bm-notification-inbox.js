/* One shared inbox for navbar and floating bell. Pusher sends invalidations only. */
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
 function unlock(){if(muted)return;try{const C=window.AudioContext||window.webkitAudioContext;if(!C)return;if(!audio)audio=new C();if(audio.state==='suspended')audio.resume().catch(()=>{});}catch(_){}}
 $(document).on('pointerdown.bmInboxAudio keydown.bmInboxAudio',unlock);
 $(window).on('storage.bmInboxAudio',e=>{const event=e.originalEvent;if(event&&event.key===muteKey){muted=event.newValue==='1';soundLabel();}});
 soundButton.on('click',()=>{muted=!muted;try{localStorage.setItem(muteKey,muted?'1':'0');}catch(_){}soundLabel();unlock();});
 function tone(p){
  if(muted||!audio||audio.state!=='running')return;
  const notes={low:[523],medium:[523,659],high:[660,520,660],urgent:[880,660,880,1047]}[p];
  try{notes.forEach((hz,i)=>{const o=audio.createOscillator(),g=audio.createGain(),t=audio.currentTime+i*.17;
   o.type='sine';o.frequency.value=hz;g.gain.setValueAtTime(0,t);g.gain.linearRampToValueAtTime(.10,t+.025);g.gain.exponentialRampToValueAtTime(.001,t+.14);
   o.connect(g);g.connect(audio.destination);o.start(t);o.stop(t+.15);});}catch(_){}
 }
 function toast(n){
  if(!alertStack)alertStack=$('<div>',{class:'bm-inbox-alert-stack',role:'status','aria-live':'polite'}).appendTo('body');
  const p=priority(n.priority), box=$('<div>',{class:'bm-inbox-toast bm-priority-'+p});
  const close=$('<button>',{type:'button',class:'bm-inbox-toast-close','aria-label':'Dismiss notification',text:'×'}).on('click',()=>box.remove());
  box.append(close,$('<strong>',{text:p.toUpperCase()+' — '+n.title}),$('<div>',{text:n.message}));
  alertStack.append(box);while(alertStack.children().length>4)alertStack.children().first().remove();
  setTimeout(()=>box.remove(),8000);
 }
 function claim(n){
  // Web Locks serialize same-origin tab claims; storage contains only opaque IDs.
  const work=()=>{try{const ids=JSON.parse(localStorage.getItem(seenKey)||'[]');if(ids.includes(n.id))return false;localStorage.setItem(seenKey,JSON.stringify([...ids,n.id].slice(-500)));}catch(_){}return true;};
  return navigator.locks?navigator.locks.request(seenKey,work).catch(()=>work()):Promise.resolve(work());
 }
 async function alerts(data){
  const recent=Array.isArray(data.recent_alerts)?data.recent_alerts:[];
  if(!baseline){recent.forEach(n=>seen.add(n.id));baseline=true;return;}
  const fresh=recent.filter(n=>!seen.has(n.id)&&!n.read_at).sort((a,b)=>rank(priority(b.priority))-rank(priority(a.priority)));
  recent.forEach(n=>seen.add(n.id));
  if(seen.size>1000)seen=new Set([...seen].slice(-500));
  if(!fresh.length)return;
  let highest='low',any=false;
  for(const n of fresh.slice(0,100)){
   if(stopped||!await claim(n)||stopped)continue;
   any=true;const p=priority(n.priority);if(rank(p)>rank(highest))highest=p;
   if(alertStack===null||alertStack.children().length<4)toast(n);
  }
  if(any&&!stopped){triggers.addClass('bm-inbox-shaking');clearTimeout(shakeTimer);shakeTimer=setTimeout(()=>triggers.removeClass('bm-inbox-shaking'),1100);tone(highest);}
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
   if(n.created_at){const d=new Date(n.created_at);if(!Number.isNaN(d.getTime()))open.append($('<small>',{text:d.toLocaleString()}));}
   open.on('click',()=>mutate(n,true,true));
   const toggle=$('<button>',{type:'button',class:'btn btn-outline-secondary btn-sm bm-inbox-toggle',text:n.read_at?'Unread':'Read'});
   toggle.on('click',()=>mutate(n,!n.read_at,false));row.append(open,toggle);items.append(row);
  });
 }
 function schedule(){clearTimeout(timer);if(!stopped)timer=setTimeout(()=>{refresh();},document.hidden?120000:connected?60000:30000);}
 function refresh(force=false){
  if(stopped)return;
  if(loading||busy){dirty=true;return;}
  loading=true;dirty=false;
  const version=filterVersion,full=force||!panel.prop('hidden');
  const url=root.data('list')+'?per_page=10&status='+encodeURIComponent(status);
  api(url).done(data=>{if(version!==filterVersion){dirty=true;return;}if(full)render(data);else count(data.unread_count,data.highest_unread_priority);alerts(data).catch(()=>{});})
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
 $(document).on('visibilitychange.bmInbox',()=>{if(!document.hidden)refresh();else schedule();});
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
   if(!navigate||!n.read_at)await api(root.data('list')+'/'+encodeURIComponent(n.id),'PATCH',{read:read});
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
   channel.bind('pusher:subscription_succeeded',()=>{connected=true;refresh();});
   channel.bind('pusher:subscription_error',()=>{connected=false;refresh();});
   channel.bind(c.event,()=>refresh());
   pusher.connection.bind('state_change',change=>{if(change.current!=='connected')connected=false;});
  }catch(_){connected=false;}
 }
 refresh();
 api(root.data('realtime')).done(c=>{
  if(!c.enabled||stopped)return;
  // Fixed official client version. No credentials in the script URL; polling works if CDN fails.
  if(window.Pusher){connect(c);return;}
  $.ajax({url:'https://js.pusher.com/8.4.0/pusher.min.js',dataType:'script',cache:true,timeout:10000}).done(()=>connect(c));
 });
 $(window).on('pagehide.bmInbox',()=>{clearTimeout(timer);if(pusher)pusher.disconnect();});
});
})(jQuery);
