'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
let JSDOM;try{({JSDOM}=require('jsdom'));}catch(e){if(e.code!=='MODULE_NOT_FOUND')throw e;console.log('SKIP optional jsdom dependency');process.exit(0);}
const read=p=>fs.readFileSync(path.join(__dirname,'../..',p),'utf8');
const dom=new JSDOM(`<!doctype html><form id="journalForm"><input name="_token" value="qa">
<select id="bookingAgreement" name="booking_agreement_id"><option value="">General</option>
<option value="1" data-agreed="80000" data-dealer="Dealer One" data-booking="BK1" data-summary-url="/summary/1" data-revision-url="/revision/1">One</option>
<option value="2" data-agreed="60000" data-dealer="Dealer Two" data-booking="BK2" data-summary-url="/summary/2" data-revision-url="/revision/2">Two</option></select>
<div id="cvGeneralCommissionLines"><input name="accounts[]" value="12"><input name="credit[]" value="25"></div>
<div id="cvAutomaticBookingCommission" class="d-none"><input id="cvAgreedCommission"><input id="cvCreatedCommission"><input id="cvRemainingCommission"><input id="cvAutomaticDealer"><input type="number" id="cvBookingCommissionAmount" name="commission_amount">
<div id="cvBookingCommissionMessage"></div><button type="button" id="cvRevisionToggle"></button><div id="cvRevisionFields"><input id="cvProposedAgreement"><input id="cvRevisionReason"><button type="button" id="cvRequestRevision"></button></div>
<table><tbody id="cvInlineHistoryRows"></tbody></table><span id="cvInlineHistoryCount"></span></div>
<span id="cvAvailableCommission"></span><button type="button" id="cvShowAgreementDetail"></button><div id="cvAgreementDetailModal"><div id="cvBookingContext"><span data-cv-context="dealer"></span></div><div id="cvAgreementSummary"></div><div id="cvHistoricalNotice"></div></div></form>`,{runScripts:'outside-only',url:'https://fixture.invalid/'});
const w=dom.window;w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));const $=w.jQuery;
const requests=[];let confirm,invalid=0;
$.fn.modal=function(cmd){this.toggleClass('show',cmd==='show');return this;};
$.cvActionFeedback={confirm(){return new Promise(r=>confirm=r);},invalid(){invalid++;},show(){},server(){}};
$.ajax=function(options){const d=$.Deferred(),req={options,d,abort(){req.aborted=true;}};requests.push(req);return d.promise(req);};
w.eval(read('public/js/commission-booking-selector.js'));
const wait=()=>new Promise(r=>setTimeout(r,20));
(async()=>{
 await wait();assert.equal(requests.length,0);
 $('#bookingAgreement').val('1').trigger('change');assert.equal(requests.length,1);assert.equal($('#cvAutomaticDealer').val(),'Dealer One');assert.equal($('#cvGeneralCommissionLines :input').first().prop('disabled'),true);
 $('#bookingAgreement').val('2').trigger('change');assert.equal(requests[0].aborted,true);
 requests[0].d.resolve({agreed:'80000',available:'80000',created:'0',remaining:'80000',rows:[]});assert.equal($('#cvAutomaticDealer').val(),'Dealer Two');assert.equal($('#cvBookingCommissionAmount').val(),'');
 requests[1].d.resolve({agreed:'60000',available:'30000',created:'20000',remaining:'40000',total:1,revision_version:'rev2',rows:[{number:'CV-1',date:'2026-12-27',credit:'20000',state:'Draft / reserved'}]});
 assert.equal($('#cvBookingCommissionAmount').val(),'30000');assert.equal($('#cvBookingCommissionAmount').data('verifiedAvailable'),'30000');assert.equal($('#cvRemainingCommission').val(),'40,000.00');assert.match($('#cvInlineHistoryRows').text(),/CV-1.*Draft \/ reserved/);
 const serialized=$('#journalForm').serialize();assert.match(serialized,/commission_amount=30000/);assert.doesNotMatch(serialized,/accounts/);
 $('#cvRevisionToggle').trigger('click');$('#cvProposedAgreement').val('65000');$('#cvRevisionReason').val('Reviewed changed agreement');
 $('#cvRequestRevision').trigger('click');confirm(false);await wait();assert.equal(requests.length,2);
 $('#cvRequestRevision').trigger('click');confirm(true);await wait();assert.equal(requests[2].options.url,'/revision/2');assert.equal(requests[2].options.data.expected_version,'rev2');assert.equal(requests[2].options.data.amount,'65000');
 requests[2].d.resolve({message:'Submitted'});assert.equal($('#cvBookingCommissionAmount').data('verifiedAvailable'),undefined);
 requests[3].d.reject({status:503},'error');assert.equal($('#cvBookingCommissionAmount').data('verifiedAvailable'),undefined);assert.match($('#cvBookingCommissionMessage').text(),/Unable to verify/);
 $('#bookingAgreement').val('').trigger('change');assert.equal($('#cvGeneralCommissionLines :input').first().prop('disabled'),false);assert.equal($('#cvBookingCommissionAmount').prop('disabled'),true);
 console.log('Commission selector: derived dealer/amount/history, stale quote rejection, explicit revision confirmation, safe fallback PASS');w.close();
})().catch(e=>{console.error(e);w.close();process.exitCode=1;});
