/* Optional DOM integration test: node tests/js/booking-cancellation-dom.test.js
 * Requires jsdom (test-only), not an application dependency. Uses real Blade
 * markup and the application's shipped jQuery / shared UI adapter. */
'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs'), path=require('node:path');
let JSDOM;
try { ({JSDOM}=require('jsdom')); } catch (error) {
    if(error.code!=='MODULE_NOT_FOUND' || !error.message.includes("'jsdom'")) throw error;
    console.log('SKIP: optional cancellation DOM test requires jsdom; pure cancellation tests remain available.');
    process.exit(0);
}
const root=path.join(__dirname,'../..');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');
const blade=read('resources/views/admin/booking/index.blade.php');
const start=blade.indexOf('<div class="modal fade" id="actionBookingModal"');
const end=blade.indexOf('@endsection',start);
const html=blade.slice(start,end).replace('@csrf','<input name="_token" value="fixture-token">');
const state={sale:'3000000.00',paid:'800000.00',outstanding:'2200000.00',pending:0,cancelled:false,version:'v1'};
const dom=new JSDOM('<!doctype html><html><body><button class="btn-cancel-booking" data-id="42" data-total="3000000" data-final="1" data-booking-number="B-42" data-plot="R-42" data-customer="&lt;Customer&gt;" data-state-url="/fixture-state" data-post-url="/fixture-post">Cancel plot</button>'+html+'</body></html>',{runScripts:'outside-only',url:'https://fixture.invalid'});
const w=dom.window;
w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));
const $=w.jQuery;
let popups=[],posts=[],requests=[],toasts=[],refreshes=0,resolvePopup;
w.Swal={fire(options){popups.push(options);return new Promise(resolve=>{resolvePopup=resolve;});}};
w.toastr={error:m=>toasts.push(m),success:m=>toasts.push(m)};
$.fn.modal=function(action){if(action==='hide')this.trigger('hidden.bs.modal');return this;};
$.getJSON=function(url){const d=$.Deferred();requests.push(url);setTimeout(()=>d.resolve(state),0);const p=d.promise();p.abort=()=>d.reject({},'abort');return p;};
let failStale=false;
$.ajax=function(options){posts.push(options.data);const d=$.Deferred();setTimeout(()=>failStale?d.reject({status:409,responseJSON:{message:'Received amount changed. Reopen cancellation.'},getResponseHeader:()=>null}):d.resolve({message:'Cancelled fixture'}),0);return d.promise();};
$(w.document).on('bm-booking-refresh',()=>refreshes++);
w.eval(read('public/js/blue-validation-feedback.js'));w.eval(read('public/js/blue-ui-feedback.js'));
w.eval(read('public/js/booking-cancellation.js'));
const wait=()=>new Promise(resolve=>setTimeout(resolve,20));
const chosen=(id,value)=>$(id).val(value).trigger('change');
const input=value=>$('#deduction_amount').val(value).trigger('input');
const action=id=>$(id).prop('checked',true).trigger('change');
const submit=()=>$('#actionBookingForm').trigger('submit');
const open=()=>$('.btn-cancel-booking').trigger('click');
(async()=>{
    await wait();open();await wait();
    assert.deepEqual(requests,['/fixture-state']);
    assert.equal($('#cancel_effect option[value=give_profit]').length,0);
    assert.equal($('#deduction_amount').prop('disabled'),true);
    assert.equal($('#finalCancelPaid').text(),'800,000.00');
    assert.equal($('#finalCancelOutstanding').text(),'2,200,000.00');
    assert.equal($('#net_amount').val(),'3,000,000.00');
    assert.equal($('#finalCancelRefund').text(),'800,000.00');
    action('#action_purchase');chosen('#cancel_effect','charge_customer');
    chosen('#adjustment_method','percentage');input('10');
    assert.equal($('#cancel_adjustment_label').text(),'Deduction');
    assert.match($('#cancel_adjustment_value').text(),/80,000.00/);
    assert.equal($('#net_amount').val(),'2,920,000.00');
    assert.equal($('#finalCancelRefund').text(),'720,000.00');
    chosen('#cancel_effect','give_profit');input('10');
    assert.equal($('#cancel_adjustment_label').text(),'Customer Profit');
    assert.equal($('#finalCancelRefund').text(),'880,000.00');
    action('#payment_not_received');
    assert.equal($('#cancel_effect').val(),'none');
    assert.equal($('#deduction_amount').prop('disabled'),true);
    chosen('#cancel_effect','charge_customer');input('50000');
    assert.equal($('#finalCancelRefund').text(),'750,000.00');
    action('#action_purchase');chosen('#cancel_effect','give_profit');
    chosen('#adjustment_method','fixed');input('500000');
    $('#reason').val('Fixture cancellation reason');
    submit();await wait();
    const confirmation=popups.at(-1);
    assert.equal(confirmation.cancelButtonText,'Edit');
    assert.equal(confirmation.confirmButtonText,'Confirm');
    assert.equal(confirmation.target,'#actionBookingModal');
    assert.equal(confirmation.html.nodeType,1);
    const confirmationText=confirmation.html.textContent;
    for(const value of ['B-42','R-42','<Customer>','Plot Purchase','Give Customer Profit','3,500,000.00','Final payable: Rs. 1,300,000.00'])assert.ok(confirmationText.includes(value),value);
    assert.equal(confirmation.html.querySelector('customer'),null);
    assert.equal(posts.length,0);
    resolvePopup({isConfirmed:false});await wait();
    assert.equal($('#deduction_amount').val(),'500000');
    assert.equal($('#reason').val(),'Fixture cancellation reason');
    assert.equal(posts.length,0);
    // A stale receipt response after confirmation leaves form visible and
    // prevents resubmission until reconciled. Verify exact expected quote.
    failStale=true;submit();await wait();resolvePopup({isConfirmed:true});await wait();
    assert.equal(posts.length,1);
    assert.deepEqual(JSON.parse(JSON.stringify(posts[0])),{
        _token:'fixture-token',booking_id:'42',expected_version:'v1',action_type:'plot_purchase',cancel_effect:'give_profit',
        adjustment_method:'fixed',deduction_amount:'500000.00',sale_amount:'3000000.00',net_amount:'3500000.00',
        expected_received_amount:'800000.00',expected_net_amount:'3500000.00',expected_refund_payable:'1300000.00',
        reason:'Fixture cancellation reason'
    });
    assert.equal(refreshes,0);
    assert.equal($('#actionBookingForm :submit').prop('disabled'),true);
    assert.equal($('#reason').val(),'Fixture cancellation reason');
    assert.equal(popups.at(-1).title,'Cancellation failed');
    assert.ok(toasts.includes('Received amount changed. Reopen cancellation.'));
    submit();await wait();assert.equal(posts.length,1);
    resolvePopup({isConfirmed:true});await wait();
    console.log('Cancellation DOM: dropdown, live amounts, shared popup/Edit/Confirm, exact quote payload, stale response and toast passed.');
})().catch(err=>{console.error(err);process.exitCode=1;}).finally(()=>w.close());
