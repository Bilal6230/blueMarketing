'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
let JSDOM;
try{({JSDOM}=require('jsdom'));}catch(error){console.log('SKIP optional jsdom fixture: install a local jsdom dev dependency to run the full Pusher inbox DOM test.');process.exit(0);}
const dom=new JSDOM(`<!doctype html><meta name="csrf-token" content="test"><meta name="blue-app-branding-url" content="/branding">
<div id="bm-notification-inbox" data-alert-scope="qa" data-list="/notifications" data-realtime="/realtime" data-auth="/auth">
<button id="bm-inbox-nav" class="bm-inbox-trigger"><span class="bm-inbox-count"></span></button>
<button id="bm-inbox-float" class="bm-inbox-trigger"><span class="bm-inbox-count"></span></button>
<div id="bm-inbox-panel" hidden><button class="bm-inbox-close"></button><button class="bm-inbox-all"></button><div class="bm-inbox-items"></div><div class="bm-inbox-state"></div></div></div>`,
 {url:'https://erp.example.test/admin/employee-tasks',runScripts:'outside-only',pretendToBeVisual:true});
const win=dom.window;
const load=file=>win.eval(fs.readFileSync(path.join(__dirname,'../..',file),'utf8'));
(async()=>{
 load('public/template/admin/plugins/jquery/jquery.min.js');
 // Let DOMContentLoaded settle before replacing window timers.
 await new Promise(resolve=>win.setTimeout(resolve,20));
 const $=win.jQuery;
 let hidden=false;
 Object.defineProperty(win.document,'hidden',{configurable:true,get:()=>hidden});
 let now=0,id=0,timers=new Map(),requests=[],rejectInbox=false;
 win.Date.now=()=>now;
 win.setTimeout=(fn,delay=0)=>{const token=++id;timers.set(token,{at:now+Number(delay||0),fn});return token;};
 win.clearTimeout=token=>timers.delete(token);
 function tick(ms){const end=now+ms;let runs=0;while(true){const next=[...timers].filter(([,t])=>t.at<=end).sort((a,b)=>a[1].at-b[1].at||a[0]-b[0])[0];if(!next)break;if(++runs>10000)throw Error('Timer loop');timers.delete(next[0]);now=next[1].at;next[1].fn();}now=end;}
 let pusher;
 class Bus{constructor(){this.handlers={};}bind(event,fn){this.handlers[event]=fn;}emit(event,data){this.handlers[event]?.(data);}}
 win.Pusher=class {constructor(key,options){assert.equal(key,'fixture');assert.equal(options.channelAuthorization.endpoint,'/auth');pusher=this;this.connection=new Bus();this.channel=new Bus();}subscribe(name){assert.equal(name,'private-inbox-test');return this.channel;}disconnect(){this.connection.emit('state_change',{current:'disconnected'});}connect(){}};
 $.ajax=function(options){
  const url=String(options.url),name=url.split('?')[0];requests.push(name);
  const job=$.Deferred();
  let result={};
  if(name==='/realtime')result={enabled:true,key:'fixture',cluster:'ap2',channel:'private-inbox-test',event:'inbox.changed'};
  else if(name==='/branding')result={status:true,data:{sounds:{}}};
  else if(name==='/notifications')result={unread_count:0,highest_unread_priority:null,total:0,data:[],recent_alerts:[]};
  if(name==='/notifications'&&rejectInbox)job.reject({status:403});
  else job.resolve(result,'success',{getResponseHeader:()=>''});
  return job.promise();
 };
 load('public/js/blue-realtime-sync.js');load('public/js/blue-app-media.js');load('public/js/bm-notification-inbox.js');
 $.blueModuleSync.register('employee-tasks',()=>$.ajax({url:'/tasks'}),()=>true);
 $.blueModuleSync.register('plot-map',()=>$.ajax({url:'/map'}),()=>true,{topics:['plots'],fallbackMs:60000});
 tick(1000);
 assert.ok(pusher,'actual inbox initialized Pusher');
 assert.deepEqual(requests.sort(),['/branding','/notifications','/realtime']);
 pusher.channel.emit('pusher:subscription_succeeded');tick(1000);
 assert.equal($.blueModuleSync.isConnected(),true);
 assert.deepEqual(requests.sort(),['/branding','/branding','/map','/notifications','/notifications','/realtime','/tasks']);
 requests=[];tick(300000);assert.deepEqual(requests,[],'connected background idle makes no GETs');
 win.dispatchEvent(new win.Event('focus'));win.document.dispatchEvent(new win.Event('visibilitychange'));tick(1000);assert.deepEqual(requests,[]);
 for(let i=0;i<5;i++)pusher.channel.emit('module.changed',{module:'tasks'});
 pusher.channel.emit('inbox.changed',{});tick(1000);assert.deepEqual(requests.sort(),['/notifications','/tasks']);
 requests=[];pusher.channel.emit('module.changed',{module:'plots'});tick(1000);assert.deepEqual(requests,['/map']);
 requests=[];pusher.channel.emit('module.changed',{module:'branding'});tick(1000);assert.deepEqual(requests,['/branding']);
 requests=[];hidden=true;win.document.dispatchEvent(new win.Event('visibilitychange'));pusher.channel.emit('module.changed',{module:'tasks'});tick(90000);assert.deepEqual(requests,[]);
 hidden=false;win.document.dispatchEvent(new win.Event('visibilitychange'));tick(1000);assert.deepEqual(requests.sort(),['/notifications','/tasks']);
 requests=[];$('#bm-inbox-nav').trigger('click');assert.deepEqual(requests,['/notifications']); // explicit user action only
 requests=[];pusher.connection.emit('state_change',{current:'unavailable'});tick(31000);assert.deepEqual(requests.sort(),['/notifications','/tasks']);
 requests=[];pusher.channel.emit('pusher:subscription_succeeded');tick(1000);assert.deepEqual(requests.sort(),['/branding','/map','/notifications','/tasks']);
 requests=[];tick(300000);assert.deepEqual(requests,[]);
 rejectInbox=true;pusher.channel.emit('inbox.changed',{});tick(1000);assert.deepEqual(requests,['/notifications']);
 requests=[];tick(300000);assert.deepEqual(requests,[],'access denial stops background refresh');
 console.log('Actual inbox DOM/Pusher fixture: zero connected idle GETs, typed event reads, hidden deferral, user click, fallback/reconnect, access-denial stop passed.');
})().catch(error=>{console.error(error);process.exitCode=1;}).finally(()=>dom.window.close());
