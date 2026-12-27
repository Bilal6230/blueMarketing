<script>
$.bookingProposalMount=function(){
    var $modal=$('#proposal-detail-modal'),$body=$modal.find('.modal-body'),pending=null;
    $(document).on('click.bmPlotWorkspace','.bm-proposal-view',function(){
        if(pending)pending.abort();
        $body.empty().append($('<p>',{text:'Loading proposal...',role:'status'}));
        $modal.modal('show');
        pending=$.ajax({url:$(this).attr('data-url'),method:'GET',dataType:'html'})
            .done(function(html){$body.html(html);})
            .fail(function(xhr,status){if(status!=='abort')$body.empty().append($('<p>',{'class':'text-danger',text:'Unable to load proposal. Check permissions and try again.'}));});
    });
    $modal.on('submit','.proposal-transition-form',function(e){
        e.preventDefault();
        var $form=$(this);
        if($form.data('saving'))return;
        if(!$.blueUiFeedback||!$.blueValidationFeedback){if($.blueUiFeedback)$.blueUiFeedback.notify('error','Shared confirmation and validation are unavailable. Refresh before continuing.');return;}
        $.blueValidationFeedback.clear($form);
        if(!$.blueUiFeedback.validate($form))return;
        if(!$.blueUiFeedback.available()){ $.blueUiFeedback.notify('error','Confirmation is unavailable. Refresh before continuing.');return; }
        $form.data('saving',true);
        var $submit=$form.find(':submit').prop('disabled',true);
        $form.find('.proposal-transition-error').empty();
        var converting=$form.attr('action').indexOf('/convert')!==-1;
        var action=$form.find('[name=action] option:selected').text().trim();
        var title=converting?'Convert proposal to draft booking?':'Apply proposal action?';
        var detail=converting?'Reserve the currently available plot as a draft booking? No payment receipt or sale posting will be created.':'Apply '+(action||'the selected action').toLowerCase()+' to this proposal?';
        $.blueUiFeedback.confirm({title:title,text:detail,confirmText:converting?'Convert':'Apply action'}).then(function(confirmed){
            if(!confirmed){$form.removeData('saving');$submit.prop('disabled',false);return;}
            $.ajax({url:$form.attr('action'),method:'POST',data:$form.serialize(),dataType:'json'}).done(function(res){
                $form.removeData('saving');$submit.prop('disabled',false);
                var closed=new Promise(resolve=>$modal.one('hidden.bs.modal',resolve));
                $modal.modal('hide');
                var notice=$.blueUiFeedback.outcome('success',res.message||'Proposal updated.');
                Promise.all([closed,notice]).then(function(){
                    if(converting&&res.draft_number)$(document).trigger('bm:booking-stage-advanced',['draft']);
                    else $(document).trigger('bm:account-refresh',[true]);
                });
            }).fail(function(xhr){
                var res=xhr.responseJSON||{},errors=res.errors||{};
                if(Object.keys(errors).length)$.blueValidationFeedback.showErrors($form,errors);
                $form.find('.proposal-transition-error').text(Object.keys(errors).length?'':(xhr.status>=500?'Server error. Refresh and check status before retrying.':res.message||'Action failed.'));
                $.blueUiFeedback.failure($(),xhr,'Unable to complete proposal action.');
            }).always(function(){$form.removeData('saving');$submit.prop('disabled',false);});
        },function(){$form.removeData('saving');$submit.prop('disabled',false);});
    });
    $modal.on('change','[name=action]',function(){
        var revise=$(this).val()==='revise';
        $(this).closest('form').find('.proposal-revision-date').toggle(revise).find('input').prop('disabled',!revise).prop('required',revise);
    });
    $modal.on('hide.bs.modal',function(e){if($body.find('form').data('saving')){e.preventDefault();return;}if(pending)pending.abort();pending=null;$body.empty();});
    return function(){if(pending)pending.abort();};
};
</script>
