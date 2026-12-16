(function($){
'use strict';
$(function(){
 const $root=$('#crm-billing-page');if(!$root.length)return;
 const url=$root.attr('data-url'),$modal=$('#crm-billing-editor'),$form=$modal.find('form'),dirs={};
 let rows=[],busy=false,loading=false;
 $('body').addClass('bm-account-directory-page');
 function pretty(v){return String(v??'—').replace(/_/g,' ').replace(/^./,c=>c.toUpperCase());}
 function service(v){return $form.find('[name=service] option').filter(function(){return this.value===v;}).text()||v;}
 $root.find('[data-billing-directory]').each(function(){
  const $card=$(this),kind=$card.attr('data-billing-directory');
  dirs[kind]=$.blueMultiDirectory.mount($card,kind==='schedules'?'Recurring Billing Schedules':'Billing History',{markState:true,onRender:()=>{if($.blueActionMenu)$.blueActionMenu.enhance($card.find('.blue-actions-cell'));}});
 });
 function render(kind,records){
  const $card=$root.find('[data-billing-directory='+kind+']'),$wrap=$card.find('.bm-account-table-wrap'),top=$wrap.scrollTop(),left=$wrap.scrollLeft(),$source=$('<table><tbody></tbody></table>');
  records.forEach(r=>{
   const $tr=$('<tr>'),values=kind==='schedules'?[r.customer,service(r.service),pretty(r.frequency),r.fee,r.start_date,r.next_due,pretty(r.status)]:[r.customer,service(r.service),Number(r.period)+1,r.due_date,r.fee,r.invoice_reference,pretty(r.state),r.paid,r.outstanding,r.excess,pretty(r.payment_status),(r.receipts||[]).map(x=>x.reference+' — '+x.amount).join('; ')];
   values.forEach(v=>$tr.append($('<td>').text(v??'—')));
   if(kind==='schedules'){
    const $a=$('<td class="blue-actions-cell">');
    if(r.can_edit){
     $a.append($('<button type="button" class="btn btn-outline-primary btn-sm" data-blue-action-label="Edit" data-blue-action-type="edit">').attr('data-edit',r.reference).text('Edit'));
     if(r.can_generate&&r.status==='active')$a.append($('<button type="button" class="btn btn-outline-primary btn-sm" data-blue-action-label="Generate / refresh due period">').attr('data-prepare',r.reference).text('Generate / refresh'));
    }
    $tr.append($a);
   }
   $source.find('tbody').append($tr);
  });
  dirs[kind].replace($source);$wrap.scrollTop(top).scrollLeft(left);
  $card.find('[data-directory-message]').text('Due periods use Sales Voucher approval. Receipt reference must equal invoice reference or invoice reference / unique receipt suffix (without spaces). Only verified receivable credits count.');
 }
 function load(silent){
  if(loading)return $.Deferred().reject().promise();loading=true;const stops=[];
  if(!silent)$root.find('[data-billing-directory]').each(function(){stops.push($.blueTableSkeleton.begin($(this).find('tbody'),{rows:10,columns:$(this).find('th').length,directory:true}));});
  return $.ajax({url,dataType:'json',headers:{Accept:'application/json'},cache:false}).done(r=>{stops.forEach(f=>f());rows=r.schedules;render('schedules',rows);render('history',r.history);}).fail(()=>{stops.forEach(f=>f());rows=[];render('schedules',[]);render('history',[]);$root.find('[data-directory-message]').text('Records unavailable or access denied.');}).always(()=>{loading=false;});
 }
 function reference(){
  const a='0123456789ABCDEFGHJKMNPQRSTVWXYZ';let t=Date.now(),p='';
  for(let i=0;i<10;i++){p=a[t%32]+p;t=Math.floor(t/32);}
  return p+Array.from(crypto.getRandomValues(new Uint8Array(16)),b=>a[b&31]).join('');
 }
 function open(row){
  if(busy||loading||!$form.length)return;
  $form.find('select').each(function(){if(this.tomselect)this.tomselect.destroy();});
  $form[0].reset();$.blueValidationFeedback.clear($form);$('#billing-error').empty();
  $form.find('[name=reference]').val(row?.reference||reference());$form.find('[name=version]').val(row?.version||0);
  if(row)['lead_id','service','frequency','fee','start_date','status'].forEach(k=>$form.find('[name='+k+']').val(row[k]));
  $form.find('[name=lead_id],[name=service],[name=frequency],[name=start_date]').prop('disabled',!!row);
  $('#billing-title').text(row?'Edit Schedule':'New Schedule');$modal.modal('show');
 }
 $modal.on('shown.bs.modal',()=>{if($.financeVoucherFeedback&&window.TomSelect)$.financeVoucherFeedback.enhanceSelects($form.find('select:visible'));});
 $('#billing-new').on('click',()=>open(null));
 $root.on('click','[data-edit]',function(){const r=rows.find(x=>x.reference===$(this).attr('data-edit'));if(r)open(r);});
 function ready(){return $.blueUiFeedback&&$.blueValidationFeedback&&$.blueUiFeedback.available();}
 function save(target,data,$button,$context){
  if(busy||!ready())return;busy=true;$button.prop('disabled',true);
  const release=()=>{busy=false;$button.prop('disabled',false);};
  $.blueUiFeedback.confirm({title:'Confirm billing action?',confirmText:'Yes, continue'}).then(ok=>{
   if(!ok){release();return;}$.blueUiFeedback.processing();
   $.ajax({url:target,method:'POST',data,dataType:'json',headers:{Accept:'application/json'}}).done(r=>{
    if(r.success!==true){$.blueUiFeedback.notify('error','Save not confirmed.');release();return;}
    if($context.length)$modal.modal('hide');
    load(false).then(()=>$.blueUiFeedback.notify('success',r.message),()=>$.blueUiFeedback.notify('warning','Saved; list refresh failed.')).always(release);
   }).fail(x=>{$.blueUiFeedback.failure($context,x,'Billing action failed.');release();});
  },release);
 }
 $form.on('submit',function(e){e.preventDefault();e.stopImmediatePropagation();if(busy)return;
  if(!ready()){ $('#billing-error').text('Action feedback unavailable. Reload before saving.');return;}
  if(!$.blueUiFeedback.validate($form))return;
  const data=$form.serializeArray();
  $form.find('[name=lead_id],[name=service],[name=frequency],[name=start_date]').filter(':disabled').each(function(){data.push({name:this.name,value:$(this).val()});});
  save(url,$.param(data),$form.find(':submit'),$form);
 });
 $root.on('click','[data-prepare]',function(){
  const $b=$(this),r=rows.find(x=>x.reference===$b.attr('data-prepare'));
  if(!r)return;
  if(!ready()){$root.find('[data-directory-message]').text('Action feedback unavailable. Reload before preparing.');return;}
  save($root.attr('data-prepare'),{_token:$form.find('[name=_token]').val(),reference:r.reference,period:r.next_period},$b,$());
 });
 if($.blueModuleSync)$.blueModuleSync.register('crm-billing',()=>load(true),()=>!busy&&!loading&&!$modal.hasClass('show')&&!$('.swal2-container:visible').length);
 load(false);
});
})(jQuery);
