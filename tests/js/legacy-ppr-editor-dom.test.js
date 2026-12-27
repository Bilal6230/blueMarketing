'use strict';
const assert=require('node:assert/strict'), fs=require('node:fs'),path=require('node:path');
let JSDOM;try{({JSDOM}=require('jsdom'));}catch(e){if(e.code!=='MODULE_NOT_FOUND')throw e;console.log('SKIP optional jsdom dependency');process.exit(0);}
const root=path.join(__dirname,'../..'),read=p=>fs.readFileSync(path.join(root,p),'utf8');
const blade=read('resources/views/admin/finance/voucher/plot_receipt_workspace.blade.php');
const modal=read('resources/views/admin/finance/voucher/legacy_ppr_edit_modal.blade.php')
 .replace(/@can\('finance ppr edit'\)|@endcan/g,'').replace('@csrf','<input name="_token" value="qa">')
 .replace(/@foreach\(getPakistanBanks\(\) as \$bank\).*?@endforeach/,'<option value="1">Bank</option>');
const dom=new JSDOM('<!doctype html><meta name="csrf-token" content="qa"><div id="plotReceiptApp" data-legacy-edit-base="/legacy"><button class="pr-legacy-edit">Edit</button><button class="pr-legacy-delete">Delete</button></div>'+modal,{runScripts:'outside-only',url:'https://fixture.invalid/'});
const w=dom.window;
w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));const $=w.jQuery;
const requests=[],popups=[],notifications=[];let confirm,refreshes=0,resolveModal,fail=false;
const original={reference:'REF',date:'2026-12-27',amount:'900.00',payment_type:1,description:'Original'};
$.fn.modal=function(command){if(command==='hide')this.trigger('hidden.bs.modal');return this;};
$.blueUiFeedback={validate(form){return form[0].checkValidity();},confirm(){return new Promise(r=>{confirm=r;});}};
$.blueValidationFeedback={showErrors(){}};
$.financeVoucherFeedback={error(xhr){return xhr.responseJSON?.message||'Error';}};
$.ajax=function(opt){requests.push(opt);const d=$.Deferred();setTimeout(()=>fail?d.reject({status:422,responseJSON:{message:'Invalid amount',errors:{amount:['Invalid amount']}}}):d.resolve({message:'Saved'}),0);return d.promise();};
w.Swal={fire(opt){popups.push(opt);return new Promise(r=>{resolveModal=r;});}};
const src=blade.slice(blade.indexOf(' // Existing legacy PPR records'),blade.indexOf(' var loadBookings=function(){'))
 .replace(/@can\('finance ppr (?:edit|delete)'\)|@endcan/g,'').replace("@json(route('booking.customer.destroy'))",JSON.stringify('/delete'));
w.eval(`(function($){var $root=$('#plotReceiptApp'),ajax=(url,method)=>{window._gets.push(url);return $.Deferred().resolve(window._original).promise();},
 notify=(kind,message)=>window._notifications.push([kind,message]),loadHistory=()=>window._refresh();
 ${src}})(jQuery);`);
w._gets=[];w._original=original;w._notifications=notifications;w._refresh=()=>refreshes++;
const record={print_source_id:42,number:'PPR-42',customer:'Customer',plot:'R-1'};
$('.pr-legacy-edit,.pr-legacy-delete').data('receipt',record);
const wait=()=>new Promise(r=>setTimeout(r,20));
(async()=>{
 $('.pr-legacy-edit').trigger('click');await wait();assert.deepEqual(w._gets,['/legacy/42']);
 const $f=$('#prLegacyEditForm');assert.equal($f.find('[name=reference]').val(),'REF');assert.equal($f.find('[name=bank_id]').prop('disabled'),true);
 $f.find('[name=amount]').val('1100');$f.trigger('submit');assert.equal(requests.length,0);confirm(false);await wait();
 assert.equal(requests.length,0);assert.equal($f.find('[name=amount]').val(),'1100');
 fail=true;$f.trigger('submit');confirm(true);await wait();assert.equal(requests.length,1);assert.equal(refreshes,0);assert.equal($f.find('[name=amount]').val(),'1100');assert.equal(notifications.at(-1)[0],'danger');
 fail=false;$f.trigger('submit');confirm(true);await wait();assert.equal(requests[1].url,'/legacy/42');assert.match(requests[1].data,/amount=1100/);assert.equal(refreshes,1);
 $('.pr-legacy-delete').trigger('click');assert.equal(popups.length,1);resolveModal({isConfirmed:false});await wait();assert.equal(requests.length,2);
 $('.pr-legacy-delete').trigger('click');resolveModal({isConfirmed:true,value:'QA correction'});await wait();assert.equal(requests[2].url,'/delete');assert.equal(requests[2].data.id,42);assert.equal(refreshes,2);
 console.log('PASS canonical PPR original receipt modal: identity, validation, confirmation/cancel, failure retention, edit/delete refresh');
 w.close();
})().catch(e=>{console.error(e);w.close();process.exitCode=1;});
