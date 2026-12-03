<div class="tab-pane fade" id="bm-booking-schedule" role="tabpanel" aria-labelledby="bm-tab-schedule">
<div class="card"><div class="card-header">Existing Payment Schedule</div><div class="card-body">
<div class="row mb-2"><div class="col-md-4">Sale Value: <strong>{{ number_format((float)$booking->total_price,2) }}</strong></div>
<div class="col-md-4">Received: <strong>{{ $paymentSummary ? number_format((float)$paymentSummary['paid_to_date'],2) : 'Attribution required' }}</strong></div>
<div class="col-md-4">Outstanding: <strong>{{ $paymentSummary ? number_format(max(0,(float)$booking->total_price-(float)$paymentSummary['paid_to_date']),2) : 'Unavailable' }}</strong></div></div>
<div class="table-responsive" style="max-height:240px;overflow:auto"><table class="table table-bordered table-striped"><thead><tr><th>Payment</th><th>Due Date</th><th>Amount</th></tr></thead><tbody>
@forelse($scheduleRows as $row)<tr><td>{{ $row->installment_details }}</td><td>{{ $row->due_date }}</td><td>{{ number_format((float)$row->amount,2) }}</td></tr>@empty<tr><td colspan="3">No schedule recorded.</td></tr>@endforelse
</tbody></table></div>
@if($canUpdateBroker && $booking->status==='active' && !$paymentAttributionRequired && !($pricingLifecycle['has_payment_activity']??true))
<label><input type="checkbox" id="bm-replace-schedule" name="replace_payment_schedule" value="1"> Amend Payment Schedule</label>
<input type="hidden" name="expected_schedule_version" value="{{ $scheduleVersion }}">
<div id="bm-schedule-amendment" hidden data-plan="{{ json_encode(\App\Services\Booking\IntegratedPaymentSchedule::editorPlan($booking,$scheduleRows),JSON_THROW_ON_ERROR) }}">
<small class="text-muted d-block mb-2">Existing integrated plans are prefilled. Legacy rows are retained as named additional payments rather than guessing their original classification.</small>
<label>Amendment Reason</label><input class="form-control mb-2" name="schedule_reason" maxlength="500" disabled required>
@include('admin.booking.payment-plan',['embeddedPlan'=>true])
</div>
@else
<div class="alert alert-info mb-0">Schedule is read-only when payment activity or unresolved attribution exists, or amendment permission is unavailable. Existing payment records are not modified.</div>
@endif
</div></div></div>
