@extends('admin.layouts.master')
@section('content')
<div class="card"><div class="card-body">
<h4>Draft Booking &amp; Approval Queue</h4>
<a href="{{ route('booking.plot.sale') }}" class="btn btn-primary mb-3">New Draft</a>
<div id="draft-queue" class="table-responsive"><table class="table table-striped"><thead><tr><th>Draft</th><th>Customer</th><th>Plot</th><th>Amount</th><th>Status</th><th>Actions</th></tr></thead><tbody>
@forelse($drafts as $draft)
<tr><td>{{ $draft->draft_number }}</td><td>{{ $draft->customer?->first_name }} {{ $draft->customer?->last_name }}</td><td>{{ $draft->plot?->name }}</td><td>{{ $draft->total_price }}</td><td>{{ ucfirst($draft->lifecycle_status) }}</td><td>
@if(in_array($draft->lifecycle_status,['draft','returned'],true) && auth()->user()->can('update booking'))
<details class="mb-2"><summary>Edit draft</summary>
<form method="POST" action="{{ route('booking.drafts.update',$draft->id) }}" class="mb-2">
@csrf @method('PUT')
<input type="hidden" name="expected_version" value="{{ \App\Services\Booking\DraftLifecycle::editVersion($draft) }}">
@can('update booking buyer')
<input type="hidden" name="buyer_edit" value="1">
@foreach(['buyer_name'=>'Buyer name','father_name'=>'Father name','cnic'=>'CNIC','mobile'=>'Mobile','phone'=>'Phone','address'=>'Address','email'=>'Email','whatsapp'=>'WhatsApp'] as $field=>$label)
<label>{{ $label }}</label><input name="buyer[{{ $field }}]" value="{{ ($draft->buyer_snapshot ?? \App\Services\Booking\BookingAgreementFields::snapshot($draft->customer))[$field] ?? '' }}" class="form-control form-control-sm">
@endforeach
@endcan
@can('update booking agreement')
@foreach(['reference'=>'Reference','token_date'=>'Token date','remarks'=>'Office remarks','representative_name'=>'Representative name','representative_father'=>'Representative father','representative_cnic'=>'Representative CNIC','representative_mobile'=>'Representative mobile','representative_address'=>'Representative address','witness1_name'=>'Witness 1','witness1_cnic'=>'Witness 1 CNIC','witness2_name'=>'Witness 2','witness2_cnic'=>'Witness 2 CNIC'] as $field=>$label)
<label>{{ $label }}</label><input name="agreement[{{ $field }}]" type="{{ $field==='token_date'?'date':'text' }}" value="{{ $draft->agreement_details[$field] ?? '' }}" class="form-control form-control-sm">
@endforeach
<label>Received by</label><select name="agreement[received_by]" class="form-control form-control-sm"><option value="">None</option>@foreach($employeeOptions as $employee)<option value="{{ $employee->id }}" @selected((int)($draft->agreement_details['received_by']??0)===$employee->id)>{{ $employee->name }}</option>@endforeach</select>
<label><input type="hidden" name="agreement[declaration]" value="0"><input type="checkbox" name="agreement[declaration]" value="1" @checked($draft->agreement_details['declaration']??false)> Declaration</label>
@endcan
@can('update booking price')
<label class="d-block"><input type="checkbox" name="replace_pricing" value="1" class="draft-section-toggle"> Revise price and discount</label>
<fieldset disabled class="draft-edit-section">
<label>Rate per unit</label><input name="plot_rate" type="number" min="0.01" step="0.01" value="{{ $draft->plot_rate }}" class="form-control form-control-sm" @readonly(($draft->agreement_details['sale_rate_source']??'')==='project_current') required>
<label>Other charges</label><input name="other_charges" type="number" min="0" step="0.01" value="{{ $draft->agreement_details['other_charges']['amount']??0 }}" class="form-control form-control-sm">
<label>Other charges reason</label><input name="other_charges_reason" value="{{ $draft->agreement_details['other_charges']['reason']??'' }}" class="form-control form-control-sm">
<label>Discount type</label><select name="discount_type" class="form-control form-control-sm"><option value="fixed">Fixed</option><option value="percentage" @selected(($draft->agreement_details['pricing_discount']['type']??'')==='percentage')>Percentage</option></select>
<label>Fixed discount</label><input name="discount_value" type="number" min="0" step="0.01" value="{{ $draft->dicount_value }}" class="form-control form-control-sm">
<label>Percentage</label><input name="discount_percentage" type="number" min="0" max="100" step="0.0001" value="{{ $draft->agreement_details['pricing_discount']['percentage']??0 }}" class="form-control form-control-sm">
<label>Discount reason</label><input name="discount_reason" value="{{ $draft->agreement_details['pricing_discount']['reason']??'' }}" class="form-control form-control-sm">
</fieldset>
@endcan
@can('update booking agreement')
<label class="d-block"><input type="checkbox" name="replace_dealers" value="1" class="draft-section-toggle"> Revise dealer agreements</label>
<fieldset disabled class="draft-edit-section">
<div class="draft-repeat" data-next="{{ count($draftDealers->get($draft->id,collect())) }}">
@foreach($draftDealers->get($draft->id,collect()) as $i=>$dealer)
@include('admin.booking.partials.draft-dealer-row',['i'=>$i,'dealer'=>$dealer])
@endforeach
</div>
<template>@include('admin.booking.partials.draft-dealer-row',['i'=>'__INDEX__','dealer'=>null])</template>
<button type="button" class="btn btn-sm btn-outline-secondary draft-add-row">Add dealer</button>
</fieldset>
@endcan
<label class="d-block"><input type="checkbox" name="replace_schedule" value="1" class="draft-section-toggle"> Revise payment schedule</label>
<fieldset disabled class="draft-edit-section">
@php($plan=\App\Services\Booking\IntegratedPaymentSchedule::editorPlan($draft,$draftSchedules->get($draft->id,collect())))
<input type="hidden" name="schedule_version" value="{{ \App\Services\Booking\IntegratedPaymentSchedule::version($draft) }}">
<label>Advance</label><input name="payment_schedule[advance]" type="number" min="0" step="0.01" value="{{ $plan['advance']??0 }}" required class="form-control form-control-sm">
<label>Start date</label><input name="payment_schedule[start_date]" type="date" value="{{ $plan['start_date'] }}" required class="form-control form-control-sm">
<label>Frequency</label><select name="payment_schedule[frequency]" class="form-control form-control-sm">@foreach([1,3,6,12] as $freq)<option value="{{ $freq }}" @selected((int)$plan['frequency']===$freq)>{{ $freq }} month(s)</option>@endforeach</select>
@foreach(['regular','additional'] as $group)
<div class="border p-2 mb-2"><strong>{{ ucfirst($group) }} payments</strong>
<div class="draft-repeat" data-next="{{ count($plan[$group]??[]) }}">
@foreach($plan[$group]??[] as $i=>$payment)
@include('admin.booking.partials.draft-schedule-row',['i'=>$i,'group'=>$group,'payment'=>$payment])
@endforeach
</div>
<template>@include('admin.booking.partials.draft-schedule-row',['i'=>'__INDEX__','group'=>$group,'payment'=>[]])</template>
<button type="button" class="btn btn-sm btn-outline-secondary draft-add-row">Add {{ $group }} payment</button>
</div>
@endforeach
@can('approve booking schedule exception')
<label>Schedule exception reason</label><input name="payment_schedule[exception_reason]" class="form-control form-control-sm" value="{{ $plan['exception_reason']??'' }}">
@endcan
</fieldset>
<input name="reason" required maxlength="1000" placeholder="Correction reason" class="form-control form-control-sm mt-2">
<button type="submit" class="btn btn-sm btn-outline-primary">Save correction</button>
</form></details>
@endif
@if(in_array($draft->lifecycle_status,['draft','returned','rejected'],true))
@foreach(['receipt'=>'finance cr create','refund'=>'finance dr create'] as $kind=>$permission)
@if(auth()->user()->can($permission) && ($kind==='refund'||$draft->lifecycle_status!=='rejected'))
<form method="POST" action="{{ route('booking.drafts.advance',$draft->id) }}" class="mb-2">
@csrf
<input type="hidden" name="kind" value="{{ $kind }}">
<input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}">
<label>{{ ucfirst($kind) }} payment method</label>
<select name="method" class="form-control form-control-sm draft-method">
<option value="cash">Cash</option><option value="online">Verified Online</option><option value="cheque">Cleared Cheque</option>
</select>
<select name="instrument_id" class="form-control form-control-sm draft-instrument" disabled hidden>
<option value="">Select verified source</option>
</select>
<small class="text-muted">Pending instruments must clear in Bank Management before allocation.</small>
<input name="amount" type="number" min="0.01" step="0.01" required class="form-control form-control-sm">
<input name="date" type="date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" required class="form-control form-control-sm">
<input name="reason" maxlength="300" required placeholder="Reason / receipt reference" class="form-control form-control-sm">
<button type="submit" class="btn btn-sm btn-outline-primary">{{ ucfirst($kind) }}</button>
</form>
@endif
@endforeach
@endif
@php($actions = [])
@if(in_array($draft->lifecycle_status, ['draft','returned']) && auth()->user()->can('create booking')) @php($actions[] = 'submit') @endif
@if($draft->lifecycle_status === 'submitted' && auth()->user()->can('approve booking draft')) @php($actions = ['approve','return','reject']) @endif
@if(in_array($draft->lifecycle_status, ['draft','returned','rejected']) && auth()->user()->can('delete booking')) @php($actions[] = 'cancel') @endif
@foreach($actions as $action)
<form method="POST" action="{{ route('booking.drafts.transition', $draft->id) }}" class="mb-1">
@csrf
<input type="hidden" name="action" value="{{ $action }}">
@if(in_array($action, ['return','reject','cancel'])) <input name="reason" required maxlength="1000" placeholder="Reason" class="form-control form-control-sm mb-1"> @endif
<button type="submit" class="btn btn-sm btn-outline-primary">{{ ucfirst($action) }}</button>
</form>
@endforeach
</td></tr>
@empty <tr><td colspan="6">No drafts found.</td></tr> @endforelse
</tbody></table>
@can('approve booking draft')
@can('finance dr create')
<h5>Cancelled final bookings — Refunds</h5>
@foreach($refundBookings as $refund)
<div class="border p-2 mb-2">
<strong>{{ $refund->final_booking_number }}</strong> — Original refund payable: {{ $refund->cancel_net_amount }}
<form method="POST" action="{{ route('booking.final.refund',$refund->id) }}">
@csrf
<input type="hidden" name="kind" value="refund">
<input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}">
<select name="method" class="form-control form-control-sm draft-method"><option value="cash">Cash</option><option value="online">Verified Online</option><option value="cheque">Cleared Cheque</option></select>
<select name="instrument_id" class="form-control form-control-sm draft-instrument" disabled hidden><option value="">Select verified source</option></select>
<input name="amount" type="number" min="0.01" step="0.01" required placeholder="Refund amount" class="form-control form-control-sm">
<input name="date" type="date" value="{{ now()->toDateString() }}" required class="form-control form-control-sm">
<input name="reason" maxlength="300" required placeholder="Refund reason" class="form-control form-control-sm">
<button type="submit" class="btn btn-sm btn-outline-primary">Post refund</button>
</form></div>
@endforeach
@endcan
@endcan
</div></div></div>
@endsection

