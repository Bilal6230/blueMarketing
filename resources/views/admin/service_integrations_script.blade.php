<script>
$(function(){
 const $root=$('#service-integration-forms'),$status=$('#service-integration-status');
 const fields=@json(collect(\App\Services\Configuration\ServiceIntegrations::fields())->map(fn($group)=>collect($group)->map(fn($f)=>['secret'=>$f[2]])->all())->all());
 const titles={smtp:'Email / SMTP',pusher:'Pusher / Realtime',whatsapp:'WhatsApp Business',recaptcha:'Google reCAPTCHA',meta:'Meta Lead Integrations',email_inbound:'Email Inbound Adapter'};
 const hosts=@json(\App\Services\Configuration\ServiceIntegrations::SMTP_HOSTS);
 const writable=@json(auth()->user()->can('update setting'));
 let busy=false,dirty=false;
 function load(){
  if(busy)return;
  $status.text('Loading service settings...');
  return $.getJSON(@json(route('setting.service-integrations.index'))).done(r=>{
   $root.empty();dirty=false;$status.empty();
   Object.entries(r.services).forEach(([key,state])=>{
    const $card=$('<div class="card mb-3">'),$header=$('<div class="card-header">'),$form=$('<form class="card-body" data-ajax="off">');
    $header.append($('<strong>').text(titles[key]),$('<span class="float-right text-muted">').text(state.source==='database'?'Database · revision '+state.revision:'Environment fallback'));
    const $row=$('<div class="row">');
    Object.entries(fields[key]).forEach(([name,meta])=>{
     const $group=$('<div class="col-md-6 form-group">'),id='si-'+key+'-'+name;
     let $input;
     if(key==='smtp'&&name==='host'){
      $input=$('<select class="form-control">').append($('<option value="">').text('Select SMTP provider'));
      hosts.forEach(h=>$input.append($('<option>').val(h).text(h)));
     }else if(key==='smtp'&&name==='port'){
      $input=$('<select class="form-control">').append($('<option value="587">').text('587 · STARTTLS'),$('<option value="465">').text('465 · TLS'));
     }else $input=$('<input class="form-control">').attr('type',meta.secret?'password':'text');
     $input.attr({id,name,autocomplete:meta.secret?'new-password':'off'}).prop('disabled',!writable);
     if(meta.secret)$input.attr('placeholder',state.present[name]?'Configured — leave blank to retain':'Enter credential').prop('required',!state.present[name]);
     else $input.val(state.values[name]??'').prop('required',true);
     $group.append($('<label>').attr('for',id).text(name.replace(/_/g,' ').replace(/^./,c=>c.toUpperCase())),$input);$row.append($group);
    });
    $form.append($row);
    if(state.last_tested_at)$form.append($('<p class="small text-muted">').text('Last successful connection test: '+state.last_tested_at));
    if(writable){
     const $save=$('<button class="btn btn-primary btn-sm mr-2" type="submit">').text('Save configuration');
     const $test=$('<button class="btn btn-outline-primary btn-sm" type="button">').text('Test connection').prop('disabled',!state.revision);
     $form.append($save,$test);
     $form.on('input change',':input',()=>{dirty=true;$test.prop('disabled',true);});
     $form.on('submit',function(e){
      e.preventDefault();if(busy||!$.blueUiFeedback||!$.blueUiFeedback.validate($form))return;
      const values={};$form.serializeArray().forEach(a=>values[a.name]=a.value);
      busy=true;$save.prop('disabled',true);
      $.blueUiFeedback.confirm({title:'Save '+titles[key]+' configuration?',confirmText:'Save'}).then(ok=>{
       if(!ok)return;
       return $.ajax({url:@json(route('setting.service-integrations.save',['key'=>'SERVICE'])).replace('SERVICE',key),method:'POST',
        data:{_token:@json(csrf_token()),revision:state.revision,values},headers:{Accept:'application/json'}}).then(()=>{
         dirty=false;$form.find('input[type=password]').val('');$.blueUiFeedback.notify('success','Configuration saved. Reload open sessions and restart queue workers as needed.');
        },x=>$.blueUiFeedback.failure($form,x,'Configuration could not be saved.'));
      }).finally(()=>{busy=false;$save.prop('disabled',false);if(!dirty)load();});
     });
     $test.on('click',()=>{
      if(busy||!$.blueUiFeedback)return;
      busy=true;$test.prop('disabled',true);
      $.blueUiFeedback.confirm({title:'Test saved '+titles[key]+' configuration?',confirmText:'Test'}).then(ok=>{
       if(!ok)return;
       return $.ajax({url:@json(route('setting.service-integrations.test',['key'=>'SERVICE'])).replace('SERVICE',key),method:'POST',
        data:{_token:@json(csrf_token()),revision:state.revision},headers:{Accept:'application/json'}})
        .then(r=>$.blueUiFeedback.notify('success',r.message),x=>$.blueUiFeedback.failure($form,x,'Connection test failed.'));
      }).finally(()=>{busy=false;$test.prop('disabled',false);if(!dirty)load();});
     });
    }
    $card.append($header,$form);$root.append($card);
   });
  }).fail(()=>{$root.empty();$status.text('Service settings unavailable. Verify migration and access.');});
 }
 $('a[href="#service-integrations"]').on('shown.bs.tab',()=>{if(!dirty)load();});
});
</script>
