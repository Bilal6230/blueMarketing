'use strict';
const assert=require('node:assert/strict'),vm=require('node:vm'),fs=require('node:fs');
const downloaded=[],started=[];
const origin='https://erp.example.test',sha='a'.repeat(64);
function $(arg){if(typeof arg==='function')return;return {on(){return this;},attr(){return origin+'/api/v1/mobile/app-branding';}};}
$.ajax=function(options){
 downloaded.push(options.url);
 const job={done(fn){fn(new ArrayBuffer(50),'success',{getResponseHeader:()=> 'audio/mpeg'});return job;},always(){return job;}};
 return job;
};
const env={jQuery:$,window:{},document:{hidden:false},location:{origin},navigator:{onLine:true},URL,ArrayBuffer,setInterval(){}};
vm.runInNewContext(fs.readFileSync(require.resolve('../../public/js/blue-app-media.js'),'utf8'),env);
const audio={state:'running',currentTime:5,destination:{},
 decodeAudioData(bytes,done){assert.equal(bytes.byteLength,50);done({duration:.7});},
 createBufferSource(){return {connect(){},disconnect(){},start(when){started.push(when);}};}};
function descriptor(slot,hash=sha){return {sha256:hash,url:origin+'/api/v1/mobile/app-branding/assets/'+slot+'/'+hash};}
$.blueAppMedia.apply({high:descriptor('high'),medium:null,normal:null,error:descriptor('error')});
assert.equal(downloaded.length,2);
assert.equal($.blueAppMedia.play(audio,'high',9),.7);
assert.equal($.blueAppMedia.play(audio,'error'),.7);
assert.deepEqual(started,[9,5]);
assert.equal($.blueAppMedia.play(audio,'normal'),null);
$.blueAppMedia.apply({high:descriptor('high'),medium:{...descriptor('medium'),url:'https://untrusted.test/api/v1/mobile/app-branding/assets/medium/'+sha},error:null});
assert.equal(downloaded.length,2); // neither old bytes nor untrusted origins fetched
assert.equal($.blueAppMedia.play(audio,'medium'),null);
assert.equal($.blueAppMedia.play(audio,'error'),null);
$.blueAppMedia.apply({high:descriptor('high','b'.repeat(64))});
assert.equal(downloaded.length,3);
assert.equal($.blueAppMedia.play(audio,'high'),.7);
$.blueAppMedia.apply({high:null});
assert.equal($.blueAppMedia.play(audio,'high'),null);
console.log('Shared app sounds: same-origin loading, cache/version sync, playback, reset and fallback passed.');
