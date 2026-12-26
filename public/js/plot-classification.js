/* Project plot classifications and Block management. All writes use shared feedback. */
(function($){
'use strict';
if(!$)return;
$(function(){
    var $selects=$('select[data-plot-classification]');

    function active(value){return value===true||String(value)==='1';}
    function asId(value){return value===null||value===undefined?'':String(value);}
    function renderOptions($select,selected,original){
        selected=asId(selected);original=asId(original);
        var options=($select.data('classification-options')||[]).slice();
        // Never silently clear an assignment when another session changed the
        // record after this page loaded. The server revalidates any selection.
        if(original&&!options.some(function(item){return item.id===original;})){
            options.push({id:original,label:'Current assignment (refresh for name)',active:false});
        }
        $select.empty().append($('<option></option>').val('').text('None — Optional'));
        $.each(options,function(_,item){
            if(item.active||item.id===original){
                $select.append($('<option></option>').val(item.id).text(item.label));
            }
        });
        $select.val(selected);
        if($select.val()===null)$select.val('');
        $select.trigger('change');
    }

    $selects.each(function(){
        var $select=$(this),options=[];
        // Read the server-rendered values directly, including disabled legacy options.
        // Keep native selects consistent with Road/Corner and avoid plugin option caches.
        $select.find('option').each(function(){
            var $option=$(this),id=asId($option.attr('value'));
            if(id)options.push({id:id,label:$.trim($option.text()),active:active($option.attr('data-active'))});
        });
        $select.data('classification-options',options).data('classification-original','');
        // Do not rebuild server-rendered options at initialization.
    });

    $(document).on('bm:plot-classification-edit',function(event,data){
        $('#modal-edit select[data-plot-classification]').each(function(){
            var $select=$(this),value=asId(data[$select.attr('name')]);
            $select.data('classification-original',value);
            renderOptions($select,value,value);
        });
    });
    $('#modal-tambah form').on('reset.plotClassification',function(){
        var $form=$(this);
        setTimeout(function(){$form.find('select[data-plot-classification]').trigger('change');},0);
    });

    function hasFeedback(){
        return !!($.blueUiFeedback&&$.blueValidationFeedback&&$.blueUiFeedback.available());
    }

    // Settings uses explicit ON/OFF values, independent of the other field.
    var $settings=$('#bm-plot-settings-form');
    if($settings.length){
        var $settingsSave=$settings.find('button[type=submit]');
        $settingsSave.prop('disabled',false);
        $settings.on('submit.plotClassification',function(event){
            event.preventDefault();event.stopImmediatePropagation();
            if(!$settingsSave.length||$settings.data('busy'))return;
            if(!hasFeedback()){
                $settings.find('[data-plot-settings-message]').removeClass('d-none').text('Action feedback is unavailable. Refresh the page before saving.');
                return;
            }
            $settings.find('[data-plot-settings-message]').addClass('d-none').text('');
            if(!$.blueUiFeedback.validate($settings))return;
            var payload=$settings.serialize(),label=$settingsSave.text(),$controls=$settings.find('select');
            $settings.data('busy',true);$settingsSave.prop('disabled',true);
            $controls.prop('disabled',true);
            function finish(){
                $settings.data('busy',false);$settingsSave.prop('disabled',false).text(label);
                $controls.prop('disabled',false);
            }
            $.blueUiFeedback.confirm({title:'Save plot settings?',text:'Existing plot assignments will be preserved.',confirmText:'Save'}).then(function(ok){
                if(!ok){finish();return;}
                $settingsSave.text('Saving...');
                $.ajax({url:$settings.attr('action'),method:'POST',data:payload,dataType:'json',
                    headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}})
                .done(function(result){
                    if(result.success)$.blueUiFeedback.notify('success',result.message);
                    else $.blueUiFeedback.notify('error',result.message||'Unable to save plot settings.');
                }).fail(function(xhr){
                    $.blueUiFeedback.failure($settings,xhr,'Unable to save plot settings.');
                }).always(finish);
            },finish);
        });
    }

    var $modal=$('#bm-plot-block-manager'),$form=$('#bm-plot-block-form'),$rows=$('#bm-plot-block-rows');
    if(!$modal.length)return;
    var canCreate=$modal.attr('data-can-create')==='1',canUpdate=$modal.attr('data-can-update')==='1',
        canDelete=$modal.attr('data-can-delete')==='1',busy=false,loading=false,listReady=false,
        $launcher=$(),pendingRefresh=null;
    var headers={Accept:'application/json','X-CSRF-TOKEN':$modal.attr('data-csrf'),'X-Requested-With':'XMLHttpRequest'};

    function message(text){
        $modal.find('[data-block-manager-message]').toggleClass('d-none',!text).text(text||'');
    }
    function clearErrors(){
        if(!$.blueValidationFeedback)return;
        $form.find(':input').each(function(){$.blueValidationFeedback.clearField($(this));});
    }
    function setControls(){
        var editing=!!$form.find('[name=id]').val();
        $form.toggleClass('d-none',!(editing?canUpdate:canCreate));
        $form.find('input:not([type=hidden]),select,button').prop('disabled',busy||loading||!listReady);
        $rows.find('button').prop('disabled',busy||loading||!listReady);
        $modal.find('[data-reload-blocks]').prop('disabled',busy||loading);
    }
    function resetEditor(){
        if(!$form.length)return;
        clearErrors();
        $form[0].reset();
        $form.find('[name=id]').val('');
        $form.find('[name=is_active]').val('1');
        $form.find('[data-block-editor-title]').text('Add Block');
        $form.find('[data-cancel-block-edit]').addClass('d-none');
        setControls();
    }
    function updateBlockOptions(blocks){
        var choices=blocks.map(function(block){
            var enabled=active(block.is_active);
            return {id:asId(block.id),label:block.name+(enabled?'':' (Inactive)'),active:enabled};
        });
        $selects.filter('[data-plot-classification=block]').each(function(){
            var $select=$(this),selected=$select.val(),original=$select.data('classification-original');
            $select.data('classification-options',choices);
            renderOptions($select,selected,original);
        });
    }
    function renderRows(blocks){
        $rows.empty();
        $.each(blocks,function(_,block){
            var $actions=$('<td>',{'class':'bm-block-actions text-right'});
            if(canUpdate)$actions.append($('<button>',{type:'button','class':'btn btn-sm btn-outline-primary bm-block-edit',text:'Edit'}).data('block',block));
            if(canDelete)$actions.append($('<button>',{type:'button','class':'btn btn-sm btn-outline-danger bm-block-delete',text:'Delete'}).data('block',block));
            $rows.append($('<tr>').append($('<td>').text(block.name),$('<td>').text(active(block.is_active)?'Active':'Inactive'),$actions));
        });
        if(!blocks.length)$rows.append($('<tr>').append($('<td>',{colspan:3,'class':'text-center py-3 text-muted',text:'No blocks defined for this project.'})));
        updateBlockOptions(blocks);
    }
    function refresh(){
        if(loading)return pendingRefresh;
        loading=true;listReady=false;message('');setControls();
        var stop=$.blueTableSkeleton?$.blueTableSkeleton.begin($rows,{directory:true,columns:3,rows:4}):function(){};
        pendingRefresh=$.ajax({url:$modal.attr('data-list-url'),method:'GET',dataType:'json',headers:headers})
        .done(function(data){
            if(!Array.isArray(data.blocks)){
                message('Invalid block list response. Refresh before making changes.');
                return;
            }
            renderRows(data.blocks);listReady=true;
        }).fail(function(xhr){
            message((xhr.status===403?'Block management is disabled or access has changed.':'Unable to load blocks.')+' Refresh or reopen Plot Management.');
        }).always(function(){
            stop();loading=false;pendingRefresh=null;setControls();
        });
        return pendingRefresh;
    }
    function actionUrl(kind,id){
        return $modal.attr('data-'+kind+'-url').replace('__ID__',encodeURIComponent(id));
    }
    function mutate($button,request,confirmation,$validationForm){
        if(busy||loading||!listReady)return;
        if(!hasFeedback()){message('Action feedback is unavailable. Refresh the page before making changes.');return;}
        var creating=request.method==='POST'&&$validationForm[0]===$form[0]&&!$form.find('[name=id]').val();
        var approval=creating?$.blueUiFeedback.confirmForm($validationForm,confirmation,'create-block'):$.blueUiFeedback.confirm(confirmation);
        busy=true;setControls();
        var label=$button.text();
        function finish(){busy=false;$button.text(label);setControls();}
        approval.then(function(ok){
            if(!ok){finish();return;}
            $button.text('Processing...');
            $.ajax(request).done(function(result){
                if(!result.success){
                    if(creating)$.blueUiFeedback.reportForm($validationForm,'create-block','error',result.message||'Unable to create block.');
                    $.blueUiFeedback.notify('error',result.message||'Unable to complete block action.');
                    finish();return;
                }
                if(creating)$.blueUiFeedback.reportForm($validationForm,'create-block',result.block?.id?'success':'unknown',
                    result.block?.id?(result.message||'Block created.'):'Server did not confirm block creation. Check the original page.');
                resetEditor();
                refresh().always(function(){
                    finish();
                    $.blueUiFeedback.notify(listReady?'success':'warning',
                        listReady?result.message:'Block action saved, but refreshing the list failed. Use Refresh before making another change.');
                });
            }).fail(function(xhr){
                if(creating)$.blueUiFeedback.reportFormFailure($validationForm,'create-block',xhr,'Unable to create block. Check the validation or error message.');$.blueUiFeedback.failure($validationForm,xhr,'Unable to complete block action.');finish();
            });
        },finish);
    }

    $(document).on('click','.bm-manage-plot-blocks',function(){
        if(busy||$modal.hasClass('show'))return;
        $launcher=$(this);
        resetEditor();
        $modal.modal({backdrop:'static',keyboard:false,show:true});
        refresh();
    });
    $modal.on('hide.bs.modal',function(event){if(busy)event.preventDefault();});
    $modal.on('hidden.bs.modal',function(){
        $launcher.trigger('focus');
        $launcher=$();
    });
    $modal.on('click','[data-reload-blocks]',function(){if(!busy&&!loading)refresh();});
    $modal.on('click','[data-cancel-block-edit]',resetEditor);

    $rows.on('click','.bm-block-edit',function(){
        if(!canUpdate||busy||loading||!listReady)return;
        var block=$(this).data('block');
        clearErrors();$form.find('[name=id]').val(block.id);
        $form.find('[name=name]').val(block.name);
        $form.find('[name=is_active]').val(active(block.is_active)?'1':'0');
        $form.find('[data-block-editor-title]').text('Edit Block');
        $form.find('[data-cancel-block-edit]').removeClass('d-none');
        setControls();$form.find('[name=name]').trigger('focus');
    });
    $form.on('submit.plotClassification',function(event){
        event.preventDefault();event.stopImmediatePropagation();
        var id=$form.find('[name=id]').val();
        if(busy||loading||!listReady||(id?!canUpdate:!canCreate))return;
        if(!hasFeedback()){message('Action feedback is unavailable. Refresh the page before saving.');return;}
        if(!$.blueUiFeedback.validate($form))return;
        mutate($form.find('button[type=submit]'),{
            url:id?actionUrl('update',id):$modal.attr('data-create-url'),method:id?'PUT':'POST',
            data:{name:$.trim($form.find('[name=name]').val()),is_active:$form.find('[name=is_active]').val()},
            headers:headers,dataType:'json'
        },{title:'Save block?',text:'Save the block name and status for this project?',confirmText:'Save'},$form);
    });
    $rows.on('click','.bm-block-delete',function(){
        if(!canDelete||busy||loading||!listReady)return;
        var block=$(this).data('block');
        mutate($(this),{url:actionUrl('delete',block.id),method:'DELETE',headers:headers,dataType:'json'},
            {title:'Delete unused block?',text:block.name,confirmText:'Delete'},$());
    });
});
})(jQuery);
