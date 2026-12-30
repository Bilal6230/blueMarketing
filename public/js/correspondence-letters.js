(()=>{
'use strict';
const $=window.jQuery;if(!$)return;
const root=$('#letterRegister');if(!root.length)return;
const e=id=>$('#'+id)[0],form=e('letterForm'),body=$('#letterBody'),base=root.data('url');
$('body').addClass('bm-account-directory-page');
let page=1,editing=null,layout=null,profiles=[],statusId=null,seq=0,records=[],filters={},range={},sort='id',desc=true;
let inward=false,replySelected=null,replySeq=0;
const files=window.blueCorrespondenceFiles;
const keys=['serial','manual_no','issue_date','category','recipient','subject','status'];
async function api(url,method='GET',data){try{return await $.ajax({url,type:method,dataType:'json',contentType:'application/json',headers:{Accept:'application/json','X-CSRF-TOKEN':root.data('csrf')},...(data?{data:JSON.stringify(data)}:{})});}catch(x){const j=x.responseJSON||{},err=Error(Object.values(j.errors||{}).flat()[0]||j.message||'Request failed '+x.status);err.status=x.status;err.responseJSON=j;throw err;}}
function feedback(icon,msg,target){return $.blueUiFeedback.outcome(icon,msg,undefined,target);}
function ask(target,text){return $.blueUiFeedback.confirm({target,title:'Confirm save',text,confirmText:'Save'});}
function toast(msg,error=false){if(window.toastr){window.toastr[error?'error':'success'](msg);return;}if(window.Swal)window.Swal.fire({icon:error?'error':'success',text:msg});}
function act(label,fn,type='view'){const p={Edit:'edit',Issue:'issue'}[label];if(p&&!root.data('can-letter-'+p))return $();return $('<button>',{type:'button',class:'btn btn-sm btn-primary','data-blue-action-label':label,'data-blue-action-type':type,text:label}).on('click',async function(){const b=$(this);if(b.prop('disabled'))return;b.prop('disabled',true);try{await fn();}catch(err){toast(err.message,true);}finally{b.prop('disabled',false);}});}
function options(el,items){$(el).empty().append(items.map(([v,t])=>$('<option>',{value:v,text:t}))); }
let total=0,categories=[],summaryCounts={},stopLoading=null,filterTimer=null;
function scheduleLoad(){clearTimeout(filterTimer);filterTimer=setTimeout(load,250);}
function requestUrl(exportAll=false){const params=new URLSearchParams({...filters,...(range.from?{from:range.from}:{}),...(range.to?{to:range.to}:{}),sort,direction:desc?'desc':'asc',page:String(page),per_page:String(Number($('#letterSize').val())||25)});if(exportAll)params.set('export','1');return base+(inward?'/inward':'/records')+'?'+params.toString();}
async function exportRows(){const data=await api(requestUrl(true));return data.data.map(r=>keys.map(k=>(inward&&k==='serial'?r.assignee:r[k])??'').concat(''));}

const exports=$.blueModernDirectoryTools?.mount({card:root.find('.bm-account-card'),table:$('#letterTable'),title:'Official Dispatch Register',getRows:exportRows});
function render(){const list=records,size=Number($('#letterSize').val())||25;const start=(page-1)*size,rows=$('#letterRows').empty();$.blueActionMenu?.close();
for(const item of list){const tr=$('<tr>');for(const k of keys)tr.append($('<td>',{text:(inward&&k==='serial'?item.assignee:item[k])||'—'}));const td=$('<td>',{class:'blue-actions-cell'}).append(act('View',()=>view(item.id)));
if(inward){if(root.data('can-letter-create'))td.append(act('Create reply',()=>edit(null,item),'edit'));}else if(item.status==='Draft'){td.append(act('Edit',()=>edit(item.id),'edit'),act('Preview',async()=>{const r=await api(base+'/records/'+item.id+'/preview');$('#letterFrame').prop('srcdoc',r.html);e('letterPreview').showModal();}),act('Issue',async()=>{const yes=window.Swal? (await Swal.fire({title:'Issue letter?',text:'Content and print layout will become read-only.',icon:'warning',showCancelButton:true,confirmButtonText:'Issue'})).isConfirmed:confirm('Issue this letter permanently?');if(!yes)return;const r=await api(base+'/records/'+item.id+'/issue','POST',{});toast('Issued '+r.serial);await load();},'approve'));}else{if(root.data('can-letter-print'))td.append($('<a>',{href:base+'/records/'+item.id+'/pdf',target:'_blank',rel:'noopener',class:'btn btn-sm btn-primary','data-blue-action-label':'PDF / Reprint','data-blue-action-type':'print',text:'PDF / Reprint'}));if(item.status!=='Revoked'&&(root.data('can-letter-dispatch')||root.data('can-letter-revoke')))td.append(act('Status',()=>openStatus(item),'edit'));if(item.status!=='Revoked'&&root.data('can-letter-dispatch')&&root.data('can-letter-print'))td.append(act('Email / SMS',()=>openElectronic(item),'view'));}
rows.append(tr.append(td));}
if(!list.length)rows.append($('<tr>').append($('<td>',{colspan:8,class:'text-center text-muted py-4',text:'No letters found.'})));
exports?.refresh();$.blueActionMenu?.enhance(rows.find('.blue-actions-cell'));
const summary=$('#letterCount');summary.text('Showing '+(total?start+1:0)+'–'+Math.min(start+size,total)+' of '+total+' records');
$.blueVoucherPagination?.render({container:$('#letterPages'),summary,total,length:size,start,buttonClass:'dv-page-btn',onPage:n=>{page=Math.floor(n/size)+1;load();}});
root.find('.bm-account-col').each(function(){const k=$(this).data('key');$(this).toggleClass('is-filtered',!!filters[k]||sort===k||(k==='issue_date'&&!!(range.from||range.to)));});}
async function load(){clearTimeout(filterTimer);const current=++seq;stopLoading?.();stopLoading=$.blueModernDirectoryTools?.skeleton(root.find('.bm-account-table-wrap'));try{const data=await api(requestUrl());if(current!==seq)return;if(page>data.last_page){page=data.last_page;return await load();}records=data.data;total=data.total;categories=data.categories||[];summaryCounts=data.summary||{};stopLoading?.();stopLoading=null;render();}catch(err){if(current===seq){toast(err.message,true);}}finally{if(current===seq){stopLoading?.();stopLoading=null;}}}

const widget=$.financeVoucherComponents?.createFilter({kind:'heading',accent:'#2563eb'});let active=null,button=null;
function closeFilter(){widget?.close();button?.attr('aria-expanded','false');active=null;button=null;}
root.on('click','.bm-account-col',async function(ev){ev.preventDefault();ev.stopPropagation();const b=$(this),k=b.data('key');if(active===k){closeFilter();return;}closeFilter();if(!widget){toast('Column filter component unavailable. Refresh the page.',true);return;}active=k;button=b;b.attr('aria-expanded','true');const label=b.siblings('span').text();widget.setTitle(label);
if(k==='issue_date')widget.dates(range,(which,value)=>{range[which]=value;page=1;load();});
else if(['category','status'].includes(k)){const values=k==='status'?(inward?['Received']:['Draft','Issued','Printed','Hand Delivered','Couriered','Delivered','Revoked']):categories;const select=$('<select>',{class:'form-control form-control-sm'});options(select,[['','All'],...values.map(v=>[v,v])]);select.val(filters[k]||'').on('change',function(){if($(this).val())filters[k]=$(this).val();else delete filters[k];page=1;load();});widget.$control.empty().append(select);}
else widget.search(filters[k]||'',v=>{if(v)filters[k]=v;else delete filters[k];page=1;scheduleLoad();},'Search '+label+'...');
widget.position(b);widget.$control.find('input,select').first().trigger('focus');});
if(widget){widget.$popup.find('.bm-col-asc,.bm-col-desc').on('click',function(){if(!active)return;sort=active;desc=$(this).hasClass('bm-col-desc');closeFilter();page=1;load();});widget.$popup.find('.bm-col-clear').on('click',()=>{if(!active)return;delete filters[active];if(active==='issue_date')range={};if(sort===active){sort='id';desc=true;}closeFilter();page=1;load();});$(document).on('click.letterFilters',ev=>{if(!$(ev.target).closest(widget.$popup).length&&!$(ev.target).closest('.bm-account-col').length)closeFilter();}).on('keydown.letterFilters',ev=>{if(ev.key==='Escape')closeFilter();});}
$('#letterSize').on('change',()=>{page=1;load();});$('#letterReset').on('click',()=>{filters={};range={};sort='id';desc=true;page=1;$('#letterSize').val('25');closeFilter();load();});
async function lists(){const [cats,p,t,people]=await Promise.all([api(base+'/categories'),root.data('can-profile-view')?api(root.data('profiles')):Promise.resolve([]),root.data('can-template-view')?api(root.data('templates')):Promise.resolve({data:[]}),(root.data('can-letter-create')||root.data('can-letter-edit'))?api(base+'/people'):Promise.resolve({signatories:[]})]);categories=cats;profiles=p;options(e('letter_category'),cats.map(x=>[x,x]));options(e('letterProfile'),[['','Select profile'],...p.map(x=>[x.id,x.name])]);options(e('letterTemplate'),[['','Choose template'],...t.data.map(x=>[x.id,x.name])]);options(e('letterSignatory'),[['','No named signatory'],...people.signatories.map(x=>[x.id,x.name])]);}
body.summernote({height:220,toolbar:[['font',['fontname','fontsize','bold','italic','underline','clear']],['para',['ul','ol','paragraph']],['insert',['table']],['history',['undo','redo']],['direction',['rtl','ltr']]],fontNames:['Arial','Times New Roman','Noto Nastaliq Urdu','Jameel Noori Nastaleeq'],fontNamesIgnoreCheck:['Noto Nastaliq Urdu','Jameel Noori Nastaleeq'],buttons:{rtl:()=>$.summernote.ui.button({contents:'Urdu RTL',click:()=>{body.summernote('editor.formatBlock','p');body.summernote('fontName','Noto Nastaliq Urdu');body.summernote('justifyRight');const n=window.getSelection()?.anchorNode;const p=(n?.nodeType===1?n:n?.parentElement)?.closest('p');if(p){p.dir='rtl';p.lang='ur';}}}).render(),ltr:()=>$.summernote.ui.button({contents:'English LTR',click:()=>{body.summernote('editor.formatBlock','p');body.summernote('fontName','Arial');body.summernote('justifyLeft');const n=window.getSelection()?.anchorNode;const p=(n?.nodeType===1?n:n?.parentElement)?.closest('p');if(p){p.dir='ltr';p.lang='en';}}}).render()}});
async function edit(id=null,reply=null){const dialog=e('letterDialog');if(dialog.open)return;form.hidden=true;e('letterLoading').hidden=false;e('letterTitle').textContent=id?'Edit draft':'New letter';dialog.showModal();try{await lists();form.reset();editing=id;layout=null;replySelected=reply?{id:reply.id,diary:reply.manual_no,subject:reply.subject}:null;body.summernote('code','<p><br></p>');e('letterError').textContent='';e('letterTitle').textContent=id?'Edit draft':'New letter';const d=new Date();form.elements.issue_date.value=d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');
if(id){const r=await api(base+'/records/'+id);if(r.status!=='Draft')throw Error('Letter is not a draft');for(const k of ['recipient','subject','contact','address','manual_no','issue_date','category'])form.elements[k].value=r[k]||'';layout=r.layout;options(e('letterProfile'),[['saved','Saved draft layout'],...profiles.map(x=>[x.id,x.name])]);e('letterProfile').value='saved';body.summernote('code',r.body_html);const m=r.metadata||{};$(form).find('[name=recipient_email]').val(m.recipient_email||'');$(form).find('[name=recipient_phone]').val(m.recipient_phone||'');for(const k of ['cc','your_reference','enclosures'])form.elements[k].value=m[k]||'';form.elements.signatory_id.value=m.signatory?.id||'';replySelected=m.reply_to||null;}if(reply){form.elements.recipient.value=reply.recipient||'';form.elements.subject.value='Re: '+reply.subject;}await replyOptions('');
if(!id&&profiles.length===1){e('letterProfile').value=String(profiles[0].id);layout=profiles[0].layout;}if(!id&&!profiles.length)e('letterError').textContent='No saved letterhead profile is available. Configure a profile in Letterhead Editor or contact your administrator.';}catch(err){await feedback('error',err.message,dialog);dialog.close();}finally{e('letterLoading').hidden=true;form.hidden=false;}}
e('letterProfile').onchange=()=>{const p=profiles.find(x=>String(x.id)===e('letterProfile').value);if(p)layout=p.layout;else if($('#letterProfile').val()!=='saved')layout=null;};
e('letterTemplate').onchange=async()=>{try{if(e('letterTemplate').value){const r=await api(root.data('templates')+'/'+e('letterTemplate').value);if(r.category==='Cancellation Notice')throw Error('Generate a cancellation notice from the recorded cancelled Plot Sale.');body.summernote('code',r.body_html);}}catch(err){toast(err.message,true);}};
form.onsubmit=async ev=>{ev.preventDefault();e('letterSave').disabled=true;e('letterError').textContent='';try{if(!form.checkValidity())throw Error('Complete all required fields.');if(!layout)throw Error('Choose a saved letterhead profile');if(body.summernote('isEmpty'))throw Error('Enter the letter body.');if(!await ask(e('letterDialog'),'Save this letter draft?'))return;await api(base+'/records'+(editing?'/'+editing:''),editing?'PUT':'POST',{...Object.fromEntries(new FormData(form)),body_html:body.summernote('code'),layout,attachments:await files.read(e('letterAttachments'))});await feedback('success','Draft saved',e('letterDialog'));e('letterDialog').close();page=1;await load();}catch(err){await feedback('error',err.message,e('letterDialog'));}finally{e('letterSave').disabled=false;}};
async function view(id,received=inward){const r=await api(base+(received?'/inward/':'/records/')+id),box=e('letterDetails');box.replaceChildren();for(const k of ['serial','manual_no','recipient','contact','address','subject','category','issue_date','status','courier','tracking']){const p=document.createElement('p');p.textContent=k.replaceAll('_',' ')+': '+(r[k]||'—');box.append(p);}const m=r.metadata||{};for(const [key,value] of Object.entries({CC:m.cc,'Your reference':m.your_reference,Enclosures:m.enclosures,Signatory:m.signatory?.name,Assignee:m.assignee?.name,'Reply to diary':m.reply_to?.diary})){if(value){const p=document.createElement('p');p.textContent=key+': '+value;box.append(p);}}files.links(box,base,id,m.attachments);const linked=(id,label,direction)=>{const b=document.createElement('button');b.type='button';b.className='btn btn-sm btn-outline-primary mr-2 mb-2';b.textContent=label;b.addEventListener('click',async()=>{e('letterView').close();try{await view(id,direction);}catch(err){toast(err.message,true);}});box.append(b);};
if(m.reply_to)linked(m.reply_to.id,'View incoming diary '+m.reply_to.diary,true);
for(const reply of r.replies||[])linked(reply.id,'Outgoing reply: '+(reply.serial||'Draft')+' — '+reply.subject+' ('+reply.status+')',false);const frame=document.createElement('iframe');frame.setAttribute('sandbox','');frame.style.width='100%';frame.style.height='260px';frame.srcdoc='<meta http-equiv="Content-Security-Policy" content="default-src \'none\'; style-src \'unsafe-inline\'">'+r.body_html;box.append(frame);for(const a of r.events){const p=document.createElement('p');p.textContent=a.created_at+' — '+a.action+' — user '+a.user_id+(a.details?.delivery_date?' — Delivered '+a.details.delivery_date:'')+(a.details?.channel?' — '+a.details.channel:'')+(a.details?.provider_reference?' — Provider reference '+a.details.provider_reference:'');box.append(p);files.links(box,base,id,a.details?.proof,'Delivery proof');}e('letterView').showModal();}
async function openElectronic(item){
 const dialog=e('letterElectronic'),$options=$('#letterElectronicOptions').empty();dialog.showModal();
 const endpoint=base+'/records/'+item.id+'/electronic';
 try{
  const review=await api(endpoint);
  for(const channel of ['email','sms']){
   const info=review[channel],$box=$('<div>',{class:'border rounded p-3 mb-2'}).append($('<strong>').text(channel.toUpperCase()));
   if(!info.available){$box.append($('<p>',{class:'text-muted mb-0',text:info.reason}));$options.append($box);continue;}
   $box.append($('<p>',{text:'To: '+info.recipient}),$('<p>',{class:'text-muted',text:info.mode==='array'?'Sandbox: no real email will be sent.':info.body}));
   const $send=$('<button>',{type:'button',class:'btn btn-primary btn-sm',text:'Review and send '+channel.toUpperCase()});
   $send.on('click',async function(){
    if($send.prop('disabled'))return;$send.prop('disabled',true);
    try{
     if(!await $.blueUiFeedback.confirm({target:dialog,title:'Confirm '+channel.toUpperCase()+' dispatch',text:'Send issued letter '+info.serial+' to '+info.recipient+'?',confirmText:'Send'})){$send.prop('disabled',false);return;}
     const result=await api(endpoint,'POST',{channel,expected_recipient:info.recipient,confirmed:true});
     await feedback('success',result.message,dialog);dialog.close();await load();
    }catch(err){await feedback('error',err.message,dialog);dialog.close();await load();}
   });$options.append($box.append($send));
  }
 }catch(err){$options.text(err.message);}
}
function openStatus(item){statusId=item.id;const f=e('letterStatusForm');f.reset();const choices=item.status==='Issued'?['Printed','Revoked']:item.status==='Printed'?['Hand Delivered','Couriered','Revoked']:item.status==='Couriered'?['Delivered','Revoked']:['Revoked'];options(f.elements.status,choices.filter(x=>root.data(x==='Revoked'?'can-letter-revoke':'can-letter-dispatch')).map(x=>[x,x]));e('letterStatusError').textContent='';deliveryUI();e('letterStatus').showModal();}
e('letterStatusForm').onsubmit=async ev=>{ev.preventDefault();try{if(!ev.target.checkValidity())throw Error('Complete all required fields.');if(!await ask(e('letterStatus'),'Confirm dispatch status change?'))return;await api(base+'/records/'+statusId+'/status','POST',{...Object.fromEntries(new FormData(ev.target)),proof:await files.read(e('letterProof'))});await feedback('success','Status updated',e('letterStatus'));e('letterStatus').close();await load();}catch(err){await feedback('error',err.message,e('letterStatus'));}};
e('letterCategoryAdd').onclick=()=>{e('letterCategoryForm').reset();e('letterCategoryError').textContent='';e('letterCategory').showModal();};e('letterCategoryForm').onsubmit=async ev=>{ev.preventDefault();const f=ev.target,b=f.querySelector('[type=submit]'),dialog=e('letterCategory');if(b.disabled)return;b.disabled=true;try{const name=f.elements.name.value.trim();if(!name||name.length>100)throw Error('Enter a category name (1–100 characters).');if(!await $.blueUiFeedback.confirmForm(f,{target:dialog,title:'Confirm save',text:'Save this category?',confirmText:'Save'},'create-letter-category'))return;const result=await api(base+'/categories','POST',{name});$.blueUiFeedback.reportForm(f,'create-letter-category',result.ok===true?'success':'unknown',result.ok===true?'Category saved.':'Server did not confirm category creation. Check the original page.');await feedback('success','Category saved',dialog);dialog.close();await lists();}catch(err){$.blueUiFeedback.reportFormFailure(f,'create-letter-category',err,'Unable to save category. Check the validation or error message.');await feedback('error',err.message,dialog.open?dialog:undefined);}finally{b.disabled=false;}};
function deliveryUI(){const f=e('letterStatusForm'),show=['Hand Delivered','Delivered'].includes(f.elements.status.value);e('letterDeliveryFields').hidden=!show;f.elements.delivery_date.required=show;f.elements.delivery_date.value=show?files.date():'';}
e('letterStatusForm').elements.status.addEventListener('change',deliveryUI);
async function replyOptions(query){
 const token=++replySeq,prior=e('letterReply').value,r=await api(base+'/inward/options?search='+encodeURIComponent(query));
 if(token!==replySeq)return;
 const selected=replySelected,items=r.data.map(x=>[String(x.id),x.manual_no+' — '+x.subject]);
 if(selected&&!items.some(x=>x[0]===String(selected.id)))items.unshift([String(selected.id),selected.diary+' — '+selected.subject]);
 options(e('letterReply'),[['','No linked incoming letter'],...items]);e('letterReply').value=selected?String(selected.id):prior;
}
let replyTimer;
$('#replySearch').on('input',function(){clearTimeout(replyTimer);replyTimer=setTimeout(()=>replyOptions(this.value).catch(err=>toast(err.message,true)),250);});
$('#letterReply').on('change',function(){const opt=this.selectedOptions[0];replySelected=this.value?{id:this.value,diary:opt.textContent,subject:''}:null;});
function setDirection(value){
 if(inward===value)return;inward=value;filters={};range={};sort='id';desc=true;page=1;closeFilter();
 $('#letterOutwardTab').toggleClass('btn-primary',!inward).toggleClass('btn-outline-primary',inward).attr('aria-pressed',String(!inward));
 $('#letterInwardTab').toggleClass('btn-primary',inward).toggleClass('btn-outline-primary',!inward).attr('aria-pressed',String(inward));
 $('#letterNew').text(inward?'Receive letter':'New letter');
 const labels={serial:inward?'Assigned to':'System Serial',manual_no:inward?'Diary No':'Letterhead No',issue_date:inward?'Received Date':'Issue Date',recipient:inward?'Sender':'Recipient'};
 for(const [k,label] of Object.entries(labels)){const b=root.find('.bm-account-col[data-key="'+k+'"]');b.siblings('span').text(label);b.attr('aria-label','Sort or filter '+label);}
 root.find('.bm-account-col[data-key="serial"]').toggle(!inward);load();
}
$('#letterInwardTab').on('click',()=>setDirection(true));$('#letterOutwardTab').on('click',()=>setDirection(false));
async function openInward(){
 const f=e('inwardForm');f.reset();f.elements.issue_date.value=files.date();
 const [cats,people]=await Promise.all([api(base+'/categories'),api(base+'/people')]);
 options(f.elements.category,cats.map(x=>[x,x]));options(f.elements.assignee_id,[['','Select employee'],...people.assignees.map(x=>[x.id,x.name])]);e('inwardDialog').showModal();
}
e('inwardForm').onsubmit=async ev=>{ev.preventDefault();const f=ev.target,b=f.querySelector('button[type=submit]'),dialog=e('inwardDialog');if(b.disabled)return;b.disabled=true;try{
 if(!f.checkValidity())throw Error('Complete all required fields.');
 if(!await ask(dialog,'Record this received letter and assignee?'))return;
 const data=Object.fromEntries(new FormData(f));data.body_html=$('<div>').text(data.body_html).html();data.attachments=await files.read(e('inwardFiles'));
 await api(base+'/inward','POST',data);await feedback('success','Received letter saved',dialog);dialog.close();page=1;await load();
 }catch(err){await feedback('error',err.message,dialog);}finally{b.disabled=false;}};
$('#letterNew').on('click',()=> (inward?openInward():edit()).catch(err=>toast(err.message,true)));root.on('click','[data-close]',function(){e($(this).data('close')).close();});load();
})();