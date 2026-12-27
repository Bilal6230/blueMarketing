(()=>{
'use strict';
window.blueCorrespondenceFiles={
 async read(input){
  const files=Array.from(input?.files||[]);if(files.length>3||files.some(f=>!f.size||f.size>2*1024*1024)||files.reduce((sum,f)=>sum+f.size,0)>4*1024*1024)throw Error('Select up to 3 files, 2 MB each and 4 MB total.');
  return await Promise.all(files.map(f=>new Promise((resolve,reject)=>{const reader=new FileReader();reader.onerror=()=>reject(Error('Could not read '+f.name));reader.onload=()=>resolve({name:f.name,content:String(reader.result).split(',')[1]});reader.readAsDataURL(f);})));
 },
 links(container,base,id,files,label='Attachments'){
  if(!files?.length)return;
  const p=document.createElement('p');p.textContent=label+': ';files.forEach(file=>{const a=document.createElement('a');a.href=base+'/records/'+id+'/attachments/'+encodeURIComponent(file.id);a.textContent=file.name;a.className='mr-2';a.rel='noopener';p.append(a);});container.append(p);
 },
 date(){const d=new Date();return d.getFullYear()+'-'+String(d.getMonth()+1).padStart(2,'0')+'-'+String(d.getDate()).padStart(2,'0');}
};
})();
