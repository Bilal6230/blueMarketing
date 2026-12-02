(()=>{
'use strict';
const $=window.jQuery;if(!$)return;const root=$('#noticeRegister');if(!root.length)return;
$('body').addClass('bm-account-directory-page');
const base=root.data('url'),rows=$('#nrRows'),keys=root.find('.bm-account-col').map(function(){return $(this).data('key');}).get();
let records=[],filters={},range={},page=1,sort='id',desc=true,token=0,statusId=null,loading=false;
async function api(url,method='GET',data){try{return await $.ajax({url,method,dataType:'json',contentType:'application/json',headers:{Accept:'application/json','X-CSRF-TOKEN':root.data('csrf')},...(data?{data:JSON.stringify(data)}:{})});}catch(e){const j=e.responseJSON||{};throw Error(Object.values(j.errors||{}).flat()[0]||j.message||'Request failed');}}
function toast(msg,error=false){if(window.toastr)toastr[error?'error':'success'](msg);else if(window.Swal)Swal.fire({icon:error?'error':'success',text:msg});}
const states=['Generated','Printed','Dispatched','Delivered'];
let total=0,categories=[],summaryCounts={},stopLoading=null,filterTimer=null;
function scheduleLoad(){clearTimeout(filterTimer);filterTimer=setTimeout(load,250);}
function requestUrl(exportAll=false){const params=new URLSearchParams({...filters,...(range.from?{from:range.from}:{}),...(range.to?{to:range.to}:{}),sort,direction:desc?'desc':'asc',page:String(page),per_page:String(Number($('#nrSize').val())||25)});if(root.data('plot'))params.set('plot_id',root.data('plot'));if(exportAll)params.set('export','1');return base+'?'+params.toString();}
async function exportRows(){const data=await api(requestUrl(true));return data.data.map(r=>keys.map(k=>r[k]??'').concat(''));}

const exports=$.blueModernDirectoryTools?.mount({card:root.find('.bm-account-card'),table:$('#nrTable'),title:'Notice Register',getRows:exportRows});
function action(label,type,fn){return $('<button>',{type:'button',class:'btn btn-sm btn-primary','data-blue-action-label':label,'data-blue-action-type':type,text:label}).on('click',async function(){const b=$(this);if(b.prop('disabled'))return;b.prop('disabled',true);try{await fn();}catch(e){toast(e.message,true);}finally{b.prop('disabled',false);}});}
function render(){
 const all=records,size=Number($('#nrSize').val())||25;const start=(page-1)*size;
 $.blueActionMenu?.close();rows.empty();
 for(const r of all){
  const tr=$('<tr>');keys.forEach(k=>tr.append($('<td>',{text:r[k]??'—',class:['Total_Amount','Paid_Amount','Short_Amount','Total_Fine'].includes(k)?'text-right':''})));
  const td=$('<td>',{class:'blue-actions-cell'}).append(action('View / PDFs','view',()=>detail(r.id)));
  if(root.data('can-notice-dispatch')&&states.indexOf(r.status)>=0&&r.status!=='Delivered')td.append(action('Update status','edit',()=>openStatus(r)));
  if(root.data('can-notice-print')&&r.snapshot)td.append(action('Reprint saved PDF','print',()=>{window.open(base+'/'+r.id+'/pdf/'+encodeURIComponent(r.snapshot),'_blank','noopener');}));
  if(root.data('can-notice-print'))td.append(action(r.snapshot?'Create new PDF':'Create PDF','print',()=>createPdf(r.id)));rows.append(tr.append(td));
 }
 if(!all.length)rows.append($('<tr>').append($('<td>',{colspan:keys.length+1,class:'text-center text-muted py-4',text:'No notices found.'})));
 root.find('[data-summary]').each(function(){const s=$(this).data('summary');$(this).find('strong').text(summaryCounts[s]??0);$(this).toggleClass('active',s===(filters.status||'All'));});
 const summary=$('#nrCount');summary.text('Showing '+(total?start+1:0)+'–'+Math.min(start+size,total)+' of '+total+' records');
 $.blueVoucherPagination?.render({container:$('#nrPages'),summary,total,length:size,start,buttonClass:'dv-page-btn',onPage:n=>{page=Math.floor(n/size)+1;load();}});
 root.find('.bm-account-col').each(function(){const k=$(this).data('key');$(this).toggleClass('is-filtered',!!filters[k]||sort===k||(k==='issue_date'&&!!(range.from||range.to)));});
 exports?.refresh();$.blueActionMenu?.enhance(rows.find('.blue-actions-cell'));
}
async function load(){clearTimeout(filterTimer);const current=++token;loading=true;$('#nrRefresh').prop('disabled',true);stopLoading?.();stopLoading=$.blueModernDirectoryTools?.skeleton(root.find('.bm-account-table-wrap'));try{const data=await api(requestUrl());if(current!==token)return;if(page>data.last_page){page=data.last_page;return await load();}records=data.data;total=data.total;categories=data.categories||[];summaryCounts=data.summary||{};stopLoading?.();stopLoading=null;render();}catch(err){if(current===token){toast(err.message,true);}}finally{if(current===token){stopLoading?.();stopLoading=null;loading=false;$('#nrRefresh').prop('disabled',false);}}}

const widget=$.financeVoucherComponents?.createFilter({kind:'heading',accent:'#2563eb'});let active=null,button=null;
function closeFilter(){widget?.close();button?.attr('aria-expanded','false');active=null;button=null;}
root.on('click','.bm-account-col',function(ev){ev.preventDefault();ev.stopPropagation();const b=$(this),k=b.data('key');if(active===k){closeFilter();return;}closeFilter();if(!widget){toast('Column filters unavailable.',true);return;}active=k;button=b;b.attr('aria-expanded','true');widget.setTitle(b.siblings('span').text());
 if(k==='issue_date')widget.dates(range,(which,v)=>{range[which]=v;page=1;load();});
 else if(['category','status'].includes(k)){const values=k==='status'?states:categories;const select=$('<select>',{class:'form-control form-control-sm'}).append($('<option>',{value:'',text:'All'}));values.forEach(v=>select.append($('<option>',{value:v,text:v})));select.val(filters[k]||'').on('change',function(){if(this.value)filters[k]=this.value;else delete filters[k];page=1;load();});widget.$control.empty().append(select);}
 else widget.search(filters[k]||'',v=>{if(v)filters[k]=v;else delete filters[k];page=1;scheduleLoad();},'Search...');
 widget.position(b);widget.$control.find('input,select').first().trigger('focus');
});
if(widget){widget.$popup.find('.bm-col-asc,.bm-col-desc').on('click',function(){if(!active)return;sort=active;desc=$(this).hasClass('bm-col-desc');closeFilter();page=1;load();});widget.$popup.find('.bm-col-clear').on('click',()=>{if(!active)return;delete filters[active];if(active==='issue_date')range={};if(sort===active){sort='id';desc=true;}closeFilter();page=1;load();});$(document).on('click.nrFilters',ev=>{if(!$(ev.target).closest(widget.$popup).length&&!$(ev.target).closest('.bm-account-col').length)closeFilter();}).on('keydown.nrFilters',ev=>{if(ev.key==='Escape')closeFilter();});}
root.on('click','[data-summary]',function(){const s=$(this).data('summary');if(s==='All')delete filters.status;else filters.status=s;page=1;load();});
$('#nrSize').on('change',()=>{page=1;load();});$('#nrReset').on('click',()=>{filters={};range={};sort='id';desc=true;page=1;closeFilter();load();});$('#nrRefresh').on('click',load);
async function detail(id){const r=await api(base+'/'+id),box=$('#nrDetails').empty(),events=$('#nrEvents').empty(),pdfs=$('#nrPdfs').empty();for(const k of ['serial','recipient','subject','category','issue_date','status','courier','tracking'])box.append($('<p>',{text:k.replaceAll('_',' ')+': '+(r[k]??'—')}));for(const k of ['Plot_No','Total_Amount','Paid_Amount','Short_Amount','Total_Fine','Due_Date'])box.append($('<p>',{text:k.replaceAll('_',' ')+': '+(r.notice_data?.variables?.[k]??'Not available')}));
 for(const ev of r.events||[]){events.append($('<p>',{class:'small mb-1',text:ev.created_at+' — '+ev.action+' — user '+ev.user_id+(ev.details?.method?' — '+ev.details.method:'')+(ev.details?.note?' — '+ev.details.note:'')}));if(root.data('can-notice-print')&&ev.action==='PDF created'&&ev.details?.snapshot)pdfs.append($('<div>').append($('<a>',{href:base+'/'+id+'/pdf/'+encodeURIComponent(ev.details.snapshot),target:'_blank',rel:'noopener',text:ev.created_at+' · '+(ev.details.count===1?'Individual PDF':'Combined PDF ('+ev.details.count+' notices)')})));}
 if(!pdfs.children().length)pdfs.text('No linked PDF yet. Use Create PDF.');
 $('#nrFrame').attr('srcdoc','<!doctype html><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src &apos;none&apos;; style-src &apos;unsafe-inline&apos;"><style>body{font:16px/1.6 Arial;padding:12px}</style>'+r.body_html);$('#noticeDetailsModal').modal('show');
}
$('#noticeDetailsModal').on('hidden.bs.modal',()=>$('#nrFrame').removeAttr('srcdoc'));
async function createPdf(id){const r=await api(base+'/'+id);const result=await api(root.data('print'),'POST',{ids:[id],layout:r.layout,preview:false});toast('PDF saved. Open it from notice details.');await load();await detail(id);}
const form=$('#nrDispatchForm')[0];
function methodUI(){const show=form.elements.status.value==='Dispatched',courier=show&&form.elements.method.value==='Courier';$('#nrMethod').prop('hidden',!show);$('#nrCourier').prop('hidden',!courier);form.elements.courier.required=courier;form.elements.tracking.required=courier;}
function openStatus(r){statusId=r.id;form.reset();const next=states[states.indexOf(r.status)+1];if(!next)return;$(form.elements.status).empty().append($('<option>',{value:next,text:next}));methodUI();$('#noticeDispatchModal').modal('show');}
$(form.elements.method).on('change',methodUI);
$(form).on('submit',async function(ev){ev.preventDefault();const btn=$(form).find('[type=submit]');if(btn.prop('disabled'))return;btn.prop('disabled',true);try{await api(base+'/'+statusId+'/dispatch','POST',Object.fromEntries(new FormData(form)));$('#noticeDispatchModal').modal('hide');toast('Notice status updated.');await load();}catch(e){toast(e.message,true);}finally{btn.prop('disabled',false);}});
load();
})();