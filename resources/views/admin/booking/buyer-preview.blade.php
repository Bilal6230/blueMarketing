@php
    $snapshot=isset($booking)?$booking->buyer_snapshot:null;
    $values=$snapshot??\App\Services\Booking\BookingAgreementFields::snapshot($buyer);
    $editable=auth()->user()->can('update booking buyer') && (!isset($booking)||auth()->user()->can('update booking'));
@endphp
<div class="col-12 mb-2">
@if($editable)
<label><input type="checkbox" name="buyer_edit" value="1" class="bm-buyer-edit"> Edit Buyer Details</label>
@can('update booking crm') @can('update lead')<label class="ml-3"><input type="checkbox" name="crm_sync" value="1" class="bm-crm-sync" disabled> Synchronize with CRM</label>@endcan @endcan
@endif
<input type="hidden" name="buyer_version" id="booking-buyer-version" value="{{ $buyer ? \App\Services\Booking\BookingAgreementFields::version($buyer) : '' }}">
</div>
@foreach(['buyer_name'=>'Buyer Name','father_name'=>'Father / Husband Name','cnic'=>'CNIC','mobile'=>'Mobile','phone'=>'Alternate Phone','address'=>'Address','email'=>'Email','whatsapp'=>'WhatsApp'] as $key=>$label)
<div class="col-12 col-md-6 col-xl-4"><div class="form-group"><label for="booking-buyer-{{ $key }}">{{ $label }}</label><input id="booking-buyer-{{ $key }}" name="buyer[{{ $key }}]" class="form-control bm-buyer-field" value="{{ $values[$key]??'' }}" readonly></div></div>
@endforeach
<div class="col-12 mb-2"><small class="text-muted">{{ $snapshot?'Saved booking snapshot.': 'Current CRM details; legacy agreements without snapshots are not historical evidence.' }} CRM synchronization is optional.</small></div>
