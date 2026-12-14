<script>
$(function(){
 const $modal=$('#crm-capture-settings'),$form=$('#crm-capture-form'),$existing=$('#crm-capture-existing'),$events=$('#crm-capture-events');
 const urls={index:@json(route('crm.capture.settings')),save:@json(route('crm.capture.save')),discover:@json(route('crm.capture.discover')),preview:@json(route('crm.capture.preview')),retry:@json(url('admin/crm/capture-settings/retry'))};
 const token=@json(csrf_token());let data=[],busy=false;
 const ready=()=>$.blueUiFeedback&&$.blueValidationFeedback&&$.blueUiFeedback.available();
 function select(name,items){const $s=$form.find('[name="'+name+'"]').empty().append(new Option('Select',''));items.forEach(a=>$s.append(new Option(a.label,a.id)));}
 function platform(){const meta=$form.find('[name=kind]').val()==='meta';$form.find('.crm-capture-meta').toggle(meta);$form.find('.crm-capture-website').toggle(!meta);}
 function fill(){
  const row=data.find(a=>a.key===$existing.val());
  $form[0].reset();$form.find(':input').prop('disabled',false);$form.find('[name=key]').prop('readonly',!!row);
  if(row){Object.entries(row).forEach(([k,v])=>{if(k==='mapping')Object.entries(v||{}).forEach(([field,val])=>$form.find('[name="mapping['+field+']"]').val(val));else if(!['credential_configured','read_only'].includes(k))$form.find('[name="'+k+'"]').val(k==='enabled'?(v?'1':'0'):v);});
   if(row.read_only)$form.find(':input').prop('disabled',true);
  }
  platform();
 }
 function refresh(page=1,reset=false){
  return $.getJSON(urls.index,{page}).done(r=>{
   $('#crm-capture-state').text(r.enabled?'Capture master switch enabled.':'Capture master switch disabled in server configuration. Saving settings will not enable live capture.');
   data=r.connectors;
   if(reset){const current=$existing.val();$existing.empty().append(new Option('New connector',''));data.forEach(a=>$existing.append(new Option(a.key+(a.read_only?' (environment)':''),a.key)));
    select('owner_id',r.employees.map(a=>({id:a.id,label:a.name})));select('area_id',r.areas.map(a=>({id:a.id,label:a.name})));select('business_type',Object.entries(r.businesses).map(([id,a])=>({id,label:a.label})));
    $existing.val(current||'');fill();}
   const $table=$('<table class="table table-sm table-bordered">').append('<thead><tr><th>ID</th><th>Source / event</th><th>Status</th><th>Outcome / error</th><th>Attempts</th><th>Action</th></tr></thead>'),$body=$('<tbody>');
   r.events.data.forEach(a=>{const d=a.details,$tr=$('<tr>');[a.id,(d.connector||d.source||'')+' / '+(d.event||d.event_id||''),a.status,d.outcome||d.error||'—',d.attempts??'—'].forEach(v=>$tr.append($('<td>').text(v)));const $td=$('<td>');if(a.type==='crm_capture_retry'&&a.status==='pending')$td.append($('<button type="button" class="btn btn-outline-primary btn-sm crm-capture-retry">Retry</button>').data('id',a.id));$tr.append($td);$body.append($tr);});
   $events.empty().append($('<div class="table-responsive">').append($table.append($body)));
   if(!r.events.data.length)$events.append($('<p>').text('No capture events.'));
   if(page>1)$events.append($('<button type="button" class="btn btn-default btn-sm">Previous</button>').on('click',()=>refresh(page-1)));
   if(page<r.events.last_page)$events.append($('<button type="button" class="btn btn-default btn-sm">Next</button>').on('click',()=>refresh(page+1)));
  }).fail(()=>$('#crm-capture-state').text('Unable to load integration settings.'));
 }
 $modal.on('shown.bs.modal',()=>refresh(1,true));$modal.on('hidden.bs.modal',()=>{$form.find('[type=password]').val('');$('#crm-capture-sample,#crm-capture-preview-result').val('').text('');});
 $existing.on('change',fill);$form.on('change','[name=kind]',platform);
 $form.on('submit.crmCapture',function(e){e.preventDefault();e.stopImmediatePropagation();if(busy||!ready()||!$.blueUiFeedback.validate($form))return;
  busy=true;const $b=$form.find(':submit').prop('disabled',true);
  $.blueUiFeedback.confirm({title:'Save connector settings?',confirmText:'Save'}).then(ok=>{if(!ok)return;return $.ajax({url:urls.save,method:'POST',data:$form.serialize(),headers:{Accept:'application/json'}}).then(r=>{const key=$form.find('[name=key]').val();$form.find('[type=password]').val('');return refresh(1,true).then(()=>{$existing.val(key);fill();$.blueUiFeedback.notify('success',r.message);});},x=>$.blueUiFeedback.failure($form,x,'Connector could not be saved.'));}).finally(()=>{busy=false;$b.prop('disabled',false);});
 });
 $('#crm-capture-discover').on('click',function(){if(busy||!ready())return;const key=$existing.val(),resource=$('#crm-capture-resource').val();if(!key){$.blueUiFeedback.notify('error','Save and select a connector first.');return;}
  busy=true;$.ajax({url:urls.discover,method:'POST',data:{_token:token,key,resource,page_id:$form.find('[name=page_id]').val(),form_id:$form.find('[name=form_id]').val(),ad_account_id:$form.find('[name=ad_account_id]').val()},headers:{Accept:'application/json'}}).done(r=>{
   const $out=$('#crm-capture-results').empty();r.items.forEach(a=>{const $row=$('<div class="mb-1">').text((a.name||a.username||a.label||a.key||'')+' — '+(a.id||a.key||''));const dest={pages:'page_id',instagram:'instagram_id',accounts:'ad_account_id',campaigns:'campaign_id',forms:'form_id'}[resource];if(dest)$row.append($('<button type="button" class="btn btn-sm btn-outline-primary ml-2">Select</button>').on('click',()=>$form.find('[name="'+dest+'"]').val(a.id)));$out.append($row);});if(!r.items.length)$out.text('No resources returned.');
  }).fail(x=>$.blueUiFeedback.failure($form,x,'Discovery failed.')).always(()=>busy=false);
 });
 $('#crm-capture-preview').on('click',function(){if(busy||!ready())return;let fields;try{fields=JSON.parse($('#crm-capture-sample').val());}catch(e){$.blueUiFeedback.notify('error','Enter valid JSON sample fields.');return;}
  $.ajax({url:urls.preview,method:'POST',contentType:'application/json',data:JSON.stringify({_token:token,key:$existing.val(),fields}),headers:{Accept:'application/json'}}).done(r=>$('#crm-capture-preview-result').text(JSON.stringify(r,null,2))).fail(x=>$.blueUiFeedback.failure($form,x,'Preview failed.'));
 });
 $events.on('click','.crm-capture-retry',function(){if(busy||!ready())return;const id=$(this).data('id');busy=true;
  $.blueUiFeedback.confirm({title:'Retry captured inquiry?',confirmText:'Retry'}).then(ok=>{if(!ok)return;return $.ajax({url:urls.retry+'/'+id,method:'POST',data:{_token:token},headers:{Accept:'application/json'}}).then(r=>{refresh();$.blueUiFeedback.notify('success',r.message);},x=>{refresh();$.blueUiFeedback.failure($form,x,'Capture remains pending.');});}).finally(()=>busy=false);
 });
 if($.blueModuleSync)$.blueModuleSync.register('crm-capture-settings',()=> $modal.hasClass('show')?refresh():$.Deferred().resolve().promise(),()=>!busy&&!$('.swal2-container:visible').length);
});
</script>