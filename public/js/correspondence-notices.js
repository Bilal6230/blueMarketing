(function($){
'use strict';
$(function(){
 const root=$('#noticeAudience');if(!root.length)return;
 $('body').addClass('bm-account-directory-page');
 const table=$('#noticeTable'),rows=$('#noticeRows'),size=$('#noticeSize'),summary=$('#noticeCount');
 const keys=['booking_id','plot_no','customer_name','phone','plot_size','booking_date'];
 let filters={},sort='booking_id',direction='desc',page=1,seq=0,pending=null,timer=null,exportRows=[];
 const notify=message=>{if(window.toastr)toastr.error(message);else if(window.Swal)Swal.fire({icon:'error',text:message});};
 const tools=$.blueModernDirectoryTools.mount({table,card:root.find('.bm-account-card'),title:'Notice Audience',getRows:()=>exportRows});
 const widget=$.financeVoucherComponents.createFilter({kind:'heading',accent:'#2563eb'});
 let active=null,button=null;
 function close(){widget.close();button?.attr('aria-expanded','false');button=null;active=null;}
 function params(p=page,per=Number(size.val())){return {...filters,sort,direction,page:p,per_page:per};}
 function request(data){return $.ajax({url:root.data('url'),data,dataType:'json',headers:{Accept:'application/json'}});}
 function render(data){
  rows.empty();data.data.forEach(r=>{const tr=$('<tr>');keys.forEach(k=>tr.append($('<td>',{text:r[k]||'—'})));rows.append(tr);});
  if(!data.data.length)rows.append($('<tr>').append($('<td>',{colspan:keys.length,class:'text-center text-muted py-4',text:'No eligible sold plots found.'})));
  tools?.refresh();
  summary.text('Showing '+(data.from||0)+'–'+(data.to||0)+' of '+data.total+' records');
  $.blueVoucherPagination.render({container:$('#noticePages'),summary,total:data.total,length:Number(size.val()),start:(data.current_page-1)*Number(size.val()),buttonClass:'dv-page-btn',onPage:start=>{page=Math.floor(start/Number(size.val()))+1;load();}});
  table.find('.bm-account-col').each(function(){const k=$(this).data('key');$(this).toggleClass('is-filtered',!!filters[k]||sort===k||(k==='booking_date'&&!!(filters.from||filters.to)));});
 }
 async function load(){
  const token=++seq;if(pending)pending.abort();exportRows=[];
  const stop=$.blueModernDirectoryTools.skeleton(root.find('.bm-account-table-wrap'));
  try{
   pending=request(params());const data=await pending;if(token!==seq)return;
   if(page>data.last_page){page=data.last_page;load();return;}
   render(data);
   // The shared export toolbar is synchronous. Prepare all filtered rows,
   // keeping it disabled until the complete export dataset is available.
   const query=params(1,100);let all=[],p=1,last=1;
   do{const result=await request({...query,page:p});if(token!==seq)return;all=all.concat(result.data);last=result.last_page;p++;}while(p<=last);
   exportRows=all.map(r=>keys.map(k=>r[k]||''));root.find('.bm-modern-export-btn').not('.bm-modern-col-toggle').prop('disabled',false);
  }catch(e){if(token===seq&&e.statusText!=='abort'){notify(e.responseJSON?.message||'Unable to load notice audience.');rows.empty().append($('<tr>').append($('<td>',{colspan:keys.length,text:'Unable to load records. Click Refresh.'})));summary.text('Load failed');}}
  finally{if(token===seq)stop?.();}
 }
 function reload(){root.find('.bm-modern-export-btn').not('.bm-modern-col-toggle').prop('disabled',true);page=1;clearTimeout(timer);timer=setTimeout(load,250);}
 table.on('click','.bm-account-col',function(e){
  e.preventDefault();e.stopPropagation();const b=$(this),k=b.data('key');
  if(active===k){close();return;}close();active=k;button=b;b.attr('aria-expanded','true');const label=b.siblings('span').text();widget.setTitle(label);
  if(k==='booking_date')widget.dates(filters,(which,v)=>{if(v)filters[which]=v;else delete filters[which];reload();});
  else widget.search(filters[k]||'',v=>{if(k==='booking_id'&&v&&!/^[1-9]\d*$/.test(v))return;if(v)filters[k]=v;else delete filters[k];reload();},'Search '+label+'...');
  widget.position(b);widget.$control.find('input').first().trigger('focus');
 });
 widget.$popup.find('.bm-col-asc,.bm-col-desc').on('click',function(){if(!active)return;sort=active;direction=$(this).hasClass('bm-col-desc')?'desc':'asc';close();reload();});
 widget.$popup.find('.bm-col-clear').on('click',()=>{if(!active)return;delete filters[active];if(active==='booking_date'){delete filters.from;delete filters.to;}if(sort===active){sort='booking_id';direction='desc';}close();reload();});
 $(document).on('click.noticeAudience',e=>{if(!$(e.target).closest(widget.$popup).length&&!$(e.target).closest('.bm-account-col').length)close();}).on('keydown.noticeAudience',e=>{if(e.key==='Escape')close();});
 size.on('change',reload);$('#noticeReload').on('click',reload);$('#noticeReset').on('click',()=>{close();filters={};sort='booking_id';direction='desc';size.val('25');reload();});
 reload();
});
})(jQuery);
