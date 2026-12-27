/* Browser-event regression using actual Blade editor markup and shared task save handler.
 * Optional jsdom is test-only; no application dependency or live AI requests. */
'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
let JSDOM;try{({JSDOM}=require('jsdom'));}catch(e){if(e.code!=='MODULE_NOT_FOUND'||!e.message.includes("'jsdom'"))throw e;console.log('SKIP: optional ERP assistant DOM test requires jsdom.');process.exit(0);}
const root=path.join(__dirname,'../..'),read=p=>fs.readFileSync(path.join(root,p),'utf8');
const blade=read('resources/views/admin/employee-tasks/index.blade.php');
let editor=blade.slice(blade.indexOf('<div class="modal fade bm-task-editor" id="bm-task-editor"'),blade.indexOf('<div class="modal fade bm-task-editor" id="bm-task-view"'));
editor=editor.replace("{{ route('employee-tasks.store') }}",'/admin/employee-tasks').replace('@csrf','<input type="hidden" name="_token" value="fixture-token">')
 .replace(/@foreach\(\$employees as \$employee\)[\s\S]*?@endforeach/,'<option value="11">QA Sales Officer (QA-01)</option>')
 .replace(/@foreach\(\['low','medium','high','urgent'\] as \$priority\)[\s\S]*?@endforeach/,'<option value="low">Low</option><option value="medium" selected>Medium</option><option value="high">High</option><option value="urgent">Urgent</option>')
 .replace(/@foreach\(\$canUpdate[^]*?@endforeach/,'<option value="new">New</option><option value="completed">Completed</option>');
let assistant=read('resources/views/admin/partials/erp-assistant.blade.php').split('<link rel=')[0];
for(const [name,url] of Object.entries({'erp-assistant.status':'/admin/erp-assistant/status','erp-assistant.command':'/admin/erp-assistant/command','erp-assistant.audio':'/admin/erp-assistant/audio','erp-assistant.normalize':'/admin/erp-assistant/normalize'}))assistant=assistant.replace("{{ route('"+name+"') }}",url);
assistant=assistant.replace("{{ route('employee-tasks.index',[],false) }}",'/admin/employee-tasks').replace("{{ route('employee-task-recurrences.index',[],false) }}",'/admin/employee-task-recurrences');
const shell='<div class="bm-task-page bm-standard-task-page" data-store-url="/admin/employee-tasks" data-create-label="New Employee Task" data-edit-label="Edit Employee Task"><button data-task-add type="button">New Task</button><div class="bm-task-shell"><div class="bm-task-table-scroll"><table><thead><tr><th>#</th><th>Task</th><th>Actions</th></tr></thead><tbody><tr><td colspan="3">No tasks</td></tr></tbody></table></div></div></div>';
const dom=new JSDOM('<meta name="csrf-token" content="fixture-token">'+shell+editor+assistant,{url:'https://fixture.invalid/admin/employee-tasks',runScripts:'outside-only'}),w=dom.window;
w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));const $=w.jQuery;
$.fn.modal=function(command){if(command==='show')this.addClass('show').trigger('shown.bs.modal');if(command==='hide')this.removeClass('show').trigger('hidden.bs.modal');return this;};
$.blueActionMenu={enhance(){},close(){}};
$.blueMultiDirectory={mount(){return {allRows:()=>[],replace(){}};}};
$.blueTableSkeleton={begin(){return ()=>{};}};
let revoked=false,spokenOnce=false,popups=[],resolvePopup,posts=[],commands=[],errors=[],normalized=[];
w.SpeechRecognition=class { start(){if(spokenOnce)return;spokenOnce=true;setTimeout(()=>{this.onresult?.({results:[[{transcript:'टास्क मैनेजमेंट openguru'}]]});this.onend?.();},0);} stop(){} abort(){} };
w.Swal={fire(options){popups.push(options);return new Promise(resolve=>resolvePopup=resolve);}};
w.toastr={error:m=>errors.push(m),success(){}};
$.getJSON=function(){return $.Deferred().resolve({enabled:true,name:'Robin',mode:'mock',speech:'browser',project:1,remaining:null}).promise();};
const resultPlan={intent:'create_task',page:'tasks',url:'/admin/employee-tasks',navigate:true,operation:'create_task',draft_id:'draft-1',ready:true,fields:{employee_profile_id:'11',title:'Testing <b>literal</b>',priority:'medium',start_date:'2026-12-26',due_date:'2026-12-27',description:'testing',_method:'DELETE',url:'https://evil.invalid'}};
const incompletePlan={...resultPlan,ready:false,fields:{...resultPlan.fields}};
delete incompletePlan.fields.employee_profile_id;
$.ajax=function(o){
 const d=$.Deferred();
 if(o.url==='/admin/erp-assistant/command'){
  commands.push(o.data.message);
  if(revoked){setTimeout(()=>d.reject({status:403,responseJSON:{message:'Assistant is disabled or your Robin access is inactive.'}}),0);return d.promise();}
  const m=o.data.message;
  let response=m==='reset'?{message:'Draft cleared',reset:true}:m==='Create a task'?{message:'Which task do you want to create: Simple or Scheduled?',plan:{intent:'create_choice',navigate:true,url:'/admin/employee-tasks',draft_id:'draft-1',operation:null}}:m==='Simple'?{message:'Please provide employee',plan:incompletePlan}:m==='QA Sales Officer'?{message:'Form is ready',plan:resultPlan}:m==='Abhi save nahi karna'?{message:'Submission cancelled',cancel_review:true}:['Save karo us ko.','Is task ko save karo.','Ab task ko submit kar do','Meri taraf se final kar dein','Confirm.'].includes(m)?{message:'Review or submit', [o.data.review_draft?'submit_draft_id':'review_draft_id']:'draft-1'}:{message:'Form is ready',plan:resultPlan};
  setTimeout(()=>d.resolve(response),0);
 }else if(o.url==='/admin/erp-assistant/normalize'){normalized.push(o.data.text);setTimeout(()=>d.resolve({text:'Task management open karo',remaining:34}),0);}
 else if(o.type==='POST'){posts.push(o);setTimeout(()=>d.resolve({success:true,message:'Task created successfully.'}),0);}
 else setTimeout(()=>d.resolve(shell),0);
 return d.promise();
};
for(const file of ['blue-validation-feedback.js','blue-ui-feedback.js','blue-repeat-directory.js','erp-assistant-voice.js','erp-assistant.js'])w.eval(read('public/js/'+file));
const wait=()=>new Promise(r=>setTimeout(r,35));
(async()=>{
 await wait();assert.equal($('#erp-assistant').prop('hidden'),false);
 $('[data-ai-toggle]').first().trigger('click');
 $('[data-ai-form] textarea').val('Create a task');$('[data-ai-form]').trigger('submit');await wait();
 assert.equal($('[data-ai-choice]').prop('hidden'),false);
 assert.equal($('#bm-task-editor').hasClass('show'),false);
 $('[data-ai-form] textarea').val('Simple');$('[data-ai-form]').trigger('submit');await wait();
 assert.equal($('[data-ai-choice]').prop('hidden'),true);
 assert.equal($('#bm-task-editor').hasClass('show'),true);
 assert.equal($('#erp-assistant').closest('#bm-task-editor').length,1);
 const $task=$('#bm-task-editor form');
 assert.equal($task.find('[name=employee_profile_id]').val(),'');
 $('[data-ai-form] textarea').val('Save karo us ko.');$('[data-ai-form]').trigger('submit');await wait();
 assert.equal(posts.length,0);assert.match($('[data-ai-messages]').text(),/Cannot save yet. Please provide: Employee/);
 assert.match($('[data-ai-messages]').text(),/Which employee should I assign/);
 assert.equal($task.find('[name=employee_profile_id]').hasClass('is-invalid'),true);
 $('[data-ai-form] textarea').val('QA Sales Officer');$('[data-ai-form]').trigger('submit');await wait();
 assert.equal($task.find('[name=employee_profile_id]').val(),'11');
 assert.equal($task.find('[name=employee_profile_id]').hasClass('is-invalid'),false);
 assert.equal($task.find('[name=title]').val(),'Testing <b>literal</b>');
 assert.equal($task.find('[name=_method]').val(),'POST');
 assert.equal($task.attr('action'),'/admin/employee-tasks');
 assert.equal(posts.length,0);
 // Current actual fields are shown in chat. No model output writes anything.
 assert.match($('[data-ai-messages]').text(),/Please review these actual form values/);
 assert.match($('[data-ai-messages]').text(),/Testing <b>literal<\/b>/);
 assert.equal($('[data-ai-messages] b').length,0);
 // Manual review retains existing SweetAlert2 and cancellation safeguards.
 $('[data-ai-review]').trigger('click');await wait();
 assert.equal(popups.at(-1).title,'Save task?');
 assert.match(popups.at(-1).html.textContent,/Testing <b>literal<\/b>/);
 assert.equal(popups.at(-1).html.querySelector('b'),null);
 resolvePopup({isConfirmed:false});await wait();assert.equal(posts.length,0);
 $('[data-ai-review]').trigger('click');await wait();$task.find('[name=title]').val('Revised <b>literal</b>');
 resolvePopup({isConfirmed:true});await wait();assert.equal(posts.length,0);
 // Chat approval sees the changed snapshot and demands a fresh review.
 function say(message){$('[data-ai-form] textarea').val(message);$('[data-ai-form]').trigger('submit');}
 say('Is task ko save karo.');await wait();
 assert.equal(posts.length,0);assert.match($('[data-ai-messages]').text(),/form has changed since your review/);
 assert.match($('[data-ai-messages]').text(),/Revised <b>literal<\/b>/);
 say('Abhi save nahi karna');await wait();assert.equal(posts.length,0);
 say('Meri taraf se final kar dein');await wait();assert.equal(posts.length,0);
 const popupCount=popups.filter(p=>p.title==='Save task?').length;
 say('Confirm.');await wait();await wait();
 assert.equal(popups.filter(p=>p.title==='Save task?').length,popupCount); // no extra manual confirmation needed
 assert.equal(posts.length,1);
 const data=new URLSearchParams(posts[0].data);
 assert.equal(data.get('_method'),'POST');assert.equal(data.get('employee_profile_id'),'11');assert.equal(data.get('title'),'Revised <b>literal</b>');assert.equal(data.get('status'),'new');
 assert.equal(posts[0].headers['X-ERP-Assistant'],'1');assert.equal(data.has('url'),false);assert.equal($('#bm-task-editor').hasClass('show'),false);
 assert.equal($('#erp-assistant').parent()[0],w.document.body);
 assert.ok(commands.includes('reset'));
 const count=commands.length; $('[data-ai-mic]').trigger('click');await wait();await wait();
 assert.deepEqual(normalized,['टास्क मैनेजमेंट openguru']);
 assert.ok(commands.slice(count).includes('Task management open karo'));$('[data-ai-mic]').trigger('click');
 revoked=true;say('open dashboard');await wait();assert.equal($('#erp-assistant').prop('hidden'),true);assert.equal($('#erp-ai-panel').prop('hidden'),true);const deniedCount=commands.length;say('another request');await wait();assert.equal(commands.length,deniedCount);
 console.log('ERP assistant DOM: actual form fill, safe text, manual/chat review, cancellation, stale guard, natural approval single AJAX save, and Roman Urdu hands-free microphone submission passed.');
})().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>w.close());
