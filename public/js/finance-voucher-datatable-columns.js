/* Global finance DataTable column filter/sort adapter. Pure jQuery; same UI for CV/Extra.
 * No posting, approvals, or account state changes. */
(function($){
'use strict';
var registry={};
$.financeVoucherDataColumns={
 values:function(selector){return registry[$(selector).attr('id')]||{filters:{},dates:{from:'',to:''},sort:'',direction:''};}
};
$(function(){
 // JV and SV already implement sort inside their Excel-style column popover.
 // Remove DataTables' second, independent header-click sorter.
 $('#jv-directory thead th').off('click.DT keypress.DT');
 function init(opts){
  var $table=$(opts.table);
  if(!$table.length||!$.fn.DataTable||!$.fn.DataTable.isDataTable($table))return;
  if($table.data('fvc-filter-bound'))return;
  $table.data('fvc-filter-bound',true);
  var state={filters:{},dates:{from:'',to:''},sort:'',direction:''};
  registry[$table.attr('id')]=state;
  var api=$table.DataTable(),fields=opts.fields,active=null,filterTimer=null;
  if($.financeVoucherFeedback)$.financeVoucherFeedback.bindTableSkeleton($table);
  // One shared scroll-body pattern. Toolbar and pagination remain outside
  // the scroll viewport at their CR-equivalent top/bottom positions.
  $.financeVoucherComponents.attachDataTableScroll($table);
  // Remove DataTables header-click sorting. The same sorting stays available
  // exclusively inside the canonical heading filter popover.
  $table.find('thead tr:first th').off('click.DT keypress.DT');
  // Shared CR-style filter popup: same markup as Cheque / Online.
  var widget=$.financeVoucherComponents.createFilter({kind:'datatable',
    accent:$table.closest('.bm-voucher-directory').css('--fvd-accent')||
      (opts.id==='Extra'?'#7145bd':'#087cfa')});
  var $popover=widget.$popup;
  function refresh(){
    api.ajax.reload(null,true);
    $table.find('.fvd-column-trigger').each(function(){
      var key=$(this).data('fvd-column');
      $(this).toggleClass('bm-column-active',!!state.filters[key]||state.sort===key||(key==='date'&&(state.dates.from||state.dates.to)));
    });
  }
  // CR-approved behavior: date changes update directly, text search is
  // debounced. No independent Apply button or second popup workflow.
  function scheduleRefresh(){
    clearTimeout(filterTimer);
    filterTimer=setTimeout(function(){refresh();},300);
  }
  function close(){
    widget.close();$table.find('.fvd-column-trigger').attr('aria-expanded','false');active=null;
  }
  $.each(fields,function(index,key){
    var $th=$table.find('thead tr:first th').eq(Number(index));
    if(!$th.length)return;
    var $trigger=$('<button>',{type:'button','class':'fvd-column-trigger',
      'aria-label':'Filter or sort '+$.trim($th.text()),'aria-haspopup':'dialog','aria-expanded':'false'})
     .append($('<i>',{'class':'fas fa-caret-down'}));
    $th.append($trigger);
    $trigger.on('click',function(event){
      event.preventDefault();event.stopPropagation();
      if(active===Number(index)){close();return;}
      close();active=Number(index);
      widget.setTitle($.trim($th.clone().children('button').remove().end().text()));
      var $body=$popover.find('.fvd-pop-filter').empty();
      if(key==='date'){
        widget.dates(state.dates,function(field,value){
          // Match CR: reject an inverted range before altering query state.
          var next=$.extend({},state.dates);
          next[field]=value;
          if(next.from&&next.to&&next.from>next.to){
            $body.find('input[type="date"]').addClass('is-invalid');return;
          }
          state.dates=next;
          $body.find('input[type="date"]').removeClass('is-invalid');
          scheduleRefresh();
        });
      }else{
        widget.search(state.filters[key],function(value){
          var term=$.trim(value);
          if(term)state.filters[key]=term;
          else delete state.filters[key];
          scheduleRefresh();
        },'Search '+$.trim($th.text()));
        $body.find('input').attr('maxlength',100);
        if(['total_debit','id'].includes(key))$body.find('input').attr({type:'number',min:0,step:key==='id'?1:0.01});
      }
      widget.position($trigger);
      $trigger.attr('aria-expanded','true');$body.find('input:first').trigger('focus');
    });
  });
  function sort(dir){
    if(active===null)return;
    state.sort=fields[active];state.direction=dir;
    clearTimeout(filterTimer);refresh();close();
  }
  $popover.find('.fvd-sort-asc').on('click',function(){sort('asc');});
  $popover.find('.fvd-sort-desc').on('click',function(){sort('desc');});
  $popover.find('.fvd-clear').on('click',function(){
    if(active===null)return;
    var field=fields[active];delete state.filters[field];
    if(field==='date'){state.dates.from='';state.dates.to='';}
    if(state.sort===field){state.sort='';state.direction='';}
    clearTimeout(filterTimer);refresh();close();
  });
  var $reset=$('<button>',{type:'button','class':'btn btn-sm btn-outline-secondary',text:'Reset Filters'});
  $reset.on('click',function(){
    state.filters={};state.dates={from:'',to:''};state.sort='';state.direction='';
    clearTimeout(filterTimer);close();refresh();
  });
  $table.closest('.bm-voucher-table-card').children('.fvc-pagination-footer').append($reset);
  $(document).on('pointerdown.fvd'+opts.id,function(e){
    if(!$(e.target).closest($popover).length&&!$(e.target).closest($table.find('.fvd-column-trigger')).length)close();
  }).on('keydown.fvd'+opts.id,function(e){if(e.key==='Escape')close();});
 }
 var configurations=[
  {id:'CV',table:'.cv-directory #journalTable',fields:{
   0:'id',1:'voucher_number',2:'reference',3:'date',4:'description',5:'total_debit'}}
 ];
 $.each(configurations,function(_,configuration){init(configuration);});
 $(document).on('init.dt.fvcFilter',function(_,settings){
  if(!settings||!settings.nTable)return;
  $.each(configurations,function(_,configuration){
   if($(settings.nTable).is(configuration.table)){
    // Let DataTables finish its own initialization before adding controls.
    setTimeout(function(){init(configuration);},0);
   }
  });
 });
});
})(jQuery);
