'use strict';
// Deterministic clock tests for actual shared browser coordinator. The test
// counts network-callback invocations, not timers used only for local readiness.
const assert=require('node:assert/strict'),fs=require('node:fs'),vm=require('node:vm');
let now=0,id=0,timers=new Map(),requests=[];
const document={hidden:false},window={},navigator={onLine:true};
const events=new Map();
function $(target){
 if(!events.has(target))events.set(target,new Map());
 const handlers=events.get(target);
 return {on(names,fn){for(const name of names.split(' ')){const kind=name.split('.')[0];if(!handlers.has(kind))handlers.set(kind,[]);handlers.get(kind).push(fn);}return this;},
 trigger(name,args=[]){for(const fn of handlers.get(name.split('.')[0])||[])fn({},...args);return this;}};
}
$.when=function(){const x={fail(){return x;},always(fn){fn();return x;}};return x;};
const env={jQuery:$,window,document,navigator,Date:{now:()=>now},
 setTimeout(fn,delay){const token=++id;timers.set(token,{at:now+delay,fn});return token;},clearTimeout(token){timers.delete(token);}};
function tick(ms){const end=now+ms;let runs=0;while(true){
 const next=[...timers].filter(([,t])=>t.at<=end).sort((a,b)=>a[1].at-b[1].at||a[0]-b[0])[0];
 if(!next)break;
 if(++runs>10000)throw new Error('Timer loop');
 timers.delete(next[0]);now=next[1].at;next[1].fn();
 }now=end;
}
vm.runInNewContext(fs.readFileSync(require.resolve('../../public/js/blue-realtime-sync.js'),'utf8'),env);
const sync=$.blueModuleSync;let taskReady=true;
sync.register('employee-tasks',()=>requests.push('tasks'),()=>taskReady);
sync.register('notification-inbox',()=>requests.push('inbox'),undefined,{topics:['inbox','tasks'],special:true});
sync.register('app-branding',()=>requests.push('branding'),undefined,{topics:['branding'],special:true,fallbackMs:120000});
sync.register('plot-map',()=>requests.push('plots'),undefined,{topics:['plots'],fallbackMs:60000});
sync.connection(true);tick(500);
assert.deepEqual(requests.sort(),['branding','inbox','plots','tasks']);
requests=[];tick(3600000);assert.deepEqual(requests,[]);assert.equal(timers.size,0);
$(window).trigger('focus');$(document).trigger('visibilitychange');tick(1000);assert.deepEqual(requests,[]);
for(let i=0;i<6;i++)sync.invalidate('tasks');
sync.invalidate('untrusted-url');tick(500);assert.deepEqual(requests.sort(),['inbox','tasks']);
requests=[];sync.invalidate('branding');tick(500);assert.deepEqual(requests,['branding']);
requests=[];document.hidden=true;$(document).trigger('visibilitychange');sync.invalidate('tasks');tick(90000);assert.deepEqual(requests,[]);
document.hidden=false;$(document).trigger('visibilitychange');tick(500);assert.deepEqual(requests.sort(),['inbox','tasks']);
requests=[];taskReady=false;sync.invalidate('tasks');tick(2000);assert.deepEqual(requests,['inbox']);taskReady=true;tick(900);assert.deepEqual(requests,['inbox','tasks']);
requests=[];sync.connection(false);tick(29000);assert.deepEqual(requests,[]);
tick(1500);assert.deepEqual(requests.sort(),['inbox','tasks']);
requests=[];sync.connection(true);sync.connection(true);tick(500);assert.deepEqual(requests.sort(),['branding','inbox','plots','tasks']);
requests=[];tick(180000);assert.deepEqual(requests,[]);
navigator.onLine=false;$(window).trigger('offline');sync.invalidate('tasks');tick(60000);assert.deepEqual(requests,[]);
navigator.onLine=true;$(window).trigger('online');tick(500);assert.deepEqual(requests.sort(),['branding','inbox','plots','tasks']);
requests=[];sync.stop();sync.connection(false);sync.invalidate('tasks');tick(180000);assert.deepEqual(requests,[]);assert.equal(timers.size,0);
console.log('Realtime coordinator: 1 hour healthy idle = zero timed requests; scoped burst dedupe, dirty hidden/busy deferral, disconnect fallback/reconnect and auth-stop passed.');
