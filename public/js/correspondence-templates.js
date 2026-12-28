(() => {
'use strict';
const root=document.getElementById('bmCorrespondence'), $=window.jQuery;
if(!root||!$||!$('#corEditor').data('summernote'))return;
const el=id=>document.getElementById(id), editor=$('#corEditor'), manager=el('corTemplateDialog'), save=el('corSaveDialog');
const url=root.dataset.templateUrl;
let page=1,last=1,editing=null,requestNo=0,timer,toastTimer,busy=false;
function toast(message,error=false){const t=el('corToast');t.textContent=message;t.classList.toggle('cor-error',error);t.hidden=false;clearTimeout(toastTimer);toastTimer=setTimeout(()=>t.hidden=true,6000);}
async function api(path='',method='GET',data){
 const res=await fetch(url+path,{method,credentials:'same-origin',headers:{Accept:'application/json','Content-Type':'application/json','X-CSRF-TOKEN':root.dataset.csrf},...(data?{body:JSON.stringify(data)}:{})});
 const json=await res.json().catch(()=>({}));if(!res.ok)throw Error(Object.values(json.errors||{}).flat()[0]||json.message||'Request failed ('+res.status+')');return json;
}
function button(label,fn){if((label==='Edit'&&root.dataset.canTemplateEdit!=='1')||(label==='Delete'&&root.dataset.canTemplateDelete!=='1'))return document.createDocumentFragment();const b=document.createElement('button');b.type='button';b.className='btn btn-sm btn-outline-primary mr-1';b.textContent=label;b.onclick=()=>Promise.resolve().then(fn).catch(e=>toast(e.message,true));return b;}
function code(){return editor.summernote('code');}
function replace(html){editor.summernote('code',html);editor.trigger('summernote.change',[html]);}
async function load(){
 const token=++requestNo,rows=el('corTemplateRows');rows.replaceChildren();
 for(let i=0;i<5;i++){const tr=document.createElement('tr');for(let j=0;j<4;j++){const td=document.createElement('td');td.innerHTML='<span class="cor-skeleton"></span>';tr.append(td);}rows.append(tr);}
 try{
 const result=await api('?page='+page+'&search='+encodeURIComponent(el('corSearch').value));if(token!==requestNo)return;
 rows.replaceChildren();last=result.last_page;page=result.current_page;
 const defaults=result.default_templates;
 if(defaults){
  $('#corDefaultsStatus').text(defaults.installed+' of '+defaults.available+' built-in notices installed; '+defaults.missing+' available to install'+(defaults.archived?' ('+defaults.archived+' archived; will not be restored).':'.'));
  $('#corDefaults').prop('disabled',defaults.missing===0);
 }
 for(const item of result.data){
 const tr=document.createElement('tr');for(const key of ['name','category','language']){const td=document.createElement('td');td.textContent=item[key];tr.append(td);}
 const actions=document.createElement('td');
 actions.append(button('Use',async()=>{if(!confirm('Replace the current editor content?'))return;const r=await api('/'+item.id);replace(r.body_html);editing=null;syncSave();el('corSaveTemplate').textContent='Save as template';manager.close();toast('Template loaded.');}),
 button('Edit',async()=>{if(!confirm('Replace the current editor content?'))return;const r=await api('/'+item.id);replace(r.body_html);editing=r;syncSave();manager.close();toast('Edit the document, then choose Update template.');el('corSaveTemplate').textContent='Update template';}),
 button('Preview',async()=>{const r=await api('/'+item.id);const p=await api('/preview','POST',{body_html:r.body_html});const d=el('corPrintDialog');el('corPrintFrame').srcdoc='<meta charset="utf-8"><style>body{padding:32px;font:16px/1.7 Arial}table{border-collapse:collapse}td,th{border:1px solid #aaa;padding:5px}[lang=ur]{font-family:Noto Nastaliq Urdu,Jameel Noori Nastaleeq,serif}</style><p>Sample data only — not issued</p>'+p.html;d.showModal();}),
 button('Delete',async()=>{if(!confirm('Archive this template?'))return;await api('/'+item.id,'DELETE');if(editing?.id===item.id){editing=null;syncSave();el('corSaveTemplate').textContent='Save as template';}toast('Template archived.');page=1;await load();}));
 tr.append(actions);rows.append(tr);
 }
 if(!result.data.length){const tr=document.createElement('tr'),td=document.createElement('td');td.colSpan=4;td.textContent='No templates found.';tr.append(td);rows.append(tr);}
 el('corPageInfo').textContent='Showing '+(result.from||0)+'–'+(result.to||0)+' of '+result.total;el('corPrev').disabled=page<=1;el('corNext').disabled=page>=last;
 }catch(e){if(token!==requestNo)return;rows.replaceChildren();toast(e.message,true);}
}
function syncSave(){el('corSaveTemplate').style.setProperty('display',(editing?root.dataset.canTemplateEdit:root.dataset.canTemplateCreate)==='1'?'':'none','important');}
function startNew(){editing=null;syncSave();replace('<p><br></p>');el('corSaveTemplate').textContent='Save as template';}
el('corManage').onclick=()=>{page=1;manager.showModal();load();};
el('corNew').onclick=()=>{if(confirm('Start a blank template and discard editor changes?')){startNew();manager.close();}};
$('#corDefaults').on('click',async function(){
 const button=$(this);
 if(button.prop('disabled'))return;
 if(!$.blueUiFeedback){toast('Confirmation unavailable. Refresh before continuing.',true);return;}
 if(!await $.blueUiFeedback.confirm({target:manager,title:'Install missing default notices?',text:'Only missing built-in templates will be added to this project. Existing edits and archived notices will be preserved. No notices will be issued.',confirmText:'Install'}))return;
 button.prop('disabled',true);
 try{
  const result=await $.ajax({url:url+'/defaults',method:'POST',headers:{Accept:'application/json','X-CSRF-TOKEN':root.dataset.csrf},dataType:'json'});
  await $.blueUiFeedback.outcome('success',result.added+' missing default notice(s) installed.',undefined,manager);
  page=1;await load();
 }catch(e){button.prop('disabled',false);await $.blueUiFeedback.outcome('error',e.responseJSON?.message||e.message||'Unable to install missing notices.',undefined,manager);}
});
el('corSearch').oninput=()=>{clearTimeout(timer);timer=setTimeout(()=>{page=1;load();},250);};
el('corPrev').onclick=()=>{if(page>1){page--;load();}};el('corNext').onclick=()=>{if(page<last){page++;load();}};
root.querySelectorAll('[data-cor-close]').forEach(b=>b.onclick=()=>el(b.dataset.corClose).close());
el('corSaveTemplate').onclick=()=>{el('corSaveTitle').textContent=editing?'Update template':'Save as template';el('corTemplateName').value=editing?.name||'';el('corCategory').value=editing?.category||'';el('corLanguage').value=editing?.language||'mixed';save.showModal();};
el('corTemplateForm').onsubmit=async e=>{e.preventDefault();if(busy)return;busy=true;el('corCommitTemplate').disabled=true;try{
 const payload={name:el('corTemplateName').value,category:el('corCategory').value,language:el('corLanguage').value,body_html:code()};
 await api(editing?'/'+editing.id:'',editing?'PUT':'POST',payload);save.close();editing=null;syncSave();el('corSaveTemplate').textContent='Save as template';toast('Template saved.');
 }catch(err){toast(err.message,true);}finally{busy=false;el('corCommitTemplate').disabled=false;}};
el('corTag').addEventListener('pointerdown',()=>editor.summernote('saveRange'));
el('corInsertTag').onmousedown=e=>e.preventDefault();
el('corInsertTag').onclick=()=>{const tag=el('corTag').value;if(!tag)return;editor.summernote('restoreRange');editor.summernote('focus');editor.summernote('insertText','{'+tag+'}');editor.summernote('saveRange');};
el('corSamplePreview').onclick=async()=>{try{const p=await api('/preview','POST',{body_html:code()});el('corPrintFrame').srcdoc='<meta charset="utf-8"><style>body{padding:32px;font:16px/1.7 Arial}table{border-collapse:collapse}td,th{border:1px solid #aaa;padding:5px}</style><p>Sample data only — not issued</p>'+p.html;el('corPrintDialog').showModal();}catch(e){toast(e.message,true);}};
el('corReset').onclick=()=>{if(confirm('Discard edits and start a blank document?')){startNew();toast('New document.');}};
})();
