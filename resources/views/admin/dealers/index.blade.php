@extends('admin.layouts.master')
@section('title','Dealer Definition')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/dealer-history.css') }}?v=2">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}?v=2">
<style>
.bm-dealer-directory .content-header .row{align-items:center}
.bm-dealer-directory .bm-account-table thead th{position:sticky;top:0;z-index:2}
.bm-dealer-directory .dealer-form .ts-wrapper{width:100%;padding:0!important;border:0!important;background:transparent!important;box-shadow:none!important;height:auto!important}
.bm-dealer-directory .dealer-form .ts-wrapper .ts-control{min-height:40px;border:1px solid #b8cbe0;border-radius:6px;padding:8px 12px;font-size:14px}
.bm-dealer-directory .dealer-form .ts-wrapper .ts-control input{border:0!important;box-shadow:none!important;padding:0!important;min-height:0!important;height:auto!important;background:transparent!important}
.bm-dealer-directory .dealer-form .ts-wrapper.disabled .ts-control{background:#e9ecef;opacity:1}
.bm-dealer-directory .dealer-form .ts-wrapper.focus .ts-control{border-color:#80bdff;box-shadow:0 0 0 .15rem rgba(0,123,255,.15)}
.bm-dealer-directory .dealer-form .ts-dropdown{font-size:14px;z-index:1060}
.bm-dealer-directory .dealer-form select.tomselected{position:absolute!important;clip:rect(0,0,0,0)!important;width:1px!important;height:1px!important;padding:0!important;border:0!important;overflow:hidden!important}
.bm-dealer-directory .bm-dealer-editor .modal-dialog{
    width:min(1140px,calc(100% - 32px))!important;
    max-width:1140px!important;
    margin:16px auto!important;
    min-height:calc(100% - 32px);
}
.bm-dealer-directory .bm-dealer-editor .modal-content{max-height:calc(100dvh - 32px)}
.bm-dealer-directory .bm-dealer-editor .dealer-form{display:flex;flex-direction:column;min-height:0;max-height:calc(100dvh - 38px)}
.bm-dealer-directory .bm-dealer-editor .modal-header,
.bm-dealer-directory .bm-dealer-editor .modal-footer{flex:0 0 auto}
.bm-dealer-directory .bm-dealer-editor .modal-body{flex:1 1 auto;min-height:0;max-height:none;overflow:auto;padding:14px 18px}
.bm-dealer-directory .bm-dealer-editor .bm-dealer-fields>.form-group{min-width:0;margin-bottom:10px}
.bm-dealer-directory .bm-dealer-editor .form-group label{margin-bottom:4px}
.bm-dealer-directory .bm-dealer-editor textarea.form-control{min-height:54px!important;resize:vertical}
.bm-dealer-directory .bm-dealer-editor .form-control-file{width:100%;max-width:100%;font-size:13px}
@media(max-width:575px){
    .bm-dealer-directory .bm-dealer-editor .modal-dialog{width:calc(100% - 16px)!important;margin:8px auto!important;min-height:calc(100% - 16px)}
    .bm-dealer-directory .bm-dealer-editor .modal-content,.bm-dealer-directory .bm-dealer-editor .dealer-form{max-height:calc(100dvh - 20px)}
}
.bm-dealer-directory #dealer-history-modal .modal-dialog{width:min(1280px,calc(100% - 32px))!important;max-width:1280px!important;margin:16px auto!important;min-height:calc(100% - 32px)}
.bm-dealer-directory #dealer-history-modal .modal-content{height:min(760px,calc(100dvh - 32px));max-height:calc(100dvh - 32px);display:flex;flex-direction:column}
.bm-dealer-directory #dealer-history-modal .modal-body{display:flex;flex-direction:column;flex:1 1 0%;min-height:0;max-height:none;overflow:hidden;padding:12px 16px}
.bm-dealer-directory #dealer-history-modal .modal-header,.bm-dealer-directory #dealer-history-modal .modal-footer{flex:0 0 auto}
.bm-dealer-directory #dealer-history-modal .bm-history-heading h5{font-size:17px;font-weight:750;color:#173a75}
.bm-dealer-directory #dealer-history-modal .bm-history-card{margin-top:12px;border-top:3px solid #2563eb!important}
.bm-dealer-directory #dealer-history-modal .bm-history-table{flex:1 1 0%;min-height:0;max-height:none;overflow:auto}
.bm-dealer-directory #dealer-history-modal .bm-history-table th{position:sticky;top:0;z-index:1}
.bm-dealer-directory #dealer-history-modal .bm-history-card .card-body{font-size:14px}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts bm-dealer-directory" data-account-kind="dealer">
<div class="content-header"><div class="container-fluid"><div class="row mb-2">
<div class="col-sm-6"><h1 class="m-0">Dealer Definition</h1></div>
<div class="col-sm-6 d-flex justify-content-end align-items-center">
@if($mayCreate)<button type="button" class="btn btn-sm btn-primary bm-account-new" data-toggle="modal" data-target="#dealer-add"><i class="fas fa-plus mr-1"></i> Add Dealer</button>@else<small class="text-muted">View access — Add requires create dealer and dealer link permissions.</small>@endif
</div></div></div></div>
<section class="content"><div class="container-fluid"><div class="row"><div class="col-12"><div class="card bm-account-card">
<div class="bm-modern-export-toolbar bm-export-placeholder" aria-label="Table exports loading">
@foreach(['Copy','CSV','Excel','PDF','Print','Column Visibility'] as $label)<button type="button" class="bm-modern-export-btn" disabled>{{ $label }}</button>@endforeach
</div>
<div class="card-body table-responsive bm-account-table-wrap"><table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
<thead><tr>@foreach(['Dealer ID','Dealer Name / Agency','Phone','Permanent Account','CRM Account','Status','Action'] as $label)<th>{{ $label }}</th>@endforeach</tr></thead>
<tbody>@for($i=0;$i<6;$i++)<tr class="bm-cell-skeleton-row" aria-hidden="true">@for($j=0;$j<7;$j++)<td><span class="bm-cell-skeleton"></span></td>@endfor</tr>@endfor
@foreach($dealers as $dealer)<tr><td>{{ $dealer->code }}</td><td>{{ $dealer->name }}<small class="d-block text-muted">{{ $dealer->agency_name }}</small></td><td>{{ $dealer->phone }}</td><td>{{ $dealer->account?->subheadAccounting?->name ?? 'Unavailable' }}</td><td>{{ $dealer->lead?->first_name }} {{ $dealer->lead?->last_name }} (#{{ $dealer->lead_id }})</td>
<td><span class="badge {{ $dealer->is_active?'badge-success':'badge-secondary' }}">{{ $dealer->is_active?'Active':'Inactive' }}</span></td>
<td class="blue-actions-cell"><button type="button" class="btn btn-sm btn-outline-primary" data-toggle="modal" data-target="#dealer-view-{{ $dealer->id }}">View</button>
@can('read accounting')<button type="button" class="btn btn-sm btn-outline-secondary dealer-history" data-url="{{ route('dealers.history',$dealer->id) }}">History</button>@endcan
@can('update dealer')<button class="btn btn-sm btn-outline-primary" data-toggle="modal" data-target="#dealer-edit-{{ $dealer->id }}">Edit</button>@endcan
@can('dealer status')<button type="button" class="btn btn-sm btn-outline-secondary dealer-status" data-url="{{ route('dealers.status',$dealer->id) }}" data-status="{{ $dealer->is_active?0:1 }}">{{ $dealer->is_active?'Deactivate':'Activate' }}</button>@endcan</td></tr>
@endforeach
</tbody></table></div>
<div class="bm-account-footer bm-account-footer-placeholder"><div class="bm-account-footer-left"><small>Loading records...</small><select disabled aria-label="Rows per page"><option>25</option></select><button type="button" class="btn btn-outline-secondary btn-sm" disabled>Reset filters</button></div><div class="bm-account-pages"><button type="button" class="dv-page-btn" disabled>1</button></div></div>
</div></div></div></div></section>
<div id="dealer-modals">
@if($mayCreate) @include('admin.dealers.form',['dealer'=>null,'modalId'=>'dealer-add']) @endif
@foreach($dealers as $dealer)
@can('update dealer') @include('admin.dealers.form',['modalId'=>'dealer-edit-'.$dealer->id]) @endcan
<div class="modal fade" id="dealer-view-{{ $dealer->id }}" tabindex="-1"><div class="modal-dialog modal-lg modal-dialog-scrollable"><div class="modal-content">
<div class="modal-header"><h5>{{ $dealer->code }} — {{ $dealer->name }}</h5><button type="button" class="close" data-dismiss="modal">&times;</button></div><div class="modal-body"><dl class="row">
@foreach(['agency_name'=>'Agency','phone'=>'Phone','whatsapp'=>'WhatsApp','address'=>'Address','cnic'=>'CNIC','ntn_number'=>'NTN','remarks'=>'Remarks'] as $field=>$label)<dt class="col-sm-4">{{ $label }}</dt><dd class="col-sm-8">{{ $dealer->{$field} ?? '—' }}</dd>@endforeach
<dt class="col-sm-4">Permanent Account</dt><dd class="col-sm-8">{{ $dealer->account?->subheadAccounting?->name }}</dd><dt class="col-sm-4">CRM Account</dt><dd class="col-sm-8">#{{ $dealer->lead_id }} {{ $dealer->lead?->first_name }}</dd>
@foreach(['visiting_card'=>'Visiting Card','photograph'=>'Photograph','agreement'=>'Commission Agreement'] as $field=>$label)@if($dealer->{$field})<dt class="col-sm-4">{{ $label }}</dt><dd class="col-sm-8"><a href="{{ route('dealers.document',[$dealer->id,$field]) }}">Download</a></dd>@endif @endforeach
</dl></div><div class="modal-footer"><button class="btn btn-secondary" data-dismiss="modal">Close</button></div></div></div></div>
@endforeach

</div>
@can('read accounting')
<div class="modal fade bm-account-finance-modal" id="dealer-history-modal" tabindex="-1" role="dialog" aria-labelledby="dealer-history-title"><div class="modal-dialog modal-dialog-centered" role="document"><div class="modal-content"><div class="modal-header"><h5 class="modal-title" id="dealer-history-title">Dealer History</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div><div class="modal-body" aria-live="polite"></div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button></div></div></div></div>
@endcan
</div>
@endsection
@push('script')
<script src="{{ asset('js/dealer-history.js') }}?v=1"></script>
<script src="{{ asset('js/modern-account-directory.js') }}?v=dealer2"></script>
<script>
$(function(){
    var $root=$('.bm-dealer-directory'),url=@json(route('dealers.options'));
    function notify(message,error){$.blueUiFeedback.notify(error?'error':'success',message);}
    var historyRequest=null,historySequence=0;
    var $history=$root.find('#dealer-history-modal');
    function loadHistory(url){
        var sequence=++historySequence,$body=$history.find('.modal-body');
        if($history.data('dealerHistoryCleanup')){$history.data('dealerHistoryCleanup')();$history.removeData('dealerHistoryCleanup');}
        if(historyRequest)historyRequest.abort();
        $body.empty().attr('aria-busy','true');
        var $table=$('<table>',{class:'table bm-account-table'}).append($('<thead>').append($('<tr>').append(['Date','Voucher','Description','Debit','Credit'].map(function(label){return $('<th>',{text:label});}))));
        var $rows=$('<tbody>');
        $rows.append($.blueTableSkeleton.rows({rows:6,columns:5,directory:true}));
        $body.append($table.append($rows));
        historyRequest=$.ajax({url:url,dataType:'html',headers:{'X-Requested-With':'XMLHttpRequest',Accept:'text/html'}})
            .done(function(html){if(sequence===historySequence){$body.html(html);if($.mountDealerHistory)$.mountDealerHistory($history,loadHistory);}})
            .fail(function(xhr,status){if(status!=='abort'&&sequence===historySequence){$body.empty().append($('<div>',{class:'alert alert-danger',text:xhr.responseJSON?.message||'Unable to load dealer history.'}),$('<button>',{type:'button',class:'btn btn-outline-primary btn-sm dealer-history-retry',text:'Retry'}).data('url',url));notify('Unable to load dealer history.',true);}})
            .always(function(){if(sequence===historySequence){$body.attr('aria-busy','false');historyRequest=null;}});
    }
    $root.on('click','.dealer-history',function(){
        $history.modal('show');loadHistory($(this).attr('data-url'));
    });
    $history.on('click','.pagination a,.bm-history-tab',function(e){e.preventDefault();loadHistory($(this).attr('href'));});
    $history.on('submit','.dealer-history-filter',function(e){
        e.preventDefault();loadHistory(this.action+'?'+$(this).serialize());
    });
    $history.on('click','.dealer-history-reset',function(e){e.preventDefault();loadHistory(this.href);});
    $history.on('click','.dealer-history-retry',function(){loadHistory($(this).data('url'));});
    $history.on('hidden.bs.modal',function(){historySequence++;if($history.data('dealerHistoryCleanup')){$history.data('dealerHistoryCleanup')();$history.removeData('dealerHistoryCleanup');}if(historyRequest)historyRequest.abort();historyRequest=null;$(this).find('.modal-body').empty();});
    function init($modal){
        var $form=$modal.find('form.dealer-form');
        if(!$form.length)return;
        $.blueValidationFeedback.clear($form);
        $form.find('[data-dealer-options]').each(function(){
            var $select=$(this),kind=$select.attr('data-dealer-options');
            if(this.tomselect)return;
            if(typeof TomSelect!=='function'){notify('Account search unavailable. Refresh the page.',true);$form.find('[type=submit]').prop('disabled',true);return;}
            new TomSelect(this,{valueField:'value',labelField:'text',searchField:['text'],maxOptions:30,preload:'focus',loadThrottle:300,shouldLoad:function(){return true;},
                load:function(query,callback){$.ajax({url:url,data:{kind:kind,q:query},dataType:'json'}).done(function(r){callback(r.items);}).fail(function(){callback();notify('Unable to load search results.',true);});}});
        });
        sync($form);
    }
    function sync($form){
        var $account=$form.find('[name=account_id]'),existing=$form.find('[name=account_mode]').val()==='existing';
        $account.prop('required',existing);
        if($account.length&&$account[0].tomselect){var c=$account[0].tomselect;if(existing)c.enable();else{c.clear(true);c.disable();}}
        else $account.prop('disabled',!existing);
        var ntn=$form.find('[name=ntn_available]').val()==='1';
        $form.find('[name=ntn_number]').prop('required',ntn).prop('disabled',!ntn);
    }
    $root.on('shown.bs.modal','.modal',function(){init($(this));});
    $root.on('change','[name=account_mode],[name=ntn_available]',function(){sync($(this).closest('form'));});
    var mutationBusy=false;
    function submit($form,options){
        var $button=options.button,original=$button.html(),statusChange=!$form.length;
        if(mutationBusy||$button.prop('disabled'))return;
        if(!statusChange&&!$.blueUiFeedback.validate($form))return;
        mutationBusy=true;$button.prop('disabled',true);
        function finish(){mutationBusy=false;$button.prop('disabled',false).html(original);}
        $.blueUiFeedback.confirm({title:statusChange?'Confirm status change':'Confirm save',
            text:statusChange?'Change this dealer status?':'Save this dealer?',confirmText:statusChange?'Confirm':'Save'}).then(function(confirmed){
            if(!confirmed){finish();return;}
            $button.text('Saving...');
            $.ajax({url:options.url,type:'POST',data:options.data,processData:options.multipart?false:true,contentType:options.multipart?false:'application/x-www-form-urlencoded; charset=UTF-8',dataType:'json',headers:{Accept:'application/json'}})
            .done(function(r){
                if(r.success===false||r.status==='error'){notify(r.message||'Unable to save dealer.',true);return;}
                $form.closest('.modal').modal('hide');notify(r.message||'Saved.',false);
                $(document).trigger('bm:account-refresh',[true]);
            })
            .fail(function(xhr){$.blueUiFeedback.failure($form,xhr,'Unable to save dealer.');})
            .always(finish);
        },finish);
    }
    $root.on('submit','form.dealer-form',function(e){e.preventDefault();var $form=$(this);submit($form,{button:$form.find('[type=submit]'),url:$form.attr('action'),data:new FormData(this),multipart:true});});
    $root.on('click','.dealer-status',function(){var $button=$(this);submit($(),{button:$button,url:$button.attr('data-url'),data:{_token:@json(csrf_token()),_method:'PATCH',is_active:$button.attr('data-status')}});});
    @if($errors->any())
    notify(@json($errors->first()),true);
    @endif
});
</script>
@endpush
