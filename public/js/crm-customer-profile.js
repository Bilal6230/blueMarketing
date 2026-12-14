(function($){
'use strict';
$(function(){
 const $modal=$('#crm-customer-profile'),$content=$modal.find('.crm-profile-content'),$summary=$modal.find('.crm-profile-summary');
 let id=null,tab='overview',page=1,sequence=0,xhr=null,length=25,filters={},sort='',dir='asc',timer=null,grid=null,active=null;
 const base=window.location.pathname.replace(/\/$/,'');
 const labels={id:'Record ID',lead_id:'Lead ID',customer_id:'Customer ID',created_at:'Date',actor:'Employee',comment:'Activity',phone:'Phone',name:'Name',email:'Email',business:'Business type',source:'Source',city:'City',call_status:'Call status',call_duration:'Duration',plot_id:'Plot ID',booking_date:'Booking date',total_price:'Sale amount',cancel_status:'Cancelled',received:'Verified received',outstanding:'Outstanding',state:'Verification',valid_until:'Valid until'};

 const schemas={leads:['id','name','phone','email','business','source','city','status','work_url'],activities:['id','lead_id','created_at','comment','call_status','call_duration','actor','activity_type','purpose','response','activity_at','next_action','follow_up'],purchases:['id','customer_id','plot_id','booking_date','total_price','status','cancel_status'],proposals:['id','customer_id','plot_id','revision','status','valid_until','total_price'],recovery:['id','customer_id','plot_id','sale','received','outstanding','state']};
 schemas.calls=schemas.timeline=schemas.activities;
 const choices=['name','business','source','city','status','call_status','actor','state','cancel_status','plot_id','activity_type'];
 const dates=['created_at','booking_date','valid_until','activity_at','follow_up'];
 const widget=$.financeVoucherComponents.createFilter({kind:'heading',accent:'#2563eb'});
 widget.$popup.addClass('crm-profile-filter');
 // Bootstrap modal focus trap must allow the shared popup, which is appended to body.
 $modal.on('shown.bs.modal',function(){$(document).off('focusin.bs.modal');});
 function text(v){return v===null||v===undefined||v===''?'—':String(v);}
 function fields($parent,data){
   const $grid=$('<div>',{class:'crm-profile-details'});
   $.each(data||{},function(k,v){$grid.append($('<div>').append($('<strong>').text((labels[k]||k)+': '),$('<span>').text(text(v))));});
   $parent.append($grid);
 }
 function closeFilter(){widget.close();if(active)active.button.attr('aria-expanded','false');active=null;}
 function reset(){filters={};sort='';dir='asc';length=25;closeFilter();clearTimeout(timer);}
 function params(p){return {tab:tab,page:p,length:length,sort:sort||undefined,dir:dir,filters:JSON.stringify(filters)};}
 function refresh(){clearTimeout(timer);timer=setTimeout(()=>load(tab,1),180);}
 function mount(){
   const keys=schemas[tab];if(!keys)return;
   const $card=$('<div>',{class:'bm-profile-directory'}),$wrap=$('<div>',{class:'table-responsive bm-account-table-wrap'}),$table=$('<table>',{class:'table table-bordered bm-account-table'}),$head=$('<tr>'),$body=$('<tbody>');
   keys.forEach(key=>{
     const $th=$('<th>').append($('<span>').text(key==='work_url'?'Actions':labels[key]||key.replace(/_/g,' ')));
     if(key!=='work_url'){
       const $btn=$('<button>',{type:'button',class:'bm-account-col','aria-label':'Sort or filter '+(labels[key]||key),'aria-expanded':'false'}).append($('<i>',{class:'fas fa-caret-down','aria-hidden':'true'}));
       $btn.on('click',function(e){e.stopPropagation();if(active&&active.key===key){closeFilter();return;}closeFilter();active={key,button:$btn};$btn.attr('aria-expanded','true');widget.setTitle(labels[key]||key);
         if(choices.includes(key))widget.remoteChoices(filters[key]||{exclude:true,values:[]},(search,p)=>$.ajax({url:base+'/'+id,data:{tab:tab,choice:key,search:search,choice_page:p},dataType:'json'}),next=>{if(next.exclude&&!next.values.length)delete filters[key];else filters[key]=next;refresh();});
         else if(dates.includes(key))widget.dates(filters[key]||{},(which,value)=>{filters[key]=$.extend({},filters[key],{[which]:value});refresh();});
         else widget.search(filters[key]||'',value=>{if(value)filters[key]=value;else delete filters[key];refresh();});
         widget.position($btn);widget.$control.find('input').first().trigger('focus');
       });$th.append($btn);$th.data('key',key);
     }$head.append($th);
   });
   $table.append($('<thead>').append($head),$body);$wrap.append($table);
   const $footer=$('<div>',{class:'bm-account-footer'}),$left=$('<div>',{class:'bm-account-footer-left'}),$info=$('<small>',{class:'text-muted'}),$pages=$('<div>',{class:'bm-account-pages'}),$size=$('<select>',{'aria-label':'Rows per page'});
   [10,25,50,100].forEach(n=>$size.append($('<option>',{value:n,text:n})));$size.val(length).on('change',()=>{length=Number($size.val());load(tab,1);});
   $left.append($info,$size,$('<button>',{type:'button',class:'btn btn-outline-secondary btn-sm',text:'Reset filters'}).on('click',()=>{reset();$size.val(length);load(tab,1);}));
   $footer.append($left,$pages);$card.append($wrap,$footer);$content.empty().append($card);
   grid={$body,$info,$pages,$table,keys};
   $.blueVoucherPagination.render({container:$pages,summary:$info,total:0,length,start:0,onPage:()=>{}});
 }
 widget.$popup.find('.bm-col-asc,.bm-col-desc').on('click',function(){if(!active)return;sort=active.key;dir=$(this).hasClass('bm-col-desc')?'desc':'asc';closeFilter();load(tab,1);});
 widget.$popup.find('.bm-col-clear').on('click',()=>{if(!active)return;delete filters[active.key];if(sort===active.key)sort='';closeFilter();load(tab,1);});
 $(document).on('click.crmProfile',e=>{if(!$(e.target).closest(widget.$popup).length&&!$(e.target).closest('.bm-account-col').length)closeFilter();}).on('keydown.crmProfile',e=>{if(e.key==='Escape'&&active){e.stopImmediatePropagation();closeFilter();}});
 function load(nextTab,nextPage,silent=false){
   clearTimeout(timer);const seq=++sequence;if(xhr)xhr.abort();
   if(tab!==nextTab||!grid){closeFilter();tab=nextTab;grid=null;if(schemas[tab])mount();}
   page=nextPage;
   $modal.find('.crm-profile-tab').each(function(){$(this).toggleClass('active',$(this).data('tab')===tab).attr('aria-pressed',String($(this).data('tab')===tab));});
   const current=grid;
   if(current&&!silent){$.blueTableSkeleton.show(current.$body,{directory:true,columns:current.keys.length});current.$pages.find('button').prop('disabled',true);}
   else if(!current&&!silent)$content.empty().append($('<p>',{class:'text-muted'}).text('Loading customer profile...'));
   xhr=$.ajax({url:base+'/'+id,data:params(page),dataType:'json',headers:{Accept:'application/json'}});
   return xhr.done(function(r){
     if(seq!==sequence)return;
     page=r.page;$summary.empty();$modal.find('.modal-title').text('Customer 360 — '+r.customer.name);fields($summary,r.customer);
     if(r.state!=='available'){
       closeFilter();grid=null;$content.empty();
       const states={restricted:'You do not have permission to view this section.',unavailable:'The source module is unavailable.',not_integrated:'This section is not connected yet. No history has been inferred.'};
       $content.append($('<p>',{class:'text-muted'}).text(states[r.state]||'Section unavailable.'));
     }else if(tab==='overview'){grid=null;$content.empty();fields($content,r.counts);fields($content,r.details);}
     else if(current){
       current.$body.empty();$.blueTableSkeleton.clear(current.$body);
       r.rows.forEach(row=>{const $tr=$('<tr>');current.keys.forEach(key=>{
         const $td=$('<td>');if(key==='work_url')$td.addClass('blue-actions-cell').append($('<a>',{href:row.work_url,class:'btn btn-outline-primary btn-sm','data-blue-action-label':'Open Work','data-blue-action-type':'view',text:'Open Work'}));
         else $td.toggleClass('crm-activity-cell',key==='comment').text(text(row[key]));$tr.append($td);
       });current.$body.append($tr);});
       if(!r.rows.length)current.$body.append($('<tr>').append($('<td>',{colspan:current.keys.length,class:'text-center text-muted',text:'No authorized records found.'})));
       $.blueActionMenu.enhance(current.$body.find('.blue-actions-cell'));
       current.$table.find('th').each(function(){const key=$(this).data('key');$(this).find('button').toggleClass('is-filtered',!!filters[key]||sort===key);});
       $.blueVoucherPagination.render({container:current.$pages,summary:current.$info,total:r.total,length,start:(page-1)*length,onPage:(_,p)=>load(tab,p)});
     }
   }).fail(function(request,status){if(seq!==sequence||status==='abort'||silent)return;closeFilter();grid=null;$content.empty().append($('<p>',{class:'text-danger'}).text('Customer profile could not be loaded.'));if($.blueUiFeedback)$.blueUiFeedback.failure($modal,request,'Customer profile could not be loaded.');});
 }
 $(document).on('click','.crm-profile-open',function(){id=$(this).data('id');reset();grid=null;$summary.empty();$modal.find('.modal-title').text('Customer 360');$modal.modal('show');load('overview',1);});
 $modal.on('click','.crm-profile-tab',function(){const next=$(this).data('tab');if(next!==tab){reset();grid=null;}load(next,1);});
 if($.blueModuleSync)$.blueModuleSync.register('crm-customer-profile',()=> $modal.hasClass('show')?load(tab,page,true):undefined,()=>!active&&(!xhr||xhr.readyState===4)&&!$('.swal2-container:visible').length);
 $modal.on('hidden.bs.modal',function(){sequence++;if(xhr)xhr.abort();reset();grid=null;$summary.empty();$content.empty();});
});
})(jQuery);