@section('js')
<script>
$(function(){
    $(document).on('change','#draft-queue .draft-section-toggle',function(){
        $(this).closest('label').next('fieldset').prop('disabled',!this.checked);
    });
    $(document).on('click','#draft-queue .draft-add-row',function(){
        var $parent=$(this).parent(),$rows=$parent.children('.draft-repeat'),index=Number($rows.attr('data-next'));
        $rows.append($parent.children('template').html().replace(/__INDEX__/g,String(index)));
        $rows.attr('data-next',index+1);
    });
    $(document).on('click','#draft-queue .draft-remove-row',function(){$(this).closest('.draft-editor-row').remove();});
    $(document).on('change','#draft-queue .draft-method',function(){
        var $form=$(this).closest('form'),method=$(this).val(),$source=$form.find('.draft-instrument');
        var old=$source.data('request');if(old)old.abort();
        $source.empty().append($('<option>',{value:'',text:'Select verified source'})).prop('disabled',true).prop('required',false).prop('hidden',method==='cash');
        if(method==='cash')return;
        var direction=$form.find('[name=kind]').val()==='receipt'?'receipt':'payment';
        var $button=$form.find('[type=submit]').prop('disabled',true);
        var request=$.ajax({url:@json(route('finance.voucher.passed_sources')),dataType:'json',data:{method:method,direction:direction,voucher_series:direction==='receipt'?'CR':'DR'}});
        $source.data('request',request);
        request.done(function(result){
            if($form.find('.draft-method').val()!==method)return;
            $.each(result.items||result.data||result,function(i,item){
                if(item&&item.id)$source.append($('<option>',{value:item.id,text:item.reference+' — '+(item.remaining_amount||item.amount)}));
            });
            $source.prop('disabled',false).prop('required',true);
        }).fail(function(xhr,status){if(status!=='abort')$source.append($('<option>',{value:'',text:'Unable to load verified sources'}));})
        .always(function(){if($source.data('request')===request)$button.prop('disabled',false);});
    });
    $(document).on('submit','#draft-queue form',function(e){
        e.preventDefault();
        var $form=$(this),$button=$form.find('[type=submit]');
        if($button.prop('disabled'))return;
        $button.prop('disabled',true);
        $.ajax({url:$form.attr('action'),type:'POST',data:$form.serialize(),dataType:'json',headers:{Accept:'application/json'}})
        .done(function(result){
            if(window.toastr)toastr.success(result.message);
            $.ajax({url:@json(route('booking.drafts')),dataType:'html'}).done(function(html){
                var $queue=$('<div>').append($.parseHTML(html)).find('#draft-queue');
                if($queue.length)$('#draft-queue').replaceWith($queue);
                else if(window.toastr)toastr.error('Unable to refresh queue.');
            }).fail(function(){if(window.toastr)toastr.error('Saved, but queue refresh failed.');});
        }).fail(function(xhr){var message=(xhr.responseJSON||{}).message||'Action failed.';
            $form.find('.draft-error').remove();$form.prepend($('<div>',{'class':'draft-error text-danger',text:message}));
        }).always(function(){$button.prop('disabled',false);});
    });
});
</script>
@endsection
