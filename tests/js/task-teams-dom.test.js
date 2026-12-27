'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
let JSDOM;try{({JSDOM}=require('jsdom'));}catch(error){if(error.code!=='MODULE_NOT_FOUND')throw error;console.log('SKIP: optional jsdom not present');process.exit(0);}
const root=path.join(__dirname,'../..'),read=p=>fs.readFileSync(path.join(root,p),'utf8');
const blade=read('resources/views/admin/employee-tasks/index.blade.php');
const fragment=blade.slice(blade.indexOf('<div class="modal fade" id="bm-task-teams"'),blade.indexOf('@endif\n@endsection'))
 .replace("{{ route('employee-tasks.teams.store') }}",'/admin/employee-tasks/teams')
 .replace("{{ route('employee-tasks.teams.index') }}",'/admin/employee-tasks/teams')
 .replace('@csrf','<input type="hidden" name="_token" value="fixture-token">');
const dom=new JSDOM('<button data-task-teams>Manage</button>'+fragment,{url:'https://fixture.invalid/admin/employee-tasks',runScripts:'outside-only'}),w=dom.window;
w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));const $=w.jQuery;
$.fn.modal=function(command){if(command==='show')this.addClass('show');if(command==='hide')this.removeClass('show');return this;};
let confirmations=[],resolver,posts=[];
$.blueUiFeedback={notify(){},failure(){throw new Error('Unexpected UI failure');},processing(){},validate(){return true;},confirm(o){confirmations.push(o);return new Promise(r=>resolver=r);}};
$.getJSON=url=>{assert.equal(url,'/admin/employee-tasks/teams');return $.Deferred().resolve({managers:[{id:8,name:'M <b>safe</b>'}],employees:[{id:20,name:'Team A',employee_code:'A-20'},{id:21,name:'Team B',employee_code:'B-21'}],teams:[{manager_id:8,employee_profile_ids:[20]}]}).promise();};
$.ajax=o=>{posts.push(o);return $.Deferred().resolve({success:true,message:'Task team saved.'}).promise();};
w.eval(read('public/js/employee-task-teams.js'));
const wait=()=>new Promise(r=>setTimeout(r,35));
(async()=>{
 await wait();$('[data-task-teams]').trigger('click');await wait();
 const $modal=$('#bm-task-teams'),$form=$modal.find('form');
 assert.equal($modal.hasClass('show'),true);
 $form.find('[name=manager_id]').val('8').trigger('change');
 assert.equal($form.find('input[value=20]').prop('checked'),true);
 assert.equal($form.find('input[value=21]').prop('checked'),false);
 $form.find('input[value=21]').prop('checked',true);
 $form.trigger('submit');await wait();
 assert.equal(posts.length,0);assert.match(confirmations[0].html.textContent,/M <b>safe<\/b>/);assert.equal(confirmations[0].html.querySelector('b'),null);
 resolver(true);await wait();await wait();
 assert.equal(posts.length,1);
 const data=new URLSearchParams(posts[0].data);assert.deepEqual(data.getAll('employee_profile_ids[]'),['20','21']);assert.equal(data.get('manager_id'),'8');
 $('[data-task-teams]').trigger('click');await wait();$form.find('[name=manager_id]').val('8').trigger('change');
 $form.find('input[type=checkbox]').prop('checked',false);$form.trigger('submit');await wait();assert.match(confirmations[1].html.textContent,/Revoke all/);
 resolver(true);await wait();await wait();assert.equal(posts.length,2);assert.equal(new URLSearchParams(posts[1].data).has('employee_profile_ids[]'),false);
 console.log('Task team DOM: safe employee names, selected membership, reviewed save and empty-selection revoke passed.');
})().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>w.close());
