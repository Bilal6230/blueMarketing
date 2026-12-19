@php
$cfFields=\App\Services\Booking\CustomFields::fields((int)getSelectedTown());
$cfBooking=$booking??null;
$cfValues=$cfBooking?\App\Services\Booking\CustomFields::values([$cfBooking->id])->get($cfBooking->id,collect()):collect();
@endphp
@if($cfFields->isNotEmpty())
<div class="card mt-3"><div class="card-header">Custom Fields</div><div class="card-body row">
@foreach($cfFields as $cf)
@if(!empty($cf->settings[$cfBooking?'edit':'create']))
<div class="col-md-6 form-group"><label>{{ $cf->name }} @if(!empty($cf->settings['required'])) * @endif</label>
@php $cfValue=$cf->type==='password'?'':old('custom_fields.'.$cf->id,$cfValues->get($cf->id)->value??$cf->settings['default']??''); @endphp
@include('admin.booking.partials.custom-field-input',['cfName'=>'custom_fields['.$cf->id.']'])
</div>
@endif
@endforeach
</div></div>
@endif
