(function($){
'use strict';
$(function(){
 var $root=$('.bm-repeat-page');if(!$root.length)return;
 var $shell=$root.find('.bm-task-shell'),$modal=$('#bm-task-editor').appendTo('body'),$form=$modal.find('form'),busy=false;
 var directory=$.blueMultiDirectory.mount($shell,'Repeat Task Schedules');
 document.body.classList.add('bm-task-viewport');
 function fit(){var footer=$('.main-footer').outerHeight()||38;$root.css('--bm-task-height',Math.max(300,window.innerHeight-$root[0].getBoundingClientRect().top-footer-10)+'px');}
 fit();$(window).on('resize.blueRepeat',fit);
 function open(row){
  if(busy)return;
  $form[0].reset();$.blueValidationFeedback.clear($form);
  $form.attr('action',row?$(row).attr('data-edit-url'):$root.attr('data-store-url'));
  $form.find('[name=_method]').val(row?'PUT':'POST');
  if(row)$(row).find('[data-field]').each(function(){var el=$form[0].elements.namedItem(this.dataset.field);if(el)el.value=this.textContent;});
  $modal.find('[data-editor-title]').text(row?'Edit Repeat Schedule':'New Repeat Schedule');$modal.modal('show');
 }
 $root.on('click','[data-task-add]',()=>open(null)).on('click','[data-task-edit]',function(){open($(this).closest('tr')[0]);});
 function refresh(message,finish){
  var stop=$.blueTableSkeleton.begin($shell.find('tbody'),{directory:true});
  $.ajax({url:location.pathname,dataType:'html',headers:{Accept:'text/html'}}).done(function(html){
   var $fresh=$('<div>').append($.parseHTML(html)).find('.bm-repeat-page .bm-task-shell');
   if(!$fresh.length){$.blueUiFeedback.notify('warning','Saved. Refresh the page to see changes.');return;}
   directory.replace($fresh);$.blueUiFeedback.notify('success',message);
  }).fail(function(){$.blueUiFeedback.notify('warning','Saved, but refresh failed. Reload the page.');}).always(function(){stop();finish();});
 }
 function save($source,$button,editing){
  if(busy)return;
  if(editing){
   if(!$.blueUiFeedback.validate($source))return;
   var next=$source.find('[name=next_run_at]').val(),end=$source.find('[name=ends_at]').val(),errors={};
   if(new Date(next)<=new Date())errors.next_run_at=['Choose a future assignment time.'];
   if(end&&end<next)errors.ends_at=['End date cannot precede next assignment.'];
   if(Object.keys(errors).length){$.blueValidationFeedback.showErrors($source,errors);return;}
  }
  busy=true;$button.prop('disabled',true);
  function finish(){busy=false;$button.prop('disabled',false);}
  $.blueUiFeedback.confirm({title:editing?'Save schedule?':'Change schedule status?',confirmText:editing?'Save':'Apply'}).then(function(ok){
   if(!ok){finish();return;}
   $.ajax({url:$source.attr('action'),type:'POST',data:$source.serialize(),dataType:'json',headers:{Accept:'application/json'}}).done(function(result){
    if(result.success!==true){$.blueUiFeedback.notify('error',result.message||'Unable to save schedule.');finish();return;}
    if(editing)$modal.modal('hide');refresh(result.message||'Saved.',finish);
   }).fail(function(xhr){$.blueUiFeedback.failure($source,xhr,'Unable to save schedule.');finish();});
  },finish);
 }
 $form.on('submit',function(e){e.preventDefault();e.stopImmediatePropagation();save($form,$form.find('[type=submit]'),true);});
 $root.on('click','[data-task-toggle]',function(e){e.preventDefault();save($(this).closest('form'),$(this),false);});
});
})(jQuery);
