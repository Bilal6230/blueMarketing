(()=>{
'use strict';
const $=window.jQuery;if(!$)return;const root=$('#noticeRegister');if(!root.length)return;
$('body').addClass('bm-account-directory-page');
const base=root.data('url'),rows=$('#nrRows'),keys=root.find('.bm-account-col').map(function(){return $(this).data('key');}).get();
let records=[],filters={},range={},page=1,sort='id',desc=true,token=0,statusId=null,loading=false;
async function api(url,method='GET',data){try{return await $.ajax({url,method,dataType:'json',contentType:'application/json',headers:{Accept:'application/json','X-CSRF-TOKEN':root.data('csrf')},...(data?{data:JSON.stringify(data)}:{})});}catch(e){const j=e.responseJSON||{},status=e.status||0;const fallback={401:'Session expired. Sign in again.',403:'Access denied. Check selected project and permissions.',404:'Notice or route not found.',419:'Session expired. Refresh the page.',429:'Too many requests. Retry shortly.',503:'Service unavailable. Check WhatsApp setup.'};const message=status>=500&&status!==503?'Server error. Ask the administrator to check the Laravel log.':Object.values(j.errors||{}).flat()[0]||j.message||fallback[status]||(status===200?'Unexpected non-JSON response. Check session and route.':'Request failed.');throw Object.assign(Error(message+' (HTTP '+status+')'),{xhr:e});}}
function toast(msg,error=false){if($.blueUiFeedback)return $.blueUiFeedback.notify(error?'error':'success',msg);$('body').append($('<div>',{class:'alert alert-danger',role:'alert',text:msg}));return Promise.resolve();}
async function confirmAction(title,text){if(!$.blueUiFeedback){await toast('Confirmation unavailable. Refresh before continuing.',true);return false;}return $.blueUiFeedback.confirm({title,text});}
const canWa=!!root.data('can-whatsapp');
const selected=new Set();
function selectionCount(){$('#nrBulkWhatsApp').text('Prepare selected ('+selected.size+')').prop('disabled',!selected.size);}
let waId=null,waBusy=false,waReady=false;
const waModal=$('#nrWhatsAppModal'),waActions=$('#nrWaActions'),waForm=$('#nrWaConsent');
const waUrl=id=>base+'/'+id+'/whatsapp';
async function prepareWa(ids){if(!await confirmAction('Prepare WhatsApp notices?', 'Each notice must have an individual PDF and verified consent. No messages will be sent.'))return;$.blueUiFeedback.processing('Preparing notices…');await api(base+'/whatsapp/prepare','POST',{ids});await toast('Notices prepared. Open each WhatsApp action individually.');selected.clear();selectionCount();await load();}
async function showWa(id){waId=id;waReady=false;waActions.empty();waForm.hide();$('#nrWaStatus').text('Loading…');if(waForm.length)waForm[0].reset();waModal.modal('show');await refreshWa(id);}
async function refreshWa(id){waReady=false;waForm.hide();waActions.empty();let state;try{state=await api(waUrl(id));}catch(e){if(waId===id){$('#nrWaStatus').text('Unable to load WhatsApp status: '+e.message);waActions.append(waButton('Retry status',()=>refreshWa(id)));}throw e;}if(waId!==id)return;waReady=!!state.has_identity;waActions.empty();$('#nrWaStatus').text('WhatsApp status: '+(state.status||'Not prepared')+(state.has_identity?'':' — historical recipient identity unavailable.'));waForm.toggle(!!state.has_identity);
 if(!state.has_identity)return;
 if(!state.status||state.status==='prepared')waActions.append(waButton('Prepare',async()=>{await prepareWa([id]);await refreshWa(id);}));
 if(state.status==='prepared')waActions.append(waButton('Open WhatsApp',async()=>{
  if(!await confirmAction('Open WhatsApp?', 'Verify consent and recipient. This issues one chat link only; no automatic send.'))return;
  $.blueUiFeedback.processing('Preparing chat link…');const result=await api(waUrl(id)+'/open','POST');await refreshWa(id);
  if(typeof result.url!=='string'||!/^https:\/\/wa\.me\/[1-9][0-9]{7,14}\?text=/.test(result.url))throw Error('Invalid chat link.');
  waActions.prepend($('<a>',{class:'btn btn-success btn-sm',href:result.url,target:'_blank',rel:'noopener noreferrer',text:'Open prepared chat'}));
  await toast('Chat link issued. Click Open prepared chat, then attach the individual PDF and send manually.');
 }));
 if(state.status==='manual_opened'&&state.own_open){
  waActions.append($('<a>',{class:'btn btn-outline-primary btn-sm',href:waUrl(id)+'/pdf',target:'_blank',rel:'noopener noreferrer',text:'Download individual PDF'}));
  waActions.append(waButton('Confirm sent',async()=>{if(!await confirmAction('Confirm actual send?', 'Confirm only if you actually attached this individual PDF and sent it to the verified recipient.'))return;$.blueUiFeedback.processing('Recording confirmation…');await api(waUrl(id)+'/confirm','POST',{attested:true});await refreshWa(id);await toast('Operator confirmation recorded. Delivery is not verified.');await load();}));
  waActions.append($('<p>',{class:'small text-muted w-100',text:'If the link was lost or abandoned, do not resend blindly. Reconcile with the supervisor before any further dispatch.'}));
 }
}
function waButton(label,fn){return $('<button>',{type:'button',class:'btn btn-sm btn-primary',text:label}).on('click',async function(){if(waBusy)return;waBusy=true;const b=$(this);b.prop('disabled',true);try{await fn();}catch(e){await toast(e.message,true);}finally{waBusy=false;b.prop('disabled',false);}});}
waForm.on('submit',async function(e){e.preventDefault();if(waBusy||!waReady||!$.blueUiFeedback?.validate(waForm))return;waBusy=true;const b=waForm.find('[type=submit]').prop('disabled',true),id=waId;try{if(!await confirmAction('Record consent decision?', 'Record only independently verified customer evidence.'))return;$.blueUiFeedback.processing('Recording consent…');await api(waUrl(id)+'/consent','POST',{decision:waForm.find('[name=decision]').val(),evidence:waForm.find('[name=evidence]').val(),attested:waForm.find('[name=attested]').prop('checked')});waForm[0].reset();await toast('Consent decision recorded.');await refreshWa(id);}catch(err){await $.blueUiFeedback.failure(waForm,err.xhr,err.message);}finally{waBusy=false;b.prop('disabled',false);}});
waModal.on('hide.bs.modal',e=>{if(waBusy)e.preventDefault();}).on('hidden.bs.modal',()=>{waId=null;waReady=false;waForm.hide();waActions.empty();});
$('#nrBulkWhatsApp').on('click',async function(){if(waBusy||loading||!selected.size)return;waBusy=true;$(this).prop('disabled',true);try{await prepareWa([...selected]);}catch(e){await toast(e.message,true);}finally{waBusy=false;selectionCount();}});
selectionCount();
const states=['Generated','Printed','Dispatched','Delivered'];
let total=0,categories=[],summaryCounts={},stopLoading=null,filterTimer=null;
function scheduleLoad(){clearTimeout(filterTimer);filterTimer=setTimeout(load,250);}
function requestUrl(exportAll=false){const params=new URLSearchParams({...filters,...(range.from?{from:range.from}:{}),...(range.to?{to:range.to}:{}),sort,direction:desc?'desc':'asc',page:String(page),per_page:String(Number($('#nrSize').val())||25)});if(root.data('plot'))params.set('plot_id',root.data('plot'));if(exportAll)params.set('export','1');return base+'?'+params.toString();}
async function exportRows(){const data=await api(requestUrl(true));return data.data.map(r=>keys.map(k=>r[k]??'').concat(''));}

const exports=$.blueModernDirectoryTools?.mount({card:root.find('.bm-account-card'),table:$('#nrTable'),title:'Notice Register',getRows:exportRows});
function action(label,type,fn){return $('<button>',{type:'button',class:'btn btn-sm btn-primary','data-blue-action-label':label,'data-blue-action-type':type,text:label}).on('click',async function(){const b=$(this);if(b.prop('disabled'))return;b.prop('disabled',true);try{await fn();}catch(e){toast(e.message,true);}finally{b.prop('disabled',false);}});}
function render(){
 const all=records,size=Number($('#nrSize').val())||25;const start=(page-1)*size;
 $.blueActionMenu?.close();rows.empty();
 for(const r of all){
  const tr=$('<tr>');keys.forEach(k=>tr.append($('<td>',{text:r[k]??'—',class:['Total_Amount','Paid_Amount','Short_Amount','Total_Fine'].includes(k)?'text-right':''})));
  const td=$('<td>',{class:'blue-actions-cell'}).append(action('View / PDFs','view',()=>detail(r.id)));
  if(root.data('can-notice-dispatch')&&root.data('can-notice-print'))td.append(action('Email / SMS','edit',()=>electronic(r.id)));
  if(root.data('can-notice-dispatch')&&states.indexOf(r.status)>=0&&r.status!=='Delivered')td.append(action('Update status','edit',()=>openStatus(r)));
  if(root.data('can-notice-print')&&r.snapshot)td.append(action('Reprint saved PDF','print',()=>{window.open(base+'/'+r.id+'/pdf/'+encodeURIComponent(r.snapshot),'_blank','noopener');}));
  if(root.data('can-notice-print'))td.append(action(r.snapshot?'Create new PDF':'Create PDF','print',()=>createPdf(r.id)));
  if(canWa){td.append(action('WhatsApp','view',()=>showWa(r.id)));td.append(action(selected.has(r.id)?'Remove from WhatsApp selection':'Select for WhatsApp','view',async()=>{if(selected.has(r.id))selected.delete(r.id);else if(selected.size<150)selected.add(r.id);else{await toast('Select at most 150 notices.',true);return;}selectionCount();render();}));}rows.append(tr.append(td));
 }
 if(!all.length)rows.append($('<tr>').append($('<td>',{colspan:keys.length+1,class:'text-center text-muted py-4',text:'No notices found.'})));
 root.find('[data-summary]').each(function(){const s=$(this).data('summary');$(this).find('strong').text(summaryCounts[s]??0);$(this).toggleClass('active',s===(filters.status||'All'));});
 const summary=$('#nrCount');summary.text('Showing '+(total?start+1:0)+'–'+Math.min(start+size,total)+' of '+total+' records');
 $.blueVoucherPagination?.render({container:$('#nrPages'),summary,total,length:size,start,buttonClass:'dv-page-btn',onPage:n=>{page=Math.floor(n/size)+1;load();}});
 root.find('.bm-account-col').each(function(){const k=$(this).data('key');$(this).toggleClass('is-filtered',!!filters[k]||sort===k||(k==='issue_date'&&!!(range.from||range.to)));});
 exports?.refresh();$.blueActionMenu?.enhance(rows.find('.blue-actions-cell'));
}
async function load(){clearTimeout(filterTimer);const current=++token;loading=true;$('#nrRefresh').prop('disabled',true);stopLoading?.();stopLoading=$.blueModernDirectoryTools?.skeleton(root.find('.bm-account-table-wrap'));try{const data=await api(requestUrl());if(current!==token)return;if(page>data.last_page){page=data.last_page;return await load();}records=data.data;total=data.total;categories=data.categories||[];summaryCounts=data.summary||{};stopLoading?.();stopLoading=null;render();}catch(err){if(current===token){toast(err.message,true);}}finally{if(current===token){stopLoading?.();stopLoading=null;loading=false;$('#nrRefresh').prop('disabled',false);}}}

const widget=$.financeVoucherComponents?.createFilter({kind:'heading',accent:'#2563eb'});let active=null,button=null;
function closeFilter(){widget?.close();button?.attr('aria-expanded','false');active=null;button=null;}
root.on('click','.bm-account-col',function(ev){ev.preventDefault();ev.stopPropagation();const b=$(this),k=b.data('key');if(active===k){closeFilter();return;}closeFilter();if(!widget){toast('Column filters unavailable.',true);return;}active=k;button=b;b.attr('aria-expanded','true');widget.setTitle(b.siblings('span').text());
 if(k==='issue_date')widget.dates(range,(which,v)=>{range[which]=v;page=1;load();});
 else if(['category','status'].includes(k)){const values=k==='status'?states:categories;const select=$('<select>',{class:'form-control form-control-sm'}).append($('<option>',{value:'',text:'All'}));values.forEach(v=>select.append($('<option>',{value:v,text:v})));select.val(filters[k]||'').on('change',function(){if(this.value)filters[k]=this.value;else delete filters[k];page=1;load();});widget.$control.empty().append(select);}
 else widget.search(filters[k]||'',v=>{if(v)filters[k]=v;else delete filters[k];page=1;scheduleLoad();},'Search...');
 widget.position(b);widget.$control.find('input,select').first().trigger('focus');
});
if(widget){widget.$popup.find('.bm-col-asc,.bm-col-desc').on('click',function(){if(!active)return;sort=active;desc=$(this).hasClass('bm-col-desc');closeFilter();page=1;load();});widget.$popup.find('.bm-col-clear').on('click',()=>{if(!active)return;delete filters[active];if(active==='issue_date')range={};if(sort===active){sort='id';desc=true;}closeFilter();page=1;load();});$(document).on('click.nrFilters',ev=>{if(!$(ev.target).closest(widget.$popup).length&&!$(ev.target).closest('.bm-account-col').length)closeFilter();}).on('keydown.nrFilters',ev=>{if(ev.key==='Escape')closeFilter();});}
root.on('click','[data-summary]',function(){const s=$(this).data('summary');if(s==='All')delete filters.status;else filters.status=s;page=1;load();});
$('#nrSize').on('change',()=>{page=1;load();});$('#nrReset').on('click',()=>{filters={};range={};sort='id';desc=true;page=1;closeFilter();load();});$('#nrRefresh').on('click',load);
async function detail(id){const r=await api(base+'/'+id),box=$('#nrDetails').empty(),events=$('#nrEvents').empty(),pdfs=$('#nrPdfs').empty();for(const k of ['serial','recipient','subject','category','issue_date','status','courier','tracking'])box.append($('<p>',{text:k.replaceAll('_',' ')+': '+(r[k]??'—')}));for(const k of ['Plot_No','Total_Amount','Paid_Amount','Short_Amount','Total_Fine','Due_Date'])box.append($('<p>',{text:k.replaceAll('_',' ')+': '+(r.notice_data?.variables?.[k]??'Not available')}));
 for(const ev of r.events||[]){events.append($('<p>',{class:'small mb-1',text:ev.created_at+' — '+ev.action+' — user '+ev.user_id+(ev.details?.method?' — '+ev.details.method:'')+(ev.details?.note?' — '+ev.details.note:'')+(ev.details?.delivery_date?' — Delivered '+ev.details.delivery_date:'')+(ev.details?.channel?' — '+ev.details.channel.toUpperCase():'')}));window.blueCorrespondenceFiles.links(events[0],base.replace(/\/records$/,''),id,ev.details?.proof,'Delivery proof');if(root.data('can-notice-print')&&ev.action==='PDF created'&&ev.details?.snapshot)pdfs.append($('<div>').append($('<a>',{href:base+'/'+id+'/pdf/'+encodeURIComponent(ev.details.snapshot),target:'_blank',rel:'noopener',text:ev.created_at+' · '+(ev.details.count===1?'Individual PDF':'Combined PDF ('+ev.details.count+' notices)')})));}
 if(!pdfs.children().length)pdfs.text('No linked PDF yet. Use Create PDF.');
 $('#nrFrame').attr('srcdoc','<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src &apos;none&apos;; style-src &apos;unsafe-inline&apos;"><style>body{font:16px/1.6 Arial;padding:12px}</style>'+r.body_html);$('#noticeDetailsModal').modal('show');
}
$('#noticeDetailsModal').on('hidden.bs.modal',()=>$('#nrFrame').removeAttr('srcdoc'));
async function electronic(id){
 const result=await api(base+'/'+id+'/electronic'),box=document.createElement('div');
 for(const channel of ['email','sms']){
  const data=result[channel],section=document.createElement('div');section.className='border rounded p-2 mb-2 text-left';
  const h=document.createElement('strong');h.textContent=channel.toUpperCase();section.append(h);
  const p=document.createElement('p');p.textContent=data.available?'Recipient: '+data.recipient+' · '+(data.mode==='array'?'SANDBOX (no external email)':data.mode):data.reason;section.append(p);
  if(data.available){
   const b=document.createElement('button');b.type='button';b.className='btn btn-sm btn-primary';b.textContent='Review '+channel.toUpperCase();
   b.addEventListener('click',async()=>{
    Swal.close();const confirm=await Swal.fire({title:'Confirm '+channel.toUpperCase()+' dispatch?',text:'Recipient: '+data.recipient+' · '+(data.mode==='array'?'Sandbox only. ':'')+data.body+(channel==='email'?' (Individual saved PDF attached.)':' (SMS contains notice reference, not a PDF.)'),icon:'warning',showCancelButton:true,confirmButtonText:data.mode==='array'?'Record sandbox':'Send to recipient'});
    if(!confirm.isConfirmed)return;
    try{$.blueUiFeedback.processing('Submitting delivery…');const response=await api(base+'/'+id+'/electronic','POST',{channel,expected_recipient:data.recipient,confirmed:true});await toast(response.message);await load();}catch(e){await toast(e.message,true);}
   });section.append(b);
  }
  box.append(section);
 }
 await Swal.fire({title:'Notice electronic delivery',html:box,showConfirmButton:false,showCloseButton:true});
}
async function createPdf(id){if(!await confirmAction('Create saved PDF?', 'Create a private PDF snapshot for this notice.'))return;$.blueUiFeedback.processing('Creating PDF…');const r=await api(base+'/'+id);const result=await api(root.data('print'),'POST',{ids:[id],layout:r.layout,preview:false});await toast('PDF saved. Open it from notice details.');await load();await detail(id);}
const form=$('#nrDispatchForm')[0];
function methodUI(){const show=form.elements.status.value==='Dispatched',courier=show&&form.elements.method.value==='Courier';$('#nrMethod').prop('hidden',!show);$('#nrCourier').prop('hidden',!courier);form.elements.courier.required=courier;form.elements.tracking.required=courier;const delivered=form.elements.status.value==='Delivered';$('#nrDelivery').prop('hidden',!delivered);form.elements.delivery_date.required=delivered;form.elements.delivery_date.value=delivered?window.blueCorrespondenceFiles.date():'';}
function openStatus(r){statusId=r.id;form.reset();const next=states[states.indexOf(r.status)+1];if(!next)return;$(form.elements.status).empty().append($('<option>',{value:next,text:next}));methodUI();$('#noticeDispatchModal').modal('show');}
$(form.elements.method).on('change',methodUI);
$(form).on('submit',async function(ev){ev.preventDefault();const btn=$(form).find('[type=submit]');if(btn.prop('disabled')||!$.blueUiFeedback?.validate($(form)))return;btn.prop('disabled',true);try{if(!await confirmAction('Update notice status?', 'Confirm the Hand/Courier status change.'))return;$.blueUiFeedback.processing('Updating notice…');await api(base+'/'+statusId+'/dispatch','POST',{...Object.fromEntries(new FormData(form)),proof:await window.blueCorrespondenceFiles.read(document.getElementById('nrProof'))});$('#noticeDispatchModal').modal('hide');await toast('Notice status updated.');await load();}catch(e){await $.blueUiFeedback.failure($(form),e.xhr,e.message);}finally{btn.prop('disabled',false);}});
load();
})();