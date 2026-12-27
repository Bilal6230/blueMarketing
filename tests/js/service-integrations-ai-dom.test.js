/* One existing AI row / modal, independent Robin and CRM forms, no live provider calls. */
'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
let JSDOM;try{({JSDOM}=require('jsdom'));}catch(e){if(e.code!=='MODULE_NOT_FOUND'||!e.message.includes("'jsdom'"))throw e;console.log('SKIP: optional service integration UI test requires jsdom.');process.exit(0);}
const root=path.join(__dirname,'../..'),read=p=>fs.readFileSync(path.join(root,p),'utf8');
let form=read('resources/views/admin/settings/erp-assistant.blade.php');
form=form.slice(form.indexOf('<form '),form.indexOf('@push(\'script\')')).replace("{{ route('erp-assistant.save') }}",'/admin/erp-assistant/settings').replace('@csrf','<input name="_token" value="fixture-token" type="hidden">').replace(/@can\('update setting'\)|@endcan/g,'');
let service=read('resources/views/admin/service_integrations.blade.php');
service=service.slice(service.indexOf('<div class="tab-pane')).replace(/\{\{ \(\$serviceIntegrationTabActive .*? \}\}/,'active').replace(/\{\{ \(\$erpAssistantTabActive .*? \}\}/,'1').replace(/@include\('admin\.partials\.table-skeleton-rows'[^]*?\)/,'').replace("@include('admin.settings.erp-assistant')",form);
let js=read('resources/views/admin/service_integrations_script.blade.php').replace(/^<script>|\s*<\/script>\s*$/g,'');
const meta={ai:{provider:{secret:false},model:{secret:false},api_key:{secret:true},enabled:{secret:false}},pusher:{app_id:{secret:false},key:{secret:false},secret:{secret:true},cluster:{secret:false}}};
const fixtures={'const fields=':JSON.stringify(meta),'const profiles=':'{}','const aiProfiles=':JSON.stringify({groq:'Groq',openai:'OpenAI'}),'const writable=':'true','const saveUrl=':JSON.stringify('/admin/setting/service-integrations/SERVICE'),'const testUrl=':JSON.stringify('/admin/setting/service-integrations/SERVICE/test')};
js=js.split('\n').map(line=>{const k=Object.keys(fixtures).find(x=>line.trim().startsWith(x));return k?' '+k+fixtures[k]+';':line;}).join('\n').replace("@json(route('setting.service-integrations.index'))",JSON.stringify('/admin/setting/service-integrations')).replaceAll('@json(csrf_token())',JSON.stringify('fixture-token'));
const dom=new JSDOM('<meta name="csrf-token" content="fixture-token">'+service,{url:'https://fixture.invalid/admin/setting?tab=erp-assistant-settings',runScripts:'outside-only'}),w=dom.window;
w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));const $=w.jQuery;
$.fn.modal=function(arg){if(arg==='hide'){this.trigger('hide.bs.modal');this.removeClass('show').trigger('hidden.bs.modal');}else this.addClass('show').trigger('shown.bs.modal');return this;};
const saved=[],reads=[];
let robin={name:'Robin',mode:'live',enabled:true,provider:'groq',model:'openai/gpt-oss-20b',has_key:true,revision:3,mock_allowed:true,speech:'groq',daily_limit:80};
let crm={revision:1,source:'database',present:{provider:true,model:true,api_key:true,enabled:true},values:{provider:'groq',model:'openai/gpt-oss-20b',enabled:'0'},last_tested_at:null};
let pusher={revision:0,source:'environment',present:{app_id:false,key:false,secret:false,cluster:true},values:{cluster:'mt1'},last_tested_at:null};
$.getJSON=function(url){reads.push(url);return $.Deferred().resolve(url.includes('erp-assistant/settings')?{...robin}:{services:{ai:crm,pusher},assistant:{...robin}}).promise();};
$.ajax=function(o){
 saved.push(o);
 if(o.url==='/admin/erp-assistant/settings'){robin={...robin,name:'Atlas',revision:4};}
 else if(o.url==='/admin/setting/service-integrations/ai'){crm={...crm,revision:2,values:{...crm.values,enabled:'1'}};}
 else if(o.url==='/admin/setting/service-integrations/pusher'){pusher={...pusher,revision:1,source:'database',present:{app_id:true,key:true,secret:true,cluster:true},values:{cluster:'ap2'}};}
 return $.Deferred().resolve({success:true,message:'Saved'}).promise();
};
$.blueUiFeedback={validate:()=>true,confirm:()=>Promise.resolve(true),notify(){},failure(_f,_x,message){throw Error(message);}};
w.eval(read('public/js/erp-assistant-settings.js'));w.eval(js);
const wait=()=>new Promise(r=>setTimeout(r,35));
(async()=>{
 await wait();await wait();
 assert.equal($('#si-table [data-service=ai]').length,1);
 assert.match($('#si-table [data-service=ai]').text(),/Robin: Live/);assert.match($('#si-table [data-service=ai]').text(),/CRM: Disabled/);
 assert.equal($('.si-unified-content').closest('.modal').hasClass('show'),true);
 const $rf=$('#erp-assistant-config'),$mf=$('.si-unified-content > form').not($rf);
 assert.equal($mf.length,1);assert.equal($rf.parent()[0],$mf.parent()[0]);assert.equal($rf.find('form').length,0);assert.equal($mf.find('form').length,0);
 assert.equal($rf.prop('hidden'),false);assert.equal($mf.prop('hidden'),true);
 assert.equal($rf.find('[name=api_key]').val(),'');
 assert.match($rf.find('[name=api_key]').attr('placeholder'),/Configured/);
 $rf.find('[name=name]').val('Atlas');$rf.trigger('submit');await wait();await wait();
 assert.equal(saved.length,1);assert.equal(saved[0].url,'/admin/erp-assistant/settings');assert.match(saved[0].data,/name=Atlas/);
 assert.match(saved[0].data,/enabled=1/);
 assert.match($('#si-table [data-service=ai]').text(),/Atlas: Live/);
 assert.equal($('[data-ai-config-section=robin]').text(),'Atlas Assistant');
 assert.equal($rf.find('[data-assistant-display-name]').first().text(),'Atlas');
 $('[data-ai-config-section=crm]').trigger('click');await wait();
 assert.equal($rf.prop('hidden'),true);assert.equal($mf.prop('hidden'),false);
 $mf.find('[name=enabled]').val('1');$mf.trigger('submit');await wait();await wait();
 assert.equal(saved.length,2);assert.equal(saved[1].url,'/admin/setting/service-integrations/ai');assert.equal(saved[1].data.values.enabled,'1');assert.equal(saved[1].data.values.name,undefined);
 assert.equal(saved[1].data.values.api_key,'');
 $('#si-table [data-service=pusher] button').first().trigger('click');await wait();
 assert.equal($('[data-ai-config-section=robin]').parent().prop('hidden'),true);
 assert.equal($rf.prop('hidden'),true);assert.equal($mf.prop('hidden'),false);
 for(const [k,v] of Object.entries({app_id:'123',key:'fixture-pusher-key',secret:'fixture-pusher-secret',cluster:'ap2'}))$mf.find('[name='+k+']').val(v);
 $mf.trigger('submit');await wait();await wait();
 assert.equal(saved[2].url,'/admin/setting/service-integrations/pusher');
 assert.match($('#si-table [data-service=pusher]').text(),/Database/);
 console.log('Unified AI settings DOM: single AI row/modal, sibling independent forms, direct link, masked credentials, separate saves and Pusher configuration pass.');
})().catch(e=>{console.error(e);process.exitCode=1;}).finally(()=>w.close());
