(function($){
'use strict';
$(function(){
 var $root=$('.bm-repeat-page,.bm-standard-task-page');if(!$root.length)return;
 var $shell=$root.find('.bm-task-shell'),$modal=$('#bm-task-editor').appendTo('body'),$form=$modal.find('form'),busy=false;
 var repeat=$root.hasClass('bm-repeat-page');
 var $viewer=$('#bm-task-view').appendTo('body');
 var clock=!repeat&&$.blueTaskClock,anchor=clock&&clock.makeAnchor(()=>window.performance.now());
 var viewerId=null,timerSource=null,directory=null,nearestDeadline=null,assistantDraft=null;
 function rowFor(id){
  if(!directory||id===null)return $();
  return $(directory.allRows().find(row=>$(row).attr('data-task-clock-id')===id));
 }
 function resetClock(value){if(anchor)anchor.reset(value);}
 function syncAllClocks(){
  if(!anchor||!directory)return;
  var now=anchor.now();
  if(now===null)return;
  nearestDeadline=null;
  directory.allRows().forEach(function(row){
   var $row=$(row),source=clock.data($row),state=clock.snapshot(source,now);
   clock.update($row,source,now,false);
   if(state.deadline!==null&&state.deadline>now&&(nearestDeadline===null||state.deadline<nearestDeadline))nearestDeadline=state.deadline;
  });
 }
 function tick(){
  if(!anchor||!directory||document.hidden)return;
  var now=anchor.now();
  if(now===null)return;
  // All rows' filter/export statuses cross the deadline together; only visible
  // rows and open detail/timer panels need second-by-second DOM updates.
  if(nearestDeadline!==null&&now>=nearestDeadline)syncAllClocks();
  $shell.find('[data-task-clock-row]').each(function(){var $row=$(this);clock.update($row,clock.data($row),now,false);});
  var $row=rowFor(viewerId);
  if(viewerId!==null&&$row.length)clock.update($viewer,clock.data($row),now,true);
  if(timerSource)clock.update($modal.find('[data-task-clock-modal]'),timerSource,now,true);
 }
 function viewTask($row,alreadyOpen){
  if(repeat||!$viewer.length||!$row.length)return;
  viewerId=$row.attr('data-task-clock-id');
  ['id','employee','priority','status','start','due','created'].forEach(function(key){
   var $cell=$row.children('[data-task-col="'+key+'"]');
   var label=key==='status'?$cell.find('[data-task-clock-status-label]').text():key==='due'?$cell.find('[data-task-clock-due-date]').text():$cell.text();
   $viewer.find('[data-detail="'+key+'"]').text($.trim(label)||'—');
  });
  ['title','description'].forEach(function(key){
   $viewer.find('[data-detail="'+key+'"]').text($row.find('[data-field="'+key+'"]').text()||'—');
  });
  $viewer.find('[data-detail="completion_note"]').text($row.find('[data-view-field="completion_note"]').text()||'—');
  if(anchor)clock.update($viewer,clock.data($row),anchor.now(),true);
  var history=[];
  try{history=JSON.parse($row.find('[data-view-field=execution_history]').text()||'[]');}catch(e){}
  var $history=$viewer.find('[data-detail=execution_history]').empty();
  var labels={timer_start:'Timer started',timer_pause:'Timer paused',timer_stop:'Timer stopped',timer_manual:'Manual time added',status:'Status changed'};
  function duration(value){var n=Math.max(0,Number(value)||0);return Math.floor(n/3600)+'h '+Math.floor(n%3600/60)+'m '+n%60+'s';}
  function label(value){return String(value||'').replace(/_/g,' ').replace(/^./,function(c){return c.toUpperCase();});}
  history.slice().reverse().forEach(function(entry){
   var d=entry.details||{},date=new Date(entry.at),when=isNaN(date.getTime())?'Date unavailable':date.toLocaleString('en-GB',{timeZone:'Asia/Karachi',day:'2-digit',month:'short',year:'numeric',hour:'2-digit',minute:'2-digit',second:'2-digit',hour12:true});
   var $item=$('<div class="border-bottom pb-2 mb-2">').appendTo($history);
   $('<strong>').text(labels[entry.event]||label(entry.event)).appendTo($item);
   $('<small class="d-block text-muted">').text(when+' PKT · '+(entry.actor_name||'Employee #'+entry.actor_id)).appendTo($item);
   function detail(name,value){if(value!==null&&value!==undefined&&value!=='')$('<div class="small mt-1">').append($('<strong>').text(name+': '),document.createTextNode(String(value))).appendTo($item);}
   if(['timer_pause','timer_stop','timer_manual'].includes(entry.event))detail('Recorded time',duration(d.seconds));
   if(entry.event==='timer_manual')detail('Reason',(d.input||{}).note);
   if(entry.event==='status'){detail('Transition',label(d.from)+' → '+label(d.to));detail('Note',d.note);detail('Evidence',d.proof);detail('Evidence attachment',d.evidence_file?.name);detail('Delay reason',d.delay_reason);}
   if(entry.event==='comment')detail('Comment',d.text);
   if(['checklist_added','checklist_toggled','checklist_removed'].includes(entry.event)){detail('Item',d.title);if(d.done!==undefined)detail('Completed',d.done?'Yes':'No');}
   if(entry.event==='reminder_settings')detail('Advance reminder minutes',(d.minutes||[]).join(', ')||'None');
  });
  if(!history.length)$history.text('No recorded execution history.');
  if(!alreadyOpen)$viewer.modal('show');
 }
 $root.on('click','[data-task-view]',function(){viewTask($(this).closest('tr'));});
 $viewer.on('hidden.bs.modal',function(){viewerId=null;$viewer.find('[data-detail]').empty();});
 $modal.on('hidden.bs.modal',function(){timerSource=null;assistantDraft=null;});
 function actions($scope){
  $scope.find('td[data-task-col=actions]').each(function(){
   var $cell=$(this),$source=$cell.children('.bm-task-action-source');
   if(!$source.length)return;
   $source.find('form').each(function(){var $f=$(this),$b=$f.find('button');$b.data('taskPayload',{url:$f.attr('action'),data:$f.serialize()});});
   $source.find('button').removeClass('dropdown-item').addClass('btn btn-outline-primary btn-sm').appendTo($cell);
   $source.remove();$.blueActionMenu.enhance($cell);
  });
 }
 $shell.find('[data-task-initial-skeleton]').remove();
 actions($shell);
 resetClock($shell.attr('data-task-clock-now'));
 directory=$.blueMultiDirectory.mount($shell,repeat?'Repeat Task Schedules':'Employee Tasks');
 syncAllClocks();tick();
 $shell.on('blue:directory-render',function(){$.blueActionMenu.close();tick();});
 if(clock){
  window.setInterval(tick,1000);
  $(document).on('visibilitychange.blueTaskClock',tick);
 }

 $shell.find('.bm-task-table-scroll').on('scroll',function(){$.blueActionMenu.close();});
 document.body.classList.add('bm-task-viewport');
 function fit(){var footer=$('.main-footer').outerHeight()||38;$root.css('--bm-task-height',Math.max(300,window.innerHeight-$root[0].getBoundingClientRect().top-footer-10)+'px');}
 fit();$(window).on('resize.blueRepeat',fit);
 function open(row,status,timer){
  if(busy)return;
  $form[0].reset();$.blueValidationFeedback.clear($form);
  $form.attr('action',row?$(row).attr(timer?'data-timer-url':status?'data-status-url':'data-edit-url'):$root.attr('data-store-url'));
  $form.find('[name=_method]').val(row?(timer?'POST':status?'PATCH':'PUT'):'POST');
  if(row)$(row).find('[data-field]').each(function(){var el=$form[0].elements.namedItem(this.dataset.field);if(el)el.value=this.textContent;});
  var mode=timer?'timer':status?'status':row?'edit':'create';
  $form.find('[data-editor-section]').each(function(){var visible=this.dataset.editorSection.split(' ').includes(mode);this.hidden=!visible;$(this).find(':input').prop('disabled',!visible);});
  $form.find('[data-create-task-status]').prop('disabled',mode!=='create').val('new');
  if(status){
   var $status=$form.find('[data-editor-section=status] [name=status]'),allowed=$(row).attr('data-task-status-options');
   if(allowed!==undefined){
    var options=allowed.split(',').filter(Boolean);
    $status.find('option').each(function(){this.hidden=!options.includes(this.value);this.disabled=this.hidden;});
    $status.val(options[0]||'');
   }else $status.val($(row).attr('data-status'));
  }
  $form.find('[data-editor-section=status] [name=status]').trigger('change');
  timerSource=null;
  if(timer){
   if(!window.crypto||!window.crypto.randomUUID){$.blueUiFeedback.notify('error','Secure request identity unavailable.');return;}
   $form.find('[name=request_key]').val(window.crypto.randomUUID());
   var $select=$form.find('[name=action]').empty(),running=$(row).attr('data-timer-running')==='1';
   var choices=running?($(row).attr('data-timer-actor')==='1'?['pause','stop']:[]):['start','manual'];
   choices.forEach(function(value){$select.append($('<option>').val(value).text(value.charAt(0).toUpperCase()+value.slice(1)));});
   if(!choices.length){$.blueUiFeedback.notify('warning','Timer belongs to another employee.');return;}
   $select.trigger('change');
   if(anchor){timerSource=clock.data($(row));clock.update($modal.find('[data-task-clock-modal]'),timerSource,anchor.now(),true);}
  }
  $form.find('[name=repeat_enabled]').trigger('change');
  $modal.find('[data-editor-title]').text(timer?'Task Work Timer':status?'Update Task Status':row?$root.attr('data-edit-label'):$root.attr('data-create-label'));$modal.modal('show');return true;
 }
 $root.on('click','[data-task-add]',()=>{assistantDraft=null;open(null);}).on('click','[data-task-edit]',function(){assistantDraft=null;open($(this).closest('tr')[0]);}).on('click','[data-task-status]',function(){assistantDraft=null;open($(this).closest('tr')[0],true);}).on('click','[data-task-timer]',function(){assistantDraft=null;open($(this).closest('tr')[0],false,true);});
 // The assistant may open only normal task controls. It never supplies a URL,
 // permission, hidden method, CSRF token or direct mutation from model output.
 $(document).on('erp:assistant:apply',function(e,plan,result){
  if(busy){result.blocked=true;result.message='Please wait until the current task action finishes.';return;}
  if((plan.page==='schedules')!==repeat)return;
  var op=plan.operation,create=op==='create_task'||op==='create_schedule',same=assistantDraft&&assistantDraft.id===plan.draft_id;
  if($('.modal.show').length&&!same){result.blocked=true;result.message='Close the current editor before opening a new assistant action.';return;}
  var $row=create?$():$(directory.allRows().find(row=>$.trim($(row).children('[data-task-col=id]').text())===String(plan.target)));
  var selector={view_task:'[data-task-view]',edit_task:'[data-task-edit]',edit_schedule:'[data-task-edit]',status_task:'[data-task-status]',timer_task:'[data-task-timer]',archive_task:'[data-task-archive]',toggle_schedule:'[data-task-toggle]'}[op];
  var $control=create?$root.find('[data-task-add]'):$row.find(selector||'[data-task-no-action]');
  if(!$control.length)return;
  if(op==='view_task'){viewTask($row);result.ok=true;result.confirm=false;return;}
  if(op==='archive_task'||op==='toggle_schedule'){
   assistantDraft={id:plan.draft_id,chatId:plan.chat_session_id||null,control:$control,actionOnly:true,message:plan.message};result.ok=true;result.confirm=true;result.actionOnly=true;return;
  }
  if(!same||!$modal.hasClass('show')){
   if(!open(create?null:$row[0],op==='status_task',op==='timer_task'))return;
  }
  var allowed={create_task:['employee_profile_id','title','description','priority','start_date','due_date','status'],
   edit_task:['employee_profile_id','title','description','priority','start_date','due_date'],
   create_schedule:['employee_profile_id','title','description','priority','repeat_every','repeat_unit','next_run_at','ends_at','due_after_days'],
   edit_schedule:['employee_profile_id','title','description','priority','repeat_every','repeat_unit','next_run_at','ends_at','due_after_days'],
   status_task:['status','completion_note','proof','delay_reason'],timer_task:['action','minutes','note']}[op]||[];
  Object.entries(plan.fields||{}).forEach(function([name,value]){
   if(!allowed.includes(name))return;
   var $field=$form.find('[name="'+name+'"]:enabled').not('[type=hidden]');
   if($field.length!==1)return;
   if($field.is('select')&&!$field.find('option').filter(function(){return $(this).val()===String(value);}).length)return;
   $field.val(value).trigger('change').trigger('input');
  });
  assistantDraft={id:plan.draft_id,chatId:plan.chat_session_id||null,actionOnly:false};result.ok=true;result.confirm=true;
 });
 // Preview and fingerprint the actual existing editor (including its action
 // and hidden method), never AI-supplied HTML or values. A chat approval is
 // valid only for the exact snapshot displayed to the user.
 function snapshot($source){return $source.attr('action')+'\n'+$source.serialize();}
 function previewFields($source){
  var lines=[];
  $source.find(':input:enabled').not('[type=hidden],[type=submit],[type=button]').each(function(){
   var $field=$(this);if(!this.name||($field.is(':checkbox')&&!this.checked))return;
   var value=$field.is('select')?$field.find('option:selected').text():$field.val();
   if(value===null||String(value).trim()==='')return;
   var label=$field.closest('.form-group').children('label').first().text()||this.name.replace(/_/g,' ');
   lines.push($.trim(label)+': '+String(value));
  });
  return lines;
 }
 $(document).on('erp:assistant:preview',function(e,id,result,requested){
  if(busy||!assistantDraft||assistantDraft.id!==id||assistantDraft.actionOnly||!$modal.hasClass('show'))return;
  if($form.find('[name=evidence_file]:enabled')[0]?.files?.length){result.message='Review and save the evidence attachment using the task editor Save button.';return;}
  var invalid=$form.find(':input:enabled').filter(function(){
   return this.name&&this.willValidate&&(!this.validity.valid||(this.required&&typeof this.value==='string'&&!this.value.trim()));
  }).get();
  if(invalid.length){
   var labels=invalid.map(function(el){
    var label=$(el).closest('.form-group').children('label').first().text()||el.name.replace(/_/g,' ');
    return $.trim(label.replace(/\*/g,''));
   });
   result.message='Cannot save yet. Please provide: '+Array.from(new Set(labels)).join(', ')+'.';
   if(invalid.some(el=>el.name==='employee_profile_id'))result.message+=' Which employee should I assign this to? Tell me their name or employee code.';
   if(requested){
    // Preserve existing red border/shake/error tone and toaster. The assistant
    // is already a conversation panel; do not open a second blocking dialog.
    if($.blueValidationFeedback)$.blueValidationFeedback.validate($form);
    if(window.toastr&&typeof window.toastr.error==='function')window.toastr.error(result.message,undefined,{escapeHtml:true});
   }
   return;
  }
  result.snapshot=snapshot($form);result.text=previewFields($form).join('\n');result.ok=true;
 });
 $(document).on('erp:assistant:submit-reviewed',function(e,id,expected,result){
  if(busy||!assistantDraft||assistantDraft.id!==id||assistantDraft.actionOnly||!$modal.hasClass('show'))return;
  if($form.find('[name=evidence_file]:enabled')[0]?.files?.length){result.changed=true;return;}
  if(typeof expected!=='string'||expected!==snapshot($form)){result.changed=true;return;}
  result.ok=save($form,$form.find('[type=submit]'),true,null,expected)===true;
 });
 $(document).on('erp:assistant:review',function(e,id,result){
  if(busy||!assistantDraft||assistantDraft.id!==id)return;
  if(assistantDraft.actionOnly){var payload=assistantDraft.control.data('taskPayload');if(!payload)return;result.ok=true;save($(),assistantDraft.control,false,payload);return;}
  if(!$modal.hasClass('show')||$form.find('[name=evidence_file]:enabled')[0]?.files?.length)return;
  result.ok=true;$form.trigger('submit');
 });
 $(document).on('erp:assistant:clear',function(){assistantDraft=null;});

 var refreshing=false,refreshSequence=0;
 function actionOpen(){return $('.modal.show,.modal:visible').not($viewer).length||$('.swal2-container:visible,.fvc-open:visible,.dropdown-menu.show,.blue-actions-toggle[aria-expanded=true],.blue-actions-rail.is-open').length;}

 function refresh(message,finish,silent=false){
  refreshing=true;
  var sequence=++refreshSequence;
  var stop=silent?()=>{}:$.blueTableSkeleton.begin($shell.find('tbody'),{directory:true,rows:10,widths:repeat?[45,85,70,65,78,65,52,45,40]:[45,90,70,48,45,68,68,75,40]});
  return $.ajax({url:location.href,dataType:'html',cache:false,headers:{Accept:'text/html'}}).done(function(html){
   if(sequence!==refreshSequence)return;
   // An editor/menu might open during the HTTP read, after the readiness guard.
   // Requeue the invalidation rather than discarding the refresh or collapsing the menu.
   if(silent&&(busy||actionOpen())){$.blueModuleSync?.invalidate(repeat?'recurrences':'tasks');return;}
   var $fresh=$('<div>').append($.parseHTML(html,document,false)).find('.bm-task-page .bm-task-shell');
   if(!$fresh.length){if(!silent)$.blueUiFeedback.notify('warning','Saved. Refresh the page to see changes.');return;}
   $fresh.find('[data-task-initial-skeleton]').remove();
   var $wrap=$shell.find('.bm-task-table-scroll'),top=$wrap.scrollTop(),left=$wrap.scrollLeft();
   resetClock($fresh.attr('data-task-clock-now'));
   actions($fresh);directory.replace($fresh);syncAllClocks();tick();$wrap.scrollTop(top).scrollLeft(left);
   if(viewerId!==null){
    var $latest=rowFor(viewerId);
    if($latest.length)viewTask($latest,true);
    else $viewer.modal('hide');
   }
   if(!silent)$.blueUiFeedback.notify('success',message);
  }).fail(function(){if(!silent)$.blueUiFeedback.notify('warning','Saved, but refresh failed. Reload the page.');}).always(function(){if(sequence===refreshSequence)refreshing=false;stop();if(finish)finish();});
 }
 if($.blueModuleSync)$.blueModuleSync.register(repeat?'task-recurrences':'employee-tasks',()=>refresh(null,null,true),
   ()=>!busy&&!refreshing&&!actionOpen()
     &&!$root.find('input:focus,select:focus,textarea:focus').length);
 function save($source,$button,editing,payload,chatSnapshot){
  if(busy)return;
  if(chatSnapshot!==undefined&&(!editing||!assistantDraft||assistantDraft.actionOnly||snapshot($source)!==chatSnapshot))return;
  if(!$.blueUiFeedback||!$.blueValidationFeedback||!$.blueUiFeedback.available()){if(editing)$source.find('.bm-task-error').text('Action feedback unavailable. Reload before saving.');return;}
  if(editing){
   if(!$.blueUiFeedback.validate($source))return;
   var next=$source.find('[name=next_run_at]').val(),end=$source.find('[name=ends_at]').val(),errors={};
   if(next&&new Date(next)<=new Date())errors.next_run_at=['Choose a future assignment time.'];
   if(next&&end&&end<next)errors.ends_at=['End date cannot precede next assignment.'];
   var start=$source.find('[name=start_date]').val(),due=$source.find('[name=due_date]').val(),repeatEnd=$source.find('[name=repeat_ends_at]').val();
   if(start&&due&&due<start)errors.due_date=['Due date cannot precede start date.'];
   if(next&&repeatEnd&&repeatEnd<next)errors.repeat_ends_at=['End date cannot precede next assignment.'];
   var nextStatus=$source.find('[data-editor-section=status] [name=status]:enabled').val();
   if(['rework','completed'].includes(nextStatus)&&!$.trim($source.find('[name=completion_note]').val()))errors.completion_note=['Enter a completion or rework note.'];
   var evidence=$source.find('[name=evidence_file]:enabled')[0]?.files?.[0];
   if(nextStatus==='completed'&&!$.trim($source.find('[name=proof]').val())&&!evidence)errors.proof=['Enter a work evidence reference or attach a photo/PDF.'];
   if(evidence&&(evidence.size>5*1024*1024||!/\.(jpg|jpeg|png|webp|pdf)$/i.test(evidence.name)))errors.evidence_file=['Choose a JPG, PNG, WebP or PDF file up to 5 MB.'];
   if(evidence&&chatSnapshot!==undefined)return;
   if(Object.keys(errors).length){$.blueValidationFeedback.showErrors($source,errors);return;}
  }
  var assistantRequest=chatSnapshot!==undefined||!!assistantDraft,assistantChatId=assistantDraft?.chatId||null;
  busy=true;$button.prop('disabled',true);
  function finish(){busy=false;$button.prop('disabled',false);if(chatSnapshot!==undefined)$(document).trigger('erp:assistant:submissionFinished');}
  var assistantSnapshot=assistantDraft&&editing?$source.serialize():null;
  // Files are never uploaded by the assistant; an explicitly reviewed native
  // Save captures the actual selected file and fields before confirmation.
  var multipart=editing&&!!$source.find('[name=evidence_file]:enabled')[0]?.files?.length;
  var prepared=multipart?new FormData($source[0]):null;
  var reviewedFile=multipart?$source.find('[name=evidence_file]:enabled')[0].files[0]:null;
  var fileSnapshot=multipart?$source.serialize():null;
  var $preview=null;
  if(assistantSnapshot!==null){
   $preview=$('<div class="text-left small">');
   $source.find(':input:enabled').not('[type=hidden],[type=submit],[type=button]').each(function(){
    var $field=$(this);if(!this.name||($field.is(':checkbox')&&!this.checked))return;
    var value=$field.is('select')?$field.find('option:selected').text():$field.val();
    if(value===null||String(value).trim()==='')return;
    var label=$field.closest('.form-group').children('label').first().text()||this.name.replace(/_/g,' ');
    $('<div class="mb-1">').append($('<strong>').text($.trim(label)+': '),$('<span>').text(String(value))).appendTo($preview);
   });
  }
  // Manual save still uses SweetAlert2. A separately reviewed chat approval
  // has already provided the confirmation; reuse the identical save path.
  var confirmation=chatSnapshot!==undefined?Promise.resolve(true):$.blueUiFeedback.confirm({html:$preview?$preview[0]:undefined,text:multipart?'Save with evidence file: '+reviewedFile.name:assistantDraft?.message||undefined,title:editing?(repeat?'Save schedule?':($source.find('[name=action]:enabled').val()?'Confirm timer action?':($source.find('[data-editor-section=status] [name=status]:enabled').val()?'Confirm task status change?':'Save task?'))):repeat?'Change schedule status?':'Confirm task action?',confirmText:editing?'Save':'Apply'});
  confirmation.then(function(ok){
   if(!ok){finish();return;}
   if((assistantSnapshot!==null&&assistantSnapshot!==$source.serialize())||(chatSnapshot!==undefined&&chatSnapshot!==snapshot($source))){$.blueUiFeedback.notify('warning','The form changed. Review and confirm again.');finish();return;}
   if(multipart&&(reviewedFile!==$source.find('[name=evidence_file]:enabled')[0]?.files?.[0]||fileSnapshot!==$source.serialize())){$.blueUiFeedback.notify('warning','The evidence or form changed. Review it again.');finish();return;}
   $.ajax({url:payload?payload.url:$source.attr('action'),type:'POST',data:payload?payload.data:(multipart?prepared:(assistantSnapshot??$source.serialize())),processData:!multipart,contentType:multipart?false:'application/x-www-form-urlencoded; charset=UTF-8',dataType:'json',headers:assistantRequest?{Accept:'application/json','X-ERP-Assistant':'1',...(assistantChatId?{'X-ERP-Assistant-Chat':assistantChatId}:{})}:{Accept:'application/json'}}).done(function(result){
    if(result.success!==true){$.blueUiFeedback.notify('error',result.message||'Unable to save schedule.');finish();return;}
    if(assistantDraft){$(document).trigger('erp:assistant:taskSaved',[result.message||'Saved.']);assistantDraft=null;}
    if(editing)$modal.modal('hide');refresh(result.message||'Saved.',finish);
   }).fail(function(xhr){if(assistantRequest&&xhr.status===403&&/assistant is disabled|robin access is inactive/i.test(xhr.responseJSON?.message||''))$(document).trigger('erp:assistant:reload');$.blueUiFeedback.failure($source,xhr,'Unable to save schedule.');finish();});
  },finish);
  return true;
 }
 $form.on('submit',function(e){e.preventDefault();e.stopImmediatePropagation();save($form,$form.find('[type=submit]'),true);});
 $root.on('click','[data-task-toggle],[data-task-archive]',function(e){e.preventDefault();assistantDraft=null;save($(),$(this),false,$(this).data('taskPayload'));});
 $form.on('change','[data-editor-section=status] [name=status]',function(){var enabled=!this.disabled&&$(this).val()==='completed';var $evidence=$form.find('[data-task-evidence-input]');$evidence.prop('hidden',!enabled).find(':input').prop('disabled',!enabled);if(!enabled)$evidence.find(':input').val('');});
 $form.on('change','[name=action]',function(){var manual=$(this).val()==='manual'&&!this.disabled;$form.find('[data-manual-time]').prop('hidden',!manual).find(':input').prop('disabled',!manual).prop('required',manual);});
 $form.on('change','[name=repeat_enabled]',function(){var enabled=this.checked&&!this.disabled;$form.find('[data-task-repeat-fields]').prop('hidden',!enabled).find(':input').prop('disabled',!enabled);$form.find('[data-required-repeat]').prop('required',enabled);});
 $shell.removeClass('bm-task-initializing').attr('aria-busy','false');
});
})(jQuery);
