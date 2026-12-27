/* Integrated global widget + actual Area create editor contract. No network or live provider. */
'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
let JSDOM;try{({JSDOM}=require('jsdom'));}catch(e){if(e.code!=='MODULE_NOT_FOUND'||!e.message.includes("'jsdom'"))throw e;console.log('SKIP: optional ERP global assistant DOM test requires jsdom.');process.exit(0);}
const root=path.join(__dirname,'../..'),read=p=>fs.readFileSync(path.join(root,p),'utf8');
const area=read('resources/views/admin/area/index.blade.php');
let editor=area.slice(area.indexOf('<div class="modal fade bm-area-editor" id="areaEditor"'),area.indexOf('<div class="modal fade bm-area-editor" id="areaDeleteModal"'));
editor=editor.replace("{{ route('area.store') }}",'/admin/area').replace('@csrf','<input type="hidden" name="_token" value="fixture-token">');
let assistant=read('resources/views/admin/partials/erp-assistant.blade.php').split('<link rel=')[0];
for(const [name,url] of Object.entries({'erp-assistant.status':'/admin/erp-assistant/status','erp-assistant.command':'/admin/erp-assistant/command','erp-assistant.audio':'/admin/erp-assistant/audio','erp-assistant.normalize':'/admin/erp-assistant/normalize'}))assistant=assistant.replace("{{ route('"+name+"') }}",url);
assistant=assistant.replace("{{ route('employee-tasks.index',[],false) }}",'/admin/employee-tasks').replace("{{ route('employee-task-recurrences.index',[],false) }}",'/admin/employee-task-recurrences').replaceAll("@include('admin.partials.erp-assistant-mascot')",read('resources/views/admin/partials/erp-assistant-mascot.blade.php'));
const dom=new JSDOM('<meta name="csrf-token" content="fixture-token"><button id="areaAdd">New Area</button>'+editor+assistant,{url:'https://fixture.invalid/admin/area',runScripts:'outside-only'}),w=dom.window;
w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));const $=w.jQuery;
$.fn.modal=function(command){if(command==='show')this.addClass('show').attr('aria-hidden','false').trigger('shown.bs.modal');if(command==='hide')this.removeClass('show').attr('aria-hidden','true').trigger('hidden.bs.modal');return this;};
let popups=[],posts=[],commands=[];
w.Swal={fire(options){popups.push(options);return Promise.resolve({isConfirmed:false});}};
w.toastr={error(){},success(){}};
$.getJSON=()=>$.Deferred().resolve({enabled:true,name:'Robin',mode:'live',speech:'browser',project:1,task_access:false,remaining:80}).promise();
const plan={intent:'module_form',page:'module',operation:'module_form',navigate:true,url:'/admin/area',draft_id:'area-draft',action_key:'create-area',ready:true,
 adapter:{mode:'create',open:'#areaAdd',form:'#areaForm',submit_url:'/admin/area',prepare_only:false,
 fields:{name:{name:'name',label:'Area Name',type:'text',required:true},status:{name:'is_active',label:'Status',type:'select',required:false}}},
 fields:{name:'North District',status:'Active'}};
