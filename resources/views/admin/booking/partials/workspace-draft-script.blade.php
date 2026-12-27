<script>
$.bookingDraftMount=function(){
    function draftPreview($form){
        function number(name){return Number($form.find('[name="'+name+'"]').val())||0;}
        function cents(value){return Math.round((Number(value)||0)*100);}
        function money(value){return (value/100).toLocaleString('en-PK',{minimumFractionDigits:2,maximumFractionDigits:2});}
        var net=cents($form.attr('data-total')),discount=cents($form.attr('data-discount')),gross=net+discount;
        if($form.find('[name=replace_pricing]').is(':checked')){
            gross=Math.round(Number($form.attr('data-size'))*number('plot_rate')*100)+cents($form.attr('data-park'))+cents($form.attr('data-corner'))+cents(number('other_charges'));
            discount=$form.find('[name=discount_type]').val()==='percentage'?Math.round(gross*number('discount_percentage')/100):cents(number('discount_value'));
            net=gross-discount;
        }
        var planned=cents(number('payment_schedule[advance]'));
        $form.find('input[name^="payment_schedule["][name$="[amount]"]').each(function(){planned+=cents($(this).val());});
        $form.find('[data-draft-gross]').text(money(gross));
        $form.find('[data-draft-discount]').text(money(discount));
        $form.find('[data-draft-net]').text(money(net));
        $form.find('[data-draft-planned]').text(money(planned));
        $form.find('[data-draft-difference]').text(money(net-planned)).toggleClass('text-danger',net!==planned);
    }
    $(document).on('shown.bs.modal.bmPlotWorkspace','#draft-queue-modals .modal',function(){
        $(this).find('.draft-correction-form').each(function(){draftPreview($(this));});
    });
    $(document).on('input.bmPlotWorkspace change.bmPlotWorkspace','#draft-queue-modals .draft-correction-form :input',function(){draftPreview($(this).closest('form'));});
    $(document).on('change.bmPlotWorkspace','#draft-queue-modals .draft-section-toggle',function(){
        $(this).closest('label').next('fieldset').prop('disabled',!this.checked);
    });
    $(document).on('click.bmPlotWorkspace','#draft-queue-modals .draft-add-row',function(){
        var $parent=$(this).parent(),$rows=$parent.children('.draft-repeat'),index=Number($rows.attr('data-next'));
        $rows.append($parent.children('template').html().replace(/__INDEX__/g,String(index)));
        $rows.attr('data-next',index+1);
        draftPreview($(this).closest('form'));
    });
    $(document).on('click.bmPlotWorkspace','#draft-queue-modals .draft-remove-row',function(){var $form=$(this).closest('form');$(this).closest('.draft-editor-row').remove();if($form.hasClass('draft-correction-form'))draftPreview($form);});
    function updateAdvance($form){
        if(!$form.hasClass('draft-advance-form'))return;
        var kind=$form.find('.draft-kind').val(),method=$form.find('.draft-method').val();
        var limit=Number($form.attr(kind==='receipt'?'data-receipt-limit':'data-refund-limit'))||0;
        var $source=$form.find('.draft-instrument'),item=$source.find(':selected').data('source');
        var $amount=$form.find('[name=amount]'),amount=Number($amount.val())||0;
        var max=method==='cash'?limit:(item?Math.min(limit,Number(item.remaining_amount)):0);
        var reserved=!!(item&&item.reserved_for_draft);
        $amount.attr('min',reserved?item.remaining_amount:'0.01');
        $amount.attr('max',max.toFixed(2));
        $form.find('.draft-after').val((limit-amount).toFixed(2));
        $form.find('.draft-source-remaining').val(item?item.remaining_amount:'');
        $form.find('.draft-source-bank').val(item?(item.bank||'')+' / '+(item.passing_date||''):'');
        $form.find('[name=date]').attr('min',item?String(item.passing_date||'').slice(0,10):'');
        $form.find('[type=submit]').prop('disabled',!!$form.data('saving')||!kind||max<=0||(method!=='cash'&&!item)||amount>max||(reserved&&amount!==Number(item.remaining_amount)));
    }
    $(document).on('shown.bs.modal.bmPlotWorkspace','#draft-queue-modals .draft-advance-modal',function(){updateAdvance($(this).find('.draft-advance-form'));});
    $(document).on('input.bmPlotWorkspace change.bmPlotWorkspace','#draft-queue-modals .draft-advance-form [name=amount],#draft-queue-modals .draft-advance-form .draft-instrument',function(){var $form=$(this).closest('form'),item=$(this).is('.draft-instrument')?$(this).find(':selected').data('source'):null;if(item&&item.reserved_for_draft)$form.find('[name=amount]').val(item.remaining_amount);updateAdvance($form);});
    $(document).on('change.bmPlotWorkspace','#draft-queue-modals .draft-kind',function(){$(this).closest('form').find('.draft-method').trigger('change');});
    $(document).on('change.bmPlotWorkspace','#draft-queue-modals .draft-method',function(){
        var $form=$(this).closest('form'),method=$(this).val(),$source=$form.find('.draft-instrument'),$button=$form.find('[type=submit]');
        var old=$source.data('request');$source.removeData('request');if(old)old.abort();
        $source.empty().append($('<option>',{value:'',text:'Select verified source'})).prop('disabled',true).prop('required',false).prop('hidden',method==='cash');
        $form.find('.draft-source-group').prop('hidden',method==='cash');
        var $message=$form.find('.draft-source-message');
        if(method==='cash'){$button.prop('disabled',false);$message.text('Only posted movements count toward verified advances.');updateAdvance($form);return;}
        var direction=$form.find('[name=kind]').val()==='receipt'?'receipt':'payment';
        $button.prop('disabled',true);
        $message.text('Loading verified sources...');
        var query={method:method,direction:direction,voucher_series:direction==='receipt'?'CR':'DR'};
        if(direction==='receipt'&&$form.hasClass('draft-advance-form'))query.draft_booking_id=$form.attr('data-booking-id');
        var request=$.ajax({url:@json(route('finance.voucher.passed_sources')),dataType:'json',data:query});
        $source.data('request',request);
        request.done(function(result){
            if($source.data('request')!==request)return;
            $.each(result.data||[],function(i,item){
                if(item&&item.id)$source.append($('<option>',{value:item.id,text:item.reference+' — '+item.remaining_amount+(item.reserved_for_draft?' (Reserved for this draft)':'')}).data('source',item));
            });
            $source.prop('disabled',false).prop('required',true);
            $message.text($source.children().length>1?'Select a verified source.':'No verified sources available.');
            if($form.hasClass('draft-advance-form'))updateAdvance($form);else $button.prop('disabled',$source.children().length<=1);
        }).fail(function(xhr,status){
            if(status==='abort'||$source.data('request')!==request)return;
            $source.empty().append($('<option>',{value:'',text:'Unable to load verified sources'}));
            $message.text((xhr.responseJSON||{}).message||'Unable to load verified sources. Change method to retry.');
            $button.prop('disabled',true);
        });
    });
    function populatePendingBank($form){
        var choices=JSON.parse($('#draft-bank-candidates').text()||'{}');
        var method=$form.find('.draft-bank-method').val(),$source=$form.find('.draft-bank-source');
        $source.empty().append($('<option>',{value:'',text:'Select instrument'}));
        $.each(choices[method]||[],function(i,item){
            $source.append($('<option>',{value:item.id,text:item.reference+' — '+item.amount+' ('+item.status+')'}).data('instrument',item));
        });
        $form.find('.draft-bank-message').text($source.children().length>1?'Select an unreserved incoming instrument.':'No eligible pending instruments available.');
        $source.trigger('change');
    }
    $(document).on('shown.bs.modal.bmPlotWorkspace','#draft-queue-modals .draft-bank-modal',function(){
        var $form=$(this).find('.draft-bank-method').closest('form');
        if($form.length)populatePendingBank($form);
    });
    $(document).on('change.bmPlotWorkspace','#draft-queue-modals .draft-bank-method',function(){populatePendingBank($(this).closest('form'));});
    $(document).on('change.bmPlotWorkspace','#draft-queue-modals .draft-bank-source',function(){
        var $form=$(this).closest('form'),item=$(this).find(':selected').data('instrument');
        $form.find('.draft-bank-amount').val(item?item.amount:'');
        $form.find('[type=submit]').prop('disabled',!item);
    });
    $(document).on('change.bmPlotWorkspace','#draft-queue-modals .draft-bank-release-choice',function(){
        var $form=$(this).closest('form'),parts=($(this).val()||'').split(':');
        $form.find('[name=method]').val(parts.length===2?parts[0]:'');
        $form.find('[name=instrument_id]').val(parts.length===2?parts[1]:'');
        $form.find('[type=submit]').prop('disabled',parts.length!==2);
    });
    $(document).on('change.bmPlotWorkspace','#draft-queue-modals .draft-review-action',function(){
        var $form=$(this).closest('form');
        $form.find('[name=reason]').prop('required',['return','reject','cancel'].indexOf($(this).val())!==-1);
    });
    $(document).on('submit.bmPlotWorkspace','#draft-queue-modals form',function(e){
        e.preventDefault();
        var $form=$(this),$button=$form.find('[type=submit]');
        if($form.data('saving')||$button.prop('disabled'))return;
        var feedback=$.blueUiFeedback;
        if(!feedback.validate($form))return;

        var title='Save draft corrections?';
        if($form.hasClass('draft-bank-form')){
            title=$form.hasClass('draft-bank-release')?'Release this instrument reservation?':'Reserve this instrument for the draft?';
        }else if($form.hasClass('draft-advance-form')){
            title='Post this advance transaction?';
        }else if($form.hasClass('draft-review-form')){
            var prompts={approve:'Approve and post the final booking sale?',submit:'Submit this draft for approval?',return:'Return this draft for correction?',reject:'Reject this draft and retain its plot hold?',cancel:'Cancel this draft and release its plot hold?'};
            title=prompts[$form.find('[name=action]').val()];
            if(!title){feedback.notify('error','Select a review action.');return;}
        }
        $form.data('saving',true);
        var label=$button.prop('disabled',true).html();
        function finish(){
            $form.removeData('saving');$button.prop('disabled',false).html(label);
            if($form.hasClass('draft-advance-form'))updateAdvance($form);
        }
        feedback.confirm({title:title}).then(function(confirmed){
            if(!confirmed){finish();return;}
            $button.text('Processing?');
            $.ajax({url:$form.attr('action'),type:'POST',data:$form.serialize(),dataType:'json',headers:{Accept:'application/json'}})
            .done(function(result){
                var $modal=$form.closest('.modal');
                var closed=new Promise(resolve=>$modal.one('hidden.bs.modal',resolve));
                $modal.modal('hide');
                var notice=feedback.outcome('success',result.message||'Draft action saved.');
                Promise.all([closed,notice]).then(function(){
                    if($form.hasClass('draft-review-form')&&result.status==='approved')$(document).trigger('bm:booking-stage-advanced',['sale']);
                    else $(document).trigger('bm:account-refresh',[true]);
                });
            }).fail(function(xhr){
                feedback.failure($form,xhr,'The booking draft action could not be completed.');
            }).always(finish);
        },finish);
    });
};
</script>
