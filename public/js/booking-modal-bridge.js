/* Booking editor modal AJAX bridge. It runs only on ?booking_modal=1.
 * Existing calculation / confirmation handlers remain the source of truth.
 * Native form.submit(), used after confirmation, is intercepted safely.
 */
(function(){
 'use strict';
 if(new URLSearchParams(location.search).get('booking_modal')!=='1' || window.parent===window)return;
 var form=document.querySelector('#booking-edit-form,form[action*="booking/plot/sale"],form[action*="booking/plot/transfer"],form[action*="booking/plot/schedule/store"]');
 if(!form)return;
 // Place the original submit control in a dedicated editor footer outside
 // the booking cards while keeping it associated with its original form.
 var submitButton=form.querySelector('button[type="submit"],input[type="submit"]');
 var editorContainer=document.querySelector('.content-wrapper');
 if(submitButton && editorContainer){
   if(!form.id)form.id='bm-booking-modal-form';
   var editorFooter=document.createElement('div');
   editorFooter.className='bm-booking-editor-footer';
   submitButton.setAttribute('form',form.id);
   submitButton.classList.add('bm-booking-modal-submit');
   editorFooter.appendChild(submitButton);
   editorContainer.appendChild(editorFooter);
 }
 // Let the parent modal size itself to actual rendered form content, including
 // dynamic installment rows and Select2 changes, rather than the viewport height.
 var editorRoot=document.querySelector('.content-wrapper');
 var notifySize=function(){
   window.parent.postMessage({type:'bm-booking-editor-size'},window.location.origin);
 };
 if(editorRoot && typeof ResizeObserver!=='undefined'){
   var heightObserver=new ResizeObserver(notifySize);
   heightObserver.observe(editorRoot);
 }
 window.addEventListener('load',notifySize);
 notifySize();
 var busy=false;
 function message(text,isError){
   var box=document.getElementById('bm-booking-inline-feedback');
   if(!box){box=document.createElement('div');box.id='bm-booking-inline-feedback';
     box.setAttribute('role','alert');form.prepend(box);}
   box.className='alert '+(isError?'alert-danger':'alert-info');
   box.textContent=text;
   box.scrollIntoView({block:'nearest',behavior:'smooth'});
 }
 function save(){
   if(busy)return;
   busy=true;
   window.parent.postMessage({type:'bm-booking-editor-saving',saving:true},window.location.origin);
   var submit=submitButton||form.querySelector('[type="submit"]'),old=submit?submit.innerHTML:'';
   if(submit){submit.disabled=true;submit.textContent='Saving...';}
   form.querySelectorAll('.bm-booking-field-error').forEach(function(n){n.remove();});
   form.querySelectorAll('.is-invalid').forEach(function(n){n.classList.remove('is-invalid');});
   var data=new FormData(form);
   fetch(form.action,{method:(form.method||'POST').toUpperCase(),body:data,
     credentials:'same-origin',headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}})
   .then(async function(response){
     var payload={};try{payload=await response.json();}catch(e){throw Error('Server returned an unexpected response. Please refresh and retry.');}
     if(!response.ok){
       if(payload.errors){
         $(form).trigger('bm:booking-validation',[payload.errors]);
         Object.keys(payload.errors).forEach(function(name){
           var field=Array.from(form.elements).find(function(el){return el.name===name;});
           if(!field)return;
           field.classList.add('is-invalid');
           var error=document.createElement('small');error.className='bm-booking-field-error text-danger d-block';
           error.textContent=payload.errors[name][0]||'Invalid value';
           field.insertAdjacentElement('afterend',error);
         });
       }
       throw Error(payload.message||'Booking could not be saved. Please review the fields.');
     }
     window.parent.postMessage({type:'bm-booking-saved',message:payload.message||'Booking saved successfully.'},window.location.origin);
   }).catch(function(error){message(error.message||'Booking could not be saved.',true);})
   .finally(function(){
     window.parent.postMessage({type:'bm-booking-editor-saving',saving:false},window.location.origin);
     busy=false;if(submit){submit.disabled=false;submit.innerHTML=old;}
     notifySize();
   });
 }
 // Editing historically confirms an audited price amendment before calling native form.submit().
 // Only that final native submit is replaced; server-side lifecycle guards are unchanged.
 var originalSubmit=HTMLFormElement.prototype.submit;
 HTMLFormElement.prototype.submit=function(){
   if(this===form){save();return;}
   return originalSubmit.apply(this,arguments);
 };
 document.addEventListener('submit',function(event){
   if(event.target!==form)return;
   // Installed on document after view handlers: respect pricing validation and confirmation.
   if(event.defaultPrevented)return;
   event.preventDefault();
   save();
 },false);
 window.addEventListener('beforeunload',function(){
   HTMLFormElement.prototype.submit=originalSubmit;
 });
})();