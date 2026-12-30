(function($){
'use strict';
$(function(){
 const root=$('#noticeAudience');if(!root.length)return;
 $('body').addClass('bm-account-directory-page');
 const table=$('#noticeTable'),rows=$('#noticeRows'),size=$('#noticeSize'),summary=$('#noticeCount');
 const keys=['booking_id','plot_no','block_name','customer_name','phone','plot_size','booking_date','sale_cents','paid_cents','transferred_credit_cents','pending_cents','due_cents','short_cents','fine_outstanding_cents','oldest_unpaid_date','overdue_days','upcoming_cents','next_unpaid_date','evidence_status'];
 const moneyKeys=keys.filter(k=>k.endsWith('_cents'));
 const display=(r,k)=>r[k]===null||r[k]===undefined?'—':moneyKeys.includes(k)?(Number(r[k])/100).toLocaleString('en-PK',{minimumFractionDigits:2,maximumFractionDigits:2}):String(r[k]);
 let filters={},sort='booking_id',direction='desc',page=1,seq=0,pending=null,timer=null,exportRows=[];
 const notify=message=>{if(window.toastr)toastr.error(message);else if(window.Swal)Swal.fire({icon:'error',text:message});};
 const tools=$.blueModernDirectoryTools.mount({table,card:root.find('.bm-account-card'),title:'Notice Audience',getRows:()=>exportRows});
 const widget=$.financeVoucherComponents.createFilter({kind:'heading',accent:'#2563eb'});
 let active=null,button=null,blocks=[],selected=new Set(),eligible=new Set(),busy=true,validating=false;
 function syncSelection(){
  $('#noticeCompose').prop('disabled',busy||validating||!selected.size||selected.size>150);
  $('#noticeVariables').prop('disabled',busy||validating||selected.size!==1);
  $('#noticeSelected').text('Selected: '+selected.size+' / '+eligible.size);
  $('#noticeSelectAll').prop({checked:eligible.size>0&&selected.size===eligible.size,indeterminate:selected.size>0&&selected.size<eligible.size,disabled:busy||validating||!eligible.size});
  $('#noticeClearSelection,#noticeValidate').prop('disabled',busy||validating||!selected.size);
  rows.find('.notice-recipient').each(function(){const id=Number($(this).val());$(this).prop({checked:selected.has(id),disabled:busy||validating||!eligible.has(id)});});
 }
 function clearSelection(){selected.clear();syncSelection();}
 function applyEligibility(ids){eligible=new Set(root.data('can-notice-generate')?(ids||[]).map(Number):[]);selected=new Set([...selected].filter(id=>eligible.has(id)));syncSelection();}

 function close(){widget.close();button?.attr('aria-expanded','false');button=null;active=null;}
 function params(p=page,per=Number(size.val())){return {...filters,sort,direction,page:p,per_page:per};}
 function request(data){return $.ajax({url:root.data('url'),data,dataType:'json',headers:{Accept:'application/json'}});}
 function render(data){
  blocks=data.blocks||[];applyEligibility(data.selectable_ids);
  rows.empty();data.data.forEach(r=>{const tr=$('<tr>');const id=Number(r.booking_id);tr.append($('<td>',{class:'text-center'}).append($('<input>',{type:'checkbox',class:'notice-recipient',value:id,'aria-label':'Select booking '+id,title:eligible.has(id)?'Select recipient':'Ledger review required for financial notice'})));keys.forEach(k=>{const td=$('<td>',{text:display(r,k)});if(moneyKeys.includes(k))td.addClass('text-right');if(k==='evidence_status'){td.attr('title',r.evidence_reason||'Verified against ledger').addClass(r[k]==='Verified'?'text-success':r[k]==='Not required'?'text-muted':'text-danger');if(r.evidence_reason){const reason={NOTICE_SCHEDULE_TOTAL_MISMATCH:'The installment schedule total differs from the approved booking sale price. Review the booking installment schedule and approved sale amount before issuing a financial notice. No notice or fine will be created until reconciled.',FINE_TYPE_MAPPING_REQUIRED:'Finance fine types are not configured for this project. Ask the administrator to confirm penalty charge types before issuing financial notices.',FINE_TYPE_MAPPING_INVALID:'Configured fine types no longer match available charge types; ask the administrator to review the project mapping.'}[r.evidence_reason]||r.evidence_reason;td.append($('<small>',{class:'d-block text-muted',text:reason}));}}tr.append(td);});rows.append(tr);});
  if(!data.data.length)rows.append($('<tr>').append($('<td>',{colspan:keys.length+1,class:'text-center text-muted py-4',text:'No eligible sold plots found.'})));
  tools?.refresh();syncSelection();$('#noticeAsOf').text(filters.mode==='general'?'General circular · all eligible sold plots':'As of '+(data.as_of||'')+' · upcoming '+data.upcoming_days+' days · Unverified amounts hidden');
  summary.text('Showing '+(data.from||0)+'–'+(data.to||0)+' of '+data.total+' records');
  $.blueVoucherPagination.render({container:$('#noticePages'),summary,total:data.total,length:Number(size.val()),start:(data.current_page-1)*Number(size.val()),buttonClass:'dv-page-btn',onPage:start=>{page=Math.floor(start/Number(size.val()))+1;load();}});
  table.find('.bm-account-col').each(function(){const k=$(this).data('key');$(this).toggleClass('is-filtered',!!filters[k]||sort===k||(k==='booking_date'&&!!(filters.from||filters.to))||(k==='oldest_unpaid_date'&&!!(filters.due_from||filters.due_to))||(k==='overdue_days'&&!!filters.min_overdue_days)||(k==='upcoming_cents'&&filters.mode==='upcoming'));});
 }
 async function load(){
  const token=++seq;busy=true;syncSelection();if(pending)pending.abort();exportRows=[];root.find('.bm-modern-export-btn').not('.bm-modern-col-toggle').prop('disabled',true);
  const stop=$.blueModernDirectoryTools.skeleton(root.find('.bm-account-table-wrap'));
  try{
   pending=request(params());const data=await pending;if(token!==seq)return;
   if(page>data.last_page){page=data.last_page;load();return;}
   render(data);
   // The shared export toolbar is synchronous. Prepare all filtered rows,
   // keeping it disabled until the complete export dataset is available.
   const query=params(1,100);let all=[],p=1,last=1;
   do{pending=request({...query,page:p});const result=await pending;if(token!==seq)return;all=all.concat(result.data);last=result.last_page;p++;}while(p<=last);
   exportRows=all.map(r=>['',...keys.map(k=>display(r,k))]);root.find('.bm-modern-export-btn').not('.bm-modern-col-toggle').prop('disabled',false);
  }catch(e){if(token===seq&&e.statusText!=='abort'){notify(e.responseJSON?.message||'Unable to load notice audience.');rows.empty().append($('<tr>').append($('<td>',{colspan:keys.length+1,text:'Unable to load records. Click Refresh.'})));summary.text('Load failed');eligible.clear();selected.clear();syncSelection();}}
  finally{if(token===seq){stop?.();busy=false;syncSelection();}}
 }
 function reload(preserve=false){if(preserve!==true){selected.clear();eligible.clear();}busy=true;syncSelection();++seq;if(pending)pending.abort();root.find('.bm-modern-export-btn').not('.bm-modern-col-toggle').prop('disabled',true);page=1;clearTimeout(timer);timer=setTimeout(load,250);}
 table.on('click','.bm-account-col',function(e){
  e.preventDefault();e.stopPropagation();const b=$(this),k=b.data('key');
  if(active===k){close();return;}close();active=k;button=b;b.attr('aria-expanded','true');const label=b.siblings('span').text();widget.setTitle(label);
  if(filters.mode==='general'&&(moneyKeys.includes(k)||['oldest_unpaid_date','overdue_days','next_unpaid_date','evidence_status'].includes(k))){widget.$control.empty().append($('<small>',{text:'Switch off General Circular to use financial filters.'}));widget.$sort.hide();widget.position(b);return;}
  widget.$sort.show();
  if(k==='block_name'){
   widget.$control.empty();const sel=$('<select>',{class:'form-control form-control-sm','aria-label':'Block'}).append($('<option>',{value:'',text:'All blocks'}));blocks.slice().sort().forEach(v=>sel.append($('<option>',{value:v,text:v})));sel.val(filters.block_name||'').on('change',()=>{if(sel.val())filters.block_name=sel.val();else delete filters.block_name;reload();});widget.$control.append(sel);if(!blocks.length)widget.$control.append($('<small>',{class:'text-muted',text:'No confirmed block mappings configured.'}));
  }else if(k==='upcoming_cents'){
   widget.$control.empty();const sel=$('<select>',{class:'form-control form-control-sm','aria-label':'Upcoming installments'});[['','All records (7-day amount)'],['7','Next 7 days'],['10','Next 10 days'],['custom','Custom days']].forEach(([v,t])=>sel.append($('<option>',{value:v,text:t})));
   const current=filters.mode==='upcoming'?String(filters.upcoming_days||7):'';sel.val(['','7','10'].includes(current)?current:'custom');const custom=$('<input>',{type:'number',min:1,max:365,class:'form-control form-control-sm mt-2',placeholder:'Days','aria-label':'Custom upcoming days'}).val(current).toggle(sel.val()==='custom');
   function set(v){if(v){filters.mode='upcoming';filters.upcoming_days=v;}else{delete filters.mode;delete filters.upcoming_days;}delete filters.upcoming_cents;reload();}
   sel.on('change',()=>{custom.toggle(sel.val()==='custom');if(sel.val()!=='custom')set(sel.val());else custom.trigger('focus');});custom.on('input',()=>{if(/^[1-9]\d*$/.test(custom.val())&&Number(custom.val())<=365)set(custom.val());});widget.$control.append(sel,custom);
  }else if(k==='next_unpaid_date'){widget.$control.empty().append($('<small>',{text:'Select the upcoming window using Upcoming Amount. Sort by date above.'}));}
  else if(k==='booking_date')widget.dates(filters,(which,v)=>{if(v)filters[which]=v;else delete filters[which];reload();});
  else if(k==='oldest_unpaid_date')widget.dates({from:filters.due_from,to:filters.due_to},(which,v)=>{const key='due_'+which;if(v)filters[key]=v;else delete filters[key];reload();});
  else if(k==='overdue_days'){
   widget.$control.empty();const select=$('<select>',{class:'form-control form-control-sm','aria-label':'Minimum overdue days'});[['','All ages'],['30','30+ days'],['60','60+ days'],['90','90+ days'],['custom','Custom minimum']].forEach(([v,t])=>select.append($('<option>',{value:v,text:t})));
   const current=String(filters.min_overdue_days||'');select.val(['','30','60','90'].includes(current)?current:'custom');
   const custom=$('<input>',{type:'number',min:1,max:36500,class:'form-control form-control-sm mt-2',placeholder:'Minimum days','aria-label':'Custom minimum overdue days'}).val(current).toggle(select.val()==='custom');
   function set(v){if(v)filters.min_overdue_days=v;else delete filters.min_overdue_days;reload();}
   select.on('change',()=>{const v=select.val();custom.toggle(v==='custom');if(v!=='custom')set(v);else custom.trigger('focus');});custom.on('input',()=>{const v=custom.val();if(/^[1-9]\d*$/.test(v)&&Number(v)<=36500)set(v);});widget.$control.append(select,custom);
  }else if(k==='evidence_status'){
   widget.$control.empty();const select=$('<select>',{class:'form-control form-control-sm','aria-label':'Ledger status'});['','Verified','Review required'].forEach(v=>select.append($('<option>',{value:v,text:v||'All statuses'})));select.val(filters[k]||'').on('change',()=>{if(select.val())filters[k]=select.val();else delete filters[k];reload();});widget.$control.append(select);
  }else widget.search(filters[k]||'',v=>{if(moneyKeys.includes(k)&&v&&!/^\d{1,12}(\.\d{1,2})?$/.test(v))return;if(k==='booking_id'&&v&&!/^[1-9]\d*$/.test(v))return;if(v)filters[k]=v;else delete filters[k];reload();},moneyKeys.includes(k)?'Exact amount (Rs.)':'Search '+label+'...');
  widget.position(b);widget.$control.find('input').first().trigger('focus');
 });
 widget.$popup.find('.bm-col-asc,.bm-col-desc').on('click',function(){if(!active)return;sort=active;direction=$(this).hasClass('bm-col-desc')?'desc':'asc';close();reload();});
 widget.$popup.find('.bm-col-clear').on('click',()=>{if(!active)return;delete filters[active];if(active==='booking_date'){delete filters.from;delete filters.to;}if(active==='oldest_unpaid_date'){delete filters.due_from;delete filters.due_to;}if(active==='overdue_days')delete filters.min_overdue_days;if(active==='upcoming_cents'){if(filters.mode==='upcoming')delete filters.mode;delete filters.upcoming_days;}if(sort===active){sort='booking_id';direction='desc';}close();reload();});
 $(document).on('click.noticeAudience',e=>{if(!$(e.target).closest(widget.$popup).length&&!$(e.target).closest('.bm-account-col').length)close();}).on('keydown.noticeAudience',e=>{if(e.key==='Escape')close();});
 $('#noticeGeneral').on('click',()=>{close();if(filters.mode==='general')delete filters.mode;else{moneyKeys.concat(['min_overdue_days','due_from','due_to','upcoming_days','evidence_status']).forEach(k=>delete filters[k]);filters.mode='general';if(moneyKeys.includes(sort)||['overdue_days','oldest_unpaid_date','next_unpaid_date','evidence_status'].includes(sort)){sort='booking_id';direction='desc';}}$('#noticeGeneral').attr('aria-pressed',String(filters.mode==='general')).toggleClass('active',filters.mode==='general');reload();});
 size.on('change',()=>reload(true));$('#noticeReload').on('click',()=>reload(true));$('#noticeReset').on('click',()=>{close();filters={};$('#noticeGeneral').removeClass('active').attr('aria-pressed','false');sort='booking_id';direction='desc';size.val('25');reload();});
 rows.on('change','.notice-recipient',function(){const id=Number($(this).val());if(!busy&&!validating&&eligible.has(id)){if(this.checked)selected.add(id);else selected.delete(id);}syncSelection();});
 $('#noticeSelectAll').on('change',function(){if(!busy&&!validating){selected=this.checked?new Set(eligible):new Set();}syncSelection();});
 $('#noticeClearSelection').on('click',clearSelection);
 let composeContext=null,composeBusy=false,approvedPayload=null,composeKey=null;
 const modal=$('#noticeComposeModal'),body=$('#noticeBody'),resultBox=$('#noticeComposeResult'),frame=$('#noticeComposeFrame');
 let previewDocs=[],previewIndex=0,generated=false,printProfiles=[],printing=false;
 const printSettings=$('#noticePrintSettings');
 function applyPrintLayout(layout){
  for(const k of ['size','w','h','top','right','bottom','left','font','line']){
   const el=$('#noticePrint'+k[0].toUpperCase()+k.slice(1));if(layout[k]!=null)el.val(layout[k]);
  }
  for(const k of ['serial','date','qr'])$('#noticePrint'+(k==='qr'?'Qr':k[0].toUpperCase()+k.slice(1))).prop('checked',!!layout[k]);
  $('#noticePrintDimensions').prop('hidden',$('#noticePrintSize').val()!=='custom');
 }
 async function loadPrintProfiles(){
  const select=$('#noticePrintProfile').empty().append($('<option>',{value:'',text:'Custom settings'}));printProfiles=[];
  applyPrintLayout({size:'a4',w:210,h:297,top:25,right:20,bottom:25,left:20,font:12,line:1.6,serial:false,date:false,qr:false});
  try{printProfiles=root.data('can-profile-view')?await $.getJSON(root.data('profiles')):[];printProfiles.forEach(p=>select.append($('<option>',{value:p.id,text:p.name})));}
  catch(e){notify('Could not load letterhead profiles. Custom settings remain available.');}
 }
 $('#noticePrintProfile').on('change',function(){const profile=printProfiles.find(p=>String(p.id)===this.value);if(profile)applyPrintLayout(profile.layout);});
 $('#noticePrintSize').on('change',()=>$('#noticePrintDimensions').prop('hidden',$('#noticePrintSize').val()!=='custom'));
 printSettings.on('input change','input,select',function(){if(this.id!=='noticePrintProfile')$('#noticePrintProfile').val('');$('#noticePdfLink').empty();});
 function currentPrintLayout(){
  const layout={size:$('#noticePrintSize').val()};
  for(const k of ['w','h','top','right','bottom','left','font','line']){
   const v=$('#noticePrint'+k[0].toUpperCase()+k.slice(1)).val();if(v===''||!Number.isFinite(Number(v)))throw Error('Enter valid '+k+'.');layout[k]=Number(v);
  }
  for(const k of ['serial','date','qr'])layout[k]=$('#noticePrint'+(k==='qr'?'Qr':k[0].toUpperCase()+k.slice(1))).prop('checked');
  return layout;
 }
 async function printNotice(all,preview){
  if(printing||!generated||!previewDocs.length)return;
  let layout;try{layout=currentPrintLayout();}catch(e){notify(e.message);return;}
  const ids=all?previewDocs.map(d=>d.id):[previewDocs[previewIndex].id];
  printing=true;printSettings.find('input,select,button').prop('disabled',true);
  $('#noticePdfLink').text(preview?'Preparing paper preview…':'Rendering PDF…');
  try{
   const response=await $.ajax({url:root.data('print'),method:'POST',contentType:'application/json',dataType:'json',headers:{Accept:'application/json','X-CSRF-TOKEN':root.data('csrf')},data:JSON.stringify({ids,layout,preview})});
   if(preview){frame.attr('srcdoc',response.html).prop('hidden',false);$('#noticePdfLink').text('Paper preview ready.');}
   else $('#noticePdfLink').empty().append($('<a>',{href:response.url,target:'_blank',rel:'noopener',text:'Open / Print PDF ('+response.count+' notices)'}));
  }catch(e){$('#noticePdfLink').empty();notify(e.responseJSON?.message||'PDF request failed. Generated notices remain saved.');}
  finally{printing=false;printSettings.find('input,select,button').prop('disabled',false);}
 }
 $('#noticePaperPreview').on('click',()=>printNotice(false,true));
 $('#noticeSinglePdf').on('click',()=>printNotice(false,false));
 $('#noticeBulkPdf').on('click',()=>printNotice(true,false));
 function showRecipient(index){
  previewIndex=index;const d=previewDocs[index];const picker=$('#noticePreviewRecipient');
  picker.val(String(index));$('#noticePreviewPrev').prop('disabled',!d||index===0);$('#noticePreviewNext').prop('disabled',!d||index>=previewDocs.length-1);
  frame.prop('hidden',!d);$('#noticeComposeEmpty').prop('hidden',!!d);
  if(!d){frame.removeAttr('srcdoc');return;}
  frame.attr('srcdoc','<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src &apos;none&apos;; style-src &apos;unsafe-inline&apos;"><style>body{font:16px/1.6 Arial;padding:24px;margin:0;overflow-wrap:anywhere}table{max-width:100%} [lang=ur]{font-family:Noto Nastaliq Urdu,Jameel Noori Nastaleeq,serif}</style>'+d.html);
 }
 function setDocuments(docs,issued){
  previewDocs=docs;$('#noticePreviewTitle').text(issued?'Generated notice':'Recipient preview — not issued');
  const picker=$('#noticePreviewRecipient').empty();docs.forEach((d,i)=>picker.append($('<option>',{value:i,text:(i+1)+' / '+docs.length+' · Booking '+d.booking_id+(d.serial?' · '+d.serial:'')})));
  picker.prop('disabled',!docs.length);showRecipient(0);
 }
 $('#noticePreviewPrev').on('click',()=>showRecipient(Math.max(0,previewIndex-1)));
 $('#noticePreviewNext').on('click',()=>showRecipient(Math.min(previewDocs.length-1,previewIndex+1)));
 $('#noticePreviewRecipient').on('change',function(){showRecipient(Number(this.value));});
 function invalidateCompose(){if(generated)return;approvedPayload=null;$('#noticeIssue').prop('disabled',true);setDocuments([],false);resultBox.empty();}
 function composeRequest(payload){return $.ajax({url:root.data('compose'),method:'POST',contentType:'application/json',dataType:'json',headers:{Accept:'application/json','X-CSRF-TOKEN':root.data('csrf')},data:JSON.stringify(payload)});}
 function payload(){return {...composeContext,body_html:body.summernote('code'),subject:$('#noticeSubject').val(),category:$('#noticeCategory').val(),deadline:$('#noticeIssueDeadline').val()||null,request_key:composeKey};}
 function lockCompose(state){composeBusy=state;$('#noticeActualPreview,#noticeTemplate,#noticeSubject,#noticeCategory,#noticeIssueDeadline,#noticeTag,#noticeRTL,#noticeLTR').prop('disabled',state||generated);$('#noticeIssue').prop('disabled',state||generated||!approvedPayload);$('#noticeCategory').prop('disabled',state||generated);body.summernote(state||generated?'disable':'enable');}
 $('#noticeCompose').on('click',async()=>{
  if(busy||validating||!selected.size||selected.size>150)return;
  generated=false;printSettings.prop('hidden',true);$('#noticePdfLink').empty();composeContext={...params(),booking_ids:[...selected]};composeKey=crypto.randomUUID();
  if(!body.data('summernote'))body.summernote({height:240,toolbar:[['style',['style']],['font',['bold','italic','underline','clear']],['fontsize',['fontsize']],['para',['ul','ol','paragraph']],['insert',['table']],['history',['undo','redo']]],callbacks:{onChange:invalidateCompose}});
  body.summernote('code','');$('#noticeSubject,#noticeIssueDeadline').val('');configureComposeCategory();
  invalidateCompose();modal.modal({backdrop:'static',keyboard:false});lockCompose(true);
  try{
   const select=$('#noticeTemplate').empty().append($('<option>',{value:'',text:'Custom notice'}));
   let p=1,last=1;if(root.data('can-template-view'))do{const res=await $.getJSON(root.data('templates'),{page:p});res.data.forEach(t=>select.append($('<option>',{value:t.id,text:t.name+' ('+t.language+')'})));last=res.last_page;p++;}while(p<=last);
  }catch(e){notify(e.responseJSON?.message||'Unable to load templates. Custom notice is available.');}
  finally{lockCompose(false);}
 });
 $('#noticeTemplate').on('change',async function(){
  if(!this.value)return;invalidateCompose();lockCompose(true);
  try{const t=await $.getJSON(root.data('templates').replace(/\/$/,'')+'/'+encodeURIComponent(this.value));const cat=t.category==='Final Notice'?'Final Warning':t.category;if(cat==='Cancellation Notice'){notify('Open Cancellation Notice from a recorded cancelled Plot Sale.');this.value='';return;}if(!$('#noticeCategory option').toArray().some(o=>o.value===cat)&&['Possession Notice','Development Charges Notice','Second Reminder','First Notice','Final Warning'].includes(cat)){notify('Choose the matching notice audience before using this template.');this.value='';return;}body.summernote('code',t.body_html);$('#noticeSubject').val(t.name);if($('#noticeCategory option').toArray().some(o=>o.value===cat))$('#noticeCategory').val(cat);updateComposeCategory();}
  catch(e){notify(e.responseJSON?.message||'Unable to load template.');}
  finally{lockCompose(false);}
 });
 const categoryOptions=$('#noticeCategory option').clone();
 function configureComposeCategory(){
  const general=composeContext.mode==='general';
  const picker=$('#noticeCategory').empty();
  categoryOptions.each(function(){
   if((['General Circular','Possession Notice','Development Charges Notice'].includes(this.value))===general)picker.append($(this).clone());
  });
  picker.val(general?'General Circular':'Payment Notice');
  updateComposeCategory();
 }
 function updateComposeCategory(){if(composeContext)$('#noticeComposeCount').text(composeContext.booking_ids.length+' recipients · '+$('#noticeCategory').val());}
  $('#noticeCategory').on('change',function(){updateComposeCategory();invalidateCompose();});
  $('#noticeSubject,#noticeIssueDeadline').on('input change',invalidateCompose);
 $('#noticeTag').on('change',function(){if(this.value){body.summernote('insertText','{'+this.value+'}');$(this).val('');invalidateCompose();}});
 $('#noticeRTL,#noticeLTR').on('click',function(){const rtl=this.id==='noticeRTL';const html=body.summernote('code');body.summernote('code','<div dir="'+(rtl?'rtl':'ltr')+'" lang="'+(rtl?'ur':'en')+'" style="text-align:'+(rtl?'right':'left')+';font-family:'+(rtl?'Noto Nastaliq Urdu, Jameel Noori Nastaleeq, serif':'Arial, sans-serif')+'">'+html+'</div>');invalidateCompose();});
 $('#noticeActualPreview').on('click',async()=>{
  if(composeBusy)return;invalidateCompose();const data=payload();lockCompose(true);
  try{
   const response=await composeRequest({...data,issue:false});
   const docs=response.documents||[];if(!docs.length)throw Error('No documents');
   setDocuments(docs,false);
   approvedPayload=data;resultBox.text(docs.length+' recipient previews validated. Review before generation.');
  }catch(e){notify(e.responseJSON?.message||'Preview failed. Check required variables.');}
  finally{lockCompose(false);}
 });
 $('#noticeIssue').on('click',async()=>{
  if(composeBusy||!approvedPayload)return;
  const data=approvedPayload;lockCompose(true);
  try{
   const response=await composeRequest({...data,issue:true});
   resultBox.empty().append($('<p>',{class:'text-success',text:response.records.length+' notices generated.'}));
   generated=true;setDocuments(response.records,true);printSettings.prop('hidden',false);await loadPrintProfiles();
   approvedPayload=null;clearSelection();$('#noticeActualPreview').prop('disabled',true);
  }catch(e){notify(e.responseJSON?.message||'Generation failed. Retry the same request to avoid duplicates.');}
  finally{lockCompose(false);if(!approvedPayload&&!selected.size)$('#noticeActualPreview').prop('disabled',true);}
 });
 modal.on('hide.bs.modal',e=>{if(composeBusy||printing)e.preventDefault();}).on('hidden.bs.modal',()=>{composeContext=null;generated=false;printSettings.prop('hidden',true);$('#noticePdfLink').empty();invalidateCompose();});
 let variableToken=0;
 async function loadVariables(){
  const token=++variableToken, id=[...selected][0], version=seq, tbody=$('#noticeVariableRows');
  tbody.empty().append($('<tr>').append($('<td>',{colspan:2,text:'Loading actual variables...'})));
  try{
   const result=await $.ajax({url:root.data('variables'),method:'POST',contentType:'application/json',dataType:'json',headers:{Accept:'application/json','X-CSRF-TOKEN':root.data('csrf')},data:JSON.stringify({...params(),booking_ids:[id],deadline:$('#noticeDeadline').val()||null})});
   if(token!==variableToken||version!==seq)return;
   tbody.empty();Object.entries(result.values).forEach(([k,v])=>tbody.append($('<tr>').append($('<td>',{text:'{'+k+'}'}),$('<td>',{text:v??(result.report_only?.[k]!=null?result.report_only[k]+' (report only — unverified)':k==='Notice_No'?'Reserved at issuance':'Missing / not applicable'),class:v===null?'text-muted':''}))));
  }catch(e){if(token===variableToken){tbody.empty();notify(e.responseJSON?.message||'Unable to load actual variables.');}}
 }
 $('#noticeVariables').on('click',()=>{if(busy||validating||selected.size!==1)return;$('#noticeDeadline').val('');$('#noticeVariablesModal').modal('show');loadVariables();});
 $('#noticeDeadline').on('change',loadVariables);
 $('#noticeVariablesModal').on('hidden.bs.modal',()=>{++variableToken;$('#noticeVariableRows').empty();});
 $('#noticeValidate').on('click',async function(){
  if(busy||validating||!selected.size)return;
  const token=seq;validating=true;syncSelection();
  try{
   const result=await $.ajax({url:root.data('selection'),method:'POST',contentType:'application/json',dataType:'json',headers:{Accept:'application/json','X-CSRF-TOKEN':root.data('csrf')},data:JSON.stringify({...params(),booking_ids:[...selected]})});
   if(token!==seq)return;
   selected=new Set(result.booking_ids.map(Number));if(window.toastr)toastr.success(result.count+' recipients validated.');else if(window.Swal)Swal.fire({icon:'success',text:result.count+' recipients validated.'});
  }catch(e){if(token===seq){notify(e.responseJSON?.message||'Recipient validation failed. Refresh and select again.');clearSelection();reload(true);}}
  finally{validating=false;syncSelection();}
 });
 reload();
});
})(jQuery);
