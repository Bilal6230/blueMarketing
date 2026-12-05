<div class="draft-editor-row border p-2 mb-2">
<label>Dealer</label><select name="dealers[{{ $i }}][dealer_id]" required class="form-control form-control-sm"><option value="">Select</option>@foreach($dealerOptions as $option)<option value="{{ $option->id }}" @selected((int)($dealer->dealer_id??0)===$option->id)>{{ $option->name }}</option>@endforeach</select>
<label>Commission type</label><select name="dealers[{{ $i }}][commission_type]" class="form-control form-control-sm"><option value="fixed">Fixed</option><option value="percentage" @selected(($dealer->commission_type??'')==='percentage')>Percentage</option></select>
<label>Basis</label><select name="dealers[{{ $i }}][basis]" class="form-control form-control-sm">@foreach(['fixed','before_discount','after_discount'] as $basis)<option value="{{ $basis }}" @selected(($dealer->basis??'fixed')===$basis)>{{ $basis }}</option>@endforeach</select>
<label>Amount</label><input name="dealers[{{ $i }}][amount]" type="number" min="0" step="0.01" value="{{ $dealer->agreed_amount??'' }}" class="form-control form-control-sm">
<label>Percentage</label><input name="dealers[{{ $i }}][percentage]" type="number" min="0" max="100" step="0.0001" value="{{ $dealer->percentage??'' }}" class="form-control form-control-sm">
<label>Decided by</label><select name="dealers[{{ $i }}][decided_by]" required class="form-control form-control-sm"><option value="">Select</option>@foreach($employeeOptions as $employee)<option value="{{ $employee->id }}" @selected((int)($dealer->decided_by??0)===$employee->id)>{{ $employee->name }}</option>@endforeach</select>
<label>Remarks</label><input name="dealers[{{ $i }}][remarks]" value="{{ $dealer->remarks??'' }}" class="form-control form-control-sm">
<button type="button" class="btn btn-sm btn-outline-danger draft-remove-row">Remove</button>
</div>
