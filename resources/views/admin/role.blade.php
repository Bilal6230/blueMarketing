@extends('admin.layouts.master')
@section('title', 'Roles & Permissions')

@push('style')
<style>
.bm-roles{--voucher-accent:#2563eb;--fvd-accent:#2563eb;--fvd-pop-accent:#2563eb;padding:15px 16px 22px;font-size:12px;color:#25354b}
.bm-roles *{box-sizing:border-box}.bm-roles .role-heading{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:12px}
.bm-roles .role-heading h2{font-size:19px;font-weight:750;color:#173a75;margin:0}.bm-roles .role-heading small{font-size:11px;color:#7889a0}
.bm-roles .role-card{overflow:hidden}
.bm-roles .role-toolbar{display:flex;flex-wrap:wrap;align-items:center;gap:10px;padding:12px;border-bottom:1px solid #e7edf5}
.bm-roles input,.bm-roles select{font-size:12px}.bm-roles .role-search{min-width:230px;flex:1 1 260px}
.bm-roles .role-control{height:33px;border:1px solid #d5e0ec;border-radius:7px;background:white;padding:6px 10px;color:#314762}
.bm-roles .role-control:focus{border-color:#3b82f6;box-shadow:0 0 0 2px #3b82f622;outline:none}
/* Keep the directory frame within the application viewport; only rows scroll. */
#rolesApp{display:flex;flex-direction:column;min-height:0!important;height:calc(100dvh - 124px);overflow:hidden}
#rolesApp .role-heading{flex:0 0 auto}
#rolesApp .role-card{display:flex;flex-direction:column;flex:1 1 auto;min-height:0;max-height:100%;overflow:hidden}
#rolesApp .role-toolbar,#rolesApp .role-foot{flex:0 0 auto}
#rolesApp .role-table-scroll{width:100%;flex:1 1 auto;min-height:0;overflow:auto;overscroll-behavior:contain}
#rolesApp .role-table thead th{position:sticky;top:0;z-index:2}
#rolesApp .role-table{border-collapse:separate;border-spacing:0;min-width:620px}
.bm-roles .role-table{width:100%;margin:0;table-layout:fixed;font-size:var(--fvd-table-font)}
.bm-roles .role-table thead th{background:#f0f5fc;border-bottom:2px solid var(--voucher-accent);font-weight:700;color:#273e5e;font-size:var(--fvd-table-heading);padding:var(--bm-table-cell-padding);white-space:nowrap}
.bm-roles .role-table tbody td{padding:var(--bm-table-cell-padding)!important;vertical-align:middle;border:1.5px solid var(--fvd-table-border);height:var(--fvd-row-height)}
.bm-roles .role-table tbody tr:hover{background:#f8fbff}.bm-roles .role-id{font-weight:650;color:#6b7d92}
.bm-roles .role-name{font-weight:750;color:#1d4c8c}.bm-roles .role-guard{background:#eaf2ff;border-radius:6px;padding:4px 8px;color:#1d5fb6;font-size:11px}
.bm-roles .role-foot{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;min-height:44px;gap:9px;padding:7px 12px;border-top:1px solid #e5edf6}
.bm-roles .role-foot .role-pages{display:flex;align-items:center;gap:4px}.bm-roles .role-pages .dv-page-btn{height:29px;min-width:29px;border:1px solid #aacaf5;border-radius:5px;background:white;color:#2563eb;font-size:11px}
.bm-roles .role-pages .dv-page-btn.active{background:#2563eb;color:white}.bm-roles .role-pages .dv-page-btn:disabled{opacity:.45}
.role-editor .modal-dialog{max-width:1080px;width:calc(100% - 36px);margin:24px auto}
.role-editor .modal-content{border:0;border-radius:15px;box-shadow:0 24px 75px #0e203851;overflow:hidden}
.role-editor .modal-header{padding:15px 20px;background:#f8fbff;border-bottom:1px solid #dfe8f4}
.role-editor .modal-title{font-weight:800;font-size:16px;color:#193d72}
.role-editor .modal-body{padding:16px 20px;max-height:calc(100vh - 180px);overflow:hidden;display:flex;flex-direction:column;gap:12px}
.role-editor .modal-footer{background:white;border-top:1px solid #e2eaf4;padding:12px 20px;display:flex;justify-content:space-between;align-items:center}
.role-editor .role-fields{display:grid;grid-template-columns:minmax(0,2fr) minmax(0,1fr);gap:12px}
.role-editor label{font-size:14px;font-weight:700;color:#334c69;margin-bottom:5px}.role-editor .form-control{height:38px;border-color:#cfdcea;border-radius:7px;font-size:14px}
.role-editor .role-permission-tools{display:flex;gap:8px;align-items:center;flex-wrap:wrap}
.role-editor .role-permission-tools input{flex:1 1 250px}.role-editor .role-selected{font-weight:700;color:#1f5fad;background:#e9f2ff;border-radius:15px;padding:5px 10px}
.role-editor .role-permission-grid{display:grid;grid-template-columns:310px minmax(0,1fr);border:1px solid #dce5f1;border-radius:10px;overflow:hidden;height:min(430px,51vh)}
.role-editor .role-navigation{overflow-y:auto;background:#f6f9fe;border-right:1px solid #dfe7f2;padding:9px}
.role-editor .role-nav-item{width:100%;border:0;background:transparent;text-align:left;border-radius:7px;padding:9px 11px;margin-bottom:3px;font-size:14px;color:#344c69;display:flex;justify-content:space-between;gap:5px;align-items:center}
.role-editor .role-nav-item.active{background:#dfeeff;color:#1459a7;font-weight:800}
.role-editor .role-nav-item:hover{background:#eaf3ff}
.role-editor .role-nav-count{font-size:12px;font-weight:700;color:#5e7ba0}
.role-editor .role-nav-item>span:first-child{min-width:0;overflow-wrap:anywhere;line-height:1.35}
.role-editor .role-nav-count{flex-shrink:0}
.role-editor .role-nav-group{padding:12px 9px 5px;color:#72869f;font-size:12px;font-weight:800;letter-spacing:.055em}
.role-editor .role-nav-group:first-child{padding-top:5px}
.role-editor .role-permission-content{overflow:auto;padding:13px 15px}
.role-editor .role-permission-tools,.role-editor .role-permission-content,.role-editor .role-selected,.role-editor .modal-footer{font-size:14px}
.role-editor .role-panel-head{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:9px}
.role-editor .role-panel-head h5{font-size:14px;font-weight:800;color:#21496f;margin:0}
.role-editor .role-permissions{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:7px}
.role-editor .role-permission-item{font-size:14px;display:flex;align-items:center;gap:7px;padding:9px 10px;border:1px solid #e1eaf4;border-radius:7px;min-height:39px;background:white;cursor:pointer;margin:0!important;font-weight:500;color:#334d67}
.role-editor .role-permission-item:has(input:checked){background:#eaf4ff;border-color:#9dcbfc;color:#17569d}
.role-editor .role-permission-item input{margin:0;accent-color:#236bd1}
.role-editor .role-permission-item.danger{color:#b64242}
.role-editor .role-notice{background:#f4f8fd;border:1px solid #dfebf8;padding:8px 11px;border-radius:7px;color:#637b99;font-size:12px}
.role-editor .role-inline-errors{font-size:12px;color:#b42318;min-height:0}
@media(max-width:760px){.role-editor .role-permission-grid{grid-template-columns:180px minmax(0,1fr)}.role-editor .role-permissions{grid-template-columns:1fr 1fr}.role-editor .modal-dialog{margin:12px auto;width:calc(100% - 18px)}}
@media(max-width:540px){.role-editor .role-fields{grid-template-columns:1fr}.role-editor .role-permission-grid{grid-template-columns:110px 1fr}.role-editor .role-permissions{grid-template-columns:1fr}.bm-roles{padding:12px 8px}}
</style>
@endpush

@section('content')
<div class="content-wrapper bm-ui bm-voucher-directory bm-roles" id="rolesApp">
  <div class="role-heading">
    <div><h2>Roles & Permissions</h2><small>Manage access by module and action · Selected project independent</small></div>
    <div class="d-flex align-items-center" style="gap:7px">
      @can('create role')<button type="button" class="btn btn-primary btn-sm" id="roleAdd"><i class="fas fa-plus mr-1"></i> New Role</button>@endcan
      <a href="{{ route('dashboard') }}" class="btn btn-outline-secondary btn-sm">Dashboard</a>
    </div>
  </div>
  <div class="role-card bm-card bm-voucher-table-card">
    @include('admin.partials.table-export-placeholder')
    <div class="role-table-scroll">
      <table class="table table-bordered table-hover bm-table role-table" id="rolesTable">
        <colgroup><col style="width:65px"><col style="width:24%"><col style="width:12%"><col style="width:19%"><col style="width:20%"><col style="width:95px"></colgroup>
        <thead><tr>
          @foreach(['id'=>'ID','name'=>'Name','guard'=>'Guard','date'=>'Updated','updated_by'=>'Updated By'] as $field=>$label)
            <th><span>{{ $label }}</span><button class="dv-excel-trigger" type="button" data-column="{{ $field }}" aria-expanded="false" aria-haspopup="dialog" title="Filter or sort {{ $label }}" aria-label="Filter {{ $label }}"><i class="fas fa-caret-down"></i></button></th>
          @endforeach
          <th>Actions</th>
        </tr></thead>
        <tbody id="roleRows" aria-busy="true">
          @include('admin.partials.table-skeleton-rows', ['rowCount'=>10,'columnWidths'=>[45,85,55,75,75,45]])
        </tbody>
      </table>
    </div>
    <div class="role-foot dv-pagination-footer"><div class="d-flex align-items-center" style="gap:8px"><small id="roleSummary" class="text-muted">Loading records...</small><label class="bm-records-toolbar mb-0">Rows <select id="rolePageSize" class="role-control" aria-label="Entries per page"><option>10</option><option selected>25</option><option>50</option><option>100</option></select></label><button type="button" id="roleReset" class="btn btn-outline-secondary btn-sm">Reset filters</button></div><div id="rolePages" class="role-pages"></div></div>
  </div>
</div>
@endsection

@section('modal')
<div class="modal fade role-editor" id="roleEditor" tabindex="-1" role="dialog" aria-labelledby="roleEditorTitle" aria-hidden="true">
 <div class="modal-dialog modal-dialog-centered" role="document"><div class="modal-content">
  <div class="modal-header"><div><h5 class="modal-title" id="roleEditorTitle">Create Role</h5><small class="text-muted">Assign only the permissions this role needs</small></div><button type="button" class="close" data-dismiss="modal" aria-label="Close"><span>&times;</span></button></div>
  <form id="roleForm" autocomplete="off" data-ajax="off" novalidate>
   @csrf
   <input type="hidden" name="id" id="roleEditId">
   <div class="modal-body">
    <div class="role-fields">
     <div><label for="roleName">Role Name *</label><input id="roleName" name="name" class="form-control" maxlength="255" required placeholder="e.g. Finance Data Operator"></div>
     <div><label for="roleGuard">Guard *</label><select class="form-control" id="roleGuard" name="guard_name" required><option value="web">Web</option><option value="api">API</option></select></div>
    </div>
    <div class="role-permission-tools">
      <input type="search" id="rolePermissionSearch" class="form-control" placeholder="Search vouchers, modules or actions..." aria-label="Search permissions">
      <span class="role-selected" id="roleSelectedCount">0 selected</span>
      <button class="btn btn-outline-secondary btn-sm" id="roleClearVisible" type="button">Clear section</button>
    </div>
    <div class="role-permission-grid">
      <nav class="role-navigation" id="roleNavigation" aria-label="Permission sections"></nav>
      <section class="role-permission-content">
        <div class="role-panel-head"><h5 id="rolePanelTitle">Daily Entries</h5><button type="button" class="btn btn-outline-primary btn-sm" id="roleSelectVisible">Select section</button></div>
        <div class="role-permissions" id="rolePermissionChoices"></div>
        <p class="text-muted small mt-3" id="rolePermissionEmpty" style="display:none">No matching permissions in this section.</p>
      </section>
    </div>
    <div class="role-notice"><i class="fas fa-info-circle mr-1"></i> Permissions are loaded fresh from the database each time Edit opens. Legacy generic permissions are hidden; existing legacy grants, if any, are preserved.</div>
    <div class="role-inline-errors" id="roleFormErrors" role="alert" aria-live="polite"></div>
   </div>
   <div class="modal-footer"><button type="button" class="btn btn-outline-secondary btn-sm" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary btn-sm" id="roleSave"><i class="fas fa-check mr-1"></i> Save Role</button></div>
  </form>
 </div></div>
</div>
@endsection

@section('js')
<script>
$(function(){
  'use strict';
  var rows=@json($roleRows),catalog=@json($permissionRows),modules=@json($financeDefinitions);
  var allowEdit=@json(auth()->user()->can('update role')),allowDelete=@json(auth()->user()->can('delete role'));
  var editorMode='create',editId=null,activeSection='finance:cr',selected=new Set(),sortColumn='id',sortDir='asc',page=1,refreshing=false,writing=false,exportTools=null;
  var permissionMap={};$.each(catalog,function(_,p){permissionMap[p.name+'|'+p.guard]=p;});
  var safe=function(value){return $('<span>').text(value===undefined||value===null?'':String(value)).html();};
  var notice=function(message,error){return $.blueUiFeedback.notify(error?'error':'success',message);};
  function getValue(row,field){return field==='date'?row.updated:row[field];}
  var columnFilters=$.blueVoucherColumnFilters.init({
    initialOptions:{},formSelector:'#role-unused-form',triggerSelector:'#rolesTable .dv-excel-trigger',
    tableWrapSelector:'#rolesApp .role-table-scroll',searchOnly:['id'],clientRows:true,
    choicesFor:function(field){return $.financeVoucherComponents.choiceValues(rows,function(row){return getValue(row,field);});},
    getStart:function(){return (page-1)*(Number($('#rolePageSize').val())||25);},
    getLength:function(){return Number($('#rolePageSize').val())||25;},
    getSortColumn:function(){return sortColumn;},getSortDirection:function(){return sortDir;},
    onSort:function(field,direction){sortColumn=field;sortDir=direction;},
    onChange:function(){page=1;render();}
  });
  function visibleRows(){return columnFilters.filterRows(rows,getValue);}
  function render(){
    var matches=visibleRows(),length=Number($('#rolePageSize').val())||25,totalPages=Math.max(1,Math.ceil(matches.length/length));
    page=Math.min(page,totalPages);
    var start=(page-1)*length,shown=matches.slice(start,start+length),$body=$('#roleRows').empty();
    if($.blueActionMenu)$.blueActionMenu.close();
    $('#rolesApp .role-table-scroll').scrollTop(0);
    if(!shown.length)$body.append($('<tr>').append($('<td>',{colspan:6,'class':'text-center text-muted py-4',text:'No matching roles'})));
    $.each(shown,function(_,r){
      var $row=$('<tr>');
      $('<td>',{'class':'role-id',text:r.id}).appendTo($row);
      $('<td>',{'class':'role-name',text:r.name}).appendTo($row);
      $('<td>').append($('<span>',{'class':'role-guard',text:r.guard})).appendTo($row);
      $('<td>',{text:r.updated||'—'}).appendTo($row);
      $('<td>',{text:r.updated_by||'—'}).appendTo($row);
      var $action=$('<td>',{'class':'blue-actions-cell'});
      if(!r.locked && allowEdit)$action.append($('<button>',{type:'button','class':'btn btn-outline-primary btn-sm btn-edit','data-id':r.id,'data-blue-action-label':'Edit role',text:'Edit'}));
      if(!r.locked && allowDelete)$action.append($('<button>',{type:'button','class':'btn btn-outline-danger btn-sm btn-delete','data-id':r.id,'data-blue-action-label':'Archive role',text:'Archive'}));
      if(r.locked)$action.append($('<span>',{'class':'text-muted',title:'Protected system role'}).append($('<i>',{'class':'fas fa-lock'})));
      $row.append($action);$body.append($row);
    });
    if($.blueActionMenu)$.blueActionMenu.enhance($body.find('td.blue-actions-cell'));
    $body.attr('aria-busy','false');
    var summary='Showing '+(matches.length?start+1:0)+'–'+Math.min(matches.length,start+length)+' of '+matches.length+' roles';
    $('#roleSummary').text(summary);if(exportTools)exportTools.refresh();
    if($.blueVoucherPagination)$.blueVoucherPagination.render({container:'#rolePages',summary:'#roleSummary',total:matches.length,length:length,start:start,buttonClass:'dv-page-btn',onPage:function(next){page=Math.floor(next/length)+1;render();}});
  }
  $('#rolePageSize').on('change',function(){page=1;render();});
  $('#roleReset').on('click',function(){columnFilters.reset();$('#rolePageSize').val('25');page=1;sortColumn='id';sortDir='asc';columnFilters.updateSortArrows();render();});
  $('#rolesApp .role-table-scroll').on('scroll',function(){if($.blueActionMenu)$.blueActionMenu.close();});
  exportTools=$.blueModernDirectoryTools.mount({table:'#rolesTable',card:'#rolesApp .role-card',title:'Roles',strictReport:true,
    getRows:function(){return visibleRows().map(function(r){return [r.id,r.name,r.guard,r.updated||'—',r.updated_by||'—',''];});}
  });

  function sectionList(){
    var guard=$('#roleGuard').val(),term=$.trim($('#rolePermissionSearch').val()).toLowerCase();
    var available=function(p){return p.guard===guard&&p.category!=='legacy';};
    var sections=[];
    $.each(modules,function(_,m){
      // PPR is the same voucher family as Plot Receive Payment. Its daily
      // voucher permission names still exist and must remain effective.
      // Display one action choice that grants both applicable scopes.
      // CP is the previous internal identity for DR, not a second voucher.
      // Keep both permission names effective behind the single DR control.
      if(m.module==='ppr'||m.module==='cp')return;
      var family=m.module==='plot-receipt'?['plot-receipt','ppr']
        :(m.module==='dr'?['dr','cp']:[m.module]);
      var byAction={};
      $.each(family,function(_,module){
        var definition=modules.find(function(d){return d.module===module;});
        if(!definition)return;
        $.each(definition.actions,function(_,action){
          var permissionName='finance '+module+' '+action;
          if(!catalog.some(function(p){return available(p)&&p.name===permissionName;}))return;
          if(!byAction[action])byAction[action]={name:permissionName,names:[],label:action};
          byAction[action].names.push(permissionName);
        });
      });
      var items=Object.keys(byAction).map(function(action){return byAction[action];});
      if(items.length)sections.push({id:'finance:'+m.module,title:m.label,subtitle:'Finance & Daily Entries',
        group:'finance',items:items});
    });
    // Keep one tab for each actual module, instead of dumping every
    // non-finance permission into one overwhelming "Other Modules" tab.
    var general=catalog.filter(function(p){return available(p)&&p.category==='general';});
    var grouped={};
    $.each(general,function(_,p){
      var module=p.module||'other';
      if(!grouped[module])grouped[module]={id:'general:'+module,title:p.module_label||module,
        subtitle:'Application modules',group:'application',items:[]};
      grouped[module].items.push({name:p.name,names:[p.name],label:p.name});
    });
    $.each(Object.keys(grouped).sort(function(a,b){
      return grouped[a].title.localeCompare(grouped[b].title);
    }),function(_,key){sections.push(grouped[key]);});
    if(term){
      sections=sections.map(function(s){return $.extend({},s,{items:s.items.filter(function(i){return (s.title+' '+i.label+' '+i.names.join(' ')).toLowerCase().includes(term);})});}).filter(function(s){return s.items.length;});
    }
    return sections;
  }
  function renderPermissions(){
    var sections=sectionList(),$nav=$('#roleNavigation').empty();
    if(!sections.some(function(s){return s.id===activeSection;}))activeSection=sections.length?sections[0].id:'';
    var previousGroup='';
    $.each(sections,function(_,s){
      if(s.group!==previousGroup){
        previousGroup=s.group;
        $nav.append($('<div>',{'class':'role-nav-group',text:s.group==='finance'?'FINANCE & DAILY ENTRIES':'OTHER MODULES'}));
      }
      var count=s.items.filter(function(i){return i.names.every(function(n){return selected.has(n);});}).length;
      $nav.append($('<button>',{type:'button','class':'role-nav-item'+(s.id===activeSection?' active':''),'data-section':s.id}).append($('<span>',{text:s.title}),$('<span>',{'class':'role-nav-count',text:count+'/'+s.items.length})));
    });
    var current=sections.find(function(s){return s.id===activeSection;}),$items=$('#rolePermissionChoices').empty();
    $('#rolePanelTitle').text(current?current.title:'No results');
    $('#rolePermissionEmpty').toggle(!current);
    if(current)$.each(current.items,function(_,p){
      var $input=$('<input>',{type:'checkbox','data-permission':p.name,checked:p.names.every(function(n){return selected.has(n);})});
      $input.prop('indeterminate',p.names.some(function(n){return selected.has(n);})&&!p.names.every(function(n){return selected.has(n);}));
      $input.data('permission-names',p.names);
      var $label=$('<label>',{'class':'role-permission-item'+(/delete|reject|reverse|return/.test(p.label)?' danger':'')});
      $label.append($input,$('<span>',{text:p.label.replace(/(^|\s)\S/g,function(t){return t.toUpperCase();})}));
      $items.append($label);
    });
    var grant=$('#roleGuard').val(),valid=Array.from(selected).filter(function(n){return !!permissionMap[n+'|'+grant];}).length;
    $('#roleSelectedCount').text(valid+' selected');
  }
  $('#roleNavigation').on('click','.role-nav-item',function(){activeSection=$(this).data('section');renderPermissions();});
  $('#rolePermissionChoices').on('change','input[data-permission]',function(){
    var checked=this.checked;
    $.each($(this).data('permission-names')||[$(this).data('permission')],function(_,name){
      if(checked)selected.add(name);else selected.delete(name);
    });
    renderPermissions();
  });
  $('#rolePermissionSearch').on('input',renderPermissions);
  $('#roleGuard').on('change',function(){selected.clear();renderPermissions();});
  function sectionChange(check){
    var section=sectionList().find(function(s){return s.id===activeSection;});
    if(!section)return;
    $.each(section.items,function(_,p){$.each(p.names,function(_,name){if(check)selected.add(name);else selected.delete(name);});});
    renderPermissions();
  }
  $('#roleSelectVisible').on('click',function(){sectionChange(true);});
  $('#roleClearVisible').on('click',function(){sectionChange(false);});
  function openEditor(role){
    if(writing)return;$.blueValidationFeedback.clear($('#roleForm'));editorMode=role?'edit':'create';editId=role?role.id:null;
    $('#roleEditorTitle').text(role?'Edit Role':'Create Role');
    $('#roleName').val(role?role.name:'');$('#roleEditId').val(role?role.id:'');
    $('#roleGuard').val(role?role.guard:'web');$('#rolePermissionSearch,#roleFormErrors').val('').text('');
    $('#roleFormErrors').text('');selected=new Set(role?role.permissions.filter(function(n){return permissionMap[n+'|'+role.guard]&&permissionMap[n+'|'+role.guard].category!=='legacy';}):[]);
    activeSection='finance:cr';renderPermissions();$('#roleEditor').modal({backdrop:'static',keyboard:false,show:true});
  }
  $('#roleAdd').on('click',function(){openEditor(null);});
  var loadingRoleId=null;
  $('#roleRows').on('click','.btn-edit',function(){
    var id=Number($(this).data('id')),$button=$(this),r=rows.find(function(x){return x.id===id;});
    if(!r || loadingRoleId!==null || writing || refreshing)return;
    loadingRoleId=id;$button.prop('disabled',true);
    // Do not use page-load snapshot to populate security-sensitive grants.
    $.ajax({
      url:@json(route('role.show')),method:'POST',dataType:'json',cache:false,
      headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest','Cache-Control':'no-cache'},
      data:{id:id,_token:@json(csrf_token())}
    }).done(function(result){
      var fresh=result.data;
      if(!fresh || Number(fresh.id)!==id || !Array.isArray(fresh.permissions)){
        notice('Role permissions could not be verified. Edit was not opened.',true);return;
      }
      var updated={...r,...fresh};
      var position=rows.findIndex(function(item){return item.id===id;});
      if(position>=0)rows[position]=updated;
      openEditor(updated);
    }).fail(function(xhr){
      $.blueUiFeedback.failure($(),xhr,'Could not load fresh role permissions.');
    }).always(function(){loadingRoleId=null;$button.prop('disabled',false);});
  });
  $('#roleRows').on('click','.btn-delete',function(){
    var id=Number($(this).data('id')),r=rows.find(function(x){return x.id===id;}),$button=$(this);
    if(!r||r.locked||!allowDelete||writing||refreshing)return;
    writing=true;$button.prop('disabled',true);
    $.blueUiFeedback.confirm({title:'Archive Role?',text:'Archive '+r.name+'? The role will not be hard-deleted. Roles assigned to users cannot be archived until reassigned.',confirmText:'Yes, Archive'}).then(function(confirmed){
      if(!confirmed){writing=false;$button.prop('disabled',false);return;}
      $.ajax({url:@json(route('role.destroy')),type:'POST',data:{_token:@json(csrf_token()),_method:'DELETE',id:id},headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'},dataType:'json'})
        .done(function(res){notice(res.message||'Role archived.');refreshRows();})
        .fail(function(xhr){$.blueUiFeedback.failure($(),xhr,'Role could not be archived.');})
        .always(function(){writing=false;$button.prop('disabled',false);});
    }).catch(function(){writing=false;$button.prop('disabled',false);});
  });
  function messageFrom(xhr){
    var body=xhr.responseJSON||{},errors=body.errors||{};
    var first=Object.keys(errors)[0];return first?(errors[first][0]||body.message):body.message||'Unable to save. Check your permissions and try again.';
  }
  function refreshRows(){
    if(refreshing)return;refreshing=true;
    var finish=$.blueTableSkeleton.begin($('#roleRows'),{rows:10,columns:6,widths:[45,85,55,75,75,45],directory:true});
    $.ajax({url:@json(route('role.index')),headers:{Accept:'application/json'},dataType:'json'})
      .done(function(data){rows=data.data||[];render();})
      .fail(function(){notice('Saved, but the list could not be refreshed. Use the browser refresh to retry.',true);})
      .always(function(){finish();refreshing=false;});
  }
  $('#roleForm').on('submit',function(e){
    e.preventDefault();if(writing||refreshing)return;
    var $form=$(this),$button=$('#roleSave'),guard=$('#roleGuard').val();
    $('#roleFormErrors').text('');
    if(!$.blueUiFeedback.validate($form))return;
    var payload={name:$.trim($('#roleName').val()),guard_name:guard,permissions:Array.from(selected).filter(function(n){return permissionMap[n+'|'+guard]&&permissionMap[n+'|'+guard].category!=='legacy';}),_token:@json(csrf_token())};
    var editing=editorMode==='edit';if(editing){payload.id=editId;payload._method='PUT';}
    writing=true;$button.prop('disabled',true);
    $.blueUiFeedback.confirm({title:editing?'Update role?':'Save role?',text:'Confirm the role and selected permissions.',confirmText:editing?'Yes, Update':'Yes, Save'}).then(function(confirmed){
      if(!confirmed){writing=false;$button.prop('disabled',false);return;}
      $.ajax({url:editing?@json(route('role.update')):@json(route('role.store')),type:'POST',data:payload,headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'},dataType:'json'})
        .done(function(res){$('#roleEditor').modal('hide');notice(res.message||'Role saved.');refreshRows();})
        .fail(function(xhr){if(xhr.status===422)$('#roleFormErrors').text(messageFrom(xhr));$.blueUiFeedback.failure($form,xhr,'Role could not be saved.');})
        .always(function(){writing=false;$button.prop('disabled',false);});
    }).catch(function(){writing=false;$button.prop('disabled',false);});
  });
  render();
});
</script>
@endsection
