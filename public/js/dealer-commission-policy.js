(function($){
'use strict';
$(function(){
  var $form=$('#policy-form'),$modal=$('#policy-editor'),$feedback=$('#policy-feedback'),$review=$('#policy-review');
  var action='new',deleteUrl='',source=null,conflict=false;
  function feedback(message,error){$feedback.toggleClass('text-danger',error).toggleClass('text-success',!error).text(message);}
  function busy(on){$form.data('busy',on);$form.find(':submit').prop('disabled',on||conflict);$review.prop('disabled',on);}
  function latest(r){var label=r.state.current?r.state.current.threshold+'%':'Not configured';$('#policy-current,#policy-modal-current').text(label);$('#policy-effective').text(r.state.current?r.state.current.changed_at:'—');$form.find('[name=expected_version]').val(r.version);}
  function refresh(){return $.ajax({url:$('#policy-state-url').val(),method:'GET',dataType:'json',cache:false,headers:{Accept:'application/json'}});}
  function error(xhr){var r=xhr.responseJSON||{},errors=[];$.each(r.errors||{},function(k,v){errors=errors.concat(v);});return errors.join(' ')||r.message||'Request failed. Please try again.';}
  function open(mode,revision,threshold,url){
    if($form.data('busy'))return;
    action=mode;source=revision;deleteUrl=url||'';conflict=false;
    $feedback.empty();$review.addClass('d-none');
    $form.find('[name=threshold]').val('');
    $form.find('.is-invalid').removeClass('is-invalid');
    $form.find('.policy-field-error').remove();
    $form.find('[name=reason]').val('');
    $form.find('[name=threshold]').prop('required',mode!=='delete').prop('disabled',mode==='delete').closest('.form-group').toggle(mode!=='delete');
    $('#policy-editor-title').text(mode==='delete'?'Deactivate Commission Policy':'New Commission Policy');
    $form.find(':submit').text(mode==='delete'?'Deactivate policy':'Save policy').toggleClass('btn-danger',mode==='delete').toggleClass('btn-primary',mode!=='delete');
    $('#policy-editor-note').text(mode==='delete'?'Deactivate the current policy for future approvals only. Existing approved bookings and policy history will be preserved.':'Create a new policy for future approvals. Existing approved bookings retain their original policy.');
    busy(true);$modal.modal('show');
    refresh().done(function(r){
      latest(r);
      var current=r.state.current;
      if(mode==='delete'&&(!current||String(current.revision)!==String(revision))){conflict=true;feedback('This revision is no longer current. Close this dialog and select the current policy.',true);}

    }).fail(function(xhr){conflict=true;feedback(error(xhr),true);$review.removeClass('d-none');}).always(function(){busy(false);});
  }
  $(document).on('click','#policy-update',function(){open('new',null,null,'');});

  $(document).on('click','.policy-row-delete',function(){open('delete',$(this).attr('data-revision'),null,$(this).attr('data-url'));});
  $(document).on('click','.policy-row-view',function(){
    var revision=$(this).attr('data-revision'),$details=$('#policy-view-details').empty(),$status=$('#policy-view-feedback').text('Loading policy...');
    $('#policy-view').modal('show');
    refresh().done(function(r){
      var row=r.state.history.find(function(item){return String(item.revision)===String(revision);});
      if(!row){$status.text('Policy revision unavailable.');return;}
      var status=row.action==='deactivate'?'Deactivation':(r.state.current&&String(r.state.current.revision)===String(revision)?'Current':'Historical');
      [['Revision',row.revision],['Threshold',row.threshold+'%'],['Status',status],['Changed by',(r.actorNames||{})[row.actor_id]||'Unavailable user'],['Changed date',row.changed_at],['Reason',row.reason],['Source revision',row.source_revision||'—']].forEach(function(item){
        $details.append($('<dt>',{'class':'col-sm-4',text:item[0]}),$('<dd>',{'class':'col-sm-8 text-break',text:item[1]}));
      });
      $status.empty();
    }).fail(function(xhr){$status.text(error(xhr));});
  });
  $modal.on('hide.bs.modal',function(e){if($form.data('busy'))e.preventDefault();});
  $review.on('click',function(){
    if($form.data('busy'))return;busy(true);
    refresh().done(function(r){
      latest(r);$(document).trigger('bm:account-refresh',[true]);
      if(action==='delete'&&(!r.state.current||String(r.state.current.revision)!==String(source))){conflict=true;feedback('This policy is no longer current. Close the dialog and select the current revision.',true);$review.addClass('d-none');return;}
      conflict=false;$review.addClass('d-none');feedback('Latest policy: '+(r.state.current?r.state.current.threshold+'%':'Not configured')+'. Your input is retained. Review it and press Save again to confirm.',false);
    }).fail(function(xhr){feedback(error(xhr),true);}).always(function(){busy(false);});
  });
  $form.attr('novalidate','novalidate').on('submit',function(e){
    e.preventDefault();if($form.data('busy')||conflict)return;
    if(!$.blueUiFeedback.validate($form))return;
    busy(true);$feedback.empty();$form.find('.is-invalid').removeClass('is-invalid');$form.find('.policy-field-error').remove();
    var payload=$form.serializeArray();
    if(action==='delete')payload=payload.map(function(item){return item.name==='_method'?{name:'_method',value:'DELETE'}:item;});
    $.blueUiFeedback.confirm({title:action==='delete'?'Deactivate Commission Policy?':'Save Commission Policy?',confirmText:action==='delete'?'Yes, Deactivate':'Yes, Save'}).then(function(ok){
    if(!ok){busy(false);return;}
    $.ajax({url:action==='delete'?deleteUrl:$form.attr('action'),method:'POST',data:$.param(payload),dataType:'json'})
      .done(function(r){
        latest(r);$form.find('[name=reason]').val('');$form.data('busy',false);$modal.modal('hide');
        $.blueUiFeedback.notify('success',r.message);
        $(document).trigger('bm:account-refresh',[true]);
      }).fail(function(xhr){
        if(xhr.status===409){conflict=true;$review.removeClass('d-none');feedback(error(xhr)+' Use Review latest policy; no page reload is needed.',true);}
        else {
          feedback(error(xhr),true);

        }
        $.blueUiFeedback.failure($form,xhr,error(xhr));
      }).always(function(){busy(false);});
    },function(){busy(false);});
  });
});
})(window.jQuery);
