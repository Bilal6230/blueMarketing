(function($){
'use strict';
$(function(){
  var $form=$('#policy-form'),$modal=$('#policy-editor'),$feedback=$('#policy-feedback'),$review=$('#policy-review');
  if(!$form.length)return;
  var action='edit',deleteUrl='',source=null,conflict=false;
  function feedback(message,error){$feedback.toggleClass('text-danger',error).toggleClass('text-success',!error).text(message);}
  function busy(on){$form.data('busy',on);$form.find(':submit').prop('disabled',on||conflict);$review.prop('disabled',on);}
  function latest(r){$('#policy-current').text(r.state.current?r.state.current.threshold+'%':'Not configured');$form.find('[name=expected_version]').val(r.version);}
  function refresh(){return $.ajax({url:$('#policy-state-url').val(),method:'GET',dataType:'json',cache:false,headers:{Accept:'application/json'}});}
  function error(xhr){var r=xhr.responseJSON||{},errors=[];$.each(r.errors||{},function(k,v){errors=errors.concat(v);});return errors.join(' ')||r.message||'Request failed. Please try again.';}
  function open(mode,revision,threshold,url){
    if($form.data('busy'))return;
    action=mode;source=revision;deleteUrl=url||'';conflict=false;
    $feedback.empty();$review.addClass('d-none');
    $form.find('[name=source_revision]').val(revision||'');
    $form.find('[name=reason]').val('');
    $form.find('[name=threshold]').prop('required',mode!=='delete').prop('disabled',mode==='delete').closest('.form-group').toggle(mode!=='delete');
    $('#policy-editor-title').text(mode==='delete'?'Deactivate Commission Policy':revision?'Edit Policy — New Revision':'Update Commission Policy');
    $form.find(':submit').text(mode==='delete'?'Deactivate policy':'Save policy').toggleClass('btn-danger',mode==='delete').toggleClass('btn-primary',mode!=='delete');
    busy(true);$modal.modal('show');
    refresh().done(function(r){
      latest(r);
      var current=r.state.current;
      if(mode==='delete'&&(!current||String(current.revision)!==String(revision))){conflict=true;feedback('This revision is no longer current. Close this dialog and select the current policy.',true);}
      else $form.find('[name=threshold]').val(threshold!=null?threshold:(current?current.threshold:''));
    }).fail(function(xhr){conflict=true;feedback(error(xhr),true);$review.removeClass('d-none');}).always(function(){busy(false);});
  }
  $(document).on('click','#policy-update',function(){open('edit',null,null,'');});
  $(document).on('click','.policy-row-edit',function(){open('edit',$(this).attr('data-revision'),$(this).attr('data-threshold'),'');});
  $(document).on('click','.policy-row-delete',function(){var $row=$(this).closest('tr');open('delete',$.trim($row.children('td').first().text()),null,$(this).attr('data-url'));});
  $modal.on('hide.bs.modal',function(e){if($form.data('busy'))e.preventDefault();});
  $review.on('click',function(){
    if($form.data('busy'))return;busy(true);
    refresh().done(function(r){
      latest(r);$(document).trigger('bm:account-refresh',[true]);
      if(action==='delete'&&(!r.state.current||String(r.state.current.revision)!==String(source))){conflict=true;feedback('This policy is no longer current. Close the dialog and select the current revision.',true);$review.addClass('d-none');return;}
      conflict=false;$review.addClass('d-none');feedback('Latest policy: '+(r.state.current?r.state.current.threshold+'%':'Not configured')+'. Your input is retained. Review it and press Save again to confirm.',false);
    }).fail(function(xhr){feedback(error(xhr),true);}).always(function(){busy(false);});
  });
  $form.on('submit',function(e){
    e.preventDefault();if($form.data('busy')||conflict)return;
    busy(true);$feedback.empty();
    var payload=$form.serializeArray();
    if(action==='delete')payload=payload.map(function(item){return item.name==='_method'?{name:'_method',value:'DELETE'}:item;});
    $.ajax({url:action==='delete'?deleteUrl:$form.attr('action'),method:'POST',data:$.param(payload),dataType:'json'})
      .done(function(r){
        latest(r);$form.find('[name=reason]').val('');$form.data('busy',false);$modal.modal('hide');
        if(window.toastr)toastr.success(r.message);
        $(document).trigger('bm:account-refresh',[true]);
      }).fail(function(xhr){
        if(xhr.status===409){conflict=true;$review.removeClass('d-none');feedback(error(xhr)+' Use Review latest policy; no page reload is needed.',true);}
        else feedback(error(xhr),true);
        if(window.toastr)toastr.error(error(xhr));
      }).always(function(){busy(false);});
  });
});
})(window.jQuery);
