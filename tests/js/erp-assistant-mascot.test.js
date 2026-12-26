/* Decorative-only assistant mascot state regression; optional jsdom is test-only. */
'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
let JSDOM;try{({JSDOM}=require('jsdom'));}catch(e){if(e.code!=='MODULE_NOT_FOUND'||!e.message.includes("'jsdom'"))throw e;console.log('SKIP: ERP assistant mascot DOM test requires jsdom.');process.exit(0);}
const root=path.join(__dirname,'../..'),read=p=>fs.readFileSync(path.join(root,p),'utf8');
const markup=read('resources/views/admin/partials/erp-assistant-mascot.blade.php').replace(/\{\{--[\s\S]*?--\}\}/g,'');
const css=read('public/css/erp-assistant-mascot.css');
const assistant='<div id="erp-assistant"><button class="erp-ai-float" aria-label="Open ERP AI assistant">'+markup+'</button><span class="erp-ai-avatar">'+markup+'</span></div>';
const dom=new JSDOM('<div id="modal"></div>'+assistant,{url:'https://fixture.invalid/admin/dashboard',runScripts:'outside-only',pretendToBeVisual:true}),w=dom.window;
w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));
const $=w.jQuery,nativeSet=w.setTimeout.bind(w),nativeClear=w.clearTimeout.bind(w),pending=new Map();
let token=100000;
w.setTimeout=(fn,ms,...args)=>{
 if(ms!==2700)return nativeSet(fn,ms,...args);
 const timer=++token;pending.set(timer,()=>fn(...args));return timer;
};
w.clearTimeout=t=>{if(!pending.delete(t))nativeClear(t);};
let hidden=false;Object.defineProperty(w.document,'hidden',{configurable:true,get:()=>hidden});
$.ajax=()=>{throw new Error('Mascot must never issue AJAX');};
w.fetch=()=>{throw new Error('Mascot must never issue fetch');};
w.eval(read('public/js/erp-assistant-mascot.js'));
const expression=(state,force)=>$(w.document).trigger('erp:assistant:expression',[state,force]);
function stateIs(state){
 assert.equal($('#erp-assistant').attr('data-ai-expression'),state);
 assert.deepEqual(Array.from(w.document.querySelectorAll('[data-ai-mascot]'),el=>el.getAttribute('data-ai-expression')),[state,state]);
}
function flushTransient(){
 assert.equal(pending.size,1);
 const [id,fn]=[...pending][0];pending.delete(id);fn();
}
function lum(c){const rgb=c.slice(1).match(/../g).map(x=>parseInt(x,16)/255).map(x=>x<=.04045?x/12.92:((x+.055)/1.055)**2.4);return .2126*rgb[0]+.7152*rgb[1]+.0722*rgb[2];}
function contrast(a,b){const pair=[lum(a),lum(b)].sort((x,y)=>y-x);return(pair[0]+.05)/(pair[1]+.05);}
(async()=>{
 await new Promise(resolve=>setTimeout(resolve,30));
 stateIs('idle');assert.equal(pending.size,0);
 assert.equal($('[data-ai-mascot][aria-hidden="true"][focusable="false"]').length,2);
 assert.equal($('[data-ai-mascot] [id], [data-ai-mascot] [href], [data-ai-mascot] image').length,0);
 expression('listening');stateIs('listening');assert.equal(pending.size,0);
 expression('thinking');stateIs('thinking');assert.equal(pending.size,0);
 expression('success');stateIs('success');
 expression('idle');stateIs('success');assert.equal(pending.size,1);
 flushTransient();stateIs('idle');
 expression('error');stateIs('error');
 expression('idle');stateIs('error');
 expression('thinking');stateIs('thinking');assert.equal(pending.size,0);
 expression('error');expression('success');stateIs('success');assert.equal(pending.size,1);
 expression('unknown');stateIs('success');
 flushTransient();stateIs('idle');
 expression('error');expression('idle',true);stateIs('idle');assert.equal(pending.size,0);
 $('#erp-assistant').appendTo('#modal');expression('listening');stateIs('listening');
 hidden=true;$(w.document).trigger('visibilitychange');
 assert.equal($('#erp-assistant').is('[data-ai-paused]'),true);
 hidden=false;$(w.document).trigger('visibilitychange');
 assert.equal($('#erp-assistant').is('[data-ai-paused]'),false);
 expression('error');$(w).trigger('pagehide');stateIs('idle');assert.equal(pending.size,0);
 assert.match(css,/@media\(prefers-reduced-motion:reduce\)/);
 assert.match(css,/ram-look-around/);
 assert.match(css,/ram-blink/);
 // Shape/foreground contrast stays above the WCAG graphical-object 3:1 threshold.
 for(const [a,b] of [['#d9f9ff','#153657'],['#ddfff0','#13543f'],['#ffffff','#733b36'],['#ffffff','#a82b35'],['#ffffff','#0f6e54'],['#245584','#eaf5ff']])
  assert.ok(contrast(a,b)>=3, a+' / '+b);
 console.log('ERP assistant mascot: dual-icon lifecycle, transient outcomes, reduced motion, no requests and contrast verified.');
})().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>w.close());
