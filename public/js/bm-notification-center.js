(function($){
'use strict';
$(function(){
 const root=$('#bm-notification-center');if(!root.length)return;
 const body=root.find('[data-center-rows]'),summary=root.find('[data-center-summary]'),pages=root.find('[data-center-pages]');
 const csrf=$('meta[name="csrf-token"]').attr('content');
 const api=(url,method='GET',data)=>$.ajax({url,method,dataType:'json',headers:{Accept:'application/json','X-CSRF-TOKEN':csrf},...(method==='GET'?{data}:data?{contentType:'application/json',data:JSON.stringify(data)}:{})});
 const widget=$.financeVoucherComponents.createFilter({kind:'heading'});
 const options={modules:['tasks','finance','attendance','crm','booking','payroll'],priorities:['low','medium','high','urgent'],statuses:['read','unread']};
 let filters={},page=1,size=25,request=null,serial=0,busy=false,active=null,timer=null,lastSignature=null;
 const empty=msg=>body.empty().append($('<tr>').append($('<td>',{colspan:6,class:'text-center text-muted p-4',text:msg})));
 function load(skeleton=true){
  if(busy)return;const id=++serial;if(request)request.abort();
  if(skeleton){body.empty();for(let i=0;i<8;i++){const row=$('<tr>',{class:'bm-cell-skeleton-row'});for(let j=0;j<6;j++)row.append($('<td>').append($('<span>',{class:'bm-skeleton-bar'}).css({display:'block',height:'12px',background:'#e3eaf3',borderRadius:'4px',width:'75%'})));body.append(row);}}
  const query={page,per_page:size,...filters};
  // Empty choice sets mean no results, not an unfiltered request.
  const none=Object.keys(options).some(key=>Array.isArray(filters[key])&&!filters[key].length);
  if(none){empty('No matching notifications');summary.text('0 records');pages.empty();return;}
  request=api(root.data('list'),'GET',query).done(data=>{
   if(id!==serial)return;
   root.find('[data-center-count]').text(data.unread_count+' unread');
   root.find('[data-center-all]').prop('disabled',data.unread_count===0);
   const max=Math.max(1,Math.ceil(data.total/size));if(page>max){page=max;load();return;}
   body.empty();if(!data.data.length)empty('No matching notifications');
   data.data.forEach(n=>{
    const row=$('<tr>').toggleClass('bm-notification-unread',!n.read_at);
    const stamp=new Date(n.activity_at||n.created_at);
    row.append($('<td>',{text:Number.isNaN(stamp.getTime())?'—':stamp.toLocaleString()}));
    row.append($('<td>').append($('<strong>',{text:n.title}),$('<div>',{class:'small text-muted',text:n.message})));
    row.append($('<td>',{text:n.module}),$('<td>',{text:n.priority.toUpperCase()}),$('<td>',{text:n.read_at?'Read':'Unread'}));
    const actions=$('<td>');
    actions.append($('<button>',{type:'button',class:'btn btn-outline-primary btn-sm',text:'Open'}).on('click',()=>change(n,true,true)));
    actions.append($('<button>',{type:'button',class:'btn btn-outline-secondary btn-sm',text:n.read_at?'Mark unread':'Mark read'}).on('click',()=>change(n,!n.read_at,false)));
    row.append(actions);body.append(row);$.blueActionMenu.enhance(actions);
   });
   $.blueVoucherPagination.render({container:pages,summary,total:data.total,length:size,start:(page-1)*size,buttonClass:'dv-page-btn',onPage:start=>{page=Math.floor(start/size)+1;load();}});
  }).fail((xhr,status)=>{if(id===serial&&status!=='abort'){empty('Unable to load notifications.');summary.text('');pages.empty();root.find('[data-center-count]').text('Notifications unavailable');}});
 }
 function close(){widget.close();active=null;}
 function changed(){page=1;clearTimeout(timer);timer=setTimeout(()=>load(),220);}
 root.find('[data-center-filter]').each(function(){
  const th=$(this),key=th.data('center-filter'),label=th.text();
  const b=$('<button>',{type:'button',class:'bm-center-heading-filter','aria-label':'Filter '+label}).append($('<i>',{class:'fas fa-caret-down'})).appendTo(th);
  b.on('click',e=>{e.stopPropagation();if(active===key){close();return;}active=key;widget.setTitle(label);widget.$sort.hide();
   if(key==='date')widget.dates({from:filters.from,to:filters.to},(part,value)=>{if(value)filters[part]=value;else delete filters[part];changed();});
   else if(key==='search')widget.search(filters.search||'',value=>{filters.search=value;changed();});
   else widget.choices(options[key],filters[key]||options[key],value=>{filters[key]=value;changed();});
   widget.position(b);
  });
 });
 widget.$clear.on('click',()=>{if(active==='date'){delete filters.from;delete filters.to;}else delete filters[active];close();changed();});
 $(document).on('click.bmCenter',e=>{if(!$(e.target).closest(widget.$popup).length)close();}).on('keydown.bmCenter',e=>{if(e.key==='Escape')close();});
 root.find('[data-center-size]').on('change',function(){size=Number($(this).val());page=1;load();});
 root.find('[data-center-reset]').on('click',()=>{filters={};page=1;close();load();});
 function safeLink(url){try{const u=new URL(url,location.origin);return u.origin===location.origin&&u.pathname.startsWith('/admin/')?u.href:null;}catch(_){return null;}}
 async function change(n,read,navigate){
  if(busy)return;busy=true;try{
   if(!navigate&&!await $.blueUiFeedback.confirm({title:read?'Mark as read?':'Mark as unread?'}))return;
   await api(root.data('list')+'/'+encodeURIComponent(n.id),'PATCH',{read});
   if(navigate){const url=safeLink(n.url);if(url)location.assign(url);}
  }catch(_){$.blueUiFeedback.notify('error','Unable to update notification.');}
  finally{busy=false;load(false);}
 }
 root.find('[data-center-all]').on('click',async()=>{if(busy)return;busy=true;try{if(await $.blueUiFeedback.confirm({title:'Mark all notifications in this project as read?'}))await api(root.data('all'),'PATCH');}catch(_){$.blueUiFeedback.notify('error','Unable to mark all read.');}finally{busy=false;load(false);}});
 $(document).on('bm:inbox-refreshed',(_,data)=>{const signature=JSON.stringify([data.unread_count,data.recent_alerts]);if(lastSignature!==null&&signature!==lastSignature&&!busy)load(false);lastSignature=signature;});
 load();
});
})(jQuery);
