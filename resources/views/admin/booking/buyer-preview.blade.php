@php
    $buyerFields=['buyer_name'=>['Buyer Name',trim(($buyer?->first_name ?? '').' '.($buyer?->last_name ?? ''))],'father_name'=>['Father / Husband Name',$buyer?->father_name],'cnic'=>['CNIC',$buyer?->nic_number],'mobile'=>['Mobile',$buyer?->mobile_number],'phone'=>['Alternate Phone',$buyer?->phone_number],'address'=>['Address',$buyer?->home_address ?: $buyer?->office_address]];
@endphp
@foreach($buyerFields as $key=>$field)
<div class="col-12 col-md-6 col-xl-4"><div class="form-group"><label for="booking-buyer-{{ $key }}">{{ $field[0] }}</label><input id="booking-buyer-{{ $key }}" class="form-control" value="{{ $field[1] }}" readonly></div></div>
@endforeach
<div class="col-12"><small class="text-muted">Current CRM details (read-only). Historical booking snapshots and authorized synchronization are not yet enabled.</small></div>
