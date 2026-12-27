@extends('admin.layouts.master')
@section('title', 'Activity Audit')
@push('style')
<style>
.activity-audit-page{--dv-accent:#167d42;--dv-pale:#eaf8ef;background:#ecf7f0;min-height:calc(100vh - 96px);height:calc(100dvh - 96px);padding:10px 9px 10px;font-size:12px;display:flex;flex-direction:column;overflow:hidden}
.activity-audit-page .audit-heading{border-bottom:2px solid var(--dv-accent);background:#e9f8ef;border-radius:9px;padding:15px 13px;margin-bottom:11px;display:flex;align-items:center;justify-content:space-between;flex:0 0 auto}
.activity-audit-page .audit-heading h2{font-size:16px;font-weight:750;color:var(--dv-accent);margin:0 0 4px}
.activity-audit-page .audit-heading small{color:#59796b}
.activity-audit-page .audit-register{border:1px solid #d8e5dd;border-top:3px solid var(--dv-accent);background:#fff;border-radius:10px;box-shadow:0 2px 13px #193a2910;overflow:hidden;flex:1 1 auto;min-height:0;display:flex;flex-direction:column}
.activity-audit-page .audit-table-wrap{flex:1 1 auto;min-height:0;max-height:none;overflow:auto;position:relative}
.activity-audit-page table.audit-table{font-size:11px;width:100%;margin:0;white-space:nowrap}
.activity-audit-page .audit-table thead th{position:sticky;top:0;background:#e8f7ee;color:#27394b;border:1px solid #d8e4de;border-bottom:2px solid var(--dv-accent);padding:7px;vertical-align:middle;font-weight:750;z-index:1}
.activity-audit-page .audit-table td{border:1px solid #e0e8e3;padding:7px;vertical-align:middle;height:42px}
.activity-audit-page .audit-table tbody tr:nth-child(even){background:var(--fvd-table-alt)}
.activity-audit-page .audit-table tbody tr:hover{background:var(--fvd-table-hover)}
.activity-audit-page .dv-excel-trigger{float:right;background:transparent;border:1px solid transparent;color:var(--dv-accent);border-radius:4px;min-width:22px;height:22px}
.activity-audit-page .dv-excel-trigger:hover,.activity-audit-page .dv-excel-trigger[aria-expanded=true],.activity-audit-page .dv-excel-trigger.dv-has-filter{border-color:var(--dv-accent);background:white}
.activity-audit-page .dv-pagination-footer{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:7px 12px;flex-wrap:wrap;border-top:1px solid #dbe9de;flex:0 0 auto}
.activity-audit-page #dv-pages{display:flex;gap:4px;align-items:center;flex-wrap:wrap}
.activity-audit-page .dv-page-btn{border:1px solid var(--dv-accent);color:var(--dv-accent);background:white;border-radius:5px;min-width:30px;height:29px;font-size:11px}
.activity-audit-page .dv-page-btn.active{background:var(--dv-accent);color:white}
.activity-audit-page .dv-page-btn:disabled{opacity:.4}
.activity-audit-page .dv-page-ellipsis{color:#76867b}
.activity-audit-page .audit-view{background:white;border:1px solid #a7d5b8;color:var(--dv-accent);border-radius:6px;min-width:56px;padding:5px 8px;font-weight:700}
.activity-audit-page .audit-view:hover{background:#e4f5eb}
.activity-audit-page .audit-diff{width:100%;font-size:11px}
.activity-audit-page .audit-diff th,.activity-audit-page .audit-diff td{border:1px solid #d9e8de;padding:6px;word-break:break-word;white-space:normal}
.activity-audit-page .audit-diff th{background:#eaf8ef}
.activity-audit-page .audit-impact{border:1px solid #dce8e1;border-radius:7px;padding:10px;margin:8px 0}
.activity-audit-page .audit-sql-note{padding:9px;background:#fff9e8;border:1px solid #f0e2b1;border-radius:6px}
@media(max-height:480px){.activity-audit-page{height:auto;min-height:380px;overflow:visible}.activity-audit-page .audit-register{min-height:260px}}
</style>
@endpush

@section('content')
<div class="content-wrapper bm-ui bm-voucher-directory daily-voucher-page activity-audit-page" id="audit-page">
 <div class="audit-heading">
  <div><h2>Activity Audit</h2><small>Authentication and business activity · Related database impact</small>
   @if($superadmin)<small class="d-block">Older records lacking stored project context and anonymous login failures appear under Unassigned / legacy.</small>@endif
  </div>
  <div class="d-flex flex-wrap align-items-center" style="gap:8px">
   <label for="audit-project-scope" class="mb-0">Project</label>
   <select id="audit-project-scope" class="form-control form-control-sm w-auto" aria-label="Filter by project">
    @if($superadmin)<option value="all" @selected($projectScope === 'all')>All projects</option>@endif
    @foreach($projects as $id=>$name)<option value="{{ $id }}" @selected($projectScope === (string) $id)>{{ $name }}</option>@endforeach
    @if($superadmin)<option value="unassigned" @selected($projectScope === 'unassigned')>Unassigned / legacy</option>@endif
   </select>
   <a href="{{ route('dashboard') }}" class="btn btn-outline-secondary btn-sm">Dashboard</a>
  </div>
 </div>
 <div class="audit-register bm-card bm-voucher-table-card">
  @include('admin.partials.table-export-placeholder')
  <div class="audit-table-wrap table-responsive" id="dv-table-wrap">
   <table id="activityAuditTable" class="table bm-table table-bordered table-hover audit-table">
    <thead><tr><th>#</th>
    @foreach(['date'=>'Date / Time','actor_id'=>'Actor','method'=>'Action','route'=>'Route','table'=>'Affected Tables','status'=>'Status','ip'=>'IP'] as $field=>$label)
    <th class="dv-filter-heading" data-field="{{ $field }}"><span>{{ $label }}</span>
     <button type="button" class="dv-excel-trigger" data-column="{{ $field }}" title="Sort and filter {{ $label }}" aria-label="Sort and filter {{ $label }}" aria-expanded="false" aria-haspopup="dialog"><i class="fas fa-caret-down"></i></button>
    </th>
    @endforeach
    <th>Project context</th><th>Actions</th></tr></thead>
    <tbody id="dv-rows">@include('admin.partials.table-skeleton-rows', ['rowCount'=>10,'columnWidths'=>[45,75,80,60,90,90,55,70,80,45]])</tbody>
   </table>
  </div>
  <div class="dv-pagination-footer">
   <div class="d-flex align-items-center" style="gap:8px"><span id="dv-record-summary" class="dv-total-records">Loading records...</span><label class="bm-records-toolbar mb-0">Rows <select class="form-control form-control-sm" id="dv-page-length" aria-label="Rows per page"><option>10</option><option selected>25</option><option>50</option><option>100</option></select></label><button class="btn btn-outline-secondary btn-sm" type="button" id="audit-reset">Reset filters</button></div>
   <nav id="dv-pages" aria-label="Activity pagination"></nav>
  </div>
 </div>
 <div class="modal fade" id="audit-detail-modal" tabindex="-1" role="dialog" aria-labelledby="audit-detail-title" aria-hidden="true">
  <div class="modal-dialog modal-lg modal-dialog-centered" role="document"><div class="modal-content">
   <div class="modal-header"><div><h5 class="modal-title" id="audit-detail-title">Activity Details</h5><small id="audit-detail-subtitle" class="text-muted"></small></div>
    <button class="close" type="button" data-dismiss="modal" aria-label="Close"><span>&times;</span></button></div>
   <div class="modal-body" id="audit-detail-body" style="max-height:65vh;overflow-y:auto"></div>
   <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Close</button></div>
  </div></div>
 </div>
</div>
@endsection
@push('script')
<script>
$(function(){
 const indexUrl=@json(route('activity-audit.index')),detailBase=@json(url('/admin/activity-audit'));
 const $body=$('#dv-rows');
 let start=0,length=25,filtered=0,total=0,sortColumn='date',sortDirection='desc',xhr=null,seq=0;
 const voucherColumns=$.blueVoucherColumnFilters.init({
  initialOptions:@json($initialFilterOptions),formSelector:'#audit-unused-form',
  triggerSelector:'#activityAuditTable .dv-excel-trigger',
  tableWrapSelector:'#dv-table-wrap',
  searchOnly:['actor_id','route','table','ip'],selectionLimit:100,
  choicesFor:function(field,fallback){return (@json($initialFilterOptions))[field]||fallback;},
  getStart:()=>start,getLength:()=>length,getSortColumn:()=>sortColumn,
  getSortDirection:()=>sortDirection,
  onSort:(field,direction)=>{sortColumn=field;sortDirection=direction;},
  onChange:()=>{start=0;load();}
 });
 function display(value){return value===null||value===undefined||value===''?'—':String(value);}
 function cell(value){return $('<td>').text(display(value));}
 function actorName(row){return Number(row.actor_id)===0 ? 'Unauthenticated attempt' : (row.actor_name||'Former user')+' (#'+row.actor_id+')';}
 function filters(){return $.extend({},voucherColumns.queryParams(),{project_scope:$('#audit-project-scope').val()});}
 function rowValues(row){return [row.id,row.created_at,actorName(row),row.action,row.route_name,row.affected_tables,row.response_status,row.ip_address,row.project_name,''].map(display);}
 const exportTools=$.blueModernDirectoryTools.mount({table:'#activityAuditTable',card:'.activity-audit-page .audit-register',title:'Activity Audit',strictReport:true,
  getRows:async function(){
   const params=filters(),rows=[];let expected=null;
   do{
    const result=await $.ajax({url:indexUrl,method:'GET',data:$.extend({},params,{start:rows.length,length:100}),dataType:'json',headers:{Accept:'application/json'}});
    const count=Number(result.recordsFiltered);
    if(!Array.isArray(result.data)||!Number.isSafeInteger(count)||count<0||count>5000)throw new Error('Narrow the audit filters before exporting (maximum 5,000 rows).');
    if(expected===null)expected=count;
    if(expected!==count||(!result.data.length&&rows.length<expected)||rows.length+result.data.length>expected)throw new Error('Audit records changed during export. Please retry.');
    result.data.forEach(function(row){rows.push(rowValues(row));});
   }while(rows.length<expected);
   return rows;
  }
 });
 function pagination(){
  $.blueVoucherPagination.render({container:'#dv-pages',summary:'#dv-record-summary',
   total:filtered,allTotal:total,start:start,length:length,buttonClass:'dv-page-btn',
   onPage:function(next){start=next;load();$('#dv-table-wrap').scrollTop(0);}
  });
 }
 function load(){
  const current=++seq;if(xhr)xhr.abort();
  $.blueTableSkeleton.show($body,{rows:10,columns:10,tone:'neutral',directory:true,widths:[45,75,80,60,90,90,55,70,80,45]});
  if(exportTools)exportTools.refresh();
  $('#dv-record-summary').text('Loading records...');$('#dv-pages').empty();
  xhr=$.ajax({url:indexUrl,method:'GET',data:filters(),
   dataType:'json',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}})
   .done(function(result){
    if(current!==seq)return;
    filtered=Number(result.recordsFiltered||0);total=Number(result.recordsTotal||0);
    $body.empty();
    $.each(result.data||[],function(_,row){
     const $tr=$('<tr>');
     $tr.append(cell(row.id),cell(row.created_at),cell(actorName(row)),
      cell(row.action),cell(row.route_name),cell(row.affected_tables),cell(row.response_status),cell(row.ip_address),cell(row.project_name));
     $tr.append($('<td>').append($('<button>',{type:'button','class':'audit-view','data-id':row.id})
      .append($('<i>',{'class':'fas fa-eye mr-1'})).append(' View')));
     $body.append($tr);
    });
    if(!filtered)$body.append($('<tr>').append($('<td>',{colspan:10,'class':'text-center text-muted py-4',text:'No matching activity records.'})));
    pagination();if(exportTools)exportTools.refresh();
   }).fail(function(response,status){
    if(status==='abort'||current!==seq)return;
    $body.empty().append($('<tr>').append($('<td>',{colspan:10,'class':'text-center text-danger py-4',text:'Could not load activity records. Check filters and retry.'})));
    $('#dv-record-summary').text('Unable to load records');
    $.blueUiFeedback.failure($(),response,'Could not load activity records. Check filters and retry.');
   }).always(function(){if(current===seq)$.blueTableSkeleton.clear($body);});
 }
 $('#audit-project-scope').on('change',function(){start=0;load();});
 $('#dv-page-length').on('change',function(){length=Number($(this).val())||25;start=0;load();});
 $('#audit-reset').on('click',function(){voucherColumns.reset();$('#audit-project-scope').val(@json($projectScope));sortColumn='date';sortDirection='desc';start=0;length=25;$('#dv-page-length').val('25');voucherColumns.updateSortArrows();load();});
 function renderDiff($target,before,after){
  const names=[...new Set([...Object.keys(before||{}),...Object.keys(after||{})])].filter(key=>JSON.stringify((before||{})[key])!==JSON.stringify((after||{})[key]));
  if(!names.length){$target.append($('<div>',{'class':'text-muted',text:'Record identity captured; no allowlisted field values available.'}));return;}
  const $table=$('<table>',{'class':'audit-diff'}),$tbody=$('<tbody>');
  $table.append($('<thead>').append($('<tr>').append($('<th>').text('Field'),$('<th>').text('Before'),$('<th>').text('After'))));
  $.each(names,function(_,key){$tbody.append($('<tr>').append(cell(key),cell((before||{})[key]),cell((after||{})[key])));});
  $target.append($table.append($tbody));
 }
 $('#dv-rows').on('click','.audit-view',function(){
  const id=$(this).data('id'),$modal=$('#audit-detail-modal'),$target=$('#audit-detail-body');
  $('#audit-detail-title').text('Activity #'+id);$('#audit-detail-subtitle').text('');
  $target.empty().append($('<div>',{'class':'text-center text-muted p-4',text:'Loading activity details...'}));
  $modal.modal('show');
  $.getJSON(detailBase+'/'+encodeURIComponent(id)).done(function(data){
   const a=data.event;
   $('#audit-detail-subtitle').text(actorName(a)+' · '+a.action+' · '+a.created_at+' · '+(a.route_name||a.request_path)+' · '+a.project_name);
   $target.empty();
   const rows=data.impacts.filter(i=>i.capture_type==='eloquent_row'||i.capture_type==='db_trigger_row');
   const sql=data.impacts.filter(i=>i.capture_type==='sql_statement');
   $target.append($('<h6>',{text:'Captured row changes ('+rows.length+')'}));
   if(!rows.length){
    const notes={REJECTED:'Rejected request; no committed database changes captured.',SAVE:'Form saved successfully; no changed business rows captured.',LOGIN:'Authentication succeeded; credentials were not recorded.',LOGOUT:'Session logout succeeded.',LOGIN_FAILED:'Authentication failed; no verified user identity or credentials were recorded.',LOGOUT_FAIL:'Logout failed; no verified identity recorded.'};
    $target.append($('<p>',{'class':'text-muted',text:notes[a.action]||'No row-level changes captured for this operation. Non-triggered Query Builder writes do not automatically expose exact row values.'}));
   }
   $.each(rows,function(_,item){
    const $card=$('<div>',{'class':'audit-impact'});
    $card.append($('<div>',{'class':'font-weight-bold mb-2',text:item.table_name+' · '+item.operation+' · Record #'+item.record_id+(item.capture_type==='db_trigger_row'?' · Transactional row capture':' · Model event')}));
    let before=null,after=null;
    try{before=JSON.parse(item.before_values||'{}');after=JSON.parse(item.after_values||'{}');}catch(e){}
    renderDiff($card,before||{},after||{});$target.append($card);
   });
   $target.append($('<h6>',{'class':'mt-3',text:'SQL operations by table ('+sql.length+')'}));
   $target.append($('<p>',{'class':'audit-sql-note',text:'These statements ran during the request. Their table and operation are observed; affected row IDs/counts and final committed changes are NOT established by a SQL statement alone.'}));
   if(!sql.length)$target.append($('<p>',{'class':'text-muted',text:'No SQL write statements captured.'}));
   $.each(sql,function(_,item){$target.append($('<div>',{'class':'audit-impact',text:item.table_name+' · '+item.operation+' · '+item.statement_count+' statement(s) observed'}));});
  }).fail(function(xhr){$target.empty().append($('<p>',{'class':'text-danger',text:'Unable to load activity details.'}));$.blueUiFeedback.failure($(),xhr,'Unable to load activity details.');});
 });
 load();
});
</script>
@endpush
