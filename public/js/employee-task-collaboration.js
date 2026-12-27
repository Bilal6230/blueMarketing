(function ($) {
    'use strict';
    $(function () {
        const $modal=$('#bm-task-collaboration').appendTo('body');
        if (!$modal.length) return;
        let url=null, busy=false, generation=0;
        const $body=$modal.find('[data-collaboration-body]');
        const $loading=$modal.find('[data-collaboration-loading]');
        const formatDate=value=>{
            const d=new Date(value);
            return Number.isNaN(d.getTime())?'Date unavailable':d.toLocaleString('en-GB',{timeZone:'Asia/Karachi'})+' PKT';
        };
        function noItems($target,label){$target.empty().append($('<p class="text-muted small mb-1">').text(label));}
        function render(data) {
            $modal.find('[data-collaboration-task]').text(data.title);
            const $items=$modal.find('[data-checklist-items]').empty();
            $modal.find('[data-checklist-count]').text(data.checklist.filter(s=>s.done).length+'/'+data.checklist.length);
            if (!data.checklist.length) noItems($items,'No checklist steps yet.');
            data.checklist.forEach(step=>{
                const $row=$('<div class="d-flex align-items-center border-bottom py-2">').appendTo($items);
                $('<input type="checkbox" class="mr-2">').prop('checked',step.done).prop('disabled',!data.can_tick)
                    .attr('aria-label',step.title).attr('data-step-id',step.id).appendTo($row);
                $('<span class="flex-grow-1">').text(step.title).appendTo($row);
                if(data.can_configure)$('<button type="button" class="btn btn-sm btn-outline-danger ml-2">').attr('data-remove-step',step.id).text('Remove').appendTo($row);
            });
            $modal.find('[data-task-collaboration-action=add],[data-task-collaboration-action=reminders]').prop('hidden',!data.can_configure);
            $modal.find('[data-task-collaboration-action=comment]').prop('hidden',!data.can_comment);
            $modal.find('[data-task-reminder-summary]').text(data.reminder_minutes.map(m=>m===60?'One hour before':'One day before').join(', ')||'No advance reminders');
            $modal.find('[name="minutes[]"]').each(function(){$(this).prop('checked',data.reminder_minutes.includes(Number(this.value)));});
            const $comments=$modal.find('[data-task-comments]').empty();
            if(!data.comments.length)noItems($comments,'No comments yet.');
            data.comments.forEach(item=>{
                const $item=$('<div class="border-bottom pb-2 mb-2">').appendTo($comments);
                $('<strong>').text(item.actor).appendTo($item);
                $('<small class="text-muted ml-2">').text(formatDate(item.at)).appendTo($item);
                $('<div class="small">').css({'white-space':'pre-wrap','overflow-wrap':'anywhere'}).text(item.text).appendTo($item);
            });
            const $files=$modal.find('[data-task-evidence]').empty();
            if(!data.evidence.length)noItems($files,'No evidence attachments yet.');
            data.evidence.forEach(file=>{
                const $row=$('<div class="mb-2">').appendTo($files);
                // Server-generated authenticated same-origin download route.
                $('<a>').attr('href',file.url).text(file.name).appendTo($row);
                $('<small class="d-block text-muted">').text(file.actor+' · '+formatDate(file.at)).appendTo($row);
            });
            const $history=$modal.find('[data-task-collaboration-history]').empty();
            if(!data.changes.length)noItems($history,'No checklist or reminder changes yet.');
            data.changes.slice().reverse().forEach(entry=>{
                const d=entry.details, message=entry.event==='reminder_settings'?'Updated reminder minutes: '+((d.minutes||[]).join(', ')||'None'):
                    entry.event==='checklist_added'?'Added: '+d.title:entry.event==='checklist_removed'?'Removed: '+d.title:(d.done?'Completed: ':'Reopened: ')+d.title;
                $('<div class="small py-1 border-bottom">').text(formatDate(entry.at)+' · '+entry.actor+' · '+message).appendTo($history);
            });
            $loading.prop('hidden',true);$body.prop('hidden',false);
        }
        function load() {
            const token=++generation;
            $body.prop('hidden',true);$loading.text('Loading task…').prop('hidden',false);
            $.ajax({url,dataType:'json',headers:{Accept:'application/json'}}).done(data=>{if(token===generation)render(data);})
                .fail(xhr=>{if(token!==generation)return;$loading.empty().append($('<p>').text('Could not load task. Check access or retry.')).append($('<button type="button" class="btn btn-sm btn-outline-secondary" data-collaboration-refresh>').text('Retry'));failure($(),xhr,'Could not load task.');});
        }
        $('.bm-standard-task-page').on('click','[data-task-collaboration]',function(){
            url=$(this).closest('tr').attr('data-collaboration-url');if(!url)return;
            $modal.find('form').each(function(){this.reset();});$modal.modal('show');load();
        });
        $modal.on('hidden.bs.modal',()=>{generation++;url=null;});
        $modal.on('click','[data-collaboration-refresh]',()=>{if(url&&!busy)load();});
        function failure($form,xhr,fallback) {
            const response=xhr?.responseJSON||{};
            const safe=$.financeVoucherFeedback?.error(xhr,fallback)||response.message||fallback;
            if(window.toastr?.error)window.toastr.error(safe,undefined,{escapeHtml:true});
            if(!Object.keys(response.errors||{}).length)$.blueValidationFeedback?.tone();
            return $.blueUiFeedback.failure($form,xhr,fallback);
        }
        async function mutate(data,$form,$button,onCancel) {
            if(busy||!url){onCancel?.();return;}
            if(!$.blueUiFeedback?.available()){onCancel?.();return;}
            busy=true;$button.prop('disabled',true);
            const target=url, token=generation;
            try {
                const reviewed=Array.isArray(data)?Object.fromEntries(data.map(({name,value})=>[name,value])):data;
                const action=reviewed.action, confirmationText=action==='add'?'Add checklist step: '+reviewed.title:
                    action==='comment'?'Post this comment: '+reviewed.text:
                    action==='reminders'?'Save the selected advance reminders?':
                    action==='remove'?'Remove this checklist item? Its history will be preserved.':
                    (reviewed.done?'Mark this step complete?':'Mark this step incomplete?');
                if(!await $.blueUiFeedback.confirm({title:'Confirm task change?',text:confirmationText,confirmText:'Save'})){onCancel?.();return;}
                if(token!==generation||target!==url){onCancel?.();return;}
                $.blueUiFeedback.processing('Updating task…');
                const result=await $.ajax({url:target,method:'POST',data,headers:{Accept:'application/json','X-CSRF-TOKEN':$('meta[name=csrf-token]').attr('content')},dataType:'json'});
                if(!result.success)throw new Error(result.message||'Unable to update task.');
                if(token===generation){if($form.length)$form[0].reset();render(result.data);}
                $.blueModuleSync?.invalidate('tasks');await $.blueUiFeedback.outcome('success',result.message);
            } catch (xhr) {
                onCancel?.();await failure($form,xhr,'Unable to update task.');
            } finally {busy=false;$button.prop('disabled',false);}
        }
        $modal.on('submit','[data-task-collaboration-action]',function(e){
            e.preventDefault();e.stopImmediatePropagation();
            const $form=$(this);if(!$.blueUiFeedback?.validate($form)){if(window.toastr?.error)window.toastr.error('Please correct the highlighted fields.');return;}
            const data=$form.serializeArray();data.push({name:'action',value:$form.attr('data-task-collaboration-action')});
            mutate(data,$form,$form.find(':submit'));
        });
        $modal.on('change','[data-step-id]',function(){
            const $check=$(this),checked=this.checked;
            mutate({action:'toggle',item_id:$check.attr('data-step-id'),done:checked?1:0},$(),$check,()=>$check.prop('checked',!checked));
        });
        $modal.on('click','[data-remove-step]',function(){
            mutate({action:'remove',item_id:$(this).attr('data-remove-step')},$(),$(this));
        });
    });
})(jQuery);
