/* Run: node tests/js/shared-filter-contract.test.js */
'use strict';
const assert=require('node:assert/strict');
const fs=require('node:fs');
const vm=require('node:vm');
const path=require('node:path');
const source=fs.readFileSync(path.join(__dirname,'../../public/js/finance-voucher-components.js'),'utf8');
function jquery(arg){if(typeof arg==='function')return;throw new Error('Unexpected DOM access in pure contract test');}
vm.runInNewContext(source,{jQuery:jquery});
const f=jquery.financeVoucherComponents;
const cases=[['Head Account','choices'],['Sub Head Account','choices'],['Subhead Account','choices'],['Road','choices'],['Sold','choices'],['Facing','choices'],['Dealer Name / Agency','choices'],['Permanent Account','choices'],['CRM Account','choices'],['Customer','choices'],['Name','choices'],['Status','choices'],['Plot Number','choices'],['Bank','choices'],['Transaction Type','choices'],['Cheque No.','text'],['Phone Number','text'],['Amount','text'],['Description','text'],['Note','text'],['Created','date'],['Passing Date','date'],['Action','none']];
for(const [label,expected] of cases)assert.equal(f.filterKind(label),expected,label);
assert.equal(f.filterKind('Name','text'),'text');
assert.equal(f.filterKind('Amount','choices'),'choices');
assert.equal(f.matchesFilter('Inactive',['Active']),false);
assert.equal(f.matchesFilter('Active',[]),false);
assert.equal(f.matchesFilter('Active',['Active','Pending']),true);
assert.equal(f.matchesFilter('Some Note','note'),true);
assert.equal(JSON.stringify(f.choiceValues(['B','A','A'],x=>x)),'["A","B"]');
console.log('30 shared filter contract checks passed');
