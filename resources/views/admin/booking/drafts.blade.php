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
.bm-draft-directory .bm-booking-tabs{gap:4px;flex-wrap:wrap;border-bottom:1px solid #c3d5eb;margin-bottom:12px}
.bm-draft-directory .bm-booking-tabs .nav-link{font-size:14px;font-weight:600;color:#315477;padding:10px 12px}
.bm-draft-directory .bm-booking-tabs .nav-link.active{color:#174ea6;box-shadow:inset 0 3px #2563eb}
.bm-draft-directory .draft-fields-grid{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:8px 10px}
.bm-draft-directory .draft-correction-form .tab-pane{padding:12px;border:1px solid #c3d5eb;border-radius:6px}
.bm-draft-directory .draft-price-summary{background:#eef5ff;padding:10px;border-radius:6px}
@media(max-width:991px){.bm-draft-directory .draft-fields-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:575px){.bm-draft-directory .draft-fields-grid{grid-template-columns:1fr}}
.bm-draft-directory .draft-fields-grid>.form-group{min-width:0;margin:0}
.bm-draft-directory .draft-fields-grid label{display:block;margin-bottom:4px}
.bm-draft-directory .draft-fields-grid .form-control{width:100%;min-width:0}
.bm-draft-directory .draft-correction-footer{display:grid;grid-template-columns:minmax(0,1fr) auto;gap:12px;align-items:end;margin-top:12px}
.bm-draft-directory .draft-reason-field{grid-column:auto}
.bm-draft-directory .draft-source-group[hidden]{display:none!important}
.bm-draft-directory .draft-review-modal .draft-fields-grid>div{min-width:0;overflow-wrap:anywhere}
.bm-draft-directory #draft-queue-modals .modal-dialog{max-width:1360px;width:calc(100% - 36px)}
.bm-draft-directory #draft-queue-modals .modal-body{max-height:calc(100dvh - 180px)}
@media(max-width:767px){.bm-draft-directory .draft-reason-field{grid-column:auto}.bm-draft-directory .draft-correction-footer{grid-template-columns:1fr}}
.bm-draft-directory #draft-queue-modals .modal-body{padding:10px 14px}
.bm-draft-directory #draft-queue-modals .modal-body form{padding:9px;margin-bottom:8px}
.bm-draft-directory #draft-queue-modals .draft-edit-section{padding:8px;margin:5px 0}
.bm-draft-directory #draft-queue-modals .draft-correction-form .tab-pane{padding:8px}
.bm-draft-directory #draft-queue-modals .form-control{height:32px;padding:4px 8px;font-size:13px}
.bm-draft-directory #draft-queue-modals label{margin-bottom:3px;font-size:13px}
.bm-draft-directory #draft-queue-modals .bm-booking-tabs{margin-bottom:8px}
.bm-draft-directory #draft-queue-modals .bm-booking-tabs .nav-link{padding:7px 10px}
.bm-draft-directory #draft-queue-modals .draft-correction-footer{margin-top:8px}
.bm-draft-directory .draft-payment-grid .draft-payment-actions{grid-column:1/-1;justify-content:flex-end}
.bm-draft-directory .draft-payment-grid .draft-payment-actions .btn{min-width:100px}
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
<tr><td>{{ $loop->iteration }}</td><td>{{ $draft->draft_number }}</td><td>{{ $draft->buyer_snapshot['buyer_name'] ?? trim(($draft->customer?->first_name ?? '').' '.($draft->customer?->last_name ?? '')) }}</td><td>{{ $draft->plot?->name }}</td><td>{{ substr((string)$draft->booking_date,0,10) }}</td><td>{{ $draft->total_price }}</td><td>{{ ucfirst($draft->lifecycle_status) }}</td><td class="blue-actions-cell">
@if(auth()->user()->can('print booking'))
<a class="btn btn-sm btn-outline-primary" data-blue-action-label="Print draft" data-blue-action-type="print" target="_blank" rel="noopener" href="{{ route('booking.documents.preview',['draft',$draft->id]) }}"><i class="fas fa-print"></i></a>
@endif
<button type="button" class="btn btn-sm btn-outline-primary" data-blue-action-label="View draft" data-blue-action-type="view" data-toggle="modal" data-target="#draft-modal-{{ $draft->id }}"><i class="fas fa-eye"></i></button><button type="button" class="btn btn-sm btn-outline-success" data-blue-action-label="Review / Decision" data-blue-action-type="view" data-toggle="modal" data-target="#draft-review-{{ $draft->id }}"><i class="fas fa-clipboard-check"></i></button><button type="button" class="btn btn-sm btn-outline-primary" data-blue-action-label="Advance Payments" data-blue-action-type="view" data-toggle="modal" data-target="#draft-advance-{{ $draft->id }}"><i class="fas fa-wallet"></i></button>@if(auth()->user()->can('update booking') && auth()->user()->can('finance cr create'))<button type="button" class="btn btn-sm btn-outline-primary" data-blue-action-label="Pending Bank Instruments" data-blue-action-type="view" data-toggle="modal" data-target="#draft-bank-{{ $draft->id }}"><i class="fas fa-university"></i></button>@endif</td></tr>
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
<script type="application/json" id="draft-bank-candidates">@json($pendingCandidates)</script>
@foreach($drafts as $draft)
<div class="modal fade" id="draft-modal-{{ $draft->id }}" tabindex="-1" role="dialog" aria-label="Draft booking actions"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5 class="modal-title">{{ $draft->draft_number }} — {{ ucfirst($draft->lifecycle_status) }}</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body"><p><strong>Sale amount:</strong> {{ $draft->total_price }}</p>
@if(in_array($draft->lifecycle_status,['draft','returned'],true) && auth()->user()->can('update booking'))
@include('admin.booking.partials.draft-editor')
@endif
</div><div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Close</button></div>
</div></div></div>
@include('admin.booking.partials.draft-review')
@include('admin.booking.partials.draft-advance')
@if(auth()->user()->can('update booking') && auth()->user()->can('finance cr create'))
@include('admin.booking.partials.draft-bank')
@endif
@endforeach
<div class="modal fade" id="draft-refunds-modal" tabindex="-1" role="dialog" aria-label="Cancelled booking refunds"><div class="modal-dialog modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Cancelled final bookings</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div><div class="modal-body">
@can('approve booking draft')
@can('finance dr create')
<h5>Cancelled final bookings — Refunds</h5>
@foreach($refundBookings as $refund)
<div class="border p-2 mb-2">
<strong>{{ $refund->final_booking_number }}</strong>
@php($state=$refundStates[$refund->id]??null)
@if($state)
<div class="draft-fields-grid my-2">
@foreach(['Original payable'=>$state['payable'],'Refunded'=>$state['refunded'],'Remaining refund'=>$state['remaining']] as $label=>$amount)
<div class="draft-price-summary"><small class="d-block">{{ $label }}</small><strong>{{ number_format((float)$amount,2) }}</strong></div>
@endforeach
</div>
@else
<div class="alert alert-warning">Refund accounting requires reconciliation. Posting unavailable.</div>
@endif
@if($state && bccomp($state['remaining'],'0',2)>0)
<form method="POST" action="{{ route('booking.final.refund',$refund->id) }}">
@csrf
<input type="hidden" name="kind" value="refund">
<input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}">
<div class="draft-fields-grid draft-payment-grid">
<div class="form-group"><label>Payment method</label><select name="method" class="form-control form-control-sm draft-method"><option value="cash">Cash</option><option value="online">Verified Online</option><option value="cheque">Cleared Cheque</option></select></div>
<div class="form-group"><label>Refund amount</label><input name="amount" type="number" min="0.01" step="0.01" required max="{{ $state['remaining'] }}" class="form-control form-control-sm"></div>
<div class="form-group"><label>Date</label><input name="date" type="date" value="{{ now()->toDateString() }}" required class="form-control form-control-sm"></div>
<div class="form-group draft-source-group" hidden><label>Verified source</label><select name="instrument_id" class="form-control form-control-sm draft-instrument" disabled hidden><option value="">Select verified source</option></select></div>
<div class="form-group draft-reason-field"><label>Refund reason</label><input name="reason" maxlength="300" required placeholder="Refund reason" class="form-control form-control-sm"></div>
<div class="d-flex align-items-end justify-content-end draft-payment-actions"><button type="submit" class="btn btn-sm btn-outline-primary">Post refund</button></div>
</div>
</form>
@endif
<div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr><th>Date</th><th>Method</th><th>Amount</th><th>Reference</th><th>Reason</th></tr></thead><tbody>@forelse($refundHistory->get($refund->id,collect()) as $event)<tr><td>{{ $event->new_values['date']??'—' }}</td><td>{{ ucfirst($event->new_values['method']??'cash') }}</td><td>{{ $event->new_values['amount']??'—' }}</td><td>{{ $event->new_values['reference']??'—' }}</td><td>{{ $event->reason }}</td></tr>@empty<tr><td colspan="5" class="text-muted text-center">No refund transactions recorded.</td></tr>@endforelse</tbody></table></div></div>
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
    function draftPreview($form){
        function number(name){return Number($form.find('[name="'+name+'"]').val())||0;}
        function cents(value){return Math.round((Number(value)||0)*100);}
        function money(value){return (value/100).toLocaleString('en-PK',{minimumFractionDigits:2,maximumFractionDigits:2});}
        var net=cents($form.attr('data-total')),discount=cents($form.attr('data-discount')),gross=net+discount;
        if($form.find('[name=replace_pricing]').is(':checked')){
            gross=Math.round(Number($form.attr('data-size'))*number('plot_rate')*100)+cents($form.attr('data-park'))+cents($form.attr('data-corner'))+cents(number('other_charges'));
            discount=$form.find('[name=discount_type]').val()==='percentage'?Math.round(gross*number('discount_percentage')/100):cents(number('discount_value'));
            net=gross-discount;
        }
        var planned=cents(number('payment_schedule[advance]'));
        $form.find('input[name^="payment_schedule["][name$="[amount]"]').each(function(){planned+=cents($(this).val());});
        $form.find('[data-draft-gross]').text(money(gross));
        $form.find('[data-draft-discount]').text(money(discount));
        $form.find('[data-draft-net]').text(money(net));
        $form.find('[data-draft-planned]').text(money(planned));
        $form.find('[data-draft-difference]').text(money(net-planned)).toggleClass('text-danger',net!==planned);
    }
    function revealDraftField($form,$field){
        var id=$field.closest('.tab-pane').attr('id');
        if(id)$form.find('.nav-link').filter(function(){return $(this).attr('href')==='#'+id;}).tab('show');
    }
    $(document).on('shown.bs.modal','#draft-queue-modals .modal',function(){
        $(this).find('.draft-correction-form').each(function(){draftPreview($(this));});
    });
    $(document).on('input change','#draft-queue-modals .draft-correction-form :input',function(){draftPreview($(this).closest('form'));});
    $(document).on('click','#draft-queue-modals .draft-correction-form [type=submit]',function(event){
        var $form=$(this).closest('form'),$invalid=$form.find(':input').filter(function(){return this.willValidate&&!this.validity.valid;}).first();
        if($invalid.length){event.preventDefault();revealDraftField($form,$invalid);$invalid.trigger('focus');$invalid[0].reportValidity();}
    });
    $(document).on('change','#draft-queue-modals .draft-section-toggle',function(){
        $(this).closest('label').next('fieldset').prop('disabled',!this.checked);
    });
    $(document).on('click','#draft-queue-modals .draft-add-row',function(){
        var $parent=$(this).parent(),$rows=$parent.children('.draft-repeat'),index=Number($rows.attr('data-next'));
        $rows.append($parent.children('template').html().replace(/__INDEX__/g,String(index)));
        $rows.attr('data-next',index+1);
        draftPreview($(this).closest('form'));
    });
    $(document).on('click','#draft-queue-modals .draft-remove-row',function(){var $form=$(this).closest('form');$(this).closest('.draft-editor-row').remove();if($form.hasClass('draft-correction-form'))draftPreview($form);});
    function updateAdvance($form){
        if(!$form.hasClass('draft-advance-form'))return;
        var kind=$form.find('.draft-kind').val(),method=$form.find('.draft-method').val();
        var limit=Number($form.attr(kind==='receipt'?'data-receipt-limit':'data-refund-limit'))||0;
        var $source=$form.find('.draft-instrument'),item=$source.find(':selected').data('source');
        var $amount=$form.find('[name=amount]'),amount=Number($amount.val())||0;
        var max=method==='cash'?limit:(item?Math.min(limit,Number(item.remaining_amount)):0);
        var reserved=!!(item&&item.reserved_for_draft);
        $amount.attr('min',reserved?item.remaining_amount:'0.01');
        $amount.attr('max',max.toFixed(2));
        $form.find('.draft-after').val((limit-amount).toFixed(2));
        $form.find('.draft-source-remaining').val(item?item.remaining_amount:'');
        $form.find('.draft-source-bank').val(item?(item.bank||'')+' / '+(item.passing_date||''):'');
        $form.find('[name=date]').attr('min',item?String(item.passing_date||'').slice(0,10):'');
        $form.find('[type=submit]').prop('disabled',!!$form.data('saving')||!kind||max<=0||(method!=='cash'&&!item)||amount>max||(reserved&&amount!==Number(item.remaining_amount)));
    }
    $(document).on('shown.bs.modal','#draft-queue-modals .draft-advance-modal',function(){updateAdvance($(this).find('.draft-advance-form'));});
    $(document).on('input change','#draft-queue-modals .draft-advance-form [name=amount],#draft-queue-modals .draft-advance-form .draft-instrument',function(){var $form=$(this).closest('form'),item=$(this).is('.draft-instrument')?$(this).find(':selected').data('source'):null;if(item&&item.reserved_for_draft)$form.find('[name=amount]').val(item.remaining_amount);updateAdvance($form);});
    $(document).on('change','#draft-queue-modals .draft-kind',function(){$(this).closest('form').find('.draft-method').trigger('change');});
    $(document).on('change','#draft-queue-modals .draft-method',function(){
        var $form=$(this).closest('form'),method=$(this).val(),$source=$form.find('.draft-instrument'),$button=$form.find('[type=submit]');
        var old=$source.data('request');$source.removeData('request');if(old)old.abort();
        $source.empty().append($('<option>',{value:'',text:'Select verified source'})).prop('disabled',true).prop('required',false).prop('hidden',method==='cash');
        $form.find('.draft-source-group').prop('hidden',method==='cash');
        var $message=$form.find('.draft-source-message');
        if(method==='cash'){$button.prop('disabled',false);$message.text('Only posted movements count toward verified advances.');updateAdvance($form);return;}
        var direction=$form.find('[name=kind]').val()==='receipt'?'receipt':'payment';
        $button.prop('disabled',true);
        $message.text('Loading verified sources...');
        var query={method:method,direction:direction,voucher_series:direction==='receipt'?'CR':'DR'};
        if(direction==='receipt'&&$form.hasClass('draft-advance-form'))query.draft_booking_id=$form.attr('data-booking-id');
        var request=$.ajax({url:@json(route('finance.voucher.passed_sources')),dataType:'json',data:query});
        $source.data('request',request);
        request.done(function(result){
            if($source.data('request')!==request)return;
            $.each(result.data||[],function(i,item){
                if(item&&item.id)$source.append($('<option>',{value:item.id,text:item.reference+' — '+item.remaining_amount+(item.reserved_for_draft?' (Reserved for this draft)':'')}).data('source',item));
            });
            $source.prop('disabled',false).prop('required',true);
            $message.text($source.children().length>1?'Select a verified source.':'No verified sources available.');
            if($form.hasClass('draft-advance-form'))updateAdvance($form);else $button.prop('disabled',$source.children().length<=1);
        }).fail(function(xhr,status){
            if(status==='abort'||$source.data('request')!==request)return;
            $source.empty().append($('<option>',{value:'',text:'Unable to load verified sources'}));
            $message.text((xhr.responseJSON||{}).message||'Unable to load verified sources. Change method to retry.');
            $button.prop('disabled',true);
        });
    });
    function populatePendingBank($form){
        var choices=JSON.parse($('#draft-bank-candidates').text()||'{}');
        var method=$form.find('.draft-bank-method').val(),$source=$form.find('.draft-bank-source');
        $source.empty().append($('<option>',{value:'',text:'Select instrument'}));
        $.each(choices[method]||[],function(i,item){
            $source.append($('<option>',{value:item.id,text:item.reference+' — '+item.amount+' ('+item.status+')'}).data('instrument',item));
        });
        $form.find('.draft-bank-message').text($source.children().length>1?'Select an unreserved incoming instrument.':'No eligible pending instruments available.');
        $source.trigger('change');
    }
    $(document).on('shown.bs.modal','#draft-queue-modals .draft-bank-modal',function(){
        var $form=$(this).find('.draft-bank-method').closest('form');
        if($form.length)populatePendingBank($form);
    });
    $(document).on('change','#draft-queue-modals .draft-bank-method',function(){populatePendingBank($(this).closest('form'));});
    $(document).on('change','#draft-queue-modals .draft-bank-source',function(){
        var $form=$(this).closest('form'),item=$(this).find(':selected').data('instrument');
        $form.find('.draft-bank-amount').val(item?item.amount:'');
        $form.find('[type=submit]').prop('disabled',!item);
    });
    $(document).on('change','#draft-queue-modals .draft-bank-release-choice',function(){
        var $form=$(this).closest('form'),parts=($(this).val()||'').split(':');
        $form.find('[name=method]').val(parts.length===2?parts[0]:'');
        $form.find('[name=instrument_id]').val(parts.length===2?parts[1]:'');
        $form.find('[type=submit]').prop('disabled',parts.length!==2);
    });
    $(document).on('change','#draft-queue-modals .draft-review-action',function(){
        var $form=$(this).closest('form');
        $form.find('[name=reason]').prop('required',['return','reject','cancel'].indexOf($(this).val())!==-1);
    });
    $(document).on('submit','#draft-queue-modals form',function(e){
        e.preventDefault();
        var $form=$(this),$button=$form.find('[type=submit]');
        if($form.data('saving')||$button.prop('disabled'))return;
        if($form.hasClass('draft-bank-form')){
            if(!$form[0].checkValidity()){$form[0].reportValidity();return;}
            if(!window.confirm($form.hasClass('draft-bank-release')?'Release this instrument reservation?':'Reserve this instrument for the draft?'))return;
        }
        if($form.hasClass('draft-advance-form')){
            if(!$form[0].checkValidity()){$form[0].reportValidity();return;}
            if(!window.confirm('Post this advance transaction?'))return;
        }
        if($form.hasClass('draft-review-form')){
            var action=$form.find('[name=action]').val();
            if(!$form[0].checkValidity()){ $form[0].reportValidity();return; }
            var prompts={approve:'Approve and post the final booking sale?',submit:'Submit this draft for approval?',return:'Return this draft for correction?',reject:'Reject this draft and retain its plot hold?',cancel:'Cancel this draft and release its plot hold?'};
            if(!prompts[action]||!window.confirm(prompts[action]))return;
        }
        $form.data('saving',true);
        $button.prop('disabled',true);
        $.ajax({url:$form.attr('action'),type:'POST',data:$form.serialize(),dataType:'json',headers:{Accept:'application/json'}})
        .done(function(result){
            if(window.toastr)toastr.success(result.message);
            $form.closest('.modal').modal('hide');
            $(document).trigger('bm:account-refresh',[true]);
        }).fail(function(xhr){var payload=xhr.responseJSON||{},message=xhr.status>=500?'Action failed on the server. No successful posting has been confirmed. Refresh before retrying.':xhr.status===403?'You do not have permission for this action.':xhr.status===419?'Session expired. Refresh and sign in again.':xhr.status===401?'Sign in again before continuing.':payload.message||'Action failed.';
            var $first=$();
            $.each(payload.errors||{},function(key,messages){
                message+=' '+messages.join(' ');
                var parts=key.split('.'),name=parts.shift()+parts.map(function(part){return '['+part+']';}).join('');
                var $field=$form.find(':input').filter(function(){return $(this).attr('name')===name;}).first();
                if($field.length&&!$first.length)$first=$field;
            });
            if($first.length)revealDraftField($form,$first);
            $form.find('.draft-error').remove();$form.prepend($('<div>',{'class':'draft-error text-danger',text:message}));
        }).always(function(){$form.removeData('saving');$button.prop('disabled',false);if($form.hasClass('draft-advance-form'))updateAdvance($form);});
    });
});
</script>
<script src="{{ asset('js/modern-account-directory.js') }}"></script>
@endsection
