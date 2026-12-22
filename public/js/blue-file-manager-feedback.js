(function($){
'use strict';
if(!$ || !$.blueUiFeedback || !document.getElementById('fm')) return;
const open=XMLHttpRequest.prototype.open, send=XMLHttpRequest.prototype.send;
const operations={'create-directory':'Create folder','upload':'Upload files','rename':'Rename item','delete':'Delete selected items','paste':'Copy or move items','zip':'Create archive','unzip':'Extract archive','create-file':'Create file','update-file':'Update file'};
let busy=false;
XMLHttpRequest.prototype.open=function(method,url){
 this.blueMediaOperation=null;
 try {
  const target=new URL(url,location.href);
  const match=target.pathname.match(/\/file-manager\/([^/]+)$/);
  if(target.origin===location.origin && method.toUpperCase()==='POST' && match && operations[match[1]]) this.blueMediaOperation=operations[match[1]];
 }catch(_){}
 return open.apply(this,arguments);
};
XMLHttpRequest.prototype.send=function(body){
 const xhr=this, action=xhr.blueMediaOperation;
 if(!action)return send.apply(xhr,arguments);
 if(busy){xhr.abort();return;}
 busy=true;
 $.blueUiFeedback.confirm({title:action+'?',text:'Confirm this file operation.',confirmText:'Confirm'}).then(function(ok){
  if(!ok){busy=false;xhr.abort();return;}
  $.blueUiFeedback.processing('Processing file operation…');
  xhr.addEventListener('loadend',function(){
   let data={};
   try{data=xhr.responseType==='json'?xhr.response:JSON.parse(xhr.responseText);}catch(_){}
   data=data||{};
   const result=data.result||{};
   const success=xhr.status>=200&&xhr.status<300&&(result.status==='success'||data.success===true);
   const errors=data.errors||{};
   const first=Object.values(errors)[0];
   const message=success?action+' completed.':Array.isArray(first)?first[0]:typeof data.message==='string'?data.message:typeof result.message==='string'?result.message:'File operation could not be confirmed.';
   if(xhr.status===422){
    const fields=Array.from(document.querySelectorAll('#fm input,#fm textarea')).filter(f=>f.offsetParent!==null);
    const entries=Object.entries(errors).map(([key,value])=>({field:fields.find(f=>f.name===key||f.name===key+'[]'),message:Array.isArray(value)?value[0]:value})).filter(e=>e.field);
    if(entries.length&&$.blueValidationFeedback)$.blueValidationFeedback.showFields(entries);
   }
   Promise.resolve($.blueUiFeedback.outcome(success?'success':'error',message,xhr.status===422?'Validation failed':undefined)).finally(()=>{busy=false;});
  },{once:true});
  try{send.call(xhr,body);}catch(e){busy=false;$.blueUiFeedback.outcome('error','Unable to send file operation.');xhr.abort();}
 },function(){busy=false;xhr.abort();});
};
})(window.jQuery);
