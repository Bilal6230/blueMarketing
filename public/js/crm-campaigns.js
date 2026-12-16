(function($){
'use strict';
$(function(){
 const $root=$('#crm-campaign-page');if(!$root.length)return;
 const url=$root.attr('data-url'),canManage=$root.attr('data-manage')==='1',$modal=$('#crm-campaign-editor'),$form=$modal.find('form');
 const directories={},records={campaign:[],segment:[]};let busy=false,loading=false;
 $('body').addClass('bm-account-directory-page');
 function text(v){return v===null||v===undefined||v===''?'—':String(v);}
 function pretty(v){return text(v).replace(/_/g,' ').replace(/^./,c=>c.toUpperCase());}
 function cells(kind,row){
  if(kind==='segment')return [row.code,row.name,Object.entries(row.criteria||{}).filter(([,v])=>v.length).map(([k,v])=>pretty(k.replace(/^crm_/,''))+': '+v.join(', ')).join(' | ')||'All authorized leads',(row.tags||[]).join(', '),row.members];
  return [row.code,row.name,row.platform,pretty(row.source),row.manager,row.start_date,row.end_date,pretty(row.status),...(canManage?[row.budget,row.spend]:[]),row.target,row.leads,row.won];
 }
 $root.find('[data-campaign-directory]').each(function(){
  const $card=$(this),kind=$card.attr('data-campaign-directory');
  directories[kind]=$.blueMultiDirectory.mount($card,kind==='campaign'?'CRM Campaigns':'CRM Segmentation',{markState:true,onRender:function(){if($.blueActionMenu)$.blueActionMenu.enhance($card.find('.blue-actions-cell'));}});
 });
 function render(kind,rows){
  records[kind]=rows;const $source=$('<table>').append('<tbody></tbody>');
  rows.forEach(row=>{
   const $tr=$('<tr>');cells(kind,row).forEach(v=>$tr.append($('<td>').text(text(v))));
   const $action=$('<td class="blue-actions-cell">');
   if(canManage)$action.append($('<button type="button" class="btn btn-outline-primary btn-sm" data-blue-action-label="Edit" data-blue-action-type="edit">').attr({'data-edit-kind':kind,'data-edit-code':row.code}).text('Edit'));
   else $action.text('—');
   $tr.append($action);$source.find('tbody').append($tr);
  });
  const $card=$root.find('[data-campaign-directory="'+kind+'"]'),$wrap=$card.find('.bm-account-table-wrap'),top=$wrap.scrollTop(),left=$wrap.scrollLeft();
  directories[kind].replace($source);$wrap.scrollTop(top).scrollLeft(left);
  $card.find('[data-directory-message]').text(kind==='campaign'?'Counts reflect authorized linked leads; spend is manually recorded, not posted accounting.':'Dynamic membership counts reflect authorized lead records.');
 }
 function load(silent){
  if(loading)return $.Deferred().reject().promise();loading=true;
  const stops=[];
  if(!silent)$root.find('[data-campaign-directory]').each(function(){stops.push($.blueTableSkeleton.begin($(this).find('tbody'),{rows:10,columns:$(this).find('th').length,directory:true}));});
  return $.ajax({url,dataType:'json',headers:{Accept:'application/json'},cache:false}).done(function(r){
   stops.forEach(stop=>stop());render('campaign',r.campaigns);render('segment',r.segments);
  }).fail(function(){stops.forEach(stop=>stop());render('campaign',[]);render('segment',[]);$root.find('[data-directory-message]').text('Records unavailable or access denied.');}).always(()=>{loading=false;});
 }
 // Reset native values before enhancing; never leave a hidden kind's widget active.
 function destroySelects(){
  $form.find('select').each(function(){if(this.tomselect)this.tomselect.destroy();});
 }
 $modal.on('shown.bs.modal.crmCampaignSelects',function(){
  if($.financeVoucherFeedback&&window.TomSelect){
   $.financeVoucherFeedback.enhanceSelects($form.find('select:visible'));
   $form.find('select').each(function(){if(this.tomselect&&this.disabled)this.tomselect.disable();});
  }
 }).on('hide.bs.modal.crmCampaignSelects',function(){
  $form.find('select').each(function(){if(this.tomselect)this.tomselect.close();});
 });
 function open(kind,row){
  if(!canManage||busy||loading)return;
  if(kind==='segment'&&row&&Object.values(row.criteria||{}).some(v=>Array.isArray(v)&&v.length>1)){ $.blueUiFeedback.notify('warning','This existing segment contains multiple criteria values. Create a replacement segment using single selections; the existing segment has not been changed.');return; }
  destroySelects();$form[0].reset();$.blueValidationFeedback.clear($form);
  $form.find('[name=kind]').val(kind);$form.find('[name=version]').val(row?.version||0);
  $form.find('[data-kind]').each(function(){const on=$(this).attr('data-kind')===kind;$(this).toggle(on).find(':input').prop('disabled',!on);});
  $form.find('[name=campaign_code],[name=segment_code]').prop('required',false);
  const $code=$form.find('[name='+kind+'_code]').prop('required',true);
  $code.prop('disabled',!!row);
  if(row){
   if(kind==='campaign'&&!$code.find('option').filter(function(){return this.value===row.code;}).length){$.blueUiFeedback.notify('error','Campaign code is no longer in the catalog.');return;}
   $code.val(row.code);
   ['name','platform','source','manager_id','status','start_date','end_date','budget','spend','target','audience'].forEach(k=>{if(row[k]!=null&&row[k]!=='unconfigured')$form.find('[name='+k+']').val(row[k]);});
   if(kind==='segment'){
    $form.find('[data-criterion]').each(function(){$(this).val(((row.criteria||{})[$(this).attr('data-criterion')]||[])[0]||'');});
    $form.find('[data-city]').val((row.criteria?.city||[])[0]||'');$form.find('[name=tags]').val((row.tags||[]).join(', '));
   }
  }
  $('#crm-campaign-title').text((row?'Edit ':'New ')+(kind==='campaign'?'Campaign':'Segment'));$modal.modal('show');
 }
 $root.on('click','[data-new-kind]',function(){open($(this).attr('data-new-kind'),null);}).on('click','[data-edit-kind]',function(){
  const kind=$(this).attr('data-edit-kind'),code=$(this).attr('data-edit-code'),row=records[kind].find(x=>x.code===code);if(row)open(kind,row);
 });
 $form.on('submit',function(e){
  e.preventDefault();e.stopImmediatePropagation();if(busy)return;
  if(!$.blueUiFeedback||!$.blueUiFeedback.available()||!$.blueUiFeedback.validate($form))return;
  const kind=$form.find('[name=kind]').val(),data=$form.serializeArray().filter(x=>!['campaign_code','segment_code'].includes(x.name));
  data.push({name:'code',value:$form.find('[name='+kind+'_code]').val()});
  if(kind==='segment'){
   const criteria={};$form.find('[data-criterion]').each(function(){const v=$(this).val();if(v)criteria[$(this).attr('data-criterion')]=[v];});
   const city=$form.find('[data-city]').val().trim();if(city)criteria.city=[city];
   data.push({name:'criteria',value:JSON.stringify(criteria)});
  }
  busy=true;const $button=$form.find(':submit').prop('disabled',true),release=()=>{busy=false;$button.prop('disabled',false);};
  $.blueUiFeedback.confirm({title:'Save configuration?',confirmText:'Yes, Save'}).then(ok=>{
   if(!ok){release();return;}$.blueUiFeedback.processing();
   $.ajax({url,method:'POST',data:$.param(data),dataType:'json',headers:{Accept:'application/json'}}).done(r=>{
    if(r.success!==true){$.blueUiFeedback.notify('error','Save not confirmed.');release();return;}
    $modal.modal('hide');load(false).then(()=>$.blueUiFeedback.notify('success',r.message),()=>$.blueUiFeedback.notify('warning','Saved, but listing refresh failed.')).always(release);
   }).fail(x=>{$.blueUiFeedback.failure($form,x,'Configuration could not be saved.');release();});
  },release);
 });
 if($.blueModuleSync)$.blueModuleSync.register('crm-campaigns',()=>load(true),()=>!loading&&!busy&&!$modal.hasClass('show')&&!$('.swal2-container:visible').length);
 load(false);
});
})(jQuery);