$.ajax=function(o){
 const d=$.Deferred();
 if(o.url==='/admin/erp-assistant/command'){
  const m=o.data.message;commands.push(m);
  setTimeout(()=>{
   if(m==='Test quota'){d.reject({status:429,responseJSON:{message:'Provider rate limit reached'},getResponseHeader(name){return {'Retry-After':'45','X-Assistant-Remaining':'79','X-Assistant-Provider-Limit':'text','X-Assistant-Provider-Remaining-Requests':'71','X-Assistant-Provider-Remaining-Tokens':'0'}[name]??null;}});return;}
   if(m==='Open users'){d.reject({status:403,responseJSON:{message:'You do not have permission to open Users.'}});return;}
   if(m==='Create area'){d.resolve({message:'Opening authorized Create Area form',plan:{...plan,ready:false,fields:{}}});return;}
   if(m==='Area ka naam North District hai'){d.resolve({message:'Review the actual fields',plan});return;}
   if(m==='Is form ko save karo'){assert.equal(o.data.review_draft,'area-draft');d.resolve({message:'Applying your approval',submit_draft_id:'area-draft'});return;}
   if(m==='reset'){d.resolve({message:'Draft cleared',reset:true});return;}
   d.reject({status:400,responseJSON:{message:'Unexpected test command'}});
  },0);
 }else if(o.url==='/admin/area'&&o.type==='POST'){posts.push(o);setTimeout(()=>d.resolve({status:'success',message:'Area created successfully.'}),0);}
 else setTimeout(()=>d.reject({status:404}),0);
 return d.promise();
};
// Use the existing form's own validation and create/save flow (actual markup and
// exact expected action; the confirmation helper remains one-shot and scoped).
$('#areaAdd').on('click',()=>{$('#areaForm')[0].reset();$('#areaEditor').modal('show');});
$('#areaForm').on('submit',function(e){e.preventDefault();const form=this;if(!$.blueUiFeedback.validate($(form)))return;
 $.blueUiFeedback.confirmForm($(form),{title:'Confirm save',text:'Save this area?',confirmText:'Save'},'create-area').then(ok=>{
  if(!ok)return;
  $.ajax({url:'/admin/area',type:'POST',data:$(form).serialize(),dataType:'json'}).done(r=>{
   $('#areaEditor').modal('hide');$.blueUiFeedback.reportForm($(form),'create-area','success',r.message);
  });
 });
});
for(const file of ['blue-validation-feedback.js','blue-ui-feedback.js','erp-assistant-mascot.js','erp-assistant-module-forms.js','erp-assistant.js'])w.eval(read('public/js/'+file));
const wait=()=>new Promise(r=>setTimeout(r,100));function say(m){$('[data-ai-form] textarea').val(m);$('[data-ai-form]').trigger('submit');}
(async()=>{
 await wait();assert.equal($('#erp-assistant').prop('hidden'),false);assert.equal($('[data-ai-task-examples]').prop('hidden'),true);
 $('[data-ai-toggle]').first().trigger('click');say('Test quota');await wait();
 assert.match($('[data-ai-state]').text(),/ERP daily allowance: 79/);
 assert.match($('[data-ai-state]').text(),/AI model limited/);
 assert.match($('[data-ai-state]').text(),/71 requests \/ 0 tokens/);
 assert.equal($('[data-ai-form] textarea').val(),'Test quota');
 say('Open users');await wait();assert.match($('[data-ai-messages]').text(),/You do not have permission/);
 assert.equal($('#erp-assistant').attr('data-ai-expression'),'error');
 say('Create area');await wait();await wait();assert.equal($('#areaEditor').hasClass('show'),true);
 assert.equal($('#erp-assistant').closest('#areaEditor').length,1);assert.equal(posts.length,0);
 say('Area ka naam North District hai');await wait();await wait();assert.equal($('#areaName').val(),'North District');
 assert.match($('[data-ai-messages]').text(),/Please review these actual form values/);assert.equal(posts.length,0);
 say('Is form ko save karo');await wait();await wait();assert.equal(posts.length,1);
 assert.equal(new URLSearchParams(posts[0].data).get('name'),'North District');
 assert.equal(popups.filter(p=>p.title==='Confirm save').length,0);
 assert.match($('[data-ai-messages]').text(),/Area created successfully/);
 assert.equal($('#erp-assistant').parent()[0],w.document.body);
 assert.equal($('#erp-assistant').attr('data-ai-expression'),'success');assert.ok(commands.includes('reset'));
 console.log('Global Robin DOM: denied module permission, actual Area editor, chat-confirmed existing native save, verified result and expressions passed.');
})().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>w.close());
