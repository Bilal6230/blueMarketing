@extends('admin.layouts.master')
@section('content')
<div class="content-wrapper"><section class="content-header"><div class="container-fluid d-flex align-items-center justify-content-between">
<h1>WhatsApp Reviews</h1><a class="btn btn-outline-primary btn-sm" href="{{ route('crm.lead.index') }}">Back to Leads</a>
</div></section><section class="content"><div class="container-fluid"><div class="card"><div class="card-header">Unmatched incoming inquiries</div>
<div class="card-body"><p class="text-muted">Verify customer identity before linking or creating a record. No message is sent by review.</p>
<div id="wa-review-state" role="status"></div><div id="wa-review-items"></div>
<button id="wa-review-prev" type="button" class="btn btn-outline-primary btn-sm">Previous</button>
<button id="wa-review-next" type="button" class="btn btn-outline-primary btn-sm">Next</button></div></div></div></section></div>
@endsection
@section('js')
<script>
$(function(){
 let page=1,last=1,busy=false;
 const $items=$('#wa-review-items'),$state=$('#wa-review-state');
 function load(){
  $items.empty();$state.text('Loading inquiries...');
  return $.getJSON(@json(route('crm.whatsapp.review')),{page}).done(r=>{
   page=r.current_page;last=r.last_page;$state.text(r.data.length?'':'No pending inquiries.');
   r.data.forEach(a=>{
    const $form=$('<form class="border rounded p-3 mb-3" data-ajax="off">');
    $form.append($('<strong>').text(a.from+' · '+a.type),$('<small class="d-block text-muted">').text(a.at+' UTC'),
      $('<p>').css({'white-space':'pre-wrap','overflow-wrap':'anywhere'}).text(a.body));
    const $mode=$('<select name="decision" class="form-control mb-2">').append($('<option value="link">').text('Link existing lead'),$('<option value="create">').text('Create new lead'));
    $form.append($mode);
    const $link=$('<div>'),$create=$('<div>').hide();
    function field(parent,name,label,type){
      parent.append($('<label class="d-block">').text(label).append($('<input class="form-control mb-2" required>').attr({name,type:type||'text'})));
    }
    field($link,'lead_id','Verified existing lead ID','number');
    [['first_name','First name'],['last_name','Last name'],['gender','Gender code (1 or 2)','number'],['type','Verified lead type ID','number'],['area_id','Verified area ID','number'],['office_address','Office address'],['owner_id','Eligible primary owner ID','number']].forEach(f=>field($create,...f));
    $create.find(':input').prop('disabled',true);
    $mode.on('change',()=>{const create=$mode.val()==='create';$link.toggle(!create).find(':input').prop('disabled',create);$create.toggle(create).find(':input').prop('disabled',!create);});
    $form.append($link,$create,$('<button type="submit" class="btn btn-primary btn-sm">').text('Resolve inquiry'));
    $form.on('submit',function(e){
     e.preventDefault();if(busy||!$.blueUiFeedback||!$.blueUiFeedback.validate($form))return;
     busy=true;const $button=$form.find(':submit').prop('disabled',true);
     $.blueUiFeedback.confirm({title:'Confirm verified customer identity?',confirmText:'Resolve'}).then(ok=>{
      if(!ok)return;
      return $.ajax({url:@json(route('crm.whatsapp.resolve',['receipt'=>0])).replace(/0$/,String(a.id)),method:'POST',
       data:$form.serialize()+'&_token='+encodeURIComponent(@json(csrf_token())),headers:{Accept:'application/json'}})
       .then(()=>{load();$.blueUiFeedback.notify('success','Inquiry resolved.');},x=>$.blueUiFeedback.failure($form,x,'Review could not be saved.'));
     }).finally(()=>{busy=false;$button.prop('disabled',false);});
    });
    $items.append($form);
   });
   $('#wa-review-prev').prop('disabled',page<=1);$('#wa-review-next').prop('disabled',page>=last);
  }).fail(()=>$state.text('Review unavailable or access denied.'));
 }
 $('#wa-review-prev').on('click',()=>{if(!busy&&page>1){page--;load();}});
 $('#wa-review-next').on('click',()=>{if(!busy&&page<last){page++;load();}});
 load();
});
</script>
@endsection
