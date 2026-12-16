(function($){
'use strict';
$(function(){
 const $root=$('#crm-management');if(!$root.length)return;
 $('body').addClass('bm-account-directory-page');
 const dirs={},url=$root.attr('data-url'),$answer=$('#qa-answer'),$question=$('#qa-question');
 let asking=false,writing=false,loading=false;
 const $queryModal=$('#qa-question-editor'),$details=$('#qa-answer-details'),$detailsButton=$('#qa-details-button');
 const $editors=$queryModal.add($('#qa-note-editor')).add($('#qa-target-editor'));
 function enhanced($modal){
  if(!$.fn.select2){$modal.find('.qa-error').text('Searchable dropdown unavailable. Reload before continuing.');return false;}
  $modal.find('.qa-search-select').each(function(){
   const $select=$(this);if($select.hasClass('select2-hidden-accessible'))return;
   $select.select2({theme:'bootstrap4',dropdownParent:$modal,width:'100%',placeholder:$select.attr('data-placeholder')||undefined,closeOnSelect:!$select.prop('multiple'),minimumResultsForSearch:0});
  });return true;
 }
 $editors.on('shown.bs.modal',function(){enhanced($(this));});
 $editors.on('hide.bs.modal',function(e){if((asking&&$(this).is($queryModal))||(writing&&!$(this).is($queryModal)))e.preventDefault();});
 function scopeLabel(r){
  const label=name=>{const $s=$question.find('[name='+name+']');return $s.find('option:selected').text().trim();};
  return [r.scope.from+' — '+r.scope.to,label('employee'),label('department'),label('business')].join(' | ');
 }
 function clearAnswer(message){render('evidence',[]);$answer.text(message).removeAttr('title');$details.empty();$detailsButton.prop('hidden',true);}

 $root.find('[data-qa-directory]').each(function(){
  const $card=$(this),kind=$card.attr('data-qa-directory');
  dirs[kind]=$.blueMultiDirectory.mount($card,kind==='notes'?'Internal Accountability Notes':'Management Evidence',{markState:true,exports:kind!=='notes'});
 });
 function render(kind,rows){
  if(!dirs[kind])return;
  const $table=$('<table><tbody></tbody></table>');
  rows.forEach(r=>{
   const $tr=$('<tr>'),values=kind==='notes'?[r.reference,r.author,r.date,r.note]:[r.reference,r.value];
   values.forEach(v=>$tr.append($('<td>').text(v??'—')));
   const $link=$('<a class="btn btn-outline-primary btn-sm" aria-label="Open lead evidence" title="Open lead evidence">').attr('href',r.url).append($('<i class="fas fa-external-link-alt">'));
   $tr.append($('<td>').append($link));$table.find('tbody').append($tr);
  });
  dirs[kind].replace($table);
 }
 function notes(silent){
  if(loading)return $.Deferred().reject().promise();
  loading=true;const $body=$root.find('[data-qa-directory=notes] tbody');
  const stop=silent?()=>{}:$.blueTableSkeleton.begin($body,{rows:10,columns:5,directory:true});
  return $.ajax({url,dataType:'json',headers:{Accept:'application/json'},cache:false}).done(r=>{stop();render('notes',r.notes);}).fail(()=>{stop();render('notes',[]);}).always(()=>{loading=false;});
 }
 function ready($form){
  if(!enhanced($form.closest('.modal')))return false;
  if(!$.blueUiFeedback||!$.blueUiFeedback.available()){$form.find('.qa-error').text('Action feedback unavailable. Reload before continuing.');return false;}
  $form.find('.qa-error').empty();return $.blueUiFeedback.validate($form);
 }
 $question.on('submit',function(e){
  e.preventDefault();e.stopImmediatePropagation();if(asking||writing||!ready($question))return;
  const payload=$question.serialize();
  asking=true;const $b=$question.find(':submit').prop('disabled',true),$fields=$question.find('input:not([type=hidden]),select').prop('disabled',true);
  const stop=$.blueTableSkeleton.begin($root.find('[data-qa-directory=evidence] tbody'),{rows:10,columns:3,directory:true});
  $answer.text('Calculating authorized evidence…');
  $.ajax({url:$question.attr('action'),method:'POST',data:payload,dataType:'json',headers:{Accept:'application/json'}}).done(r=>{
   stop();render('evidence',r.rows);
   const scope=scopeLabel(r),result=r.label+': '+(r.value??'Unavailable')+(r.value!=null&&['conversion','target'].includes(r.metric)?'%':'');
   $answer.text(result+' | '+scope).attr('title',result+' | '+scope);
   $details.text(result+'\n'+scope+'\n\n'+r.definition+'\n'+(r.target!==null?'Recorded: '+r.actual+' / target: '+r.target+' | ':'')+(r.denominator!==null?'Won: '+r.actual+' / cohort: '+r.denominator+' | ':'')+r.message);
   $detailsButton.prop('hidden',false);asking=false;$queryModal.modal('hide');
  }).fail(x=>{stop();clearAnswer('Answer unavailable.');$.blueUiFeedback.failure($question,x,'Question could not be answered.');}).always(()=>{asking=false;$fields.prop('disabled',false);$b.prop('disabled',false);});
 });
 const $note=$('#qa-note-editor'),$target=$('#qa-target-editor');
 $note.on('show.bs.modal',function(){
  const $f=$note.find('form');if(!$f.find('[name=request_key]').val()){
   if(window.crypto&&window.crypto.randomUUID)$f.find('[name=request_key]').val(window.crypto.randomUUID());
   else if(window.crypto&&window.crypto.getRandomValues){
    const b=window.crypto.getRandomValues(new Uint8Array(16));b[6]=(b[6]&15)|64;b[8]=(b[8]&63)|128;const h=Array.from(b,n=>n.toString(16).padStart(2,'0')).join('');$f.find('[name=request_key]').val(h.slice(0,8)+'-'+h.slice(8,12)+'-'+h.slice(12,16)+'-'+h.slice(16,20)+'-'+h.slice(20));
   }
  }
 });
 $note.add($target).find('form').on('submit',function(e){
  e.preventDefault();e.stopImmediatePropagation();const $f=$(this),$modal=$f.closest('.modal');
  if(writing||asking||!ready($f))return;
  if($modal.is($note)&&!$f.find('[name=request_key]').val()){$f.find('.qa-error').text('Secure request ID unavailable.');return;}
  writing=true;const $b=$f.find(':submit').prop('disabled',true),release=()=>{writing=false;$b.prop('disabled',false);};
  $.blueUiFeedback.confirm({title:$modal.is($note)?'Save internal note?':'Save activity target?',confirmText:'Save'}).then(ok=>{
   if(!ok){release();return;}
   $.blueUiFeedback.processing();
   $.ajax({url:$f.attr('action'),method:'POST',data:$f.serialize(),dataType:'json',headers:{Accept:'application/json'}}).done(r=>{
    if(!r.success){$.blueUiFeedback.notify('error','Save not confirmed.');return;}
    writing=false;$modal.modal('hide');
    if($modal.is($note)){$f.find('[name=request_key],[name=lead],[name=note]').val('');$f.find('[name="mentions[]"]').val([]).trigger('change');notes(false);}
    else{clearAnswer('Target saved. Ask again to recalculate achievement.');}
    $.blueUiFeedback.notify('success',r.message);
   }).fail(x=>$.blueUiFeedback.failure($f,x,'Save failed.')).always(release);
  },release);
 });
 if($.blueModuleSync)$.blueModuleSync.register('crm-management-notes',()=>notes(true),()=>!loading&&!asking&&!writing&&!$note.hasClass('show')&&!$target.hasClass('show')&&!$queryModal.hasClass('show'));
 notes(false);
});
})(jQuery);
