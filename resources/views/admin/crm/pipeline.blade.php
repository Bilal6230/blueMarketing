@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<style>
.crm-pipeline-board{display:flex;gap:12px;overflow:auto;min-height:0;flex:1;padding:12px}
.crm-pipeline-lane{flex:0 0 260px;background:#f3f7fd;border:1px solid #c4d2e3;border-top:3px solid #2563eb;border-radius:7px;padding:10px;overflow:auto}
.crm-pipeline-lane h6{font-size:14px;color:#173a75}
.crm-pipeline-item{background:white;border:1px solid #c4d2e3;border-radius:6px;padding:10px;margin-bottom:8px;font-size:14px}
.crm-pipeline-item[draggable=true]{cursor:grab}
.crm-pipeline-lane.drag-over{outline:2px solid #2563eb;outline-offset:-2px}
#pipeline-editor select.tomselected,#pipeline-editor select.ts-hidden-accessible{position:absolute!important;width:1px!important;height:1px!important;clip:rect(0,0,0,0)!important;overflow:hidden!important;padding:0!important;border:0!important}
#pipeline-editor .ts-wrapper{width:100%!important;background:transparent!important;border:0!important;padding:0!important;height:auto!important;box-shadow:none!important}
#pipeline-editor .ts-control{border:1px solid #ced4da;border-radius:.25rem;min-height:38px;background:white}
#pipeline-editor .ts-wrapper.is-invalid .ts-control,#pipeline-editor select.is-invalid+.ts-wrapper .ts-control{border-color:#dc3545!important}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts">
<div class="content-header px-3"><div class="d-flex align-items-center"><h1>Sales Pipeline</h1><a class="btn btn-outline-primary btn-sm ml-auto" href="{{ route('crm.lead.index') }}">Back to Leads</a></div></div>
<section class="content"><div class="container-fluid"><div class="card bm-account-card">
<div class="card-header d-flex align-items-center"><input id="pipeline-search" class="form-control form-control-sm" style="max-width:240px" placeholder="Search lead name"><button id="pipeline-refresh" class="btn btn-outline-primary btn-sm ml-2">Refresh</button></div>
<div id="pipeline-board" class="crm-pipeline-board" aria-live="polite"></div>
<div class="card-footer d-flex align-items-center"><small id="pipeline-count"></small><div class="ml-auto"><button id="pipeline-prev" class="btn btn-default btn-sm">Previous</button> <button id="pipeline-next" class="btn btn-default btn-sm">Next</button></div></div>
</div></div></section></div>
<div class="modal fade" id="pipeline-editor" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
<form novalidate><div class="modal-header"><h5 class="modal-title">Update Opportunity</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div>
<div class="modal-body">
<div class="form-group"><label>Stage</label><select name="stage" class="form-control"></select></div>
<div class="row"><div class="col-6 form-group"><label>Expected Value</label><input name="value" class="form-control" inputmode="decimal"></div><div class="col-6 form-group"><label>Probability (%)</label><input name="probability" type="number" min="0" max="100" class="form-control"></div></div>
<div class="form-group"><label>Expected Closing Date</label><input type="date" name="closing_date" class="form-control"></div>
<div class="form-group"><label>Reason (required for closure)</label><textarea name="reason" maxlength="1000" class="form-control"></textarea></div>
</div><div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">Close</button><button class="btn btn-primary" type="submit">Save</button></div></form>
</div></div></div>
@endsection
@section('js')
<script>
$(function(){
 const url=@json(route('crm.pipeline')), $board=$('#pipeline-board'),$modal=$('#pipeline-editor'),$form=$modal.find('form');
 let rows=[],stages={},page=1,last=1,selected=null,key=null,busy=false,seq=0,timer;
 const headers={Accept:'application/json','X-CSRF-TOKEN':@json(csrf_token())};
 function load(){
   const n=++seq;$board.attr('aria-busy','true');
   $.ajax({url,data:{q:$('#pipeline-search').val(),page},headers}).done(r=>{
     if(n!==seq)return;rows=r.rows;stages=r.stages;page=r.page;last=r.last_page;$board.empty();
     const lanes={'':{label:'Unclassified'},...stages};
     rows.forEach(row=>{if(row.stage&&!lanes[row.stage])lanes[row.stage]={label:row.stage+' (existing)'};});
     $.each(lanes,(code,stage)=>{
       const items=rows.filter(row=>(row.stage||'')===code);
       if(stage.active===false&&!items.length)return;
       const $lane=$('<section>',{class:'crm-pipeline-lane'}).data('stage',code).append($('<h6>').text(stage.label+' ('+items.length+')'));
       if(code&&stage.active!==false&&r.can_update)$lane.on('dragover',e=>{e.preventDefault();$lane.addClass('drag-over');}).on('dragleave',()=> $lane.removeClass('drag-over')).on('drop',e=>{e.preventDefault();$lane.removeClass('drag-over');const id=e.originalEvent.dataTransfer.getData('text/plain');const row=rows.find(x=>String(x.id)===id);if(row&&!row.pending&&!['closed_won','closed_lost'].includes(row.stage))open(row,code);});
       items.forEach(row=>{
         const editable=r.can_update&&!row.pending&&!['closed_won','closed_lost'].includes(row.stage);
         const $item=$('<article>',{class:'crm-pipeline-item',draggable:editable?'true':'false'}).append($('<strong>').text(row.name),$('<div>',{class:'text-muted small'}).text('#'+row.id+' · Value '+(row.value??'—')),$('<div>').text('Probability '+(row.probability??'—')+'% · '+(row.closing_date??'—')));
         if(editable)$item.on('dragstart',e=>e.originalEvent.dataTransfer.setData('text/plain',String(row.id))).append($('<button>',{type:'button',class:'btn btn-outline-primary btn-sm mt-2',title:'Edit opportunity','aria-label':'Edit opportunity'}).append($('<i>',{class:'fas fa-edit'})).on('click',()=>open(row,row.stage)));
         if(row.pending)$item.append($('<div>',{class:'text-muted'}).text('Approval pending'));
         if(row.may_decide)['approve','reject'].forEach(d=>$item.append($('<button>',{type:'button',class:'btn btn-outline-primary btn-sm mr-1 mt-2',text:d}).on('click',()=>decide(row,d))));
         $lane.append($item);
       });$board.append($lane);
     });
     $('#pipeline-count').text(r.total+' leads · Page '+page+' / '+last);$('#pipeline-prev').prop('disabled',page<=1);$('#pipeline-next').prop('disabled',page>=last);
   }).fail(x=>{if(n===seq)$.blueUiFeedback.failure($board,x,'Pipeline could not be loaded.');}).always(()=>{if(n===seq)$board.attr('aria-busy','false');});
 }
 function open(row,stage){
   selected=row;key=window.crypto.randomUUID();$form[0].reset();const $select=$form.find('[name=stage]');
   if($select[0].tomselect)$select[0].tomselect.destroy();
   $select.empty().append($('<option>',{value:'',text:'Select stage'}));$.each(stages,(code,s)=>{if(s.active)$select.append($('<option>',{value:code,text:s.label}));});
   $select.val(stage||'');$form.find('[name=value]').val(row.value??'');$form.find('[name=probability]').val(row.probability??'');$form.find('[name=closing_date]').val(row.closing_date??'');
   if(stage==='closed_won')$form.find('[name=probability]').val(100);if(stage==='closed_lost')$form.find('[name=probability]').val(0);
   $modal.modal('show');
 }
 $modal.on('shown.bs.modal',()=>{if($.financeVoucherFeedback&&window.TomSelect)$.financeVoucherFeedback.enhanceSelects($form.find('select'));});
 $form.on('submit',function(e){
   e.preventDefault();if(busy||!selected)return;
   const data=Object.fromEntries($form.serializeArray().map(x=>[x.name,x.value]));data.version=selected.version;data.request_key=key;
   const errors={};if(!data.stage)errors.stage=['Select stage.'];if(!/^\d{1,16}(?:\.\d{1,4})?$/.test(data.value))errors.value=['Enter valid expected value.'];if(data.probability===''||!/^\d+$/.test(data.probability)||Number(data.probability)>100)errors.probability=['Enter 0 to 100.'];if(!data.closing_date)errors.closing_date=['Select closing date.'];if(['closed_won','closed_lost'].includes(data.stage)&&!$.trim(data.reason))errors.reason=['Closure reason required.'];
   if(Object.keys(errors).length){$.blueValidationFeedback.showErrors($form,errors);$.blueUiFeedback.notify('error','Correct highlighted fields.','Validation failed');return;}
   busy=true;$form.find(':submit').prop('disabled',true);
   $.blueUiFeedback.confirm({title:'Save opportunity?',confirmText:'Save'}).then(ok=>{if(!ok)return;return $.ajax({url:url+'/'+selected.id,method:'POST',data,headers}).done(r=>{$modal.modal('hide');load();$.blueUiFeedback.notify('success',r.status==='pending'?'Approval requested.':'Opportunity saved.');}).fail(x=>$.blueUiFeedback.failure($form,x,'Opportunity could not be saved.'));}).finally(()=>{busy=false;$form.find(':submit').prop('disabled',false);});
 });
 function decide(row,decision){if(busy)return;busy=true;$.blueUiFeedback.confirm({title:decision+' opportunity?',confirmText:decision}).then(ok=>{if(ok)return $.ajax({url:url+'/'+row.id+'/decision/'+row.pending,method:'POST',data:{decision},headers}).done(()=>{load();$.blueUiFeedback.notify('success','Decision saved.');}).fail(x=>$.blueUiFeedback.failure($board,x,'Decision failed.'));}).finally(()=>busy=false);}
 $('#pipeline-search').on('input',()=>{clearTimeout(timer);timer=setTimeout(()=>{page=1;load();},250);});
 $('#pipeline-refresh').on('click',load);$('#pipeline-prev').on('click',()=>{if(page>1){page--;load();}});$('#pipeline-next').on('click',()=>{if(page<last){page++;load();}});load();
});
</script>
@endsection
