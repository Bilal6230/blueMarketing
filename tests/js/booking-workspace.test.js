'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
let JSDOM;try{({JSDOM}=require('jsdom'));}catch(e){if(e.code!=='MODULE_NOT_FOUND')throw e;console.log('SKIP: optional jsdom dependency missing');process.exit(0);}
const root=path.join(__dirname,'../..'),read=p=>fs.readFileSync(path.join(root,p),'utf8');
const url='https://example.test/admin/booking/workspace?tab=';
function fragment(tab){
 return '<style data-plot-workspace-style>.fixture-'+tab+'{height:20px}</style><div class="content-wrapper" data-booking-tab="'+tab+'"><div class="bm-booking-heading"><h1>Plot Management</h1><nav class="bm-booking-workspace-tabs">'+['proposal','draft','sale'].map(t=>'<a href="'+url+t+'"'+(t===tab?' aria-current="page"':'')+'>'+t+'</a>').join('')+'</nav></div><table id="'+(tab==='sale'?'bmBookingTable':'bmAccountDirectory')+'"><thead><tr><th>Heading</th></tr></thead><tbody><tr><td>'+tab+' record</td></tr></tbody></table><footer>Pagination</footer><script>window.badScript=true</script>'+(tab==='draft'?'<script type="application/json" id="draft-bank-candidates">{"cheque":[]}</script>':'')+'</div>'+(tab==='sale'?'<div id="bmBookingWorkspaceModals"><div class="modal" id="editSale"></div></div>':'');
}
const dom=new JSDOM('<html><head></head><body><div id="robin">chat stays</div><div class="main-content page-content">'+fragment('proposal')+'</div><div id="siteFooter">footer stays</div></body></html>',{url:url+'proposal',runScripts:'outside-only'});
const w=dom.window;w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));const $=w.jQuery;
w.eval(read('public/js/blue-table-skeleton.js'));
let mounts=[],disposed=[],requests=[],messages=[];
$.blueAccountDirectoryMount=()=>{const t=$('[data-booking-tab]').attr('data-booking-tab');mounts.push(t);return ()=>disposed.push(t);};
$.bookingProposalMount=()=>()=>{};$.bookingProposalEditorMount=()=>()=>{};
$.bookingDraftMount=()=>{};$.bookingSaleMount=()=>mounts.push('sale');
$.bookingSaleDeleteMount=()=>{};$.bookingCancellationMount=()=>{};
$.bookingSaleDispose=()=>disposed.push('sale');
$.blueUiFeedback={notify:(type,message)=>messages.push(message)};
$.ajax=options=>{let d=$.Deferred(),p=d.promise();p.abort=()=>d.reject({},'abort');requests.push({options,d,p});return p;};
w.eval(read('public/js/booking-workspace.js'));
const wait=()=>new Promise(r=>setTimeout(r,20));
function click(tab){$('.bm-booking-workspace-tabs a').filter(function(){return this.href===url+tab;}).trigger('click');}
(async()=>{
 await wait();assert.deepEqual(mounts,['proposal']);
 const robin=$('#robin')[0],footer=$('#siteFooter')[0];
 click('draft');assert.equal(requests.length,1);assert.equal(requests[0].options.headers['X-Booking-Workspace'],'fragment');
 assert.equal($('.bm-cell-skeleton-row').length,10);assert.equal($('thead').text(),'Heading');assert.equal($('footer').text(),'Pagination');
 requests[0].d.resolve(fragment('draft'));
 assert.deepEqual(mounts,['proposal','draft']);assert.deepEqual(disposed,['proposal']);
 assert.equal(w.location.href,url+'draft');assert.equal($('#draft-bank-candidates').length,1);assert.equal(w.badScript,undefined);assert.equal($('[data-booking-tab] script:not([type="application/json"])').length,0);
 assert.equal($('#robin')[0],robin);assert.equal($('#siteFooter')[0],footer);
 click('sale');requests[1].d.resolve(fragment('sale'));
 assert.equal($('#editSale').length,1);assert.equal(w.location.href,url+'sale');
 click('proposal');click('draft');assert.equal(requests.length,4);
 requests[2].d.resolve(fragment('proposal'));requests[3].d.resolve(fragment('draft'));
 assert.equal(w.location.href,url+'draft');assert.deepEqual(mounts,['proposal','draft','sale','draft']);assert.equal($('#bmBookingWorkspaceModals').length,0);
 click('sale');requests[4].d.reject({status:403},'error');
 assert.equal(w.location.href,url+'draft');assert.equal($('tbody').text(),'draft record');assert.match(messages.pop(),/do not have access/);
 w.history.back();await wait();assert.equal(requests.length,6);requests[5].d.resolve(fragment('sale'));assert.equal(w.location.href,url+'sale');
 $('#editSale').addClass('show');click('proposal');assert.equal(requests.length,6);assert.match(messages.pop(),/finish the current booking action/);
 $('#editSale').removeClass('show');click('proposal');requests[6].d.resolve(fragment('draft'));assert.equal(w.location.href,url+'sale');assert.match(messages.pop(),/Unable to open/);
 $(w.document).trigger('bm:booking-stage-advanced',['proposal']);await wait();assert.equal(requests.length,8);requests[7].d.resolve(fragment('proposal'));assert.equal(w.location.href,url+'proposal');
 $(w.document).trigger('bm:booking-stage-advanced',['draft']);await wait();assert.equal(requests.length,9);requests[8].d.resolve(fragment('draft'));assert.equal(w.location.href,url+'draft');
 console.log('Plot workspace DOM: same document, table body skeleton, scoped payload, stale/denied response, modal guard, back navigation, mount/disposal passed.');
 dom.window.close();
})().catch(e=>{console.error(e);dom.window.close();process.exitCode=1;});
