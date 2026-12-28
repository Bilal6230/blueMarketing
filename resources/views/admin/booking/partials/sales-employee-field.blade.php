@php
    $salesEmployeeId=$salesDetails['sales_employee']['user_id']??null;
    $salesOptions=\App\Services\Booking\SalesAttribution::options(auth()->user(),(int)getSelectedTown());
    $salesEditable=$salesAllowed && (!$salesEmployeeId || $salesOptions->contains('id',$salesEmployeeId) || auth()->user()->hasRole('superadmin') || auth()->user()->can('assign lead'));
@endphp
<div class="form-group"><label>Sales Employee</label>
<select class="form-control" name="agreement[sales_employee_id]" @disabled(!$salesEditable)>
<option value="">Not attributed</option>
@if($salesEmployeeId && !$salesOptions->contains('id',$salesEmployeeId))<option selected value="{{ $salesEmployeeId }}">{{ $salesDetails['sales_employee']['name']??'Previously recorded employee' }} (recorded)</option>@endif
@foreach($salesOptions as $employee)<option value="{{ $employee->id }}" @selected($salesEmployeeId===$employee->id)>{{ $employee->name }}</option>@endforeach
</select></div>
