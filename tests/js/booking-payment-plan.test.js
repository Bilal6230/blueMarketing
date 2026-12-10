/* Run: node tests/js/booking-payment-plan.test.js */
'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const source=fs.readFileSync(path.join(__dirname,'../../public/js/booking-payment-plan.js'),'utf8');
const ctx={ $:callback=>assert.equal(typeof callback,'function') };
vm.createContext(ctx);
vm.runInContext(source,ctx);
const distribute=ctx.bookingRegularDistribution;
function check(balance,count,first,last){
    const rows=distribute(balance,count);
    assert.equal(rows.length,count);
    assert.equal(rows[0],first);
    assert.equal(rows[count-1],last);
    assert.equal(rows.reduce((a,b)=>a+b,0),balance);
    assert.ok(rows.every(x=>Number.isSafeInteger(x)&&x>0));
}
check(17800000,12,1483333,1483337);
check(15000000,12,1250000,1250000);
check(12000000,12,1000000,1000000);
check(9000000,12,750000,750000);
check(100,3,33,34);
check(240,240,1,1);
for(const [balance,count] of [[0,12],[-1,12],[11,12],[100,0],[100,241],[100,1.5],[NaN,12],[1.5,1]])assert.equal(distribute(balance,count),null);
console.log('Payment plan distribution checks passed');
