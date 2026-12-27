/* Local, accessible position controller; no provider/server requests. */
(function(){
'use strict';
function mount(){
 const root=document.getElementById('erp-assistant');
 if(!root||root.hasAttribute('data-ai-drag-mounted'))return;
 const button=root.querySelector('.erp-ai-float'),panel=root.querySelector('#erp-ai-panel');
 if(!button||!panel)return;
 root.setAttribute('data-ai-drag-mounted','');
 const scope=root.getAttribute('data-drag-scope');
 const storageKey=/^[a-f0-9]{64}$/i.test(scope||'')?'bm.erp-assistant.position.v1.'+scope:null;
 const EDGE=8,GAP=10,THRESHOLD=7;
 let saved=null,drag=null,suppressUntil=0,frame=null;
 const finite=v=>typeof v==='number'&&Number.isFinite(v);
 const clamp=(value,min,max)=>Math.min(Math.max(value,min),Math.max(min,max));
 function readPosition(){
  if(!storageKey)return null;
  try{
   const value=JSON.parse(window.localStorage.getItem(storageKey));
   if(value&&value.v===1&&finite(value.x)&&finite(value.y)&&value.x>=0&&value.x<=1&&value.y>=0&&value.y<=1)
    return {x:value.x,y:value.y};
  }catch(_){}
  return null;
 }
 function persist(){
  if(!storageKey)return;
  try{
   if(saved)window.localStorage.setItem(storageKey,JSON.stringify({v:1,x:saved.x,y:saved.y}));
   else window.localStorage.removeItem(storageKey);
  }catch(_){}
 }
 function viewport(){
  const vv=window.visualViewport;
  if(vv&&finite(vv.width)&&finite(vv.height)&&vv.width>0&&vv.height>0)
   return {left:finite(vv.offsetLeft)?vv.offsetLeft:0,top:finite(vv.offsetTop)?vv.offsetTop:0,width:vv.width,height:vv.height};
  return {left:0,top:0,width:Math.max(1,window.innerWidth||document.documentElement.clientWidth),height:Math.max(1,window.innerHeight||document.documentElement.clientHeight)};
 }
 function iconBounds(view){
  const w=button.offsetWidth||button.getBoundingClientRect().width||46,
        h=button.offsetHeight||button.getBoundingClientRect().height||46;
  const ex=Math.min(EDGE,Math.max(0,(view.width-w)/2)),ey=Math.min(EDGE,Math.max(0,(view.height-h)/2));
  return {minX:view.left+ex,maxX:view.left+view.width-w-ex,minY:view.top+ey,maxY:view.top+view.height-h-ey,width:w,height:h};
 }
 function iconAt(x,y,b){
  return {x:clamp(x,b.minX,b.maxX),y:clamp(y,b.minY,b.maxY)};
 }
 function readIcon(view){
  const b=iconBounds(view),rect=button.getBoundingClientRect();
  return {...iconAt(rect.left,rect.top,b),width:b.width,height:b.height};
 }
 function clearPosition(el){
  for(const field of ['left','top','right','bottom','maxWidth','maxHeight'])el.style[field]='';
 }
 function placeIcon(x,y){
  button.style.left=x+'px';button.style.top=y+'px';button.style.right='auto';button.style.bottom='auto';
 }
 function fromPoint(x,y,view){
  const b=iconBounds(view),p=iconAt(x,y,b);
  // Store a fraction of the available travel, not device-specific pixels.
  // Resizing, orientation changes and on-screen keyboards do not overwrite it.
  saved={x:b.maxX>b.minX?(p.x-b.minX)/(b.maxX-b.minX):saved?.x??0,
         y:b.maxY>b.minY?(p.y-b.minY)/(b.maxY-b.minY):saved?.y??0};
 }
 function docked(view){
  if(root.getAttribute('data-ai-layout')!=='sidebar')return false;
  clearPosition(panel);panel.removeAttribute('data-ai-panel-positioned');
  // Desktop docks begin immediately below the same fixed navbar as the left
  // navigation, leaving it visible. On phones the chat takes the visual viewport.
  const shell=document.body.classList.contains('bm-capsule-shell');
  const desktop=shell&&(window.innerWidth||view.width)>=900;
  const bar=desktop?document.querySelector('.main-header.navbar'):null;
  const top=clamp(Math.max(view.top,bar?.getBoundingClientRect().bottom||0),view.top,view.top+view.height-1);
  panel.style.setProperty('--erp-ai-drawer-top',top+'px');
  panel.style.setProperty('--erp-ai-drawer-right',desktop?'0px':Math.max(0,(window.innerWidth||view.width)-view.left-view.width)+'px');
  panel.style.setProperty('--erp-ai-drawer-width',view.width+'px');
  panel.style.setProperty('--erp-ai-drawer-height',Math.max(1,view.top+view.height-top)+'px');
  return true;
 }
 function positionPanel(view,icon){
  if(panel.hidden||docked(view))return;
  const left=view.left+Math.min(EDGE,view.width/2),right=Math.max(left,view.left+view.width-EDGE),
        top=view.top+Math.min(EDGE,view.height/2),bottom=Math.max(top,view.top+view.height-EDGE);
  const fullWidth=Math.max(1,right-left),fullHeight=Math.max(1,bottom-top);
  // Measure under the viewport's overall constraint first, not the previous
  // side's height. This makes the next placement independent of prior drags.
  panel.style.maxWidth=fullWidth+'px';panel.style.maxHeight=fullHeight+'px';
  panel.style.right='auto';panel.style.bottom='auto';
  const width=Math.min(fullWidth,panel.offsetWidth||Math.min(372,fullWidth)),
        naturalHeight=Math.min(fullHeight,panel.offsetHeight||Math.min(520,fullHeight));
  const below=Math.max(0,bottom-icon.y-icon.height-GAP),above=Math.max(0,icon.y-GAP-top);
  const roomLeft=Math.max(0,icon.x-left-GAP),roomRight=Math.max(0,right-icon.x-icon.width-GAP);
  const alignX=icon.x+icon.width/2>view.left+view.width/2?icon.x+icon.width-width:icon.x;
  let x,y,limit;
  // Above/below when comfortable, then the unobstructed side on wide layouts.
  if(above>=naturalHeight||(below<naturalHeight&&above>=below&&above>=Math.min(300,fullHeight*.6))){
   x=alignX;limit=above;y=icon.y-GAP-Math.min(naturalHeight,limit);
  }else if(below>=naturalHeight||(below>=above&&below>=Math.min(300,fullHeight*.6))){
   x=alignX;limit=below;y=icon.y+icon.height+GAP;
  }else if(roomRight>=width||roomLeft>=width){
   x=roomRight>=width&&roomRight>=roomLeft?icon.x+icon.width+GAP:icon.x-GAP-width;
   y=icon.y+(icon.height-naturalHeight)/2;limit=fullHeight;
  }else if(Math.max(above,below)>=Math.min(230,fullHeight*.6)){
   x=alignX;
   if(above>=below){limit=above;y=icon.y-GAP-Math.min(naturalHeight,limit);}
   else{limit=below;y=icon.y+icon.height+GAP;}
  }else{
   // A cramped screen (e.g. phone keyboard open) may have no full-width
   // non-overlapping side. Keep the panel scrollable and the icon reachable.
   x=alignX;y=top;limit=fullHeight;
  }
  limit=clamp(limit,1,fullHeight);
  panel.style.maxHeight=limit+'px';
  const height=Math.min(limit,panel.offsetHeight||Math.min(naturalHeight,limit));
  panel.style.left=clamp(x,left,right-width)+'px';panel.style.top=clamp(y,top,bottom-height)+'px';
  panel.setAttribute('data-ai-panel-positioned','');
 }
 function layout(){
  if(root.hidden)return;
  const view=viewport(),b=iconBounds(view);
  if(saved){
   const p=iconAt(b.minX+(b.maxX-b.minX)*saved.x,b.minY+(b.maxY-b.minY)*saved.y,b);
   placeIcon(p.x,p.y);root.setAttribute('data-ai-moved','');
   positionPanel(view,{...p,width:b.width,height:b.height});
  }else{
   // Retain the ERP's original lower-right and modal-specific positions
   // unless that default would lie outside the actual visual viewport.
   root.removeAttribute('data-ai-moved');clearPosition(button);
   const rect=button.getBoundingClientRect(),p=iconAt(rect.left,rect.top,b);
   const clipped=Math.abs(p.x-rect.left)>1||Math.abs(p.y-rect.top)>1;
   if(clipped)placeIcon(p.x,p.y);
   clearPosition(panel);panel.removeAttribute('data-ai-panel-positioned');
   if(docked(view))return;
   if(!panel.hidden){
    const r=panel.getBoundingClientRect();
    if(clipped||r.left<view.left||r.top<view.top||r.right>view.left+view.width||r.bottom>view.top+view.height)
     positionPanel(view,{...p,width:b.width,height:b.height});
   }
  }
 }
 function schedule(){
  if(frame!==null)return;
  frame=window.requestAnimationFrame(()=>{frame=null;layout();});
 }
 function move(x,y){
  fromPoint(x,y,viewport());layout();
 }
 function start(e){
  if(drag||e.isPrimary===false||(e.button!==undefined&&e.button!==0)||root.hidden)return;
  suppressUntil=0;
  const icon=readIcon(viewport());
  drag={id:e.pointerId,startX:e.clientX,startY:e.clientY,x:icon.x,y:icon.y,moved:false};
  try{button.setPointerCapture?.(e.pointerId);}catch(_){}
 }
 function pointerMove(e){
  if(!drag||e.pointerId!==drag.id)return;
  if(e.pointerType==='mouse'&&e.buttons===0){finish(e);return;}
  const dx=e.clientX-drag.startX,dy=e.clientY-drag.startY;
  if(!drag.moved&&Math.hypot(dx,dy)<THRESHOLD)return;
  if(!drag.moved){drag.moved=true;root.setAttribute('data-ai-dragging','');}
  if(e.cancelable)e.preventDefault();
  // Coalesced frame work isn't needed for two CSS objects; synchronous
  // placement also means a pointerup persists the last visible location.
  move(drag.x+dx,drag.y+dy);
 }
 function finish(e){
  if(!drag||(e&&e.pointerId!==undefined&&e.pointerId!==drag.id))return;
  const previous=drag;drag=null;root.removeAttribute('data-ai-dragging');
  if(previous.moved){persist();suppressUntil=Date.now()+800;}
  try{if(button.hasPointerCapture?.(previous.id))button.releasePointerCapture(previous.id);}catch(_){}
 }
 function resized(){
  // A viewport change invalidates pointer coordinates (IME, rotation, zoom).
  // Finish the prior gesture once and ignore its stale pointer events.
  if(drag)finish();schedule();
 }
 function reset(){
  if(drag)finish();saved=null;persist();layout();
 }
 button.addEventListener('pointerdown',start);
 document.addEventListener('pointermove',pointerMove,{passive:false});
 document.addEventListener('pointerup',finish);
 document.addEventListener('pointercancel',finish);
 button.addEventListener('lostpointercapture',finish);
 window.addEventListener('blur',()=>finish());
 // This capture listener runs before the assistant's delegated click.
 // Keyboard activation and the next intentional pointerdown remain normal.
 button.addEventListener('click',e=>{
  const pointerClick=e.detail!==0||(typeof e.pointerType==='string'&&e.pointerType!=='');
  if(pointerClick&&Date.now()<suppressUntil){suppressUntil=0;e.preventDefault();e.stopImmediatePropagation();}
 },true);
 button.addEventListener('keydown',e=>{
  if(e.altKey||e.ctrlKey||e.metaKey)return;
  const delta={ArrowLeft:[-1,0],ArrowRight:[1,0],ArrowUp:[0,-1],ArrowDown:[0,1]}[e.key];
  if(e.key==='Home'){e.preventDefault();reset();return;}
  if(!delta)return;
  e.preventDefault();const p=readIcon(viewport()),step=e.shiftKey?40:12;
  move(p.x+delta[0]*step,p.y+delta[1]*step);persist();
 });
 window.addEventListener('resize',resized);
 window.visualViewport?.addEventListener('resize',resized);
 window.visualViewport?.addEventListener('scroll',resized);
 window.addEventListener('pageshow',schedule);
 if(window.MutationObserver){
  const observer=new MutationObserver(schedule);
  observer.observe(root,{attributes:true,attributeFilter:['hidden','data-ai-layout']});
  observer.observe(panel,{attributes:true,attributeFilter:['hidden']});
  // The assistant re-parents itself inside an ERP modal to preserve focus.
  // Relayout only on those actual DOM moves, not each chat log mutation.
  const parentObserver=new MutationObserver(records=>{
   if(records.some(r=>[...r.addedNodes,...r.removedNodes].includes(root)))schedule();
  });
  parentObserver.observe(document.body,{childList:true,subtree:true});
 }
 if(window.ResizeObserver){
  const observer=new ResizeObserver(schedule);observer.observe(panel);
  const nav=document.querySelector('.main-header.navbar');if(nav)observer.observe(nav);
 }
 saved=readPosition();schedule();
}
if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',mount,{once:true});
else mount();
})();
