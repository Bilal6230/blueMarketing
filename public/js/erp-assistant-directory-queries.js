/* Read-only assistant query bridge. Page-owned adapters call the same native
 * directory state/load functions as human filters. No model selectors or IDs. */
(function($){
'use strict';
if(!$)return;
const supported={
 'query-leads':'url','query-plots':'url','query-vouchers':'voucher',
 'query-stock-entries':'stock','query-stock-bills':'stock','query-stock-items':'stock',
 'query-stock-parties':'stock','query-stock-report':'stock','query-staff':'staff',
 'query-crm-insights':'url','query-task-reports':'url'
};
const fail=message=>({ok:false,message});
$(document).on('erp:assistant:query-apply',function(e,plan,cfg,result){
 if(!plan?.ready||String(cfg?.project)!==String(plan.project)||supported[plan.action_key]!==plan.browser?.adapter){
  result.message='The requested directory or selected project is not available.';return;
 }
 let target;
 try{target=new URL(plan.url,location.href);}catch(_){result.message='Invalid directory destination.';return;}
 const current=new URL(location.href);
 const exactSearch=u=>JSON.stringify(Array.from(u.searchParams.entries()).sort((a,b)=>JSON.stringify(a).localeCompare(JSON.stringify(b))));
 if(target.origin!==current.origin||!target.pathname.startsWith('/admin/')||target.pathname!==current.pathname||
    exactSearch(target)!==exactSearch(current)){
  result.message='Open the requested directory with its exact filters first.';return;
 }
 const blocker=$('.modal.show, .swal2-container:visible, dialog[open]').filter(function(){return !$(this).closest('[data-erp-assistant]').length;});
 if(blocker.length){result.message='Close the current editor before filtering the directory.';return;}
 if(['query-crm-insights','query-task-reports'].includes(plan.action_key)){
  const kind=plan.action_key==='query-crm-insights'?'crm-operational-report':'task-report';
  if($('.bm-modern-accounts[data-account-kind="'+kind+'"][data-report-title]').length===1){
   result.ok=true;result.message='The requested native report and filters are displayed.';
  }else result.message='The requested report did not load.';
  return;
 }
 const native={};
 $(document).trigger('erp:directory-native-query',[plan.action_key,plan.browser.filters||{},native]);
 if(!native.promise){result.message='The directory filter controls are not available. No query was run.';return;}
 result.promise=Promise.resolve(native.promise).then(value=>value&&typeof value.ok==='boolean'?value:fail('Directory query was not completed.')).catch(()=>fail('Unable to apply the requested directory filters.'));
});
})(window.jQuery);
