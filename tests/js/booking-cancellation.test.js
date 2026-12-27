/* Run: node tests/js/booking-cancellation.test.js
 * Optional real modal browser regression: node tests/js/booking-cancellation.test.js --browser
 * (requires locally installed Playwright and Chromium or CHROMIUM_PATH). */
'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const path=require('node:path');
const root=path.join(__dirname,'../..');
const calculator=require(path.join(root,'public/js/booking-cancellation.js'));
const {quote,decimal,display,cents,effectChoices}=calculator;

const state={sale:'3000000.00',paid:'800000.00',outstanding:'2200000.00',pending:0,cancelled:false,version:'v1'};
function verify(effect,method,input,adjust,net,payable,action='plot_purchase',paymentState=state){
    const q=quote(paymentState,action,effect,method,input);
    assert.equal(q.valid,true,q.message);
    assert.equal(decimal(q.adjustment),adjust);
    assert.equal(decimal(q.net),net);
    assert.equal(decimal(q.refund),payable);
    return q;
}
assert.deepEqual(effectChoices('payment_not_received'),['none','charge_customer']);
assert.deepEqual(effectChoices('plot_purchase'),['none','charge_customer','give_profit']);
assert.deepEqual(effectChoices('re_sale'),['none','charge_customer','give_profit']);
verify('none','percentage','123','0.00','3000000.00','800000.00');
verify('charge_customer','fixed','50,000','50000.00','2950000.00','750000.00');
verify('give_profit','fixed','500000','500000.00','3500000.00','1300000.00');
verify('charge_customer','percentage','10','80000.00','2920000.00','720000.00');
verify('give_profit','percentage','10','80000.00','3080000.00','880000.00','re_sale');
verify('charge_customer','percentage','100','800000.00','2200000.00','0.00');
verify('give_profit','percentage','12.50','100000.00','3100000.00','900000.00');
verify('give_profit','percentage','50','0.01','1.01','0.02','re_sale',{...state,sale:'1.00',paid:'0.01'});
verify('none','fixed','','0.00','14625000.00','0.00','payment_not_received',{...state,sale:'14625000.00',paid:'0.00'});
assert.equal(display(cents('14625000.00')),'14,625,000.00');
assert.equal(display(cents('1000.05')),'1,000.05');
assert.equal(quote(state,'payment_not_received','give_profit','fixed','1').valid,false);
for(const raw of ['', '-', '1e3', '0.001', '-10', 'abc', '10000000000'])assert.equal(quote(state,'re_sale','give_profit','fixed',raw).valid,false,raw);
assert.equal(quote(state,'re_sale','charge_customer','fixed','800000.01').valid,false);
assert.equal(quote(state,'re_sale','give_profit','percentage','100.01').valid,false);
for(const s of [{...state,pending:1},{...state,cancelled:true},{...state,paid:null},{...state,paid:'3000000.01'}])assert.equal(quote(s,'re_sale','none','fixed','').valid,false);
const blade=fs.readFileSync(path.join(root,'resources/views/admin/booking/index.blade.php'),'utf8');
assert.match(blade,/data-booking-number=/);
assert.match(blade,/data-post-url="{{ route\('booking.cancel',\$i->id\) }}"/);
assert.match(fs.readFileSync(path.join(root,'resources/views/admin/booking/partials/workspace-scripts.blade.php'),'utf8'),/asset\('js\/booking-cancellation.js'\)/);
assert.match(blade,/name="adjustment_method"/);
assert.match(blade,/Received Amount: <strong id="finalCancelPaid"/);
assert.doesNotMatch(blade,/pvRecalcCancellationPreview/);
const source=fs.readFileSync(path.join(root,'public/js/booking-cancellation.js'),'utf8');
assert.ok(source.indexOf('$.blueUiFeedback.confirm({title:')<source.indexOf('$.ajax({url:postUrl'));
assert.match(source,/if\(!confirmed\)\{finish\(\);return;\}/);
assert.match(source,/cancelText:'Edit'/);
assert.match(source,/\.text\(value\|\|'—'\)/);
console.log('Booking cancellation: exact amount, percent, refund, action and UI contract checks passed.');

