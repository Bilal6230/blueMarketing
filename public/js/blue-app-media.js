/* Shared custom sounds for web validation and inbox. Identical bytes served to the employee app. */
(function($){
'use strict';
if(!$||$.blueAppMedia)return;
const slots=['high','medium','normal','error'], assets=new Map();
let context=null, refreshing=false;
function safeAsset(slot,descriptor){
 if(!descriptor||typeof descriptor.url!=='string'||typeof descriptor.sha256!=='string'||!(/^[a-f0-9]{64}$/).test(descriptor.sha256))return null;
 try{
  const url=new URL(descriptor.url,location.origin);
  if(url.origin!==location.origin||url.username||url.password||url.search||url.hash||!url.pathname.endsWith('/api/v1/mobile/app-branding/assets/'+slot+'/'+descriptor.sha256))return null;
  return {url:url.href,sha:descriptor.sha256,bytes:null,buffer:null,decoding:false,fetching:false};
 }catch(_){return null;}
}
function decode(entry){
 if(!context||!entry.bytes||entry.buffer||entry.decoding)return;
 entry.decoding=true;
 // decodeAudioData detaches the ArrayBuffer, so decode a copy.
 try{context.decodeAudioData(entry.bytes.slice(0),function(buffer){
   entry.buffer=buffer;entry.decoding=false;
  },function(){entry.decoding=false;entry.bytes=null;});
 }catch(_){entry.decoding=false;entry.bytes=null;}
}
function fetchBytes(entry){
 if(entry.fetching)return;entry.fetching=true;
 $.ajax({url:entry.url,method:'GET',xhrFields:{responseType:'arraybuffer'},cache:true})
  .done(function(bytes,_status,xhr){
   const type=(xhr.getResponseHeader('Content-Type')||'').split(';')[0].trim();
   if(!(bytes instanceof ArrayBuffer)||bytes.byteLength===0||bytes.byteLength>1048576||!['audio/mpeg','audio/ogg'].includes(type))return;
   const ready=function(){entry.bytes=bytes;decode(entry);};
   if(window.crypto&&window.crypto.subtle){
    window.crypto.subtle.digest('SHA-256',bytes).then(function(hash){
     const hex=Array.from(new Uint8Array(hash),b=>b.toString(16).padStart(2,'0')).join('');
     if(hex===entry.sha)ready();
    }).catch(()=>{});
   }else ready();
  }).always(()=>{entry.fetching=false;});
}
function apply(sounds){
 if(!sounds||typeof sounds!=='object')return;
 slots.forEach(function(slot){
  const descriptor=safeAsset(slot,sounds[slot]),current=assets.get(slot);
  if(!descriptor){assets.delete(slot);return;}
  if(current&&current.sha===descriptor.sha){if(!current.bytes&&!current.buffer)fetchBytes(current);return;}
  assets.set(slot,descriptor);fetchBytes(descriptor);
 });
}
function refresh(){
 if(refreshing||document.hidden||navigator.onLine===false)return;
 const endpoint=$('meta[name="blue-app-branding-url"]').attr('content');
 if(!endpoint)return;
 refreshing=true;
 return $.ajax({url:endpoint,method:'GET',dataType:'json',cache:false})
  .done(function(response){if(response&&response.status===true)apply(response.data&&response.data.sounds);})
  .always(function(){refreshing=false;});
}
function prepare(audioContext){
 if(!audioContext)return;
 context=audioContext;assets.forEach(decode);
}
function play(audioContext,slot,at){
 prepare(audioContext);
 const item=assets.get(slot);
 if(!item||!item.buffer||!audioContext||audioContext.state!=='running')return null;
 try{
  const source=audioContext.createBufferSource();source.buffer=item.buffer;
  source.connect(audioContext.destination);source.onended=()=>source.disconnect();
  source.start(at===undefined?audioContext.currentTime:at);
  return item.buffer.duration;
 }catch(_){return null;}
}
$.blueAppMedia={prepare:prepare,play:play,refresh:refresh,apply:apply};
$(function(){
 if($.blueModuleSync)$.blueModuleSync.register('app-branding',refresh,()=>!refreshing,{topics:['branding'],special:true,fallbackMs:120000});
 refresh();
});
})(jQuery);
