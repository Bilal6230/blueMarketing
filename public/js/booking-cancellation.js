/* Exact cancellation quote and form workflow. The server must independently
 * revalidate the received balance, adjustment and posting under lock. */
(function(root,factory){
    'use strict';
    const api=factory();
    if(typeof module==='object'&&module.exports)module.exports=api;
    if(root&&root.jQuery){root.jQuery.bookingCancellationMount=()=>api.mount(root.jQuery,root.document);root.jQuery(function(){if(!root.jQuery('.content-wrapper[data-booking-tab]').length)api.mount(root.jQuery,root.document);});}
})(typeof window==='undefined'?null:window,function(){
    'use strict';
    const actions={payment_not_received:'Payment not received',plot_purchase:'Plot Purchase',re_sale:'ReSale'};
    const effects={none:'None of them',charge_customer:'Charge Customer (Deduction)',give_profit:'Give Customer Profit'};
    const effectChoices=action=>action==='payment_not_received'?['none','charge_customer']:Object.keys(effects);
    function cents(value){
        if(value===null||value===undefined||String(value).trim()==='')return null;
        const raw=String(value).trim().replace(/,/g,'');
        const match=/^(\d{1,10})(?:\.(\d{1,2}))?$/.exec(raw);
        return match?BigInt(match[1])*100n+BigInt((match[2]||'').padEnd(2,'0')):null;
    }
    function decimal(value){
        if(typeof value!=='bigint')return '';
        const abs=value<0n?-value:value;
        return (value<0n?'-':'')+(abs/100n)+'.'+String(abs%100n).padStart(2,'0');
    }
    function display(value){
        const valueText=decimal(value);
        return valueText?valueText.replace(/\B(?=(\d{3})+(?!\d))/g,','):'—';
    }
    function quote(state,action,effect,method,input){
        const invalid=(message,field='deduction_amount')=>({valid:false,message,field});
        if(!state)return invalid('Wait for the booking payment state to load.','');
        const sale=cents(state.sale),paid=cents(state.paid);
        if(sale===null||sale<=0n||paid===null||paid>sale)return invalid('The sale value and received amount require reconciliation.','');
        if(state.cancelled)return invalid('This booking is already cancelled.','');
        if(Number(state.pending)>0)return invalid('Resolve pending receipts before cancellation.','');
        if(!Object.prototype.hasOwnProperty.call(actions,action))return invalid('Select a cancellation action.','action_type');
        if(!effectChoices(action).includes(effect))return invalid('This cancellation effect is not available for the selected action.','cancel_effect');
        let adjustment=0n,raw=0n;
        if(effect!=='none'){
            if(!['fixed','percentage'].includes(method))return invalid('Select an adjustment method.','adjustment_method');
            raw=cents(input);
            if(raw===null)return invalid('Enter a valid '+(method==='percentage'?'percentage':'amount')+' (up to two decimal places).');
            if(method==='percentage'){
                if(raw>10000n)return invalid('Enter a percentage between 0 and 100.');
                // Multiply paisa by basis points and round half up to paisa.
                adjustment=(paid*raw+5000n)/10000n;
            }else adjustment=raw;
        }
        if(effect==='charge_customer'&&adjustment>paid)return invalid('Deduction cannot exceed the received amount.');
        const signed=effect==='give_profit'?adjustment:effect==='charge_customer'?-adjustment:0n;
        const net=sale+signed,refund=paid+signed;
        return {valid:true,sale,paid,outstanding:sale-paid,adjustment,net,refund,raw,method:effect==='none'?'fixed':method,effect,action};
    }
    function mount($,doc){
        const $form=$('#actionBookingForm'),$modal=$('#actionBookingModal');
        if(!$form.length||$form.data('cancellationMounted'))return;
        $form.data('cancellationMounted',true);
        const $submit=$form.find('[type=submit]'),$effect=$('#cancel_effect'),$method=$('#adjustment_method'),$amount=$('#deduction_amount');
        const $summary=$('#finalCancelSummary'),$paid=$('#finalCancelPaid'),$outstanding=$('#finalCancelOutstanding'),$refund=$('#finalCancelRefund');
        const $net=$('#net_amount'),$label=$('#cancel_adjustment_label'),$hint=$('#cancel_adjustment_hint'),$actual=$('#cancel_adjustment_value');
        const $preview=$('#pv_preview_text'),$badge=$('#pv_preview_badge');
        let state=null,identity=null,request=null,saving=false,loading=false,loadError='';
        function syncEffects(){
            const action=$form.find('[name=action_type]:checked').val();
            const allowed=effectChoices(action),previous=$effect.val();
            // Rebuild, instead of merely hiding an option (native select menus
            // differ in whether hidden options are still selectable).
            $effect.empty();
            allowed.forEach(key=>$effect.append($('<option>',{value:key,text:effects[key]})));
            $effect.val(allowed.includes(previous)?previous:'none');
            if(previous!==$effect.val())$amount.val('');
            syncAdjustment();
        }
        function syncAdjustment(){
            const effect=$effect.val(),method=$method.val(),none=effect==='none',profit=effect==='give_profit';
            $('#cancel_method_group').prop('hidden',none);
            $method.prop('disabled',none).prop('required',!none);
            $amount.prop('disabled',none).prop('required',!none);
            if(none){
                $method.val('fixed');$amount.val('').attr('placeholder','No adjustment');
                $label.text('Adjustment');$hint.text('No deduction or profit applies.');
                $actual.prop('hidden',true).text('');
            }else{
                $label.text(profit?'Customer Profit':'Deduction');
                $amount.attr('placeholder',method==='percentage'?'Enter percentage (%)':profit?'Enter customer profit':'Enter deduction');
                $hint.text((profit?'Will be added to Net Amount.':'Will be subtracted from Net Amount.')+
                    (method==='percentage'?' Calculated from Received Amount.':''));
            }
        }
        function currentQuote(){
            return quote(state,$form.find('[name=action_type]:checked').val(),$effect.val(),$method.val(),$amount.val());
        }
        function render(){
            syncAdjustment();
            const sale=cents(state?.sale),paid=cents(state?.paid);
            const q=currentQuote();
            $summary.attr('aria-busy',String(loading));
            $paid.text(display(paid));$outstanding.text(sale!==null&&paid!==null?display(sale-paid):'—');
            $refund.text(q.valid?display(q.refund):'—');$net.val(q.valid?display(q.net):'');
            if(q.valid&&q.effect!=='none')$actual.prop('hidden',false).text((q.effect==='give_profit'?'Customer Profit: Rs. ':'Deduction: Rs. ')+display(q.adjustment));
            else $actual.prop('hidden',true).text('');
            $preview.text(loading?'Loading received amount…':loadError||(!q.valid?q.message:'Final refund payable: Rs. '+display(q.refund)));
            $badge.attr('class','badge '+(loading||!q.valid?'badge-secondary':q.effect==='charge_customer'?'badge-warning':q.effect==='give_profit'?'badge-success':'badge-primary'))
                .text(loading?'Loading':!q.valid?'Review':effects[q.effect]);
            // Allow invalid adjustment submissions to reach shared validation
            // feedback; never allow mutation while state is unavailable/stale.
            $submit.prop('disabled',saving||loading||!state||!!loadError||state.cancelled||Number(state.pending)>0||
                (identity?.final&&!state.version)).text(saving?'Updating…':'Update');
        }
        function outcome(icon,message,title){
            return $.blueUiFeedback.outcome(icon,message,title,icon==='error'?'#actionBookingModal':'body');
        }
        function fail(message,field){
            if(field){
                const $field=$form.find('[name]').filter(function(){return this.name===field;}).first();
                if($field.length)$.blueValidationFeedback.showFields([{field:$field,message}]);
            }
            return outcome('error',message,'Validation failed');
        }
        function review(q){
            const $content=$('<div>',{class:'bm-cancel-review'}),$list=$('<dl>');
            const rows=[
                ['Booking',identity.number],['Plot',identity.plot],['Customer',identity.customer],
                ['Select Action',actions[q.action]],['Cancellation Effect',effects[q.effect]],
                ['Sale Amount','Rs. '+display(q.sale)],['Received Amount','Rs. '+display(q.paid)],
                ['Outstanding','Rs. '+display(q.outstanding)]
            ];
            if(q.effect!=='none')rows.push([q.effect==='give_profit'?'Customer Profit':'Deduction',
                (q.method==='percentage'?decimal(q.raw)+'% of received: ':'Fixed: ')+'Rs. '+display(q.adjustment)]);
            rows.push(['Net Amount','Rs. '+display(q.net)]);
            // No interpolation into HTML: names and booking references are
            // presented as text nodes, even if user-entered values contain tags.
            rows.forEach(([label,value])=>$list.append($('<dt>').text(label),$('<dd>').text(value||'—')));
            return $content.append($list,$('<div>',{class:'bm-cancel-final',text:'Final payable: Rs. '+display(q.refund)}))[0];
        }
        $(doc).on('click.bmPlotWorkspace','.btn-cancel-booking',function(e){
            if(saving){e.preventDefault();e.stopPropagation();return;}
            if(request)request.abort();
            const trigger=$(this);
            state=null;loadError='';loading=true;
            identity={id:trigger.attr('data-id'),number:trigger.attr('data-booking-number')||trigger.attr('data-id'),
                plot:trigger.attr('data-plot'),customer:trigger.attr('data-customer'),
                postUrl:trigger.attr('data-post-url'),final:trigger.attr('data-final')==='1'};
            $form[0].reset();
            $form.find(':input').each(function(){$.blueValidationFeedback.clearField($(this));});
            $('#cancel_booking_id').val(identity.id);$('#cancel_expected_version').val('');
            $('#sale_amount').val(display(cents(trigger.attr('data-total'))) );
            $('#reason').prop('required',identity.final);
            syncEffects();render();
            const req=$.getJSON(trigger.attr('data-state-url'));request=req;
            req.done(function(data){
                if(request!==req)return;
                state=data;loading=false;
                $('#cancel_expected_version').val(data.version||'');$('#sale_amount').val(display(cents(data.sale)));
                render();
            }).fail(function(xhr,status){
                if(request!==req||status==='abort')return;
                loading=false;state=null;
                loadError=xhr.status===409?(xhr.responseJSON?.message||'Booking payments require reconciliation.'):'Unable to load booking payment state. Close and reopen the cancellation window.';
                render();outcome('error',loadError,'Cancellation unavailable');
            });
        });
        $form.on('change','[name=action_type]',function(){syncEffects();render();});
        $effect.on('change',function(){$amount.val('');$.blueValidationFeedback.clearField($amount);render();});
        $method.on('change',function(){$amount.val('');$.blueValidationFeedback.clearField($amount);render();});
        $amount.on('input',render);
        $modal.on('shown.bs.modal',render).on('hide.bs.modal',function(e){if(saving)e.preventDefault();})
            .on('hidden.bs.modal',function(){if(request){const old=request;request=null;old.abort();}state=null;identity=null;loading=false;});
        $form.on('submit',function(e){
            e.preventDefault();
            if(saving||$submit.prop('disabled')||!identity)return;
            const q=currentQuote();
            if(!q.valid){fail(q.message,q.field);return;}
            if(!$.blueValidationFeedback.validate($form)){
                outcome('error','Please correct the highlighted fields.','Validation failed');return;
            }
            if(!identity.id||!identity.postUrl){fail('Booking could not be identified. Close and reopen the cancellation window.','');return;}
            const payload={
                _token:$form.find('[name=_token]').val(),booking_id:identity.id,expected_version:state.version||'',
                action_type:q.action,cancel_effect:q.effect,adjustment_method:q.method,
                deduction_amount:decimal(q.raw),sale_amount:decimal(q.sale),net_amount:decimal(q.net),
                expected_received_amount:decimal(q.paid),expected_net_amount:decimal(q.net),expected_refund_payable:decimal(q.refund),
                reason:$('#reason').val()
            };
            const postUrl=identity.postUrl;
            saving=true;render();
            function finish(){saving=false;render();}
            $.blueUiFeedback.confirm({title:'Verify plot cancellation',html:review(q),target:'#actionBookingModal',
                confirmText:'Confirm',cancelText:'Edit',allowOutsideClick:false}).then(function(confirmed){
                if(!confirmed){finish();return;}
                $.ajax({url:postUrl,type:'POST',data:payload,dataType:'json',headers:{Accept:'application/json'}})
                    .done(function(response){
                        saving=false;$modal.modal('hide');$(doc).trigger('bm-booking-refresh');
                        outcome('success',response?.message||'Plot cancellation updated successfully.','Updated');
                    }).fail(function(xhr){
                        const errors=xhr.responseJSON?.errors||{},error=Object.values(errors).find(v=>Array.isArray(v)&&v.length);
                        if(Object.keys(errors).length)$.blueValidationFeedback.showErrors($form,errors);
                        const message=xhr.status>=500?'Cancellation could not be confirmed. Refresh and check booking status before retrying.':
                            error?.[0]||xhr.responseJSON?.message||'Cancellation could not be posted.';
                        if(xhr.status===409){state=null;loadError='Booking state changed. Close and reopen to reconcile the latest amounts.';}
                        const recovery=$.blueUiFeedback.mappingFailure(xhr);
                        if(recovery){
                            $.blueValidationFeedback.tone();
                            if(window.toastr)window.toastr.error(message,undefined,{escapeHtml:true});
                        }else outcome('error',message,'Cancellation failed');
                    }).always(finish);
            },finish);
        });
    }
    return {cents,decimal,display,quote,effectChoices,mount};
});
