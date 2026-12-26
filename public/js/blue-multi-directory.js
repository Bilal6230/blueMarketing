/* Independent shared directory instances for multi-card screens. */
(function($){
'use strict';
var serial=0;
function mount(card,title,options){
 options=options||{};
 var $card=$(card),$table=$card.find('table').first(),$body=$table.find('tbody'),$headers=$table.find('thead th');
 var rows=[],fixed=[],filters={},dates={},sort=-1,desc=false,page=1,size=25,active=-1;
 var ns='.blueMulti'+(++serial),widget=$.financeVoucherComponents.createFilter({kind:'heading'});
 var $footer=$('<div>',{class:'bm-account-footer'}),$summary=$('<small>'),$pages=$('<div>',{class:'bm-account-pages'}),$size=$('<select>',{'aria-label':'Rows per page'}),$reset=$('<button>',{type:'button',class:'btn btn-outline-secondary btn-sm',text:'Reset filters'});
 [10,25,50,100].forEach(n=>$size.append($('<option>',{value:n,text:n,selected:n===25})));
 $footer.append($('<div>',{class:'bm-account-footer-left'}).append($summary,$size,$reset),$pages);$card.append($footer);
 function value(row,i){var $cell=$(row).children('td').eq(i);return $.trim($cell.attr('data-directory-value')??$cell.text()).replace(/\s+/g,' ');}
 function matching(){
 var out=rows.filter(row=>Object.keys(filters).every(i=>$.financeVoucherComponents.matchesFilter(value(row,i),filters[i]))&&Object.keys(dates).every(i=>{var v=value(row,i).slice(0,10),d=dates[i];return (!d.from||v>=d.from)&&(!d.to||v<=d.to);}));
 if(sort>=0)out.sort(function(a,b){
 var av=value(a,sort),bv=value(b,sort),cmp;
 if($headers.eq(sort).attr('data-sort')==='numeric'){
  var parse=v=>{var cleaned=v.replace(/^PKR\s*/i,'').replace(/[,\s]/g,'');return cleaned&&Number.isFinite(Number(cleaned))?Number(cleaned):null;};
  var an=parse(av),bn=parse(bv);if(an===null||bn===null)return an===bn?0:an===null?1:-1;
  cmp=an-bn;
 }else cmp=av.localeCompare(bv,undefined,{numeric:true,sensitivity:'base'});
 return (desc?-1:1)*cmp;
 });
 return out;
 }
 var exports=options.exports===false?null:$.blueModernDirectoryTools.mount({card:$card,table:$table,title:title,strictReport:true,getRows:()=>matching().map(row=>$(row).children('td').map(function(i){return value(row,i);}).get())});
 function close(){widget.close();active=-1;}
 function render(){
 var list=matching();page=Math.max(1,Math.min(page,Math.ceil(list.length/size)||1));var start=(page-1)*size;
 $body.children().detach();
 var shown=list.slice(start,start+size);
 if(options.retainRows){var visible=new Set(shown);$(rows).hide();$(shown).show();$body.append(shown,rows.filter(row=>!visible.has(row)));}
 else if(shown.length)$body.append($(shown).show());
 if(!shown.length)$body.append($('<tr>',{class:'bm-directory-empty'}).append($('<td>',{colspan:$headers.length,class:'text-center text-muted',text:options.emptyText||'No matching records'})));
 if(options.fixedRows)$body.append($(fixed).show());
 if(options.markState)$headers.each(function(i){var selected=Object.prototype.hasOwnProperty.call(filters,i)||Object.values(dates[i]||{}).some(Boolean);$(this).children('.bm-account-col').toggleClass('is-filtered',selected);$(this).attr('aria-sort',sort===i?(desc?'descending':'ascending'):'none');});
 if(exports)exports.refresh();$.blueVoucherPagination.render({container:$pages,summary:$summary,total:list.length,length:size,start:start,buttonClass:'dv-page-btn',onPage:n=>{page=Math.floor(n/size)+1;render();}});
 $card.trigger('blue:directory-render',[list]);if(options.onRender)options.onRender(list,filters);
 }
 function replace(fresh){var $source=$(fresh).find('tbody tr');fixed=options.fixedRows?$source.filter(function(){return $(this).children('td[colspan]').length&&!$(this).hasClass('bm-directory-empty');}).detach().toArray():[];rows=$source.filter(function(){return $(this).children('td').length===$headers.length&&!$(this).is('.bm-cell-skeleton-row,.bm-skeleton-row,.bm-directory-empty');}).detach().toArray();close();render();}
 $headers.each(function(i){var $h=$(this),label=$.trim($h.text()),kind=$.financeVoucherComponents.filterKind(label,$h.attr('data-filter'));if(kind==='none')return;
 var $b=$('<button>',{type:'button',class:'bm-account-col','aria-label':'Filter '+label}).append($('<i>',{class:'fas fa-caret-down'}));$h.append($b);
 $b.on('click',function(e){e.stopPropagation();if(active===i){close();return;}active=i;widget.setTitle(label);
 if(options.serverFilter&&$h.attr('data-server-filter')){close();options.serverFilter($h.attr('data-server-filter'),$b);return;}
 if(kind==='choices'){var values=$.financeVoucherComponents.choiceValues(rows,r=>value(r,i));if(options.choiceValues)values=$.financeVoucherComponents.choiceValues(values.concat(options.choiceValues(i)||[]),v=>v);var selected=Array.isArray(filters[i])?filters[i]:values;values=$.financeVoucherComponents.choiceValues(values.concat(selected),v=>v);widget.choices(values,selected,next=>{if(next.length===values.length&&!((options.explicitChoices||[]).includes(i)))delete filters[i];else filters[i]=next;page=1;render();});}
 else if(kind==='date')widget.dates(dates[i]||{},(key,v)=>{dates[i]=dates[i]||{};dates[i][key]=v;page=1;render();});
 else widget.search(filters[i]||'',v=>{if(v)filters[i]=v;else delete filters[i];page=1;render();});
 widget.position($b);});
 });
 widget.$sort.on('click','button',function(){if(active<0)return;sort=active;desc=$(this).attr('data-direction')==='desc';close();page=1;render();});
 widget.$clear.on('click',function(){if(active<0)return;delete filters[active];delete dates[active];if(sort===active)sort=-1;close();page=1;render();});
 $(document).on('click'+ns,function(e){if(!$(e.target).closest(widget.$popup).length)close();}).on('keydown'+ns,e=>{if(e.key==='Escape')close();});
 $size.on('change',function(){size=Number(this.value);page=1;render();});$reset.on('click',()=>{filters={};dates={};sort=-1;page=1;size=25;$size.val('25');close();render();});
 function applyExactChoices(requested){
  var next={};
  for(var key of Object.keys(requested)){
   var index=Number(key),term=String(requested[key]).trim().toLowerCase();
   if(!Number.isInteger(index)||index<0||index>=$headers.length||!term)return false;
   var matchingValues=$.financeVoucherComponents.choiceValues(rows,row=>value(row,index)).filter(v=>v.toLowerCase()===term);
   if(matchingValues.length!==1)return false;
   next[index]=matchingValues;
  }
  filters=next;dates={};sort=-1;desc=false;page=1;close();render();return true;
 }
 replace($card);return {replace:replace,allRows:()=>rows.slice(),matchingRows:matching,render:render,applyExactChoices:applyExactChoices};
}
$.blueMultiDirectory={mount:mount};
})(jQuery);
