(function($){
'use strict';
if(!$)return;
$.mountDealerHistory=function($root,load){
 var $work=$root.find('.bm-history-workspace'),$footer=$work.find('.bm-history-footer');
 if(!$footer.length)return;
 var state=$work.data('history-filters')||{},base=$work.attr('data-history-url'),tab=$work.attr('data-history-tab');
 state.tab=tab;state.column_filters=state.column_filters||{};
 var widget=$.financeVoucherComponents&&$.financeVoucherComponents.createFilter
   ?$.financeVoucherComponents.createFilter({kind:'heading',accent:'#2563eb'}):null;
 var active=null,$button=null,timer=null;
 function close(){
   if(widget)widget.close();
   if($button)$button.attr('aria-expanded','false');
   active=null;$button=null;
 }
 function navigate(page){
   clearTimeout(timer);close();state.page=page||1;
   if(widget)widget.$popup.remove();
   load(base+'?'+$.param(state));
 }
 function changed(){clearTimeout(timer);timer=setTimeout(function(){navigate(1);},650);}
 $work.on('click','.bm-history-col',function(e){
   e.preventDefault();e.stopPropagation();
   if(!widget)return;
   var $btn=$(this),key=$btn.attr('data-column'),label=$btn.attr('data-label');
   if(active===key){close();return;}
   close();active=key;$button=$btn;$btn.attr('aria-expanded','true');widget.setTitle(label);
   if(key==='date'||key==='created_at'){
     widget.dates({from:state.from||'',to:state.to||''},function(which,value){state[which]=value;changed();});
   }else if(key==='status'){
     var $select=$('<select>',{class:'form-control form-control-sm','aria-label':'Filter payment status'});
     $.each(['','posted','pending','held','rejected','released','voided'],function(_,v){
       $select.append($('<option>',{value:v,text:v?v.charAt(0).toUpperCase()+v.slice(1):'All statuses'}));
     });
     $select.val(state.payment_status||'').on('change',function(){state.payment_status=this.value;delete state.column_filters.status;navigate(1);});
     widget.$control.empty().append($select);
   }else{
     widget.search(state.column_filters[key]||'',function(value){state.column_filters[key]=value;changed();},'Search '+label+'...');
   }
   widget.position($btn);widget.$control.find('input,select').first().trigger('focus');
 });
 if(widget){
   $(document).off('.dealerHistoryFilter').on('click.dealerHistoryFilter',function(e){
     if(!$(e.target).closest(widget.$popup).length&&!$(e.target).closest('.bm-history-col').length)close();
   }).on('keydown.dealerHistoryFilter',function(e){if(e.key==='Escape')close();});
   widget.$popup.find('.bm-col-asc,.bm-col-desc').on('click',function(){
     if(!active)return;state.sort=active;state.direction=$(this).hasClass('bm-col-desc')?'desc':'asc';navigate(1);
   });
   widget.$popup.find('.bm-col-clear').on('click',function(){
     if(!active)return;delete state.column_filters[active];
     if(active==='date'||active==='created_at'){delete state.from;delete state.to;}
     if(active==='status')delete state.payment_status;
     if(state.sort===active){delete state.sort;delete state.direction;}navigate(1);
   });
 }
 $work.on('change','.bm-history-size',function(){state.size=Number(this.value);navigate(1);});
 if($.blueVoucherPagination){
   var size=Number($footer.attr('data-size')),page=Number($footer.attr('data-page'));
   $.blueVoucherPagination.render({container:$footer.find('.bm-history-pages'),summary:$footer.find('.bm-history-summary'),
     total:Number($footer.attr('data-total')),length:size,start:(page-1)*size,buttonClass:'dv-page-btn',
     onPage:function(next){navigate(Math.floor(next/size)+1);}});
 }
 $root.data('dealerHistoryCleanup',function(){clearTimeout(timer);close();$(document).off('.dealerHistoryFilter');if(widget)widget.$popup.remove();});
};
})(jQuery);
