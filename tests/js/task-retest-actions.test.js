'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
let JSDOM;try{({JSDOM}=require('jsdom'));}catch(error){if(error.code!=='MODULE_NOT_FOUND')throw error;console.log('SKIP: optional jsdom not present');process.exit(0);}
const root=path.join(__dirname,'../..'),read=p=>fs.readFileSync(path.join(root,p),'utf8');
const blade=read('resources/views/admin/employee-tasks/index.blade.php');
let editor=blade.slice(blade.indexOf('<div class="modal fade bm-task-editor" id="bm-task-editor"'),blade.indexOf('<div class="modal fade bm-task-editor" id="bm-task-view"'))
 .replace("{{ route('employee-tasks.store') }}",'/admin/employee-tasks').replace('@csrf','<input type="hidden" name="_token" value="fixture-token">')
 .replace(/@foreach\(\$employees as \$employee\)[\s\S]*?@endforeach/,'<option value="11">Staff one</option>')
 .replace(/@foreach\(\['low','medium','high','urgent'\] as \$priority\)[\s\S]*?@endforeach/,'<option value="medium" selected>Medium</option>')
 .replace(/@foreach\(\$canUpdate[^]*?@endforeach/,'<option value="new">New</option><option value="pending">Pending</option><option value="completed">Completed</option><option value="rework">Rework</option>');
const shell='<div class="bm-task-page bm-standard-task-page" data-store-url="/admin/employee-tasks"><button data-task-add>New Task</button><div class="bm-task-shell"><div class="bm-task-table-scroll"><table><tbody><tr data-status="completed" data-task-status-options="rework" data-status-url="/admin/employee-tasks/1/status"><td data-task-col="id">1</td><td data-task-col="actions"><div class="bm-task-action-source"><button data-task-view>View</button><button data-task-status>Update status</button></div></td></tr></tbody></table></div></div></div>';
const dom=new JSDOM(shell+editor,{url:'https://fixture.invalid/admin/employee-tasks',runScripts:'outside-only'}),w=dom.window;
w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));const $=w.jQuery;
$.fn.modal=function(command){if(command==='show')this.addClass('show').trigger('shown.bs.modal');if(command==='hide')this.removeClass('show').trigger('hidden.bs.modal');return this;};
$.blueValidationFeedback={clear(){}};$.blueUiFeedback={};$.blueTableSkeleton={begin(){return ()=>{};}};
let replaced=0,invalidated=0,readiness,refresh,last;
$.blueMultiDirectory={mount(){return {allRows:()=>[],replace(){replaced++;}};}};
$.blueModuleSync={register(_n,f,r){refresh=f;readiness=r;},invalidate(n){assert.equal(n,'tasks');invalidated++;}};
$.ajax=()=>{last=$.Deferred();return last.promise();};
w.eval(read('public/js/blue-action-menu.js'));w.eval(read('public/js/blue-repeat-directory.js'));
const wait=()=>new Promise(r=>setTimeout(r,35));
(async()=>{
 await wait();
 assert.equal(readiness(),true);
 $('[data-task-add]').trigger('click');
 let create=$('#bm-task-editor [data-create-task-status]');
 assert.deepEqual(Array.from(create.find('option').map(function(){return this.value;}).get()),['new','pending']);
 assert.equal(create.prop('disabled'),false);
 create.val('pending');assert.equal(new URLSearchParams($('#bm-task-editor form').serialize()).get('status'),'pending');
 $('#bm-task-editor').modal('hide');
 // Menu opens after a legitimate event read has already started.
 refresh();
 $('.blue-actions-toggle').closest('tr').on('click.retestParent',e=>e.stopPropagation());
 $('.blue-actions-toggle')[0].dispatchEvent(new w.MouseEvent('click',{bubbles:true,cancelable:true}));
 $('.blue-actions-toggle').closest('tr').off('click.retestParent');
 assert.equal($('.blue-actions-toggle').attr('aria-expanded'),'true');
 assert.equal(readiness(),false);
 last.resolve(shell);await wait();
 assert.equal(replaced,0);assert.equal(invalidated,1);
 assert.equal($('.blue-actions-toggle').attr('aria-expanded'),'true');
 $('.blue-actions-rail button[aria-label="Update status"]').trigger('click');await wait();
 assert.equal($('#bm-task-editor').hasClass('show'),true);
 const status=$('#bm-task-editor [data-editor-section=status] [name=status]');
 assert.equal(status.val(),'rework');
 assert.deepEqual(Array.from(status.find('option:not(:disabled)').map(function(){return this.value;}).get()),['rework']);
 assert.equal(create.prop('disabled'),true);
 $('#bm-task-editor').modal('hide');await new Promise(r=>setTimeout(r,250));
 assert.equal(readiness(),true);
 refresh();last.resolve(shell);await wait();assert.equal(replaced,1);
 console.log('Task retest DOM: initial status, completed-only rework, open speed-dial refresh race and deferred invalidation passed.');
})().catch(error=>{console.error(error);process.exitCode=1;}).finally(()=>w.close());
