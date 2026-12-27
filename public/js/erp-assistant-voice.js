(function(w){
'use strict';
const SESSION='erp.ai.voice.handoff', MAX_SESSION=10*60*1000, IDLE=30000, GRACE=15000;
w.ErpAssistantVoice=function(ui){
 let active=false, processing=false, generation=0, deadline=0, idleTimer, endTimer, restartTimer, hardTimer, prompted=false;
 let speech=null, stream=null, context=null, recorder=null, frameTimer=null, pending=null, transfer=false,starting=false;
 let replyLanguage='en', preview='', queued=null;
 const strings=(en,ur)=>replyLanguage==='ur'?ur:en;
 function state(text){ui.state.textContent=text;}
 function listenState(){ui.mic.classList.add('is-recording');ui.mic.setAttribute('aria-label','Stop hands-free voice session');ui.expression('listening');state(ui.isBusy()?strings('Working… listening for your next command.','Kaam ho raha hai… agli command sun raha hun.'):strings('Listening… say a complete command.','Sun raha hun… poori command bolain.'));}
 function clearIdle(){clearTimeout(idleTimer);clearTimeout(endTimer);idleTimer=null;endTimer=null;}
 function armIdle(){clearIdle();if(!active||processing||ui.isBusy())return;idleTimer=setTimeout(()=>{
  idleTimer=null;if(!active||processing||ui.isBusy())return;
  if(!prompted){prompted=true;ui.append(strings('Sir, how else can I help you? I will close the assistant if you are finished.','Sir, main aap ki aur kya madad kar sakta hun? Agar nahi, assistant band kar dun ga.'));state(strings('Waiting for your next command…','Agli command ka intezar…'));}
  endTimer=setTimeout(()=>goodbye(),GRACE);
 },IDLE);}
 function clearHandoff(){try{w.sessionStorage.removeItem(SESSION);}catch(_){}}
 function cleanupCapture(){
  clearTimeout(restartTimer);clearInterval(frameTimer);frameTimer=null;
  if(speech){const old=speech;speech=null;old.onresult=old.onend=old.onerror=old.onspeechstart=null;try{old.abort();}catch(_){}}
  if(recorder){const old=recorder;recorder=null;old.onstop=old.ondataavailable=old.onerror=null;try{if(old.state!=='inactive')old.stop();}catch(_){}}
  if(stream){stream.getTracks().forEach(t=>t.stop());stream=null;}
  if(context){try{context.close()?.catch(()=>{});}catch(_){}context=null;}
 }
 function stop(keepHandoff=false){
  active=false;++generation;processing=false;queued=null;starting=false;clearIdle();clearTimeout(hardTimer);cleanupCapture();
  if(pending){try{pending.abort?.();}catch(_){}pending=null;}
  if(!keepHandoff)clearHandoff();
  if(ui.input.value===preview)ui.input.value='';preview='';
  ui.mic.classList.remove('is-recording');ui.mic.setAttribute('aria-label','Start hands-free voice session');
  if(!ui.isBusy()){ui.expression('idle');state(strings('Voice session off.','Voice session band hai.'));}
 }
 function goodbye(){if(!active)return;stop();ui.append(strings('Goodbye! Let me know whenever you need help.','Allah Hafiz! Jab zaroorat ho, mujhe bula lain.'));ui.close();}
 function fail(message){stop();ui.error(message);}
 function localText(text){return text.trim().replace(/\s+/g,' ');}
 // A neutral name/number or yes/no keeps conversational language; a clear
 // English or Roman Urdu prompt switches it. Provider transcription is
 // always automatic, independent of this browser-locale hint.
 function observe(text,declared){
  if(declared==='en'||declared==='ur'){replyLanguage=declared;return replyLanguage;}
  const words=String(text||'').toLowerCase();
  if(/[\u0600-\u06ff\u0900-\u097f]/u.test(words)||/\b(karo|karu|karna|karein|karen|karain|kar|kr|krwao|karwao|krdo|kardo|mujhe|mujhy|mujhay|dikhao|dekhao|dikha|dekha|khol[o]?|nahi|nai|nhi|haan|han|shukriya|shukrya|shukria|allah hafiz|abhi|hai|hain|wala|wali|yeh|mera|meri|mere|aap|apki|apka|aik|ak|batao|btao|batalo|bnao|banao|chahiye|chahy|kal|pichlay|pichle|ka|ki|ke|kuch|bas|bs|bohat|boht|phir|se|mein|liye|ley|wala|theek)\b/i.test(words)) replyLanguage='ur';
  else if(/\b(open|show|display|please|create|find|search|list|edit|update|save|submit|cancel|give|view|my|this|today|tomorrow|yesterday|last|next|thank you|goodbye|nothing else|no thanks|hello|how|what|which)\b/i.test(words))replyLanguage='en';
  return replyLanguage;
 }
 function detect(text){return observe(text);}
 function finished(text){
  const clean=text.toLowerCase().replace(/[.!?,]/g,'').trim();
  const name=String(ui.config()?.name||'Robin').toLowerCase().replace(/[.*+?^$\{\}()|[\]\\]/g,'\\$&');
  const phrase=clean.replace(new RegExp('^(?:hi |hey )?'+name+'\\s+'),'').replace(new RegExp('\\s+'+name+'$'),'');
  return /^(?:goodbye|good bye|bye|bye bye|thanks|thank you|no thanks|no thank you|nothing else(?: thank you| thanks)?|thats all|that is all|that's all|all done|stop listening|allah hafiz|khuda hafiz|(?:bas|bs)(?: shukriya| shukrya| shukria)?|shukriya|shukrya|shukria|(?:nahi|nai|nhi) (?:shukriya|shukrya|shukria)|(?:aur |ab )?kuch (?:nahi|nai|nhi)(?: (?:bas|bs)?)?(?: (?:shukriya|shukrya|shukria))?|ab band kar do|band karo)$/.test(phrase);
 }
 // Finite voice quotas require verified duration; PCM WAV is measurable
 // on shared hosting without an ffprobe dependency.
 async function meteredWave(blob){
  if(!ui.config()?.measurable_audio_required||blob.type==='audio/wav')return blob;
  const Audio=w.AudioContext||w.webkitAudioContext;
  if(!Audio)throw new Error('This browser cannot prepare metered audio. Use browser speech or type the command.');
  let decoder;
  try{
   const bytes=typeof blob.arrayBuffer==='function'?await blob.arrayBuffer():await new Promise((resolve,reject)=>{
    const reader=new w.FileReader();reader.onload=()=>resolve(reader.result);reader.onerror=()=>reject(new Error('Recording could not be read.'));reader.readAsArrayBuffer(blob);
   });
   decoder=new Audio();const decoded=await decoder.decodeAudioData(bytes);
   const inputRate=decoded.sampleRate,channels=decoded.numberOfChannels;
   if(!Number.isFinite(inputRate)||inputRate<8000||inputRate>192000||!Number.isInteger(channels)||channels<1||channels>8||!Number.isInteger(decoded.length)||decoded.length<1||decoded.length/inputRate>30)throw new Error('Recording is invalid or too long.');
   const rate=16000,count=Math.ceil(decoded.length*rate/inputRate),buffer=new ArrayBuffer(44+count*2),view=new DataView(buffer);
   const write=(offset,value)=>{for(let i=0;i<value.length;i++)view.setUint8(offset+i,value.charCodeAt(i));};
   write(0,'RIFF');view.setUint32(4,buffer.byteLength-8,true);write(8,'WAVE');write(12,'fmt ');view.setUint32(16,16,true);view.setUint16(20,1,true);view.setUint16(22,1,true);view.setUint32(24,rate,true);view.setUint32(28,rate*2,true);view.setUint16(32,2,true);view.setUint16(34,16,true);write(36,'data');view.setUint32(40,count*2,true);
   const samples=Array.from({length:channels},(_,i)=>decoded.getChannelData(i));
   for(let i=0;i<count;i++){
    const position=i*inputRate/rate,left=Math.min(decoded.length-1,Math.floor(position)),right=Math.min(decoded.length-1,left+1),fraction=position-left;
    let value=0;for(const channel of samples)value+=(channel[left]*(1-fraction)+channel[right]*fraction)/channels;
    value=Math.max(-1,Math.min(1,Number.isFinite(value)?value:0));view.setInt16(44+i*2,Math.round(value*(value<0?32768:32767)),true);
   }
   return new w.Blob([buffer],{type:'audio/wav'});
  }catch(_){throw new Error('This recording could not be prepared for the voice limit. Try a shorter command, use browser speech, or type it.');}
  finally{try{await decoder?.close();}catch(_){}}
 }
 async function complete(text,audio,capturedReview){
  if(!active||processing)return;
  const token=generation;processing=true;clearIdle();cleanupCapture();ui.expression('thinking');state(strings('Processing… microphone paused.','Command process ho rahi hai… mic band hai.'));
  try{
   let message=localText(text||'');
   if(/^(?:task manag(?:ment|emant)|task management) openguru[.!]?$/i.test(message))message='Task management open karo';
   if(!audio&&!message){processing=false;resume();return;}
   if(!audio&&finished(message)){detect(message);ui.append(message,true);goodbye();return;}
   if(!audio)detect(message);
   // Latin-script browser results go straight to the semantic interpreter.
   // Only non-Latin script needs the bounded transliteration call.
   if(audio||/[\u0600-\u06ff\u0900-\u097f]/u.test(message)){
    if(audio&&(!audio.size||audio.size>4*1024*1024))throw new Error('Recording is empty or too large. Try a shorter command.');
    if(audio) audio=await meteredWave(audio);
    if(!active||token!==generation)return;
    pending=ui.request(audio,message,'auto');
    const response=await pending;pending=null;if(!active||token!==generation)return;
    ui.remaining(response);message=localText(response?.text||'');
   }
   if(!active||token!==generation)return;
   if(!message||message.length>2000)throw new Error('No complete command was recognized. Please try again.');
   detect(message);
   preview='';ui.input.value='';
   if(finished(message)){ui.append(message,true);goodbye();return;}
   if(ui.isBusy()){
    // One complete utterance may wait behind the current action. Keep only
    // normalized text, never a recording or approval snapshot across actions.
    queued=message;processing=false;
    ui.append(strings('Next command queued. I will run it after the current action.','Agli command queue mein hai. Pehla kaam complete hote hi chalaun ga.'));
    state(strings('One command queued… waiting.','Aik command queue mein hai… intezar.'));
    return;
   }
   // The reference is taken at capture start, not inferred from provider output.
   // A new review appearing later cannot be approved by this utterance.
   ui.send(message,capturedReview,token);
   processing=false;resume();
  }catch(error){if(active&&token===generation)fail(error?.responseJSON?.message||error?.message||'Voice processing failed. Type a command or restart the microphone.');}
 }
 function beginBrowser(token){
  const Speech=w.SpeechRecognition||w.webkitSpeechRecognition;if(!Speech){fail('Browser speech recognition is unavailable. Choose a speech provider or type the command.');return;}
  const r=new Speech();speech=r;r.lang=replyLanguage==='ur'?'ur-PK':'en-US';r.interimResults=true;r.continuous=true;r.maxAlternatives=1;
  const finals=new Map();let finalTimer=null, ended=false, uncertain=false, utteranceReview=ui.isBusy()?null:ui.review(), speechStarted=false, heard=false;
  r.onspeechstart=()=>{if(active&&token===generation&&speech===r&&!speechStarted&&!heard){speechStarted=true;utteranceReview=ui.isBusy()?null:ui.review();}};
  function finish(){if(ended||!active||generation!==token||speech!==r)return;ended=true;clearTimeout(finalTimer);const text=Array.from(finals.values()).join(' ');if(text&&uncertain){ui.append(strings('I could not clearly hear that command. Please repeat it.','Command saaf sunayi nahi di. Dobara bolain.'));if(ui.input.value===preview)ui.input.value='';preview='';cleanupCapture();restartTimer=setTimeout(resume,300);return;}if(text)complete(text,null,utteranceReview);else{cleanupCapture();restartTimer=setTimeout(resume,300);}}
  r.onresult=e=>{
   if(!active||token!==generation||speech!==r)return;
   if(!heard&&Array.from(e.results||[]).some(r=>r[0]?.transcript?.trim())){heard=true;if(ui.isBusy())utteranceReview=null;}
   let interim='';for(let i=e.resultIndex||0;i<e.results.length;i++){const result=e.results[i],text=result[0]?.transcript||'';if(result.isFinal!==false){const confidence=result[0]?.confidence;if(confidence>0&&confidence<.35)uncertain=true;finals.set(i,text);}else interim+=text+' ';}
   preview=(Array.from(finals.values()).join(' ')+(interim?' '+interim:'')).trim();ui.input.value=preview;prompted=false;armIdle();
   clearTimeout(finalTimer);if(!interim&&finals.size)finalTimer=setTimeout(finish,900);
  };
  r.onerror=e=>{if(!active||token!==generation||speech!==r)return;clearTimeout(finalTimer);if(e.error==='no-speech'){finish();return;}fail(e.error==='not-allowed'||e.error==='service-not-allowed'?'Microphone permission denied. Allow microphone access and click the mic again.':'Browser speech recognition failed. Click the mic to restart or type the command.');};
  r.onend=()=>{clearTimeout(finalTimer);finish();};
  try{r.start();}catch(_){fail('Could not start the microphone. Click it again or type the command.');}
 }
 async function beginRecorder(token){
  const Audio=w.AudioContext||w.webkitAudioContext;
  if(!w.navigator.mediaDevices?.getUserMedia||!w.MediaRecorder||!Audio){fail('Hands-free recording requires localhost or HTTPS and a supported browser.');return;}
  starting=true;
  try{
   const media=await w.navigator.mediaDevices.getUserMedia({audio:{echoCancellation:true,noiseSuppression:true,autoGainControl:true,channelCount:{ideal:1}}});
   if(!active||token!==generation||processing||queued){media.getTracks().forEach(t=>t.stop());return;}stream=media;
   context=new Audio();await context.resume();if(!active||token!==generation)return;
   if(context.state==='suspended')throw new Error('Browser paused microphone audio. Click the mic to restart.');
   const analyser=context.createAnalyser();analyser.fftSize=2048;context.createMediaStreamSource(media).connect(analyser);
   const samples=new Float32Array(analyser.fftSize);let started=0,lastVoice=0,voiced=0,discard=false,chunks=[],utteranceReview=null,noiseFloor=.004;
   frameTimer=setInterval(()=>{
    if(!active||token!==generation||processing||queued)return;
    analyser.getFloatTimeDomainData(samples);let power=0;for(const v of samples)power+=v*v;
    const level=Math.sqrt(power/samples.length),now=Date.now();
    // Adaptive low noise floor catches softer syllables without uploading idle noise.
    const threshold=Math.max(.012,Math.min(.035,noiseFloor*2.8));
    const loud=level>threshold;
    if(!recorder&&!loud)noiseFloor=.95*noiseFloor+.05*level;
    if(loud){
     if(!recorder){
      try{
       recorder=new w.MediaRecorder(media);started=now;voiced=0;chunks=[];discard=false;utteranceReview=ui.isBusy()?null:ui.review();
       recorder.ondataavailable=e=>{if(e.data.size)chunks.push(e.data);};
       recorder.onerror=()=>fail('Microphone recording failed.');
       recorder.onstop=()=>{if(!active||token!==generation)return;const type=recorder?.mimeType||'audio/webm';recorder=null;
        if(discard||voiced<200){cleanupCapture();resume();return;}
        complete('',new w.Blob(chunks,{type}),utteranceReview);
       };
       recorder.start();state(strings('Speech detected… listening until you pause.','Awaz mil rahi hai… rukne tak sun raha hun.'));
      }catch(_){fail('Could not record this utterance.');return;}
     }
     voiced+=50;lastVoice=now;prompted=false;armIdle();
    }
    if(recorder&&recorder.state==='recording'){
     if(now-started>28000){discard=true;ui.append(strings('That command was too long. Please repeat it in one shorter sentence.','Command bohat lambi thi. Dobara mukhtasar bolain.'));clearInterval(frameTimer);recorder.stop();}
     else if(now-lastVoice>1100){clearInterval(frameTimer);recorder.stop();}
    }
   },50);
  }catch(error){if(active&&token===generation)fail(error?.message||'Microphone permission denied or unavailable.');}
  finally{if(token===generation)starting=false;}
 }
 function resume(){
  if(!active||processing||transfer)return;
  if(Date.now()>=deadline){goodbye();return;}
  if(queued){
   if(ui.isBusy())return;
   const message=queued;queued=null;clearIdle();
   // A command spoken while another action was pending MUST NOT approve a
   // review that was not visible during that utterance.
   ui.send(message,null,generation);
  }
  if(!ui.isBusy()&&!idleTimer&&!endTimer)armIdle();
  if(speech||stream||recorder||starting)return;
  listenState();
  if(ui.config()?.speech==='browser')beginBrowser(generation);else beginRecorder(generation);
 }
 function start(expiry,choice,resumedQueue=null){
  if(active)return;const cfg=ui.config();if(!cfg)return;
  clearHandoff();active=true;processing=false;transfer=false;prompted=false;queued=resumedQueue;++generation;
  if(choice==='ur'||choice==='en')replyLanguage=choice;
  deadline=Math.min(expiry||Date.now()+MAX_SESSION,Date.now()+MAX_SESSION);
  hardTimer=setTimeout(goodbye,Math.max(0,deadline-Date.now()));
  ui.append(strings('Hands-free microphone on. Nearby speech may be heard. I run one command at a time and can queue your next command. Click the mic or say goodbye to stop. I will ask before saving forms.','Hands-free mic on hai. Qareeb ki awaz bhi sun sakta hun. Commands bari bari chalaun ga, agli command queue ho sakti hai. Mic dabayen ya Allah Hafiz kahen to band hoga. Save se pehle tasdeeq mangun ga.'));
  ui.append(strings('Do not speak passwords, API keys or other private credentials. Voice sent for transcription is processed by the selected speech service.','Passwords, API keys ya private credentials na bolain. Voice selected speech service transcription ke liye process karti hai.'));
  if(cfg.retain_raw_audio===true&&cfg.speech!=='browser')ui.append(strings('Original recordings are retained privately (up to 7 days).','Original recordings private storage mein zyada se zyada 7 din ke liye save hongi.'));
  resume();
 }
 function handoff(token){
  if(!active||!token)return;const cfg=ui.config();try{
   w.sessionStorage.setItem(SESSION,JSON.stringify({token,scope:ui.root.dataset.dragScope,project:cfg.project,deadline,replyLanguage,queued,repeatNeeded:!queued&&(processing||!!preview||!!recorder)}));transfer=true;stop(true);
  }catch(_){stop();}
 }
 function restore(token,authorized){
  if(active)return;let data;try{data=JSON.parse(w.sessionStorage.getItem(SESSION)||'null');}catch(_){}clearHandoff();
  if(!authorized||!token||!data||data.token!==token||!ui.root.dataset.dragScope||data.scope!==ui.root.dataset.dragScope||data.project!==ui.config()?.project||data.deadline<=Date.now())return;
  // Browser may require a fresh user gesture/permission after document navigation.
  // If blocked, fail closed and explicitly ask the user to restart.
  const next=typeof data.queued==='string'&&data.queued.length<=2000?data.queued:null;
  start(data.deadline,data.replyLanguage==='ur'?'ur':'en',next);
  if(data.repeatNeeded)ui.append(strings('If you were speaking during navigation, please repeat the unfinished command.','Page change hote waqt command adhoori reh gayi ho to dobara bolain.'));
 }
 w.addEventListener('pagehide',()=>stop(transfer));
 w.document.addEventListener('visibilitychange',()=>{if(w.document.hidden&&active&&!transfer)stop();});
 return {get active(){return active;},get session(){return generation;},get language(){return replyLanguage;},start,stop,resume,handoff,restore,observe,finish:goodbye};
};
})(window);
