(function($){
'use strict';
$(function(){
 const $form=$('#erp-assistant-config');if(!$form.length)return;
 const $save=$form.find('[type=submit]'),$status=$form.find('[data-ai-settings-status]'),$provider=$form.find('[name=provider]'),$mode=$form.find('[name=mode]'),$key=$form.find('[name=api_key]');
 let current=null,busy=false,loading=false,tab='configuration',editor=null,reportRevision=null,reportProject=null,reportBusy=false;
 const pages={usage:1,audit:1},lastPages={usage:1,audit:1},requests={usage:null,audit:null},sequence={usage:0,audit:0};
 const budgetNames=['daily_limit','daily_token_limit','daily_audio_seconds_limit','default_user_daily_limit','default_user_daily_token_limit','default_user_daily_audio_seconds_limit'];
 const configNames=['revision','name','enabled','mode','provider','model','api_key','speech',...budgetNames,'chat_retention_days','file_retention_days','retain_raw_audio'];
 const guidanceGroups={general:'General ERP',crm:'CRM',finance:'Finance / Accounting',booking:'Plot and Booking',tasks:'Employee Tasks',attendance:'Attendance',definitions:'Definitions / Employees',stock:'Store and Inventory',labour:'Labour',correspondence:'Correspondence',admin:'Administration'};
 const value=v=>v===null||v===undefined?'—':Number.isFinite(Number(v))?Number(v).toLocaleString('en-US',{maximumFractionDigits:8}):'—';
 const $model=$form.find('[name=model]'),$speech=$form.find('[name=speech]'),$enabled=$form.find('[name=enabled]');
 const speechOptions=$speech.find('option').map(function(){return {value:this.value,text:this.textContent};}).get();
 function currentProviderLabel(){return $provider.find('option:selected').text()||'Provider';}
 function displayName(value){
  const name=value||'Robin';
  $form.find('[data-assistant-display-name]').text(name);

 }
 function update(){
  const provider=$provider.val(),liveMode=$mode.val()==='live',live=liveMode&&$enabled.val()==='1',retained=current&&current.provider===provider&&current.has_key;
  const label=currentProviderLabel();
  $form.find('label[for=ai-key]').text(label+' API key'+(live&&!retained?' *':''));
  $form.find('label[for=ai-model]').text(label+' Model ID *');
  $model.attr('placeholder','Enter exact model ID from '+label+' console');
  $key.prop('required',live&&!retained).attr('placeholder',retained?'Configured — leave blank to retain':'Enter '+label+' API key');
  // Rebuild the choices, rather than presenting incompatible speech providers.
  const selected=$speech.val()||current?.speech||'browser';
  const available=speechOptions.filter(o=>o.value==='browser'||o.value===provider);
  $speech.empty();available.forEach(o=>$speech.append($('<option>').val(o.value).text(o.text)));
  $speech.val(available.some(o=>o.value===selected)?selected:'browser');
  // Mock mode sends no credentials/requests. Keep saved provider configuration
  // intact so the operator can return to Live without re-entering credentials.
  const showProvider=liveMode||!current;
  $provider.closest('.form-group').toggle(showProvider);
  $model.closest('.form-group').toggle(showProvider);
  $key.closest('.form-group').toggle(showProvider);
  $speech.closest('.form-group').toggle(showProvider);
  $form.find('.ai-provider-card').toggle(showProvider);

 }
 function load(){
  if(busy||loading)return;
  loading=true;$save.prop('disabled',true);$status.text('Loading…');
  $.getJSON($form.attr('action')).done(function(v){
   current=v;displayName(v.name);['revision','name','mode','provider','model','speech',...budgetNames].forEach(k=>$form.find('[name='+k+']').val(v[k]??''));
   $form.find('[name=chat_retention_days]').val(v.chat_retention_days??90);
   $form.find('[name=file_retention_days]').val(v.file_retention_days??30);
   $form.find('[name=retain_raw_audio]').val(v.retain_raw_audio?'1':'0');
   renderGuidance(v.knowledge_guidance||[]);
   $mode.val(v.mode==='mock'&&v.mock_allowed?'mock':'live');$form.find('[name=enabled]').val((v.enabled??v.mode!=='disabled')?'1':'0');
   $form.find('[name=mode] option[value=mock]').prop('disabled',!v.mock_allowed);$key.val('');update();
   $status.text('');$save.prop('disabled',false);showTab('configuration',false);
   if(!$save.length)$form.find('input,select,textarea,[data-ai-guidance-add],[data-ai-guidance-remove]').prop('disabled',true);
  }).fail(function(){$status.text('Settings unavailable. Reopen AI Integration to retry.');}).always(()=>{loading=false;});
 }
 $provider.on('change',function(){
  $key.val('');const same=current&&$provider.val()===current.provider;
  $model.val(same?current.model:'');if(same)$speech.val(current.speech);update();
 });
 $mode.on('change',function(){
  if($mode.val()==='mock'&&current){
   $provider.val(current.provider);$model.val(current.model);$speech.val(current.speech);$key.val('');

  }
  update();
 });
 $form.find('[name=enabled]').on('change',update);
 $form.on('submit',function(e){
  e.preventDefault();if(!$save.length||busy||loading||reportBusy||!current||['usage','audit'].includes(tab)||!$.blueUiFeedback)return;
  if(!$.blueUiFeedback.validate($form)){revealInvalid();return;}
  busy=true;$(document).trigger('erp:assistant:settings-busy',[true]);$save.prop('disabled',true);
  $.blueUiFeedback.confirm({title:'Save AI assistant settings?',...($mode.val()==='live'&&$enabled.val()==='1'?{text:'Live mode sends commands, speech or selected document text to the configured provider. Use test data with free keys; provider charges may apply.'}:{}),confirmText:'Save'}).then(function(ok){
   if(!ok)return;
   return $.ajax({url:$form.attr('action'),method:'POST',data:JSON.stringify(settingsPayload()),contentType:'application/json',dataType:'json',headers:{Accept:'application/json','X-CSRF-TOKEN':csrf()}})
    .then(function(){ const name=$form.find('[name=name]').val()||'Robin';displayName(name);$key.val('');$.blueUiFeedback.notify('success','AI settings saved. Refresh this page to show '+name+' if your role permits it.');$(document).trigger('erp:assistant:reload');$(document).trigger('erp:assistant:settings-saved');current=null; },
      function(xhr){$.blueUiFeedback.failure($form,xhr,'Unable to save assistant settings.');revealInvalid();});
  }).finally(function(){busy=false;$(document).trigger('erp:assistant:settings-busy',[false]);$save.prop('disabled',false);if(!current)load();});
 });

 function csrf(){return $form.find('[name=_token]').val()||$('meta[name=csrf-token]').attr('content');}
 function settingsPayload(){
  const data={};
  configNames.forEach(k=>{
   const entry=$form.find('[name="'+k+'"]').val();
   data[k]=[...budgetNames,'chat_retention_days','file_retention_days','revision'].includes(k)?(entry===''?null:Number(entry)):entry;
  });
  data.knowledge_guidance=$form.find('[data-ai-guidance-row]').map(function(){
   const row=$(this);
   return {module:row.find('[data-ai-guidance-module]').val(),instruction:row.find('[data-ai-guidance-instruction]').val().trim(),example:row.find('[data-ai-guidance-example]').val().trim()};
  }).get();
  return data;
 }
 function indexGuidance(){
  $form.find('[data-ai-guidance-row]').each(function(i){
   $(this).find('[data-ai-guidance-module]').attr('name','knowledge_guidance['+i+'][module]');
   $(this).find('[data-ai-guidance-instruction]').attr('name','knowledge_guidance['+i+'][instruction]');
   $(this).find('[data-ai-guidance-example]').attr('name','knowledge_guidance['+i+'][example]');
  });
  const count=$form.find('[data-ai-guidance-row]').length;
  $form.find('[data-ai-guidance-add]').prop('disabled',!$save.length||count>=12);
  $form.find('[data-ai-guidance-empty]').prop('hidden',count!==0);
 }
 function addGuidance(data={}){
  const $row=$('<div>',{'class':'ai-guidance-row','data-ai-guidance-row':''});
  const $fields=$('<div>',{'class':'ai-guidance-fields'});
  const $module=$('<select>',{'class':'form-control form-control-sm','aria-label':'ERP module','data-ai-guidance-module':''});
  Object.entries(guidanceGroups).forEach(([k,label])=>$module.append($('<option>').val(k).text(label)));
  const $instruction=$('<textarea>',{'class':'form-control form-control-sm',rows:2,maxlength:280,required:true,'aria-label':'Approved instruction','data-ai-guidance-instruction':'',placeholder:'Approved domain instruction'});
  const $example=$('<textarea>',{'class':'form-control form-control-sm',rows:2,maxlength:180,'aria-label':'Example prompt','data-ai-guidance-example':'',placeholder:'Optional generic example'});
  const $remove=$('<button>',{type:'button','class':'btn btn-sm btn-outline-danger ai-guidance-remove','data-ai-guidance-remove':'','aria-label':'Remove guidance'}).append($('<i>',{'class':'fas fa-trash-alt mr-1','aria-hidden':'true'}),'Remove');
  const field=(label,$input)=>$('<div>',{'class':'ai-guidance-field'}).append($('<label>').text(label),$input);
  $row.append($fields.append(field('ERP module',$module),field('Instruction *',$instruction),field('Example (optional)',$example),$remove));
  $module.val(data.module||'general');$instruction.val(data.instruction||'');$example.val(data.example||'');
  if(!$save.length)$row.find(':input').prop('disabled',true);
  $form.find('[data-ai-guidance-list]').append($row);indexGuidance();
 }
 function renderGuidance(list){
  $form.find('[data-ai-guidance-list]').empty();
  if(Array.isArray(list))list.slice(0,12).forEach(addGuidance);
  indexGuidance();
 }
 $form.on('click','[data-ai-guidance-add]',function(){if(!busy&&!loading&&$save.length&&$form.find('[data-ai-guidance-row]').length<12)addGuidance();});
 $form.on('click','[data-ai-guidance-remove]',function(){if(busy||loading||!$save.length)return;$(this).closest('[data-ai-guidance-row]').remove();indexGuidance();});
 function revealInvalid(){
  const target=$form.find('[aria-invalid=true],.is-invalid').first().closest('[data-ai-settings-panel]').attr('data-ai-settings-panel');
  if(target)showTab(target,false);
 }
 function closeEditor(){
  editor=null;$form.find('[data-ai-user-editor]').prop('hidden',true).find('[data-ai-user-limit]').prop('disabled',true).removeAttr('name').val('');
 }
 function showTab(key,read=true){
  if(!['configuration','limits','knowledge','usage','audit'].includes(key)||busy||reportBusy)return;
  tab=key;
  $form.find('[data-ai-settings-tab]').each(function(){
   const active=$(this).attr('data-ai-settings-tab')===key;$(this).toggleClass('active',active).attr({'aria-selected':active?'true':'false',tabindex:active?'0':'-1'});
  });
  $form.find('[data-ai-settings-panel]').each(function(){$(this).prop('hidden',$(this).attr('data-ai-settings-panel')!==key);});
  $form.find('.ai-settings-body').scrollTop(0);
  $save.prop('hidden',['usage','audit'].includes(key));
  if(key!=='usage')closeEditor();
  if(read&&['usage','audit'].includes(key))loadReport(key,1);
 }
 $form.on('click','[data-ai-settings-tab]',function(){showTab($(this).attr('data-ai-settings-tab'));});
 $form.on('keydown','[data-ai-settings-tab]',function(e){
  const $tabs=$form.find('[data-ai-settings-tab]'),index=$tabs.index(this),count=$tabs.length;
  let next={ArrowRight:(index+1)%count,ArrowLeft:(index+count-1)%count,Home:0,End:count-1}[e.key];
  if(next===undefined)return;
  e.preventDefault();const $next=$tabs.eq(next);showTab($next.attr('data-ai-settings-tab'));if($next.hasClass('active'))$next.trigger('focus');
 });
 function emptyRows($body,message,cols){
  $body.empty().append($('<tr>',{'class':'ai-empty-row'}).append($('<td>',{colspan:cols,'class':'text-center text-muted'}).append($('<i>',{'class':'far fa-folder-open','aria-hidden':'true'}),$('<span>').text(message))));
 }
 function pageButtons(key,p){
  pages[key]=Number(p?.page)||1;lastPages[key]=Math.max(1,Number(p?.last_page)||1);
  const $pager=$form.find('[data-ai-pagination="'+key+'"]');
  $pager.find('[data-ai-page-info]').text('Page '+pages[key]+' / '+lastPages[key]+' · '+value(p?.total??0)+' records');
  $pager.find('[data-ai-page-prev]').prop('disabled',pages[key]<=1);
  $pager.find('[data-ai-page-next]').prop('disabled',pages[key]>=lastPages[key]);
 }
 // Distinguish an unconfigured cap (null) from an unknown actual measurement.
 const capValue=v=>v===null?'No cap':value(v);
 function metrics(items){
  const $stack=$('<div>',{'class':'ai-metric-stack'});
  items.forEach(([label,v,tone])=>{
   const $line=$('<div>',{'class':'ai-metric-line'});if(tone)$line.addClass(tone);
   $stack.append($line.append($('<span>').text(label),$('<strong>').text(v)));
  });
  return $stack;
 }
 function budgetMetrics(budget){
  return metrics([['Requests',capValue(budget.requests)],['Tokens',capValue(budget.tokens)],['Voice sec',capValue(budget.audio_seconds)]]);
 }
 function tokenMetrics(a){return metrics([['Input',value(a.input_tokens)],['Output',value(a.output_tokens)],['Cached',value(a.cached_tokens)]]);}
 function outcomeMetrics(a){return metrics([['Success',value(a.successful_requests),'is-good'],['Failed',value(a.failed_requests),'is-bad'],['Pending',value(a.pending_requests),'is-warn'],['Unknown',value(a.unknown_calls)]]);}
 function allowanceMetrics(remaining,limits,unit){return metrics([['Remaining',capValue(remaining[unit])],['Daily cap',capValue(limits[unit])]]);}
 function metricCard(title,icon,main,bottom){
  const $card=$('<div>',{'class':'ai-metric-card'});
  $card.append($('<div>',{'class':'ai-metric-title'}).append($('<i>',{'class':icon,'aria-hidden':'true'}),$('<span>').text(title)),main);
  if(bottom)$card.append($('<div>',{'class':'ai-metric-bottom'}).append(bottom));
  return $card;
 }
 function largeMetric(v,unit){return $('<div>',{'class':'ai-metric-main'}).append($('<span>').text(value(v)),$('<small>').text(unit));}
 function usageMessage(message){$form.find('[data-ai-global-usage]').removeAttr('aria-busy').empty().append($('<div>',{'class':'ai-usage-message'}).text(message));}
 function usageLoading(){
  const $summary=$form.find('[data-ai-global-usage]').attr('aria-busy','true').empty();
  $summary.append($('<span>',{'class':'sr-only'}).text('Loading usage…'));
  for(let i=0;i<4;i++){
   const $card=$('<div>',{'class':'ai-metric-card ai-metric-loading','aria-hidden':'true'});
   [55,36,80,64,72].forEach(width=>$card.append($('<span>',{'class':'bm-skeleton-bar'}).css('width',width+'%')));
   $summary.append($card);
  }
 }
 function renderUsage(result,$body){
  $body.empty();reportProject=result.project_id;reportRevision=result.revision;
  if(result.date)$form.find('[data-ai-usage-date]').val(result.date);
  const global=result.global||{},usage=global.usage||{},u=usage.used||{},a=usage.actual||{},r=global.remaining||{},limits=global.limits||{};
  $form.find('[data-ai-global-usage]').removeAttr('aria-busy').empty().append(
   metricCard('Provider requests','fas fa-exchange-alt',largeMetric(u.requests,'requests'),allowanceMetrics(r,limits,'requests')),
   metricCard('Tokens measured','fas fa-layer-group',tokenMetrics(a),allowanceMetrics(r,limits,'tokens')),
   metricCard('Voice measured','fas fa-microphone',largeMetric(a.audio_seconds,'seconds'),allowanceMetrics(r,limits,'audio_seconds')),
   metricCard('Provider outcomes','fas fa-chart-bar',outcomeMetrics(a),metrics([['Est. cost (USD)',value(a.estimated_cost)]]))
  );
  const rows=result.users?.data||[];
  rows.forEach(user=>{
   const metric=user.usage||{},actual=metric.actual||{},used=metric.used||{},rem=user.remaining||{},limit=user.effective_limits||{};
   const $tr=$('<tr>');
   const $name=$('<td>').text(String(user.name||'User'));
   $tr.append($name,$('<td>').append($('<strong>').text(value(used.requests))),$('<td>').append(tokenMetrics(actual)),
    $('<td>').text(value(actual.audio_seconds)),$('<td>').append(outcomeMetrics(actual)),$('<td>').text(value(actual.estimated_cost)),$('<td>').append(budgetMetrics(rem)));
   const $actions=$('<td>').append(budgetMetrics(limit));
   if($save.length&&$form.find('[data-ai-user-save]').length)$actions.append($('<button>',{type:'button','class':'btn btn-sm btn-outline-primary ai-limit-button','data-ai-user-edit':'','aria-label':'Edit limits for '+String(user.name||'User')}).append($('<i>',{'class':'fas fa-sliders-h','aria-hidden':'true'}),'Edit limits').data('user',user));
   $body.append($tr.append($actions));
  });
  if(!rows.length)emptyRows($body,'No users found.',8);
  pageButtons('usage',result.users?.pagination);
 }
 function auditDate(raw){
  const $td=$('<td>',{'class':'ai-date-cell'});
  const s=String(raw||'—'),match=s.match(/^(\d{4}-\d{2}-\d{2})[ T](.+)$/);
  if(match)$td.append($('<span>').text(match[1]),$('<span>',{'class':'ai-date-time'}).text(match[2]));else $td.text(s);
  return $td;
 }
 function renderAudit(result,$body){
  $body.empty();const rows=result.data||[];
  rows.forEach(row=>{
   const c=row.counts||{},o=row.action_outcomes||{},$tr=$('<tr>');
   const status=String(row.status||'Unknown'),$status=$('<span>',{'class':'ai-status-badge'}).text(status);
   if(status==='active')$status.addClass('ai-status-active');
   const $actions=$('<td>',{'class':'ai-action-cell'});
   if(row.last_action)$actions.append($('<span>',{'class':'ai-last-action'}).text(row.last_action));
   $actions.append(metrics([['Prepared / pending',value((o.prepared||0)+(o.pending||0))],
    ['Browser ok',value(o.reported_success||0),'is-good'],['Browser error',value(o.reported_failed||0),'is-bad'],['Browser unknown',value(o.reported_unknown||0)],
    ['HTTP <400',value(o.native_http_success||0),'is-good'],['HTTP ≥400',value(o.native_http_failed||0),'is-bad']]));
   $tr.append($('<td>').text(row.user_name||'User'),$('<td>').append($status),auditDate(row.created_at),auditDate(row.last_message_at),
    $('<td>').append(metrics([['Prompts',value(c.user)],['Replies',value(c.assistant)]])),$actions,
    $('<td>').append(metrics([['Calls',value(c.provider_call)],['Files',value(c.file)]])),
    $('<td>').append(metrics([['Likes',value(row.feedback?.likes),'is-good'],['Dislikes',value(row.feedback?.dislikes),'is-bad']])));
   $body.append($tr);
  });
  if(!rows.length)emptyRows($body,'No sessions found.',8);
  pageButtons('audit',result.pagination);
 }
 function loadReport(key,page=1){
  if(reportBusy)return;
  if(key==='usage')closeEditor();
  const $body=$form.find('[data-ai-'+key+'-rows]'),url=$form.attr('data-ai-'+key),seq=++sequence[key];
  requests[key]?.abort?.();
  if($.blueTableSkeleton)$.blueTableSkeleton.show($body,{rows:6,columns:8,directory:true});
  else emptyRows($body,'Loading…',8);
  const $pager=$form.find('[data-ai-pagination="'+key+'"]');$pager.find('button').prop('disabled',true);
  if(key==='usage')usageLoading();
  const params={page,per_page:25};
  if(key==='usage'){const date=$form.find('[data-ai-usage-date]').val();if(date)params.date=date;}
  const req=$.getJSON(url,params);requests[key]=req;
  req.done(function(result){
   if(sequence[key]!==seq)return;
   if(key==='usage')renderUsage(result,$body);else renderAudit(result,$body);
  }).fail(function(xhr,status){
   if(sequence[key]!==seq||status==='abort')return;
   emptyRows($body,'Report unavailable. Check permissions and migration, then refresh.',8);
   if(key==='usage')usageMessage('Usage unavailable.');
   pageButtons(key,{page:1,last_page:1,total:0});
  }).always(function(){if(sequence[key]===seq){$.blueTableSkeleton?.clear($body);requests[key]=null;}});
 }
 $form.on('click','[data-ai-usage-refresh],[data-ai-audit-refresh]',function(){loadReport($(this).is('[data-ai-usage-refresh]')?'usage':'audit',1);});
 $form.on('change','[data-ai-usage-date]',function(){if(tab==='usage')loadReport('usage',1);});
 $form.on('click','[data-ai-page-prev],[data-ai-page-next]',function(){
  const key=$(this).closest('[data-ai-pagination]').attr('data-ai-pagination');
  const p=pages[key]+($(this).is('[data-ai-page-next]')?1:-1);if(p>=1&&p<=lastPages[key])loadReport(key,p);
 });
 $form.on('click','[data-ai-user-edit]',function(){
  if(reportBusy||!current||!$save.length)return;
  if(Number(current.revision)!==Number(reportRevision)){$.blueUiFeedback.notify('warning','Settings changed. Reopen AI Integration before editing limits.');return;}
  editor=$(this).data('user');
  const $editor=$form.find('[data-ai-user-editor]').prop('hidden',false);
  $editor.find('[data-ai-edit-user-name]').text(editor.name||'User');
  $editor.find('[data-ai-user-limit]').each(function(){$(this).prop('disabled',false).attr('name',$(this).attr('data-ai-user-limit')).val(editor.override?.[$(this).attr('data-ai-user-limit')]??'');});
  $editor.find('[data-ai-user-limit]').first().trigger('focus');
 });
 $form.on('click','[data-ai-user-cancel]',function(){if(!reportBusy)closeEditor();});
 $form.on('click','[data-ai-user-save]',function(){
  if(!editor||reportBusy||!current||!$save.length||!$.blueUiFeedback)return;
  const $editor=$form.find('[data-ai-user-editor]');
  if(!$.blueUiFeedback.validate($editor))return;
  const data={user_id:editor.user_id,project_id:reportProject,revision:reportRevision};
  $editor.find('[data-ai-user-limit]').each(function(){const $field=$(this);data[$field.attr('data-ai-user-limit')]=$field.val()===''?null:Number($field.val());});
  reportBusy=true;$(document).trigger('erp:assistant:settings-busy',[true]);const $button=$(this).prop('disabled',true);
  $.blueUiFeedback.confirm({title:'Save user limits?',confirmText:'Save'}).then(function(ok){
   if(!ok)return;
   return $.ajax({url:$form.attr('data-ai-limits'),method:'POST',data:JSON.stringify(data),contentType:'application/json',dataType:'json',headers:{Accept:'application/json','X-CSRF-TOKEN':csrf()}}).then(function(result){
    current.revision=result.revision;reportRevision=result.revision;$form.find('[name=revision]').val(result.revision);
    $.blueUiFeedback.notify('success','Individual usage limits saved.');closeEditor();
    $(document).trigger('erp:assistant:reload');reportBusy=false;loadReport('usage',pages.usage);
   },xhr=>$.blueUiFeedback.failure($editor,xhr,'Unable to save user limits.'));
  }).finally(function(){reportBusy=false;$button.prop('disabled',false);$(document).trigger('erp:assistant:settings-busy',[false]);});
 });
 $(document).on('erp:assistant:settings-open',load);
 if(!$form.prop('hidden')&&$form.closest('.modal.show').length)load();
});
})(jQuery);
