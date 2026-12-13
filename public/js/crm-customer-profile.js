(function($){
'use strict';
$(function(){
 const $modal=$('#crm-customer-profile'),$content=$modal.find('.crm-profile-content'),$summary=$modal.find('.crm-profile-summary');
 let id=null,tab='overview',page=1,sequence=0,xhr=null;
 const base=window.location.pathname.replace(/\/$/,'');
 const labels={id:'Record ID',lead_id:'Lead ID',customer_id:'Customer ID',created_at:'Date',actor:'Employee',comment:'Activity',phone:'Phone',name:'Name',email:'Email',business:'Business type',source:'Source',city:'City',call_status:'Call status',call_duration:'Duration',plot_id:'Plot ID',booking_date:'Booking date',total_price:'Sale amount',cancel_status:'Cancelled',received:'Verified received',outstanding:'Outstanding',state:'Verification',valid_until:'Valid until'};
 function text(v){return v===null||v===undefined||v===''?'—':String(v);}
 function fields($parent,data){
   const $grid=$('<div>',{class:'crm-profile-details'});
   $.each(data||{},function(k,v){$grid.append($('<div>').append($('<strong>').text((labels[k]||k)+': '),$('<span>').text(text(v))));});
   $parent.append($grid);
 }
 function load(nextTab,nextPage){
   const seq=++sequence;if(xhr)xhr.abort();tab=nextTab;page=nextPage;
   $modal.find('.crm-profile-tab').each(function(){$(this).toggleClass('active',$(this).data('tab')===tab).attr('aria-pressed',String($(this).data('tab')===tab));});
   $content.scrollTop(0).empty().append($('<p>',{class:'text-muted'}).text('Loading customer history...'));
   $modal.find('.crm-profile-page').empty();
   $modal.find('.crm-profile-prev,.crm-profile-next').prop('disabled',true);
   xhr=$.ajax({url:base+'/'+id,data:{tab:tab,page:page},dataType:'json',headers:{Accept:'application/json'}});
   xhr.done(function(r){
     if(seq!==sequence)return;
     page=r.page;$content.empty();$summary.empty();
     $modal.find('.modal-title').text('Customer 360 — '+r.customer.name);
     fields($summary,r.customer);
     if(r.state!=='available'){
       const states={restricted:'You do not have permission to view this section.',unavailable:'The source module is unavailable.',not_integrated:'This section is not connected yet. No history has been inferred.'};
       $content.append($('<p>',{class:'text-muted'}).text(states[r.state]||'Section unavailable.'));
     }else if(tab==='overview'){fields($content,r.counts);fields($content,r.details);}
     else if(!r.rows.length)$content.append($('<p>',{class:'text-muted'}).text('No authorized records found.'));
     else{
       const keys=Object.keys(r.rows[0]).filter(k=>k!=='work_url');
       const $table=$('<table>',{class:'table table-bordered table-striped table-sm'});
       const $head=$('<tr>');keys.forEach(k=>$head.append($('<th>').text(labels[k]||k)));
       if(tab==='leads')$head.append($('<th>').text('Work'));
       const $body=$('<tbody>');
       r.rows.forEach(row=>{
         const $tr=$('<tr>');keys.forEach(k=>$tr.append($('<td>').text(text(row[k]))));
         if(tab==='leads')$tr.append($('<td>').append($('<a>',{href:row.work_url,text:'Open Work'})));
         $body.append($tr);
       });
       $table.append($('<thead>').append($head),$body);$content.append($('<div>',{class:'table-responsive'}).append($table));
     }
     $modal.find('.crm-profile-page').text(r.total+' records · '+r.page+' / '+r.last_page);
     $modal.find('.crm-profile-prev').prop('disabled',r.page<=1);
     $modal.find('.crm-profile-next').prop('disabled',r.page>=r.last_page);
   }).fail(function(request,status){if(seq!==sequence||status==='abort')return;$summary.empty();$content.empty().append($('<p>',{class:'text-danger'}).text('Customer profile could not be loaded.'));if($.blueUiFeedback)$.blueUiFeedback.failure($modal,request,'Customer profile could not be loaded.');});
 }
 $(document).on('click','.crm-profile-open',function(){id=$(this).data('id');$summary.empty();$modal.find('.modal-title').text('Customer 360');$modal.modal('show');load('overview',1);});
 $modal.on('click','.crm-profile-tab',function(){load($(this).data('tab'),1);});
 $modal.on('click','.crm-profile-prev',()=>load(tab,page-1));
 $modal.on('click','.crm-profile-next',()=>load(tab,page+1));
 $modal.on('hidden.bs.modal',function(){sequence++;if(xhr)xhr.abort();$summary.empty();$content.empty();});
});
})(jQuery);
