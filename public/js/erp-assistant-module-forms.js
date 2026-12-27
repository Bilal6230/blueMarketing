/* ERP assistant: declarative authorized create-form bridge, no HTTP writes.
 * Every actual save uses the existing form's own handler and confirmation.
 * Never accept model-provided routes, selectors, IDs, hidden values or URLs.
 */
(function($){
'use strict';
if(!$)return;
const OPEN_WAIT=6500,SELECT_WAIT=1700;
let active=null, applying=false, epoch=0, offeredApproval=null;
const pendingResults=new Map();
const wait=ms=>new Promise(resolve=>setTimeout(resolve,ms));
function normal(v){return String(v??'').trim().replace(/\s+/g,' ').toLocaleLowerCase();}
function query(selector,root=document){
 try{return typeof selector==='string'&&selector.trim()?Array.from(root.querySelectorAll(selector)):[];}catch(_){return [];}
}
function visible(el){
 if(!el||!el.isConnected)return false;
 for(let node=el;node&&node.nodeType===1;node=node.parentElement){
  if(node.hidden||node.getAttribute('aria-hidden')==='true'||node.classList.contains('d-none'))return false;
  if(node.matches('dialog:not([open]),.modal:not(.show),.tab-pane:not(.active)'))return false;
  if(node.parentElement?.matches('details:not([open])')&&node.tagName!=='SUMMARY')return false;
  const css=window.getComputedStyle(node);
  if(css.display==='none'||css.visibility==='hidden'||css.visibility==='collapse')return false;
 }
 return true;
}
function fieldVisible(el){
 if(el?.tomselect?.wrapper)return visible(el.tomselect.wrapper);
 if(el?.classList?.contains('select2-hidden-accessible'))return visible(el.nextElementSibling);
 return visible(el);
}
function container(form){return form?.closest('.modal,dialog,[role="dialog"]')||null;}
function blockingEditor(except){
 return query('.modal.show,dialog[open],[role="dialog"][aria-modal="true"]').some(m=>m!==except&&visible(m)&&!m.closest('#erp-assistant'));
}
function validDestination(raw){
 try{
  if(typeof raw!=='string'||!raw.startsWith('/')||raw.startsWith('//'))return false;
  const dest=new URL(raw,location.origin),here=new URL(location.href);
  if(dest.origin!==here.origin||dest.pathname!==here.pathname)return false;
  for(const [key,value] of dest.searchParams) if(!here.searchParams.getAll(key).includes(value))return false;
  return true;
 }catch(_){return false;}
}
function selectedIdentity(form,adapter){
 if(!form||!['id','employee_id'].includes(adapter.identity_name))return null;
 const ids=Array.from(form.elements).filter(el=>el.name===adapter.identity_name&&el.type==='hidden'&&!el.disabled);
 return ids.length===1&&/^[1-9][0-9]*$/.test(String(ids[0].value))?String(ids[0].value):null;
}
function formModeSafe(form,adapter,destination){
 if(!form||form.tagName!=='FORM'||!visible(form)||!validDestination(destination))return false;
 const method=form.getAttribute('method'),action=form.getAttribute('action');
 if(method&&method.toLowerCase()!=='post')return false;
 if(adapter.mode==='edit_current'){
  if(!adapter.prepare_only||!selectedIdentity(form,adapter)||!action||!method)return false;
  const overrides=Array.from(form.elements).filter(el=>el.name==='_method'&&!el.disabled);
  // Shared add/edit controls select the fixed update endpoint from the
  // nonempty native identity; standalone editors use Laravel method spoofing.
  if(adapter.form_action_url){if(overrides.some(el=>el.value&&el.value.toUpperCase()!=='PUT'))return false;}
  else if(adapter.request_method==='PUT'&&(overrides.length!==1||overrides[0].value.toUpperCase()!=='PUT'))return false;
  else if(adapter.request_method==='POST'&&overrides.some(el=>el.value&&el.value.toUpperCase()!=='POST'))return false;
  try{
   const expected=new URL(adapter.form_action_url||adapter.submit_url,location.origin),actual=new URL(action,location.href);
   return expected.origin===location.origin&&actual.origin===expected.origin&&actual.pathname===expected.pathname&&actual.search===expected.search;
  }catch(_){return false;}
 }
 // Reused add/edit modals must have actually reset their identity/method.
 for(const input of form.elements){
  if(!input.name||input.disabled)continue;
  if(input.name==='_method'&&input.value&&input.value.toUpperCase()!=='POST')return false;
  if(['id','employee_id','staff_id','definition_id'].includes(input.name)&&input.type==='hidden'&&String(input.value||'').trim()!=='')return false;
  if(input.name==='form_context'&&String(input.value||'').toLowerCase()==='edit')return false;
 }
 try{
  if(adapter.submit_url){
   const expected=new URL(adapter.submit_url,location.origin);
   if(expected.origin!==location.origin||!method)return false;
   if(!action)return false;
   const actual=new URL(action,location.href);
   if(actual.origin!==expected.origin||actual.pathname!==expected.pathname||actual.search!==expected.search)return false;
  }else if(action){
   const actual=new URL(action,location.href),here=new URL(location.href);
   if(actual.origin!==here.origin||actual.pathname!==here.pathname)return false;
  }
 }catch(_){return false;}
 return true;
}
function findForm(adapter){
 const forms=query(adapter.form).filter(form=>form instanceof HTMLFormElement&&visible(form));
 return forms.length===1?forms[0]:null;
}
function exactField(form,name){
 const matches=Array.from(form.elements).filter(el=>el.name===name&&!el.disabled&&!el.readOnly&&fieldVisible(el));
 return matches.length===1?matches[0]:null;
}
function fieldValue(el){
 if(!el)return null;
 if(el.type==='checkbox')return !!el.checked;
 return String(el.value??'');
}
function compatible(el,type){
 if(!el||!el.name||el.disabled||el.readOnly||!fieldVisible(el))return false;
 if(['hidden','password','file','submit','reset','button','image'].includes(el.type))return false;
 if(type==='select')return el.tagName==='SELECT'&&!el.multiple;
 if(type==='textarea')return el.tagName==='TEXTAREA';
 if(type==='checkbox')return el.tagName==='INPUT'&&el.type==='checkbox';
 if(el.tagName!=='INPUT')return false;
 if(type==='number')return ['number','text','tel'].includes(el.type);
 if(type==='date'||type==='datetime-local')return [type,'text'].includes(el.type);
 if(type==='email'||type==='tel')return [type,'text'].includes(el.type);
 return type==='text'&&['text','search','email','tel'].includes(el.type);
}
function optionValue(el,wanted){
 const needle=normal(wanted);
 if(!needle)return null;
 const found=new Map();
 for(const option of el.options||[]){
  if(!option.value||option.disabled||option.parentElement?.disabled)continue;
  const labels=[option.textContent,option.label,option.dataset?.code,option.dataset?.employeeCode,option.dataset?.recordCode];
  if(labels.some(label=>label!=null&&normal(label)===needle))found.set(String(option.value),true);
 }
 // TomSelect may hold already loaded choices which were not yet in <option>.
 // Do not call load/search; never accept a numeric/internal choice value.
 if(el.tomselect){
  const ts=el.tomselect,settings=ts.settings||{};
  for(const [key,option] of Object.entries(ts.options||{})){
   if(!key||!option||option.disabled)continue;
   const labels=[option[settings.labelField||'text'],option.text,option.label,option.code,option.employee_code];
   if(labels.some(label=>label!=null&&normal(label)===needle))found.set(String(key),true);
  }
 }
 return found.size===1?Array.from(found.keys())[0]:null;
}
function refreshField(el){
 el.dispatchEvent(new Event('input',{bubbles:true}));
 el.dispatchEvent(new Event('change',{bubbles:true}));
}
async function putField(form,definition,value,token,guard=()=>true){
 const stop=Date.now()+SELECT_WAIT;
 let field=exactField(form,definition.name),resolved=null;
 while(Date.now()<stop&&token===epoch&&guard()){
  if(field&&compatible(field,definition.type)){
   if(definition.type!=='select')break;
   resolved=optionValue(field,value);
   if(resolved!==null)break;
  }
  // Only wait for fields/selects already loading due to genuine open/change.
  if(field&&field.isConnected&&definition.type!=='select'&&!field.disabled&&!field.readOnly)break;
  await wait(80);
  field=exactField(form,definition.name);
 }
 if(token!==epoch||!guard()||!compatible(field,definition.type))
  return {ok:false,previous:fieldValue(field),message:'Fill '+definition.label+' in the visible form manually.'};
 if(definition.type==='select'){
  resolved=resolved??optionValue(field,value);
  if(resolved===null)return {ok:false,previous:fieldValue(field),message:'Choose the exact '+definition.label+' in the form. No matching unique loaded option.'};
  if(fieldValue(field)!==resolved){
   if(field.tomselect?.setValue)field.tomselect.setValue(resolved,false);
   else {field.value=resolved;refreshField(field);}
  }
 }else if(definition.type==='checkbox'){
  if(typeof value!=='boolean')return {ok:false,previous:fieldValue(field),message:'Please set '+definition.label+' manually.'};
  if(field.checked!==value){field.checked=value;refreshField(field);}
 }else{
  const old=field.value;
  field.value=String(value);
  if(field.value!==String(value)&&!(definition.type==='number'&&Number(field.value)===Number(value))){
   field.value=old;return {ok:false,previous:old,message:'Please set '+definition.label+' manually.'};
  }
  if(old!==field.value)refreshField(field);
 }
 return {ok:true};
}
function labelOf(el,definitions){
 const known=Object.values(definitions||{}).find(f=>f.name===el.name);
 return String(known?.label||el.labels?.[0]?.textContent||el.closest('.form-group')?.querySelector('label')?.textContent||el.name.replace(/[_\[\]]+/g,' ')).replace(/\*/g,'').trim();
}
function privateControl(el){
 return el.type==='file'||el.type==='password'||/(?:password|api[_-]?key|secret|cnic|identity[_-]?(?:number|card)|card[_-]?number|token)/i.test(el.name||'');
}
function invalidFields(form,defs){
 const result=[];
 for(const el of form.elements){
  if(!el.name||el.disabled||el.readOnly||!el.willValidate)continue;
  if(!el.validity.valid||(el.required&&typeof el.value==='string'&&!el.value.trim()))result.push(labelOf(el,defs));
 }
 return Array.from(new Set(result));
}
function sensitiveManuallyEntered(form){
 return Array.from(form.elements).some(el=>el.name&&!el.disabled&&el.type!=='hidden'&&privateControl(el)&&
  (el.type==='file'?el.files?.length:!!String(el.value||'').trim()));
}
function unresolvedFields(state){
 return Object.entries(state.unresolved).filter(([key,entry])=>{
  const definition=state.adapter.fields[key],field=exactField(state.form,definition.name);
  // If a user corrected the unmatched field manually, their new actual value
  // is eligible only after a new complete visible preview.
  return !field||!compatible(field,definition.type)||fieldValue(field)===entry.previous;
 }).map(([key,entry])=>entry.message);
}
function fingerprint(state){
 const form=state.form;
 const fields=new FormData(form);
 const items=[];
 for(const [name,value] of fields.entries()){
  items.push([name,typeof value==='string'?value:(value.name===''&&value.size===0?['empty-file']:[value.name,value.size,value.lastModified])]);
 }
 return JSON.stringify([state.id,state.key,form.getAttribute('action')||'',form.getAttribute('method')||'',items]);
}
function summary(state){
 const words=[],defs=state.adapter.fields;
 for(const el of state.form.elements){
  if(!el.name||el.disabled||el.readOnly||el.type==='hidden'||!fieldVisible(el))continue;
  if(['submit','button','reset','image','file','password'].includes(el.type))continue;
  if(el.type==='radio'&&!el.checked)continue;
  if(privateControl(el))continue;
  let value='';
  if(el.tagName==='SELECT')value=Array.from(el.selectedOptions||[]).filter(o=>o.value).map(o=>o.textContent.trim()).join(', ');
  else if(el.type==='checkbox')value=el.checked?'Yes':'No';
  else if(el.value!=null)value=String(el.value);
  if(!value.trim())continue;
  words.push(labelOf(el,defs)+': '+value);
 }
 return words.join('\n');
}
function current(id){
 if(!active||active.id!==id||!formModeSafe(active.form,active.adapter,active.url)||blockingEditor(container(active.form)))return null;
 return active;
}
function matchesKey(key,allowed){
 return (Array.isArray(allowed)?allowed:[allowed]).some(value=>typeof value==='string'&&value===key);
}
function emitResult(record,status,message){
 const pending=pendingResults.get(record.form);
 if(pending!==record)return false;
 clearTimeout(record.timer);pendingResults.delete(record.form);record.marker?.remove();record.chatMarker?.remove();
 if(status==='error'&&/assistant is disabled|robin access is inactive/i.test(message||''))$(document).trigger('erp:assistant:reload');
 // Report actual existing-handler results after the synchronous submit event
 // returns, even when the original modal already closed during AJAX success.
 setTimeout(()=>$(document).trigger('erp:assistant:module-result',[record.id,status,String(message||'')]),0);
 return true;
}
$.blueAssistantForms={
 consumeApproved(form,actionKey){
  const approval=offeredApproval;
  if(!approval||approval.consumed||approval.state.form!==form||!matchesKey(approval.state.key,actionKey)
      ||approval.state.adapter.prepare_only||current(approval.state.id)!==approval.state
      ||approval.snapshot!==fingerprint(approval.state)||pendingResults.has(form))return false;
  approval.consumed=true;
  const marker=document.createElement('input');marker.type='hidden';marker.name='_erp_assistant';marker.value='1';form.appendChild(marker);
  const chatId=approval.state.chatId||null;const chatMarker=chatId?$('<input>',{type:'hidden',name:'_erp_assistant_chat',value:chatId}).appendTo(form)[0]:null;
  const record={id:approval.state.id,key:approval.state.key,form,timer:null,marker,chatMarker,chatId};
  record.timer=setTimeout(()=>emitResult(record,'unknown','The server save result was not confirmed. Check the original page before retrying.'),45000);
  pendingResults.set(form,record);
  return true;
 },
 reportResult(form,actionKey,status,message){
  const record=pendingResults.get(form);
  if(!record||!matchesKey(record.key,actionKey)||!['success','error','unknown'].includes(status))return false;
  return emitResult(record,status,message);
 }
};
// A call from an already approved native create handler must also re-check
// Robin access at the actual ERP POST. The hidden marker covers native forms;
// the prefilter covers AJAX handlers that serialized before confirmation.
if($.ajaxPrefilter)$.ajaxPrefilter(function(options,_original,jqXHR){
 if(!['POST','PUT','PATCH','DELETE'].includes(String(options.type||options.method||'GET').toUpperCase()))return;
 let url;try{url=new URL(options.url,location.href);}catch(_){return;}
 if(url.origin!==location.origin)return;
 for(const record of pendingResults.values()){
  const action=record.form.getAttribute('action');if(!action)continue;
  const expected=new URL(action,location.href);
  if(expected.origin===url.origin&&expected.pathname===url.pathname&&expected.search===url.search){
   jqXHR.setRequestHeader('X-ERP-Assistant','1');
   if(record.chatId)jqXHR.setRequestHeader('X-ERP-Assistant-Chat',record.chatId);
   jqXHR.fail(x=>{if(x.status===403&&/assistant is disabled|robin access is inactive/i.test(x.responseJSON?.message||''))$(document).trigger('erp:assistant:reload');});
   break;
  }
 }
});
function closeActive(){
 if(!active)return;
 const previous=active;active=null;++epoch;
 $(document).trigger('erp:assistant:module-closed',[previous.id,container(previous.form)]);
}
$(document).on('hidden.bs.modal',function(e){if(active&&container(active.form)===e.target)closeActive();});
document.addEventListener('close',function(e){if(active&&container(active.form)===e.target)closeActive();},true);
$(document).on('erp:assistant:clear',()=>{active=null;++epoch;});

async function apply(plan){
 if(applying||pendingResults.size)return {ok:false,blocked:true,message:'Wait for the current form to finish opening or saving.'};
 if(!plan||plan.intent!=='module_form'||!plan.adapter||!plan.draft_id||!validDestination(plan.url))
  return {ok:false,blocked:true,message:'Open the authorized ERP page first.'};
 const a=plan.adapter,id=plan.draft_id,key=plan.action_key;
 if(!['create','edit_current'].includes(a.mode)||!a.form)return {ok:false,blocked:true,message:'This form action is not available.'};
 applying=true;
 const token=++epoch;
 try{
  let state=current(id),form=null;
  if(state&&state.key===key&&state.adapter.form===a.form){
   form=state.form;
  }else if(a.mode==='edit_current'){
   form=findForm(a);
   if(!form||!formModeSafe(form,a,plan.url)||blockingEditor(container(form)))
    return {ok:false,blocked:true,message:'Open the exact existing record using its Edit button first. No fields were changed.'};
   state={id,key,form,adapter:a,url:plan.url,identity:selectedIdentity(form,a),unresolved:Object.create(null),requested:Object.create(null),reviewed:null};
  }else{
   if(blockingEditor(null))return {ok:false,blocked:true,message:'Close the current editor before opening a different assistant form.'};
   active=null;
   if(a.open){
    const controls=query(a.open).filter(el=>visible(el)&&!el.disabled&&el.getAttribute('aria-disabled')!=='true');
    if(controls.length!==1)return {ok:false,blocked:true,message:'The authorized Add control is unavailable. No action performed.'};
    const control=controls[0],href=control.getAttribute('href');
    if(control.matches('a')&&href&&!href.startsWith('#'))return {ok:false,blocked:true,message:'Open this editor manually; automatic navigation is unavailable.'};
    control.click();
   }
   const stop=Date.now()+OPEN_WAIT;
   while(token===epoch&&Date.now()<stop){
    form=findForm(a);
    if(form&&formModeSafe(form,a,plan.url))break;
    await wait(75);
   }
   if(token!==epoch||!form||!formModeSafe(form,a,plan.url)||blockingEditor(container(form)))
    return {ok:false,blocked:true,message:'The expected create form did not open safely. Please open it manually.'};
   state={id,key,form,adapter:a,url:plan.url,unresolved:Object.create(null),requested:Object.create(null),reviewed:null};
  }
  // Re-evaluate any existing modal state before allowing form data to change.
  if(a.mode==='edit_current'&&selectedIdentity(form,a)!==state.identity)return {ok:false,blocked:true,message:'The selected record changed. Reopen the exact editor.'};
  active=state;state.chatId=plan.chat_session_id||null;state.adapter=a;state.url=plan.url;state.reviewed=null;
  const deadline=Date.now()+OPEN_WAIT;
  for(const [fieldKey,value] of Object.entries(plan.fields||{})){
   if(token!==epoch||Date.now()>deadline||(a.mode==='edit_current'&&selectedIdentity(form,a)!==state.identity))break;
   if(!Object.prototype.hasOwnProperty.call(a.fields||{},fieldKey))continue;
   const definition=a.fields[fieldKey];
   // Don't overwrite already-reviewed manual corrections on unchanged
   // continuation values. A new user request for a different value still applies.
   if(Object.prototype.hasOwnProperty.call(state.requested,fieldKey)&&state.requested[fieldKey]===value&&!state.unresolved[fieldKey])continue;
   const applied=await putField(form,definition,value,token,()=>a.mode!=='edit_current'||selectedIdentity(form,a)===state.identity);
   state.requested[fieldKey]=value;
   if(!applied.ok)state.unresolved[fieldKey]=applied;
   else delete state.unresolved[fieldKey];
  }
  if(token!==epoch||active!==state||!formModeSafe(form,a,plan.url)||(a.mode==='edit_current'&&selectedIdentity(form,a)!==state.identity))return {ok:false,blocked:true,message:'The editor changed. No form submission was made.'};
  // Report unprocessed late fields as unresolved rather than quietly losing them.
  for(const fieldKey of Object.keys(plan.fields||{})){
   if(!Object.prototype.hasOwnProperty.call(a.fields||{},fieldKey))continue;
   if(!Object.prototype.hasOwnProperty.call(state.requested,fieldKey)||state.requested[fieldKey]!==plan.fields[fieldKey]){
    const def=a.fields[fieldKey],el=exactField(form,def.name);
    state.unresolved[fieldKey]={previous:fieldValue(el),message:'Complete '+def.label+' manually.'};
   }
  }
  const unresolved=unresolvedFields(state),missing=invalidFields(form,a.fields);
  const preparedOnly=!!a.prepare_only;
  return {ok:true,confirm:!preparedOnly,prepare_only:preparedOnly,modal:container(form),ready:!missing.length&&!unresolved.length&&!sensitiveManuallyEntered(form),
   unresolved,missing,message:[...unresolved,preparedOnly?(a.mode==='edit_current'?'Selected record #'+state.identity+'. Review every changed value and use the existing Save/approval control. Nothing has been submitted.':'Review and complete this form using its existing Save/approval controls. The assistant will not submit it.'):''].filter(Boolean).join(' ')};
 }catch(_){return {ok:false,blocked:true,message:'The authorized form could not be prepared. No form was submitted.'};}
 finally{applying=false;}
}
// Authorized reports use existing rendered filters/control submission. A standalone
// report stays in the ERP shell through a named iframe; manual Show is unchanged.
function closeReportViewer(){document.getElementById('erpAssistantReportViewer')?.remove();}
$(document).on('erp:assistant:clear',closeReportViewer);
function submitReport(form,button,result,label){
 if(typeof form.requestSubmit!=='function'){result.message='Use the Show button to open the prepared report.';return;}
 closeReportViewer();
 const viewer=document.createElement('section');
 viewer.id='erpAssistantReportViewer';viewer.setAttribute('aria-label',label);
 viewer.style.cssText='position:fixed;inset:64px 12px 12px 12px;z-index:1029;background:white;border:1px solid #8ea5bd;border-radius:12px;box-shadow:0 12px 35px #16284155;display:flex;flex-direction:column;overflow:hidden';
 const toolbar=document.createElement('div');toolbar.style.cssText='display:flex;align-items:center;justify-content:space-between;padding:8px 12px;background:#edf4fd;color:#16365d';
 const heading=document.createElement('strong');heading.textContent=label;
 const close=document.createElement('button');close.type='button';close.className='btn btn-sm btn-outline-primary';close.textContent='Close report';close.addEventListener('click',closeReportViewer);
 toolbar.append(heading,close);
 const frame=document.createElement('iframe');frame.name='erpAssistantReportFrame';frame.title=label;frame.style.cssText='flex:1;width:100%;border:0';
 viewer.append(toolbar,frame);document.body.append(viewer);
 let event=null;const capture=ev=>{event=ev;};
 form.addEventListener('submit',capture,{capture:true,once:true});
 const oldTarget=form.getAttribute('target');
 try{form.setAttribute('target',frame.name);form.requestSubmit(button);}
 finally{
  form.removeEventListener('submit',capture,true);
  if(oldTarget===null)form.removeAttribute('target');else form.setAttribute('target',oldTarget);
 }
 if(!event||event.defaultPrevented){closeReportViewer();result.message='The report was blocked by its existing validation. Check the filters.';return;}
 result.ok=true;result.message='Opening the filtered '+label+'.';
}
$(document).on('erp:assistant:report-apply',function(e,plan,cfg,result){
 if(!plan.ready||!plan.filters||String(plan.project)!==String(cfg?.project)||!validDestination(plan.url)||blockingEditor(null)){
  result.message='This report is not available for the current project.';return;
 }
 const f=plan.filters,iso=/^\d{4}-\d{2}-\d{2}$/;
 if(['show-cash-book','show-bank-book'].includes(plan.action_key)){
  const account=document.getElementById('fundingAccount'),from=document.getElementById('startdate'),to=document.getElementById('enddate');
  if(!account||account.dataset.reportProject!==String(plan.project)||account.dataset.reportKind!==(plan.action_key==='show-bank-book'?'bank':'cash')||
   !from||!to||from.value!==f.from||to.value!==f.to||account.value!==String(f.funding_account_id)||
   normal(account.selectedOptions[0]?.textContent)!==normal(f.funding_account)){
   result.message='The requested account/date filters are no longer present. No new report was run.';return;
  }
  result.ok=true;result.message='The requested funding book filters are open.';return;
 }
 if(plan.action_key==='show-employee-attendance'){
  const range=document.getElementById('attendanceReportRange');
  if(!range||range.dataset.reportProject!==String(plan.project)||range.dataset.from!==f.from||range.dataset.to!==f.to){
   result.message='The requested attendance filters are no longer present.';return;
  }
  result.ok=true;result.message='The requested attendance report is open.';return;
 }
 if(plan.action_key==='show-trial-balance'){
  const form=document.getElementById('trialBalanceReportForm');
  if(!form||!visible(form)||form.dataset.reportProject!==String(plan.project)||form.method.toLowerCase()!=='get'||
    new URL(form.action,location.href).href!==new URL(plan.submit_url,location.origin).href||
    !iso.test(f.from)||!iso.test(f.to)||f.from>f.to){
    result.message='The Trial Balance filter form changed. No report was run.';return;
  }
  const from=form.elements.namedItem('from'),to=form.elements.namedItem('to'),button=form.querySelector('button[type="submit"]');
  if(!from||!to||!button||button.disabled){result.message='The Trial Balance filters are unavailable.';return;}
  $(from).val(f.from).trigger('change');$(to).val(f.to).trigger('change');
  if(from.value!==f.from||to.value!==f.to){result.message='Date filters could not be set.';return;}
  submitReport(form,button,result,'Trial Balance');return;
 }
 if(plan.action_key!=='show-party-ledger'){result.message='This report is not supported.';return;}
 const form=document.getElementById('partyLedgerReportForm');
 if(!form||!formModeSafe(form,{submit_url:plan.submit_url},plan.url)||blockingEditor(null)){
  result.message='Open the authorized Party Ledger filter form and close any other editor first.';return;
 }
 const project=form.elements.namedItem('projects_id'),head=form.elements.namedItem('accounts_id'),
  sub=form.elements.namedItem('subaccounts_id[]'),from=form.elements.namedItem('fdate'),to=form.elements.namedItem('tdate'),
  button=form.querySelector('button[type="submit"]');
 if(!project||String(project.value)!==String(plan.project)||!head||!sub||!from||!to||!button||button.disabled){
  result.message='The report form or selected project changed. Refresh and try again.';return;
 }
 const validOption=(select,id,label)=>Array.from(select.options).some(o=>!o.disabled&&o.value===String(id)&&normal(o.textContent)===normal(label));
 if(!validOption(head,f.head_id,f.head)||!/^\d{2}-\d{2}-\d{4}$/.test(f.from)||!/^\d{2}-\d{2}-\d{4}$/.test(f.to)){
  result.message='A report account or date changed. Refresh and try again.';return;
 }
 $(head).val(String(f.head_id)).trigger('change');
 if(!validOption(sub,f.subaccount_id,f.subaccount)){
  result.message='The matching subaccount is no longer available under this head. No report was run.';return;
 }
 $(sub).val([String(f.subaccount_id)]).trigger('change');
 function setDate(input,hiddenName,value){
  if(input._flatpickr)input._flatpickr.setDate(value,true,'d-m-Y');
  else $(input).val(value).trigger('input').trigger('change');
  const hidden=form.elements.namedItem(hiddenName);if(hidden)hidden.value=value;
 }
 setDate(from,'hiddenFromDate',f.from);setDate(to,'hiddenToDate',f.to);
 if(from.value!==f.from||to.value!==f.to||head.value!==String(f.head_id)||sub.selectedOptions.length!==1||sub.value!==String(f.subaccount_id)){
  result.message='The requested filters could not be set exactly. No report was run.';return;
 }
 submitReport(form,button,result,'Party Ledger');
});

$(document).on('erp:assistant:module-apply',function(e,plan,result){
 closeReportViewer();
 const pending=apply(plan).then(out=>{Object.assign(result,out);return out;});
 result.promise=result.pending=pending;
});
$(document).on('erp:assistant:module-preview',function(e,id,result,requested){
 const state=current(id);
 if(!state){result.message='Open the current authorized form before reviewing it.';return;}
 state.reviewed=null;
 if(state.adapter.prepare_only){result.message='This form must be saved using its existing manual approval controls.';return;}
 const unresolved=unresolvedFields(state);
 if(unresolved.length){result.message=unresolved.join(' ');return;}
 const missing=invalidFields(state.form,state.adapter.fields);
 if(missing.length){
  result.message='Cannot save yet. Please provide: '+missing.join(', ')+'.';
  if(requested&&$.blueValidationFeedback)$.blueValidationFeedback.validate($(state.form));
  return;
 }
 if(sensitiveManuallyEntered(state.form)){result.message='Sensitive or uploaded fields must be checked and saved manually in the existing form.';return;}
 const text=summary(state);
 if(!text){result.message='Complete the visible form before submitting.';return;}
 result.ok=true;result.text=text;result.snapshot=state.reviewed=fingerprint(state);
});
$(document).on('erp:assistant:module-submit',function(e,id,expected,result){
 const state=current(id);
 if(!state){result.message='The authorized form is no longer open.';return;}
 if(state.adapter.prepare_only){result.message='Use this form’s existing Save and approval controls.';return;}
 if(!expected||expected!==state.reviewed||expected!==fingerprint(state)){result.changed=true;result.message='The form changed since review.';state.reviewed=null;return;}
 state.reviewed=null;
 if(unresolvedFields(state).length||invalidFields(state.form,state.adapter.fields).length||sensitiveManuallyEntered(state.form)){
  result.message='Review the valid visible form before submitting.';return;
 }
 const form=state.form,selector=state.adapter.submit;
 const buttons=(selector?query(selector,form):Array.from(form.elements).filter(el=>['submit','image'].includes(el.type)))
  .filter(el=>el.form===form&&visible(el)&&!el.disabled&&el.getAttribute('aria-disabled')!=='true');
 if(buttons.length!==1){result.message='The existing Save control is unavailable. Use the form’s normal Save button.';return;}
 const button=buttons[0];
 // Offer precisely one approval to the expressly integrated ordinary create
 // handler, in this exact synchronous event stack only. Any unrelated global
 // confirmation or another form will still show its ordinary modal.
 const approval={state,snapshot:expected,consumed:false};
 offeredApproval=approval;
 try{
  if(button.type==='button'){
   // Only an explicit descriptor may name a JS-only existing submit button.
   if(!selector)return;
   button.click();result.ok=true;
  }else if(state.adapter.submit_url&&typeof form.requestSubmit==='function'){
   // Real POST action verified against server-generated named route.
   form.requestSubmit(button);result.ok=true;
  }else{
   // JS-only forms must handle the actual submit event. Dispatching a synthetic
   // event, unlike .submit(), never triggers uncontrolled native navigation.
   const event=typeof SubmitEvent==='function'?new SubmitEvent('submit',{bubbles:true,cancelable:true,submitter:button}):new Event('submit',{bubbles:true,cancelable:true});
   result.ok=!form.dispatchEvent(event);
   if(!result.ok)result.message='Use the existing Save button on this form.';
  }
  if(result.ok)result.message=approval.consumed?'Your approval is being applied by the existing save handler. Awaiting the server result.':'The existing save handler was invoked. Complete any confirmation shown and check its result.';
 }catch(_){result.message='The existing Save control could not be invoked.';}
 finally{if(offeredApproval===approval)offeredApproval=null;result.approval_consumed=approval.consumed;}
});
})(jQuery);
