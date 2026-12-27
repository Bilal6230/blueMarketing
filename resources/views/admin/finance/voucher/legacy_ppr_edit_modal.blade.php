@can('finance ppr edit')
<div class="modal fade" id="prLegacyEditModal" tabindex="-1" role="dialog" aria-labelledby="prLegacyEditTitle" data-backdrop="static">
 <div class="modal-dialog modal-lg modal-dialog-centered"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="prLegacyEditTitle">Edit Plot Receipt</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
  <form id="prLegacyEditForm" novalidate>@csrf
   <div class="modal-body">
    <p class="text-muted small mb-2">Correct the original plot receipt using the existing financial approval and posting rules.</p>
    <div class="row">
      <div class="col-md-4 form-group"><label for="prLegacyNumber">Voucher</label><input class="form-control" id="prLegacyNumber" readonly></div>
      <div class="col-md-4 form-group"><label for="prLegacyCustomer">Customer</label><input class="form-control" id="prLegacyCustomer" readonly></div>
      <div class="col-md-4 form-group"><label for="prLegacyPlot">Plot</label><input class="form-control" id="prLegacyPlot" readonly></div>
      <div class="col-md-4 form-group"><label>Reference</label><input class="form-control" name="reference" maxlength="200" required></div>
      <div class="col-md-4 form-group"><label>Date</label><input class="form-control" name="date" type="date" required></div>
      <div class="col-md-4 form-group"><label>Amount</label><input class="form-control" name="amount" type="number" min="0.01" step="0.01" required></div>
      <div class="col-md-4 form-group"><label>Payment method</label><select class="form-control" name="payment_type" required><option value="1">Cash</option><option value="2">Online</option><option value="3">Cheque</option></select></div>
      <div class="col-md-4 form-group" data-bank-field><label>Transaction/Cheque number</label><input class="form-control" name="t_number" maxlength="255"></div>
      <div class="col-md-4 form-group" data-bank-field><label>Bank</label><select class="form-control" name="bank_id"><option value="">Select bank</option>@foreach(getPakistanBanks() as $bank)<option value="{{ $bank['id'] }}">{{ $bank['name'] }}</option>@endforeach</select></div>
      <div class="col-md-4 form-group" data-bank-field><label>Passing date</label><input class="form-control" name="passing_date" type="date"></div>
      <div class="col-md-8 form-group" data-cheque-field><label>Cheque purpose</label><input class="form-control" name="cheque_purpose" maxlength="500"></div>
      <div class="col-12 form-group"><label>Details</label><textarea class="form-control" name="description" maxlength="255" rows="3"></textarea></div>
    </div>
   </div>
   <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary" disabled>Update</button></div>
  </form>
 </div></div>
</div>
@endcan
