/* Optional jsdom: use actual Blade markup and pointer/click handlers. No network. */
'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
let JSDOM;try{({JSDOM}=require('jsdom'));}catch(e){if(e.code!=='MODULE_NOT_FOUND'||!e.message.includes("'jsdom'"))throw e;console.log('SKIP: ERP assistant drag test requires jsdom.');process.exit(0);}
const root=path.join(__dirname,'../..'),read=p=>fs.readFileSync(path.join(root,p),'utf8');
const svg=read('resources/views/admin/partials/erp-assistant-mascot.blade.php').replace(/\{\{--[\s\S]*?--\}\}/g,'');
const scope='ab'.repeat(32),otherScope='cd'.repeat(32),key='bm.erp-assistant.position.v1.'+scope;
const sharedStorage=new Map();
function fixture(userScope=scope){
 const markup=read('resources/views/admin/partials/erp-assistant.blade.php').split('<link rel=')[0]
  .replace(/@include\('admin\.partials\.erp-assistant-mascot'\)/g,svg)
  .replace(/data-drag-scope="[^"]+"/,'data-drag-scope="'+userScope+'"');
 const dom=new JSDOM('<div id="modal" class="modal"></div>'+markup,{url:'https://fixture.invalid/admin/dashboard',runScripts:'outside-only',pretendToBeVisual:true});
 const w=dom.window,doc=w.document,ai=doc.getElementById('erp-assistant'),button=ai.querySelector('.erp-ai-float'),panel=ai.querySelector('.erp-ai-panel');
 let vw=1024,vh=768,scrollX=0,scrollY=0,hasVisual=false,clicks=0,pointerCapture=null;
 Object.defineProperties(w,{innerWidth:{get:()=>vw,configurable:true},innerHeight:{get:()=>vh,configurable:true},
  visualViewport:{get:()=>hasVisual?visual:null,configurable:true},
  localStorage:{get:()=>({getItem:k=>sharedStorage.get(k)??null,setItem:(k,v)=>sharedStorage.set(k,v),removeItem:k=>sharedStorage.delete(k)}),configurable:true}
 });
 const visual=new w.EventTarget();Object.defineProperties(visual,{width:{get:()=>vw},height:{get:()=>vh},offsetLeft:{get:()=>scrollX},offsetTop:{get:()=>scrollY}});
 // Model actual fixed CSS defaults and inline placement; jsdom lacks layout.
 const valid=v=>v&&v!=='auto',num=v=>parseFloat(v)||0;
 function bounds(x,y,width,height){return {left:x,top:y,right:x+width,bottom:y+height,width,height};}
 Object.defineProperties(button,{offsetWidth:{get:()=>46},offsetHeight:{get:()=>46}});
 button.getBoundingClientRect=()=>bounds(valid(button.style.left)?num(button.style.left):vw-46-(vw<=600?10:18),
  valid(button.style.top)?num(button.style.top):vh-46-(ai.closest('.modal')?14:112),46,46);
 Object.defineProperties(panel,{
  offsetWidth:{get:()=>panel.hidden?0:Math.min(372,valid(panel.style.maxWidth)?num(panel.style.maxWidth):vw-32)},
  offsetHeight:{get:()=>panel.hidden?0:Math.min(520,valid(panel.style.maxHeight)?num(panel.style.maxHeight):vh-(ai.closest('.modal')?88:190))}
 });
 panel.getBoundingClientRect=()=>bounds(valid(panel.style.left)?num(panel.style.left):vw-panel.offsetWidth-16,
  valid(panel.style.top)?num(panel.style.top):vh-panel.offsetHeight-(ai.closest('.modal')?68:168),panel.offsetWidth,panel.offsetHeight);
 button.setPointerCapture=id=>{pointerCapture=id;};button.hasPointerCapture=id=>pointerCapture===id;
 button.releasePointerCapture=id=>{if(pointerCapture===id)pointerCapture=null;};
 // The existing task assistant's delegated click is represented here. Native
 // capture must stop it only after a drag, never on keyboard or simple click.
 ai.addEventListener('click',e=>{if(e.target.closest('[data-ai-toggle]')){clicks++;panel.hidden=!panel.hidden;button.setAttribute('aria-expanded',String(!panel.hidden));}});
 w.fetch=()=>{throw new Error('No fetch expected');};
 w.XMLHttpRequest=class{constructor(){throw new Error('No AJAX expected');}};
 w.eval(read('public/js/erp-assistant-drag.js'));
 function pointer(target,type,x,y,id=1,kind='mouse',primary=true){
  const e=new w.MouseEvent(type,{bubbles:true,cancelable:true,clientX:x,clientY:y,button:0,buttons:type==='pointermove'||type==='pointerdown'?1:0});
  Object.defineProperties(e,{pointerId:{value:id},pointerType:{value:kind},isPrimary:{value:primary}});
  target.dispatchEvent(e);return e;
 }
 function click(detail=1){button.dispatchEvent(new w.MouseEvent('click',{bubbles:true,cancelable:true,detail}));}
 function keyboard(key,shiftKey=false){button.dispatchEvent(new w.KeyboardEvent('keydown',{key,shiftKey,bubbles:true,cancelable:true}));}
 function resize(width,height,left=0,top=0,visualViewport=false){
  vw=width;vh=height;scrollX=left;scrollY=top;hasVisual=visualViewport;w.dispatchEvent(new w.Event('resize'));
 }
 function inside(){
  for(const el of panel.hidden?[button]:[button,panel]){
   const r=el.getBoundingClientRect();
   assert.ok(r.left>=scrollX-0.01&&r.top>=scrollY-0.01&&r.right<=scrollX+vw+.01&&r.bottom<=scrollY+vh+.01,JSON.stringify(r)+' outside '+vw+'x'+vh);
  }
 }
 const wait=()=>new Promise(r=>setTimeout(r,45));
 return {w,doc,ai,button,panel,pointer,click,keyboard,resize,inside,wait,clicks:()=>clicks,close:()=>w.close()};
}
(async()=>{
 const a=fixture();try{
  a.ai.hidden=false;await a.wait();
  assert.equal(a.ai.hasAttribute('data-ai-moved'),false);
  assert.equal(a.button.style.left,'');
  // Normal click and small pointer movement remain normal opens/closes.
  let b=a.button.getBoundingClientRect(),x=b.left+20,y=b.top+20;
  a.pointer(a.button,'pointerdown',x,y);a.pointer(a.doc,'pointermove',x+3,y+2);a.pointer(a.doc,'pointerup',x+3,y+2);a.click();
  assert.equal(a.clicks(),1);assert.equal(a.panel.hidden,false);
  await a.wait();a.inside();
  // Drag above/left; clamp, persist and suppress only that gesture's click.
  a.pointer(a.button,'pointerdown',x,y);a.pointer(a.doc,'pointermove',-400,-400);a.pointer(a.doc,'pointerup',-400,-400);a.click();
  assert.equal(a.clicks(),1);assert.equal(a.ai.hasAttribute('data-ai-moved'),true);
  assert.equal(a.button.style.left,'8px');assert.equal(a.button.style.top,'8px');
  assert.equal(a.panel.hasAttribute('data-ai-panel-positioned'),true);
  a.inside();assert.deepEqual(JSON.parse(sharedStorage.get(key)),{v:1,x:0,y:0});
  // Next genuine pointer click, and keyboard click, work even just after drag.
  a.pointer(a.button,'pointerdown',20,20);a.pointer(a.doc,'pointerup',20,20);a.click();
  assert.equal(a.clicks(),2);assert.equal(a.panel.hidden,true);
  a.click(0);assert.equal(a.clicks(),3);assert.equal(a.panel.hidden,false);
  // Keyboard move, larger step and bounds.
  a.keyboard('ArrowRight');a.keyboard('ArrowDown',true);
  assert.equal(a.button.style.left,'20px');assert.equal(a.button.style.top,'48px');
  // Touch gesture + different pointer id + cancellation cannot leave stale drag.
  a.pointer(a.button,'pointerdown',40,60,5,'touch');
  a.pointer(a.doc,'pointermove',1000,700,6,'touch',false);
  assert.equal(a.button.style.left,'20px');
  a.pointer(a.doc,'pointermove',1400,1400,5,'touch');
  a.pointer(a.doc,'pointercancel',1400,1400,5,'touch');
  a.pointer(a.doc,'pointermove',0,0,5,'touch');
  assert.equal(a.ai.hasAttribute('data-ai-dragging'),false);a.inside();
  assert.deepEqual(JSON.parse(sharedStorage.get(key)),{v:1,x:1,y:1});
  // Viewport/keyboard changes keep the fractional preference and box visible.
  a.resize(360,260,25,110,true);await a.wait();
  a.inside();assert.deepEqual(JSON.parse(sharedStorage.get(key)),{v:1,x:1,y:1});
  a.resize(390,844,0,0,false);await a.wait();a.inside();
  assert.equal(a.button.style.left,'336px');assert.equal(a.button.style.top,'790px');
  // Modal relocation preserves the open panel, the icon and its stored state.
  a.doc.getElementById('modal').append(a.ai);await a.wait();a.inside();
  assert.equal(a.button.style.left,'336px');assert.equal(a.panel.hidden,false);
  // Reset stays per-user and doesn't persist another scope's location.
  const second=fixture();try{second.ai.hidden=false;await second.wait();assert.equal(second.button.style.left,'970px');second.inside();}finally{second.close();}
  const other=fixture(otherScope);try{other.ai.hidden=false;await other.wait();assert.equal(other.ai.hasAttribute('data-ai-moved'),false);}finally{other.close();}
  a.keyboard('Home');assert.equal(a.ai.hasAttribute('data-ai-moved'),false);assert.equal(sharedStorage.has(key),false);
  assert.equal(a.button.style.left,'');a.inside();
 }finally{a.close();}
 console.log('ERP assistant drag: actual Blade toggle/pointer capture, touch cancellation, keyboard, per-user persistence, viewport and modal anchors passed; no requests.');
})().catch(e=>{console.error(e);process.exitCode=1;});
