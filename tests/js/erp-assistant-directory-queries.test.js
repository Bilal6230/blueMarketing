'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
let JSDOM;try{({JSDOM}=require('jsdom'));}catch(e){if(e.code!=='MODULE_NOT_FOUND')throw e;console.log('SKIP: optional query DOM test requires jsdom.');process.exit(0);}
const root=path.resolve(__dirname,'../..'),read=p=>fs.readFileSync(path.join(root,p),'utf8');
const dom=new JSDOM(`<form id="daily-voucher-filters"><input name="type" value="CDR"></form><div id="dv-table-wrap">
<table><thead><tr><th><span>Status</span><button class="dv-excel-trigger" data-column="status"></button></th></tr></thead></table></div>
<div class="staff-directory-card"><table><thead><tr><th>Code</th><th data-filter="choices">Employee Name</th><th>Phone</th><th>Department</th><th>Designation</th><th>Status</th><th>ERP Login</th></tr></thead><tbody>
<tr><td>A1</td><td>QA User</td><td>1</td><td>Sales</td><td>Officer</td><td>Active</td><td>Linked</td></tr>
<tr><td>A2</td><td>Other User</td><td>2</td><td>Sales</td><td>Officer</td><td>Inactive</td><td>Linked</td></tr></tbody></table></div>
<select id="entryFilterFlow"><option></option><option value="IN">IN</option></select><select id="entryFilterItem"><option></option><option value="12">Cement (Bag)</option></select><input id="entrySearch">
`,{url:'https://fixture.invalid/admin/finance/daily-vouchers?type=CDR',runScripts:'outside-only'});
const w=dom.window;
w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));const $=w.jQuery;
$.blueVoucherPagination={render(){}};
$.blueModernDirectoryTools={mount:()=>({refresh(){}})};
w.eval(read('public/js/finance-voucher-components.js'));
w.eval(read('public/js/blue-voucher-column-filter.js'));
w.eval(read('public/js/blue-multi-directory.js'));
w.eval(read('public/js/erp-assistant-directory-queries.js'));
const filters=$.blueVoucherColumnFilters.init({formSelector:'#daily-voucher-filters',tableWrapSelector:'#dv-table-wrap',getStart:()=>0,getLength:()=>25,getSortColumn:()=>'date',getSortDirection:()=>'desc',onSort(){},onChange(){}});
const voucherBlade=read('resources/views/admin/finance/voucher/daily_directory.blade.php');
const voucherHook=voucherBlade.slice(voucherBlade.indexOf("    $(document).on('erp:directory-native-query'"),voucherBlade.indexOf('    // The modal contains the real voucher form.'));
let loads=[];
w.voucherTest={filters,loads};w.eval(`(function(){const voucherColumns=window.voucherTest.filters,form=document.getElementById('daily-voucher-filters');let timer,sortColumn,sortDirection,start;function load(){window.voucherTest.loads.push(voucherColumns.queryParams());return Promise.resolve();}${voucherHook}})()`);
const staff=$.blueMultiDirectory.mount($('.staff-directory-card'),'Staff');
w.staffTest=staff;
const staffBlade=read('resources/views/admin/employees/staff-directory.blade.php');
w.eval(`(function(){const directory=window.staffTest;${staffBlade.slice(staffBlade.indexOf(" $(document).on('erp:directory-native-query'"),staffBlade.indexOf(' function openForm(item)'))}})()`);
const stockBlade=read('resources/views/admin/stock/index.blade.php');
const stockHook=stockBlade.slice(stockBlade.indexOf('    let assistantStockReady=null;'),stockBlade.indexOf("    $(document).on('finance:stock-document-saved'"));
w.stockTest={loads:0};
w.eval(`(function(){const tabBtns=[{dataset:{view:'entry'}}],state={items:[{id:12,name:'Cement'}],parties:[]};const stockCan=()=>true,setView=()=>{},loadEntries=async()=>{window.stockTest.loads++;},loadBills=loadEntries,loadItemsTable=loadEntries,loadPartiesTable=loadEntries,loadReport=loadEntries; ${stockHook}})()`);
function apply(action_key,adapter,fields,extra={}){
 const result={},plan={ready:true,project:1,url:w.location.pathname+w.location.search,action_key,browser:{adapter,filters:fields},...extra};
 $(w.document).trigger('erp:assistant:query-apply',[plan,{project:1},result]);return result.promise||Promise.resolve(result);
}
(async()=>{
 assert.equal((await apply('query-vouchers','voucher',{series:'CDR',status:'Pending',number:'CDR-1',from:'2026-12-01',to:'2026-12-26'})).ok,true);
 assert.equal(loads.length,1);assert.deepEqual(JSON.parse(JSON.stringify(loads[0])),{type:'CDR',start:0,length:25,sort_column:'date',sort_direction:'desc',column_number:'CDR-1',column_date_from:'2026-12-01',column_date_to:'2026-12-26','column_values[status]':['Pending']});
 assert.equal((await apply('query-vouchers','voucher',{series:'DR'})).ok,false);
 assert.equal((await apply('query-vouchers','voucher',{series:'CDR'}, {project:2})).ok,undefined);
 assert.equal((await apply('query-vouchers','voucher',{series:'CDR'}, {url:'/admin/finance/daily-vouchers?type=CDR&junk=1'})).ok,undefined);
 assert.equal(loads.length,1);
 assert.equal((await apply('query-staff','staff',{department:'Sales',status:'Active'})).ok,true);
 assert.equal(staff.matchingRows().length,1);assert.equal($(staff.matchingRows()[0]).children('td').eq(1).text(),'QA User');
 assert.equal((await apply('query-staff','staff',{employee:'Not found'})).ok,false);
 assert.equal(staff.matchingRows().length,1);
 assert.equal((await apply('query-stock-entries','stock',{flow:'IN',item:'Cement',search:'delivery'})).ok,true);
 assert.equal($('#entryFilterItem').val(),'12');assert.equal($('#entryFilterFlow').val(),'IN');assert.equal($('#entrySearch').val(),'delivery');assert.equal(w.stockTest.loads,1);
 assert.equal((await apply('query-stock-entries','stock',{item:'99'})).ok,false);assert.equal(w.stockTest.loads,1);
 w.history.replaceState(null,'','/admin/reports/employee-tasks/performance?employee=13');
 const $report=$('<div>',{class:'bm-modern-accounts','data-account-kind':'task-report','data-report-title':'Task Performance'});
 $('body').append($report);
 assert.equal((await apply('query-task-reports','url',{report:'performance',employee:'QA User'})).ok,true);
 assert.equal((await apply('query-task-reports','url',{}, {project:2})).ok,undefined);
 assert.equal((await apply('query-task-reports','url',{}, {url:'/admin/reports/employee-tasks/performance?employee=14'})).ok,undefined);
 $report.remove();
 assert.equal((await apply('query-task-reports','url',{})).ok,undefined);
 w.history.replaceState(null,'','/admin/reports/crm-insights?report=overdue&priority=urgent');
 $('body').append($('<div>',{class:'bm-modern-accounts','data-account-kind':'crm-operational-report','data-report-title':'Overdue'}));
 assert.equal((await apply('query-crm-insights','url',{report:'overdue',priority:'urgent'})).ok,true);
 assert.equal((await apply('query-crm-insights','url',{}, {url:'https://foreign.invalid/admin/reports/crm-insights'})).ok,undefined);
 console.log('Directory query DOM: native voucher filters, exact staff choices, one stock load, missing/wrong project and URL fail closed.');
})().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>w.close());
