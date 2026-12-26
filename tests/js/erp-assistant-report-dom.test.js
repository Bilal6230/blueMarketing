'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
let JSDOM;try{({JSDOM}=require('jsdom'));}catch(e){if(e.code!=='MODULE_NOT_FOUND')throw e;console.log('SKIP: optional report DOM test requires jsdom.');process.exit(0);}
const root=path.join(__dirname,'../..'),read=p=>fs.readFileSync(path.join(root,p),'utf8');
function setup(markup,url){
 const dom=new JSDOM(markup,{url:'https://fixture.invalid'+url,runScripts:'outside-only'}),w=dom.window;
 w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));w.eval(read('public/js/erp-assistant-module-forms.js'));
 const apply=(plan,project=1)=>{const result={};w.jQuery(w.document).trigger('erp:assistant:report-apply',[{ready:true,project:1,...plan},{project},result]);return result;};
 return {w,apply};
}
{
 const blade=read('resources/views/admin/finance/reports/trial_balance.blade.php');
 const markup=blade.slice(blade.indexOf('<form '),blade.indexOf('</form>')+7).replace("{{ getSelectedTown() }}",'1')
  .replace("{{ route('finance.reports.trial_balance.show') }}",'/admin/finance/reports/trial-balance/show').replace('{{ $from }}','2026-12-01').replace('{{ $to }}','2026-12-26');
 const {w,apply}=setup(markup,'/admin/finance/reports/trial-balance');
 const form=w.document.getElementById('trialBalanceReportForm');let submits=0;
 form.requestSubmit=function(btn){assert.equal(btn.textContent,'Show');assert.equal(form.target,'erpAssistantReportFrame');assert.deepEqual(Object.fromEntries(new w.FormData(form)),{from:'2026-11-01',to:'2026-11-30'});submits++;
  form.dispatchEvent(new w.Event('submit',{bubbles:true,cancelable:true}));};
 const plan={action_key:'show-trial-balance',url:'/admin/finance/reports/trial-balance',submit_url:'/admin/finance/reports/trial-balance/show',filters:{from:'2026-11-01',to:'2026-11-30'}};
 assert.equal(apply(plan).ok,true);assert.equal(submits,1);assert.equal(form.hasAttribute('target'),false);assert.ok(w.document.querySelector('#erpAssistantReportViewer iframe'));
 w.jQuery(w.document).trigger('erp:assistant:clear');assert.equal(w.document.getElementById('erpAssistantReportViewer'),null);
 assert.equal(apply({...plan,submit_url:'/admin/evil'}).ok,undefined);assert.equal(apply(plan,2).ok,undefined);assert.equal(submits,1);
 w.close();
}
{
 const url='/admin/finance/reports/ledger?start_date=2026-11-01&end_date=2026-11-30&funding_account_id=15';
 const {w,apply}=setup('<select id="fundingAccount" data-report-project="1" data-report-kind="cash"><option value="">All accounts</option><option value="15" selected>Office Cash</option></select><input id="startdate" value="2026-11-01"><input id="enddate" value="2026-11-30">',url);
 const plan={action_key:'show-cash-book',url,filters:{from:'2026-11-01',to:'2026-11-30',funding_account:'Office Cash',funding_account_id:'15'}};
 assert.equal(apply(plan).ok,true);assert.equal(apply({...plan,action_key:'show-bank-book'}).ok,undefined);
 w.document.getElementById('fundingAccount').value='';assert.equal(apply(plan).ok,undefined);w.close();
}
{
 const url='/admin/attendance?from=2026-11-01&to=2026-11-30&employee_profile_id=11';
 const {w,apply}=setup('<span id="attendanceReportRange" data-report-project="1" data-from="2026-11-01" data-to="2026-11-30"></span>',url);
 const plan={action_key:'show-employee-attendance',url,filters:{from:'2026-11-01',to:'2026-11-30'}};
 assert.equal(apply(plan).ok,true);assert.equal(apply({...plan,url:url.replace('11','12')}).ok,undefined);w.close();
}
console.log('Report DOM: Trial Balance Show/iframe, Cash Book exact prefilled controls, Attendance date marker and wrong project passed.');
