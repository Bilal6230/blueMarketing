$(function(){
 const url=$('#pipeline-board').attr('data-url'), $board=$('#pipeline-board'),$modal=$('#pipeline-editor'),$form=$modal.find('form');
 let rows=[],stages={},page=1,last=1,selected=null,key=null,busy=false,seq=0,timer;
 const headers={Accept:'application/json','X-CSRF-TOKEN':$board.attr('data-csrf')};
 function load(){
   const n=++seq;$board.attr('aria-busy','true');$('#pipeline-status').text('Loading opportunities…');
   $.ajax({url:$board.attr('data-list-url'),data:{q:$('#pipeline-search').val(),page},headers,dataType:'json',cache:false}).done(r=>{
     if(n!==seq)return;if(!r||!Array.isArray(r.rows)||!r.stages){$('#pipeline-status').text('Unexpected pipeline response. Refresh or check your session.');return;}$('#pipeline-status').text(r.total?'':'No authorized active leads match this search.');rows=r.rows;stages=r.stages;page=r.page;last=r.last_page;$board.empty();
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
   }).fail(x=>{if(n===seq){$('#pipeline-status').text('Pipeline could not load (HTTP '+x.status+'). '+(x.responseJSON?.message||'Check session and server logs, then Refresh.'));if($.blueUiFeedback)$.blueUiFeedback.failure($board,x,'Pipeline could not be loaded.');}}).always(()=>{if(n===seq)$board.attr('aria-busy','false');});
 }
 function open(row,stage){
   selected=row;key=window.crypto.randomUUID ? window.crypto.randomUUID() : '10000000-1000-4000-8000-100000000000'.replace(/[018]/g,c=>(Number(c)^window.crypto.getRandomValues(new Uint8Array(1))[0]&15>>Number(c)/4).toString(16));$form[0].reset();const $select=$form.find('[name=stage]');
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