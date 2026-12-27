/* Optional DOM integration test; use jsdom as a test-only dependency.
 * Renders the form markup from the actual File Transfer Blade template with
 * synthetic values, and exercises the shipped jQuery / UI adapter. */
'use strict';
const assert=require('node:assert/strict'),fs=require('node:fs'),path=require('node:path');
let JSDOM;try {({JSDOM}=require('jsdom'));} catch (error) {if(error.code!=='MODULE_NOT_FOUND')throw error;console.log('SKIP File Transfer DOM fixture: optional jsdom test dependency unavailable.');process.exit(0);}
const root=path.join(__dirname,'../..');
const read=p=>fs.readFileSync(path.join(root,p),'utf8');
const blade=read('resources/views/admin/booking/file_transfer.blade.php');
let html=blade.slice(blade.indexOf('<form id="booking-transfer-form"'),blade.indexOf('</form>')+7);
const values={
    'plot_size':'5.0000','plot_rate':'600000.00','total_price':'3000000.00','project_id':'1','customer_id':'7',
    'plot_id':'42','plot_type':'1','id':'123','status':'active','booking_date':'2026-12-24','is_corner':'0','is_park':'0',
    'park_facing':'0','carner_price':'0','dicount_value':'0','broker_id':'16',
};
const fields=['buyer_name','father_name','cnic','mobile','phone','address','email','whatsapp'];
html=html.replace(/@include\('admin\.booking\.editor-tabs'[^\n]+\)/,'<ul class="bm-booking-tabs"><li><a href="#bm-booking-buyer">Buyer Details</a></li><li><a href="#bm-booking-property">Property Details</a></li><li><a href="#bm-booking-price">Sale Pricing</a></li><li><a href="#bm-booking-settlement">Transfer Settlement</a></li></ul>')
    .replace('@csrf','<input type="hidden" name="_token" value="fixture-token">')
    .replace(/@foreach\(\['buyer_name'[^\n]+\)[\s\S]*?@endforeach/,fields.map(k=>'<input id="transfer-buyer-'+k+'" readonly>').join(''))
    .replace(/@foreach \(\$brokers as \$v\)[\s\S]*?@endforeach/,'<option value="16" selected>Dealer A</option><option value="17">Dealer B</option>')
    .replace(/@if\(!\$canPrice\)[\s\S]*?@endif/,'')
    .replace(/@if\(\$transferReceiptTotal!==null\)([\s\S]*?)@else[\s\S]*?@endif/,'$1')
    .replace(/@if\(\$settlementEnabled\?\?false\)([\s\S]*?)@endif/,'$1')
    .replace(/@selected\([^>]*?\)\s*>/g,'>')
    .replace(/@(?:readonly|disabled)\([^>]*?\)\s*>/g,'>')
    .replace(/@can\('create lead'\)|@endcan/g,'')
    .replace(/\{\{\s*(.*?)\s*\}\}/g,(_,value)=>{
        if(value==="route('bookings.transfer')")return '/transfer';
        if(value==="route('booking.transfer.customer-options')")return '/buyers';
        if(value.startsWith('url('))return '/bookings';
        if(value.includes('$transferReceiptTotal'))return '800000.00';
        if(value.includes("$transferChargePreview['outstanding_cents']"))return '1500000';
        if(value.includes("$transferChargePreview['pending_cents']"))return '0';
        if(value.includes("$canPrice?'1':'0'")||value.includes('$settlementEnabled'))return '1';
        if(value.includes('date('))return '2026-12-25';
        if(value.includes('$booking->updated_at'))return '2026-12-24 00:00:00.000000';
        if(value.includes('$booking->final_booking_number'))return 'B-123';
        if(value.includes('$plot?->name'))return 'R-42';
        if(value.includes('$old?->first_name'))return 'Old &lt;Customer&gt;';
        if(value.includes('$booking->plot_type==='))return 'Residential';
        if(value.includes("$agreement['pricing_discount']['type']"))return 'fixed';
        if(value.includes('$agreement'))return '';
        const field=value.match(/\$booking->([a-z_]+)/)?.[1];
        return field&&Object.hasOwn(values,field)?values[field]:'Fixture';
    });
const dom=new JSDOM('<!doctype html><html><body>'+html+'</body></html>',{runScripts:'outside-only',url:'https://fixture.invalid'});
const w=dom.window;
w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));
const $=w.jQuery;
let popups=[],posts=[],toasts=[],customerRequests=[],resolvePopup,failStale=false;
w.Swal={fire(options){popups.push(options);return new Promise(resolve=>{resolvePopup=resolve;});}};
w.toastr={error:m=>toasts.push(m),success:m=>toasts.push(m)};
$.fn.tab=function(option){if(option==='show'){const target=$(this).attr('href');$('.tab-pane').removeClass('active show');$(target).addClass('active show');}return this;};
w.TomSelect=function(el,opts){
    this.options={};this.opts=opts;this.wrapper=el;this.focus=()=>{};
    el.tomselect=this;
    this.addOption=option=>{this.options[option.id]=option;$(el).append($('<option>',{value:option.id,text:option.text}));};
    this.setValue=value=>{$(el).val(value);opts.onChange.call(this,value);};
};
$.ajax=function(options){
    const d=$.Deferred();
    if(options.url==='/buyers'){
        customerRequests.push(options.data);
        setTimeout(()=>d.resolve({items:[{id:'7',text:'Previous Customer'},{id:'8',text:'New <Buyer>',buyer_name:'New <Buyer>',cnic:'fixture-cnic',mobile:'fixture-phone'}]}),0);
    }else{
        posts.push(Object.fromEntries(options.data.entries()));
        setTimeout(()=>failStale?d.reject({status:409,responseJSON:{message:'Received amount changed.'},getResponseHeader:()=>null}):d.resolve({success:true,message:'Transfer saved.'}),0);
    }
    const p=d.promise();p.abort=()=>d.reject({},'abort');return p;
};
w.eval(read('public/js/blue-validation-feedback.js'));
w.eval(read('public/js/blue-ui-feedback.js'));
w.eval(read('public/js/booking-editor-tabs.js'));
w.eval(read('public/js/booking-file-transfer.js'));
const wait=()=>new Promise(resolve=>setTimeout(resolve,30));
const set=(id,val,event='change')=>$(id).val(val).trigger(event);
const submit=()=>$('#booking-transfer-form').trigger('submit');
(async()=>{
    await wait();
    const customer=$('#customer_id')[0].tomselect;
    assert.ok(customer);
    await new Promise(resolve=>customer.opts.load.call(customer,'new',options=>{
        assert.deepEqual(Array.from(options,item=>item.id),['8']);
        options.forEach(customer.addOption);resolve();
    }));
    assert.equal(customerRequests.length,1);
    customer.setValue('8');
    assert.equal($('#transfer-buyer-buyer_name').val(),'New <Buyer>');
    assert.equal($('#transfer-buyer-cnic').val(),'fixture-cnic');
    assert.equal($('#plot_size').prop('readonly'),true);
    for(const name of ['id','project_id','plot_id','plot_type','is_corner','is_park','broker_id']){
        assert.equal($('[name="'+name+'"]').length,1,'one authoritative '+name+' input');
    }
    set('#plot_rate','800000','input');
    set('#customer_profit_method','percentage');
    set('#customer_profit_value','10','input');
    assert.equal($('#transfer-profit-calculated').val(),'80,000.00');
    set('#customer_profit_method','fixed');
    assert.equal($('#customer_profit_value').val(),'');
    set('#customer_profit_value','500000','input');
    set('#party_fee','25000','input');set('#party','old');
    assert.equal($('#transfer-old-credit').val(),'3,475,000.00');
    assert.equal($('#transfer-new-debit').val(),'4,000,000.00');
    assert.equal($('#transfer-estimated-payable').val(),'1,275,000.00');
    set('#party','new');
    assert.equal($('#transfer-new-debit').val(),'4,025,000.00');
    assert.equal($('#transfer-estimated-payable').val(),'1,300,000.00');
    set('#transfer_mode','refund');
    assert.equal($('#refund_amount').val(),'1,300,000.00');
    set('#refund_method','cash');set('#refund_due_date','2026-12-30');
    assert.equal($('#shift_amount').prop('disabled'),true);
    set('#transfer_note','Keep this pending refund note.');
    // Outstanding old owner's extra charges must be revealed before the
    // confirmation dialog; selecting Shift clears the blocking validation.
    assert.match($('#transfer-extra-charge-status').text(),/15,000.00/);
    submit();await wait();
    assert.equal(posts.length,0);
    assert.notEqual(popups.at(-1).confirmButtonText,'Confirm Transfer');
    assert.equal($('#extra_charge_policy').hasClass('is-invalid'),true);
    resolvePopup({isConfirmed:true});await wait();
    set('#extra_charge_policy','shift');
    assert.equal($('#transfer-extra-charge-status').hasClass('text-danger'),false);
    submit();await wait();
    assert.equal(popups.at(-1).confirmButtonText,'Confirm Transfer');
    assert.equal(popups.at(-1).cancelButtonText,'Edit');
    const confirmation=popups.at(-1),reviewText=confirmation.html?.textContent||confirmation.text;
    assert.match(reviewText,/New <Buyer>/);
    assert.match(reviewText,/4,025,000.00/);
    assert.match(reviewText,/1,300,000.00/);
    if(confirmation.html)assert.equal(confirmation.html.querySelector('buyer'),null,'buyer text must not become markup');
    assert.equal(posts.length,0,'no POST before confirmation');
    resolvePopup({isConfirmed:false});await wait();
    assert.equal($('#transfer_note').val(),'Keep this pending refund note.');
    assert.equal($('#customer_profit_value').val(),'500000');
    assert.equal(posts.length,0);
    // Invalid fee payer should reveal the settlement tab and show shared feedback.
    set('#party','');submit();await wait();
    assert.equal(posts.length,0);
    assert.ok(toasts.some(x=>x.includes('who pays')));
    assert.equal($('#party').hasClass('is-invalid'),true);
    resolvePopup({isConfirmed:true});await wait();set('#party','new');
    // A stale confirmed quote must not be resubmitted; preserve form data.
    failStale=true;
    submit();await wait();
    const p=popups.at(-1);
    assert.equal(p.confirmButtonText,'Confirm Transfer');
    set('#party_fee','30000','input'); // simulated change during popup; payload must still match reviewed quote.
    resolvePopup({isConfirmed:true});await wait();
    assert.equal(posts.length,1);
    const data=posts[0];
    assert.equal(data.expected_received_amount,'800000.00');
    assert.equal(data.expected_customer_profit,'500000.00');
    assert.equal(data.total_price,'4,000,000.00');
    assert.equal(data.customer_id,'8');
    assert.equal(data.expected_customer_id,'7');
    assert.equal(data.party,'new');
    assert.equal(data.party_fee,'25000');
    assert.equal(data.shift_amount,undefined);
    assert.equal($('#transfer_note').val(),'Keep this pending refund note.');
    assert.equal($('#booking-transfer-submit').prop('disabled'),true);
    assert.ok(toasts.includes('Received amount changed.'));
    submit();await wait();assert.equal(posts.length,1);
    console.log('Transfer DOM: shared tabs/controls, scoped buyer selection, live fee/profit/payable, Edit preserves inputs, exact quote guard, stale response and error toast passed.');
})().catch(error=>{console.error(error);process.exitCode=1;}).finally(()=>w.close());
