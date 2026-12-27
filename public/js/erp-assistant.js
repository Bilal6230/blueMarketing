(function($){
'use strict';
$(function(){
 const $root=$('#erp-assistant');if(!$root.length)return;
 const $panel=$root.find('#erp-ai-panel'),$messages=$root.find('[data-ai-messages]'),$form=$root.find('[data-ai-form]'),$input=$form.find('textarea'),$mic=$root.find('[data-ai-mic]'),$review=$root.find('[data-ai-review]'),$state=$root.find('[data-ai-state]');
 let cfg=null,busy=false,activeDraft=null,activeKind=null,reviewed=null,submitting=false,modulePendingId=null,voice=null,taskResetPending=false,taskSavePending=false;
 const $docTray=$root.find('[data-ai-documents]'),$docList=$root.find('[data-ai-document-list]'),$docPreview=$root.find('[data-ai-document-preview]'),$file=$root.find('[data-ai-file]');
 let documents=[],panelOpen=false,closeTimer=null;
 const $float=$root.find('.erp-ai-float'),$sidebar=$root.find('[data-ai-sidebar]'),$layoutSwitch=$root.find('[data-ai-layout-switch]');
 let historyLoaded=null,earlier=null,chatPage=1,historyEpoch=0;
 function chatId(){return cfg?.history_enabled&&cfg.chat?.id?cfg.chat.id:null;}
 function chatFields(){const id=chatId();return id?{chat_session_id:id}:{};}
 function csrf(){return $('meta[name=csrf-token]').attr('content');}
 function updateChat(r){
  if(!cfg?.history_enabled||!r||!Object.prototype.hasOwnProperty.call(r,'chat'))return;
  if(chatId()!==r.chat?.id){historyLoaded=null;++historyEpoch;earlier=null;}
  cfg.chat=r.chat;$root.find('[data-ai-chat-title]').text(r.chat?.title||'New chat');
  $root.find('[data-ai-archive-chat]').prop('disabled',!chatId()||busy);
 }
 function feedbackButtons(row){
  const box=$('<span>',{class:'erp-ai-feedback'});
  for(const v of ['like','dislike'])box.append($('<button>',{type:'button','data-ai-feedback':v,'data-ai-message-id':row.id,'aria-pressed':String(row.feedback===v),'aria-label':v==='like'?'Helpful':'Not helpful',text:v==='like'?'👍':'👎'}));
  return box;
 }
 function messageRow(row){
  const el=$('<div>',{class:'erp-ai-message'}).toggleClass('is-user',row.type==='user').text(row.content||'');
  if(row.feedback_allowed)el.append(feedbackButtons(row));
  if(row.attachment?.downloadable)el.append($('<button>',{type:'button','data-ai-download':row.attachment.id,text:'Download'}));
  return el;
 }
 function loadHistory(older=false){
  const id=chatId();if(!id||!cfg.history_enabled||(!older&&historyLoaded===id)||busy)return;
  const epoch=++historyEpoch,prior=$messages[0].scrollHeight;
  setBusy(true);
  $.getJSON($root.attr('data-chat-messages'),{project:cfg.project,chat_session_id:id,...(older&&earlier?{before:earlier}:{})}).done(r=>{
   if(epoch!==historyEpoch||id!==chatId())return;
   const list=(Array.isArray(r.messages)?r.messages:[]).map(messageRow);
   if(older){$messages.prepend(list);$messages.scrollTop($messages[0].scrollHeight-prior);}
   else{$messages.empty().append(list);$messages.scrollTop($messages[0].scrollHeight);}
   historyLoaded=id;earlier=r.before||null;$root.find('[data-ai-more-messages]').prop('hidden',!earlier);
  }).fail(x=>docFailure(x,'Unable to load chat history.')).always(()=>setBusy(false));
 }
 function listChats(page=1){
  if(!cfg?.history_enabled||busy)return;
  setBusy(true);const epoch=++historyEpoch;
  $.getJSON($root.attr('data-chats'),{project:cfg.project,page}).done(r=>{
   if(epoch!==historyEpoch)return;
   const list=$root.find('[data-ai-chat-list]');if(page===1)list.empty();
   for(const c of r.chats||[])list.append($('<button>',{type:'button','data-ai-select-chat':c.id,text:c.title+' · '+(c.last_message_at||'')}));
   chatPage=r.next_page||null;$root.find('[data-ai-more-chats]').prop('hidden',!chatPage);
  }).fail(x=>docFailure(x,'Unable to load previous chats.')).always(()=>setBusy(false));
 }
 function switchChat(action,id){
  if(!cfg?.history_enabled||busy||submitting)return;
  voice?.stop();clearDraft();setBusy(true);++historyEpoch;earlier=null;historyLoaded=null;
  $.ajax({url:$root.attr('data-chat-'+action),method:'POST',data:{_token:csrf(),project:cfg.project,...(id?{chat_session_id:id}:{})},dataType:'json',headers:{Accept:'application/json'}})
   .done(r=>{
     if(action==='archive'){cfg.chat=null;updateChat({chat:null});renderDocuments([]);}
     else{updateChat(r);renderDocuments(r.documents||[]);}
     $messages.empty();$root.find('[data-ai-more-messages],[data-ai-history-list],[data-ai-choice]').prop('hidden',true);setBusy(false);
     loadHistory();if(!chatId())append('Start a new chat or choose a previous conversation.');
   }).fail(x=>docFailure(x,'Unable to switch chat.')).always(()=>{if(!busy)return;if(historyLoaded===chatId()||!chatId())setBusy(false);});
 }
 function reportResult(id,outcome){
  if(!id||!chatId())return;
  $.ajax({url:$root.attr('data-chat-result'),method:'POST',data:{_token:csrf(),project:cfg.project,...chatFields(),draft_id:id,outcome},dataType:'json',headers:{Accept:'application/json'}});
 }
 function downloadAttachment(id){
  if(!chatId()||!id)return;
  const form=$('<form>',{method:'POST',action:$root.attr('data-attachment-download'),target:'_blank'}).appendTo('body');
  for(const [k,v] of Object.entries({_token:csrf(),project:cfg.project,...chatFields(),id}))form.append($('<input>',{type:'hidden',name:k,value:v}));
  form[0].submit();form.remove();
 }
 function selectedDocuments(){
  return $docList.find('[data-ai-doc-use]:checked').map(function(){
   const row=$(this).closest('[data-ai-doc-row]'),part=Number(row.find('[data-ai-doc-part]').val());
   return {id:row.attr('data-ai-doc-row'),part:part};
  }).get();
 }
 function documentStates(){
  const result={};$docList.find('[data-ai-doc-row]').each(function(){
   result[$(this).attr('data-ai-doc-row')]={checked:$(this).find('[data-ai-doc-use]').prop('checked'),part:Number($(this).find('[data-ai-doc-part]').val())};
  });return result;
 }
 function renderDocuments(items,selectedId){
  if(!$docTray.length)return;
  const prior=documentStates();documents=Array.isArray(items)?items:[];
  $docList.empty();$docPreview.prop('hidden',true).empty();$docTray.prop('hidden',!documents.length);
  for(const doc of documents){
   const row=$('<div>',{class:'erp-ai-document-row','data-ai-doc-row':doc.id});
   const checked=doc.id===selectedId||!!prior[doc.id]?.checked;
   const check=$('<input>',{type:'checkbox','data-ai-doc-use':'','aria-label':'Use '+doc.name+' in next command'}).prop('checked',checked);
   const name=$('<label>',{title:doc.name}).append(check,' ',$('<span>').text(doc.name));
   const remove=$('<button>',{type:'button',class:'erp-ai-document-remove','data-ai-doc-remove':'','aria-label':'Remove '+doc.name,text:'×'});
   row.append($('<div>',{class:'erp-ai-document-name'}).append(name,remove));
   const select=$('<select>',{'data-ai-doc-part':'','aria-label':'Extracted part for '+doc.name});
   for(const section of doc.parts||[])select.append($('<option>',{value:section.number,text:section.label}));
   if(prior[doc.id]?.part)select.val(prior[doc.id].part);
   row.append($('<div>',{class:'erp-ai-document-controls'}).append(select,$('<button>',{type:'button','data-ai-doc-preview':'',text:'Preview text'})));
   if(doc.downloadable)row.append($('<button>',{type:'button','data-ai-download':doc.id,text:'Download'}));
   $docList.append(row);
  }
  $root.find('[data-ai-attach]').prop('disabled',busy||documents.length>=3);
  $docList.find('button,select,input').prop('disabled',busy);
 }
 function docFailure(xhr,fallback){if(accessDenied(xhr)){disableAssistant();setBusy(false);return;}failure(xhr,fallback);setBusy(false);}
 function uploadDocument(file){
  if(!cfg||busy||!file)return;
  if(documents.length>=3){failure(null,'Remove an attachment before adding another (maximum 3).');return;}
  if(file.size>10*1024*1024){failure(null,'Maximum file size is 10 MB.');return;}
  reviewed=null;voice?.stop();setBusy(true);$state.text('Extracting document…');
  const data=new FormData();data.append('_token',$('meta[name=csrf-token]').attr('content'));data.append('project',cfg.project);if(chatId())data.append('chat_session_id',chatId());data.append('document',file,file.name);
  $.ajax({url:$root.attr('data-document-upload'),method:'POST',data,processData:false,contentType:false,dataType:'json',headers:{Accept:'application/json'}})
   .done(r=>{updateChat(r);renderDocuments(r.documents,r.document?.id);append(r.message||'Document extracted. Add your instructions.');expression('success');})
   .fail(x=>docFailure(x,'Unable to extract the document.')).always(()=>{setBusy(false);$file.val('');});
 }

 function language(){return voice?.language||'en';}
 function languageKey(){return cfg?.project&&$root.attr('data-drag-scope')?'erp.ai.language.'+$root.attr('data-drag-scope')+'.'+cfg.project:null;}
 function rememberLanguage(text,declared){
  const detected=voice?.observe(text,declared)||'en',key=languageKey();
  if(key)try{sessionStorage.setItem(key,JSON.stringify({value:detected,expires:Date.now()+15*60*1000}));}catch(_){}
  return detected;
 }
 function restoreLanguage(){
  const key=languageKey();if(!key)return;
  try{const saved=JSON.parse(sessionStorage.getItem(key)||'null');voice?.observe('',saved?.expires>Date.now()&&saved.value==='ur'?'ur':'en');}catch(_){voice?.observe('','en');}
 }
 function conversational(text){
  if(language()!=='ur'||typeof text!=='string')return text;
  let match=text.match(/^Opening (.+?) with the requested filters\.$/);
  if(match)return match[1]+' requested filters ke sath khol raha hun.';
  match=text.match(/^Opening (.+?)\.$/);
  if(match)return match[1]+' khol raha hun.';
  match=text.match(/^You do not have permission to (.+?)[.!]?$/);
  if(match)return 'Aap ke paas '+match[1]+' ki permission nahi hai.';
  if(text.startsWith('Please provide the '))return 'Ye details bata dein: '+text.slice(19);
  if(text.startsWith('Preparing Party Ledger for '))return 'Party Ledger tayyar kar raha hun: '+text.slice(27);
  if(text==='Draft cleared. No form was submitted.')return 'Draft clear ho gaya. Koi form submit nahi hua.';
  if(text==='Submission cancelled. No record was saved.')return 'Submission cancel ho gayi. Koi record save nahi hua.';
  return text;
 }
 function append(text,user){ if(!text)return;if(!user)text=conversational(text); $('<div class="erp-ai-message">').toggleClass('is-user',!!user).text(text).appendTo($messages);while($messages.children().length>30)$messages.children().first().remove();$messages.scrollTop($messages[0].scrollHeight); }
 // Both launchers share the same conversation, attachments, draft and voice session.
 function layoutKey(){const scope=$root.attr('data-drag-scope');return /^[a-f0-9]{64}$/i.test(scope||'')?'bm.erp-assistant.layout.v1.'+scope:null;}
 function currentLayout(){return $root.attr('data-ai-layout')==='sidebar'?'sidebar':'floating';}
 function chooseLayout(mode,persist=true){
  mode=mode==='sidebar'?'sidebar':'floating';const side=mode==='sidebar';
  $root.attr('data-ai-layout',mode);
  $layoutSwitch.attr({'aria-pressed':String(side),'aria-label':side?'Return to floating chat':'Expand to sidebar',title:side?'Return to floating chat':'Expand to sidebar'});
  $layoutSwitch.find('i').toggleClass('fa-expand-alt',!side).toggleClass('fa-compress-alt',side);
  const key=layoutKey();if(persist&&key)try{sessionStorage.setItem(key,mode);}catch(_){}
 }
 function syncLaunchers(){
  const side=currentLayout()==='sidebar';
  $float.attr('aria-expanded',String(panelOpen&&!side));
  $sidebar.attr('aria-expanded',String(panelOpen&&side)).prop('hidden',panelOpen&&side);
  document.body.classList.toggle('erp-ai-docked',panelOpen&&side);
 }
 function finishClose(){
  if(closeTimer!==null){clearTimeout(closeTimer);closeTimer=null;}
  $panel.prop('hidden',true).removeAttr('data-ai-closing');
 }
 function show(open,mode=null,immediate=false){
  if(closeTimer!==null){clearTimeout(closeTimer);closeTimer=null;}
  if(open){
   if(!cfg)return;
   if(mode)chooseLayout(mode);
   panelOpen=true;
   $panel.removeAttr('data-ai-closing inert aria-hidden').prop('hidden',false);
   syncLaunchers();
   if($messages.length)$messages.scrollTop($messages[0].scrollHeight);
   if(!busy)loadHistory();
   return;
  }
  const wasOpen=panelOpen,side=currentLayout()==='sidebar';
  panelOpen=false;voice?.stop();reviewed=null;syncLaunchers();
  if($panel[0]?.contains(document.activeElement)&&!immediate)(side?$sidebar:$float).trigger('focus');
  $panel.attr({'inert':'','aria-hidden':'true'});
  if(immediate||!side||!wasOpen||window.matchMedia?.('(prefers-reduced-motion: reduce)').matches){finishClose();return;}
  $panel.attr('data-ai-closing','');
  // Keep it visible just for the slide-out, but immediately non-interactive.
  closeTimer=setTimeout(finishClose,460);
 }

 // No idle status/footer row: keep budget and voice text accessible and in
 // the compact header tooltip. Only real activity or limit warnings show inline.
 function compactStatus(){
  const text=$state.text().trim(),mode=$root.find('[data-ai-mode]').text();
  const quiet=!text||/^Voice session (off\.|band hai\.)$/i.test(text)||(/^ERP daily allowance:/i.test(text)&&!/limited/i.test(text));
  $state.attr('title',text).attr('data-ai-quiet',quiet?'':null);
  $root.find('.erp-ai-heading').attr('title',[mode,text].filter(Boolean).join(' · '));
 }
 if(window.MutationObserver&&$state.length)new MutationObserver(compactStatus).observe($state[0],{childList:true,subtree:true,characterData:true});
 function expression(state){$(document).trigger('erp:assistant:expression',[state]);}
 function allowanceLabel(){
  if(!cfg||cfg.remaining==null)return '';
  const items=['ERP daily allowance: '+cfg.remaining];
  for(const kind of ['text','speech']){
   const limit=cfg.provider_limits?.[kind];if(!limit)continue;
   const retry=limit.retry_until?Math.max(0,Math.ceil((limit.retry_until-Date.now())/1000)):0;
   if(retry)items.push((kind==='text'?'AI model':'Speech')+' limited (~'+retry+'s)');
   if(kind==='text'){const counts=[];if(Number.isSafeInteger(limit.remaining_requests))counts.push(limit.remaining_requests+' requests');if(Number.isSafeInteger(limit.remaining_tokens))counts.push(limit.remaining_tokens+' tokens');if(counts.length)items.push('Provider last reported: '+counts.join(' / '));}
  }
  return items.join(' · ');
 }
 function setBusy(value){busy=value;expression(value?'thinking':'idle');$root.find('[data-ai-form] [type=submit],[data-ai-example],[data-ai-reset],[data-ai-history-tools] button,[data-ai-history-list] button,[data-ai-more-messages]').prop('disabled',value);$root.find('[data-ai-archive-chat]').prop('disabled',value||!chatId());$mic.prop('disabled',value&&!voice?.active);$review.prop('disabled',value);$root.find('[data-ai-attach]').prop('disabled',value||documents.length>=3);$docList.find('button,select,input').prop('disabled',value);if(!value){$state.text(allowanceLabel());voice?.resume();}}
 function remaining(r){
  if(!cfg||!r)return;
  if(Object.prototype.hasOwnProperty.call(r,'remaining'))cfg.remaining=r.remaining;
  if(r.provider_limits&&typeof r.provider_limits==='object'){
   cfg.provider_limits=r.provider_limits;
   for(const limit of Object.values(cfg.provider_limits))if(limit&&typeof limit==='object')limit.retry_until=Date.now()+Math.max(0,Number(limit.retry_after)||0)*1000;
  }
 }
 function observeProviderFailure(xhr){
  if(!cfg)return;
  const header=name=>xhr?.getResponseHeader?.(name),left=header('X-Assistant-Remaining');
  if(left!=null&&/^\d+$/.test(left))cfg.remaining=Number(left);
  const kind=header('X-Assistant-Provider-Limit'),seconds=header('Retry-After');
  if(['text','speech'].includes(kind)){
   cfg.provider_limits=cfg.provider_limits||{};
   const limit={retry_until:Date.now()+Math.max(0,Number(seconds)||0)*1000};
   for(const [name,field] of [['Requests','remaining_requests'],['Tokens','remaining_tokens']]){
    const value=header('X-Assistant-Provider-Remaining-'+name);if(value!=null&&/^\d+$/.test(value))limit[field]=Number(value);
   }
   cfg.provider_limits[kind]=limit;
  }
 }
 function failure(xhr,fallback){expression('error');observeProviderFailure(xhr);const msg=conversational(xhr?.responseJSON?.message||fallback);append(msg,false);if($.blueUiFeedback)$.blueUiFeedback.outcome('error',msg,'Assistant error',$root.closest('.modal').length?$root.closest('.modal')[0]:'body');}
 function disableAssistant(){
  voice?.stop();clearDraft();show(false,null,true);cfg=null;historyLoaded=null;earlier=null;++historyEpoch;renderDocuments([]);$messages.empty();$root.find('[data-ai-history-tools],[data-ai-history-list],[data-ai-more-messages]').prop('hidden',true);$root.prop('hidden',true);document.body.classList.remove('erp-ai-docked','erp-ai-layout-ready');
 }
 function accessDenied(x){return x?.status===403&&/assistant is disabled|robin access is inactive|assistant.*settings changed/i.test(x?.responseJSON?.message||'');}
 function safeDestination(plan){
  try{const url=new URL(plan.url,location.origin);
   if(url.origin!==location.origin||url.username||url.password)return null;
   const taskPath=new URL($root.attr('data-tasks'),location.origin).pathname;
   const schedulePath=new URL($root.attr('data-schedules'),location.origin).pathname;
   if(plan.page==='module'&&['navigate_module','module_form','module_report','module_query'].includes(plan.intent)){
    // URL is generated by the server's authorized catalog, never by the AI.
    // Also require the same-origin admin route boundary in the browser.
    const admin=taskPath.replace(/\/employee-tasks$/,'');
    if(!admin||!(url.pathname===admin||url.pathname.startsWith(admin+'/')))return null;
   }else if(![taskPath,schedulePath].includes(url.pathname))return null;
   return url;
  }catch(e){return null;}
 }
 function clearDraft(){
  activeDraft=null;activeKind=null;reviewed=null;$review.prop('hidden',true);
  $(document).trigger('erp:assistant:clear');
 }
 async function apply(plan,fromHandoff){
  if(!plan)return;
  if(chatId())plan.chat_session_id=chatId();
  $root.find('[data-ai-choice]').prop('hidden',plan.intent!=='create_choice');
  if(['module_report','module_query'].includes(plan.intent))clearDraft();
  if(!plan.navigate){if(['unsupported','module_report','module_query'].includes(plan.intent))expression('error');return;}
  const dest=safeDestination(plan);if(!dest){expression('error');append('Invalid destination. No action performed.');return;}
  const current=new URL(location.href),generic=plan.page==='module',hasForm=!!plan.operation;
  const exactSearch=u=>JSON.stringify(Array.from(u.searchParams.entries()).sort((a,b)=>JSON.stringify(a).localeCompare(JSON.stringify(b))));
  const exact=['module_report','module_query'].includes(plan.intent);
  const same=dest.pathname===location.pathname&&(!generic||(exact?exactSearch(dest)===exactSearch(current):Array.from(dest.searchParams).every(([k,v])=>current.searchParams.get(k)===v)));
  if(same&&plan.intent==='module_query'){
   let result={ok:false};$(document).trigger('erp:assistant:query-apply',[plan,cfg,result]);
   if(result.promise){try{result=await result.promise;}catch(_){result={ok:false,message:'The requested directory filters could not be applied.'};}}
   if(result.ok){expression('success');append(result.message||'The requested filters are applied.');}
   else{expression('error');append(result.message||'The requested directory filters could not be applied.');}
   return;
  }
  if(same&&plan.intent==='module_report'){
   const result={ok:false};
   $(document).trigger('erp:assistant:report-apply',[plan,cfg,result]);
   if(result.ok){expression('success');append(result.message||'Opening the requested report.');}
   else{expression('error');append(result.message||'The report filters could not be applied; no report was run.');}
   return;
  }
  if(same&&hasForm){
   let result={ok:false};
   if(generic){
    $(document).trigger('erp:assistant:module-apply',[plan,result]);
    if(result.promise||result.pending){
     try{result=await (result.promise||result.pending);}catch(_){result={ok:false,blocked:true,message:'The existing editor could not be prepared.'};}
    }
   }else $(document).trigger('erp:assistant:apply',[plan,result]);
   if(result.ok){
    activeDraft=plan.draft_id;activeKind=generic?'module':'task';reviewed=null;
    if(generic&&result.modal&&result.modal.nodeType===1)$root.appendTo(result.modal);
    $review.prop('hidden',!result.confirm).text(result.actionOnly?'Review & Apply':'Review & Save');
    if(result.message)append(result.message);
    if(result.unresolved?.length){expression('error');append('Please check these fields: '+result.unresolved.join(', ')+'.');}
    else expression('success');
    if((generic?result.ready:plan.ready)&&result.confirm&&!result.actionOnly)previewDraft(activeDraft,false);
    return;
   }
   if(result.blocked||generic){expression('error');append(result.message||'Close the existing editor before continuing.');return;}
  }
  if(same&&!hasForm && (generic||plan.intent==='create_choice'||dest.search===location.search||fromHandoff)){clearDraft();expression('success');return;}
  if(fromHandoff){expression('error');append('This action is not available in the selected directory. No changes made.');return;}
  if(!plan.handoff){expression('error');append('Re-enter the command to open the destination.');return;}
  // Preserve chat continuity using a one-time, server-side user/project-bound handoff.
  dest.searchParams.set('assistant_handoff',plan.handoff);
  if($('.modal.show').length){expression('error');append('Close the current editor before navigating to another page.');return;}
  voice?.handoff(plan.handoff);
  location.assign(dest.toString());
 }
 function load(){
  const url=new URL(location.href),handoff=url.searchParams.get('assistant_handoff');
  $.getJSON($root.attr('data-status'),handoff?{handoff:handoff}:{}).done(async function(r){
   if(!r.enabled){disableAssistant();return;}
   const previous=chatId();cfg=r;
   if(previous!==chatId()){historyLoaded=null;earlier=null;++historyEpoch;$messages.empty();}
   if(r.history_enabled){$root.find('[data-ai-history-tools]').prop('hidden',false);$root.find('[data-ai-chat-title]').text(r.chat?.title||'New chat');}
   const live=r.mode==='live';
   $form.find('[type=submit]').attr('title',live?'Send command · Live AI may receive this text, draft fields and selected document parts. Avoid confidential test data.':'Send command · Local mock');
   $mic.attr('title',live?'Start or stop hands-free voice · Speech or transcript may be sent to the configured provider.':'Start or stop hands-free voice');
   remaining(r);renderDocuments(r.documents||[]);restoreLanguage();const name=r.name||'Robin';$root.find('[data-ai-name]').text(name);
   $float.attr({'aria-label':'Open '+name,title:'Open '+name+' · Drag to move'});
   $sidebar.attr({'aria-label':'Open '+name+' sidebar',title:'Open '+name+' sidebar'});
   if(!panelOpen){const key=layoutKey();let saved=null;if(key)try{saved=sessionStorage.getItem(key);}catch(_){}chooseLayout(saved,false);syncLaunchers();}
   $panel.attr('aria-label',name+' AI assistant');
   $panel.find('[data-ai-toggle]').attr('aria-label','Close '+name);
   $root.find('#erp-ai-drag-help').text('Drag to move '+name+'. With focus on this button, use arrow keys to move, Shift and arrow keys to move farther, or Home to reset the position. Press Enter or Space to open or close.');$root.find('[data-ai-mode]').text(r.mode==='mock'?'Local mock · no API usage':'Smart ERP Assistant');
   document.body.classList.add('erp-ai-layout-ready');
   $root.prop('hidden',false);if(!$messages.children().length)append(language()==='ur'?'Assalam o alaikum! Page kholne, report ke filters ya ERP action ke liye command dein. Main aap ki kya madad kar sakta hun?':'Hello! Ask me to open a page, apply report or directory filters, or prepare an ERP action. What can I help with?');
   setBusy(false);
   if(handoff){url.searchParams.delete('assistant_handoff');history.replaceState(null,'',url.toString());}
   if(r.plan){setBusy(true);show(true);append(r.plan.message);try{await apply(r.plan,true);}finally{setBusy(false);}}
   voice?.restore(handoff,!!r.plan);
  }).fail(function(xhr){disableAssistant();});
 }
 function previewDraft(id,explain){
  reviewed=null;
  if(!id||id!==activeDraft){if(explain)append('Open the current ERP form before submitting.');return;}
  const result={ok:false};$(document).trigger(activeKind==='module'?'erp:assistant:module-preview':'erp:assistant:preview',[id,result,explain]);
  if(!result.ok){if(explain){expression('error');append(result.message||'The form is not ready for chat confirmation.');$input.trigger('focus');}return;}
  reviewed={id,snapshot:result.snapshot,chatId:chatId()};
  append('Please review these actual form values before confirming:\n'+result.text+'\n\nShould I submit this form? You can reply in your own words, or tell me what to change.');
 }
 function submitReviewed(id){
  if(!reviewed||reviewed.id!==id||id!==activeDraft||reviewed.chatId!==chatId()){previewDraft(id,true);return;}
  const result={ok:false};const expected=reviewed.snapshot;reviewed=null;
  const isModule=activeKind==='module';
  if(isModule)modulePendingId=id;
  $(document).trigger(isModule?'erp:assistant:module-submit':'erp:assistant:submit-reviewed',[id,expected,result]);
  if(result.changed){if(isModule)modulePendingId=null;expression('error');append('The form has changed since your review. Nothing submitted.');previewDraft(id,true);return;}
  if(!result.ok){if(isModule)modulePendingId=null;expression('error');append(result.message||'The form could not be submitted. Check validation and review it again.');return;}
  if(isModule){
   if(result.approval_consumed){
    if(modulePendingId===id){submitting=true;setBusy(true);$state.text('Saving…');}
   }else{modulePendingId=null;append(result.message||'I handed the reviewed form to its existing ERP save action. Complete any confirmation shown and check the result on the page.');}
   return;
  }
  submitting=true;taskSavePending=true;setBusy(true);$state.text('Saving…');
 }
 function review(){
  if(!activeDraft||busy)return;
  if(activeKind==='module'){previewDraft(activeDraft,true);return;}
  const result={ok:false};$(document).trigger('erp:assistant:review',[activeDraft,result]);
  if(!result.ok)append(result.message||'Open an assistant-prepared task form first.');
 }
 function pageContext(){
  const current=new URL(location.href),hint=new URLSearchParams();
  // Only fixed menu variant parameters are useful; don't transmit actual
  // search/filter values or potentially sensitive record numbers.
  for(const key of ['tab','type','definition','kind','direction','name']){
   const value=current.searchParams.get(key);if(value&&value.length<=100)hint.set(key,value);
  }
  return current.pathname+(hint.size?'?'+hint.toString():'');
 }
 function send(value,voiceReview,voiceToken){
  if(!cfg||busy||!$.trim(value))return;
  const message=$.trim(value);const spoken=arguments.length>1; if(!spoken)voice?.stop(); if(message.length>2000){failure(null,'Command is too long.');return;}
  const refs=/^(reset|cancel|start over|clear chat)$/i.test(message)?[]:selectedDocuments();
  if(refs.length){
   reviewed=null;
   const total=refs.reduce((sum,ref)=>sum+(documents.find(d=>d.id===ref.id)?.parts?.find(p=>p.number===ref.part)?.bytes||0),0);
   if(total>12000){failure(null,'Selected file parts exceed 12 KB. Select fewer parts.');return;}
   append('Selected document parts: '+refs.map(ref=>{const d=documents.find(d=>d.id===ref.id);return (d?.name||'Document')+' · '+(d?.parts?.find(p=>p.number===ref.part)?.label||'Part '+ref.part);}).join('; '),true);
  }
  rememberLanguage(message);append(message,true);$input.val('');setBusy(true);show(true);$state.text('Working…');
  $.ajax({url:$root.attr('data-command'),method:'POST',data:{_token:$('meta[name=csrf-token]').attr('content'),project:cfg.project,...chatFields(),message,page_context:pageContext(),voice_active:spoken?1:0,conversation_language:language(),...(refs.length?{document_refs:refs}:{}),review_draft:refs.length?'':(!spoken||voiceReview===reviewed)?reviewed?.id||'':''},dataType:'json',headers:{Accept:'application/json'}})
   .done(async function(r){
    try{
     updateChat(r);if(chatId())historyLoaded=chatId();remaining(r);if(refs.length&&!r.needs_document_context)$docList.find('[data-ai-doc-use]').prop('checked',false);if(Array.isArray(r.documents))renderDocuments(r.documents);if(spoken&&(!voice?.active||voice.session!==voiceToken))return;if(r.language==='en'||r.language==='ur')rememberLanguage(message,r.language);append(r.message);if(r.history_message_id&&r.message)$messages.children().last().append(feedbackButtons({id:r.history_message_id}));if(r.outcome==='error')expression('error');
     if(r.end_voice&&spoken){reviewed=null;voice?.finish();}
     else if(r.reset){$root.find('[data-ai-choice]').prop('hidden',true);clearDraft();rememberLanguage('','en');}
     else if(r.cancel_review){reviewed=null;expression('idle');}
     else if(r.submit_draft_id){if(!spoken||(voice?.active&&voiceReview&&voiceReview===reviewed))submitReviewed(r.submit_draft_id);else previewDraft(r.submit_draft_id,true);}
     else if(r.review_draft_id){previewDraft(r.review_draft_id,true);}
     else await apply(r.plan,false);
    }catch(_){failure(null,'The existing ERP action could not be prepared.');}
    finally{setBusy(submitting);}
   }).fail(x=>{
    // Validation and a denied module are conversational outcomes. Keep the
    // active session available for the user's corrected next request.
    if(accessDenied(x)){disableAssistant();setBusy(false);return;}
    if(![403,422].includes(x?.status)||/authorized active project/i.test(x?.responseJSON?.message||''))voice?.stop();
    if(x?.status===429||refs.length){$input.val(message);}
    failure(x,'Assistant unavailable. Please try again.');setBusy(false);
   });
 }
 $root.on('click','[data-ai-new-chat]',()=>switchChat('new'));
 $root.on('click','[data-ai-previous-chats]',()=>{if(!cfg?.history_enabled||busy)return;const list=$root.find('[data-ai-history-list]');list.prop('hidden',!list.prop('hidden'));if(!list.prop('hidden'))listChats(1);});
 $root.on('click','[data-ai-more-chats]',()=>{if(chatPage)listChats(chatPage);});
 $root.on('click','[data-ai-select-chat]',function(){switchChat('select',$(this).attr('data-ai-select-chat'));});
 $root.on('click','[data-ai-archive-chat]',()=>{if(chatId()&&!busy&&window.confirm('Archive this conversation?'))switchChat('archive',chatId());});
 $root.on('click','[data-ai-more-messages]',()=>{if(earlier)loadHistory(true);});
 $root.on('click','[data-ai-download]',function(){downloadAttachment($(this).attr('data-ai-download'));});
 $root.on('click','[data-ai-feedback]',function(){
  if(!chatId()||busy)return;const btn=$(this),id=btn.attr('data-ai-message-id'),feedback=btn.attr('data-ai-feedback');
  $.ajax({url:$root.attr('data-chat-feedback'),method:'POST',data:{_token:csrf(),project:cfg.project,...chatFields(),message_id:id,feedback},dataType:'json',headers:{Accept:'application/json'}}).done(()=>btn.siblings().attr('aria-pressed','false').end().attr('aria-pressed','true'));
 });
 $root.on('click','[data-ai-attach]',function(){if(cfg&&!busy&&documents.length<3)$file.trigger('click');});
 $file.on('change',function(){uploadDocument(this.files?.[0]);});
 $root.on('change','[data-ai-doc-use],[data-ai-doc-part]',function(){reviewed=null;$docPreview.prop('hidden',true).empty();});
 $root.on('click','[data-ai-doc-preview]',function(){
  if(!cfg||busy)return;const row=$(this).closest('[data-ai-doc-row]');
  voice?.stop();setBusy(true);$state.text('Loading extracted preview…');
  $.ajax({url:$root.attr('data-document-preview'),method:'POST',data:{_token:$('meta[name=csrf-token]').attr('content'),project:cfg.project,...chatFields(),id:row.attr('data-ai-doc-row'),part:row.find('[data-ai-doc-part]').val()},headers:{Accept:'application/json'}})
   .done(r=>$docPreview.text(r.label+'\n'+r.text).prop('hidden',false)).fail(x=>docFailure(x,'Unable to preview document text.')).always(()=>setBusy(false));
 });
 $root.on('click','[data-ai-doc-remove]',function(){
  if(!cfg||busy)return;const id=$(this).closest('[data-ai-doc-row]').attr('data-ai-doc-row');reviewed=null;voice?.stop();setBusy(true);
  $.ajax({url:$root.attr('data-document-remove'),method:'POST',data:{_token:$('meta[name=csrf-token]').attr('content'),project:cfg.project,...chatFields(),id},headers:{Accept:'application/json'}})
   .done(r=>renderDocuments(r.documents)).fail(x=>docFailure(x,'Unable to remove temporary document.')).always(()=>setBusy(false));
 });
 $root.on('click','[data-ai-toggle]',function(){
  if($(this).is('.erp-ai-float'))show(!(panelOpen&&currentLayout()==='floating'),'floating');
  else show(false);
 });
 $root.on('click','[data-ai-sidebar]',function(){show(true,'sidebar');$layoutSwitch.trigger('focus');});
 $root.on('click','[data-ai-layout-switch]',function(){if(panelOpen)show(true,currentLayout()==='sidebar'?'floating':'sidebar');});
 $panel.on('animationend',function(e){if(e.target===this&&$panel.is('[data-ai-closing]')&&e.originalEvent?.animationName==='erp-ai-sidebar-out')finishClose();});
 $root.on('keydown',function(e){if(e.key==='Escape'&&panelOpen){e.preventDefault();e.stopPropagation();show(false);}});

 $root.on('click','[data-ai-example]',function(){send($(this).attr('data-ai-example'));});
 $root.on('click','[data-ai-reset]',function(){if(busy)return;send('reset');});
 $root.on('click','[data-ai-review]',function(){voice?.stop();review();});
 $form.on('submit',function(e){e.preventDefault();e.stopImmediatePropagation();send($input.val());});
 $input.on('input',function(){voice?.stop();});
 $input.on('keydown',function(e){if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();$form.trigger('submit');}});
 $(document).on('erp:assistant:reload',load);
 // Keep the chatbot inside the existing modal's focus boundary while preparing its form.
 $(document).on('shown.bs.modal','#bm-task-editor,#bm-task-view',function(){if(cfg&&panelOpen)$root.appendTo(this);});
 $(document).on('hidden.bs.modal','#bm-task-editor,#bm-task-view',function(){if($root.closest(this).length)$root.appendTo('body');if(activeKind==='task')clearDraft();});
 $(document).on('erp:assistant:module-closed',function(e,id,modal){if(modal&&$root.closest(modal).length)$root.appendTo('body');if(activeKind==='module'&&activeDraft===id)clearDraft();});
 $(document).on('erp:assistant:taskSaved',function(e,message){
  if(!activeDraft||activeKind!=='task')return;reportResult(activeDraft,'success');expression('success');append(message||'Task saved successfully.');clearDraft();
  // Clear conversational draft on a successful normal ERP mutation, without a provider call.
  if(cfg){taskResetPending=true;submitting=true;setBusy(true);$.ajax({url:$root.attr('data-command'),method:'POST',data:{_token:$('meta[name=csrf-token]').attr('content'),project:cfg.project,...chatFields(),message:'reset',preserve_documents:1},dataType:'json',headers:{Accept:'application/json'}}).always(()=>{taskResetPending=false;submitting=taskSavePending;setBusy(submitting);});}
 });
 $(document).on('erp:assistant:module-result',function(e,id,outcome,message){
  if(modulePendingId!==id)return;
  reportResult(id,outcome==='success'?'success':outcome==='unknown'?'unknown':'failed');
  modulePendingId=null;submitting=false;
  if(outcome==='success'){
   append(message||'The ERP confirmed that the record was saved.');
   if(activeDraft===id)clearDraft();
   if(cfg){submitting=true;setBusy(true);expression('success');$.ajax({url:$root.attr('data-command'),method:'POST',data:{_token:$('meta[name=csrf-token]').attr('content'),project:cfg.project,...chatFields(),message:'reset',preserve_documents:1},dataType:'json',headers:{Accept:'application/json'}}).always(()=>{submitting=false;setBusy(false);});}
   else{setBusy(false);expression('success');}
  }else{
   setBusy(false);expression('error');append(message||(outcome==='unknown'?'The ERP has not confirmed the result. Check the existing form or list before retrying.':'The ERP rejected the save. Check the highlighted fields.'));
  }
 });
 $(document).on('erp:assistant:submissionFinished',function(){taskSavePending=false;submitting=taskResetPending;setBusy(submitting);});
 // Voice lifetime is intentionally confined to a tab, current actor/project and
 // explicit user start. A queued utterance is never permitted to approve a
 // review prepared by the preceding command.
 if(window.ErpAssistantVoice)voice=window.ErpAssistantVoice({
  root:$root[0],mic:$mic[0],input:$input[0],state:$state[0],config:()=>cfg,
  isBusy:()=>busy||submitting, review:()=>reviewed, expression, append,
  send:(text,capturedReview,session)=>send(text,capturedReview,session), close:()=>show(false),
  error:(message)=>failure(null,message), remaining,
  request:(audio,text,language)=>{
   const data=audio?new FormData():{_token:$('meta[name=csrf-token]').attr('content'),project:cfg.project,...chatFields(),text,language};
   if(audio){data.append('_token',$('meta[name=csrf-token]').attr('content'));data.append('project',cfg.project);data.append('language',language);if(chatId())data.append('chat_session_id',chatId());data.append('audio',audio,audio.type.includes('wav')?'command.wav':audio.type.includes('mp4')?'command.m4a':audio.type.includes('ogg')?'command.ogg':'command.webm');}
   return $.ajax({url:$root.attr(audio?'data-audio':'data-normalize'),method:'POST',data,processData:!audio,contentType:audio?false:'application/x-www-form-urlencoded; charset=UTF-8',dataType:'json',headers:{Accept:'application/json'}}).done(r=>updateChat(r)).fail(x=>{if(accessDenied(x))disableAssistant();else observeProviderFailure(x);});
  }
 });
 $mic.on('click',function(){if(!cfg)return;if(voice?.active){voice.stop();return;}if(!busy){show(true);if(voice)voice.start();else failure(null,'Voice session unavailable. Type the command instead.');}});
 load();
});
})(jQuery);
