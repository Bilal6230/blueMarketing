'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
let JSDOM;try{({JSDOM}=require('jsdom'));}catch(e){if(e.code!=='MODULE_NOT_FOUND')throw e;console.log('SKIP: optional jsdom dependency');process.exit(0);}
const root=path.resolve(__dirname,'../..'),read=p=>fs.readFileSync(path.join(root,p),'utf8');
const dom=new JSDOM('<div id="modal-edit" class="modal show"><form method="POST" action="/admin/plot"><input name="_method" type="hidden" value="PUT"><input type="hidden" name="id" value="42"><input name="amount" value="10"><input name="name" value="Plot 42"><button type="submit">Save</button></form></div>',{url:'https://fixture.invalid/admin/plot',runScripts:'outside-only',pretendToBeVisual:true}),w=dom.window;
w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));const $=w.jQuery;
w.eval(read('public/js/erp-assistant-module-forms.js'));
const plan={page:'module',intent:'module_form',draft_id:'selected-edit',action_key:'edit-current-plot',url:'/admin/plot',
 adapter:{mode:'edit_current',prepare_only:true,form:'#modal-edit form',identity_name:'id',request_method:'PUT',submit_url:'/admin/plot',fields:{rate:{name:'amount',type:'number',label:'Rate'}}},fields:{rate:'600000.00',id:'99'}};
function apply(p){const r={};$(w.document).trigger('erp:assistant:module-apply',[p,r]);return r.promise;}
let submits=0;$('#modal-edit form').on('submit',e=>{e.preventDefault();submits++;});
(async()=>{
 const result=await apply(plan);assert.equal(result.ok,true);assert.equal(result.confirm,false);assert.equal($('[name=amount]').val(),'600000.00');assert.equal($('[name=id]').val(),'42');assert.equal(submits,0);
 const submit={};$(w.document).trigger('erp:assistant:module-submit',['selected-edit','fake',submit]);assert.notEqual(submit.ok,true);assert.equal(submits,0);
 $('[name=id]').val('43');const changed=await apply({...plan,fields:{rate:'9'}});assert.equal(changed.ok,false);assert.equal($('[name=amount]').val(),'600000.00');
 $(w.document).trigger('erp:assistant:clear');$('[name=id]').val('');const blank=await apply(plan);assert.equal(blank.ok,false);
 $('[name=id]').val('42');$('[name=_method]').val('DELETE');const wrong=await apply(plan);assert.equal(wrong.ok,false);assert.equal(submits,0);
 console.log('Robin edit DOM: exact manually selected native record, protected identity, no submission, stale or wrong mode rejected.');
})().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>w.close());
