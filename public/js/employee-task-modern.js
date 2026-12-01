/* Task directories: filters update without Apply, AJAX editor/status forms, card skeleton. */
(function(){
'use strict';
function debounce(fn,ms){let id;return function(){clearTimeout(id);id=setTimeout(fn,ms)};}
function notice(message,error){
 if(window.toastr){window.toastr[error?'error':'success'](message);return;}
 if(window.Swal)window.Swal.fire({icon:error?'error':'success',text:message,timer:3500,showConfirmButton:false});
 else if(error)window.alert(message);
}
function message(xhr){
 const j=xhr.responseJSON||{};
 if(j.errors){return Object.values(j.errors).flat().join(' ');}
 return j.message||'Unable to complete the request. Please try again.';
}
document.addEventListener('DOMContentLoaded',function(){
 const root=document.querySelector('.bm-task-page');
 if(!root)return;
 const shell=root.querySelector('.bm-task-shell');
 const filters=root.querySelector('[data-task-filters]');
 const modal=document.getElementById('bm-task-editor');
 const form=modal&&modal.querySelector('form[data-task-editor-form]');
 const selectedCols=new Set();
 const editorTitle=modal&&modal.querySelector('[data-editor-title]');
 let loading=0,controller=null;
 function busy(value){loading+=value?1:-1;if(loading<0)loading=0;shell&&shell.classList.toggle('is-loading',loading>0);}
 function applyPage(url,push){
    const table=root.querySelector('[data-task-table-wrap]');
    if(!table)return;
    if(controller)controller.abort();
    controller=new AbortController();const signal=controller.signal;
    busy(true);
    fetch(url,{headers:{'X-Requested-With':'XMLHttpRequest','Accept':'text/html'},credentials:'same-origin',signal})
      .then(r=>{if(!r.ok)throw Error('Could not load records ('+r.status+').');return r.text()})
      .then(html=>{
        const doc=new DOMParser().parseFromString(html,'text/html');
        const newTable=doc.querySelector('[data-task-table-wrap]');
        const newFoot=doc.querySelector('[data-task-footer]');
        const foot=root.querySelector('[data-task-footer]');
        if(!newTable||!newFoot||!foot)throw Error('Incomplete server response.');
        table.replaceWith(newTable);foot.replaceWith(newFoot);
        applyColumnVisibility();
        if(push)history.replaceState({},'',url);
      })
      .catch(e=>{if(e.name!=='AbortError')notice(e.message,true)})
      .finally(()=>busy(false));
 }
 function applyColumnVisibility(){
   root.querySelectorAll('[data-task-col]').forEach(cell=>{
     cell.hidden=selectedCols.has(cell.dataset.taskCol);
   });
 }
 root.addEventListener('change',e=>{
   if(e.target.matches('[data-task-column]')){
     const key=e.target.value;
     if(e.target.checked)selectedCols.delete(key);else selectedCols.add(key);
     applyColumnVisibility();
   }
 });
 function refresh(){applyPage(location.pathname+'?'+new URLSearchParams(new FormData(filters)).toString(),true);}
 if(filters){
   filters.addEventListener('submit',e=>{e.preventDefault();refresh();});
   filters.addEventListener('change',refresh);
   const search=filters.querySelector('input[name=search]');
   if(search)search.addEventListener('input',debounce(refresh,320));
 }
 root.addEventListener('click',e=>{
   const clear=e.target.closest('[data-task-reset]');
   if(clear&&filters){
     e.preventDefault();filters.reset();
     const search=filters.querySelector('[name=search]');if(search)search.value='';
     refresh();return;
   }
   const page=e.target.closest('[data-task-footer] a[href]');
   if(page){e.preventDefault();applyPage(page.href,true);return;}
   const edit=e.target.closest('[data-task-edit]');
   const add=e.target.closest('[data-task-add]');
   const status=e.target.closest('[data-task-status]');
   if((edit||add||status)&&modal&&form){
     e.preventDefault();form.reset();form.querySelector('[name=_method]').value='POST';
     form.action=root.dataset.storeUrl;
     modal.querySelector('.bm-task-error').textContent='';
     const mode=status?'status':edit?'edit':'create';
     const row=(edit||status)?(edit||status).closest('tr'):null;
     if(row) {
       form.action=mode==='status'?row.dataset.statusUrl:row.dataset.editUrl;
       form.querySelector('[name=_method]').value=mode==='status'?'PATCH':'PUT';
       row.querySelectorAll('[data-field]').forEach(el=>{
         const name=el.dataset.field,input=form.elements.namedItem(name);
         if(input&&input instanceof HTMLElement)input.value=el.textContent||'';
       });
     }
     modal.querySelectorAll('[data-editor-section]').forEach(el=>{
       const sections=(el.dataset.editorSection||'').split(' ');
       el.hidden=!sections.includes(mode);
       el.querySelectorAll('input,select,textarea').forEach(input=>{
         input.disabled=el.hidden;
       });
     });
     const hiddenStatus=form.querySelector('[data-create-task-status]');
     if(hiddenStatus){
       hiddenStatus.disabled=mode==='status';
       hiddenStatus.value=mode==='edit'&&row?row.dataset.status||'new':'new';
     }
     const statusInput=form.querySelector('[data-editor-section=status] [name=status]');
     if(statusInput&&row)statusInput.value=row.dataset.status||'new';
     const repeat=form.querySelector('[name=repeat_enabled]');
     if(repeat)repeat.dispatchEvent(new Event('change'));
     if(editorTitle)editorTitle.textContent=mode==='create'?
       root.dataset.createLabel:mode==='status'?'Update Task Status':root.dataset.editLabel;
     $(modal).modal('show');
     return;
   }
   const toggle=e.target.closest('[data-task-toggle]');
   if(toggle){
     e.preventDefault();
     const action=toggle.closest('form');
     if(action)submit(action,()=>applyPage(location.href,false));
     return;
   }
   const archive=e.target.closest('[data-task-archive]');
   if(archive){
      e.preventDefault();
      const go=()=>submit(archive.closest('form'),()=>applyPage(location.href,false));
      if(window.Swal && typeof window.Swal.fire==='function'){
        window.Swal.fire({title:'Archive task?',text:'The task will be archived.',
          icon:'warning',showCancelButton:true,confirmButtonText:'Yes, archive',
          confirmButtonColor:'#385b9c'}).then(result=>{if(result.isConfirmed)go();});
      }else if(confirm('Archive this task?'))go();
   }
 });
 function submit(source,done){
   if(!source)return;
   const button=source.querySelector('[type=submit]');
   if(button)button.disabled=true;
   const err=source.querySelector('.bm-task-error');
   if(err)err.textContent='';
   busy(true);
   fetch(source.action,{method:'POST',body:new FormData(source),credentials:'same-origin',
     headers:{'Accept':'application/json','X-Requested-With':'XMLHttpRequest'}})
     .then(async r=>{
       const data=await r.json().catch(()=>({}));
       if(!r.ok)throw {responseJSON:data,status:r.status};
       notice(data.message||'Saved successfully.',false);
       if(done)done();
     })
     .catch(x=>{const msg=message(x);if(err)err.textContent=msg;notice(msg,true);})
     .finally(()=>{busy(false);if(button)button.disabled=false;});
 }
 if(form){
    form.addEventListener('submit',e=>{
      e.preventDefault();
      submit(form,()=>{
        $(modal).modal('hide');
        applyPage(location.href,false);
      });
    });
    const rep=form.querySelector('[name=repeat_enabled]');
    if(rep)rep.addEventListener('change',()=>{
      const fields=form.querySelector('[data-task-repeat-fields]');
      if(!fields)return;
      fields.hidden=!rep.checked;
      fields.querySelectorAll('[data-required-repeat]').forEach(el=>el.required=rep.checked);
    });
 }
});
})();