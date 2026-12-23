'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const view=fs.readFileSync(path.join(__dirname,'../../resources/views/admin/finance/voucher/cash_voucher.blade.php'),'utf8');
assert.match(view,/id="cdr-remaining-balance"[^>]*readonly/);
assert.doesNotMatch(view,/id="cdr-cash-balance"/);
assert.doesNotMatch(view,/id="cdr-cash-error"/);
const start=view.indexOf('const balances = @json($cdrCashBalances ?? []);');
const end=view.indexOf('@endif',start);
assert.ok(start>=0 && end>start);
const script=view.slice(start,end).replace('@json($cdrCashBalances ?? [])','({"1":10050,"2":2500})');
const document={};
const window={};
const controls=new Map();
let tones=0,shakes=[],handler;
function control(selector){
    if(!controls.has(selector))controls.set(selector,{value:'',classes:new Set(),attrs:{},disabled:false,busy:false});
    const items=[controls.get(selector)];
    const api=make(items);
    api.selector=selector;
    return api;
}
function make(items){
    return {
        items,
        val(value){if(arguments.length===0)return items[0].value;items.forEach(x=>x.value=value);return this;},
        add(other){return make(items.concat(other.items));},
        addClass(value){items.forEach(x=>x.classes.add(value));return this;},
        attr(name,value){items.forEach(x=>x.attrs[name]=value);return this;},
        prop(name,value){items.forEach(x=>x[name]=value);return this;},
        data(name){return items[0].busy;},
        on(events,selector,callback){handler=callback;return this;},
    };
}
function $(selector){return control(selector);}
$.blueValidationFeedback={
    invalid(field,sound){assert.equal(sound,false);shakes.push(field.selector);},
    tone(){tones++;},
    clearField(field){field.items.forEach(x=>{x.classes.delete('is-invalid');delete x.attrs['aria-invalid'];});}
};
control('#voucher_counter_account').val('1');
vm.runInNewContext(script,{$,window,document,setTimeout:()=>0});
const remaining=()=>control('#cdr-remaining-balance').val();
const disabled=()=>control('#submit-button,#save-draft-button').items[0].disabled;
function amount(value){control('#numberInput').val(value);handler();}
assert.equal(remaining(),'Rs. 100.50');
assert.ok(disabled());
amount('60.25');
assert.equal(remaining(),'Rs. 40.25');
assert.equal(disabled(),false);
amount('100.51');
assert.equal(remaining(),'Rs. -0.01');
assert.ok(disabled());
assert.equal(tones,1);
assert.deepEqual(shakes,['#numberInput','#cdr-remaining-balance']);
for(const field of ['#numberInput','#cdr-remaining-balance']){
    assert.ok(control(field).items[0].classes.has('is-invalid'));
    assert.equal(control(field).items[0].attrs['aria-invalid'],'true');
}
amount('999.99');
assert.equal(tones,1);
amount('100.50');
assert.equal(remaining(),'Rs. 0.00');
assert.equal(disabled(),false);
assert.ok(!control('#numberInput').items[0].classes.has('is-invalid'));
assert.ok(!control('#cdr-remaining-balance').items[0].classes.has('is-invalid'));
control('#voucher_counter_account').val('2');handler();
assert.equal(remaining(),'Rs. -75.50');
assert.equal(tones,2);
assert.ok(disabled());
amount('20.00');
assert.equal(remaining(),'Rs. 5.00');
assert.equal(disabled(),false);
window.bmCdrRefreshAvailable('2',1500);
assert.equal(remaining(),'Rs. -5.00');
assert.ok(disabled());
amount('15.00');
control('#voucherForm').items[0].busy=true;
assert.equal(window.bmCdrCashValid(false),true);
assert.ok(disabled());
control('#voucherForm').items[0].busy=false;
window.bmCdrCashValid(false);
assert.ok(!disabled());
control('#voucher_counter_account').val('missing');handler();
assert.equal(remaining(),'');
assert.ok(disabled());
console.log('CDR remaining-balance UI contract passed');
