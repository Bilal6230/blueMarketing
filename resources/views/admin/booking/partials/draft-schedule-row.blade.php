<div class="draft-editor-row draft-fields-grid border p-2 mb-2">
@if($group==='additional')
<div class="form-group"><label>Name</label><input name="payment_schedule[{{ $group }}][{{ $i }}][name]" required value="{{ $payment['name']??'' }}" class="form-control form-control-sm"></div>
<div class="form-group"><label>Details</label><input name="payment_schedule[{{ $group }}][{{ $i }}][details]" value="{{ $payment['details']??'' }}" class="form-control form-control-sm"></div>
@endif
<div class="form-group"><label>Due date</label><input name="payment_schedule[{{ $group }}][{{ $i }}][date]" type="date" required value="{{ $payment['date']??'' }}" class="form-control form-control-sm"></div>
<div class="form-group"><label>Amount</label><input name="payment_schedule[{{ $group }}][{{ $i }}][amount]" type="number" min="0.01" step="0.01" required value="{{ $payment['amount']??'' }}" class="form-control form-control-sm"></div>
<div class="d-flex align-items-end"><button type="button" class="btn btn-sm btn-outline-danger draft-remove-row">Remove</button></div>
</div>
