(() => {
'use strict';
const root=document.getElementById('bmCorrespondence');
if(!root)return;
document.body.classList.add('bm-correspondence-page');
const footer=document.querySelector('.main-footer'), header=document.querySelector('.main-header');
let fitFrame=0;
function fitWorkspace(){
 cancelAnimationFrame(fitFrame);
 fitFrame=requestAnimationFrame(()=>{
  const viewport=window.innerHeight;
  const top=root.getBoundingClientRect().top;
  const footerHeight=footer?footer.getBoundingClientRect().height:0;
  root.style.setProperty('--cor-available-height',Math.max(0,Math.floor(viewport-top-footerHeight-2))+'px');
 });
}
window.addEventListener('resize',fitWorkspace);
if(window.ResizeObserver){
 const observer=new ResizeObserver(fitWorkspace);
 if(header)observer.observe(header);
 if(footer)observer.observe(footer);
}
window.addEventListener('load',fitWorkspace);
fitWorkspace();

const get=id=>document.getElementById(id), $editor=window.jQuery&&window.jQuery('#corEditor');
const status=get('corEditorState');
if(!$editor||typeof $editor.summernote!=='function'){status.textContent='Editor failed to load';return;}
const original=$editor.html();
const allowed=new Set('P DIV SPAN B STRONG I EM U S STRIKE BR UL OL LI TABLE THEAD TBODY TFOOT TR TD TH H1 H2 H3 H4 H5 H6 SUB SUP BLOCKQUOTE HR FONT'.split(' '));
const drop=new Set('SCRIPT STYLE IFRAME OBJECT EMBED SVG MATH IMG LINK META FORM INPUT BUTTON TEXTAREA SELECT VIDEO AUDIO'.split(' '));
const styles=['font-weight','font-style','font-size','font-family','text-decoration','text-align','color','background-color','direction','vertical-align','border','border-top','border-bottom','border-left','border-right','border-collapse','width','line-height','margin-left','margin-right','padding-left','padding-right'];
function sanitize(html){
 const t=document.createElement('template');t.innerHTML=html;
 function clean(n){
  if(n.nodeType===3)return document.createTextNode(n.textContent);
  if(n.nodeType!==1||drop.has(n.tagName))return document.createDocumentFragment();
  const out=allowed.has(n.tagName)?document.createElement(n.tagName):document.createDocumentFragment();
  if(out.nodeType===1){
   for(const key of ['dir','lang','colspan','rowspan','face','size','color','align']){
    const v=n.getAttribute(key);if(!v)continue;
    if((key==='dir'&&/^(rtl|ltr|auto)$/.test(v))||(key==='lang'&&/^[a-zA-Z-]{1,20}$/.test(v))||(['colspan','rowspan','size'].includes(key)&&/^\d{1,2}$/.test(v))||(key==='align'&&/^(left|right|center|justify)$/.test(v))||(['face','color'].includes(key)&&/^[\w\s,#().%-]{1,100}$/.test(v)))out.setAttribute(key,v);
   }
   for(const p of styles){const v=n.style.getPropertyValue(p);if(v&&/^[\w\s,#.%'"()+/-]{1,160}$/.test(v)&&!/(?:url|expression|var|attr)\s*\(/i.test(v))out.style.setProperty(p,v);}
  }
  for(const ch of n.childNodes)out.append(clean(ch));return out;
 }
 const holder=document.createElement('div');for(const n of t.content.childNodes)holder.append(clean(n));return holder.innerHTML;
}
function direction(context,dir){
 return window.jQuery.summernote.ui.button({contents:dir==='rtl'?'Urdu RTL':'English LTR',tooltip:dir==='rtl'?'Right to left / Nastaleeq':'Left to right / English',click:()=>{
  context.invoke('editor.restoreRange');context.invoke('editor.focus');
  const sel=window.getSelection(), editable=root.querySelector('.note-editable');
  if(!sel.rangeCount||!editable.contains(sel.anchorNode))return;
  let n=sel.anchorNode.nodeType===1?sel.anchorNode:sel.anchorNode.parentElement;
  let block=n.closest('p,div,li,td,th,h1,h2,h3,h4,h5,h6,blockquote');
  if(!block||block===editable){context.invoke('editor.formatBlock','p');n=window.getSelection().anchorNode;n=n.nodeType===1?n:n.parentElement;block=n.closest('p');}
  if(!block||block===editable)return;
  block.dir=dir;block.lang=dir==='rtl'?'ur':'en';block.style.textAlign=dir==='rtl'?'right':'left';
  block.style.fontFamily=dir==='rtl'?'Jameel Noori Nastaleeq, Noto Nastaliq Urdu, serif':'Arial, sans-serif';
  block.style.fontSize=dir==='rtl'?'24px':'';block.style.lineHeight=dir==='rtl'?'2':'';
  context.invoke('editor.saveRange');count();
 }}).render();
}
function count(){const e=root.querySelector('.note-editable');if(!e)return;const s=e.innerText.trim();get('corCount').textContent=(s?s.split(/\s+/u).length:0)+' words';}
$editor.summernote({
 dialogsInBody:false,disableResizeEditor:true,disableDragAndDrop:true,tabDisable:false,
 fontNames:['Arial','Calibri','Times New Roman','Georgia','Verdana','Jameel Noori Nastaleeq','Noto Nastaliq Urdu'],
 fontNamesIgnoreCheck:['Calibri','Jameel Noori Nastaleeq','Noto Nastaliq Urdu'],
 fontSizes:['10','12','14','16','18','20','24','28','32','36'],
 toolbar:[['style',['style']],['font',['fontname','fontsize']],['format',['bold','italic','underline','strikethrough','clear']],['color',['color']],['para',['ul','ol','paragraph']],['table',['table']],['direction',['urdu','english']],['history',['undo','redo']]],
 buttons:{urdu:ctx=>direction(ctx,'rtl'),english:ctx=>direction(ctx,'ltr')},
 callbacks:{onChange:count,onPaste:function(e){
  const event=e.originalEvent||e, data=event.clipboardData;if(!data)return;
  e.preventDefault();const html=data.getData('text/html');
  if(html)$editor.summernote('pasteHTML',sanitize(html));
  else {const d=document.createElement('div');d.textContent=data.getData('text/plain');$editor.summernote('pasteHTML',d.innerHTML.replace(/\r?\n/g,'<br>'));}
 }}
});
const sizes={a4:[210,297],legal:[215.9,355.6],letter:[215.9,279.4],executive:[184.15,266.7]};
const number=(id,min,max)=>{const el=get(id);const n=Number(el.value);if(!el.value.trim()||!Number.isFinite(n)||n<min||n>max)throw Error('Check '+el.previousElementSibling.textContent+'.');return n;};
function setup(){
 const custom=get('corSize').value==='custom';get('corCustom').hidden=!custom;
 const [w,h]=custom?[number('corWidth',100,500),number('corHeight',100,500)]:sizes[get('corSize').value];
 const factor=get('corUnit')?.value==='in'?25.4:1;
 const top=number('corTop',0,100/factor)*factor,right=number('corRight',0,100/factor)*factor,bottom=number('corBottom',0,100/factor)*factor,left=number('corLeft',0,100/factor)*factor;
 const font=number('corFont',8,36),line=number('corLine',1,3);
 if(w-left-right<30||h-top-bottom<30)throw Error('Margins leave too little printable area.');
 return {size:get('corSize').value,w,h,top,right,bottom,left,font,line,serial:!!get('corSerial')?.checked,date:!!get('corDate')?.checked,qr:!!get('corQr')?.checked,margins:[top,right,bottom,left].map(x=>x+'mm').join(' ')};
}
function refresh(){
 try{
  const s=setup();get('corSetupError').textContent='';get('corPreview').disabled=false;
  for(const [k,v] of Object.entries({width:s.w+'mm',height:s.h+'mm',margins:s.margins,font:s.font+'pt',line:s.line}))root.style.setProperty('--cor-'+k,v);
  const scale=Math.min(115/s.w,140/s.h),paper=get('corPaperDiagram'),area=get('corPaperArea');
  paper.style.width=s.w*scale+'px';paper.style.height=s.h*scale+'px';
  for(const k of ['top','right','bottom','left'])area.style[k]=s[k]*scale+'px';
  get('corAreaText').textContent=(s.w-s.left-s.right).toFixed(1)+' × '+(s.h-s.top-s.bottom).toFixed(1)+' mm';
 }catch(e){get('corSetupError').textContent=e.message;get('corPreview').disabled=true;}
}
root.querySelectorAll('.bm-correspondence-settings input,.bm-correspondence-settings select').forEach(e=>e.addEventListener('input',refresh));
get('corReset').onclick=()=>{if(window.confirm('Discard edits and restore the sample?')){$editor.summernote('code',original);count();}};
const dialog=get('corPrintDialog'),frame=get('corPrintFrame');
get('corPreview').onclick=()=>{
 const s=setup(),html=sanitize($editor.summernote('code'));
 frame.srcdoc='<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src &#39;none&#39;; style-src &#39;unsafe-inline&#39;; script-src &#39;unsafe-inline&#39;"><style>body{margin:0;background:#e9eef5;font:'+s.font+'pt/'+s.line+' Arial,sans-serif;color:#222}.toolbar{position:sticky;top:0;padding:10px;background:white;text-align:center}button{background:#2369e8;color:white;border:0;border-radius:5px;padding:8px 16px;cursor:pointer}main{box-sizing:border-box;width:'+s.w+'mm;min-height:'+s.h+'mm;margin:12px auto;background:white;padding:'+s.margins+';overflow-wrap:anywhere}table{border-collapse:collapse;width:100%;max-width:100%}td,th{border:1px solid #888;padding:6px}tr{break-inside:avoid}[lang=ur]{font-family:Jameel Noori Nastaleeq,Noto Nastaliq Urdu,serif}@page{size:'+s.w+'mm '+s.h+'mm;margin:'+s.margins+'}@media print{body{background:white}.toolbar{display:none}main{width:auto;min-height:0;margin:0;padding:0}}</style></head><body><div class="toolbar"><button id="print">Print / Save PDF</button></div><main>'+html+'</main><script>document.getElementById("print").onclick=async()=>{await document.fonts.ready;window.print()};<\/script></body></html>';
 dialog.showModal();
};
get('corClosePreview').onclick=()=>dialog.close();
dialog.addEventListener('close',()=>{frame.removeAttribute('srcdoc');});
get('corFontStatus').textContent='Urdu uses installed Nastaleeq fonts; verify PDF on this device.';
root.corLayout=setup;root.corRefresh=refresh;status.textContent='Ready';refresh();count();
})();
