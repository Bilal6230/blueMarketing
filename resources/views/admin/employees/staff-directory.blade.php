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
</style>
<div class="content-wrapper">
 <section class="content-header"><div class="container-fluid d-flex flex-wrap justify-content-between align-items-center">
  <div><h1>Staff &amp; Employees</h1><div class="text-muted">Single employee master · personal information, salary, duty schedule and attendance mapping · ERP login optional</div></div>
  <div><a class="btn btn-outline-primary btn-sm" href="{{ route('employee-definitions.index') }}">Departments &amp; Roles</a>
   <a class="btn btn-outline-secondary btn-sm" href="{{ route('setting.index', ['tab'=>'attendance-machine']) }}">Attendance Machine</a></div>
 </div></section>
 <section class="content"><div class="container-fluid"><div class="staff-directory-card">
  <div class="staff-directory-toolbar">
    <div class="d-flex flex-wrap align-items-center" style="gap:10px">
     <input type="search" id="staff-search" class="form-control form-control-sm" placeholder="Search staff name, code, phone..." style="width:275px">
     <select id="staff-status" class="form-control form-control-sm" style="width:145px">
      <option value="all">All staff</option><option value="active">Active</option><option value="inactive">Inactive</option>
     </select><span class="text-muted" id="staff-count"></span>
    </div>
    @can('create employee')<button type="button" class="btn btn-primary btn-sm" id="staff-add"><i class="fas fa-plus mr-1"></i>Add Employee</button>@endcan
  </div>
  <div class="staff-directory-table"><table class="table table-bordered mb-0">
   <thead><tr><th>Code</th><th>Employee Name</th><th>Phone</th><th>Department</th><th>Designation</th><th>Status</th><th>ERP Login</th><th>Actions</th></tr></thead>
   <tbody id="staff-rows"></tbody>
  </table></div>
  <div class="d-flex justify-content-between align-items-center p-2 border-top">
   <span class="text-muted small" id="staff-page-label"></span>
   <div><button type="button" id="staff-prev" class="btn btn-outline-primary btn-sm">Previous</button> <button type="button" id="staff-next" class="btn btn-outline-primary btn-sm">Next</button></div>
  </div>
 </div></div></section>
