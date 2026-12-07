/* Canonical table-body skeleton. No request or mutation interception. */
(function($){
'use strict';
if(!$||$.blueTableSkeleton)return;
function rows(opts){
 var p=$.extend({rows:10,columns:8,tone:'neutral',widths:[],directory:false},opts||{});
 var n=Math.min(30,Math.max(1,parseInt(p.rows,10)||10)),cols=Math.max(1,parseInt(p.columns,10)||8);
 var tone=$.inArray(p.tone,['credit','debit'])!==-1?p.tone:'neutral',$rows=$();
 for(var i=0;i<n;i++){
  var $tr=$('<tr>').addClass('bm-skeleton-row bm-skeleton-'+tone+(p.directory?' bm-cell-skeleton-row':'')).attr('aria-hidden','true');
  for(var j=0;j<cols;j++){
   var width=Number(p.widths[j])||[68,62,79,87,58,65,91,70][j%8];
   var $cell=$('<td>').append($('<span>').addClass('bm-skeleton-bar'+(p.directory?' bm-cell-skeleton':'')).css('width',Math.min(95,Math.max(22,width-((i+j)%3)*10))+'%'));
   if(p.hidden&&p.hidden[j])$cell.hide();
   $tr.append($cell);
  }
  $rows=$rows.add($tr);
 }
 return $rows;
}
function show(target,opts){
 var $body=$(target);if(!$body.length)return;
 $body.closest('.table-responsive').attr('aria-busy','true');$body.empty().append(rows(opts));
}
function clear(target){$(target).closest('.table-responsive').removeAttr('aria-busy');}
function begin(target,opts){
 var $body=$(target).first();if(!$body.length)return function(){};
 // Concurrent reloads share one placeholder lifecycle.
 var current=$body.data('blue-skeleton-state');
 if(!current){
  var $table=$body.closest('table'),$headers=$table.find('thead tr').last().children('th');
  current={count:0,old:$body.children().detach(),ghost:rows($.extend({rows:6,columns:$headers.length||1,directory:true,
   hidden:$headers.map(function(){return $(this).css('display')==='none';}).get()},opts||{}))};
  $body.data('blue-skeleton-state',current).append(current.ghost).attr('aria-busy','true');
 }
 current.count++;
 var done=false;
 return function(){
  if(done)return;done=true;
  if(--current.count>0)return;
  current.ghost.remove();
  if(!$body.children().length)$body.append(current.old);
  $body.removeData('blue-skeleton-state').removeAttr('aria-busy');
 };
}
$.blueTableSkeleton={rows,show,clear,begin};
})(jQuery);
