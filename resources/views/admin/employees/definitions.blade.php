@extends('admin.layouts.master')

@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
@endpush
@section('content')
<style>
.employee-settings-card{border:1.5px solid #bdccdc;border-radius:10px;background:#fff;overflow:hidden}
.employee-settings-head{padding:14px 16px;background:#f4f8fc;border-bottom:1.5px solid #bdccdc;display:flex;justify-content:space-between;align-items:center;gap:10px}
.employee-settings-card{display:flex;flex-direction:column;min-height:0}.employee-settings-table{flex:1 1 0;min-height:0;overflow:auto}.employee-settings-card .bm-account-footer{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:6px;padding:8px;border-top:1.5px solid #becfe0;flex-shrink:0}.employee-settings-card .bm-account-footer-left,.employee-settings-card .bm-account-pages{display:flex;align-items:center;gap:5px;flex-wrap:wrap}.employee-settings-card .bm-account-col{float:right;border:0;background:transparent;color:#4e6a8b}.employee-settings-card .bm-account-pages button{border:1px solid #b4cbe5;background:white;border-radius:5px;color:#2563eb}.employee-settings-card .bm-account-pages button.active{background:#2563eb;color:white}.employee-definition-page .content{overflow:auto;min-height:0}.employee-definition-page{display:flex;flex-direction:column;height:calc(100dvh - 110px);overflow:hidden}.employee-definition-page .employee-settings-card{height:410px!important}.employee-definition-page .employee-settings-table th{border:1.5px solid #b9c9da}.employee-definition-page .employee-settings-table td{border:1.5px solid #b9c9da}.employee-definition-page .employee-settings-table tbody tr:nth-child(even){background:#eaf0f6}
.employee-settings-table .table{font-size:14px;margin:0}
.employee-settings-table th{position:sticky;top:0;z-index:2;background:#e7f0fa;border-bottom:2px solid #3676df}
.employee-settings-table td,.employee-settings-table th{border-color:#c3d2e1;padding:10px}
.employee-settings-table tbody tr:nth-child(even){background:#f5f9fc}
.employee-settings-action{font-size:13px}
#definitionEditor .modal-content{border-radius:11px;overflow:hidden}
#definitionEditor .form-control{font-size:14px;border:1px solid #b4c9da;min-height:38px}
@media(max-width:900px){.employee-settings-head{flex-wrap:wrap}}
</style>
<div class="content-wrapper employee-definition-page">
 <section class="content-header"><div class="container-fluid d-flex justify-content-between align-items-center flex-wrap">
  <div><h1 class="m-0">Departments &amp; Roles</h1><div class="text-muted">Manage staff departments, designations and categories. Add or edit employees from Staff &amp; Employees.</div></div>
  <div class="d-flex flex-wrap" style="gap:7px">
   @can('read employee')<a href="{{ route('staff.index') }}" class="btn btn-primary btn-sm">Staff &amp; Employees</a>@endcan
   @can('read attendance')<a href="{{ route('employee-attendance.index') }}" class="btn btn-outline-primary btn-sm">Attendance Review</a>@endcan
  </div>
 </div></section>
 <section class="content"><div class="container-fluid">
  <div class="alert alert-info">Employee profiles, salary and duty timings are maintained in <strong>Staff &amp; Employees</strong>. Codes for new departments, designations and categories are generated automatically when saved.</div>
  @if(!empty($duplicateDefinitions))
   <div class="alert alert-warning">Existing duplicate names are flagged below with their matching codes. Review staff assignments before renaming or deactivating a duplicate. Historical employee and payroll references are preserved; no records have been merged or deleted.</div>
  @endif
  <div class="row">
   @foreach(['department'=>'Departments','designation'=>'Designations','category'=>'Categories'] as $kind=>$title)
    <div class="col-xl-4 mb-3">
     <div class="employee-settings-card h-100">
      <div class="employee-settings-head"><strong>{{ $title }}</strong>
       @canany(['create user','create employee'])<button class="btn btn-primary btn-sm definition-add" type="button" data-kind="{{ $kind }}" data-title="{{ $title }}">+ Add</button>@endcanany
      </div>
      <div class="employee-settings-table bm-account-table-wrap"><table class="table table-bordered table-sm">
       <thead><tr><th>Code</th><th>Name</th><th>Status</th><th>Action</th></tr></thead>
       <tbody>
       @forelse($definitions->get($kind,collect()) as $item)
        <tr><td><strong>{{ $item->code }}</strong></td><td>{{ $item->name }}
         @if(isset($duplicateDefinitions[$item->id]))<div class="small text-dark"><span class="badge badge-warning">Duplicate name</span> Matches {{ implode(', ', $duplicateDefinitions[$item->id]) }}</div>@endif
         </td>
         <td><span class="badge badge-{{ $item->is_active?'success':'secondary' }}">{{ $item->is_active?'Active':'Inactive' }}</span></td>
         <td>@canany(['update user','update employee'])<button type="button" class="btn btn-outline-primary btn-sm definition-edit"
           data-id="{{ $item->id }}" data-kind="{{ $kind }}" data-name="{{ $item->name }}" data-active="{{ $item->is_active?'1':'0' }}" data-code="{{ $item->code }}">Edit</button>@else — @endcanany</td>
        </tr>
       @empty <tr><td colspan="4" class="text-muted text-center p-3">No {{ strtolower($title) }} configured.</td></tr> @endforelse
       </tbody>
      </table></div>
     </div>
    </div>
   @endforeach
  </div>
  <div class="employee-settings-card mb-3">
   <div class="employee-settings-head"><strong>Definition Change History</strong><span class="text-muted small">Last {{ $definitionAudits->count() }} changes</span></div>
   <div class="employee-settings-table bm-account-table-wrap"><table class="table table-striped table-bordered mb-0">
    <thead><tr><th data-filter="date">Date / Updated By</th><th data-filter="choices">Type / Code</th><th>Change / Reason</th></tr></thead>
    <tbody>@forelse($definitionAudits as $audit)
     <tr><td>{{ $audit->created_at }}<div class="text-muted">{{ $audit->actor_name??'Former user' }}</div></td>
      <td>{{ ucfirst($audit->kind) }} · {{ $audit->code }}<div>{{ $audit->definition_name }}</div></td>
      <td>{{ ucfirst($audit->action) }} · {{ $audit->reason?:'—' }}
       <details><summary>Audit values</summary><pre class="small mb-0">{{ $audit->new_values }}</pre></details></td>
     </tr>
    @empty <tr><td colspan="3" class="text-muted text-center p-3">No changes recorded.</td></tr>@endforelse</tbody>
   </table></div>
  </div>
 </div></section>
</div>
<div class="modal fade" id="definitionEditor" tabindex="-1" role="dialog" aria-labelledby="definitionEditorTitle" aria-hidden="true">
 <div class="modal-dialog modal-md modal-dialog-centered" role="document"><div class="modal-content">
  <div class="modal-header" style="background:#f1f7fd"><h5 id="definitionEditorTitle" class="modal-title font-weight-bold">Add Definition</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
  <form id="definitionEditorForm" method="POST" data-ajax="off" novalidate>@csrf
   <input type="hidden" name="kind" id="definition-kind">
   <div class="modal-body">
    <div class="alert alert-danger d-none" id="definition-errors" role="alert"></div>
    <div class="form-group"><label>Code</label><input class="form-control" type="text" value="Generated automatically on Save" readonly disabled></div>
    <div class="form-group"><label for="definition-name">Name *</label><input id="definition-name" class="form-control" name="name" required maxlength="120"></div>
    <div id="definition-edit-fields" class="d-none">
     <div class="form-group"><label>Status</label><select class="form-control" name="is_active" id="definition-status"><option value="1">Active</option><option value="0">Inactive</option></select></div>
     <div class="form-group"><label for="definition-reason">Reason for change *</label><input id="definition-reason" class="form-control" name="reason" maxlength="500"></div>
    </div>
   </div>
   <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary" id="definition-submit">Save</button></div>
  </form>
 </div></div>
</div>
@endsection

@push('script')
<script src="{{ asset('js/blue-multi-directory.js') }}?v=1"></script>
<script>
$(function(){
 'use strict';
 var $modal=$('#definitionEditor').appendTo('body'),$form=$('#definitionEditorForm'),
  createUrl=@json(route('employee-definitions.store')),
  updateUrl=@json(route('employee-definitions.update',['definitionId'=>987654321]));
 var directories=$('.employee-settings-card').map(function(){return $.blueMultiDirectory.mount(this,$(this).find('.employee-settings-head strong').text());}).get();
 function openDefinition(item){
   var edit=!!(item&&item.id);
   $.blueValidationFeedback.clear($form);
   $form[0].reset();
   $('#definition-errors').addClass('d-none').text('');
   $form.attr('action',edit?updateUrl.replace('987654321',item.id):createUrl);
   $form.find('input[name="_method"]').remove();
   if(edit)$form.append($('<input>',{type:'hidden',name:'_method',value:'PUT'}));
   $('#definition-kind').val(item?.kind||'');
   $('#definition-name').val(edit?item.name:'');
   $('#definition-edit-fields').toggleClass('d-none',!edit);
   $('#definition-status,#definition-reason').prop('disabled',!edit);
   $('#definition-reason').prop('required',edit);
   $form.find('input[readonly][disabled]').val(edit?item.code:'Generated automatically on Save');
   $('#definitionEditorTitle').text(edit?'Edit '+item.code:'Add '+(item?.title||'Definition'));
   $modal.modal('show');
 }
 $(document).on('click','.definition-add',function(){openDefinition({kind:$(this).data('kind'),title:$(this).data('title')});});
 $(document).on('click','.definition-edit',function(){openDefinition({
    id:$(this).data('id'),kind:$(this).data('kind'),name:$(this).data('name'),
    active:$(this).data('active'),code:$(this).data('code')
 });$('#definition-status').val(String($(this).data('active')));});
 // AJAX save and refresh only the three definition tables and their history.
 $form.on('submit',function(event){
    event.preventDefault();
    var $save=$('#definition-submit');
    if($form.data('definitionBusy')||!$.blueUiFeedback.validate($form))return;
    $form.data('definitionBusy',true);$save.prop('disabled',true);
    $('#definition-errors').addClass('d-none').text('');
    function finish(){$form.removeData('definitionBusy');$save.prop('disabled',false);}
    var creating=$form.attr('action')===createUrl&&!$form.find('[name=_method]').length;
    var actionKey='create-'+$('#definition-kind').val();
    var confirmation={title:'Confirm save',text:'Save this definition?',confirmText:'Save'};
    (creating?$.blueUiFeedback.confirmForm($form,confirmation,actionKey):$.blueUiFeedback.confirm(confirmation)).then(function(confirmed){
      if(!confirmed){finish();return;}
      $.ajax({
        url:$form.attr('action'),type:'POST',data:$form.serialize(),
        dataType:'json',headers:{Accept:'application/json'}
      }).done(function(result){
        if(creating)$.blueUiFeedback.reportForm($form,actionKey,result.success===true?'success':'unknown',result.success===true?(result.message||'Definition saved.'):'Server did not confirm the definition creation. Check the original page.');
        var $old=$('.content-wrapper .employee-settings-card');
        var stops=$old.find('tbody').map(function(){return $.blueTableSkeleton.begin($(this),{directory:true,rows:4});}).get();
        $modal.modal('hide');
        $.ajax({url:window.location.href,type:'GET',dataType:'html'})
          .done(function(html){
             var $page=$('<div>').append($.parseHTML(html));
             var $new=$page.find('.content-wrapper .employee-settings-card');
             if($old.length===$new.length&&$old.length>0){
                $old.each(function(index){directories[index].replace($new.eq(index));});
                $.blueUiFeedback.notify('success',result.message||'Saved successfully');
             }else $.blueUiFeedback.notify('warning','Saved, but page content could not refresh. Refresh the page to see the changes.');
          }).fail(function(){
             $.blueUiFeedback.notify('warning','Saved, but listing refresh failed. Reload the page to see the changes.');
          }).always(function(){stops.forEach(function(stop){stop();});finish();});
      }).fail(function(xhr){if(creating)$.blueUiFeedback.reportFormFailure($form,actionKey,xhr,'Unable to save definition. Check the validation or error message.');$.blueUiFeedback.failure($form,xhr,'Unable to save changes.');finish();});
    },finish);
 });

});
</script>
@endpush
