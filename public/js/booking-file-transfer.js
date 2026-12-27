/* Exact paisa calculations for the File Transfer preview.
 * Server independently recalculates from locked property and receipt evidence. */
(function(root,factory){
    'use strict';
    const api=factory();
    if(typeof module==='object'&&module.exports)module.exports=api;
    else {
        root.BlueBookingFileTransfer=api;
        if(root.jQuery)root.jQuery(function(){api.mount(root.jQuery,root.document);});
    }
})(typeof window==='object'?window:globalThis,function(){
    'use strict';
    const MAX_MONEY=9999999999n;
    function parse(value,places=2){
        const raw=String(value??'').trim()||'0';
        const fraction='(?:\\.\\d{1,'+places+'})?';
        if(!new RegExp('^(?:(?:0|[1-9]\\d{0,7})|(?:[1-9]\\d{0,2})(?:,\\d{3})+)'+fraction+'$').test(raw))return null;
        const [whole,decimal='']=raw.replace(/,/g,'').split('.');
        if(whole.length>8)return null;
        return BigInt(whole)*10n**BigInt(places)+BigInt(decimal.padEnd(places,'0'));
    }
    function roundDiv(a,b){return (a+b/2n)/b;}
    function decimal(cents){
        if(cents===null)return '';
        const neg=cents<0n;if(neg)cents=-cents;
        return (neg?'-':'')+(cents/100n)+'.'+(cents%100n).toString().padStart(2,'0');
    }
    function format(cents){
        return decimal(cents).replace(/\B(?=(\d{3})+(?!\d))/g,',');
    }
    function calculate(input){
        const errors={};
        function amount(key,field,places=2){
            const value=parse(input[key],places);
            if(value===null)errors[field]='Enter a valid nonnegative amount ('+places+' decimal places maximum).';
            return value;
        }
        const size=amount('size','plot_size',4),rate=amount('rate','plot_rate'),
            park=amount('park','park_facing'),corner=amount('corner','carner_price'),
            other=amount('other','other_charges'),previous=amount('previous','plot_rate'),
            fee=amount('fee','party_fee');
        const received=input.received===null||input.received===undefined?null:parse(input.received);
        const isPercent=input.discountPercentage!==null&&input.discountPercentage!==undefined;
        let discount=isPercent?amount('discountPercentage','discount_percentage',4):amount('discount','discount_value');
        let profit=input.method==='none'?0n:amount('profit','customer_profit_value');
        if(size===0n||rate===0n)errors.plot_rate='Enter a positive rate for the selected plot.';
        if(previous===0n)errors.plot_rate='Previous sale value is unavailable; reopen File Transfer.';
        if(input.method!=='none'&&!String(input.profit??'').trim())errors.customer_profit_value='Enter previous customer profit.';
        if(input.method==='percentage'){
            if(received===null)errors.customer_profit_value='Reconcile received payments before using a percentage.';
            else if(profit!==null&&profit>10000n)errors.customer_profit_value='Enter a percentage from 0 to 100.';
        }else if(!['none','fixed'].includes(input.method))errors.customer_profit_method='Select a valid profit method.';
        if(isPercent&&discount!==null&&discount>1000000n)errors.discount_percentage='Enter a percentage from 0 to 100.';
        if(Object.keys(errors).length)return {quote:null,errors};

        const base=roundDiv(size*rate,10000n),gross=base+park+corner+other;
        if(isPercent)discount=roundDiv(gross*discount,1000000n);
        const total=gross-discount;
        if(base>MAX_MONEY||gross>MAX_MONEY||total>MAX_MONEY)errors.plot_rate='Sale value exceeds the supported amount.';
        if(total<=0n)errors[isPercent?'discount_percentage':'discount_value']='The final sale value must be positive.';
        if(input.method==='percentage')profit=roundDiv(received*profit,10000n);
        if(profit>MAX_MONEY)errors.customer_profit_value='Profit exceeds the supported amount.';
        if(Object.keys(errors).length)return {quote:null,errors};
        if(fee>0n&&!['old','new'].includes(input.payer))errors.party='Select who pays the transfer fee.';
        const oldFee=input.payer==='old'?fee:0n,newFee=input.payer==='new'?fee:0n;
        const payable=received===null?null:received+profit-oldFee;
        if(payable!==null&&payable<0n)errors.party_fee='The old customer’s transfer fee cannot exceed their received amount plus profit.';
        const effectiveRate=roundDiv(total*10000n,size);
        return {quote:{base,gross,discount,total,profit,fee,other,received,margin:total-previous-profit,
            oldCredit:previous+profit-oldFee,newDebit:total+newFee,payable,effectiveRate},errors};
    }
    function quote(input){const result=calculate(input);return Object.keys(result.errors).length?null:result.quote;}
    function settlement(q,mode,refundValue,shiftValue){
        const errors={};
        if(!q)return {errors,refund:null,shift:null,newDue:null};
        let refund=mode==='refund'||mode==='mixed'?parse(refundValue):0n;
        let shift=mode==='shift'||mode==='mixed'?parse(shiftValue):0n;
        if(!['refund','shift','mixed'].includes(mode))errors.transfer_mode='Select a transfer settlement method.';
        if(q.payable===null)errors.transfer_mode='Receipt evidence unavailable. Reconcile payments and reopen File Transfer.';
        if(refund===null)errors.refund_amount='Enter a valid refund amount.';
        if(shift===null)errors.shift_amount='Enter a valid shifted amount.';
        if((mode==='shift'||mode==='mixed')&&shift===0n)errors.shift_amount='Enter a positive shifted amount.';
        if(mode==='mixed'&&refund===0n)errors.refund_amount='Enter a positive partial refund.';
        if(shift!==null&&q.received!==null&&(shift>q.received||shift>q.newDebit)){
            errors.shift_amount='Shift cannot exceed verified received amount or the new customer debit.';
        }
        if(refund!==null&&shift!==null&&q.payable!==null&&refund+shift!==q.payable){
            errors[mode==='shift'?'shift_amount':'refund_amount']='Refund plus shift must equal the previous customer payable: Rs. '+format(q.payable)+'.';
        }
        return {errors,refund,shift,newDue:shift===null?null:q.newDebit-shift};
    }
    function mount($,doc){
        const $form=$('#booking-transfer-form'),$button=$('#booking-transfer-submit'),$customer=$('#customer_id');
        if(!$form.length||$form.data('blueTransferMounted'))return;
        $form.data('blueTransferMounted',true);
        const win=doc.defaultView,embedded=new URLSearchParams(win.location.search).get('booking_modal')==='1'&&win.parent!==win;
        const received=$form.attr('data-received')||null,canPrice=$form.attr('data-can-price')==='1';
        const settlementEnabled=$form.attr('data-settlement')==='1',oldId=$form.attr('data-old-customer');
        const customerUrl=$form.attr('data-customer-url');
        const chargeOutstanding=$form.attr('data-charge-outstanding')||null;
        const chargePending=$form.attr('data-charge-pending')||null;
        const buyerKeys=['buyer_name','father_name','cnic','mobile','phone','address','email','whatsapp'];
        let busy=false,saved=false,stale=false,customerRequest=null;
        function buyerPreview(buyer){buyerKeys.forEach(key=>$('#transfer-buyer-'+key).val(buyer?.[key]||''));}
        if($customer.hasClass('select2-hidden-accessible'))$customer.select2('destroy');
        if($customer[0].tomselect)$customer[0].tomselect.destroy();
        function otherBuyers(result){return (result.items||[]).filter(item=>String(item.id)!==oldId);}
        if(win.TomSelect){
            new win.TomSelect($customer[0],{
                valueField:'id',labelField:'text',searchField:['text','buyer_name','cnic','mobile','phone'],maxOptions:30,loadThrottle:300,
                preload:'focus',shouldLoad:()=>true,
                load:function(query,callback){
                    if(customerRequest)customerRequest.abort();
                    const request=$.ajax({url:customerUrl,data:{q:query},dataType:'json'});customerRequest=request;
                    request.done(result=>callback(otherBuyers(result))).fail(function(xhr,status){callback();if(status!=='abort')$.blueUiFeedback.outcome('error','Customer search failed. Please retry.');})
                        .always(function(){if(customerRequest===request)customerRequest=null;});
                },
                onChange:function(value){buyerPreview(this.options[value]);}
            });
        }else if($.fn.select2){
            $customer.addClass('form-control').select2({width:'100%',ajax:{url:customerUrl,dataType:'json',delay:300,data:params=>({q:params.term||''}),processResults:result=>({results:otherBuyers(result)})}});
            $customer.on('select2:select.blueTransfer',event=>buyerPreview(event.params.data));
            $customer.on('select2:clear.blueTransfer',()=>buyerPreview(null));
        }
        function field(name){return $form.find('[name]').filter(function(){return this.name===name;}).first();}
        function applyValidity(errors){
            for(const key of ['plot_rate','park_facing','carner_price','other_charges','discount_percentage','discount_value',
                'customer_profit_method','customer_profit_value','party','party_fee','transfer_mode','refund_amount','shift_amount','extra_charge_policy']){
                const input=field(key)[0];
                if(input?.setCustomValidity)input.setCustomValidity(errors[key]||'');
            }
        }
        function quoteStatus(message){$('#transfer-quote-status').text(stale?'Booking or receipt evidence changed. Reopen File Transfer to review the latest amounts.':message);}
        function chargeValidation(){
            if(!settlementEnabled)return {};
            let error='',message='';
            if(!/^\d+$/.test(chargeOutstanding||'')||!/^\d+$/.test(chargePending||'')){
                error='Extra charge evidence unavailable. Reconcile the old customer charges and reopen File Transfer.';
            }else if(BigInt(chargePending)>0n){
                error='Resolve pending extra charge payments before transfer (Rs. '+format(BigInt(chargePending))+') and reopen File Transfer.';
            }else if(BigInt(chargeOutstanding)>0n){
                message='Outstanding extra charges: Rs. '+format(BigInt(chargeOutstanding))+'.';
                if($('#extra_charge_policy').val()==='clear')error=message+' Clear all old owner extra charges and reopen File Transfer, or select Shift outstanding charges.';
            }else message='No outstanding extra charges.';
            $('#transfer-extra-charge-status').text(error||message).toggleClass('text-danger',!!error).toggleClass('text-muted',!error);
            return error?{extra_charge_policy:error}:{};
        }
        function recalculate(){
            const chargeErrors=chargeValidation();
            const method=$('#customer_profit_method').val(),enabled=method!=='none',percentage=method==='percentage';
            $('#customer_profit_value').prop('disabled',!enabled).prop('required',enabled);
            if(!enabled)$('#customer_profit_value').val('');
            $('#customer-profit-label').text(percentage?'Profit Percentage (%)':enabled?'Customer Profit (Rs.)':'Profit Amount / Percentage');
            const discountPercentage=$('#bm-discount-type').val()==='percentage';
            $('#bm-discount-percent').prop('disabled',!discountPercentage);
            $('#discount_value').prop('readonly',discountPercentage||!canPrice);
            const result=calculate({
                size:$('#plot_size').val(),rate:$('#plot_rate').val(),park:$('#is_park').val()==='1'?$('#park_facing').val():'0',
                corner:$('#is_corner').val()==='1'?$('#carner_price').val():'0',other:$('#bm-other-charges').val(),
                discount:$('#discount_value').val(),discountPercentage:discountPercentage?$('#bm-discount-percent').val():null,
                previous:$('#transfer-previous-sale').val(),received,method,profit:$('#customer_profit_value').val(),fee:$('#party_fee').val(),payer:$('#party').val()
            });
            const q=result.quote;
            if(!q){
                $('#total_price,#sub_total_price,#bm-price-gross,#bm-effective-rate,#transfer-profit-calculated,#transfer-company-margin,#transfer-old-credit,#transfer-new-debit,#transfer-estimated-payable,#transfer-new-due').val('');
                const errors={...chargeErrors,...result.errors};
                applyValidity(errors);
                quoteStatus(Object.values(errors)[0]||'Review transfer pricing.');
                return {...result,errors};
            }
            $('#sub_total_price').val(format(q.base));$('#bm-price-gross').val(format(q.gross));$('#total_price').val(format(q.total));
            if(discountPercentage)$('#discount_value').val(format(q.discount));
            $('#bm-effective-rate').val(format(q.effectiveRate));
            $('#transfer-profit-calculated').val(format(q.profit));$('#transfer-company-margin').val(format(q.margin));
            $('#transfer-old-credit').val(format(q.oldCredit));$('#transfer-new-debit').val(format(q.newDebit));
            $('#transfer-estimated-payable').val(q.payable===null?'Reconcile receipts':format(q.payable));
            $('#party').prop('required',q.fee>0n);
            $('#bm-other-charges-reason').prop('required',q.other>0n);
            $('#bm-discount-reason').prop('required',q.discount>0n);
            const mode=$('#transfer_mode').val();
            const s=settlementEnabled?settlement(q,mode,$('#refund_amount').val(),$('#shift_amount').val()):{errors:{},newDue:q.newDebit};
            $('#transfer-new-due').val(s.newDue===null?'':format(s.newDue));
            const errors={...chargeErrors,...result.errors,...s.errors};
            applyValidity(errors);
            quoteStatus(Object.values(errors)[0]||'Quote ready for confirmation.');
            return {quote:q,errors,settlement:s};
        }
        $form.on('input.blueTransfer change.blueTransfer','#plot_rate,#park_facing,#carner_price,#bm-other-charges,#bm-discount-type,#bm-discount-percent,#discount_value,#customer_profit_value,#party_fee,#party,#shift_amount,#refund_amount,#extra_charge_policy',recalculate);
        $('#customer_profit_method').on('change.blueTransfer',function(){$('#customer_profit_value').val('');recalculate();});
        $('#transfer_mode').on('change.blueTransfer',function(){
            const mode=$(this).val();
            [['.transfer-refund',mode==='refund'||mode==='mixed'],['.transfer-shift',mode==='shift'||mode==='mixed']].forEach(function(pair){
                $(pair[0]).toggleClass('d-none',!pair[1]).find(':input').prop('disabled',!pair[1]).prop('required',pair[1]);
            });
            const result=recalculate(),q=result.quote;
            if(q?.payable!==null&&q?.payable>=0n){
                if(mode==='refund'&&!$('#refund_amount').val())$('#refund_amount').val(format(q.payable));
                if(mode==='shift'&&!$('#shift_amount').val()&&q.received!==null&&q.payable<=q.received&&q.payable<=q.newDebit)$('#shift_amount').val(format(q.payable));
            }
            recalculate();
        }).trigger('change.blueTransfer');
        function feedbackFailure(errors,message,title='Validation failed'){
            $form.trigger('bm:booking-validation',[errors]);
            $.blueValidationFeedback.showErrors($form,errors);
            return $.blueUiFeedback.outcome('error',message,title);
        }
        function setBusy(value){
            busy=value;$button.prop('disabled',value||saved||stale).text(saved?'Transfer Saved':stale?'Reopen Transfer':value?'Processing...':'Submit');
        }
        function parentMessage(payload){if(embedded)win.parent.postMessage(payload,win.location.origin);}
        function submitTransfer(event){
            event.preventDefault();event.stopImmediatePropagation();
            if(busy||saved||stale)return;
            const result=recalculate(),q=result.quote;
            const customerError=$customer.val()==null||$customer.val()===''?'Select a new customer.':String($customer.val())===oldId?'Select a different new customer.':null;
            const errors={...(customerError?{customer_id:customerError}:{}),...result.errors};
            if(Object.keys(errors).length){feedbackFailure(errors,Object.values(errors)[0]);return;}
            if(!q||!$.blueValidationFeedback.validate($form)){
                $.blueUiFeedback.outcome('error','Please correct the highlighted fields.','Validation failed');return;
            }
            const payload=new win.FormData($form[0]);
            if(q.received!==null)payload.set('expected_received_amount',decimal(q.received));
            payload.set('expected_customer_profit',decimal(q.profit));
            // Freeze exactly what the user reviewed, including the selected file.
            const newName=$('#transfer-buyer-buyer_name').val()||$customer.find('option:selected').text();
            const rows=[
                ['Booking',$('#transfer-booking-identity').val()],['Plot',$('#transfer-plot-name').val()],
                ['Previous customer',$('#transfer-old-name').val()],['New customer',newName],
                ['Previous sale value','Rs. '+$('#transfer-previous-sale').val()],['Received Amount',q.received===null?'Unavailable':'Rs. '+format(q.received)],
                ['New sale value','Rs. '+format(q.total)],['Previous customer profit','Rs. '+format(q.profit)],
                ['Transfer Fee (payer)','Rs. '+format(q.fee)+(q.fee>0n?' — '+$('#party option:selected').text():'')],
                ['Company Resale Profit / Loss','Rs. '+format(q.margin)],['Previous customer credit','Rs. '+format(q.oldCredit)],
                ['New customer debit','Rs. '+format(q.newDebit)],['Estimated previous customer payable',q.payable===null?'Unavailable':'Rs. '+format(q.payable)]
            ];
            if(settlementEnabled){
                rows.push(['Settlement method',$('#transfer_mode option:selected').text()],
                    ['Shift amount','Rs. '+format(result.settlement.shift)],['Refund amount','Rs. '+format(result.settlement.refund)],
                    ['New customer balance after shift','Rs. '+format(result.settlement.newDue)]);
            }
            const $details=$('<dl>',{class:'text-left small mb-0'});rows.forEach(([label,value])=>$details.append($('<dt>',{text:label}),$('<dd>',{text:value||'—'})));
            setBusy(true);
            $.blueUiFeedback.confirm({title:'Verify file transfer',html:$details[0],text:rows.map(([k,v])=>k+': '+v).join(' | '),
                confirmText:'Confirm Transfer',cancelText:'Edit',allowOutsideClick:false}).then(function(ok){
                if(!ok){setBusy(false);return;}
                parentMessage({type:'bm-booking-editor-saving',saving:true});
                $.ajax({url:$form.attr('action'),type:'POST',data:payload,processData:false,contentType:false,dataType:'json',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}})
                    .done(function(response){
                        if(response.success!==true){$.blueUiFeedback.outcome('error',response.message||'File transfer could not be completed.');return;}
                        saved=true;
                        parentMessage({type:'bm-booking-editor-saving',saving:false});
                        if(embedded)parentMessage({type:'bm-booking-saved',message:response.message||'File transfer completed successfully.'});
                        else $.blueUiFeedback.outcome('success',response.message||'File transfer completed successfully.').then(function(){win.location.href=$form.attr('data-return-url');});
                    }).fail(function(xhr){
                        const errors=xhr.responseJSON?.errors||{};
                        const first=Object.values(errors).find(v=>Array.isArray(v)&&v.length);
                        const message=xhr.status>=500?'File transfer could not be confirmed. Check booking history before retrying.':first?.[0]||xhr.responseJSON?.message||'File transfer failed.';
                        if($.blueUiFeedback.mappingFailure(xhr)){
                            $.blueValidationFeedback.tone();if(win.toastr)win.toastr.error(message,undefined,{escapeHtml:true});return;
                        }
                        feedbackFailure(errors,message,'File transfer failed');
                        if(xhr.status===409){stale=true;quoteStatus('');}
                    }).always(function(){parentMessage({type:'bm-booking-editor-saving',saving:false});setBusy(false);});
            },function(){setBusy(false);});
        }
        $form.on('submit.blueTransfer',submitTransfer);
        $button.on('click.blueTransfer',submitTransfer);
        recalculate();
    }
    return {parse,decimal,format,quote,calculate,settlement,mount};
});