if(process.argv.includes('--browser'))(async()=>{
    const {chromium}=require('playwright');
    const exec=process.env.CHROMIUM_PATH||undefined;
    const browser=await chromium.launch({headless:true,executablePath:exec,args:['--no-sandbox','--disable-dev-shm-usage']});
    try{
        const page=await browser.newPage({viewport:{width:1350,height:900}});
        const errors=[];page.on('pageerror',err=>errors.push(String(err)));
        const start=blade.indexOf('<div class="modal fade" id="actionBookingModal"');
        const end=blade.indexOf('@endsection',start);
        const html=blade.slice(start,end).replace('@csrf','<input name="_token" value="fixture-token">');
        const style=blade.slice(blade.indexOf('<style data-plot-workspace-style>'),blade.indexOf('</style>')+8);
        await page.setContent('<!doctype html><html><head>'+style+'</head><body><button id="launch" type="button" class="btn-cancel-booking" data-id="42" data-total="3000000" data-final="1" data-booking-number="B-42" data-plot="R-42" data-customer="&lt;Customer&gt;" data-state-url="/fixture-state" data-post-url="/fixture-post" data-toggle="modal" data-target="#actionBookingModal">Cancel plot</button>'+html+'</body></html>');
        await page.addStyleTag({path:path.join(root,'public/template/admin/dist/css/adminlte.min.css')});
        await page.addStyleTag({path:path.join(root,'public/template/admin/plugins/sweetalert2/sweetalert2.min.css')});
        for(const s of ['template/admin/plugins/jquery/jquery.min.js','template/admin/plugins/bootstrap/js/bootstrap.bundle.min.js','template/admin/plugins/sweetalert2/sweetalert2.all.min.js','js/blue-validation-feedback.js','js/blue-ui-feedback.js'])await page.addScriptTag({path:path.join(root,'public',s)});
        await page.evaluate(state=>{
            window.posts=[];
            jQuery.getJSON=()=>{const d=jQuery.Deferred();setTimeout(()=>d.resolve(state),20);const p=d.promise();p.abort=()=>d.reject({},'abort');return p;};
            jQuery.ajax=options=>{window.posts.push(options.data);const d=jQuery.Deferred();setTimeout(()=>d.resolve({message:'Cancelled fixture'}),20);return d.promise();};
        },state);
        await page.addScriptTag({path:path.join(root,'public/js/booking-cancellation.js')});
        await page.waitForFunction(()=>jQuery('#actionBookingForm').data('cancellationMounted'));
        await page.locator('#launch').click();
        await page.waitForFunction(()=>jQuery('#finalCancelPaid').text()==='800,000.00');
        assert.equal(await page.locator('#cancel_effect option[value=give_profit]').count(),0);
        assert.equal(await page.locator('#deduction_amount').isDisabled(),true);
        assert.equal(await page.locator('#net_amount').inputValue(),'3,000,000.00');
        assert.equal(await page.locator('#finalCancelRefund').innerText(),'800,000.00');
        await page.locator('#action_purchase').check();
        await page.locator('#cancel_effect').selectOption('charge_customer');
        await page.locator('#adjustment_method').selectOption('percentage');
        await page.locator('#deduction_amount').fill('10');
        assert.equal(await page.locator('#cancel_adjustment_label').innerText(),'Deduction');
        assert.match(await page.locator('#cancel_adjustment_value').innerText(),/80,000.00/);
        assert.equal(await page.locator('#net_amount').inputValue(),'2,920,000.00');
        assert.equal(await page.locator('#finalCancelRefund').innerText(),'720,000.00');
        await page.locator('#cancel_effect').selectOption('give_profit');
        await page.locator('#deduction_amount').fill('10');
        assert.equal(await page.locator('#cancel_adjustment_label').innerText(),'Customer Profit');
        assert.equal(await page.locator('#finalCancelRefund').innerText(),'880,000.00');
        await page.locator('#payment_not_received').check();
        assert.equal(await page.locator('#cancel_effect').inputValue(),'none');
        assert.equal(await page.locator('#deduction_amount').isDisabled(),true);
        await page.locator('#action_purchase').check();
        await page.locator('#cancel_effect').selectOption('give_profit');
        await page.locator('#adjustment_method').selectOption('fixed');
        await page.locator('#deduction_amount').fill('500000');
        await page.locator('#reason').fill('Fixture cancellation reason');
        await page.locator('#actionBookingForm [type=submit]').click();
        await page.waitForSelector('.swal2-popup');
        const popup=await page.locator('.swal2-popup').innerText();
        for(const text of ['B-42','R-42','<Customer>','Plot Purchase','Give Customer Profit','3,500,000.00','Final payable: Rs. 1,300,000.00','Edit'])assert.ok(popup.includes(text),text);
        assert.equal(await page.evaluate(()=>posts.length),0);
        await page.locator('.swal2-cancel').click();
        await page.waitForFunction(()=>!jQuery('#actionBookingForm [type=submit]').prop('disabled'));
        assert.equal(await page.locator('#deduction_amount').inputValue(),'500000');
        assert.equal(await page.locator('#reason').inputValue(),'Fixture cancellation reason');
        assert.equal(await page.evaluate(()=>posts.length),0);
        await page.locator('#actionBookingForm [type=submit]').click();
        await page.locator('.swal2-confirm').click();
        await page.waitForFunction(()=>posts.length===1);
        assert.deepEqual(await page.evaluate(()=>posts[0]),{
            _token:'fixture-token',booking_id:'42',expected_version:'v1',action_type:'plot_purchase',cancel_effect:'give_profit',
            adjustment_method:'fixed',deduction_amount:'500000.00',sale_amount:'3000000.00',net_amount:'3500000.00',
            expected_received_amount:'800000.00',expected_net_amount:'3500000.00',expected_refund_payable:'1300000.00',reason:'Fixture cancellation reason'
        });
        assert.deepEqual(errors,[]);
        console.log('Booking cancellation: actual Blade modal with jQuery, Bootstrap and SweetAlert2 interaction passed (fixture state, no real mutation).');
    }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
