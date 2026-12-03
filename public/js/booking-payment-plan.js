$(function(){
    const $pane=$('#bm-booking-schedule');
    if(!$pane.length)return;
    let index=0;
    function cents(value){
        const s=String(value||'0').replace(/,/g,'').trim();
        if(!/^\d+(\.\d{1,2})?$/.test(s))return 0;
        const p=s.split('.');
        return Number(p[0])*100+Number((p[1]||'').padEnd(2,'0'));
    }
    function fmt(n){return (n/100).toFixed(2);}
    function sum(kind){let n=0;$('#bm-plan-'+kind+' [data-amount]').each(function(){n+=cents($(this).val());});return n;}
    function sale(){return cents($('#total_price,#grand_total').first().val());}
    function refresh(){
        const total=cents($('#bm-plan-advance').val())+sum('regular')+sum('additional'),difference=sale()-total;
        $('#bm-plan-sale').text(fmt(sale()));$('#bm-plan-total').text(fmt(total));
        $('#bm-plan-difference').text(fmt(difference)).toggleClass('text-danger',difference!==0).toggleClass('text-success',difference===0);
    }
    function row(kind,date,amount,name='',details=''){
        const prefix='payment_schedule['+kind+']['+(index++)+']', $row=$('<tr>');
        function field(name,type,value,required){
            return $('<input>',{class:'form-control form-control-sm',name:prefix+'['+name+']',type:type,value:value||'',required:required});
        }
        if(kind==='additional')$row.append($('<td>').append(field('name','text',name,true).attr('maxlength',100)));
        $row.append($('<td>').append(field('date','date',date,true)));
        $row.append($('<td>').append(field('amount','number',amount,true).attr({min:'.01',step:'.01','data-amount':'1'})));
        if(kind==='additional')$row.append($('<td>').append(field('details','text',details,false).attr('maxlength',1000)));
        $row.append($('<td>').append($('<button>',{type:'button',class:'btn btn-sm btn-outline-danger bm-plan-remove',text:'Remove'})));
        $('#bm-plan-'+kind).append($row);
    }
    function dueDate(first,months){
        const p=first.split('-').map(Number), d=new Date(Date.UTC(p[0],p[1]-1+months,1));
        const last=new Date(Date.UTC(d.getUTCFullYear(),d.getUTCMonth()+1,0)).getUTCDate();
        d.setUTCDate(Math.min(p[2],last));return d.toISOString().slice(0,10);
    }
    $('#bm-plan-generate').on('click',function(){
        const count=Number($('#bm-plan-count').val()),freq=Number($('#bm-plan-frequency').val()),first=$('#bm-plan-first').val();
        const balance=sale()-cents($('#bm-plan-advance').val())-sum('additional');
        if(!Number.isInteger(count)||count<1||count>240||!first||first<$('#bm-plan-start').val()||balance<count){
            if(window.Swal)Swal.fire('Enter a valid installment count, first due date and positive remaining amount.');return;
        }
        const generate=function(){
            $('#bm-plan-regular').empty();const each=Math.floor(balance/count);
            for(let i=0;i<count;i++)row('regular',dueDate(first,i*freq),fmt(i===count-1?balance-each*(count-1):each));
            $('#bm-plan-amount').val(fmt(each));$('#bm-plan-period').val(count*freq+' months');refresh();
        };
        if($('#bm-plan-regular tr').length&&window.Swal)Swal.fire({title:'Replace regular installment rows?',showCancelButton:true}).then(r=>{if(r.isConfirmed)generate();});
        else generate();
    });
    $pane.on('click','.bm-plan-add',function(){const kind=$(this).data('kind');if($('#bm-plan-'+kind+' tr').length<240)row(kind,$('#bm-plan-start').val(),'');refresh();});
    $pane.on('click','.bm-plan-remove',function(){$(this).closest('tr').remove();refresh();});
    $pane.on('input change','input,select',refresh);
    $(document).on('bm:booking-price-updated',refresh);
    $('#bm-tab-schedule').on('shown.bs.tab',refresh);
    const $amend=$('#bm-schedule-amendment');
    if($amend.length){
        const plan=JSON.parse($amend.attr('data-plan')||'{}');
        $('#bm-plan-advance').val(plan.advance??0);
        $('#bm-plan-start').val(plan.start_date);
        $('#bm-plan-frequency').val(plan.frequency??1);
        const regular=Object.values(plan.regular||{}), additional=Object.values(plan.additional||{});
        $('#bm-plan-count').val(regular.length||12);
        $('#bm-plan-first').val(regular[0]?.date||plan.start_date);
        regular.forEach(r=>row('regular',r.date,r.amount));
        additional.forEach(r=>row('additional',r.date,r.amount,r.name,r.details));
        const sync=function(){const enabled=$('#bm-replace-schedule').is(':checked');$amend.prop('hidden',!enabled).find(':input').prop('disabled',!enabled);refresh();};
        $('#bm-replace-schedule').on('change',sync);sync();
    }
    refresh();
});
