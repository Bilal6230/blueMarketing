(function($){
'use strict';
if(!$||!$.financeVoucherComponents||!$.blueTableSkeleton)return;
function mount(config){
 var $root=$('#paymentClearanceDirectory'),$card=$root.find('.bm-payment-clearance-card'),$table=$('#paymentClearanceTable'),$body=$('#paymentClearanceRows'),$headers=$table.find('thead th');
 if(!$root.length||$root.data('mounted'))return;$root.data('mounted',true);
 var fields=['date','voucher_number','source','customer','plot','payment_type','bank','t_number','amount','passing_date','status','cleared_date','action'];
 var choiceKeys={source:'source',customer:'customer',plot:'plot',payment_type:'payment_type',bank:'bank',status:'status'};
 var rows=[],choices={},selected={},dates={},search={},activeChoices=[],sort=0,descending=true,page=1,size=25,active=-1,requestId=0,timer=null,loadingStop=null;
 var filter=$.financeVoucherComponents.createFilter({kind:'heading',accent:'#2563eb'}),namespace='.paymentClearance';
 var $summary=$('#paymentClearanceSummary'),$pages=$('#paymentClearancePages'),$size=$('#paymentClearancePageSize');
 function value(row,key){return String(row[key]===null||row[key]===undefined?'':row[key]);}
 function textAt(row,key){if(key==='amount')return Number(row.amount||0).toFixed(2);if(key==='payment_type')return value(row,'payment_type');if(key==='status')return value(row,'status');if(key==='date'||key==='passing_date'||key==='cleared_date')return value(row,key).slice(0,10);return value(row,key);}
 function matching(){
  return rows.filter(function(row){
   return Object.keys(selected).every(function(k){return $.financeVoucherComponents.matchesFilter(textAt(row,k),selected[k]);})&&
    Object.keys(dates).every(function(k){var d=dates[k],v=textAt(row,k);return (!d.from||v>=d.from)&&(!d.to||v<=d.to);})&&
    Object.keys(search).every(function(k){return $.financeVoucherComponents.matchesFilter(textAt(row,k),search[k]);});
  }).sort(function(a,b){var av=textAt(a,fields[sort]),bv=textAt(b,fields[sort]);return (descending?-1:1)*av.localeCompare(bv,undefined,{numeric:true,sensitivity:'base'});});
 }
 function query(){var data={};if(Object.keys(dates).length)data.dates=dates;if(Object.keys(search).length)data.search=search;if(Object.keys(selected).length){data.choices=selected;data.active_choices=activeChoices;}return data;}
 function money(v){return Number(v||0).toLocaleString(undefined,{minimumFractionDigits:2,maximumFractionDigits:2});}
 function updateCards(cards){$.each(['today_total_amount','today_pending','today_passed','today_returned','today_bounced','all_pending_amount'],function(_,k){var item=cards[k]||{};$('#card_'+k).text(money(item.amount));$('#card_'+k+'_count').text((item.count||0)+' record(s)');});}
 function addCell($tr,text,raw){var $td=$('<td>');if(raw)$td.append(raw);else $td.text(text==null?'':text);$tr.append($td);}
 function recordRow(row){var $tr=$('<tr>');addCell($tr,row.date);addCell($tr,row.voucher_number);addCell($tr,row.source);addCell($tr,row.customer);addCell($tr,row.plot);
  addCell($tr,'',$('<span>',{class:'badge '+(row.payment_type_badge||'badge-secondary'),text:row.payment_type||''}));addCell($tr,row.bank);addCell($tr,row.t_number);addCell($tr,money(row.amount));addCell($tr,row.passing_date);
  addCell($tr,'',$('<span>',{class:'badge '+(row.status_badge||'badge-secondary'),text:row.status||''}));addCell($tr,row.cleared_date);
  var $actions=$('<div>',{class:'btn-group'});if(row.ledger_exists&&row.view_url){$actions.append($('<a>',{href:row.view_url,target:'_blank',rel:'noopener',class:'btn btn-sm btn-primary',text:'View'}),$('<a>',{href:row.print_url||row.view_url,target:'_blank',rel:'noopener',class:'btn btn-sm btn-info',text:'Print'}));}else $actions.append($('<span>',{class:'text-muted',text:'No linked voucher'}));addCell($tr,'',$actions);return $tr;
 }
 var exporter=$.blueModernDirectoryTools&&$.blueModernDirectoryTools.mount({card:$card,table:$table,title:'Payment Clearance Register',strictReport:true,getRows:function(){return matching().map(function(row){return fields.map(function(key){return key==='action'?'':textAt(row,key);});});}});
 function render(){var list=matching(),pages=Math.ceil(list.length/size)||1;page=Math.max(1,Math.min(page,pages));var start=(page-1)*size;$body.empty();list.slice(start,start+size).forEach(function(row){$body.append(recordRow(row));});if(!list.length)$body.append($('<tr>').append($('<td>',{colspan:fields.length,class:'text-center text-muted',text:'No matching records'})));if(exporter)exporter.refresh();$.blueVoucherPagination.render({container:$pages,summary:$summary,total:list.length,length:size,start:start,buttonClass:'dv-page-btn',onPage:function(offset){page=Math.floor(offset/size)+1;render();}});}
 function request(){clearTimeout(timer);timer=setTimeout(load,180);}
 function load(){var current=++requestId;if(loadingStop)loadingStop();loadingStop=$.blueTableSkeleton.begin($body,{directory:true,rows:10,widths:[45,80,55,80,50,60,80,75,55,45,55,45,55]});$('#paymentClearanceReload').prop('disabled',true);
  $.ajax({url:config.dataRoute,type:'GET',dataType:'json',data:query()}).done(function(response){if(current!==requestId)return;rows=Array.isArray(response.data)?response.data:[];updateCards(response.cards||{});
   Object.keys(choiceKeys).forEach(function(k){if(!choices[k])choices[k]=$.financeVoucherComponents.choiceValues(rows,function(row){return textAt(row,k);});});
   if(activeChoices.length){activeChoices.forEach(function(k){if(!choices[k])choices[k]=[];});}
   if(loadingStop){loadingStop();loadingStop=null;}render();
  }).fail(function(xhr){if(current!==requestId)return;if(loadingStop){loadingStop();loadingStop=null;}$.blueUiFeedback.failure($(),xhr,'Unable to load Payment Clearance records.');}).always(function(){if(current===requestId)$('#paymentClearanceReload').prop('disabled',false);});
 }
 function close(){filter.close();active=-1;}
 $headers.each(function(i){var $header=$(this),label=$.trim($header.find('span').text()),kind=$.financeVoucherComponents.filterKind(label,$header.attr('data-filter'));if(kind==='none')return;var $button=$header.find('.bm-account-col').first();
  $button.on('click',function(event){event.stopPropagation();if(active===i){close();return;}active=i;filter.setTitle(label);var key=fields[i];
   if(kind==='choices'){var values=choices[key]||[];filter.choices(values,selected[key]||values,function(next){selected[key]=next;activeChoices=Object.keys(selected);page=1;request();});}
   else if(kind==='date')filter.dates(dates[key]||{},function(part,val){dates[key]=dates[key]||{};dates[key][part]=val;page=1;request();});
   else filter.search(search[key]||'',function(term){term=key==='amount'?term.replace(/,/g,''):term;if(term)search[key]=term;else delete search[key];page=1;request();},'Search '+label.toLowerCase()+'...');filter.position($button);
  });
 });
 filter.$sort.on('click','button',function(){if(active<0)return;sort=active;descending=$(this).attr('data-direction')==='desc';close();page=1;render();});
 filter.$clear.on('click',function(){if(active<0)return;var key=fields[active];delete selected[key];delete dates[key];delete search[key];activeChoices=Object.keys(selected);close();page=1;load();});
 $(document).on('click'+namespace,function(event){if(!$(event.target).closest(filter.$popup).length)close();}).on('keydown'+namespace,function(event){if(event.key==='Escape')close();});
 $size.on('change',function(){size=Math.max(1,Number($(this).val())||25);page=1;render();});
 $('#paymentClearanceReset').on('click',function(){selected={};dates={};search={};activeChoices=[];sort=0;descending=true;page=1;size=25;$size.val('25');close();load();});
 $('#paymentClearanceReload').on('click',load);load();return {reload:load};
}
$.bluePaymentClearanceDirectory={mount:mount};
})(jQuery);
