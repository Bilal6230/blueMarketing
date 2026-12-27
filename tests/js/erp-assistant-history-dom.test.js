'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
let JSDOM;try{({JSDOM}=require('jsdom'));}catch(e){if(e.code!=='MODULE_NOT_FOUND')throw e;console.log('SKIP jsdom');process.exit();}
const read=p=>fs.readFileSync(path.join(__dirname,'../..',p),'utf8');
const markup=read('resources/views/admin/partials/erp-assistant.blade.php').split('<link rel=')[0];
const dom=new JSDOM('<meta name="csrf-token" content="test"><body>'+markup+'</body>',{url:'https://fixture.invalid/admin/dashboard',runScripts:'outside-only',pretendToBeVisual:true});
const w=dom.window;w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));const $=w.jQuery;
const root=$('#erp-assistant'),chat={id:'11111111-1111-4111-8111-111111111111',title:'Conversation'};
const other={id:'22222222-2222-4222-8222-222222222222',title:'New chat'};
let active=chat,reads=[],writes=[];
$.getJSON=(url,data)=>{reads.push([url,data]);let payload;
 if(url===root.attr('data-status'))payload={enabled:true,mode:'mock',project:1,history_enabled:true,chat:active,documents:[]};
 else if(url===root.attr('data-chat-messages'))payload={chat:active,messages:data.before?[{id:1,type:'user',content:'Older'}]:[{id:2,type:'user',content:'<b>literal</b>'},{id:3,type:'assistant',content:'Reply',feedback_allowed:true}],before:data.before?null:1};
 else if(url===root.attr('data-chats'))payload={chats:[chat,other],next_page:null};
 else throw Error(url);
 return $.Deferred().resolve(payload).promise();
};
$.ajax=o=>{writes.push(o);let response={success:true};
 if(o.url===root.attr('data-chat-new')){active=other;response={chat:active,documents:[]};}
 else if(o.url===root.attr('data-chat-select')){active=chat;response={chat:active,documents:[]};}
 return $.Deferred().resolve(response).promise();
};
w.ErpAssistantVoice=()=>({stop(){},restore(){},observe(){return'en';},resume(){},language:'en'});
w.eval(read('public/js/erp-assistant.js'));
const wait=()=>new Promise(r=>setTimeout(r,35));
(async()=>{
 await wait();assert.equal(reads.length,1);
 root.find('.erp-ai-float').trigger('click');await wait();assert.equal(reads.length,2);
 assert.equal(root.find('[data-ai-messages] b').length,0);assert.match(root.find('[data-ai-messages]').text(),/<b>literal<\/b>/);
 root.find('[data-ai-more-messages]').trigger('click');await wait();assert.match(root.find('[data-ai-messages]').text(),/^Older/);
 root.find('[data-ai-feedback=like]').trigger('click');assert.equal(writes.at(-1).data.chat_session_id,chat.id);
 root.find('[data-ai-previous-chats]').trigger('click');await wait();assert.equal(root.find('[data-ai-select-chat]').length,2);
 root.find('[data-ai-new-chat]').trigger('click');await wait();assert.equal(active.id,other.id);
 assert.equal(reads.at(-1)[1].chat_session_id,other.id);
 const n=reads.length;await wait();assert.equal(reads.length,n);
 console.log('History DOM: lazy scoped paging, plain text, feedback, new chat and no idle requests passed.');
 w.close();
})().catch(e=>{console.error(e);w.close();process.exitCode=1;});
