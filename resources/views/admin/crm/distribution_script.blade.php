<script>
$(function(){
 const $modal=$('#crm-distribution'),$form=$('#crm-distribution-form'),$members=$('#crm-distribution-members'),$rules=$('#crm-distribution-rules'),$history=$('#crm-distribution-history');
 const endpoint=@json(route('crm.distribution.index')),csrf=@json(csrf_token());let people=[],busy=false,rp=1,hp=1;
 const ready=()=>$.blueUiFeedback&&$.blueValidationFeedback&&$.blueUiFeedback.available();
 function options($s,items,placeholder){$s.empty().append(new Option(placeholder,''));items.forEach(a=>$s.append(new Option(a.label,a.id)));}
 function add(){
  const $row=$('<tr>'),$employee=$('<select class="form-control dist-employee" required>'),$weight=$('<input type="number" min="1" max="100" step="1" class="form-control dist-weight" required>').val(1);
  options($employee,people.map(a=>({id:a.id,label:a.name})),'Select employee');
  $row.append($('<td>').append($employee),$('<td>').append($weight),$('<td>').append($('<input class="form-control dist-skills" maxlength="500" placeholder="sales, urdu">')),$('<td>').append($('<button type="button" class="btn btn-outline-danger btn-sm dist-remove">Remove</button>')));$members.append($row);renumber();
 }
 function renumber(){
  const rr=$form.find('[name=mode]').val()==='round_robin';let total=0;
  $members.children().each(function(i){const $r=$(this);$r.find('.dist-employee').attr('name','members['+i+'][employee_id]');$r.find('.dist-skills').attr('name','members['+i+'][skills]');const $w=$r.find('.dist-weight').attr('name','members['+i+'][weight]').prop('readonly',rr);if(rr)$w.val(1);total+=Number($w.val()||0);});
  $('#crm-distribution-total').text(rr?'Round Robin — equal turns':'Total: '+total+'% / 100%');
 }
 function table($target,headers,rows){const $t=$('<table class="table table-sm table-bordered">'),$head=$('<tr>'),$body=$('<tbody>');headers.forEach(v=>$head.append($('<th>').text(v)));rows.forEach(row=>{const $r=$('<tr>');row.forEach(v=>$r.append($('<td>').append(v instanceof jQuery?v:$('<span>').text(v??'—'))));$body.append($r);});$target.empty().append($('<div class="table-responsive">').append($t.append($('<thead>').append($head),$body)));if(!rows.length)$target.append($('<p>').text('No records.'));}
 function pager($target,p,last,change){if(p>1)$target.append($('<button type="button" class="btn btn-default btn-sm mr-2">Previous</button>').on('click',()=>change(p-1)));if(p<last)$target.append($('<button type="button" class="btn btn-default btn-sm">Next</button>').on('click',()=>change(p+1)));}
 function refresh(reset=false){
  return $.getJSON(endpoint,{rules_page:rp,history_page:hp}).done(r=>{
   people=r.employees;const name=id=>people.find(a=>String(a.id)===String(id))?.name||('#'+id);
   if(reset){options($form.find('[name=business_type]'),Object.entries(r.business_types).map(([id,a])=>({id,label:a.label})),'Any');options($form.find('[name=connector]'),r.connectors.map(a=>({id:a,label:a})),'Any');options($form.find('[name=department]'),[...new Set(people.map(a=>a.department).filter(Boolean))].map(a=>({id:a,label:a})),'Any');options($form.find('[name=fallback_id]'),people.map(a=>({id:a.id,label:a.name})),'Connector default');if(!$members.children().length)add();}
   table($rules,['Rule','Mode / scope','Dates','Configured / actual','Status','Action'],r.rules.data.map(a=>{
    const v=a.rule,counts=r.totals[a.id]||{},n=Object.values(counts).reduce((s,c)=>s+c,0);
    const stats=v.members.map(m=>name(m.employee_id)+': '+(v.mode==='round_robin'?'equal':m.weight+'%')+(m.skills?.length?' ['+m.skills.join(', ')+']':'')+' / '+(counts[m.employee_id]||0)+' ('+(n?((counts[m.employee_id]||0)*100/n).toFixed(1):'0')+'%)').join('; ');
    const extra=Object.keys(counts).filter(id=>!v.members.some(m=>String(m.employee_id)===id)).map(id=>name(id)+': fallback '+counts[id]).join('; ');
    return [a.id+' — '+v.name,[v.mode,v.platform,v.connector,v.campaign_id,v.form_id,v.department,v.business_type,v.service_category,(v.required_skills||[]).join(', ')].filter(Boolean).join(' / '),v.starts_at+' — '+(v.ends_at||'open'),stats+(extra?'; '+extra:''),a.status,a.status==='approved'?$('<button type="button" class="btn btn-outline-danger btn-sm dist-revoke">Revoke</button>').data('id',a.id):'—'];}));
   table($history,['Lead','Owner','Rule','Reason','Service / skills','Date'],r.history.data.map(a=>[a.lead_id,name(a.owner_id),a.rule_id,a.reason,[a.context?.service_category,(a.context?.required_skills||[]).join(', ')].filter(Boolean).join(' / '),a.created_at]));
   pager($rules,rp,r.rules.last_page,p=>{rp=p;refresh();});pager($history,hp,r.history.last_page,p=>{hp=p;refresh();});$('#crm-distribution-state').text('');
  }).fail(()=>$('#crm-distribution-state').text('Distribution settings could not be loaded.'));
 }
 $modal.on('shown.bs.modal',()=>refresh(true));$('#crm-distribution-add').on('click',add);
 $members.on('click','.dist-remove',function(){$(this).closest('tr').remove();renumber();}).on('input change','.dist-weight,.dist-employee',renumber);$form.on('change','[name=mode]',renumber);
 $form.on('submit.crmDistribution',function(e){
  e.preventDefault();e.stopImmediatePropagation();if(busy)return;if(!ready()){$('#crm-distribution-state').text('Required feedback unavailable.');return;}
  renumber();if(!$.blueUiFeedback.validate($form))return;
  const ids=$members.find('.dist-employee').map(function(){return $(this).val();}).get(),total=$members.find('.dist-weight').map(function(){return Number($(this).val());}).get().reduce((a,b)=>a+b,0);
  if(!ids.length||new Set(ids).size!==ids.length||($form.find('[name=mode]').val()!=='round_robin'&&total!==100)){$.blueUiFeedback.notify('error','Select distinct employees and ensure percentage allocation totals 100%.','Validation failed');return;}
  if(!window.crypto?.randomUUID){$.blueUiFeedback.notify('error','Secure request identifier unavailable.');return;}
  const payload=$form.serializeArray().filter(a=>a.name!=='request_key').map(a=>{if(['starts_at','ends_at'].includes(a.name)&&a.value)a.value=a.value.replace('T',' ')+':00';return a;});
  const fingerprint=JSON.stringify(payload);if($form.data('fingerprint')!==fingerprint){$form.data('fingerprint',fingerprint);$form.find('[name=request_key]').val(crypto.randomUUID());}
  payload.push({name:'request_key',value:$form.find('[name=request_key]').val()});busy=true;const $b=$form.find(':submit').prop('disabled',true);
  $.blueUiFeedback.confirm({title:'Save distribution rule?',confirmText:'Save'}).then(ok=>{if(!ok)return;return $.ajax({url:endpoint,method:'POST',data:payload,headers:{Accept:'application/json'}}).then(r=>{$form.removeData('fingerprint');$form.find('[name=request_key]').val('');refresh();$.blueUiFeedback.notify('success',r.message);},x=>$.blueUiFeedback.failure($form,x,'Rule could not be saved.'));}).finally(()=>{busy=false;$b.prop('disabled',false);});
 });
 $rules.on('click','.dist-revoke',function(){if(busy||!ready())return;const id=$(this).data('id');busy=true;$.blueUiFeedback.confirm({title:'Revoke distribution rule?',confirmText:'Revoke'}).then(ok=>{if(!ok)return;return $.ajax({url:endpoint+'/'+id,method:'DELETE',data:{_token:csrf},headers:{Accept:'application/json'}}).then(r=>{refresh();$.blueUiFeedback.notify('success',r.message);},x=>$.blueUiFeedback.failure($form,x,'Revoke failed.'));}).finally(()=>busy=false);});
 if($.blueModuleSync)$.blueModuleSync.register('crm-distribution',()=> $modal.hasClass('show')?refresh():$.Deferred().resolve().promise(),()=>!busy&&!$('.swal2-container:visible').length);
});
</script>