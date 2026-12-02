(function($){
'use strict';
$(function(){
 const root=$('#noticeAudience');if(!root.length)return;
 $('body').addClass('bm-account-directory-page');
 const table=$('#noticeTable'),rows=$('#noticeRows'),size=$('#noticeSize'),summary=$('#noticeCount');
 const keys=['booking_id','plot_no','block_name','customer_name','phone','plot_size','booking_date','sale_cents','paid_cents','pending_cents','due_cents','short_cents','fine_outstanding_cents','oldest_unpaid_date','overdue_days','upcoming_cents','next_unpaid_date','evidence_status'];
 const moneyKeys=keys.filter(k=>k.endsWith('_cents'));
 const display=(r,k)=>r[k]===null||r[k]===undefined?'—':moneyKeys.includes(k)?(Number(r[k])/100).toLocaleString('en-PK',{minimumFractionDigits:2,maximumFractionDigits:2}):String(r[k]);
 let filters={},sort='booking_id',direction='desc',page=1,seq=0,pending=null,timer=null,exportRows=[];
 const notify=message=>{if(window.toastr)toastr.error(message);else if(window.Swal)Swal.fire({icon:'error',text:message});};
 const tools=$.blueModernDirectoryTools.mount({table,card:root.find('.bm-account-card'),title:'Notice Audience',getRows:()=>exportRows});
 const widget=$.financeVoucherComponents.createFilter({kind:'heading',accent:'#2563eb'});
 let active=null,button=null,blocks=[];
 function close(){widget.close();button?.attr('aria-expanded','false');button=null;active=null;}
 function params(p=page,per=Number(size.val())){return {...filters,sort,direction,page:p,per_page:per};}
 function request(data){return $.ajax({url:root.data('url'),data,dataType:'json',headers:{Accept:'application/json'}});}
 function render(data){
  blocks=data.blocks||[];
  rows.empty();data.data.forEach(r=>{const tr=$('<tr>');keys.forEach(k=>{const td=$('<td>',{text:display(r,k)});if(moneyKeys.includes(k))td.addClass('text-right');if(k==='evidence_status'){td.attr('title',r.evidence_reason||'Verified against ledger').addClass(r[k]==='Verified'?'text-success':r[k]==='Not required'?'text-muted':'text-danger');if(r.evidence_reason)td.append($('<small>',{class:'d-block text-muted',text:r.evidence_reason}));}tr.append(td);});rows.append(tr);});
  if(!data.data.length)rows.append($('<tr>').append($('<td>',{colspan:keys.length,class:'text-center text-muted py-4',text:'No eligible sold plots found.'})));
  tools?.refresh();$('#noticeAsOf').text(filters.mode==='general'?'General circular · all eligible sold plots':'As of '+(data.as_of||'')+' · upcoming '+data.upcoming_days+' days · Unverified amounts hidden');
  summary.text('Showing '+(data.from||0)+'–'+(data.to||0)+' of '+data.total+' records');
  $.blueVoucherPagination.render({container:$('#noticePages'),summary,total:data.total,length:Number(size.val()),start:(data.current_page-1)*Number(size.val()),buttonClass:'dv-page-btn',onPage:start=>{page=Math.floor(start/Number(size.val()))+1;load();}});
  table.find('.bm-account-col').each(function(){const k=$(this).data('key');$(this).toggleClass('is-filtered',!!filters[k]||sort===k||(k==='booking_date'&&!!(filters.from||filters.to))||(k==='oldest_unpaid_date'&&!!(filters.due_from||filters.due_to))||(k==='overdue_days'&&!!filters.min_overdue_days)||(k==='upcoming_cents'&&filters.mode==='upcoming'));});
 }
 async function load(){
  const token=++seq;if(pending)pending.abort();exportRows=[];root.find('.bm-modern-export-btn').not('.bm-modern-col-toggle').prop('disabled',true);
  const stop=$.blueModernDirectoryTools.skeleton(root.find('.bm-account-table-wrap'));
  try{
   pending=request(params());const data=await pending;if(token!==seq)return;
   if(page>data.last_page){page=data.last_page;load();return;}
   render(data);
   // The shared export toolbar is synchronous. Prepare all filtered rows,
   // keeping it disabled until the complete export dataset is available.
   const query=params(1,100);let all=[],p=1,last=1;
   do{pending=request({...query,page:p});const result=await pending;if(token!==seq)return;all=all.concat(result.data);last=result.last_page;p++;}while(p<=last);
   exportRows=all.map(r=>keys.map(k=>display(r,k)));root.find('.bm-modern-export-btn').not('.bm-modern-col-toggle').prop('disabled',false);
  }catch(e){if(token===seq&&e.statusText!=='abort'){notify(e.responseJSON?.message||'Unable to load notice audience.');rows.empty().append($('<tr>').append($('<td>',{colspan:keys.length,text:'Unable to load records. Click Refresh.'})));summary.text('Load failed');}}
  finally{if(token===seq)stop?.();}
 }
 function reload(){root.find('.bm-modern-export-btn').not('.bm-modern-col-toggle').prop('disabled',true);page=1;clearTimeout(timer);timer=setTimeout(load,250);}
 table.on('click','.bm-account-col',function(e){
  e.preventDefault();e.stopPropagation();const b=$(this),k=b.data('key');
  if(active===k){close();return;}close();active=k;button=b;b.attr('aria-expanded','true');const label=b.siblings('span').text();widget.setTitle(label);
  if(filters.mode==='general'&&(moneyKeys.includes(k)||['oldest_unpaid_date','overdue_days','next_unpaid_date','evidence_status'].includes(k))){widget.$control.empty().append($('<small>',{text:'Switch off General Circular to use financial filters.'}));widget.$sort.hide();widget.position(b);return;}
  widget.$sort.show();
  if(k==='block_name'){
   widget.$control.empty();const sel=$('<select>',{class:'form-control form-control-sm','aria-label':'Block'}).append($('<option>',{value:'',text:'All blocks'}));blocks.slice().sort().forEach(v=>sel.append($('<option>',{value:v,text:v})));sel.val(filters.block_name||'').on('change',()=>{if(sel.val())filters.block_name=sel.val();else delete filters.block_name;reload();});widget.$control.append(sel);if(!blocks.length)widget.$control.append($('<small>',{class:'text-muted',text:'No confirmed block mappings configured.'}));
  }else if(k==='upcoming_cents'){
   widget.$control.empty();const sel=$('<select>',{class:'form-control form-control-sm','aria-label':'Upcoming installments'});[['','All records (7-day amount)'],['7','Next 7 days'],['10','Next 10 days'],['custom','Custom days']].forEach(([v,t])=>sel.append($('<option>',{value:v,text:t})));
   const current=filters.mode==='upcoming'?String(filters.upcoming_days||7):'';sel.val(['','7','10'].includes(current)?current:'custom');const custom=$('<input>',{type:'number',min:1,max:365,class:'form-control form-control-sm mt-2',placeholder:'Days','aria-label':'Custom upcoming days'}).val(current).toggle(sel.val()==='custom');
   function set(v){if(v){filters.mode='upcoming';filters.upcoming_days=v;}else{delete filters.mode;delete filters.upcoming_days;}delete filters.upcoming_cents;reload();}
   sel.on('change',()=>{custom.toggle(sel.val()==='custom');if(sel.val()!=='custom')set(sel.val());else custom.trigger('focus');});custom.on('input',()=>{if(/^[1-9]\d*$/.test(custom.val())&&Number(custom.val())<=365)set(custom.val());});widget.$control.append(sel,custom);
  }else if(k==='next_unpaid_date'){widget.$control.empty().append($('<small>',{text:'Select the upcoming window using Upcoming Amount. Sort by date above.'}));}
  else if(k==='booking_date')widget.dates(filters,(which,v)=>{if(v)filters[which]=v;else delete filters[which];reload();});
  else if(k==='oldest_unpaid_date')widget.dates({from:filters.due_from,to:filters.due_to},(which,v)=>{const key='due_'+which;if(v)filters[key]=v;else delete filters[key];reload();});
  else if(k==='overdue_days'){
   widget.$control.empty();const select=$('<select>',{class:'form-control form-control-sm','aria-label':'Minimum overdue days'});[['','All ages'],['30','30+ days'],['60','60+ days'],['90','90+ days'],['custom','Custom minimum']].forEach(([v,t])=>select.append($('<option>',{value:v,text:t})));
   const current=String(filters.min_overdue_days||'');select.val(['','30','60','90'].includes(current)?current:'custom');
   const custom=$('<input>',{type:'number',min:1,max:36500,class:'form-control form-control-sm mt-2',placeholder:'Minimum days','aria-label':'Custom minimum overdue days'}).val(current).toggle(select.val()==='custom');
   function set(v){if(v)filters.min_overdue_days=v;else delete filters.min_overdue_days;reload();}
   select.on('change',()=>{const v=select.val();custom.toggle(v==='custom');if(v!=='custom')set(v);else custom.trigger('focus');});custom.on('input',()=>{const v=custom.val();if(/^[1-9]\d*$/.test(v)&&Number(v)<=36500)set(v);});widget.$control.append(select,custom);
  }else if(k==='evidence_status'){
   widget.$control.empty();const select=$('<select>',{class:'form-control form-control-sm','aria-label':'Ledger status'});['','Verified','Review required'].forEach(v=>select.append($('<option>',{value:v,text:v||'All statuses'})));select.val(filters[k]||'').on('change',()=>{if(select.val())filters[k]=select.val();else delete filters[k];reload();});widget.$control.append(select);
  }else widget.search(filters[k]||'',v=>{if(moneyKeys.includes(k)&&v&&!/^\d{1,12}(\.\d{1,2})?$/.test(v))return;if(k==='booking_id'&&v&&!/^[1-9]\d*$/.test(v))return;if(v)filters[k]=v;else delete filters[k];reload();},moneyKeys.includes(k)?'Exact amount (Rs.)':'Search '+label+'...');
  widget.position(b);widget.$control.find('input').first().trigger('focus');
 });
 widget.$popup.find('.bm-col-asc,.bm-col-desc').on('click',function(){if(!active)return;sort=active;direction=$(this).hasClass('bm-col-desc')?'desc':'asc';close();reload();});
 widget.$popup.find('.bm-col-clear').on('click',()=>{if(!active)return;delete filters[active];if(active==='booking_date'){delete filters.from;delete filters.to;}if(active==='oldest_unpaid_date'){delete filters.due_from;delete filters.due_to;}if(active==='overdue_days')delete filters.min_overdue_days;if(active==='upcoming_cents'){if(filters.mode==='upcoming')delete filters.mode;delete filters.upcoming_days;}if(sort===active){sort='booking_id';direction='desc';}close();reload();});
 $(document).on('click.noticeAudience',e=>{if(!$(e.target).closest(widget.$popup).length&&!$(e.target).closest('.bm-account-col').length)close();}).on('keydown.noticeAudience',e=>{if(e.key==='Escape')close();});
 $('#noticeGeneral').on('click',()=>{close();if(filters.mode==='general')delete filters.mode;else{moneyKeys.concat(['min_overdue_days','due_from','due_to','upcoming_days','evidence_status']).forEach(k=>delete filters[k]);filters.mode='general';if(moneyKeys.includes(sort)||['overdue_days','oldest_unpaid_date','next_unpaid_date','evidence_status'].includes(sort)){sort='booking_id';direction='desc';}}$('#noticeGeneral').attr('aria-pressed',String(filters.mode==='general')).toggleClass('active',filters.mode==='general');reload();});
 size.on('change',reload);$('#noticeReload').on('click',reload);$('#noticeReset').on('click',()=>{close();filters={};$('#noticeGeneral').removeClass('active').attr('aria-pressed','false');sort='booking_id';direction='desc';size.val('25');reload();});
 reload();
});
})(jQuery);
