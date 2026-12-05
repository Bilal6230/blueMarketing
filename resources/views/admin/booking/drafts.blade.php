@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}?v=2">
<style>
.bm-draft-directory .bm-account-table thead th{position:sticky;top:0;z-index:2}
.bm-draft-directory .bm-draft-toolbar{margin-left:auto;display:flex;gap:8px;align-items:center}
.bm-draft-directory .modal-dialog{max-width:1140px;width:calc(100% - 32px)}
.bm-draft-directory .modal-body{max-height:70vh;overflow:auto}
.bm-draft-directory .draft-edit-section{padding:12px;border:1px solid #becfe0;margin:8px 0}
.bm-draft-directory .modal-body form{margin-bottom:12px;padding:12px;border:1px solid #dce6f1;border-radius:6px}
.bm-draft-directory #draft-create-modal .modal-dialog{max-width:1360px;width:calc(100% - 36px);margin:20px auto}
.bm-draft-directory #draft-create-modal .modal-body{padding:0!important;max-height:calc(100dvh - 102px);overflow:auto}
#draft-create-frame{display:block;width:100%;height:440px;border:0}
#draft-create-loading{padding:20px}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts bm-user-directory bm-draft-directory" data-account-kind="booking-draft">
<div class="content-header"><div class="container-fluid"><div class="row"><div class="col-sm-8"><h1 class="m-0">Draft Booking &amp; Approval Queue</h1></div></div></div></div>
<section class="content"><div class="container-fluid"><div class="row"><div class="col-12">
<div class="card bm-account-card">
<div class="bm-modern-export-toolbar bm-export-placeholder" aria-label="Table export toolbar loading">
@foreach(['Copy','CSV','Excel','PDF','Print','Column Visibility'] as $label)
<button type="button" class="bm-modern-export-btn" disabled>{{ $label }}</button>
@endforeach
<div class="bm-draft-toolbar">
@can('create booking')
<a href="{{ route('booking.plot.sale') }}" class="btn btn-success btn-sm bm-draft-create"><i class="fas fa-plus"></i> New Draft</a>
@endcan
@can('approve booking draft')
@can('finance dr create')
<button type="button" class="btn btn-outline-primary btn-sm" data-toggle="modal" data-target="#draft-refunds-modal">Cancelled booking refunds</button>
@endcan
@endcan
</div>
</div>
<div class="card-body table-responsive bm-account-table-wrap">
<table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
<thead><tr><th>#</th><th>Draft</th><th>Customer</th><th>Plot</th><th>Booking Date</th><th>Amount</th><th>Status</th><th>Action</th></tr></thead>
<tbody>
@for($i=0;$i<6;$i++)
<tr class="bm-cell-skeleton-row" aria-hidden="true">@for($j=0;$j<8;$j++)<td><span class="bm-cell-skeleton"></span></td>@endfor</tr>
@endfor
@foreach($drafts as $draft)
<tr><td>{{ $loop->iteration }}</td><td>{{ $draft->draft_number }}</td><td>{{ $draft->buyer_snapshot['buyer_name'] ?? trim(($draft->customer?->first_name ?? '').' '.($draft->customer?->last_name ?? '')) }}</td><td>{{ $draft->plot?->name }}</td><td>{{ substr((string)$draft->booking_date,0,10) }}</td><td>{{ $draft->total_price }}</td><td>{{ ucfirst($draft->lifecycle_status) }}</td><td class="blue-actions-cell"><button type="button" class="btn btn-sm btn-outline-primary" data-blue-action-label="View draft" data-blue-action-type="view" data-toggle="modal" data-target="#draft-modal-{{ $draft->id }}"><i class="fas fa-eye"></i></button></td></tr>
@endforeach
</tbody></table></div>
<div class="bm-account-footer bm-account-footer-placeholder"><div class="bm-account-footer-left"><small class="text-muted">Loading records...</small><select disabled aria-label="Rows per page"><option>25</option></select><button type="button" class="btn btn-outline-secondary btn-sm" disabled>Reset filters</button></div><div class="bm-account-pages"><button type="button" class="dv-page-btn" disabled>1</button></div></div>
</div></div></div></div></section>
@can('create booking')
<div class="modal fade" id="draft-create-modal" tabindex="-1" role="dialog" aria-labelledby="draft-create-title" data-backdrop="static"><div class="modal-dialog modal-xl"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" id="draft-create-title">New Draft Booking</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div><div class="modal-body">
<div id="draft-create-loading" role="status">Loading booking form...</div>
<iframe id="draft-create-frame" title="New draft booking editor"></iframe>
</div></div></div></div>
@endcan
<div id="draft-queue-modals">
@foreach($drafts as $draft)
<div class="modal fade" id="draft-modal-{{ $draft->id }}" tabindex="-1" role="dialog" aria-label="Draft booking actions"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title">{{ $draft->draft_number }} — {{ ucfirst($draft->lifecycle_status) }}</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body"><p><strong>Sale amount:</strong> {{ $draft->total_price }}</p>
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
</div><div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Close</button></div>
</div></div></div>
@endforeach
<div class="modal fade" id="draft-refunds-modal" tabindex="-1" role="dialog" aria-label="Cancelled booking refunds"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Cancelled final bookings</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div><div class="modal-body">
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

</div><div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Close</button></div></div></div></div>
</div></div>
@endsection

@section('js')
<script>
$(function(){
    var $editor=$('#draft-create-modal'),$frame=$('#draft-create-frame'),$loading=$('#draft-create-loading');
    function resizeDraftEditor(){
        var frame=$frame[0];
        if(!frame||!$frame.attr('src'))return;
        try{
            var $wrapper=$frame.contents().find('.content-wrapper').first();
            if($wrapper.length)$frame.css('height',Math.min(Math.max(Math.ceil($wrapper.outerHeight()+12),180),Math.max(250,window.innerHeight-106))+'px');
            $loading.prop('hidden',true);
        }catch(error){$loading.prop('hidden',true);}
    }
    $(document).on('click','.bm-draft-create',function(event){
        event.preventDefault();
        var url=new URL($(this).attr('href'),window.location.href);
        url.searchParams.set('booking_modal','1');
        $loading.prop('hidden',false);
        $frame.css('height','440px').attr('src',url.toString());
        $editor.modal('show');
    });
    $frame.on('load',resizeDraftEditor);
    $(window).on('resize.bmDraftEditor',resizeDraftEditor);
    $(window).on('message.bmDraftEditor',function(event){
        var message=event.originalEvent;
        if(!$frame.length||!message||message.origin!==window.location.origin||message.source!==$frame[0].contentWindow||!message.data)return;
        if(message.data.type==='bm-booking-editor-size')resizeDraftEditor();
        if(message.data.type==='bm-booking-editor-saving')$loading.prop('hidden',!message.data.saving);
        if(message.data.type==='bm-booking-saved'){
            $editor.modal('hide');
            if(window.toastr)toastr.success(message.data.message||'Draft booking saved.');
            $(document).trigger('bm:account-refresh',[true]);
        }
    });
    $editor.on('hidden.bs.modal',function(){
        $frame.removeAttr('src').css('height','440px');
        $loading.prop('hidden',true);
    });
    $(document).on('change','#draft-queue-modals .draft-section-toggle',function(){
        $(this).closest('label').next('fieldset').prop('disabled',!this.checked);
    });
    $(document).on('click','#draft-queue-modals .draft-add-row',function(){
        var $parent=$(this).parent(),$rows=$parent.children('.draft-repeat'),index=Number($rows.attr('data-next'));
        $rows.append($parent.children('template').html().replace(/__INDEX__/g,String(index)));
        $rows.attr('data-next',index+1);
    });
    $(document).on('click','#draft-queue-modals .draft-remove-row',function(){$(this).closest('.draft-editor-row').remove();});
    $(document).on('change','#draft-queue-modals .draft-method',function(){
        var $form=$(this).closest('form'),method=$(this).val(),$source=$form.find('.draft-instrument');
        var old=$source.data('request');if(old)old.abort();
        $source.empty().append($('<option>',{value:'',text:'Select verified source'})).prop('disabled',true).prop('required',false).prop('hidden',method==='cash');
        if(method==='cash'){$form.find('[type=submit]').prop('disabled',false);return;}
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
    $(document).on('submit','#draft-queue-modals form',function(e){
        e.preventDefault();
        var $form=$(this),$button=$form.find('[type=submit]');
        if($button.prop('disabled'))return;
        $button.prop('disabled',true);
        $.ajax({url:$form.attr('action'),type:'POST',data:$form.serialize(),dataType:'json',headers:{Accept:'application/json'}})
        .done(function(result){
            if(window.toastr)toastr.success(result.message);
            $form.closest('.modal').modal('hide');
            $(document).trigger('bm:account-refresh',[true]);
        }).fail(function(xhr){var payload=xhr.responseJSON||{},message=payload.message||'Action failed.';
            $.each(payload.errors||{},function(key,messages){message+=' '+messages.join(' ');});
            $form.find('.draft-error').remove();$form.prepend($('<div>',{'class':'draft-error text-danger',text:message}));
        }).always(function(){$button.prop('disabled',false);});
    });
});
</script>
<script src="{{ asset('js/modern-account-directory.js') }}"></script>
@endsection