</div>
<div class="modal fade" id="staffFormModal" tabindex="-1" role="dialog" aria-labelledby="staffModalTitle" aria-hidden="true">
 <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
 <div class="modal-content">
  <div class="modal-header" style="background:#f3f8fd"><h5 class="modal-title font-weight-bold" id="staffModalTitle">Add Employee</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
  <form id="staff-form" action="{{ route('staff.save') }}" method="POST" data-ajax="off">@csrf
   <div class="modal-body">
    <div class="alert alert-info">This creates a staff record for payroll and attendance. It does not create a software login or change any attendance punches.</div>
    <input type="hidden" name="employee_id">
    <h6 class="font-weight-bold border-bottom pb-2">Personal information</h6>
    <div class="form-row">
     <div class="form-group col-md-3"><label>Employee Code</label><input class="form-control" id="staff-code" readonly value="Generated on Save" aria-label="Generated employee code"><small class="text-muted">Assigned automatically. Cannot be changed.</small></div>
     <div class="form-group col-md-5"><label>Full Name *</label><input class="form-control" name="name" required maxlength="160"></div>
     <div class="form-group col-md-4"><label>Phone</label><input class="form-control" name="phone" maxlength="40"></div>
     <div class="form-group col-md-4"><label>Email</label><input class="form-control" type="email" name="email" maxlength="190"></div>
     <div class="form-group col-md-4"><label>CNIC</label><input class="form-control" name="cnic" maxlength="20" placeholder="12345-1234567-1"></div>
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
      <div class="form-group col-md-3"><label>Basic Monthly Salary</label><input name="basic_salary" class="form-control" type="number" min="0" step="0.01" value="0"></div>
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
      <div class="form-group col-md-3"><label>Early Departure Rule</label><select name="early_departure_method" class="form-control"><option value="">Manual Review</option><option value="fixed">Fixed</option><option value="per_minute">Per Minute</option></select></div>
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
<script>
$(function(){
 'use strict';
 var staff=@json($rows),page=0,pageSize=25,
  $modal=$('#staffFormModal').appendTo('body'),$form=$('#staff-form'),
  canUpdate=@json(auth()->user()->can('update employee'));
 function filtered(){
   var q=($('#staff-search').val()||'').trim().toLowerCase(),status=$('#staff-status').val();
   return staff.filter(function(x){
     if(status==='active'&&!x.is_active)return false;
     if(status==='inactive'&&x.is_active)return false;
     return !q||[x.name,x.employee_code,x.phone,x.department,x.designation].some(v=>String(v||'').toLowerCase().includes(q));
   });
 }
 function render(){
   var list=filtered(),pages=Math.max(1,Math.ceil(list.length/pageSize));
   page=Math.min(page,pages-1);
   var $body=$('#staff-rows').empty();
   $.each(list.slice(page*pageSize,(page+1)*pageSize),function(_,item){
      var $row=$('<tr>');
      [item.employee_code,item.name,item.phone||'—',item.department||'—',item.designation||'—',item.is_active?'Active':'Inactive',item.is_erp_user?'Linked':'No login'].forEach(v=>$row.append($('<td>').text(v)));
      var $action=$('<td>');
      if(canUpdate)$action.append($('<button>',{'type':'button','class':'btn btn-outline-primary btn-sm staff-edit'}).text('Edit').attr('data-id',item.id));
      else $action.text('—');
      $body.append($row.append($action));
   });
   if(!list.length)$body.append($('<tr>').append($('<td>',{'colspan':8,'class':'text-center py-4 text-muted'}).text('No staff records found.')));
   $('#staff-count').text(list.length+' staff');
   $('#staff-page-label').text('Page '+(page+1)+' of '+pages);
   $('#staff-prev').prop('disabled',page===0);$('#staff-next').prop('disabled',page>=pages-1);
 }
 $('#staff-search,#staff-status').on('input change',function(){page=0;render();});
 $('#staff-prev').on('click',function(){page=Math.max(0,page-1);render();});
 $('#staff-next').on('click',function(){page++;render();});
 function openForm(item){
    $form[0].reset();$('#staff-save-errors').addClass('d-none').empty();
    $form.find('[name=employee_id]').val(item?item.id:'');
    if(item)$.each(['name','phone','email','cnic','address','emergency_contact','joining_date','department_definition_id','designation_definition_id','employee_category_definition_id'],function(_,k){$form.find('[name='+k+']').val(item[k]||'');});
    $('#staff-code').val(item?item.employee_code:'Generated on Save');
    $form.find('[name=is_active]').val(!item||item.is_active?'1':'0');
    $('#staff-terms-toggle').prop('checked',!item);
    if(item && item.latest_revision){
        var rev=item.latest_revision;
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
 $('#staff-terms-toggle').on('change',function(){
   var active=this.checked;
   $('#staff-terms-fields').toggleClass('d-none',!active);
   $('#staff-terms-fields [name=effective_from]').prop('required',active);
 });
 $('#staff-add').on('click',function(){openForm(null);});
 $('#staff-rows').on('click','.staff-edit',function(){var item=staff.find(x=>String(x.id)===$(this).attr('data-id'));if(item)openForm(item);});
 $form.on('submit',function(e){
    e.preventDefault();e.stopImmediatePropagation();
    if(!this.checkValidity()){this.reportValidity();return;}
    $('#staff-submit').prop('disabled',true);
    $('#staff-save-errors').addClass('d-none').empty();
    // Never submit a generated/legacy code, including any stale hidden input.
    // Time fields are normalized to the browser's 24-hour HH:mm value.
    var payload=$form.serializeArray().filter(function(field){return field.name!=='employee_code';});
    ['duty_start','duty_end'].forEach(function(name){
        var item=payload.find(function(field){return field.name===name;});
        if(item&&/^[0-9]{2}:[0-9]{2}:[0-9]{2}$/.test(item.value))item.value=item.value.slice(0,5);
    });
    $.ajax({url:$form.attr('action'),method:'POST',data:$.param(payload),dataType:'json',headers:{Accept:'application/json'}})
    .done(function(result){if(window.toastr)toastr.success(result.message||'Employee saved');window.location.reload();})
    .fail(function(xhr){
      var j=xhr.responseJSON||{},errors=j.errors||{},text=j.message||'Could not save employee.';
      var messages=Object.keys(errors).flatMap(k=>errors[k]);
      $('#staff-save-errors').removeClass('d-none').text(messages.join(' ')||text);
    }).always(function(){$('#staff-submit').prop('disabled',false);});
 });
 render();
});
</script>
@endpush
