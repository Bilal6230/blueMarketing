'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
let JSDOM;try{({JSDOM}=require('jsdom'));}catch(e){if(e.code!=='MODULE_NOT_FOUND')throw e;console.log('SKIP: optional jsdom dependency');process.exit(0);}
const root=path.resolve(__dirname,'../..'),read=p=>fs.readFileSync(path.join(root,p),'utf8');
let html=read('resources/views/admin/partials/erp-assistant.blade.php').split('<link rel=')[0];
html=html.replace(/\{\{ route\('([^']+)'(?:,\[\],false)?\) \}\}/g,(_,n)=>({
'erp-assistant.status':'/admin/erp-assistant/status','erp-assistant.command':'/admin/erp-assistant/command',
'erp-assistant.documents.upload':'/admin/erp-assistant/documents','erp-assistant.documents.preview':'/admin/erp-assistant/documents/preview',
'erp-assistant.documents.remove':'/admin/erp-assistant/documents/remove','employee-tasks.index':'/admin/employee-tasks',
'employee-task-recurrences.index':'/admin/employee-task-recurrences'}[n]||'/admin/test'));
const dom=new JSDOM('<meta name="csrf-token" content="fixture-token">'+html,{url:'https://fixture.invalid/admin/area',runScripts:'outside-only'}),w=dom.window;
w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));const $=w.jQuery;
const calls=[];const doc={id:'00000000-0000-4000-8000-000000000101',name:'<img src=x> Test.csv',parts:[{number:1,label:'Rows 1–10',bytes:50},{number:2,label:'Rows 11–20',bytes:50}]};
$.getJSON=()=>$.Deferred().resolve({enabled:true,name:'Robin',mode:'live',speech:'browser',project:1,remaining:50,documents:[]}).promise();
$.ajax=o=>{const d=$.Deferred();calls.push(o);setTimeout(()=>{
if(o.url.endsWith('/documents'))d.resolve({document:doc,documents:[doc],message:'Extracted. No record changed.'});
else if(o.url.endsWith('/preview'))d.resolve({label:'Rows 11–20',text:'<script>malicious file text</script>'});
else if(o.url.endsWith('/remove'))d.resolve({documents:[]});
else if(o.url.endsWith('/command'))d.resolve({message:'Prepared, please review.',cancel_review:true,remaining:49});
else d.reject({status:404});
},0);return d.promise();};
$.blueUiFeedback={outcome(){}};w.eval(read('public/js/erp-assistant.js'));
const wait=()=>new Promise(r=>setTimeout(r,50)),say=m=>{$('[data-ai-form] textarea').val(m);$('[data-ai-form]').trigger('submit');};
(async()=>{
 await wait();assert.equal(calls.length,0,'no idle AJAX added');
 $('[data-ai-toggle]').first().trigger('click');
 const file=new w.File(['Test'], 'Test.csv',{type:'text/csv'});
 Object.defineProperty($('[data-ai-file]')[0],'files',{value:[file],configurable:true});
 $('[data-ai-file]').trigger('change');await wait();
 assert.equal(calls.length,1);assert.equal(calls[0].data.get('document').name,'Test.csv');
 assert.equal($('[data-ai-documents]').prop('hidden'),false);
 assert.equal($('[data-ai-document-list] img').length,0);
 assert.equal($('[data-ai-doc-use]').prop('checked'),true);
 $('[data-ai-doc-part]').val('2').trigger('change');$('[data-ai-doc-preview]').filter('button').trigger('click');await wait();
 assert.equal(calls[1].data.part,'2');assert.equal($('pre[data-ai-document-preview] script').length,0);
 assert.match($('pre[data-ai-document-preview]').text(),/<script>malicious file text/);
 say('Use row 11 to prepare area');await wait();
 assert.deepEqual(JSON.parse(JSON.stringify(calls[2].data.document_refs)),[{id:doc.id,part:2}]);
 assert.equal(calls[2].data.review_draft,'');
 assert.equal($('[data-ai-doc-use]').prop('checked'),false,'document is not sent automatically on the next unrelated command');
 say('Open dashboard');await wait();assert.equal(calls[3].data.document_refs,undefined);
 $('[data-ai-doc-remove]').trigger('click');await wait();assert.equal(calls[4].data.id,doc.id);
 assert.equal($('[data-ai-documents]').prop('hidden'),true);
 console.log('Robin documents DOM: explicit upload, safe text preview, selected part only, no idle or subsequent hidden file transmission, removal.');
})().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>w.close());
