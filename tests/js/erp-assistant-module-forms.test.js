'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
let JSDOM;
try{({JSDOM}=require('jsdom'))}catch(e){console.log('SKIP: optional jsdom dependency');process.exit(0);}
const root=path.resolve(__dirname,'../..');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');
const script=read('public/js/erp-assistant-module-forms.js');
const feedback=read('public/js/blue-ui-feedback.js');
const tick=()=>new Promise(resolve=>setTimeout(resolve,10));
const jquery=read('public/template/admin/plugins/jquery/jquery.min.js');
function boot(html,url){
 const dom=new JSDOM(html,{url,runScripts:'outside-only',pretendToBeVisual:true});
 const w=dom.window;
 w.eval(jquery);
 let confirmationCount=0;w.Swal={fire:()=>{confirmationCount++;return Promise.resolve({isConfirmed:false});}};
 w.eval(feedback);w.eval(script);
 const $=w.jQuery;
 const trigger=(name,...args)=>{$(w.document).trigger(name,args);};
 const apply=async plan=>{const result={};trigger('erp:assistant:module-apply',plan,result);return await result.promise;};
 const preview=(id)=>{const result={};trigger('erp:assistant:module-preview',id,result,true);return result;};
 const submit=(id,snapshot)=>{const result={};trigger('erp:assistant:module-submit',id,snapshot,result);return result;};
 return {dom,w,$,trigger,apply,preview,submit,confirmations:()=>confirmationCount};
}
function field(name,label,type='text'){return {name,label,type};}
async function testProject(){
 // Use actual production Blade's add-project form controls, not a simulated
 // schema. Blade-only route/token/template text is resolved as test fixtures.
 const blade=read('resources/views/admin/projects/index.blade.php');
 const match=blade.match(/<form id="projectForm"[\s\S]*?<\/form>/);
 assert.ok(match);
 const formMarkup=match[0].replace("{{ route('project.store') }}",'/admin/project').replace('@csrf','<input type="hidden" name="_token" value="fixture-secret">');
 const e=boot('<form id="other"><input name="unrelated"></form><button id="projectAdd">Add</button><div id="projectEditor" class="modal" aria-hidden="true">'+formMarkup+'</div>','https://erp.invalid/admin/project');
 let opened=0,invoked=0,posted=0;const outcomes=[];
 const modal=e.w.document.getElementById('projectEditor'),form=e.w.document.getElementById('projectForm');
 e.w.document.getElementById('projectAdd').addEventListener('click',()=>{opened++;form.reset();modal.classList.add('show');modal.setAttribute('aria-hidden','false');});
 e.$(e.w.document).on('erp:assistant:module-result',(event,id,status,message)=>outcomes.push([id,status,message]));
 form.addEventListener('submit',ev=>{
  ev.preventDefault();invoked++;
  const options={title:'Create project?'};
  // Neither an ordinary global confirm nor a different action/form can
  // consume this assistant's exact scoped approval inside the event stack.
  e.$.blueUiFeedback.confirm(options);
  e.$.blueUiFeedback.confirmForm(e.w.document.getElementById('other'),options,'create-project');
  e.$.blueUiFeedback.confirmForm(form,options,'create-area');
  e.$.blueUiFeedback.confirmForm(form,options,'create-project').then(ok=>{
   if(!ok)return;
   posted++;
   modal.classList.remove('show');modal.setAttribute('aria-hidden','true');
   e.$(modal).trigger('hidden.bs.modal');e.trigger('erp:assistant:clear');
   e.$.blueUiFeedback.reportForm(form,'create-project','success','Project created.');
   e.$.blueUiFeedback.reportForm(form,'create-project','success','Replay must not report.');
  });
 });
 const plan={
  intent:'module_form',draft_id:'one',action_key:'create-project',url:'/admin/project',
  adapter:{mode:'create',open:'#projectAdd',form:'#projectForm',submit_url:'/admin/project',fields:{name:field('project','Project name'),address:field('address','Address'),active:field('is_active','Status','select')}},
  fields:{name:'QA New Project',address:'Testing address',active:'Active',id:99,_method:'DELETE'},
 };
 const prepared=await e.apply(plan);
 assert.equal(prepared.ok,true);assert.equal(prepared.modal,modal);assert.equal(opened,1);
 assert.equal(form.elements.project.value,'QA New Project');assert.equal(form.elements.address.value,'Testing address');
 assert.equal(form.elements.is_active.value,'1');assert.equal(form.elements.id.value,'');
 assert.equal(invoked,0,'opening/filling never submits');
 // Normal form confirmation, even while the assistant has prepared fields,
 // still goes through SweetAlert because no chat approval token was offered.
 assert.equal(await e.$.blueUiFeedback.confirmForm(form,{title:'Manual Save'},'create-project'),false);
 assert.equal(e.confirmations(),1);
 assert.equal(e.submit('one','forged').ok,undefined);
 let reviewed=e.preview('one');assert.equal(reviewed.ok,true);assert.match(reviewed.text,/QA New Project/);assert.doesNotMatch(reviewed.text,/fixture-secret/);
 form.elements.address.value='Changed since review';
 assert.equal(e.submit('one',reviewed.snapshot).changed,true);assert.equal(invoked,0);
 reviewed=e.preview('one');assert.equal(reviewed.ok,true);
 const applied=e.submit('one',reviewed.snapshot);
 assert.equal(applied.ok,true);assert.equal(applied.approval_consumed,true);assert.equal(invoked,1,'existing native form submit only after unchanged review');
 assert.equal(e.submit('one',reviewed.snapshot).ok,undefined,'same preview cannot execute twice');
 await tick();await tick();
 assert.equal(posted,1,'only exact current create approval was consumed');
 assert.equal(e.confirmations(),4,'manual + unrelated global, different form, different action still show confirmation');
 assert.deepEqual(outcomes,[['one','success','Project created.']],'actual existing-handler outcome survives modal close/reset and is emitted once');
 e.dom.window.close();
}
async function testAmbiguousAndManual(){
 const e=boot('<button id="new">new</button><div class="modal" id="editor" aria-hidden="true"><form id="editorForm"><input type="hidden" name="id" value=""><label>Name</label><input name="name" required><label>Category</label><select name="category" required><option value="">Choose</option><option value="2">Same label</option><option value="3">Same label</option><option value="42" data-code="MAT-0042">Unique material</option></select><button type="submit">Save</button></form></div>','https://erp.invalid/admin/stocks?definition=items');
 const modal=e.w.document.getElementById('editor'),form=e.w.document.getElementById('editorForm');
 e.w.document.getElementById('new').addEventListener('click',()=>{modal.classList.add('show');modal.setAttribute('aria-hidden','false');});
 let invoked=0,outcomes=[];e.$(e.w.document).on('erp:assistant:module-result',(event,id,status,message)=>outcomes.push([id,status,message]));
 form.addEventListener('submit',ev=>{ev.preventDefault();e.$.blueUiFeedback.confirmForm(form,{title:'Create stock item'},'create-item').then(ok=>{if(!ok)return;invoked++;e.$.blueUiFeedback.reportForm(form,'create-item','error','Server validation rejected the item.');});});
 const plan={intent:'module_form',draft_id:'two',action_key:'create-item',url:'/admin/stocks?definition=items',
  adapter:{mode:'create',open:'#new',form:'#editorForm',fields:{name:field('name','Name'),category:field('category','Category','select')}},
  fields:{name:'Test',category:'Same label'}};
 const result=await e.apply(plan);assert.equal(result.ok,true);assert.equal(result.ready,false);assert.equal(result.unresolved.length,1);
 assert.equal(form.elements.category.value,'','ambiguous label is not guessed');
 assert.match(e.preview('two').message,/unique loaded option/);
 plan.fields.category='42';
 await e.apply(plan);assert.equal(form.elements.category.value,'','raw internal ID is not selectable');
 plan.fields.category='MAT-0042';
 await e.apply(plan);assert.equal(form.elements.category.value,'42','exact displayed record code accepted');
 let preview=e.preview('two');assert.equal(preview.ok,true);assert.match(preview.text,/Unique material/);
 const applied=e.submit('two',preview.snapshot);assert.equal(applied.ok,true);assert.equal(applied.approval_consumed,true);
 await tick();await tick();assert.equal(invoked,1,'JS-only form uses actual handler and no raw ajax');
 assert.equal(e.confirmations(),0);assert.deepEqual(outcomes,[['two','error','Server validation rejected the item.']]);
 e.dom.window.close();
}
async function testPrepareOnlyAndGuards(){
 const e=boot('<button id="new">new</button><dialog id="dlg"><form id="entry" method="POST" action="/admin/voucher/create"><label>Notes</label><textarea name="notes" required></textarea><button type="submit">Save</button></form></dialog>','https://erp.invalid/admin/voucher');
 const dialog=e.w.document.getElementById('dlg'),form=e.w.document.getElementById('entry');
 let opens=0,submits=0;e.w.document.getElementById('new').addEventListener('click',()=>{opens++;dialog.setAttribute('open','');});
 form.addEventListener('submit',ev=>{ev.preventDefault();e.$.blueUiFeedback.confirmForm(form,{title:'Post voucher?'},'prepare-voucher').then(ok=>{if(ok)submits++;});});
 const plan={intent:'module_form',draft_id:'three',action_key:'prepare-voucher',url:'/admin/voucher',
  adapter:{mode:'create',open:'#new',form:'#entry',submit_url:'/admin/voucher/create',prepare_only:true,fields:{notes:field('notes','Notes','textarea')}},fields:{notes:'Reviewed note'}};
 const prepared=await e.apply(plan);assert.equal(prepared.ok,true);assert.equal(prepared.confirm,false);assert.equal(prepared.modal,dialog);assert.equal(form.elements.notes.value,'Reviewed note');
 assert.match(e.preview('three').message,/manual approval/);assert.match(e.submit('three','any').message,/existing Save/);assert.equal(submits,0);
 form.requestSubmit(form.querySelector('button[type=submit]'));await tick();assert.equal(e.confirmations(),1,'prepare-only manual Save still confirms');assert.equal(submits,0);
 const unrelated=await e.apply({...plan,draft_id:'four',url:'/admin/other'});assert.equal(unrelated.ok,false);assert.equal(opens,1);assert.equal(submits,0);
 e.dom.window.close();
}
(async()=>{await testProject();await testAmbiguousAndManual();await testPrepareOnlyAndGuards();console.log('ERP module forms: actual project controls, scoped one-shot approval, verified outcomes, exact options, stale/replayed approval, JS-only save, prepare-only dialog and route guards passed.');})().catch(e=>{console.error(e);process.exitCode=1;});
