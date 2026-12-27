/* Validate the actual Party Account create/edit inputs and shipped adapters. */
'use strict';
const fs=require('node:fs'),path=require('node:path'),assert=require('node:assert/strict');
let JSDOM;try{({JSDOM}=require('jsdom'));}catch(e){if(e.code!=='MODULE_NOT_FOUND')throw e;console.log('SKIP Party Account DOM: jsdom unavailable');process.exit(0);}
const root=path.resolve(__dirname,'../..'),read=p=>fs.readFileSync(path.join(root,p),'utf8');
const blade=read('resources/views/admin/finance/accounting/child_accounts.blade.php');
const getInput=(name,i)=>{
 const fields=[...blade.matchAll(new RegExp('<input\\b[^<>]*name="'+name+'"[^<>]*>','g'))].map(m=>m[0]);
 // The Blade create/edit fields use only old-value/error display interpolation.
 return fields[i].replace(/@error\('[^']+'\) is-invalid @enderror/g,'').replace(/\{\{[^}]*\}\}/g,'');
};
const form=(i)=>'<form>'+getInput('cnic',i)+getInput('phone',i)+'</form>';
const dom=new JSDOM('<div class="bm-modern-accounts" data-account-kind="subhead">'+form(0)+'</div><div id="modal-edit">'+form(1)+'</div>',{runScripts:'outside-only'});
const w=dom.window;w.eval(read('public/template/admin/plugins/jquery/jquery.min.js'));w.eval(read('public/js/party-account-inputs.js'));
const $=w.jQuery;
(async()=>{
 await new Promise(r=>setTimeout(r,30));
 for(const node of $('form').toArray()){
   const c=node.elements.cnic,p=node.elements.phone;
   assert.equal(p.required,false);
   assert.equal(node.checkValidity(),true);
   assert.equal(c.maxLength,15);
   for(const v of ['31303-9900001-1','3130399000011']){
     $(c).val(v).trigger('input');
     assert.equal(c.value,v,'valid pasted CNIC preserved before server normalization');
     assert.equal(node.checkValidity(),true);
   }
   $(c).val('31303-9900x01-1').trigger('input');
   assert.equal(node.checkValidity(),false);
   $(c).val('').trigger('input');
   assert.equal(node.checkValidity(),true);
   p.setCustomValidity('Old invalid phone state');
   $(p).val('').trigger('input');
   assert.equal(node.checkValidity(),true);
 }
 console.log('Party account create/edit: phone always optional, dashed CNIC paste valid, malformed input rejected, stale validation cleared.');
 w.close();
})().catch(e=>{console.error(e);w.close();process.exitCode=1;});
