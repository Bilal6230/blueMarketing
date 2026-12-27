'use strict';
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
let JSDOM;try{({JSDOM}=require('jsdom'));}catch(e){if(e.code!=='MODULE_NOT_FOUND')throw e;console.log('SKIP optional jsdom voice tests');process.exit(0);}
const code=fs.readFileSync(path.join(__dirname,'../../public/js/erp-assistant-voice.js'),'utf8');
assert.doesNotMatch(fs.readFileSync(path.join(__dirname,'../../resources/views/admin/partials/erp-assistant.blade.php'),'utf8'),/data-ai-language|Voice language/);
function fixture(mode='browser'){
 const dom=new JSDOM('<div id="root" data-drag-scope="actor"><button></button><textarea></textarea><span></span></div>',{url:'https://erp.invalid/admin/tasks',runScripts:'outside-only',pretendToBeVisual:true}),w=dom.window;
 let now=100000,id=0,timers=new Map(),commands=[],messages=[],errors=[],requests=[],instances=[],busy=false,review=null,closed=0,level=0,trackStops=0,recorderStarts=0,mediaDenied=false,providerFail=false,pendingResolve=null;
 const root=w.document.querySelector('#root'),mic=root.querySelector('button'),input=root.querySelector('textarea'),state=root.querySelector('span');
 w.Date.now=()=>now;w.setTimeout=(fn,delay)=>{timers.set(++id,{fn,due:now+delay});return id;};w.clearTimeout=i=>timers.delete(i);
 w.setInterval=(fn,delay)=>{timers.set(++id,{fn,due:now+delay,repeat:delay});return id;};w.clearInterval=w.clearTimeout;
 function advance(ms){const until=now+ms;for(;;){const entry=[...timers].filter(([,v])=>v.due<=until).sort((a,b)=>a[1].due-b[1].due)[0];if(!entry)break;const [i,v]=entry;now=v.due;if(v.repeat)v.due+=v.repeat;else timers.delete(i);v.fn();}now=until;}
 class Speech{constructor(){instances.push(this);}start(){}abort(){this.aborted=true;}say(text,final=true){if(!this.started){this.started=true;this.onspeechstart?.();}const item=[{transcript:text}];item.isFinal=final;this.onresult?.({resultIndex:0,results:[item]});}end(){this.onend?.();}}
 w.SpeechRecognition=Speech;
 Object.defineProperty(w.navigator,'mediaDevices',{value:{getUserMedia:async()=>{if(mediaDenied)throw Error('Permission denied');return {getTracks:()=>[{stop(){trackStops++;}}]};}}});
 w.AudioContext=class{constructor(){this.state='running';}resume(){return Promise.resolve();}close(){return Promise.resolve();}createMediaStreamSource(){return {connect(){}};}createAnalyser(){return {fftSize:2048,getFloatTimeDomainData(a){a.fill(level);}};}};
 w.MediaRecorder=class{constructor(){this.mimeType='audio/webm';this.state='inactive';}start(){this.state='recording';recorderStarts++;}stop(){this.state='inactive';this.ondataavailable?.({data:new w.Blob(['recorded'])});this.onstop?.();}};
 w.eval(code);
 const cfg={name:'Robin',project:1,mode:'live',speech:mode};
 const voice=w.ErpAssistantVoice({root,mic,input,state,config:()=>cfg,isBusy:()=>busy,review:()=>review,expression(){},
 append:(t)=>messages.push(t),error:t=>errors.push(t),remaining(){},close:()=>closed++,send:(t,r)=>{commands.push([t,r]);busy=true;},
 request:(audio,text,language)=>{requests.push({audio,text,language});if(providerFail)return Promise.reject({responseJSON:{message:'Quota reached'}});if(pendingResolve)return new Promise(r=>{pendingResolve=r;});return Promise.resolve({text:audio?'Open employee tasks':'Task management open karo'});}
 });
 const flush=async()=>{for(let i=0;i<8;i++)await Promise.resolve();};
 return {w,voice,state,input,messages,errors,requests,instances,commands,advance,flush,cfg,root,get closed(){return closed;},get trackStops(){return trackStops;},get recorderStarts(){return recorderStarts;},setBusy:v=>{busy=v;},setReview:v=>review=v,setLevel:v=>level=v,deny:()=>mediaDenied=true,quota:()=>providerFail=true,blockRequest:()=>pendingResolve=()=>{},resolveRequest:()=>pendingResolve?.({text:'Open users'}),close:()=>dom.window.close()};
}
(async()=>{
 let f=fixture();f.voice.start();assert.equal(f.instances.length,1);assert.equal(f.instances[0].lang,'en-US');
 f.instances[0].say('Open employee',false);assert.equal(f.input.value,'Open employee');assert.equal(f.commands.length,0);
 f.instances[0].say('Open employee tasks');f.advance(899);assert.equal(f.commands.length,0);f.advance(1);await f.flush();
 assert.deepEqual(f.commands,[['Open employee tasks',null]]);assert.ok(f.instances[0].aborted);
 // A complete command spoken while busy is queued, not sent concurrently.
 f.instances[0].say('yes');assert.equal(f.commands.length,1);
 f.instances[1].say('Open CRM leads');f.instances[1].end();await f.flush();
 assert.equal(f.commands.length,1);assert.match(f.messages.at(-1),/queued/i);
 f.setBusy(false);f.voice.resume();assert.deepEqual(f.commands[1],['Open CRM leads',null]);
 const review={id:1};f.setReview(review);f.setBusy(false);f.voice.resume();
 f.instances.at(-1).say('Yes, please save it');f.instances.at(-1).end();await f.flush();
 assert.deepEqual(f.commands[2],['Yes, please save it',review]);
 f.setBusy(false);f.setReview(null);f.voice.resume();f.instances.at(-1).say('No thank you');f.instances.at(-1).end();await f.flush();
 assert.equal(f.voice.active,false);assert.equal(f.closed,1);assert.equal(f.commands.length,3);f.close();
 // A queued "yes" captured BEFORE review must never inherit that new review.
 f=fixture();f.voice.start();f.instances[0].say('Prepare task');f.instances[0].end();await f.flush();
 f.instances.at(-1).say('yes');f.instances.at(-1).end();await f.flush();
 f.setReview({id:2});f.setBusy(false);f.voice.resume();assert.deepEqual(f.commands[1],['yes',null]);f.close();
 // Fully transcribed queued text survives only the exact scoped handoff.
 f=fixture();f.voice.start();f.instances[0].say('Open Employee Attendance');f.instances[0].end();await f.flush();
 f.instances.at(-1).say('Show overdue leads');f.instances.at(-1).end();await f.flush();
 f.voice.handoff('queue-token');assert.equal(f.voice.active,false);f.setBusy(false);f.voice.restore('queue-token',true);
 assert.deepEqual(f.commands[1],['Show overdue leads',null]);assert.equal(f.w.sessionStorage.getItem('erp.ai.voice.handoff'),null);f.close();
 // Idle restart does not extend idle timeout; prompt once then close without any API call.
 f=fixture();f.voice.start();for(let i=0;i<5;i++){f.advance(5000);f.instances.at(-1).end();f.advance(300);}
 f.advance(5000);assert.equal(f.messages.filter(x=>x.includes('Sir, how else')).length,1);f.advance(15000);assert.equal(f.closed,1);assert.equal(f.requests.length,0);f.close();
 // Explicit single-use handoff required; arbitrary page/token or project does not resume.
 f=fixture();f.voice.start();f.voice.handoff('token-1');assert.equal(f.voice.active,false);assert.ok(f.w.sessionStorage.getItem('erp.ai.voice.handoff'));f.voice.restore('wrong',true);assert.equal(f.voice.active,false);
 f.voice.start();f.voice.handoff('token-2');f.voice.restore('token-2',true);assert.equal(f.voice.active,true);assert.equal(f.w.sessionStorage.getItem('erp.ai.voice.handoff'),null);
 f.instances.at(-1).onerror({error:'not-allowed'});assert.equal(f.voice.active,false);assert.match(f.errors.at(-1),/permission denied/i);f.close();
 // Hindi/Urdu script normalized once; Roman Urdu goodbye remains local.
 f=fixture();f.voice.start();f.instances[0].say('टास्क मैनेजमेंट');f.instances[0].end();await f.flush();assert.equal(f.requests.length,1);assert.equal(f.commands[0][0],'Task management open karo');assert.equal(f.voice.language,'ur');assert.equal(f.instances.at(-1).lang,'ur-PK');
 f.setBusy(false);f.voice.resume();f.instances.at(-1).say('kuch nahi bs shukrya');f.instances.at(-1).end();await f.flush();
 // In live Urdu browser mode normalization may be needed; local goodbye must not depend on quota.
 assert.equal(f.closed,1);assert.equal(f.requests.length,1);f.close();
 // A typed or spoken meaningful language hint switches the browser locale
 // automatically, with no selector or forced provider language.
 f=fixture();assert.equal(f.voice.language,'en');f.voice.observe('Mujhe Party Ledger dikhao');f.voice.start();assert.equal(f.instances[0].lang,'ur-PK');
 f.instances[0].say('Please open dashboard');f.instances[0].end();await f.flush();
 assert.equal(f.voice.language,'en');assert.equal(f.instances.at(-1).lang,'en-US');f.close();
 // A clear Roman Urdu browser command needs no normalization request.
 f=fixture();f.voice.start();f.instances[0].say('task managment openguru');f.instances[0].end();await f.flush();
 assert.equal(f.requests.length,0);assert.deepEqual(f.commands[0],['Task management open karo',null]);f.close();
 // Provider recorder silence must never upload; sustained speech + silence uploads one blob and pauses.
 f=fixture('groq');f.voice.start();await f.flush();f.advance(5000);assert.equal(f.requests.length,0);assert.equal(f.recorderStarts,0);
 f.setLevel(.08);f.advance(500);f.setLevel(0);f.advance(1200);await f.flush();assert.equal(f.requests.length,1);assert.equal(f.requests[0].language,'auto');assert.equal(f.commands.length,1);assert.ok(f.trackStops>0);f.advance(20000);assert.equal(f.requests.length,1);
 f.setBusy(false);f.voice.resume();await f.flush();f.setLevel(.08);f.advance(500);f.setLevel(0);f.quota();f.advance(1200);await f.flush();assert.equal(f.voice.active,false);assert.match(f.errors.at(-1),/Quota reached/);f.close();
 // When provider speech is metered, prepare verifiable PCM WAV locally.
 f=fixture('groq');f.cfg.measurable_audio_required=true;f.w.Blob.prototype.arrayBuffer=async()=>new f.w.ArrayBuffer(8);
 f.w.AudioContext.prototype.decodeAudioData=async()=>({sampleRate:48000,numberOfChannels:1,length:48000,getChannelData:()=>new Float32Array(48000).fill(.2)});
 f.voice.start();await f.flush();f.setLevel(.08);f.advance(500);f.setLevel(0);f.advance(1200);await f.flush();await f.flush();
 assert.equal(f.requests.length,1);assert.equal(f.requests[0].audio.type,'audio/wav');assert.equal(f.requests[0].audio.size,32044);f.close();
 f=fixture('groq');f.cfg.measurable_audio_required=true;f.w.Blob.prototype.arrayBuffer=async()=>new f.w.ArrayBuffer(8);
 f.w.AudioContext.prototype.decodeAudioData=async()=>{throw Error('unsupported');};f.voice.start();await f.flush();f.setLevel(.08);f.advance(500);f.setLevel(0);f.advance(1200);await f.flush();await f.flush();
 assert.equal(f.requests.length,0);assert.equal(f.voice.active,false);assert.match(f.errors.at(-1),/voice limit/);f.close();
 // Softer speech is kept, background noise and silence are not uploaded.
 f=fixture('groq');f.voice.start();await f.flush();f.setLevel(.005);f.advance(2000);assert.equal(f.requests.length,0);assert.equal(f.recorderStarts,0);
 f.setLevel(.016);f.advance(500);f.setLevel(.005);f.advance(1200);await f.flush();assert.equal(f.requests.length,1);assert.equal(f.commands.length,1);f.close();
 f=fixture('groq');f.deny();f.voice.start();await f.flush();assert.equal(f.voice.active,false);assert.match(f.errors.at(-1),/permission denied/i);f.close();
 // Stop while provider request awaits completion; result cannot execute.
 f=fixture('groq');f.blockRequest();f.voice.start();await f.flush();f.setLevel(.08);f.advance(500);f.setLevel(0);f.advance(1200);await f.flush();assert.equal(f.requests.length,1);f.voice.stop();f.resolveRequest();await f.flush();assert.equal(f.commands.length,0);f.close();
 console.log('Continuous voice lifecycle: interim/final, sequential speech, fresh review, idle, handoff, permissions, VAD/no idle API, quota/cancellation PASS');
})().catch(e=>{console.error(e);process.exitCode=1;});
