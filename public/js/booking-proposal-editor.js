(function($){
'use strict';
function mount(){
 var $modal=$('#proposal-editor-modal'),$body=$modal.find('.modal-body'),pending=null;
 if(!$modal.length)return;
 function destroyPickers(){
   $body.find('select.proposal-search').each(function(){if(this.tomselect)this.tomselect.destroy();});
 }
 function skeleton(){
   var $shell=$('<div>',{'class':'proposal-skeleton',role:'status','aria-label':'Loading proposal editor'});
   function line(width,field){return $('<span>',{'class':'proposal-skeleton-line'+(field?' proposal-skeleton-field':'')}).css('width',width);}
   $shell.append(line('100%',true),line('48%',false));
   var $row=$('<div>',{'class':'row'});
   for(var i=0;i<3;i++)$row.append($('<div>',{'class':'col-md-4 mb-3'}).append(line('40%',false).addClass('mb-2'),line('100%',true)));
   $shell.append($row,line('65%',false),$('<div>',{'class':'proposal-skeleton-footer'}).append(line('80px',true),line('120px',true)));
   $body.empty().append($shell).attr('aria-busy','true');
 }
 function initPickers($f){
   if(typeof window.TomSelect!=='function'){
     $f.find('.proposal-errors').text('Search controls could not load. Refresh the page to retry.');
     return;
   }
   $f.find('.tab-pane.active select.proposal-search').each(function(){
     if(this.tomselect)return;
     var $select=$(this),kind=$select.attr('data-lookup'),settings={create:false,maxItems:1,maxOptions:40,allowEmptyOption:false,placeholder:$select.find('option[value=""]').text()||undefined};
     if(kind){
       settings.preload='focus';settings.loadThrottle=250;
       settings.shouldLoad=function(){return true;};
       settings.searchField=['text'];settings.load=function(query,callback){
         $.ajax({url:$select.attr('data-url'),data:{kind:kind,q:query},dataType:'json'}).done(function(rows){callback(rows);}).fail(function(){callback();});
       };
       if(kind==='plot')settings.onInitialize=function(){
         var self=this;
         $select.find('option[value!=""]').each(function(){
           var $o=$(this),key=$o.val();
           if(self.options[key])$.extend(self.options[key],{size:$o.attr('data-size'),unit:$o.attr('data-unit'),rate:$o.attr('data-rate'),corner:$o.attr('data-corner'),park:$o.attr('data-park'),facing_name:$o.attr('data-facing-name'),unavailable:$o.attr('data-unavailable')});
         });
       };
     }
     new window.TomSelect(this,settings);
   });
 }
 function val($f,name){return $f.find('[name="'+name+'"]').val();}
 function cents(v){return Math.round((Number(v)||0)*100);}
 function selectedPlot($f){
   var $select=$f.find('[name=plot_id]'),control=$select[0]&&$select[0].tomselect;
   var data=control&&control.options[control.getValue()];
   if(data && data.size!==undefined)return data;
   var $opt=$select.find('option:selected');
   return {size:$opt.attr('data-size'),unit:$opt.attr('data-unit'),rate:$opt.attr('data-rate'),corner:$opt.attr('data-corner'),park:$opt.attr('data-park'),facing_name:$opt.attr('data-facing-name'),unavailable:$opt.attr('data-unavailable')};
 }
 function total($f){
   var size=Number(selectedPlot($f).size)||0;
   var base=Math.round(size*cents(val($f,'plot_rate')));
   var authorized=$f.attr('data-can-change-price')==='1';
   function charge(flag,name,percent){
     var $amount=$f.find('[name="'+name+'"]'),enabled=val($f,flag)==='1';
     if(!enabled)$amount.val('0');
     else if(!$amount.data('manual-charge'))$amount.val((Math.round(base*(Number(percent)||0)/100)/100).toFixed(2));
     return enabled?cents($amount.val()):0;
   }
   var gross=base+charge('is_park','park_facing',$f.attr('data-facing-percent'))+charge('is_corner','carner_price',$f.attr('data-corner-percent'))+cents(val($f,'other_charges'));
   var percentage=val($f,'discount_type')==='percentage',
       $amount=$f.find('[name=discount_value]'),$percent=$f.find('[name=discount_percentage]');
   $amount.prop('readonly',percentage||!authorized);
   $percent.prop('disabled',!percentage||!authorized);
   var discount=percentage?Math.round(gross*(Number($percent.val())||0)/100):cents($amount.val());
   if(percentage)$amount.val((discount/100).toFixed(2));
   else $percent.val(gross>0?(discount/gross*100).toFixed(4):'0.0000');
   return gross-discount;
 }
 function renumber($f){
   var counts={regular:0,additional:0};
   $f.find('.proposal-rows tr').each(function(){
     var $row=$(this),kind=$row.attr('data-kind'),i=counts[kind]++;
     $row.find('[data-field]').each(function(){$(this).attr('name','payment_schedule['+kind+']['+i+']['+$(this).attr('data-field')+']');});
   });
 }
 function preview($f){
   var sum=cents(val($f,'payment_schedule[advance]'));
   $f.find('[data-field=amount]').each(function(){sum+=cents($(this).val());});
   var value=total($f);
   $f.find('.proposal-total').text((value/100).toFixed(2));
   $f.find('.proposal-difference').text(((value-sum)/100).toFixed(2));
 }
 function plot($f,changed){
   var option=selectedPlot($f),rate=option.rate||'',selected=!!val($f,'plot_id'),
       authorized=$f.attr('data-can-change-price')==='1',editing=$f.attr('data-editing')==='1';
   $f.find('.proposal-size').val(selected?(option.size||'')+' / '+(option.unit||''):'');
   var $rate=$f.find('[name=plot_rate]');
   $rate.prop('readonly',!selected||(!authorized&&!!rate));
   if(changed||!editing||!$rate.val())$rate.val(rate);
   function enabled(value){return value===true||String(value)==='1';}
   function charge(flag,name,key,eligible){
     var $flag=$f.find('[name="'+flag+'"]'),$amount=$f.find('[name="'+name+'"]');
     var preserve=!changed&&editing&&$flag.val()==='1'&&authorized;
     $flag.val(eligible?'1':'0');
     $f.find('[data-inventory-charge="'+key+'"]').toggle(eligible);
     $amount.prop('readonly',!eligible||!authorized).data('manual-charge',eligible&&preserve);
     if(!eligible)$amount.val('0');
   }
   charge('is_corner','carner_price','corner',selected&&enabled(option.corner));
   charge('is_park','park_facing','park',selected&&enabled(option.park));
   $f.find('[data-inventory-charge="park"] label').text((option.facing_name||'Front Facing')+' Charges');
   $f.find('.proposal-availability').text(option.unavailable==='1'?'Plot currently unavailable. Proposal does not reserve it.':'Proposal does not guarantee plot availability.');
   preview($f);
 }
 function add($f,kind,date,amount,batch){
   if($f.find('.proposal-rows tr[data-kind='+kind+']').length>=240)return;
   var $r=$('<tr>').attr('data-kind',kind);
   function input(field,type,value){return $('<input>',{'class':'form-control',type:type,'data-field':field,value:value||'',required:field!=='details',step:field==='amount'?'0.01':undefined,min:field==='amount'?'0.01':undefined});}
   $r.append($('<td>').append(kind==='additional'?input('name','text',''):'Installment'),$('<td>').append(input('date','date',date)),$('<td>').append(input('amount','number',amount)),$('<td>').append(kind==='additional'?input('details','text',''):''),$('<td>').append($('<button>',{type:'button','class':'btn btn-sm btn-outline-danger proposal-remove',text:'Remove'})));
   $f.find('.proposal-rows').append($r);if(!batch){renumber($f);preview($f);}
 }
 function dateAt(start,offset){
   var p=start.split('-').map(Number),d=new Date(Date.UTC(p[0],p[1]-1+offset,1));
   d.setUTCDate(Math.min(p[2],new Date(Date.UTC(d.getUTCFullYear(),d.getUTCMonth()+1,0)).getUTCDate()));
   return d.toISOString().slice(0,10);
 }
 $(document).on('click.bmPlotWorkspace','.bm-proposal-edit',function(){
   if(pending)pending.abort();
   destroyPickers();skeleton();$modal.find('.modal-title').text($(this).attr('data-blue-action-type')==='edit'?'Edit Proposal':'New Proposal');$modal.modal('show');
   pending=$.ajax({url:$(this).attr('data-url'),dataType:'html',timeout:30000}).done(function(html){
     $body.html(html).attr('aria-busy','false');var $f=$body.find('form');
     initPickers($f);
     renumber($f);plot($f,false);
   }).fail(function(x,status){if(status!=='abort')$body.attr('aria-busy','false').empty().append($('<div>',{'class':'alert alert-danger m-3',text:'Unable to open editor. Check permissions and try again.'}));});
 });
 $modal.on('hide.bs.modal',function(e){if($body.find('form').data('saving')){e.preventDefault();return;}if(pending)pending.abort();});
 $modal.on('hidden.bs.modal',function(){destroyPickers();$body.empty().attr('aria-busy','false');pending=null;});
 $modal.on('shown.bs.tab',function(){initPickers($body.find('form'));});
 $modal.on('hide.bs.tab',function(){$body.find('select.proposal-search').each(function(){if(this.tomselect)this.tomselect.close();});});
 $modal.on('change','[name=plot_id]',function(){plot($(this).closest('form'),true);});
 $modal.on('input change','[name=park_facing],[name=carner_price]',function(){
   $(this).data('manual-charge',true);
   preview($(this).closest('form'));
 });
 $modal.on('input change','[name=plot_rate],[name=other_charges],[name=discount_type],[name=discount_value],[name=discount_percentage],[name="payment_schedule[advance]"],[data-field=amount]',function(){preview($(this).closest('form'));});
 $modal.on('click','.proposal-remove',function(){var $f=$(this).closest('form');$(this).closest('tr').remove();renumber($f);preview($f);});
 $modal.on('click','.proposal-add-regular,.proposal-add-extra',function(){var $f=$(this).closest('form');add($f,$(this).hasClass('proposal-add-extra')?'additional':'regular',val($f,'payment_schedule[start_date]'),'');});
 $modal.on('click','.proposal-generate',function(){
   var $f=$(this).closest('form'),n=Number($f.find('.proposal-count').val()),start=val($f,'payment_schedule[start_date]'),freq=Number(val($f,'payment_schedule[frequency]')),remain=total($f)-cents(val($f,'payment_schedule[advance]'));
   $f.find('tr[data-kind=additional] [data-field=amount]').each(function(){remain-=cents($(this).val());});
   if(!start||!Number.isInteger(n)||n<1||n>240||remain<n){$f.find('.proposal-errors').text('Enter a valid date, count and positive remaining installment balance.');return;}
   $f.find('.proposal-errors').empty();$f.find('tr[data-kind=regular]').remove();
   var base=Math.floor(remain/n);
   for(var i=0;i<n;i++)add($f,'regular',dateAt(start,(i+1)*freq),((i===n-1?remain-base*(n-1):base)/100).toFixed(2),true);
   renumber($f);preview($f);
 });
 function validate($f){
   if(!$.blueUiFeedback||!$.blueValidationFeedback){
     if($.blueUiFeedback)$.blueUiFeedback.notify('error','Shared confirmation and validation are unavailable. Refresh before saving.');
     return false;
   }
   return $.blueUiFeedback.validate($f);
 }
 $modal.on('submit','form',function(e){
   e.preventDefault();var $f=$(this);if($f.data('saving'))return;
   renumber($f);if(!validate($f))return;
   if(!$.blueUiFeedback||!$.blueUiFeedback.available()){
     if($.blueUiFeedback)$.blueUiFeedback.notify('error','Confirmation is unavailable. Refresh before saving.');
     return;
   }
   $f.data('saving',true);var $submit=$f.find(':submit').prop('disabled',true);
   $f.find('.proposal-errors').empty();
   $.blueValidationFeedback.clear($f);
   var editing=String($f.find('[name="_method"]').val()||'').toUpperCase()==='PUT';
   $.blueUiFeedback.confirm({title:editing?'Update proposal?':'Create proposal?',text:editing?'Save the changes to this proposal?':'Create this proposal using the entered terms?',confirmText:editing?'Update':'Create'}).then(function(confirmed){
     if(!confirmed){$f.removeData('saving');$submit.prop('disabled',false);return;}
     $.ajax({url:$f.attr('action'),method:'POST',data:$f.serialize(),dataType:'json'}).done(function(res){
       $f.removeData('saving');$submit.prop('disabled',false);
       $modal.modal('hide');$.blueUiFeedback.notify('success',res.message||'Proposal saved.');$(document).trigger('bm:account-refresh',[true]);
     }).fail(function(x){
       var res=x.responseJSON||{},errors=res.errors||{},messages=[];
       $.each(errors,function(k,v){messages=messages.concat(v);});
       if(Object.keys(errors).length)$.blueValidationFeedback.showErrors($f,errors);
       $f.find('.proposal-errors').text(messages.length?'':(x.status>=500?'Server error. Check the list before retrying.':res.message||'Unable to save proposal.'));
       $.blueUiFeedback.failure($(),x,'Unable to save proposal.');
     }).always(function(){$f.removeData('saving');$submit.prop('disabled',false);});
   },function(){$f.removeData('saving');$submit.prop('disabled',false);});
 });
 return function(){if(pending)pending.abort();destroyPickers();};
}
$.bookingProposalEditorMount=mount;
$(function(){if(!$('.content-wrapper[data-booking-tab]').length)mount();});
})(window.jQuery);
