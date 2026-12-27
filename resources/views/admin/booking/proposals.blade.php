@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}?v=2">
<style>
.bm-proposals .bm-account-table thead th{position:sticky;top:0;z-index:2}
.bm-proposals .modal-dialog{max-width:1000px;width:calc(100% - 32px)}
.bm-proposals .modal-body{max-height:70vh;overflow:auto}
#proposal-editor-modal .modal-dialog{max-width:1140px;margin:1rem auto;min-height:calc(100% - 2rem)}
#proposal-editor-modal .modal-content{height: min(600px, calc(100dvh - 32px));display:flex;flex-direction:column}
#proposal-editor-modal .modal-header{flex:0 0 auto}
#proposal-editor-modal .modal-body{flex:1 1 0;min-height:0;max-height:none;overflow:hidden;display:flex;flex-direction:column;padding:0!important}
#proposal-editor-modal .bm-proposal-form{flex:1 1 0;min-height:0;display:flex;flex-direction:column;margin:0}
#proposal-editor-modal .proposal-form-head{flex:0 0 auto;padding:16px 20px 0}
#proposal-editor-modal .proposal-form-head .alert{background:#eef5ff;color:#315477;border:1px solid #c8dbf1;font-size:13px;padding:10px 12px}
#proposal-editor-modal .proposal-form-head .nav-tabs{margin-bottom:0!important}
#proposal-editor-modal .nav-tabs .nav-link{font-weight:600;color:#315477;font-size:14px}
#proposal-editor-modal .nav-tabs .nav-link.active{color:#174ea6;box-shadow:inset 0 3px #2563eb}
#proposal-editor-modal .tab-content{flex:1 1 0;min-height:0;overflow:auto;padding:18px 20px}
#proposal-editor-modal .proposal-form-footer{flex:0 0 auto;padding:12px 20px;border-top:1px solid #dce6f1;background:#fff}
#proposal-editor-modal .form-control{height:38px;min-width:0;font-size:14px;border:1px solid #b8cbe0;border-radius:6px}
#proposal-editor-modal .ts-wrapper{position:relative;width:100%;padding:0!important;border:0!important;background:transparent!important;box-shadow:none!important;height:auto!important}
#proposal-editor-modal .ts-wrapper .ts-control{height:38px;min-height:38px;flex-wrap:nowrap;align-items:center;border:1px solid #b8cbe0;border-radius:6px;padding:6px 12px;font-size:14px}
#proposal-editor-modal .ts-wrapper .ts-control input{border:0!important;box-shadow:none!important;padding:0!important;min-height:0!important;height:auto!important;background:transparent!important}
#proposal-editor-modal .ts-wrapper.focus .ts-control{border-color:#80bdff;box-shadow:0 0 0 .15rem rgba(0,123,255,.15)}
#proposal-editor-modal select.tomselected{position:absolute!important;clip:rect(0,0,0,0)!important;width:1px!important;height:1px!important;padding:0!important;border:0!important;overflow:hidden!important}
#proposal-editor-modal .ts-dropdown{position:absolute;top:100%;left:0;width:100%;z-index:1065;font-size:14px;border:1px solid #b8cbe0;border-radius:6px;box-shadow:0 8px 20px #173a7520}
#proposal-editor-modal .ts-dropdown .option{padding:8px 12px}
#proposal-editor-modal .ts-dropdown-content{max-height:220px}
#proposal-editor-modal .proposal-skeleton{padding:18px 20px;display:flex;flex-direction:column;gap:20px;height:100%}
#proposal-editor-modal .proposal-skeleton-line{display:block;height:16px;border-radius:5px;background:linear-gradient(90deg,#e6edf6 25%,#f5f9ff 50%,#e6edf6 75%);background-size:200% 100%;animation:bmAccountLoading 1.4s ease infinite}
#proposal-editor-modal .proposal-skeleton-field{height:38px}
#proposal-editor-modal .proposal-skeleton-footer{margin-top:auto;border-top:1px solid #dce6f1;padding-top:12px;display:flex;justify-content:flex-end;gap:8px}
@media(prefers-reduced-motion:reduce){#proposal-editor-modal .proposal-skeleton-line{animation:none}}
@media(max-width:575px){#proposal-editor-modal .modal-dialog{width:calc(100% - 16px);margin:8px auto;min-height:calc(100% - 16px)}#proposal-editor-modal .modal-content{height:calc(100dvh - 16px)}#proposal-editor-modal .tab-content{padding:12px}}

</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts bm-user-directory bm-proposals" data-account-kind="booking-proposal">
<div class="content-header"><div class="container-fluid"><div class="row"><div class="col-sm-12"><div class="d-flex justify-content-between align-items-center"><h1 class="m-0">Plot Management</h1>@can('create booking proposal')<button class="btn btn-success btn-sm bm-proposal-edit" data-url="{{ route('booking.proposals.create',request()->filled('customer')?['customer'=>request()->integer('customer')]:[]) }}"><i class="fas fa-plus"></i> New Proposal</button>@endcan</div></div></div></div></div>
<section class="content"><div class="container-fluid">@include('admin.booking.partials.workspace-tabs',['activeBookingTab'=>'proposal'])<div class="row"><div class="col-12">
<div class="card bm-account-card">
<div class="bm-modern-export-toolbar bm-export-placeholder" aria-label="Table export toolbar loading">
@foreach(['Copy','CSV','Excel','PDF','Print','Column Visibility'] as $label)
<button type="button" class="bm-modern-export-btn" disabled>{{ $label }}</button>
@endforeach
</div>
<div class="card-body table-responsive bm-account-table-wrap">
<table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
<thead><tr><th>#</th><th>Proposal</th><th>Customer</th><th>Plot</th><th>Created Date</th><th>Valid Until Date</th><th>Amount</th><th>Status</th><th>Action</th></tr></thead>
<tbody>
@include('admin.partials.table-skeleton-rows', ['rowCount'=>10,'columnWidths'=>[45,75,85,75,70,70,65,55,45]])
@foreach($proposals as $proposal)
<tr><td>{{ $loop->iteration }}</td><td>{{ $proposal->number() }}</td><td>{{ $proposal->snapshot['buyer']['name'] ?? '—' }}</td><td>{{ $proposal->snapshot['plot']['name'] ?? '—' }}</td><td>{{ $proposal->created_at?->toDateString() }}</td><td>{{ $proposal->valid_until?->toDateString() }}</td><td>{{ $proposal->total_price }}</td><td>{{ ucfirst(\App\Services\Booking\ProposalLifecycle::status($proposal)) }}</td><td class="blue-actions-cell">
@can('print booking proposal')
<a class="btn btn-sm btn-outline-primary" data-blue-action-label="Print proposal" data-blue-action-type="print" target="_blank" rel="noopener" href="{{ route('booking.documents.preview',['proposal',$proposal->id]) }}"><i class="fas fa-print"></i></a>
@endcan
<button type="button" class="btn btn-sm btn-outline-primary bm-proposal-view" data-blue-action-label="View proposal" data-blue-action-type="view" data-url="{{ route('booking.proposals.show',$proposal->id) }}"><i class="fas fa-eye"></i></button>@if(auth()->user()->can('update booking proposal') && $proposal->status==='draft' && !$proposal->converted_booking_id)<button type="button" class="btn btn-sm btn-outline-primary bm-proposal-edit" data-blue-action-label="Edit proposal" data-blue-action-type="edit" data-url="{{ route('booking.proposals.edit',$proposal->id) }}"><i class="fas fa-edit"></i></button>@endif
</td></tr>
@endforeach
</tbody></table></div>
<div class="bm-account-footer bm-account-footer-placeholder"><div class="bm-account-footer-left"><small class="text-muted">Loading records...</small><select disabled aria-label="Rows per page"><option>25</option></select><button type="button" class="btn btn-outline-secondary btn-sm" disabled>Reset filters</button></div><div class="bm-account-pages"><button type="button" class="dv-page-btn" disabled>1</button></div></div>
</div></div></div></div></section>
<div class="modal fade" id="proposal-detail-modal" tabindex="-1" role="dialog" aria-labelledby="proposal-detail-title"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><div class="modal-header"><h5 id="proposal-detail-title" class="modal-title">Proposal Details</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div><div class="modal-body" aria-live="polite"></div><div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Close</button></div></div></div></div>
<div class="modal fade" id="proposal-editor-modal" tabindex="-1" role="dialog" aria-label="Proposal editor" data-backdrop="static"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><div class="modal-header"><h5 class="modal-title">Proposal Editor</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div><div class="modal-body"></div></div></div></div>
</div>
@endsection
@section('js')
<script>
$(function(){
    var $modal=$('#proposal-detail-modal'),$body=$modal.find('.modal-body'),pending=null;
    $(document).on('click','.bm-proposal-view',function(){
        if(pending)pending.abort();
        $body.empty().append($('<p>',{text:'Loading proposal...',role:'status'}));
        $modal.modal('show');
        pending=$.ajax({url:$(this).attr('data-url'),method:'GET',dataType:'html'})
            .done(function(html){$body.html(html);})
            .fail(function(xhr,status){if(status!=='abort')$body.empty().append($('<p>',{'class':'text-danger',text:'Unable to load proposal. Check permissions and try again.'}));});
    });
    $modal.on('submit','.proposal-transition-form',function(e){
        e.preventDefault();
        var $form=$(this);
        if($form.data('saving'))return;
        if(!$.blueUiFeedback||!$.blueValidationFeedback){if($.blueUiFeedback)$.blueUiFeedback.notify('error','Shared confirmation and validation are unavailable. Refresh before continuing.');return;}
        $.blueValidationFeedback.clear($form);
        if(!$.blueUiFeedback.validate($form))return;
        if(!$.blueUiFeedback.available()){ $.blueUiFeedback.notify('error','Confirmation is unavailable. Refresh before continuing.');return; }
        $form.data('saving',true);
        var $submit=$form.find(':submit').prop('disabled',true);
        $form.find('.proposal-transition-error').empty();
        var converting=$form.attr('action').indexOf('/convert')!==-1;
        var action=$form.find('[name=action] option:selected').text().trim();
        var title=converting?'Convert proposal to draft booking?':'Apply proposal action?';
        var detail=converting?'Reserve the currently available plot as a draft booking? No payment receipt or sale posting will be created.':'Apply '+(action||'the selected action').toLowerCase()+' to this proposal?';
        $.blueUiFeedback.confirm({title:title,text:detail,confirmText:converting?'Convert':'Apply action'}).then(function(confirmed){
            if(!confirmed){$form.removeData('saving');$submit.prop('disabled',false);return;}
            $.ajax({url:$form.attr('action'),method:'POST',data:$form.serialize(),dataType:'json'}).done(function(res){
                $modal.modal('hide');$.blueUiFeedback.notify('success',res.message||'Proposal updated.');
                $(document).trigger('bm:account-refresh',[true]);
            }).fail(function(xhr){
                var res=xhr.responseJSON||{},errors=res.errors||{};
                if(Object.keys(errors).length)$.blueValidationFeedback.showErrors($form,errors);
                $form.find('.proposal-transition-error').text(Object.keys(errors).length?'':(xhr.status>=500?'Server error. Refresh and check status before retrying.':res.message||'Action failed.'));
                $.blueUiFeedback.failure($(),xhr,'Unable to complete proposal action.');
            }).always(function(){$form.removeData('saving');$submit.prop('disabled',false);});
        },function(){$form.removeData('saving');$submit.prop('disabled',false);});
    });
    $modal.on('change','[name=action]',function(){
        var revise=$(this).val()==='revise';
        $(this).closest('form').find('.proposal-revision-date').toggle(revise).find('input').prop('disabled',!revise).prop('required',revise);
    });
    $modal.on('hide.bs.modal',function(e){if($body.find('form').data('saving')){e.preventDefault();return;}if(pending)pending.abort();pending=null;$body.empty();});
});
</script>
<script src="{{ asset('js/modern-account-directory.js') }}"></script>
<script src="{{ asset('js/booking-proposal-editor.js') }}?v=7"></script>
@endsection
