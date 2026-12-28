'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
let JSDOM;try{({JSDOM}=require('jsdom'));}catch(error){if(error.code!=='MODULE_NOT_FOUND')throw error;console.log('SKIP: optional jsdom not present');process.exit(0);}
const root=path.join(__dirname,'../..'),read=p=>fs.readFileSync(path.join(root,p),'utf8');
const blade=read('resources/views/admin/employee-tasks/index.blade.php');
const fragment=blade.slice(blade.indexOf('<div class="modal fade" id="bm-task-teams"'),blade.indexOf('@endif\n@endsection'))
 .replace("{{ route('employee-tasks.teams.store') }}",'/admin/employee-tasks/teams')
 .replace("{{ route('employee-tasks.teams.index') }}",'/admin/employee-tasks/teams')
 .replace("{{ route('staff.index') }}",'/admin/staff')
 .replace("@can('read employee')",'').replace('@endcan','')
 .replace('@csrf','<input type="hidden" name="_token" value="fixture-token">');
const dom=new JSDOM('<button data-task-teams>Manage</button>'+fragment,{url:'https://fixture.invalid/admin/employee-tasks',runScripts:'outside-only'}),w=dom.window;
w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));const $=w.jQuery;
$.fn.modal=function(command){if(command==='show')this.addClass('show');if(command==='hide')this.removeClass('show');return this;};
let confirmations=[],resolver,posts=[],listRequest;
$.blueUiFeedback={notify(){},failure(){throw new Error('Unexpected UI failure');},processing(){},validate(){return true;},confirm(o){confirmations.push(o);return new Promise(r=>resolver=r);}};
const fixture={managers:[{id:8,name:'M <b>safe</b>'},{id:9,name:'Second Manager'}],employees:[{id:20,name:'Team A',employee_code:'A-20'},{id:21,name:'Team B',employee_code:'B-21'}],teams:[{manager_id:8,employee_profile_ids:[20]},{manager_id:9,employee_profile_ids:[21]}]};
$.getJSON=url=>{assert.equal(url,'/admin/employee-tasks/teams');listRequest=$.Deferred();return listRequest.promise();};
$.ajax=o=>{posts.push(o);return $.Deferred().resolve({success:true,message:'Task team saved.'}).promise();};
w.eval(read('public/js/employee-task-teams.js'));
const wait=()=>new Promise(r=>setTimeout(r,35));
(async()=>{
 await wait();
 const $modal=$('#bm-task-teams'),$form=$modal.find('form'),$submit=$form.find('button[type=submit]'),
       $picker=$form.find('[data-team-picker]'),$status=$form.find('[data-team-status]'),$manager=$form.find('[name=manager_id]'),
       $empty=$form.find('[data-team-empty]'),$search=$form.find('[data-team-search]'),$stale=$form.find('[data-team-stale]'),$noEligible=$form.find('[data-team-no-eligible]');
 async function open(payload){
  $('[data-task-teams]').trigger('click');await wait();
  assert.equal($modal.hasClass('show'),true);assert.equal($form.find('[data-task-team-loading]').prop('hidden'),false);
  assert.equal($submit.prop('disabled'),true);assert.equal($manager.prop('disabled'),true);
  listRequest.resolve(payload);await wait();
  assert.equal($form.find('[data-task-team-loading]').prop('hidden'),true);
 }
 await open(fixture);
 assert.equal($picker.prop('hidden'),true);assert.equal($submit.prop('disabled'),true);
 assert.match($status.text(),/2 active employee profile/);
 $manager.val('8').trigger('change');
 assert.equal($picker.prop('hidden'),false);
 assert.equal($form.find('input[value=20]').prop('checked'),true);
 assert.equal($form.find('input[value=21]').prop('checked'),false);
 assert.match($status.text(),/1 selected of 2/);
 // Selecting another manager resets checkboxes to their stored team.
 $manager.val('9').trigger('change');assert.equal($form.find('input[value=20]').prop('checked'),false);
 assert.equal($form.find('input[value=21]').prop('checked'),true);
 $manager.val('8').trigger('change');
 $form.find('input[value=21]').prop('checked',true).trigger('change');assert.match($status.text(),/2 selected of 2/);
 $search.val('B-21').trigger('input');
 assert.equal($form.find('input[value=20]').parent().prop('hidden'),true);
 assert.equal($form.find('input[value=21]').parent().prop('hidden'),false);
 $search.val('unknown').trigger('input');assert.equal($form.find('[data-team-no-matches]').prop('hidden'),false);
 $search.val('B-21').trigger('input');
 $form.trigger('submit');await wait();
 assert.equal(posts.length,0);assert.equal($manager.prop('disabled'),true);assert.equal($submit.prop('disabled'),true);
 assert.match(confirmations[0].html.textContent,/M <b>safe<\/b>/);assert.equal(confirmations[0].html.querySelector('b'),null);
 resolver(true);await wait();await wait();
 assert.equal(posts.length,1);
 const data=new URLSearchParams(posts[0].data);assert.deepEqual(data.getAll('employee_profile_ids[]'),['20','21']);assert.equal(data.get('manager_id'),'8');
 await open(fixture);$manager.val('8').trigger('change');
 $form.find('input[type=checkbox]').prop('checked',false);$form.trigger('submit');await wait();assert.match(confirmations[1].html.textContent,/Revoke all/);
 resolver(true);await wait();await wait();assert.equal(posts.length,2);assert.equal(new URLSearchParams(posts[1].data).has('employee_profile_ids[]'),false);
 // User screenshot: login manager exists but no active staff profiles. No blank box or accidental submit.
 await open({managers:fixture.managers,employees:[],teams:[]});$manager.val('8').trigger('change');
 assert.equal($picker.prop('hidden'),true);assert.equal($empty.prop('hidden'),false);
 assert.match($empty.text(),/login user alone is not an employee profile/);
 assert.equal($empty.find('a').attr('href'),'/admin/staff');assert.equal($submit.prop('disabled'),true);
 $form.trigger('submit');await wait();assert.equal(confirmations.length,2);
 // A previously assigned but now inactive employee is explicitly removable.
 await open({managers:fixture.managers,employees:[],teams:fixture.teams});$manager.val('8').trigger('change');
 assert.equal($stale.prop('hidden'),false);assert.equal($submit.prop('disabled'),false);
 $form.trigger('submit');await wait();assert.match(confirmations[2].html.textContent,/Revoke all/);
 resolver(false);await wait();assert.equal(posts.length,2);
 // Each candidate manager's own profile is excluded only for that manager.
 const selfFixture={managers:[{...fixture.managers[0],own_profile_ids:[22]},{...fixture.managers[1],own_profile_ids:[21]}],
  employees:[...fixture.employees,{id:22,name:'Manager profile',employee_code:'M-22'}],
  teams:[{manager_id:8,employee_profile_ids:[20,22]},{manager_id:9,employee_profile_ids:[21]}]};
 await open(selfFixture);$manager.val('8').trigger('change');
 assert.equal($form.find('input[value=22]').length,0);
 assert.equal($form.find('input[value=20]').prop('checked'),true);
 assert.equal($stale.prop('hidden'),false);
 assert.match($status.text(),/1 selected of 2/);
 $manager.val('9').trigger('change');
 assert.equal($form.find('input[value=21]').length,0);
 assert.equal($form.find('input[value=22]').length,1);
 assert.equal($stale.prop('hidden'),false);
 await open({managers:selfFixture.managers,employees:[selfFixture.employees[2]],teams:[{manager_id:8,employee_profile_ids:[22]}]});
 $manager.val('8').trigger('change');
 assert.equal($picker.prop('hidden'),true);assert.equal($noEligible.prop('hidden'),false);
 assert.equal($submit.prop('disabled'),false);assert.equal($stale.prop('hidden'),false);
 $form.trigger('submit');await wait();assert.match(confirmations[3].html.textContent,/Revoke all/);
 resolver(false);await wait();assert.equal(posts.length,2);
 // Request errors are visible and retryable, never silently treated as an empty list.
 $('[data-task-teams]').trigger('click');await wait();listRequest.reject({status:500});await wait();
 assert.equal($form.find('[data-task-team-error]').prop('hidden'),false);assert.equal($submit.prop('disabled'),true);
 $form.find('[data-task-team-retry]').trigger('click');await wait();listRequest.resolve({managers:[],employees:fixture.employees,teams:[]});await wait();
 assert.equal($form.find('[data-task-team-error]').prop('hidden'),true);
 assert.match($form.find('[data-task-team-manager-help]').text(),/No active non-admin users/);
 assert.equal($manager.prop('disabled'),true);assert.equal($submit.prop('disabled'),true);
 console.log('Task team DOM: loading/retry, manager/team selection, searchable checkbox count, safe reviewed save, empty/eligibility guidance, and explicit revoke passed.');
})().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>w.close());
