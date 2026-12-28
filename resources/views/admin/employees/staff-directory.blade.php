@extends('admin.layouts.master')

@section('content')
<style>
.staff-directory-card{border:1.5px solid #b8c9da;border-radius:10px;background:#fff;overflow:hidden}
.staff-directory-toolbar{display:flex;gap:10px;align-items:center;justify-content:space-between;padding:15px;border-bottom:1.5px solid #b8c9da;background:#f5f9fd}
.staff-directory-table{max-height:calc(100vh - 325px);min-height:320px;overflow:auto}
.staff-directory-table table{font-size:14px;margin:0}
.staff-directory-table thead th{position:sticky;top:0;background:#e9f2fb;border-bottom:2px solid #286de3;z-index:1}
.staff-directory-table td,.staff-directory-table th{padding:10px;vertical-align:middle;border-color:#bfccda}
.staff-directory-table tbody tr:nth-child(even){background:#f5f9fc}
#staffFormModal .modal-content{border-radius:11px;overflow:hidden}
#staffFormModal .modal-body{max-height:68vh;overflow-y:auto}
#staffFormModal .form-control{font-size:14px;min-height:37px;border:1px solid #b9c8d8}
#staffFormModal label{font-weight:650;font-size:13px;margin-bottom:4px}
.staff-directory-card{display:flex;flex-direction:column;height:calc(100dvh - 195px);min-height:280px}
.staff-directory-table{flex:1;min-height:0;max-height:none}
.staff-directory-card .bm-account-footer,.staff-directory-card .bm-account-footer-left,.staff-directory-card .bm-account-pages{display:flex;align-items:center;gap:6px;flex-wrap:wrap}
.staff-directory-card .bm-account-footer{justify-content:space-between;padding:8px;border-top:1px solid #b8c9da}
.staff-directory-card .bm-account-col{float:right;border:0;background:transparent;color:#405a78}
.staff-directory-card .dv-page-btn{border:1px solid #c1d3ea;background:white;color:#2563eb;border-radius:4px;padding:4px 8px}
.staff-directory-card .dv-page-btn.active{background:#2563eb;color:white}
#staffFormModal .form-control.is-invalid{border-color:#dc3545!important}
body:has(.bm-staff-content){overflow:hidden!important}
body:has(.bm-staff-content) .main-content.page-content,body .bm-staff-content{min-height:0!important;height:auto!important;overflow:hidden!important}
.bm-staff-content .staff-directory-card{height:var(--staff-card-height,calc(100dvh - 240px));min-height:0}
.bm-staff-content .staff-directory-toolbar,.bm-staff-content .bm-account-footer{flex-shrink:0}
.bm-staff-content .staff-directory-table{flex:1 1 0;min-height:0;overflow:auto}
</style>
<div class="content-wrapper bm-staff-content">
 <section class="content-header"><div class="container-fluid d-flex flex-wrap justify-content-between align-items-center">
  <div><h1>Staff &amp; Employees</h1><div class="text-muted">Single employee master · personal information, salary, duty schedule and attendance mapping · Login required for new manual employees</div></div>
  <div><a class="btn btn-outline-primary btn-sm" href="{{ route('employee-definitions.index') }}">Departments &amp; Roles</a>
   <a class="btn btn-outline-secondary btn-sm" href="{{ route('setting.index', ['tab'=>'attendance-machine']) }}">Attendance Machine</a></div>
 </div></section>
 <section class="content"><div class="container-fluid"><div class="staff-directory-card">
  <div class="staff-directory-toolbar">
    <strong>Employee directory</strong>
    @can('create employee')<button type="button" class="btn btn-primary btn-sm" id="staff-add"><i class="fas fa-plus mr-1"></i>Add Employee</button>@endcan
  </div>
  <div class="staff-directory-table bm-account-table-wrap"><table class="table table-bordered mb-0">
   <thead><tr><th>Code</th><th data-filter="choices">Employee Name</th><th>Phone</th><th data-filter="choices">Department</th><th data-filter="choices">Designation</th><th>Status</th><th data-filter="choices">ERP Login</th><th>Actions</th></tr></thead>
   <tbody id="staff-rows"></tbody>
  </table></div>
 </div></div></section>
</div>
<div class="modal fade" id="staffFormModal" tabindex="-1" role="dialog" aria-labelledby="staffModalTitle" aria-hidden="true">
 <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
 <div class="modal-content">
  <div class="modal-header" style="background:#f3f8fd"><h5 class="modal-title font-weight-bold" id="staffModalTitle">Add Employee</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
  <form id="staff-form" novalidate action="{{ route('staff.save') }}" method="POST" data-ajax="off">@csrf
   <div class="modal-body">
    <div class="alert alert-info">Select an existing login user for a new employee. Existing imported staff may be linked without changing attendance or payroll history.</div>
    <input type="hidden" name="employee_id">
    <h6 class="font-weight-bold border-bottom pb-2">Personal information</h6>
    <div class="form-row">
     <div class="form-group col-md-3"><label>Employee Code</label><input class="form-control" id="staff-code" readonly value="Generated on Save" aria-label="Generated employee code"><small class="text-muted">Assigned automatically. Cannot be changed.</small></div>
     <div class="form-group col-md-5"><label for="staff-login-user">Login User</label><select id="staff-login-user" class="form-control" name="user_id"><option value="">Select login user</option></select><small class="text-muted"><span id="staff-login-hint">Create an active login for this project in User Management first.</span></small></div>
     <div class="form-group col-md-5"><label>Full Name *</label><input class="form-control" name="name" required maxlength="160"></div>
     <div class="form-group col-md-4"><label>Phone</label><input class="form-control" name="phone" maxlength="40"></div>
     <div class="form-group col-md-4"><label>Email</label><input class="form-control" type="email" name="email" maxlength="190"></div>
     <div class="form-group col-md-4"><label>CNIC</label><input class="form-control" name="cnic" pattern="[0-9]{5}-?[0-9]{7}-?[0-9]" maxlength="20" placeholder="12345-1234567-1"></div>
     <div class="form-group col-md-4"><label>Emergency Phone</label><input class="form-control" name="emergency_contact" maxlength="40"></div>
     <div class="form-group col-12"><label>Home Address</label><textarea class="form-control" name="address" rows="2" maxlength="1500"></textarea></div>
    </div>
    <h6 class="font-weight-bold border-bottom pb-2">Employment</h6>
    <div class="form-row">
     <div class="form-group col-md-3"><label>Joining Date</label><input class="form-control" type="date" name="joining_date"></div>
     <div class="form-group col-md-3"><label>Department</label><select class="form-control" name="department_definition_id"><option value="">Select department</option>@foreach($definitions->get('department',collect()) as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></div>
     <div class="form-group col-md-3"><label>Designation</label><select class="form-control" name="designation_definition_id"><option value="">Select designation</option>@foreach($definitions->get('designation',collect()) as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></div>
     <div class="form-group col-md-3"><label>Category</label><select class="form-control" name="employee_category_definition_id"><option value="">Select category</option>@foreach($definitions->get('category',collect()) as $item)<option value="{{ $item->id }}">{{ $item->name }}</option>@endforeach</select></div>
     <div class="form-group col-md-3"><label>Status</label><select class="form-control" name="is_active"><option value="1">Active</option><option value="0">Inactive</option></select></div>
     <div class="form-group col-md-9"><label>Reason for update</label><input class="form-control" name="reason" maxlength="500" placeholder="Optional — e.g. changed duty timing"></div>
    </div>
    <h6 class="font-weight-bold border-bottom pb-2">Salary &amp; attendance policy</h6>
    <div class="form-group"><label><input type="checkbox" id="staff-terms-toggle" name="save_employment_terms" value="1" checked> Save effective-dated employment terms</label>
      <small class="d-block text-muted">Creates a new salary/duty revision; previous payroll and attendance records are never recalculated. Advanced fine/overtime policies can be configured separately.</small></div>
    <div id="staff-terms-fields" class="form-row">
      <div class="form-group col-md-3"><label>Effective From *</label><input name="effective_from" class="form-control" type="date" required value="{{ now()->toDateString() }}"></div>
      <div class="form-group col-md-3"><label>Basic Monthly Salary</label><input name="basic_salary" class="form-control" type="number" max="9999999999.99" min="0" step="0.01" value="0"></div>
      <div class="form-group col-md-3"><label>Payment Method</label><select name="payment_method" class="form-control"><option value="cash">Cash</option><option value="bank">Bank</option><option value="other">Other</option></select></div>
      <div class="form-group col-md-3"><label>Salary Status</label><select name="salary_status" class="form-control"><option value="active">Active</option><option value="hold">Hold</option></select></div>
      <div class="form-group col-md-3"><label>Duty Start</label><input name="duty_start" class="form-control" type="time"></div>
      <div class="form-group col-md-3"><label>Duty End</label><input name="duty_end" class="form-control" type="time"></div>
      <div class="form-group col-md-2"><label>Break Minutes</label><input name="break_minutes" class="form-control" type="number" min="0" max="1440" value="0"></div>
      <div class="form-group col-md-2"><label>Daily Hours</label><input name="daily_hours" class="form-control" type="number" min="0.01" max="24" step="0.01"></div>
      <div class="form-group col-md-2"><label>Days / Week</label><input name="working_days_per_week" class="form-control" type="number" min="1" max="7"></div>
      <div class="form-group col-12"><label>Weekly Days Off</label>
        <div>@foreach(['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $day=>$label)<label class="mr-3 font-weight-normal"><input type="checkbox" name="weekly_off_days[]" value="{{ $day }}"> {{ $label }}</label>@endforeach</div>
      </div>
    </div>
    <details class="mb-3 border rounded p-3" id="staff-advanced-policy">
     <summary style="font-weight:700;cursor:pointer">Advanced Payroll &amp; Attendance Rules <small class="text-muted">(optional)</small></summary>
     <p class="text-muted small mt-2">Configure deductions or overtime only when policies are confirmed. Previous payroll periods are unchanged.</p>
     <div class="form-row mt-2">
      <div class="form-group col-md-4"><label>Salary Proration</label><select name="salary_proration_method" class="form-control"><option value="manual_review">Manual Review</option><option value="calendar_days">Calendar Days</option><option value="scheduled_days">Scheduled Workdays</option></select></div>
      <div class="form-group col-md-4"><label>Grace Minutes</label><input name="grace_minutes" class="form-control" type="number" min="0" max="1440" value="0"></div>
      <div class="form-group col-md-4"><label>Absent Day Deduction</label><input name="absence_deduction" class="form-control" type="number" min="0" step="0.01" value="0"></div>
      <div class="form-group col-md-3"><label>Leave Deduction</label><input name="leave_deduction" class="form-control" type="number" min="0" step="0.01" value="0"></div>
      <div class="form-group col-md-3"><label>Half Day After (min)</label><input name="half_day_after_minutes" class="form-control" type="number" min="0" max="1440"></div>
      <div class="form-group col-md-3"><label>Half Day Deduction</label><input name="half_day_deduction" class="form-control" type="number" min="0" step="0.01" value="0"></div>
      <div class="form-group col-md-3"><label>Short Leave (min)</label><input name="short_leave_minutes" class="form-control" type="number" min="0" max="1440"></div>
      <div class="form-group col-md-3"><label>Short Leave Rule</label><select name="short_leave_method" class="form-control"><option value="">Manual Review</option><option value="none">No Deduction</option><option value="fixed">Fixed</option></select></div>
      <div class="form-group col-md-3"><label>Short Leave Deduction</label><input name="short_leave_deduction" class="form-control" type="number" min="0" step="0.01" value="0"></div>
      <div class="form-group col-md-3"><label>Late Fine Rule</label><select name="late_fine_mode" class="form-control"><option value="keep">Keep existing rule</option><option value="inherit">Use project default</option><option value="none">No fine</option><option value="fixed">Fixed per day</option><option value="per_minute">Per minute</option></select><small id="staff-late-rule" class="text-muted"></small></div>
      <div class="form-group col-md-3"><label>Late Fine Amount</label><input name="late_fine_amount" class="form-control" type="number" min="0" max="99999999.99" step=".01" value="0"></div>
      <div class="form-group col-md-3"><label>Early Departure Rule</label><select name="early_departure_method" class="form-control"><option value="">Use project default</option><option value="none">No deduction</option><option value="fixed">Fixed</option><option value="per_minute">Per Minute</option></select></div>
      <div class="form-group col-md-3"><label>Early Departure Deduction</label><input name="early_departure_deduction" class="form-control" type="number" min="0" step="0.01" value="0"></div>
      <div class="form-group col-md-3"><label>Overtime Rule</label><select name="overtime_method" class="form-control"><option value="">Manual Review</option><option value="fixed">Fixed</option><option value="hourly">Hourly</option><option value="multiplier">Multiplier</option></select></div>
      <div class="form-group col-md-3"><label>Overtime Rate / Amount</label><input name="overtime_rate" class="form-control" type="number" min="0" step="0.01" value="0"></div>
     </div>
    </details>
    <div id="staff-save-errors" class="alert alert-danger d-none" role="alert"></div>
   </div>
   <div class="modal-footer"><button class="btn btn-outline-secondary" data-dismiss="modal" type="button">Cancel</button><button class="btn btn-primary" id="staff-submit" type="submit">Save Employee</button></div>
  </form>
 </div></div>
</div>
@endsection

@push('script')
<script src="{{ asset('js/blue-multi-directory.js') }}?v=5"></script>
<script>
$(function(){
 'use strict';
 var staff=@json($rows),availableUsers=@json($availableUsers),staffProjectId=@json($projectId),page=0,pageSize=25,
  $modal=$('#staffFormModal').appendTo('body'),$form=$('#staff-form'),
  canUpdate=@json(auth()->user()->can('update employee'));
 var directory;
 function render(){
   var $body=$('<tbody>');
   $.each(staff,function(_,item){
      var $row=$('<tr>');
      [item.employee_code,item.name,item.phone||'—',item.department||'—',item.designation||'—',item.is_active?'Active':'Inactive',item.is_erp_user?'Linked':'No login'].forEach(v=>$row.append($('<td>').text(v)));
      var $action=$('<td>');
      if(canUpdate)$action.append($('<button>',{'type':'button','class':'btn btn-outline-primary btn-sm staff-edit'}).text('Edit').attr('data-id',item.id));
      else $action.text('—');
      $body.append($row.append($action));
   });

   var $fresh=$('<table>').append($body);
   if(directory)directory.replace($fresh);
   else {$('#staff-rows').append($body.children());directory=$.blueMultiDirectory.mount($('.staff-directory-card'),'Staff & Employees');}
 }
 $(document).on('erp:directory-native-query',function(event,key,fields,result){
    if(key!=='query-staff')return;
    var columns={employee:1,department:3,designation:4,status:5},requested={};
    if(!directory||Object.keys(fields).some(k=>!Object.prototype.hasOwnProperty.call(columns,k))){
        result.promise=Promise.resolve({ok:false,message:'Staff directory is not ready.'});return;
    }
    Object.keys(fields).forEach(k=>requested[columns[k]]=fields[k]);
    // This is a list filter, not a mutation of an employee record. Exact
    // matching employee names can produce multiple rows for human review.
    result.promise=Promise.resolve(directory.applyExactChoices(requested)?
        {ok:true,message:'Staff directory filters are applied.'}:
        {ok:false,message:'One or more staff filters did not match an exact directory value. Please clarify.'});
 });
 function openForm(item){
    $.blueValidationFeedback.clear($form);$form[0].reset();$form.find('[name=name]').prop('readonly',!item||!!item.is_erp_user);$('#staff-save-errors').addClass('d-none').empty();
    $form.find('[name=employee_id]').val(item?item.id:'');
    if(item)$.each(['name','phone','email','cnic','address','emergency_contact','joining_date','department_definition_id','designation_definition_id','employee_category_definition_id'],function(_,k){$form.find('[name='+k+']').val(item[k]||'');});
    var $login=$('#staff-login-user').empty().append($('<option>',{value:'',text:'Select login user'}));
    availableUsers.forEach(function(user){$login.append($('<option>',{value:user.id,text:user.name}));});
    $('#staff-login-hint').text(availableUsers.length?'Select an active login user in this project.':'No active, unlinked login users in this project. Create or activate a login in User Management first.');
    if(item&&item.is_erp_user){
      $login.append($('<option>',{value:item.user_id,text:item.login_name||item.name})).val(String(item.user_id));
    }else $login.val('');
    $login.prop('disabled',!!(item&&item.is_erp_user)).prop('required',!item);
    $('#staff-code').val(item?item.employee_code:'Generated on Save');
    $form.find('[name=is_active]').val(!item||item.is_active?'1':'0');
    $('#staff-terms-toggle').prop('checked',!item);
    $form.find('[name=late_fine_mode]').val(item?'keep':'inherit');
    $('#staff-late-rule').text('');
    if(item && item.latest_revision){
        var rev=item.latest_revision;
        var late=rev.late_fine_policy||{};
        $('#staff-late-rule').text(late.method?'Current: '+late.method.replace(/_/g,' '):'Current: project default');
        ['basic_salary','payment_method','salary_status','salary_proration_method',
            'duty_start','duty_end','break_minutes','daily_hours','working_days_per_week',
            'grace_minutes','absence_deduction','leave_deduction','half_day_after_minutes',
            'half_day_deduction','short_leave_minutes','short_leave_method','short_leave_deduction',
            'early_departure_method','early_departure_deduction','overtime_method','overtime_rate']
            .forEach(k=>$form.find('[name='+k+']').val(rev[k]??''));
        // SQL TIME values often arrive as HH:mm:ss, while input[type=time]
        // expects HH:mm in the minute-step editor.
        ['duty_start','duty_end'].forEach(function(field){
            var raw=rev[field];
            if(typeof raw==='string'){
                var match=raw.match(/^([01][0-9]|2[0-3]):[0-5][0-9](?::[0-5][0-9])?$/);
                if(match)$form.find('[name='+field+']').val(raw.slice(0,5));
            }
        });
        $form.find('[name=effective_from]').val('');
        (rev.weekly_off_days||[]).forEach(day=>$form.find('[name="weekly_off_days[]"][value="'+day+'"]').prop('checked',true));
    }
    $('#staff-advanced-policy').prop('open',false);
    $('#staff-terms-toggle').trigger('change');
    $('#staffModalTitle').text(item?'Edit Employee':'Add Employee');
    $modal.modal('show');
 }
 $('#staff-login-user').on('change',function(){
   var selected=$(this).val(),user=availableUsers.find(u=>String(u.id)===selected);
   var existing=staff.find(x=>String(x.id)===$form.find('[name=employee_id]').val());
   $form.find('[name=name]').val(user?user.name:(existing?existing.name:'')).prop('readonly',!!user||!existing||!!existing.is_erp_user);
 });
 $('#staff-terms-toggle').on('change',function(){
   var active=this.checked;
   $('#staff-terms-fields').toggleClass('d-none',!active);
   $('#staff-terms-fields :input,#staff-advanced-policy :input').prop('disabled',!active);
   $('#staff-terms-fields [name=effective_from]').prop('required',active);
   $('#staff-advanced-policy').toggleClass('d-none',!active);
 });
 // The directory can remain open while a user is created on another page/tab.
 // Refresh on explicit editor opening, never on a periodic timer.
 var editorLoad=null;
 function openFreshForm(id,button){
    if(editorLoad)return;
    var $button=$(button).prop('disabled',true);
    editorLoad=$.ajax({url:"{{ route('staff.index') }}",data:{directory_rows:1},dataType:'json',cache:false,headers:{Accept:'application/json'}});
    editorLoad.done(function(data){
      if(Number(data.projectId)!==Number(staffProjectId)){$.blueUiFeedback.outcome('error','Selected project changed. Reload this page before editing employees.');return;}
      staff=data.rows||[];availableUsers=data.availableUsers||[];render();
      var item=id?staff.find(x=>String(x.id)===String(id)):null;
      if(id&&!item){$.blueUiFeedback.outcome('error','Employee no longer exists in the selected project.');return;}
      openForm(item);
    }).fail(function(){
      $.blueUiFeedback.outcome('error','Could not refresh eligible login users. Please try again.');
    }).always(function(){editorLoad=null;$button.prop('disabled',false);});
 }
 $('#staff-add').on('click',function(){openFreshForm(null,this);});
 $('#staff-rows').on('click','.staff-edit',function(){openFreshForm($(this).attr('data-id'),this);});
 $form.on('submit',function(e){
    e.preventDefault();e.stopImmediatePropagation();
    if($('#staff-submit').prop('disabled'))return;
    if(!$.blueUiFeedback.validate($form))return;
    var errors={},v=name=>$form.find('[name='+name+']').val();
    if($('#staff-terms-toggle').prop('checked')){
      if(v('joining_date')&&v('effective_from')&&v('effective_from')<v('joining_date'))errors.effective_from=['Employment terms cannot start before joining date.'];
      if(v('duty_start')&&v('duty_start')===v('duty_end'))errors.duty_end=['Duty end must differ from duty start.'];
    }
    if(Object.keys(errors).length){$.blueValidationFeedback.showErrors($form,errors);return;}
    $('#staff-submit').prop('disabled',true);
    $('#staff-save-errors').addClass('d-none').empty();
    // Never submit a generated/legacy code, including any stale hidden input.
    // Time fields are normalized to the browser's 24-hour HH:mm value.
    var payload=$form.serializeArray().filter(function(field){return field.name!=='employee_code';});
    ['duty_start','duty_end'].forEach(function(name){
        var item=payload.find(function(field){return field.name===name;});
        if(item&&/^[0-9]{2}:[0-9]{2}:[0-9]{2}$/.test(item.value))item.value=item.value.slice(0,5);
    });
    var creating=!$form.find('[name=employee_id]').val(),confirmation={title:'Save employee?',confirmText:'Save'};
    (creating?$.blueUiFeedback.confirmForm($form,confirmation,'create-employee'):$.blueUiFeedback.confirm(confirmation)).then(function(ok){
    if(!ok){$('#staff-submit').prop('disabled',false);return;}
    $.ajax({url:$form.attr('action'),method:'POST',data:$.param(payload),dataType:'json',headers:{Accept:'application/json'}})
    .done(function(result){
      if(creating)$.blueUiFeedback.reportForm($form,'create-employee',result.success===true?'success':'unknown',result.success===true?(result.message||'Employee saved.'):'Server did not confirm employee creation. Check the original page.');
      $modal.modal('hide');
      var stop=$.blueTableSkeleton.begin($('#staff-rows'),{directory:true});
      $.getJSON("{{ route('staff.index') }}",{directory_rows:1}).done(function(data){staff=data.rows;availableUsers=data.availableUsers||[];render();$.blueUiFeedback.notify('success',result.message||'Employee saved');})
       .fail(function(){$.blueUiFeedback.notify('warning','Employee saved. Refresh to see the updated directory.');})
       .always(function(){stop();$('#staff-submit').prop('disabled',false);});
    }).fail(function(xhr){
      if(creating)$.blueUiFeedback.reportFormFailure($form,'create-employee',xhr,'Unable to save employee. Check the validation or error message.');
      $('#staff-advanced-policy').prop('open',true);
      $.blueUiFeedback.failure($form,xhr,'Unable to save employee.');$('#staff-submit').prop('disabled',false);
    });
    },function(){$('#staff-submit').prop('disabled',false);});

 });
 render();
 function fitStaff(){var card=$(".staff-directory-card")[0],footer=$(".main-footer").outerHeight()||38;card.style.setProperty("--staff-card-height",Math.max(180,window.innerHeight-card.getBoundingClientRect().top-footer-12)+"px");}
 fitStaff();requestAnimationFrame(fitStaff);$(window).on("resize.staffDirectory",fitStaff);
});
</script>
@endpush
