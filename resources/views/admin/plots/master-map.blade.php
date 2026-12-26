@extends('admin.layouts.master')
@push('style')
<style>
@if(request()->boolean('embed'))
html,body{overflow:hidden!important}
.main-header,.main-sidebar,.main-footer,.control-sidebar{display:none!important}
.content-wrapper{margin-left:0!important;min-height:0!important}
.content-wrapper>.content-header{padding:8px 14px!important}
.content-wrapper>.content-header h1{font-size:19px!important}
.content-wrapper>.content-header a[href]{display:none!important}
.pm-stage{height:calc(100dvh - 190px)!important;min-height:270px!important}
.pm-side{max-height:calc(100dvh - 150px)!important}
@endif
.pm-shell{display:grid;grid-template-columns:minmax(0,1fr) 290px;gap:14px}
.pm-card{border:1px solid #c4d3e2;border-radius:9px;background:#fff;overflow:hidden}
.pm-bar{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:11px 13px;border-bottom:1px solid #ccd8e4;background:#f6f9fd}
.pm-bar .form-control{height:37px;font-size:14px;max-width:205px}
.pm-bar .btn{font-size:13px}
.pm-stage{height:min(73vh,760px);min-height:400px;overflow:hidden;background:#eaf0f6;display:flex;align-items:center;justify-content:center}
#pm-map{display:block;width:100%;height:100%;touch-action:none}
#pm-background{pointer-events:none;user-select:none}
#pm-map polygon{stroke:#123453;stroke-width:2;vector-effect:non-scaling-stroke;cursor:pointer;fill-opacity:.58}
#pm-map polygon:hover{stroke:#051728;stroke-width:3;fill-opacity:.83}
#pm-map polygon.pm-selected{stroke:#174cf4;stroke-width:4}
/* Purely visual 2.5D hover treatment. Geometry and stored coordinates never change. */
#pm-map #pm-shapes polygon{transform-box:fill-box;transform-origin:center center;transition:transform .3s cubic-bezier(.16,.84,.26,1),filter .3s ease,stroke-width .3s ease;will-change:transform}
#pm-map #pm-shapes polygon.pm-hover-raised{transform:scale(1.115);filter:drop-shadow(0px 8px 5px rgba(15,36,73,.45));stroke:#0e3c78;stroke-width:3.4;fill-opacity:.9}
.pm-stage{position:relative}
.pm-hover-card{display:none;position:absolute;z-index:7;pointer-events:none;max-width:215px;min-width:128px;padding:9px 12px;border:1px solid #8eacc8;border-radius:9px;background:rgba(255,255,255,.97);color:#153a63;box-shadow:0 12px 28px #0e274840;font-size:12px;line-height:1.5;white-space:pre-line}
.pm-hover-card.pm-visible{display:block}
@media(prefers-reduced-motion:reduce){#pm-map #pm-shapes polygon{transition:none}#pm-map #pm-shapes polygon.pm-hover-raised{transform:none}}

#pm-map .pm-draft{fill:#00a5ff33;stroke:#0666dd;stroke-width:3;stroke-dasharray:6 4;vector-effect:non-scaling-stroke}
#pm-map .pm-point{fill:#fff;stroke:#075ab6;stroke-width:2}
.pm-side{padding:14px;max-height:77vh;overflow-y:auto}
.pm-side label{font-size:13px;font-weight:700;margin:10px 0 5px}
.pm-side .form-control{font-size:14px}
.pm-side .btn{font-size:13px}
.pm-status{font-weight:700;font-size:13px}
.pm-dot{display:inline-block;width:12px;height:12px;border-radius:3px;margin:0 4px 0 10px}
.pm-notice{padding:10px;border:1px solid #b9cde2;background:#f1f7ff;border-radius:6px;font-size:13px}
.pm-map-empty{text-align:center;color:#385875;padding:35px}
#pm-geometry polygon{pointer-events:none;fill:#00b2ff;fill-opacity:0;stroke:#1586c9;stroke-opacity:0;stroke-width:2;vector-effect:non-scaling-stroke}
#pm-map.pm-tagging #pm-geometry polygon{pointer-events:all;fill-opacity:.10;stroke-opacity:.55;cursor:crosshair}
#pm-map.pm-tagging #pm-geometry polygon:hover{fill-opacity:.34;stroke:#004bc9;stroke-width:3}

.pm-info{padding:9px;border:1px solid #d3e1ee;border-radius:6px;background:#f9fbfd;font-size:13px;white-space:pre-wrap;min-height:72px}
.pm-chip{font-weight:700;font-size:12px}
@media(max-width:950px){.pm-shell{grid-template-columns:1fr}.pm-side{max-height:none}.pm-stage{height:58vh;min-height:340px}}
</style>
@endpush

@section('content')
<div class="content-wrapper">
 <div class="content-header"><div class="container-fluid d-flex justify-content-between align-items-center flex-wrap">
  <h1 class="m-0">Interactive Plot Map <small class="text-muted" style="font-size:15px">— {{ $project->project }}</small></h1>
  <a class="btn btn-outline-secondary btn-sm" href="{{ route('project.plot.index') }}">Back to Plots</a>
 </div></div>
 <section class="content"><div class="container-fluid">
  <div class="pm-bar pm-card mb-3">
    <span class="pm-status">Live status</span>
    <span><i class="pm-dot" style="background:#22aa67"></i>Available</span>
    <span><i class="pm-dot" style="background:#f4af35"></i>Hold</span>
    <span><i class="pm-dot" style="background:#e24a55"></i>Booked / Sold</span>
    <select id="pm-filter" class="form-control form-control-sm ml-2" aria-label="Filter plot status">
      <option value="all">All Plots</option><option value="available">Available</option><option value="hold">Hold</option><option value="booked">Booked / Sold</option>
    </select>
    <input id="pm-search" class="form-control form-control-sm" placeholder="Search plot number" aria-label="Search plot number">
    <button type="button" class="btn btn-outline-primary btn-sm" id="pm-reset">Reset Zoom</button>
    <button type="button" class="btn btn-outline-primary btn-sm" id="pm-refresh">Refresh Status</button>
    <label class="mb-0 ml-auto"><input id="pm-buyer" type="checkbox" disabled> Show Buyer Names</label>
  </div>
  <div class="pm-shell">
   <div class="pm-card">
    <div class="pm-stage" id="pm-stage">
      <div id="pm-hover-card" class="pm-hover-card" role="status" aria-live="off"></div>
      <svg id="pm-map" viewBox="0 0 1000 1000" preserveAspectRatio="none" aria-label="Society interactive master plan" role="img">
       <image id="pm-background" x="0" y="0" width="1000" height="1000" preserveAspectRatio="none"></image>
       <g id="pm-geometry"></g><g id="pm-shapes"></g><g id="pm-drafting"></g>
      </svg>
    </div>
    <div class="pm-bar"><span id="pm-count">Loading plots...</span><span class="text-muted ml-auto">Scroll to zoom, drag to pan. Select a plot to view details.</span></div>
   </div>
   <aside class="pm-card pm-side">
    <h5 style="font-weight:750">Plot Information</h5>
    <div id="pm-details" class="pm-info">Select a tagged plot to see its current status.</div>
    @if($canEditMap)
      <hr>
      <h5 style="font-weight:750">Map Administration</h5>
      <div class="pm-notice">Upload the project-approved SVG vector map or PNG / JPG / WebP (max 20MB). DXF/DWG must first be converted to SVG. Uploading a different image is blocked while plot tags exist.</div>
      <form id="pm-upload-form" class="mt-2">
        <label for="pm-file">Master Plan Image</label>
        <input class="form-control-file" type="file" id="pm-file" name="master_plan" accept=".svg,.png,.jpg,.jpeg,.webp" required>
        <button class="btn btn-primary btn-sm mt-2" type="submit">Upload Master Plan</button>
      </form>
      <hr>
      <label for="pm-plot">Tag an Existing Plot</label>
      <select id="pm-plot" class="form-control"><option value="">Select Plot Number</option></select>
      <p class="text-muted mt-2 mb-2" style="font-size:12px">Select a plot and Start Tagging, then click its SVG boundary once. For unrecognized shapes or raster plans, click at least 3 boundary corners manually. Press Save Boundary. This links geometry only—no booking or sale record is changed.</p>
      <div id="pm-corner-counter" class="pm-notice mb-2" aria-live="polite">Select a plot, then Start Tagging. Selected corners: 0/3 minimum.</div>
      <div class="d-flex flex-wrap" style="gap:5px">
       <button class="btn btn-outline-primary btn-sm" id="pm-tag" disabled type="button">Start Tagging</button>
       <button class="btn btn-outline-secondary btn-sm" id="pm-undo" disabled type="button">Undo Point</button>
       <button class="btn btn-success btn-sm" id="pm-save" disabled type="button">Save Boundary</button>
       <button class="btn btn-outline-danger btn-sm" id="pm-clear" disabled type="button">Clear Tag</button>
      </div>
    @endif
    <div id="pm-message" class="pm-notice mt-3" role="status" aria-live="polite">Select the correct project before tagging plots.</div>
   </aside>
  </div>
 </div></section>
</div>
@endsection

@push('script')
<script>
(function(){
'use strict';
const endpoints={
 data:@json(route('project.plot.map.data')),
 shapes:@json(route('project.plot.map.shapes')),
 image:@json(route('project.plot.map.image')),
 upload:@json(route('project.plot.map.upload')),
 tag:@json(route('project.plot.map.tag',['plot'=>987654321])),
 clear:@json(route('project.plot.map.clear',['plot'=>987654321]))
};
const canEdit=@json($canEditMap);
const preselectedPlot=new URLSearchParams(location.search).get('plot');
const embedded=new URLSearchParams(location.search).get('embed')==='1';
const token=@json(csrf_token());
const ns='http://www.w3.org/2000/svg',svg=document.getElementById('pm-map'),
 background=document.getElementById('pm-background'),shapes=document.getElementById('pm-shapes'),
 drafting=document.getElementById('pm-drafting'),details=document.getElementById('pm-details'),
 message=document.getElementById('pm-message');
let plots=[],geometry=[],view={x:0,y:0,w:1000,h:1000},selected=null,draft=[],tagging=false,hasMap=false,drag=null,buyerAllowed=false,imageRatio=1,saving=false,loading=false,pendingLoad=false,mapRevision=null,geometryRevision=null;
let hoverTimer=null,hoverShape=null;
const hoverCard=document.getElementById('pm-hover-card'),hoverStage=document.getElementById('pm-stage');
function leavePlotHover(){
 if(hoverTimer!==null){clearTimeout(hoverTimer);hoverTimer=null;}
 if(hoverShape){hoverShape.classList.remove('pm-hover-raised');hoverShape=null;}
 hoverCard.classList.remove('pm-visible');
}
function locateHoverCard(ev){
 const rect=hoverStage.getBoundingClientRect();
 const width=hoverCard.offsetWidth||170,height=hoverCard.offsetHeight||65;
 const x=Math.max(6,Math.min(rect.width-width-7,ev.clientX-rect.left+16));
 const y=Math.max(6,Math.min(rect.height-height-7,ev.clientY-rect.top-height-10));
 hoverCard.style.left=x+'px';hoverCard.style.top=y+'px';
}
function hoverPlot(shape,plot,ev){
 if(tagging)return;
 leavePlotHover();
 const point={clientX:ev.clientX,clientY:ev.clientY};
 hoverTimer=setTimeout(()=>{
   if(!shape.isConnected||tagging)return;
   hoverShape=shape;
   shape.classList.add('pm-hover-raised');
   shape.parentElement.appendChild(shape);
   hoverCard.textContent='Plot '+plot.number+'  ·  '+(plot.status==='booked'?'Booked / Sold':plot.status==='hold'?'On Hold':'Available')
     +'\nSize: '+safeText(plot.size)+' '+safeText(plot.unit)
     +(buyerAllowed&&document.getElementById('pm-buyer').checked&&plot.buyer?'\nBuyer: '+plot.buyer:'');
   hoverCard.classList.add('pm-visible');
   locateHoverCard(point);
 },300);
}

function updateTagButtons(){
 if(!canEdit)return;
 const pick=document.getElementById('pm-plot'),id=pick.value;
 const selectedPlot=plots.find(p=>String(p.id)===String(id));
 const count=document.getElementById('pm-corner-counter');
 if(count)count.textContent=tagging
  ? 'Selected corners: '+draft.length+'/3 minimum'+(draft.length>=3?' — Ready to save.':' — Select '+(3-draft.length)+' more.')
  : 'Select a plot, then Start Tagging. Selected corners: 0/3 minimum.';
 document.getElementById('pm-tag').disabled=saving||!hasMap||!selectedPlot;
 document.getElementById('pm-undo').disabled=saving||!tagging||draft.length===0;
 document.getElementById('pm-save').disabled=saving||!tagging||!selectedPlot||draft.length<3;
 svg.classList.toggle('pm-tagging',tagging);
 document.getElementById('pm-clear').disabled=saving||!selectedPlot||!Array.isArray(selectedPlot.polygon)||selectedPlot.polygon.length<3;
}
function el(name,attrs){let node=document.createElementNS(ns,name);Object.entries(attrs||{}).forEach(([k,v])=>node.setAttribute(k,String(v)));return node;}
function msg(s){message.textContent=s;}
function fitMapAspect(){
 const box=document.getElementById('pm-stage').getBoundingClientRect();
 if(!box.width||!box.height)return;
 let width=Math.min(box.width,box.height*imageRatio);
 svg.style.width=width+'px';
 svg.style.height=width/imageRatio+'px';
}
function renderView(){svg.setAttribute('viewBox',[view.x,view.y,view.w,view.h].join(' '));}
function bounds(v,min,max){return Math.max(min,Math.min(max,v));}
function position(ev){
 const rect=svg.getBoundingClientRect();
 if(rect.width<=0||rect.height<=0)return null;
 // The image and polygons share a normalized SVG viewBox. Use actual onscreen
 // coordinates instead of CTM (which can be wrong after CSS resizing/zoom).
 return {x:view.x+(ev.clientX-rect.left)*view.w/rect.width,
         y:view.y+(ev.clientY-rect.top)*view.h/rect.height};
}
function safeText(s){return String(s==null?'':s);}
function plotInfo(p){selected=p.id;details.textContent='Plot: '+p.number+'\nSize: '+safeText(p.size)+' '+safeText(p.unit)+'\nStatus: '+(p.status==='booked'?'Booked / Sold':p.status==='hold'?'Hold':'Available')+(buyerAllowed && p.buyer?'\nBuyer: '+p.buyer:'');render();}
function draftDisplay(){updateTagButtons();drafting.replaceChildren();if(!draft.length)return;drafting.appendChild(el('polyline',{points:draft.map(p=>p.join(',')).join(' '),class:'pm-draft'}));draft.forEach(p=>drafting.appendChild(el('circle',{cx:p[0],cy:p[1],r:4,class:'pm-point'})));}
function renderGeometry(){
 const group=document.getElementById('pm-geometry');group.replaceChildren();
 if(!canEdit)return;
 geometry.forEach(g=>{
    const occupied=plots.some(p=>Array.isArray(p.polygon)&&p.polygon.length>=3
        && polygonsMatch(p.polygon,g.points) && String(p.id)!==String(document.getElementById('pm-plot')?.value));
    if(occupied)return;
    const node=el('polygon',{points:g.points.map(pt=>pt.join(',')).join(' '),'aria-label':'Selectable map shape'});
    node.addEventListener('pointerdown',ev=>{
        if(!tagging||saving)return;
        ev.preventDefault();ev.stopPropagation();
        draft=g.points.map(pt=>pt.slice());
        msg('SVG boundary selected. Verify it matches the plot, then Save Boundary.');
        draftDisplay();
    });
    group.appendChild(node);
 });
}
function polygonsMatch(a,b){
 if(a.length!==b.length)return false;
 return a.every(pt=>b.some(other=>Math.abs(Number(pt[0])-Number(other[0]))<.03&&Math.abs(Number(pt[1])-Number(other[1]))<.03));
}
function render(){
 leavePlotHover();
 renderGeometry();
 shapes.replaceChildren();let filter=document.getElementById('pm-filter').value,query=document.getElementById('pm-search').value.trim().toLowerCase(),count=0;
 plots.forEach(p=>{
  if(!Array.isArray(p.polygon)||p.polygon.length<3)return;
  if(filter!=='all'&&p.status!==filter)return;
  if(query&&!p.number.toLowerCase().includes(query))return;
  count++;
  let color=p.status==='booked'?'#e24a55':p.status==='hold'?'#f4af35':'#22aa67';
  let shape=el('polygon',{points:p.polygon.map(pt=>pt.join(',')).join(' '),fill:color,class:selected===p.id?'pm-selected':''});
  shape.setAttribute('aria-label','Plot '+p.number+', '+p.status);
  shape.setAttribute('tabindex','0');
  shape.setAttribute('role','button');
  shape.addEventListener('pointerenter',ev=>hoverPlot(shape,p,ev));
  shape.addEventListener('pointerleave',leavePlotHover);
  shape.addEventListener('pointercancel',leavePlotHover);
  shape.addEventListener('focus',()=>{const rect=shape.getBoundingClientRect();hoverPlot(shape,p,{clientX:rect.left+rect.width/2,clientY:rect.top+rect.height/2});});
  shape.addEventListener('blur',leavePlotHover);
  shape.addEventListener('keydown',ev=>{if(ev.key==='Enter'||ev.key===' '){ev.preventDefault();plotInfo(p);}});
  shape.addEventListener('click',ev=>{if(tagging)return;ev.stopPropagation();leavePlotHover();plotInfo(p);});
  shapes.appendChild(shape);
  const cx=p.polygon.reduce((sum,pt)=>sum+Number(pt[0]),0)/p.polygon.length;
  const cy=p.polygon.reduce((sum,pt)=>sum+Number(pt[1]),0)/p.polygon.length;
  if(view.w<530) {
   const t=el('text',{x:cx,y:cy,'font-size':Math.min(14,view.w/50),'font-weight':700,'text-anchor':'middle',fill:'#142536','pointer-events':'none'});
   let label=p.number;
   if(buyerAllowed&&document.getElementById('pm-buyer').checked&&p.buyer&&view.w<260)label+=' - '+p.buyer;
   t.textContent=label;shapes.appendChild(t);
  }
 });
 document.getElementById('pm-count').textContent=count+' tagged plots shown / '+plots.length+' total plots';
 draftDisplay();
}
function load(){
 if(loading){pendingLoad=true;return;}loading=true;pendingLoad=false;
 return fetch(endpoints.data,{headers:{Accept:'application/json'},credentials:'same-origin'})
 .then(r=>{if(!r.ok)throw Error('Unable to load map data (HTTP '+r.status+').');return r.json();})
 .then(d=>{
   plots=d.plots||[];hasMap=!!d.has_map;buyerAllowed=!!d.buyer_visible;
   document.getElementById('pm-buyer').disabled=!buyerAllowed;
   const revision=hasMap?String(d.map_revision||'legacy'):null;
   if(hasMap&&mapRevision!==revision){
     mapRevision=revision;
     const url=endpoints.image+'?v='+encodeURIComponent(revision);
     const probe=new Image();
     probe.onload=()=>{if(mapRevision!==revision)return;imageRatio=probe.naturalWidth/probe.naturalHeight;fitMapAspect();background.setAttribute('href',url);};
     probe.onerror=()=>{if(mapRevision===revision){mapRevision=null;msg('Master plan image could not be loaded. Check project map permissions.');}};
     probe.src=url;
   }else if(!hasMap){mapRevision=null;geometryRevision=null;geometry=[];background.removeAttribute('href');imageRatio=1;fitMapAspect();}
   const selector=document.getElementById('pm-plot');
   if(selector){let current=selector.value||preselectedPlot;selector.replaceChildren(new Option('Select Plot Number',''));plots.forEach(p=>selector.add(new Option(p.number+(p.polygon?' [Tagged]':''),p.id)));selector.value=current;}
   if(selected){let now=plots.find(p=>p.id===selected);if(now)details.textContent='Plot: '+now.number+'\nSize: '+safeText(now.size)+' '+safeText(now.unit)+'\nStatus: '+now.status+(buyerAllowed&&now.buyer?'\nBuyer: '+now.buyer:'');}
   if(!hasMap)msg('No master plan uploaded yet. Upload the project-approved plan to begin.');
   else msg('Map loaded. Colors reflect current project plot/hold/booking records.');
   if(!hasMap||geometryRevision===revision){render();updateTagButtons();return;}
   return fetch(endpoints.shapes,{credentials:'same-origin',headers:{Accept:'application/json'}})
      .then(res=>{if(!res.ok)throw Error('Unable to load map geometry.');return res.json();})
      .then(result=>{geometryRevision=revision;geometry=result.shapes||[];render();updateTagButtons();})
      .catch(()=>{geometryRevision=null;geometry=[];render();updateTagButtons();});
 }).catch(e=>msg(e.message)).finally(()=>{loading=false;if(pendingLoad){pendingLoad=false;load();}});
}
function request(url,method,body){
 return fetch(url,{method,body,credentials:'same-origin',headers:{'X-CSRF-TOKEN':token,Accept:'application/json',...(body instanceof FormData?{}:{'Content-Type':'application/json'})}})
 .then(async r=>{let d=await r.json().catch(()=>({}));if(!r.ok)throw Error(d.message||Object.values(d.errors||{})[0]?.[0]||'Request failed: '+r.status);return d;});
}
document.getElementById('pm-filter').addEventListener('change',render);
document.getElementById('pm-search').addEventListener('input',render);
document.getElementById('pm-buyer').addEventListener('change',render);
document.getElementById('pm-refresh').addEventListener('click',load);
document.getElementById('pm-reset').addEventListener('click',()=>{view={x:0,y:0,w:1000,h:1000};renderView();render();});
svg.addEventListener('wheel',ev=>{ev.preventDefault();const p=position(ev),factor=ev.deltaY<0?0.8:1.25,newW=bounds(view.w*factor,45,1000),newH=newW;view.x=bounds(p.x-(p.x-view.x)*newW/view.w,0,1000-newW);view.y=bounds(p.y-(p.y-view.y)*newH/view.h,0,1000-newH);view.w=newW;view.h=newH;renderView();render();},{passive:false});
svg.addEventListener('pointerdown',ev=>{if(tagging||ev.button!==0)return;drag={x:ev.clientX,y:ev.clientY,origX:view.x,origY:view.y};svg.setPointerCapture(ev.pointerId);});
svg.addEventListener('pointermove',ev=>{if(!drag)return;let b=svg.getBoundingClientRect();view.x=bounds(drag.origX-(ev.clientX-drag.x)*view.w/b.width,0,1000-view.w);view.y=bounds(drag.origY-(ev.clientY-drag.y)*view.h/b.height,0,1000-view.h);renderView();});
svg.addEventListener('pointerup',()=>drag=null);
document.getElementById('pm-stage').addEventListener('pointerdown',ev=>{
 if(!tagging||saving||ev.button!==0)return;
 // SVG shape clicks select a complete polygon; do not also add a corner.
 if(ev.target.closest && ev.target.closest('#pm-geometry'))return;
 const p=position(ev);
 if(!p||p.x<0||p.y<0||p.x>1000||p.y>1000)return;
 ev.preventDefault();
 ev.stopPropagation();
 draft.push([Number(p.x.toFixed(2)),Number(p.y.toFixed(2))]);
 draftDisplay();
 if(draft.length>=3)msg('Boundary ready ('+draft.length+' corners). Click Save Boundary.');
 else msg('Corner '+draft.length+' added. Select '+(3-draft.length)+' more.');
},true);
if(canEdit){
 const pick=document.getElementById('pm-plot'),tag=document.getElementById('pm-tag');
 pick.addEventListener('change',()=>{tagging=false;draft=[];render();});
 tag.addEventListener('click',()=>{if(!hasMap||!pick.value){msg('Upload a map and select an existing plot first.');return;}leavePlotHover();tagging=true;draft=[];msg('Click a highlighted SVG plot boundary once, or click its corners manually.');render();});
 document.getElementById('pm-undo').addEventListener('click',()=>{if(!tagging||saving)return;draft.pop();draftDisplay();});
 document.getElementById('pm-save').addEventListener('click',()=>{
   if(saving||!tagging||draft.length<3||!pick.value){msg('Select at least 3 corners first.');return;}
   saving=true;updateTagButtons();
   request(endpoints.tag.replace('987654321',pick.value),'PUT',JSON.stringify({points:draft}))
     .then(()=>{tagging=false;draft=[];if(embedded&&window.parent!==window)window.parent.postMessage({event:'plot-map-saved',plotId:pick.value},window.location.origin);return load();})
     .catch(e=>msg(e.message))
     .finally(()=>{saving=false;updateTagButtons();});
 });
 document.getElementById('pm-clear').addEventListener('click',()=>{
   if(saving||!pick.value||!confirm('Clear the selected plot map boundary? This will not delete the plot.'))return;
   saving=true;updateTagButtons();
   request(endpoints.clear.replace('987654321',pick.value),'DELETE',JSON.stringify({}))
     .then(()=>{tagging=false;draft=[];return load();})
     .catch(e=>msg(e.message))
     .finally(()=>{saving=false;updateTagButtons();});
 });
 document.getElementById('pm-upload-form').addEventListener('submit',ev=>{ev.preventDefault();let body=new FormData(ev.currentTarget);request(endpoints.upload,'POST',body).then(()=>{background.removeAttribute('href');return load();}).catch(e=>msg(e.message));});
}
window.addEventListener('resize',fitMapAspect);
if(window.jQuery&&jQuery.blueModuleSync)jQuery.blueModuleSync.register('plot-map',load,()=>!loading&&!tagging&&!saving,{topics:['plots'],fallbackMs:60000});
load();
})();
</script>
@endpush
