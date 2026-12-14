$(function(){
 const url=$('#pipeline-board').attr('data-url'), $board=$('#pipeline-board'),$modal=$('#pipeline-editor'),$form=$modal.find('form');
 let rows=[],stages={},page=1,last=1,selected=null,key=null,busy=false,seq=0,timer;
 const headers={Accept:'application/json','X-CSRF-TOKEN':$board.attr('data-csrf')};
 function load(silent=false){
   const n=++seq;$board.attr('aria-busy','true');if(silent!==true)$('#pipeline-status').text('Loading opportunities…');
   return $.ajax({url:$board.attr('data-list-url'),data:{q:$('#pipeline-search').val(),page},headers,dataType:'json',cache:false}).done(r=>{
     if(n!==seq)return;
     if(silent===true&&!syncReady())return;
     try { render(r); }
     catch(error) {
       console.error('CRM pipeline render failed:',error);
       $('#pipeline-status').text('Unable to render updated opportunities. Previous cards retained. '+error.message);
     }
   }).fail(x=>{if(n===seq){$('#pipeline-status').text('Pipeline could not load (HTTP '+x.status+'). '+(x.responseJSON?.message||'Check session and server logs, then Refresh.'));if(silent!==true&&$.blueUiFeedback)$.blueUiFeedback.failure($board,x,'Pipeline could not be loaded.');}}).always(()=>{if(n===seq)$board.attr('aria-busy','false');});
 }
 function render(r){
   if(!r||!Array.isArray(r.rows)||!r.stages||typeof r.stages!=='object')throw new Error('Unexpected pipeline response.');
   const escape=v=>String(v??'—').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
   const lanes=new Map([['',{label:'Unclassified'}],...Object.entries(r.stages)]);
   r.rows.forEach(row=>{if(row.stage&&!lanes.has(row.stage))lanes.set(row.stage,{label:row.stage+' (existing)',active:false});});
   let html='';
   lanes.forEach((stage,code)=>{
     const items=r.rows.filter(row=>(row.stage||'')===code);
     if(stage.active===false&&!items.length)return;
     html+='<section class="crm-pipeline-lane" data-stage="'+escape(code)+'" data-drop="'+(code&&stage.active!==false&&r.can_update?'1':'0')+'"><h6>'+escape(stage.label)+' ('+items.length+')</h6>';
     items.forEach(row=>{
       const editable=r.can_update&&row.can_update&&!row.pending&&!['closed_won','closed_lost'].includes(row.stage);
       html+='<article class="crm-pipeline-item" data-id="'+escape(row.id)+'" draggable="'+(editable?'true':'false')+'"><strong>'+escape(row.name)+'</strong><div class="text-muted small">#'+escape(row.id)+' · Value '+escape(row.value)+'</div><div>Probability '+escape(row.probability)+'% · '+escape(row.closing_date)+'</div>';
       if(editable)html+='<button type="button" class="btn btn-outline-primary btn-sm mt-2 pipeline-edit" title="Edit opportunity" aria-label="Edit opportunity"><i class="fas fa-edit"></i></button>';
       if(row.pending)html+='<div class="text-muted">Approval pending</div>';
       if(row.may_decide)html+='<button type="button" class="btn btn-outline-primary btn-sm mr-1 mt-2 pipeline-decision" data-decision="approve">approve</button><button type="button" class="btn btn-outline-primary btn-sm mt-2 pipeline-decision" data-decision="reject">reject</button>';
       html+='</article>';
     });
     html+='</section>';
   });
   // Build the entire replacement before touching the visible board.
   if(!html)throw new Error('No pipeline lanes generated.');
   const top=$board.scrollTop(), positions=new Map();
   $board.find('.crm-pipeline-lane').each(function(){positions.set($(this).attr('data-stage'),this.scrollTop);});
   $board.html(html).scrollTop(top);
   $board.find('.crm-pipeline-lane').each(function(){this.scrollTop=positions.get($(this).attr('data-stage'))||0;});
   rows=r.rows;stages=r.stages;page=r.page;last=r.last_page;
   $('#pipeline-status').text(r.total?'':'No authorized active leads match this search.');
   $('#pipeline-count').text(r.total+' leads · Page '+page+' / '+last);
   $('#pipeline-prev').prop('disabled',page<=1);$('#pipeline-next').prop('disabled',page>=last);
 }
 function cardRow(element){const id=$(element).closest('[data-id]').attr('data-id');return rows.find(row=>String(row.id)===id);}
 $board.on('click','.pipeline-edit',function(){const row=cardRow(this);if(row)open(row,row.stage);});
 $board.on('click','.pipeline-decision',function(){const row=cardRow(this);if(row)decide(row,$(this).attr('data-decision'));});
 $board.on('dragstart','.crm-pipeline-item[draggable=true]',function(e){e.originalEvent.dataTransfer.setData('text/plain',$(this).attr('data-id'));});
 $board.on('dragover','.crm-pipeline-lane[data-drop="1"]',function(e){e.preventDefault();$(this).addClass('drag-over');});
 $board.on('dragleave','.crm-pipeline-lane',function(){$(this).removeClass('drag-over');});
 $board.on('drop','.crm-pipeline-lane[data-drop="1"]',function(e){e.preventDefault();$(this).removeClass('drag-over');const id=e.originalEvent.dataTransfer.getData('text/plain');const row=rows.find(x=>String(x.id)===id);if(row&&!row.pending&&!['closed_won','closed_lost'].includes(row.stage))open(row,$(this).attr('data-stage'));});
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
 $('#pipeline-refresh').on('click',load);$('#pipeline-prev').on('click',()=>{if(page>1){page--;load();}});$('#pipeline-next').on('click',()=>{if(page<last){page++;load();}});
 function syncReady(){return !busy&&!$modal.hasClass('show')&&!$('.swal2-container:visible').length&&!$('#pipeline-search').is(':focus')&&!$board.find('.drag-over').length;}
 if($.blueModuleSync)$.blueModuleSync.register('crm-sales-pipeline',()=>load(true),syncReady);
 try { render(JSON.parse($board.attr('data-initial'))); } catch(error) { console.error('Initial pipeline render failed:',error); $('#pipeline-status').text('Pipeline controls could not initialize. Use Refresh. '+error.message); }
});