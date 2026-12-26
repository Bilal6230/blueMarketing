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
for(const [name,url] of Object.entries({'erp-assistant.status':'/admin/erp-assistant/status','erp-assistant.command':'/admin/erp-assistant/command','erp-assistant.audio':'/admin/erp-assistant/audio'}))assistant=assistant.replace("{{ route('"+name+"') }}",url);
assistant=assistant.replace("{{ route('employee-tasks.index',[],false) }}",'/admin/employee-tasks').replace("{{ route('employee-task-recurrences.index',[],false) }}",'/admin/employee-task-recurrences');
const shell='<div class="bm-task-page bm-standard-task-page" data-store-url="/admin/employee-tasks" data-create-label="New Employee Task" data-edit-label="Edit Employee Task"><button data-task-add type="button">New Task</button><div class="bm-task-shell"><div class="bm-task-table-scroll"><table><thead><tr><th>#</th><th>Task</th><th>Actions</th></tr></thead><tbody><tr><td colspan="3">No tasks</td></tr></tbody></table></div></div></div>';
const dom=new JSDOM('<meta name="csrf-token" content="fixture-token">'+shell+editor+assistant,{url:'https://fixture.invalid/admin/employee-tasks',runScripts:'outside-only'}),w=dom.window;
w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));const $=w.jQuery;
$.fn.modal=function(command){if(command==='show')this.addClass('show').trigger('shown.bs.modal');if(command==='hide')this.removeClass('show').trigger('hidden.bs.modal');return this;};
$.blueActionMenu={enhance(){},close(){}};
$.blueMultiDirectory={mount(){return {allRows:()=>[],replace(){}};}};
$.blueTableSkeleton={begin(){return ()=>{};}};
let popups=[],resolvePopup,posts=[],commands=[],errors=[];
w.Swal={fire(options){popups.push(options);return new Promise(resolve=>resolvePopup=resolve);}};
w.toastr={error:m=>errors.push(m),success(){}};
$.getJSON=function(){return $.Deferred().resolve({enabled:true,name:'Robin',mode:'mock',speech:'browser',project:1,remaining:null}).promise();};
const resultPlan={intent:'create_task',page:'tasks',url:'/admin/employee-tasks',navigate:true,operation:'create_task',draft_id:'draft-1',ready:true,fields:{employee_profile_id:'11',title:'Testing <b>literal</b>',priority:'medium',start_date:'2026-12-26',due_date:'2026-12-27',description:'testing',_method:'DELETE',url:'https://evil.invalid'}};
$.ajax=function(o){
 const d=$.Deferred();
 if(o.url==='/admin/erp-assistant/command'){
  commands.push(o.data.message);
  setTimeout(()=>d.resolve(o.data.message==='reset'?{message:'Draft cleared',reset:true}:o.data.message==='Create a task'?{message:'Which task do you want to create: Simple or Scheduled?',plan:{intent:'create_choice',navigate:true,url:'/admin/employee-tasks',draft_id:'draft-1',operation:null}}:{message:'Form is ready',plan:resultPlan}),0);
 }else if(o.type==='POST'){posts.push(o);setTimeout(()=>d.resolve({success:true,message:'Task created successfully.'}),0);}
 else setTimeout(()=>d.resolve(shell),0);
 return d.promise();
};
for(const file of ['blue-validation-feedback.js','blue-ui-feedback.js','blue-repeat-directory.js','erp-assistant.js'])w.eval(read('public/js/'+file));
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
 assert.equal($task.find('[name=employee_profile_id]').val(),'11');
 assert.equal($task.find('[name=title]').val(),'Testing <b>literal</b>');
 assert.equal($task.find('[name=_method]').val(),'POST');
 assert.equal($task.attr('action'),'/admin/employee-tasks');
 assert.equal(posts.length,0);
 // A typed confirmation is handled locally, not by the external AI.
 $('[data-ai-form] textarea').val('confirm');$('[data-ai-form]').trigger('submit');await wait();
 assert.deepEqual(commands,['Create a task','Simple']);
 assert.equal(popups.at(-1).title,'Save task?');
 assert.match(popups.at(-1).html.textContent,/Testing <b>literal<\/b>/);
 assert.equal(popups.at(-1).html.querySelector('b'),null);
 assert.equal(posts.length,0);
 resolvePopup({isConfirmed:false});await wait();assert.equal(posts.length,0);assert.equal($task.find('[name=title]').val(),'Testing <b>literal</b>');
 $('[data-ai-review]').trigger('click');await wait();$task.find('[name=title]').val('Changed while confirming');
 resolvePopup({isConfirmed:true});await wait();assert.equal(posts.length,0);
 $task.find('[name=title]').val('Testing <b>literal</b>');
 $('[data-ai-review]').trigger('click');await wait();resolvePopup({isConfirmed:true});await wait();await wait();
 assert.equal(posts.length,1);
 const data=new URLSearchParams(posts[0].data);
 assert.equal(data.get('_method'),'POST');assert.equal(data.get('employee_profile_id'),'11');assert.equal(data.get('title'),'Testing <b>literal</b>');assert.equal(data.get('status'),'new');
 assert.equal(data.has('url'),false);assert.equal($('#bm-task-editor').hasClass('show'),false);
 assert.equal($('#erp-assistant').parent()[0],w.document.body);
 assert.ok(commands.includes('reset'));
 console.log('ERP assistant DOM: actual form fill, safe text, review, cancel, stale edit guard, one confirmed AJAX save and reset passed.');
})().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>w.close());
