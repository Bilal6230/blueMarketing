/* Real report controls + assistant bridge: no live provider or external network. */
'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
let JSDOM;try{({JSDOM}=require('jsdom'));}catch(e){if(e.code!=='MODULE_NOT_FOUND'||!e.message.includes("'jsdom'"))throw e;console.log('SKIP: optional Party Ledger DOM test requires jsdom.');process.exit(0);}
const root=path.join(__dirname,'../..'),read=p=>fs.readFileSync(path.join(root,p),'utf8');
const blade=read('resources/views/admin/finance/reports/details_index.blade.php');
let form=blade.slice(blade.indexOf('<form action='),blade.indexOf('</form>')+7)
 .replace("{{ route('finance.reports.details_show') }}",'/admin/finance/reports/details')
 .replace('@csrf','<input type="hidden" name="_token" value="fixture">')
 .replace('{{ $selectedProjectId }}','1')
 .replaceAll('{{ $fromDate }}','26-06-2026').replaceAll('{{ $toDate }}','26-12-2026')
 .replace(/@foreach \(\$headaccounts as \$head\)[\s\S]*?@endforeach/,'<option value="10">Cash Accounts</option><option value="20">Bank Accounts</option>')
 .replace(/@foreach \(\$subheadaccounts as \$sub\)[\s\S]*?@endforeach/,'<option value="100" data-heads="10">Cash in Hand</option><option value="200" data-heads="20">Main Bank</option>')
 .replace(/@error\([^)]*\)[\s\S]*?@enderror/g,'');
assert.ok(!form.includes('{{'));
const dom=new JSDOM(form,{url:'https://fixture.invalid/admin/finance/reports/details',runScripts:'outside-only'}),w=dom.window;
w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));const $=w.jQuery;
$.ajax=()=>{throw Error('Unexpected AJAX request while selecting report filters');};
$.blueUiFeedback={validate:()=>true,notify(){}};$.blueValidationFeedback={showFields(){}};
// Evaluate actual page's validation and dependent account control scripts.
const scripts=Array.from(blade.matchAll(/<script>([\s\S]*?)<\/script>/g)).map(v=>v[1]);
w.eval(scripts[0]);w.eval(scripts[1]);
w.eval(read('public/js/erp-assistant-module-forms.js'));
const fieldForm=w.document.getElementById('partyLedgerReportForm');
const posts=[];
let allow=true;
fieldForm.requestSubmit=function(button){
 assert.equal(button.textContent.trim(),'Show');
 const event=new w.Event('submit',{cancelable:true,bubbles:true});
 if(!allow)fieldForm.addEventListener('submit',e=>e.preventDefault(),{once:true});
 if(fieldForm.dispatchEvent(event))posts.push({target:fieldForm.target,values:Array.from(new w.FormData(fieldForm).entries())});
};
const plan={intent:'module_report',action_key:'show-party-ledger',page:'module',ready:true,project:1,
 url:'/admin/finance/reports/details',submit_url:'/admin/finance/reports/details',
 filters:{head_id:'10',head:'Cash Accounts',subaccount_id:'100',subaccount:'Cash in Hand',from:'01-12-2026',to:'31-12-2026'}};
const apply=(p=plan,cfg={project:1})=>{const result={};$(w.document).trigger('erp:assistant:report-apply',[p,cfg,result]);return result;};
(async()=>{
 await new Promise(resolve=>setTimeout(resolve,40));
 const result=apply();assert.equal(result.ok,true);assert.equal(posts.length,1);
 assert.equal(posts[0].target,'erpAssistantReportFrame');assert.equal(fieldForm.target,'_blank');
 assert.deepEqual(Object.fromEntries(posts[0].values),{_token:'fixture',projects_id:'1',fdate:'01-12-2026',hiddenFromDate:'01-12-2026',tdate:'31-12-2026',hiddenToDate:'31-12-2026',accounts_id:'10','subaccounts_id[]':'100'});
 assert.equal($('#subaccounts_id option').length,1);
 assert.equal(apply({...plan,project:2}).ok,undefined);
 assert.equal(apply({...plan,filters:{...plan.filters,subaccount_id:'200',subaccount:'Main Bank'}}).ok,undefined);
 assert.equal(apply({...plan,submit_url:'/admin/users'}).ok,undefined);
 allow=false;assert.match(apply().message,/blocked/);assert.equal(posts.length,1);
 allow=true;assert.equal(apply({...plan,filters:{...plan.filters,from:'31-12-2026',to:'01-12-2026'}}).ok,undefined);assert.equal(posts.length,1);
 assert.equal(apply({...plan,ready:false}).ok,undefined);
 console.log('Party Ledger DOM: date, project, dependent account selection, actual Show, invalid/foreign filters and cancelled form passed.');
})().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>w.close());
