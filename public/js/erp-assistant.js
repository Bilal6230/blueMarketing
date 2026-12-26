(function($){
'use strict';
$(function(){
 const $root=$('#erp-assistant');if(!$root.length)return;
 const $panel=$root.find('#erp-ai-panel'),$messages=$root.find('[data-ai-messages]'),$form=$root.find('[data-ai-form]'),$input=$form.find('textarea'),$mic=$root.find('[data-ai-mic]'),$review=$root.find('[data-ai-review]'),$state=$root.find('[data-ai-state]');
 let cfg=null,busy=false,activeDraft=null,reviewed=null,submitting=false,recorder=null,stream=null,recordTimeout=null,chunks=[],recognition=null;
 function append(text,user){ if(!text)return; $('<div class="erp-ai-message">').toggleClass('is-user',!!user).text(text).appendTo($messages);while($messages.children().length>30)$messages.children().first().remove();$messages.scrollTop($messages[0].scrollHeight); }
 function show(open){$panel.prop('hidden',!open);$root.find('.erp-ai-float').attr('aria-expanded',String(open));}
 function setBusy(value){busy=value;$root.find('[data-ai-form] [type=submit],[data-ai-example],[data-ai-reset]').prop('disabled',value);$mic.prop('disabled',value);$review.prop('disabled',value);if(!value)$state.text(cfg&&cfg.remaining!=null?cfg.remaining+' provider requests remaining today':'');}
 function failure(xhr,fallback){const msg=xhr?.responseJSON?.message||fallback;append(msg,false);if($.blueUiFeedback)$.blueUiFeedback.outcome('error',msg,'Assistant error',$root.closest('#bm-task-editor').length?'#bm-task-editor':'body');}
 function remaining(r){if(cfg&&r&&Object.prototype.hasOwnProperty.call(r,'remaining'))cfg.remaining=r.remaining;}
 function safeDestination(plan){
  try{const url=new URL(plan.url,location.origin);
   if(url.origin!==location.origin||![new URL($root.attr('data-tasks'),location.origin).pathname,new URL($root.attr('data-schedules'),location.origin).pathname].includes(url.pathname))return null;
   return url;
  }catch(e){return null;}
 }
 function apply(plan,fromHandoff){
  if(!plan)return;
  $root.find('[data-ai-choice]').prop('hidden',plan.intent!=='create_choice');
  if(!plan.navigate)return;
  const dest=safeDestination(plan);if(!dest){append('Invalid destination. No action performed.');return;}
  const same=dest.pathname===location.pathname,hasForm=!!plan.operation;
  if(same&&hasForm){
   const result={ok:false};
   $(document).trigger('erp:assistant:apply',[plan,result]);
   if(result.ok){activeDraft=plan.draft_id;reviewed=null;$review.prop('hidden',!result.confirm).text(result.actionOnly?'Review & Apply':'Review & Save');if(plan.ready&&result.confirm&&!result.actionOnly)previewDraft(activeDraft,false);return;}
   if(result.blocked){append(result.message||'Close the existing editor before continuing.');return;}
  }
  if(same&&!hasForm && (plan.intent==='create_choice'||dest.search===location.search||fromHandoff))return;
  if(fromHandoff){append('This task action is not available in the selected directory. No changes made.');return;}
  if(!plan.handoff){append('Re-enter the command to open the destination.');return;}
  // Preserve chat continuity using a one-time, server-side user/project-bound handoff.
  dest.searchParams.set('assistant_handoff',plan.handoff);
  const $other=$('.modal.show').not('#bm-task-editor');
  if($other.length){append('Close the current modal before navigating.');return;}
  if($('.modal.show#bm-task-editor').length){append('Close the task editor before navigating to another page.');return;}
  location.assign(dest.toString());
 }
 function load(){
  const url=new URL(location.href),handoff=url.searchParams.get('assistant_handoff');
  $.getJSON($root.attr('data-status'),handoff?{handoff:handoff}:{}).done(function(r){
   if(!r.enabled){$root.prop('hidden',true);cfg=null;return;}
   cfg=r;$root.find('[data-ai-name]').text(r.name);$root.find('[data-ai-mode]').text(r.mode==='mock'?'Local mock · no API usage':'Employee Task Assistant');
   $root.find('[data-ai-notice]').text(r.mode==='mock'?'Local testing mode. Try: Create a task → Simple → employee: QA Sales Officer, title: Testing, priority: medium.':'Commands go to the configured AI provider. Review all fields before saving.');
   $root.prop('hidden',false);if(!$messages.children().length)append('Hi! I can open your task lists and prepare task forms. What would you like to do?');
   setBusy(false);
   if(handoff){url.searchParams.delete('assistant_handoff');history.replaceState(null,'',url.toString());}
   if(r.plan){show(true);append(r.plan.message);apply(r.plan,true);}
  }).fail(function(){cfg=null;$root.prop('hidden',true);});
 }
 function previewDraft(id,explain){
  reviewed=null;
  if(!id||id!==activeDraft){if(explain)append('Open the current task form before submitting.');return;}
  const result={ok:false};$(document).trigger('erp:assistant:preview',[id,result,explain]);
  if(!result.ok){if(explain){append(result.message||'The form is not ready for chat confirmation.');$input.trigger('focus');}return;}
  reviewed={id,snapshot:result.snapshot};
  append('Please review these actual form values before confirming:\n'+result.text+'\n\nShould I submit this form? You can reply in your own words, or tell me what to change.');
 }
 function submitReviewed(id){
  if(!reviewed||reviewed.id!==id||id!==activeDraft){previewDraft(id,true);return;}
  const result={ok:false};const expected=reviewed.snapshot;reviewed=null;
  $(document).trigger('erp:assistant:submit-reviewed',[id,expected,result]);
  if(result.changed){append('The form has changed since your review. Nothing submitted.');previewDraft(id,true);return;}
  if(!result.ok){append('The form could not be submitted. Check validation and review it again.');return;}
  submitting=true;setBusy(true);$state.text('Saving…');
 }
 function review(){
  if(!activeDraft||busy)return;
  const result={ok:false};$(document).trigger('erp:assistant:review',[activeDraft,result]);
  if(!result.ok)append(result.message||'Open an assistant-prepared task form first.');
 }
 function send(value){
  if(!cfg||busy||!$.trim(value))return;
  const message=$.trim(value);if(message.length>2000){failure(null,'Command is too long.');return;}
  append(message,true);$input.val('');show(true);
  setBusy(true);$state.text('Working…');
  $.ajax({url:$root.attr('data-command'),method:'POST',data:{_token:$('meta[name=csrf-token]').attr('content'),project:cfg.project,message,review_draft:reviewed?.id||''},dataType:'json',headers:{Accept:'application/json'}})
   .done(function(r){remaining(r);append(r.message);if(r.reset){$root.find('[data-ai-choice]').prop('hidden',true);activeDraft=null;reviewed=null;$review.prop('hidden',true);$(document).trigger('erp:assistant:clear');}
    else if(r.cancel_review){reviewed=null;}
    else if(r.submit_draft_id){submitReviewed(r.submit_draft_id);}
    else if(r.review_draft_id){previewDraft(r.review_draft_id,true);}
    else apply(r.plan,false);})
   .fail(x=>failure(x,'Assistant unavailable. Please try again.')).always(()=>setBusy(submitting));
 }
 $root.on('click','[data-ai-toggle]',function(){show($panel.prop('hidden'));});
 $root.on('click','[data-ai-example]',function(){send($(this).attr('data-ai-example'));});
 $root.on('click','[data-ai-reset]',function(){if(busy)return;send('reset');});
 $root.on('click','[data-ai-review]',review);
 $form.on('submit',function(e){e.preventDefault();e.stopImmediatePropagation();send($input.val());});
 $input.on('keydown',function(e){if(e.key==='Enter'&&!e.shiftKey){e.preventDefault();$form.trigger('submit');}});
 $(document).on('erp:assistant:reload',load);
 // Keep the chatbot inside the existing modal's focus boundary while preparing its form.
 $(document).on('shown.bs.modal','#bm-task-editor,#bm-task-view',function(){if(cfg&&!$panel.prop('hidden'))$root.appendTo(this);});
 $(document).on('hidden.bs.modal','#bm-task-editor,#bm-task-view',function(){if($root.closest(this).length)$root.appendTo('body');activeDraft=null;reviewed=null;$review.prop('hidden',true);});
 $(document).on('erp:assistant:taskSaved',function(e,message){
  if(!activeDraft)return;append(message||'Task saved successfully.');activeDraft=null;reviewed=null;$review.prop('hidden',true);
  // Clear conversational draft on a successful normal ERP mutation, without a provider call.
  if(cfg)$.ajax({url:$root.attr('data-command'),method:'POST',data:{_token:$('meta[name=csrf-token]').attr('content'),project:cfg.project,message:'reset'},dataType:'json',headers:{Accept:'application/json'}});
 });
 $(document).on('erp:assistant:submissionFinished',function(){submitting=false;setBusy(false);});
 function stopStream(){if(stream){stream.getTracks().forEach(t=>t.stop());stream=null;}clearTimeout(recordTimeout);recordTimeout=null;$mic.removeClass('is-recording').attr('aria-label','Record voice command');}
 function browserSpeech(){
  const Speech=window.SpeechRecognition||window.webkitSpeechRecognition;
  if(!Speech){failure(null,'Browser speech recognition is unavailable. Type the command, or select a speech provider.');return;}
  if(recognition){recognition.stop();return;}
  recognition=new Speech();recognition.lang='ur-PK';recognition.interimResults=false;recognition.maxAlternatives=1;
  recognition.onresult=function(e){
   const transcript=e.results[0][0].transcript;
   setBusy(true);$state.text('Preparing Roman Urdu transcript…');
   $.ajax({url:$root.attr('data-normalize'),method:'POST',data:{_token:$('meta[name=csrf-token]').attr('content'),project:cfg.project,text:transcript},dataType:'json',headers:{Accept:'application/json'}})
    .done(r=>{remaining(r);$input.val(r.text).trigger('focus');}).fail(x=>failure(x,'Could not prepare Roman Urdu. Type the command instead.')).always(()=>setBusy(false));
  };
  recognition.onerror=function(){failure(null,'Speech was not recognized. Try again or type the command.');};
  recognition.onend=function(){recognition=null;$mic.removeClass('is-recording').attr('aria-label','Record voice command');if(!busy)$state.text('Review transcription and press Send.');};
  try{recognition.start();$mic.addClass('is-recording').attr('aria-label','Stop recording');$state.text('Listening…');}catch(e){recognition=null;failure(null,'Could not start the microphone.');}
 }
 $mic.on('click',async function(){
  if(!cfg||busy)return;
  if(cfg.speech==='browser'){browserSpeech();return;}
  if(recorder&&recorder.state==='recording'){recorder.stop();return;}
  if(!navigator.mediaDevices?.getUserMedia||!window.MediaRecorder){failure(null,'Microphone recording requires localhost or HTTPS in a supported browser.');return;}
  try{
   $mic.prop('disabled',true);stream=await navigator.mediaDevices.getUserMedia({audio:{echoCancellation:true,noiseSuppression:true,autoGainControl:true}});
   chunks=[];recorder=new MediaRecorder(stream);
   recorder.ondataavailable=e=>{if(e.data.size)chunks.push(e.data);};
   recorder.onerror=()=>{stopStream();recorder=null;setBusy(false);failure(null,'Microphone recording failed.');};
   recorder.onstop=function(){
    const type=recorder.mimeType||'audio/webm',blob=new Blob(chunks,{type});recorder=null;chunks=[];stopStream();
    if(!blob.size||blob.size>4*1024*1024){setBusy(false);failure(null,'Recording is empty or too large.');return;}
    const fd=new FormData();fd.append('_token',$('meta[name=csrf-token]').attr('content'));fd.append('project',cfg.project);
    fd.append('audio',blob,type.includes('mp4')?'command.m4a':type.includes('ogg')?'command.ogg':'command.webm');
    setBusy(true);$state.text('Transcribing…');
    $.ajax({url:$root.attr('data-audio'),method:'POST',data:fd,processData:false,contentType:false,dataType:'json',headers:{Accept:'application/json'}})
      .done(r=>{remaining(r);$input.val(r.text).trigger('focus');}).fail(x=>failure(x,'Transcription failed.')).always(()=>setBusy(false));
   };
   recorder.start();$mic.prop('disabled',false).addClass('is-recording').attr('aria-label','Stop recording');$state.text('Recording… press mic to stop (max 30 seconds).');
   recordTimeout=setTimeout(()=>{if(recorder&&recorder.state==='recording')recorder.stop();},30000);
  }catch(e){stopStream();$mic.prop('disabled',false);failure(null,'Microphone permission denied or unavailable.');}
 });
 $(window).on('pagehide',function(){if(recognition)recognition.abort();if(recorder&&recorder.state==='recording'){recorder.onstop=null;recorder.stop();}stopStream();});
 load();
});
})(jQuery);
