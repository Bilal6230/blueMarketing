@extends('admin.layouts.master')
@section('content')
<div class="card"><div class="card-body">
<h4>Draft Booking &amp; Approval Queue</h4>
<a href="{{ route('booking.plot.sale') }}" class="btn btn-primary mb-3">New Draft</a>
<div id="draft-queue" class="table-responsive"><table class="table table-striped"><thead><tr><th>Draft</th><th>Customer</th><th>Plot</th><th>Amount</th><th>Status</th><th>Actions</th></tr></thead><tbody>
@forelse($drafts as $draft)
<tr><td>{{ $draft->draft_number }}</td><td>{{ $draft->customer?->first_name }} {{ $draft->customer?->last_name }}</td><td>{{ $draft->plot?->name }}</td><td>{{ $draft->total_price }}</td><td>{{ ucfirst($draft->lifecycle_status) }}</td><td>
@if(in_array($draft->lifecycle_status,['draft','returned'],true) && auth()->user()->can('update booking') && auth()->user()->can('update booking agreement'))
<form method="POST" action="{{ route('booking.drafts.update',$draft->id) }}" class="mb-2">
@csrf @method('PUT')
<input type="hidden" name="expected_version" value="{{ \App\Services\Booking\DraftLifecycle::editVersion($draft) }}">
<label>Office remarks</label><textarea name="agreement[remarks]" class="form-control form-control-sm" maxlength="5000">{{ $draft->agreement_details['remarks'] ?? '' }}</textarea>
@if(auth()->user()->can('update booking buyer'))
<label>Buyer name (booking snapshot)</label><input name="buyer[buyer_name]" value="{{ $draft->buyer_snapshot['buyer_name'] ?? trim(($draft->customer?->first_name ?? '').' '.($draft->customer?->last_name ?? '')) }}" class="form-control form-control-sm" required maxlength="255">
<input type="hidden" name="buyer_edit" value="1">
@endif
@can('update booking price')
<label>Rate per unit (fixed discount drafts without dealer agreements)</label><input name="plot_rate" type="number" min="0.01" step="0.01" class="form-control form-control-sm" placeholder="Leave blank to retain current rate">
@endcan
<input name="reason" required maxlength="1000" placeholder="Correction reason" class="form-control form-control-sm">
<button type="submit" class="btn btn-sm btn-outline-primary">Save correction</button>
</form>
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
</tbody></table></div></div></div>
@endsection

@section('js')
<script>
$(function(){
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
