/* Both presentation modes share one actual widget; no network on mode changes. */
'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
let JSDOM;try{({JSDOM}=require('jsdom'));}catch(e){if(e.code!=='MODULE_NOT_FOUND'||!e.message.includes("'jsdom'"))throw e;console.log('SKIP: sidebar DOM test requires jsdom.');process.exit(0);}
const repo=path.join(__dirname,'../..'),read=p=>fs.readFileSync(path.join(repo,p),'utf8');
const scope='ab'.repeat(32);
const markup=read('resources/views/admin/partials/erp-assistant.blade.php').split('<link rel=')[0]
 .replace(/data-drag-scope="[^"]+"/,'data-drag-scope="'+scope+'"')
 .replace(/@include\('admin\.partials\.erp-assistant-mascot'\)/g,read('resources/views/admin/partials/erp-assistant-mascot.blade.php'));
const dom=new JSDOM('<meta name="csrf-token" content="test"><body class="bm-capsule-shell bm-capsule-expanded"><div class="wrapper"><nav class="main-header navbar"></nav><div class="main-content page-content">Page</div><footer class="main-footer">Footer</footer></div><div class="modal" id="bm-task-editor"></div>'+markup+'</body>',{url:'https://fixture.invalid/admin/dashboard',runScripts:'outside-only',pretendToBeVisual:true});
const w=dom.window,doc=w.document;w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));const $=w.jQuery;
let statusCalls=0,commands=0,stopCalls=0,allowed=true,reduced=false;
let width=1280,height=800,navBottom=64;
Object.defineProperties(w,{innerWidth:{get:()=>width,configurable:true},innerHeight:{get:()=>height,configurable:true}});
doc.querySelector('.main-header').getBoundingClientRect=()=>({bottom:navBottom});
w.matchMedia=()=>({matches:reduced});
$.getJSON=()=>{statusCalls++;return $.Deferred().resolve({enabled:allowed,name:'Atlas',mode:'mock',project:1,remaining:80,documents:[{id:'sample',name:'sample.pdf',parts:[{number:1,label:'Page 1'},{number:2,label:'Page 2'}]}]}).promise();};
$.ajax=()=>{commands++;throw new Error('Mode changes must not request provider/server');};
w.ErpAssistantVoice=()=>({stop(){stopCalls++;},restore(){},observe(){return 'en';},resume(){},language:'en'});
for(const file of ['erp-assistant-drag.js','erp-assistant.js'])w.eval(read('public/js/'+file));
const wait=(ms=70)=>new Promise(r=>setTimeout(r,ms));
(async()=>{
 await wait();const root=$('#erp-assistant'),panel=$('#erp-ai-panel'),bubble=$('.erp-ai-float'),side=$('[data-ai-sidebar]'),switcher=$('[data-ai-layout-switch]');
 assert.equal(root.prop('hidden'),false);assert.equal(panel.prop('hidden'),true);
 assert.equal(doc.body.classList.contains('erp-ai-layout-ready'),true);
 assert.equal(doc.body.classList.contains('erp-ai-docked'),false);
 assert.equal(panel.find('[data-ai-notice],[data-ai-task-examples],.erp-ai-footer,[data-ai-example="Open dashboard"]').length,0);
 assert.equal(panel.find('[data-ai-choice]').length,1);
 assert.equal(panel.find('[data-ai-state]').closest('.erp-ai-header').length,1);
 assert.equal(panel.find('[data-ai-state]').is('[data-ai-quiet]'),true);
 panel.find('[data-ai-state]').text('Listening… say a complete command.');await wait();
 assert.equal(panel.find('[data-ai-state]').is('[data-ai-quiet]'),false);
 panel.find('[data-ai-state]').text('Voice session off.');await wait();
 assert.equal(panel.find('[data-ai-state]').is('[data-ai-quiet]'),true);
 const css=read('public/css/erp-assistant.css');
 assert.match(css,/> \.wrapper\{\s*box-sizing:border-box;padding-right:var\(--bm-ai-right-reserve\)/);
 assert.match(css,/\.erp-ai-docked\{--bm-ai-right-reserve:var\(--bm-ai-side-width\)\}/);
 assert.match(css,/\.erp-ai-header\{padding:6px 10px/);
 assert.equal(side.attr('aria-label'),'Open Atlas sidebar');
 bubble.trigger('click');assert.equal(root.attr('data-ai-layout'),'floating');assert.equal(panel.prop('hidden'),false);assert.equal(bubble.attr('aria-expanded'),'true');
 const input=$('[data-ai-form] textarea')[0],messages=$('[data-ai-messages]')[0];input.value='Draft text';const count=messages.childElementCount;
 const checked=$('[data-ai-doc-use]').prop('checked',true)[0],part=$('[data-ai-doc-part]').val('2')[0];
 let stopBefore=stopCalls;switcher.trigger('click');await wait();
 assert.equal(root.attr('data-ai-layout'),'sidebar');
 assert.equal(doc.body.classList.contains('erp-ai-docked'),true);
 assert.equal(doc.body.classList.contains('bm-capsule-expanded'),true);
 assert.equal(panel[0].style.getPropertyValue('--erp-ai-drawer-top'),'64px');
 assert.equal(panel[0].style.getPropertyValue('--erp-ai-drawer-height'),'736px');
 navBottom=82;w.dispatchEvent(new w.Event('resize'));await wait();
 assert.equal(panel[0].style.getPropertyValue('--erp-ai-drawer-top'),'82px');
 assert.equal(panel[0].style.getPropertyValue('--erp-ai-drawer-height'),'718px');
 assert.equal(switcher.attr('aria-pressed'),'true');assert.equal(side.attr('aria-expanded'),'true');assert.equal(side.prop('hidden'),true);
 assert.equal($('[data-ai-form] textarea')[0],input);assert.equal(input.value,'Draft text');assert.equal(messages.childElementCount,count);assert.equal(stopCalls,stopBefore);
 assert.equal($('[data-ai-doc-use]')[0],checked);assert.equal(checked.checked,true);assert.equal(part.value,'2');
 assert.equal(panel[0].style.left,'');assert.equal(panel[0].style.top,'');assert.equal(panel[0].hasAttribute('data-ai-panel-positioned'),false);
 // Resize under a mobile keyboard: the dock uses the actual visual viewport.
 width=360;height=500;const vv=new w.EventTarget();Object.assign(vv,{width:360,height:380,offsetLeft:15,offsetTop:80});
 Object.defineProperty(w,'visualViewport',{get:()=>vv,configurable:true});w.dispatchEvent(new w.Event('resize'));await wait();
 assert.equal(panel[0].style.getPropertyValue('--erp-ai-drawer-height'),'380px');assert.equal(panel[0].style.getPropertyValue('--erp-ai-drawer-top'),'80px');
 // Existing modal focus bridge keeps the same widget in either mode.
 $('#bm-task-editor').trigger('shown.bs.modal');assert.equal(root.parent()[0],$('#bm-task-editor')[0]);$('#bm-task-editor').trigger('hidden.bs.modal');assert.equal(root.parent()[0],doc.body);
 switcher.trigger('click');assert.equal(doc.body.classList.contains('erp-ai-docked'),false);assert.equal(root.attr('data-ai-layout'),'floating');assert.equal(bubble.attr('aria-expanded'),'true');assert.equal(side.prop('hidden'),false);assert.equal(input.value,'Draft text');assert.equal(stopCalls,stopBefore);
 side.trigger('click');assert.equal(root.attr('data-ai-layout'),'sidebar');assert.equal(stopCalls,stopBefore);
 // Close immediately stops voice and makes the outgoing drawer inert.
 panel.find('[data-ai-toggle]').trigger('click');assert.equal(doc.body.classList.contains('erp-ai-docked'),false);assert.equal(panel.attr('data-ai-closing'),'');assert.equal(panel.attr('inert'),'');assert.equal(panel.attr('aria-hidden'),'true');assert.equal(side.prop('hidden'),false);assert.equal(stopCalls,stopBefore+1);
 // Rapid reopening cancels the old timer, so it cannot hide the newly-open panel.
 side.trigger('click');await wait(510);assert.equal(panel.prop('hidden'),false);assert.equal(panel.attr('inert'),undefined);
 panel.find('[data-ai-toggle]').trigger('click');await wait(510);assert.equal(panel.prop('hidden'),true);
 assert.equal(w.sessionStorage.getItem('bm.erp-assistant.layout.v1.'+scope),'sidebar');
 bubble.trigger('click');assert.equal(root.attr('data-ai-layout'),'floating');
 side.trigger('click');reduced=true;panel.find('[data-ai-toggle]').trigger('click');assert.equal(panel.prop('hidden'),true);
 side.trigger('click');allowed=false;$(doc).trigger('erp:assistant:reload');await wait();
 assert.equal(root.prop('hidden'),true);assert.equal(panel.prop('hidden'),true);assert.equal(doc.body.classList.contains('erp-ai-docked'),false);assert.equal(doc.body.classList.contains('erp-ai-layout-ready'),false);assert.equal(commands,0);assert.equal(statusCalls,2);
 console.log('Robin sidebar DOM: dual launchers, shared state, mobile viewport, modal reparenting, animation close/reopen, reduced motion and revoked access; no extra requests.');
})().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>w.close());
