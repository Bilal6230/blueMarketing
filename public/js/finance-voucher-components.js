/* Canonical Finance Voucher UI primitives.
 * Single renderer for shared popup chrome and DataTables pagination.
 * Data adapters retain their own read-only query and permission logic.
 * Never creates/posts/updates financial records.
 */
(function($){
'use strict';
if(!$||$.financeVoucherComponents)return;
// Semantic defaults only; explicit column configuration always wins.
function filterKind(label,override){
 var explicit=String(override||'').trim().toLowerCase();
 if(['choices','text','date','none'].includes(explicit))return explicit;
 var key=String(label||'').toLowerCase().replace(/[_-]+/g,' ').replace(/\s+/g,' ').trim();
 if(/^(actions?|avatar|photo|image)$/.test(key))return 'none';
 if(/^(date|created|updated|created at|updated at|project dates)$/.test(key)||/\bdate(s)?$/.test(key))return 'date';
 if(/^(name|customer|dealer|plot|bank|status|type|transaction type|project|sector|area|account|role|permission|category|operation|evidence|reconciliation|department|designation|direction|payment type|payment method|voucher type|voucher status|head|subhead|sub head|head account|sub head account|subhead account|head accounts|sub head accounts|subhead accounts|road|road size|sold|facing|front facing|corner|main account|party account|joint account|assigned to|assigned user|created by|updated by|approved by|received from|sending bank|receiving bank|source bank|destination bank|account type|plot type|lead source|source|priority|gender|employee|staff|user|contractor|labour|site|item|unit|customer name|dealer name|dealer name \/ agency|permanent account|crm account|plot no\.?|plot number|bank name|project name|sector name|area name|account name|employee name|staff name|user name|party name|party|is active)$/.test(key))return 'choices';
 return 'text';
}
function choiceValues(rows,read){
 return Array.from(new Set(rows.map(function(row){return String(read(row)??'');}))).sort(function(a,b){return a.localeCompare(b,undefined,{numeric:true,sensitivity:'base'});});
}
function matchesFilter(value,selected){
 value=String(value??'');
 return Array.isArray(selected)?selected.includes(value):value.toLowerCase().includes(String(selected??'').toLowerCase());
}
function createFilter(options){
 var kind=options.kind==='datatable'?'fvd':'bm';
 var isData=kind==='fvd';
 var popClass=isData?'fvd-data-popover':'bm-heading-column-popover';
 var titleClass=isData?'fvd-pop-title':'bm-heading-column-title';
 var controlClass=isData?'fvd-pop-filter':'bm-heading-column-control';
 var actionsClass=isData?'fvd-pop-actions':'bm-heading-column-actions';
 var $popup=$('<div>',{'class':popClass+' fvc-filter-popover','role':'dialog','aria-label':'Voucher column filter'}).hide();
 var $title=$('<strong>',{'class':titleClass+' fvc-filter-title'});
 var $sort=$('<div>',{'class':'fvc-sort-options fvd-sort-options'});
 function sortButton(direction,label){
  var buttonClass=isData?(direction==='asc'?'fvd-sort-asc':'fvd-sort-desc'):(direction==='asc'?'bm-col-asc':'bm-col-desc');
  return $('<button>',{type:'button','class':buttonClass+' fvc-sort-button','data-direction':direction})
    .append($('<i>',{'class':direction==='asc'?'fas fa-sort-amount-down-alt mr-2':'fas fa-sort-amount-up-alt mr-2','aria-hidden':'true'}))
    .append($('<span>',{text:label}));
 }
 $sort.append(sortButton('asc','Sort A to Z / Small to Large'),sortButton('desc','Sort Z to A / Large to Small'));
 var $control=$('<div>',{'class':controlClass+' fvc-filter-control'});
 var $actions=$('<div>',{'class':actionsClass+' fvc-filter-actions'});
 var $clear=$('<button>',{type:'button','class':(isData?'fvd-clear':'bm-col-clear')+' fvc-clear btn btn-sm btn-light',text:'Clear'});
 $actions.append($clear);
 $popup.append($title,$sort,$control,$actions).css('--fvd-pop-accent',options.accent||'#087cfa');
 $('body').append($popup);
 var remoteCleanup=null;
 function close(){if(remoteCleanup){remoteCleanup();remoteCleanup=null;}$popup.hide().removeClass('fvc-open');}
 function position($anchor){
  var offset=$anchor.offset(),h=$popup.outerHeight()||250,w=$popup.outerWidth()||288;
  // CR anchors its Excel menu at the column's LEFT edge, not at the
  // far-right caret (which makes CV menus overlap the next column).
  var $column=$anchor.closest('th'),columnOffset=$column.length?$column.offset():offset;
  var left=Math.max(8,Math.min(columnOffset.left-$(window).scrollLeft(),$(window).width()-w-8));
  var below=offset.top-$(window).scrollTop()+$anchor.outerHeight()+3;
  var top=below+h<=$(window).height()-8?below:Math.max(8,offset.top-$(window).scrollTop()-h-3);
  $popup.css({top:top+'px',left:left+'px'}).show().addClass('fvc-open');
 }
 function dates(values,onChange){
  $control.empty();
  $.each([['From Date','from'],['To Date','to']],function(_,part){
   var $label=$('<label>',{'class':'fvc-date-label fvd-date-range-label',text:part[0]});
   var $input=$('<input>',{type:'date','class':'form-control form-control-sm fvc-date-input fvd-date-control'})
     .val((values||{})[part[1]]||'');
   $input.on('change',function(){onChange(part[1],$(this).val());});
   $control.append($label.append($input));
  });
 }
 function search(value,onChange,placeholder){
  $control.empty();
  var $input=$('<input>',{type:'search','class':'form-control form-control-sm fvc-search-input bm-heading-column-input fvd-search-input',
   placeholder:placeholder||'Search values...',value:value||''});
  $input.on('input',function(){onChange($(this).val());});
  $control.append($input);
 }
 function choices(values,selected,onChange){
  var items=(values||[]).map(String),draft=new Set((selected||items).map(String));
  $control.empty();
  var $search=$('<input>',{type:'search','class':'form-control form-control-sm fvc-choices-search',placeholder:'Search values...'});
  var $list=$('<div>',{'class':'fvc-choices-list'});
  function render(){
   var query=String($search.val()||'').toLowerCase();
   var shown=items.filter(function(value){return value.toLowerCase().includes(query);});
   var scrollTop=$list.scrollTop();
   $list.empty();
   var $all=$('<label>',{'class':'fvc-choice'})
     .append($('<input>',{type:'checkbox','class':'fvc-check-all',checked:shown.length>0&&shown.every(v=>draft.has(v))}))
     .append($('<span>',{text:'(Select / unselect all results)'}));
   $all.find('input').prop('indeterminate',shown.some(v=>draft.has(v))&&!shown.every(v=>draft.has(v)));
   $list.append($all);
   shown.forEach(function(value){
    $list.append($('<label>',{'class':'fvc-choice'})
     .append($('<input>',{type:'checkbox','class':'fvc-check-item',value:value,checked:draft.has(value)}))
     .append($('<span>',{text:value||'(Blank)'})));
   });
   $list.scrollTop(scrollTop);
  }
  $search.on('input',render);
  $list.on('click',function(event){event.stopPropagation();});
  $list.on('change','.fvc-check-all',function(){
   var query=String($search.val()||'').toLowerCase(),checked=$(this).is(':checked');
   items.filter(v=>v.toLowerCase().includes(query)).forEach(v=>{if(checked)draft.add(v);else draft.delete(v);});
   render();onChange([...draft]);
  }).on('change','.fvc-check-item',function(){
   if($(this).is(':checked'))draft.add($(this).val());else draft.delete($(this).val());render();onChange([...draft]);
  });
  $control.append($search,$list);render();
 }
 // Optional server-backed mode: same checkbox classes and popup layout, bounded option pages.
 function remoteChoices(selection,fetchPage,onChange){
  if(remoteCleanup)remoteCleanup();
  var exclude=!!selection.exclude,draft=new Set(selection.values||[]),items=[],page=1,more=false,request=null,timer=null,serial=0;
  $control.empty();
  var $search=$('<input>',{type:'search','class':'form-control form-control-sm fvc-choices-search',placeholder:'Search values...'});
  var $list=$('<div>',{'class':'fvc-choices-list'}),$message=$('<small>',{'class':'text-muted'}),$next=$('<button>',{type:'button','class':'btn btn-sm btn-light',text:'More results'}).hide();
  var $all=$('<label>',{'class':'fvc-choice'}).append($('<input>',{type:'checkbox','class':'fvc-check-all'}),$('<span>',{text:'(Select / unselect all values)'}));
  function checked(value){return exclude?!draft.has(value):draft.has(value);}
  function draw(){
   $list.empty();
   $all.find('input').prop('checked',exclude&&!draft.size).prop('indeterminate',draft.size>0);
   $list.append($all);
   items.forEach(function(value){
    $list.append($('<label>',{'class':'fvc-choice'}).append($('<input>',{type:'checkbox','class':'fvc-check-item',value:value,checked:checked(value)}),$('<span>',{text:value||'(Blank)'})));
   });
   $next.toggle(more);$message.text(draft.size?(exclude?'Excluded: ':'Selected: ')+draft.size:'');
  }
  function load(reset){
   var id=++serial;if(request)request.abort();
   if(reset){items=[];page=1;more=false;draw();}
   $message.text('Loading values...');
   request=fetchPage(String($search.val()||''),page);
   request.done(function(result){
    if(id!==serial)return;
    if(!Array.isArray(result.values)){$message.text('Unable to load values.');return;}
    items=Array.from(new Set(items.concat(result.values.map(String))));more=!!result.more;draw();
   }).fail(function(xhr,status){if(id===serial&&status!=='abort')$message.text('Unable to load values. Try again.');});
  }
  function emit(){
   // Compact include/exclude lists avoid oversized GET requests for thousands of names.
   var next={exclude:exclude,values:Array.from(draft)};
   if(next.values.length>60||encodeURIComponent(JSON.stringify(next)).length>2200){
    $message.text('Too many individual selections. Clear or narrow your selection.');return false;
   }
   onChange(next);return true;
  }
  $list.on('click',function(e){e.stopPropagation();});
  $list.on('change','.fvc-check-all',function(){exclude=$(this).is(':checked');draft.clear();draw();emit();});
  $list.on('change','.fvc-check-item',function(){
   var value=$(this).val(),previous=new Set(draft);
   if($(this).is(':checked')===exclude)draft.delete(value);else draft.add(value);
   if(!emit()){draft=previous;$(this).prop('checked',checked(value));return;}draw();
  });
  $search.on('input',function(){clearTimeout(timer);timer=setTimeout(function(){load(true);},250);});
  $next.on('click',function(){if(!more)return;page++;load(false);});
  $control.append($search,$list,$next,$message);draw();load(true);
  remoteCleanup=function(){serial++;clearTimeout(timer);if(request)request.abort();};
 }
 return {$popup,$control,$title,$sort,$clear,close,position,dates,search,choices,remoteChoices,
  setTitle:function(title){$title.text(title);}};
}
function attachDataTablePager(selector){
 if(!$.fn.DataTable||!$.blueVoucherPagination)return;
 var $table=$(selector);
 if(!$table.length||!$.fn.DataTable.isDataTable($table))return;
 if($table.data('fvc-pager'))return;
 var api=$table.DataTable(),$wrap=$table.closest('.dataTables_wrapper');
 // Resolve the actual voucher card, NOT the DataTables footer row.
 // An empty Extra Charge table can have a very short DataTables wrapper,
 // while its parent card still occupies the full viewport.
 var $host=$table.closest('.bm-voucher-table-card,.jv-card,.custom_card');
 if(!$wrap.length||!$host.length)return;
 var $native=$wrap.find('.dataTables_paginate').first();
 var $info=$wrap.find('.dataTables_info').first();
 if(!$native.length)return;
 var $oldFooter=$native.closest('.jv-footer,.row,.d-flex');
 // DataTables retains references to its paging controls internally.
 // Detach (not just .hide()) the controls, preventing page-specific
 // display:flex!important styles from making duplicate buttons visible.
 $native.detach();
 $info.detach();
 if($oldFooter.length && !$oldFooter.children().find(':input,button,a').length &&
    !$oldFooter.children().filter('table,.dataTables_length,.dataTables_filter').length){
  $oldFooter.remove();
 }
 var $footer=$host.children('.fvc-pagination-footer').first();
 if(!$footer.length){
  $footer=$('<div>',{'class':'fvc-pagination-footer','role':'navigation','aria-label':'Voucher pagination'});
  $host.append($footer);
 }
 $host.addClass('fvc-pagination-host');
 $footer.empty();
 var $summary=$('<div>',{'class':'fvc-pagination-info'});
 var $pageSize=$('<label>',{'class':'fvc-page-size'}).append($('<span>',{text:'Rows'}));
 var $sizeSelect=$('<select>',{'class':'form-control form-control-sm','aria-label':'Rows per page'});
 [10,25,50,100].forEach(function(size){$sizeSelect.append($('<option>',{value:size,text:size}));});
 $pageSize.append($sizeSelect);
 var $nav=$('<nav>',{'class':'fvc-pagination dv-pagination','aria-label':'Voucher pages'});
 $footer.append($summary,$pageSize,$nav);
 $table.data('fvc-pager',true);
 $sizeSelect.val(api.page.len());
 $sizeSelect.on('change.fvcPageSize',function(){api.page.len(Number($(this).val())||25).draw();});
 function render(){
  var info=api.page.info();if(!info)return;
  $sizeSelect.val(info.length);
  $.blueVoucherPagination.render({container:$nav,summary:$summary,
   total:info.recordsDisplay,allTotal:info.recordsTotal,
   length:info.length,start:info.start,
   buttonClass:'dv-page-btn fvc-page-btn',
   onPage:function(start){
    var length=Math.max(1,Number(api.page.len())||info.length||25);
    api.page(Math.floor(start/length)).draw('page');
   }});
 }
 $table.on('draw.dt.fvcPaginator length.dt.fvcPaginator',render);
 render();
}
function attachDataTableScroll(selector){
 var $table=$(selector),$wrapper=$table.closest('.dataTables_wrapper');
 if(!$wrapper.length)return;
 if($table.parent().is('.fvd-datatable-scroll,.table-responsive')){
  $table.parent().addClass('fvd-datatable-scroll');
 }else{
  $table.wrap('<div class="fvd-datatable-scroll"></div>');
 }
 $wrapper.addClass('fvd-datatable-wrapper');
}
function attachDataTableHeadingFilters(selector,options){
 var $table=$(selector),settings=options||{};
 if(!$table.length||!$.fn.DataTable||!$.fn.DataTable.isDataTable($table)||$table.data('fvc-heading-filters'))return;
 var api=$table.DataTable(),tableNode=$table[0],filters=[];
 if(settings.scroll)attachDataTableScroll($table);
 function cellText(row,column){var node=api.cell(row,column).node();return node?$.trim($(node).text()):'';}
 function dateValue(value){
  var match=String(value||'').match(/^(\d{1,2})[./-](\d{1,2})[./-](\d{2,4})$/);
  if(match){var year=Number(match[3]);if(year<100)year+=2000;return new Date(year,Number(match[2])-1,Number(match[1])).getTime();}
  var parsed=Date.parse(value);return Number.isNaN(parsed)?null:parsed;
 }
 function matchesDate(value,state){
  var stamp=dateValue(value);if(stamp===null)return false;
  var from=state.from?dateValue(state.from):null,to=state.to?dateValue(state.to):null;
  if(from!==null&&stamp<from)return false;if(to!==null&&stamp>to+86399999)return false;return true;
 }
 function apply(){
  filters.forEach(function(filter){
   if(filter.kind==='choices'){
    var all=filter.values.length>0&&filter.state.selected.length===filter.values.length;
    var expression=all?'':filter.state.selected.length?'^(?:'+filter.state.selected.map(function(value){return String(value).replace(/[.*+?^${}()|[\]\\]/g,'\\$&');}).join('|')+')$':'a^';
    api.column(filter.index).search(expression,true,false);
   }else if(filter.kind==='text')api.column(filter.index).search(filter.state.text||'');
   else api.column(filter.index).search('');
  });
  api.draw(false);
 }
 var dateSearch=function(dtSettings,data,dataIndex){
  if(dtSettings.nTable!==tableNode)return true;
  return filters.every(function(filter){return filter.kind!=='date'||(!filter.state.from&&!filter.state.to)||matchesDate(cellText(dataIndex,filter.index),filter.state);});
 };
 $.fn.dataTable.ext.search.push(dateSearch);
 $table.find('thead tr:first th').each(function(index){
  var $th=$(this),label=$.trim($th.clone().children().remove().end().text()),kind=settings.kinds&&settings.kinds[index]||$.financeVoucherComponents.filterKind(label,$th.attr('data-filter'));
  if(kind==='none')return;
  var values=$.financeVoucherComponents.choiceValues(api.column(index,{search:'none',page:'all'}).nodes().toArray().map(function(node){return $.trim($(node).text());}),function(value){return value;});
  var state={selected:values.slice(),text:'',from:'',to:''},filter=$.financeVoucherComponents.createFilter({kind:'heading',accent:settings.accent||'#087cfa'});
  filter.setTitle(label+' Filter');filter.$popup.attr('aria-label',label+' column filter');
  var $trigger=$('<button>',{type:'button','class':'fvd-column-trigger btn btn-sm','aria-label':'Filter and sort '+label})
   .append($('<i>',{'class':'fas fa-caret-down','aria-hidden':'true'}));
  $th.append($trigger).attr('data-fvc-filter-kind',kind);
  if(kind==='choices')filter.choices(values,state.selected,function(selected){state.selected=selected;apply();});
  else if(kind==='date')filter.dates(state,function(key,value){state[key]=value;apply();});
  else filter.search('',function(value){state.text=value;apply();},'Search this column...');
  $trigger.on('click.fvcHeadingFilter',function(event){event.stopPropagation();if(filter.$popup.hasClass('fvc-open'))filter.close();else filter.position($trigger);});
  filter.$popup.on('click.fvcHeadingFilter',function(event){event.stopPropagation();});
  filter.$sort.on('click.fvcHeadingFilter','.fvc-sort-button',function(){api.order([index,$(this).data('direction')]).draw();filter.close();});
  filter.$clear.on('click.fvcHeadingFilter',function(){state.selected=values.slice();state.text='';state.from='';state.to='';if(kind==='choices')filter.choices(values,state.selected,function(selected){state.selected=selected;apply();});else if(kind==='date')filter.dates(state,function(key,value){state[key]=value;apply();});else filter.search('',function(value){state.text=value;apply();});api.column(index).search('');apply();filter.close();});
  filters.push({index:index,kind:kind,state:state,values:values,filter:filter});
 });
 $table.data('fvc-heading-filters',filters).data('fvc-heading-search',dateSearch);
 $(document).on('click.fvcHeadingFilter'+tableNode.id,function(event){if(!$(event.target).closest('.fvc-filter-popover,.fvd-column-trigger').length)filters.forEach(function(item){item.filter.close();});});
}
$.financeVoucherComponents={createFilter,filterKind,choiceValues,matchesFilter,attachDataTablePager,attachDataTableHeadingFilters,attachDataTableScroll,
 destroyDataTableHeadingFilters:function(selector){var $table=$(selector),filters=$table.data('fvc-heading-filters')||[],search=$table.data('fvc-heading-search'),list=$.fn.dataTable.ext.search,index=list.indexOf(search);if(index>=0)list.splice(index,1);filters.forEach(function(item){item.filter.$popup.remove();});$(document).off('.fvcHeadingFilter'+$table.attr('id'));$table.removeData('fvc-heading-filters fvc-heading-search');},
 resetDataTableHeadingFilters:function(selector){var filters=$(selector).data('fvc-heading-filters')||[];filters.forEach(function(item){item.filter.$clear.trigger('click');});},
 attachAllPagers:function(){
  ['#jv-directory','#journalTable','#bmDraftTable','#example1'].forEach(attachDataTablePager);
 }};
$(function(){
 $.financeVoucherComponents.attachAllPagers();
 $(document).on('init.dt.fvcPaginator',function(event,settings){
  if(!settings||!settings.nTable)return;
  var id='#'+settings.nTable.id;
  if(['#jv-directory','#journalTable','#bmDraftTable','#example1'].includes(id)){
   // DataTables may initialize after this script depending on the page.
   $.financeVoucherComponents.attachDataTablePager(id);
  }
 });
});
})(jQuery);
