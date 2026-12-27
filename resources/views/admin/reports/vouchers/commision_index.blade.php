@extends('admin.layouts.master')

@section('content')
@php($registerSkeletonWidths = [40, 72, 68, 70, 84, 66, 62, 54])
<style>
/* CV retains its existing blue identity while sharing CR/DR density. */
.cv-directory{--voucher-accent:#087cfa;--voucher-tint:#e7efff}
.cv-directory .cv-shell{background:transparent!important;box-shadow:none!important}
.cv-directory .cv-shell>.card-header{background:#007bff!important;color:#fff!important;border-bottom:2px solid #087cfa;padding:12px 15px}
.cv-directory .cv-shell>.card-header h4{font-size:19px;font-weight:700;margin:0}
.cv-directory .cv-shell>.card-body{padding:10px 0}
.cv-directory #filtersSection .row{row-gap:8px;align-items:end}
.cv-directory #filtersSection .col-md-3{margin:0}
.cv-directory #filtersSection label{font-size:12px;font-weight:700;margin-bottom:3px}
.cv-directory #filtersSection .btn-sm{font-size:12px}
.cv-directory .bm-voucher-table-card{overflow:hidden;padding:8px}
.cv-directory #journalTable{width:100%!important;margin:0}
.cv-directory #journalTable thead th{background:#e7efff!important;border-bottom:2px solid #087cfa!important;color:#21334e!important;font-size:12px}
.cv-directory .dataTables_wrapper .row{margin-left:0;margin-right:0}
.cv-directory .dataTables_wrapper .dataTables_info,.cv-directory .dataTables_wrapper .dataTables_paginate{padding:8px 0;font-size:12px}
.cv-directory .blue-actions-toggle{color:#087cfa}
</style>
    <div class="content-wrapper bm-ui bm-voucher-directory cv-directory" style="--voucher-accent:#087cfa;--voucher-tint:#e7efff">
        <div class="content">
            <div class="container-fluid mt-1">
                <div class="card shadow-sm border-0 cv-shell">
                    <div class="card-header bg-primary text-white d-flex justify-content-between align-items-center">
                        <div><h4 class="mb-0">{{ $title }}</h4><small>Selected project records · Commission voucher register</small></div>
                        <x-finance.voucher-directory-actions :approvals="true">
                            @can('finance cv create')
                            <a href="{{ route('commision.voucher.create',['embed'=>1]) }}" class="btn btn-primary btn-sm cv-open-editor"><i class="fas fa-plus mr-1"></i> New voucher</a>
                            @endcan
                        </x-finance.voucher-directory-actions>
                    </div>
                    <div class="card-body">


                        <!-- Table -->
                        <x-finance.voucher-table-card class="mb-3">
                        @include('admin.partials.table-export-placeholder')
                        <div id="cv-list-error" class="alert alert-warning d-none" role="alert" aria-live="polite"></div>
                        <table id="journalTable" class="table table-bordered" data-skeleton-widths='@json($registerSkeletonWidths)'>
                            <thead class="bg-primary text-white">
                                <tr>
                                    <th>ID</th>
                                    <th>Voucher Number</th>
                                    <th>Reference</th>
                                    <th>Date</th>
                                    <th>Description</th>
                                    <th>Amount</th>
                                    <th>Status</th>
                                    {{-- Keep the table schema stable for read-only and print-only users.
                                         Action buttons remain gated in actions.blade.php. --}}
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @include('admin.partials.table-skeleton-rows', ['columnWidths' => $registerSkeletonWidths])
                            </tbody>
                        </table>
                        </x-finance.voucher-table-card>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('modal')
    <div class="modal fade fvc-modern-modal fvc-modal-blue" id="cvEditorModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered" style="max-width:min(1180px,96vw);width:96vw">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title">Commission Voucher</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
                <div class="modal-body p-0"><iframe id="cvEditorFrame" title="Commission voucher editor" style="width:100%;height:76vh;border:0" src="about:blank"></iframe></div>
            </div>
        </div>
    </div>
    {{-- Reversal is a lifecycle write: keep the request key and the original
         DELETE route, but put the form fields inside the modal body. --}}
    <div class="modal fade fvc-modern-modal fvc-modal-blue" id="deleteModal"
         tabindex="-1" aria-labelledby="deleteModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteModalLabel">Reverse Commission Voucher</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form id="deleteForm" method="POST" novalidate>
                    @csrf
                    @method('DELETE')
                    <input type="hidden" name="operation" value="">
                    <input type="hidden" name="reverse" value="0">
                    <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
                    <div class="modal-body">
                        <div id="cv-delete-error" class="alert alert-danger d-none" role="alert"></div>
                        <p id="cv-delete-description" class="text-muted mb-3">
                            Reverse this posted Commission Voucher? Its original accounting
                            entries will remain in history.
                        </p>
                        <div class="cv-reversal-fields">
                        <div class="form-group">
                            <label for="reversalDate" class="font-weight-bold">Reversal date *</label>
                            <input id="reversalDate" type="date" name="effective_date"
                                   class="form-control" value="{{ old('effective_date', now()->toDateString()) }}" required>
                        </div>
                        <div class="form-group mb-0">
                            <label for="reversalReason" class="font-weight-bold">Reason *</label>
                            <textarea id="reversalReason" name="reason" rows="3"
                                      class="form-control" maxlength="200" required
                                      placeholder="Explain why this voucher is being reversed">{{ old('reason') }}</textarea>
                        </div>
                        </div>
                    </div>
                    <div class="modal-footer d-flex justify-content-end">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger btn-sm">Reverse voucher</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection

@section('js')
<script src="{{ asset('js/commission-action-feedback.js') }}?v=2"></script>
    <script>
        let isDateChanged = false;
        $(document).on('click.cvEditor','.cv-open-editor, #journalTable a[href*="/commision-vouchers/"][href*="/edit"]',function(e){
            e.preventDefault();
            var url=$(this).attr('href');
            if(!/[?&]embed=1(?:&|$)/.test(url))url+=(url.indexOf('?')>=0?'&':'?')+'embed=1';
            $('#cvEditorFrame').attr('src',url);
            $('#cvEditorModal').modal('show');
        });
        $('#cvEditorModal').on('hidden.bs.modal',function(){$('#cvEditorFrame').attr('src','about:blank');});
        $(document).on('finance:commission-saved.cvEditor',function(e,response){
            $('#cvEditorModal').modal('hide');
            $.cvActionFeedback.show('success',response.message||'Commission voucher saved.');
            if($.fn.DataTable.isDataTable('#journalTable'))$('#journalTable').DataTable().ajax.reload(null,false);
        });

        $(document).ready(function() {
            // Bind before the very first AJAX request so initial loading and
            // subsequent column-filter reloads share the same table skeleton.
            if ($.financeVoucherFeedback) {
                $.financeVoucherFeedback.bindTableSkeleton('#journalTable');
            }
            renderDataTable();

        });
        // Direct posting is available independently of Edit; central approvals are excluded by the server.
        let cvPosting=false;
        $(document).on('click.cvApprove','.cv-approve-draft',function(e){
            e.preventDefault();
            if(cvPosting)return;
            const url=$(this).attr('data-url');
            if(!url)return;
            cvPosting=true;
            $.blueUiFeedback.confirm({title:'Approve Commission Voucher?',text:'Approve the saved draft and activate its balanced ledger entries?',confirmText:'Approve and Post'}).then(function(ok){
                if(!ok)return;
                const key=window.crypto && window.crypto.randomUUID ? window.crypto.randomUUID() : 'cv-'+Date.now()+'-'+Math.random().toString(36).slice(2);
                return $.ajax({url:url,type:'POST',data:{_token:@json(csrf_token()),request_key:key},headers:{Accept:'application/json'},dataType:'json'})
                    .then(function(response){$.cvActionFeedback.show('success',response.message);$('#journalTable').DataTable().ajax.reload(null,false);},function(xhr){$.cvActionFeedback.server(xhr,$('#journalTable'), 'Commission voucher could not be posted.');});
            }).catch(function(){$.cvActionFeedback.show('error','Commission approval could not be completed.');})
              .finally(function(){cvPosting=false;});
        });
        // Draft deletion and posted reversal share a modal, not a lifecycle action.
        $(document).on('click.cvLifecycle', '.cv-directory .delete-btn, .blue-actions-source .delete-btn[data-operation]', function(e) {
            e.preventDefault();
            var operation=$(this).attr('data-operation');
            if(operation!=='delete_draft' && operation!=='reverse')return;
            var draft=operation==='delete_draft', $form=$('#deleteForm');
            if($form.data('fvc-busy'))return;
            var url=@json(route('commision.voucher.delete', ':id')).replace(':id', $(this).data('id'));
            $form.attr('action',url);
            $form.find('[name=operation]').val(operation);
            $form.find('[name=reverse]').val(draft?'0':'1');
            $form.find('[name=request_key]').val(window.crypto && window.crypto.randomUUID ? window.crypto.randomUUID() : 'cv-'+Date.now()+'-'+Math.random().toString(36).slice(2));
            $form.find('[name=reason]').val('');
            $('#reversalDate').val(@json(now()->toDateString()));
            $form.find('.cv-reversal-fields').toggle(!draft).find(':input').prop('disabled',draft).prop('required',!draft);
            $('#deleteModalLabel').text(draft?'Delete Draft Commission Voucher':'Reverse Commission Voucher');
            $('#cv-delete-description').text(draft?'Delete this unposted draft? Its pending commission reservation will be released.':'Reverse this posted Commission Voucher? Its original accounting entries will remain in history.');
            $form.find(':submit').text(draft?'Delete draft':'Reverse voucher');
            $('#cv-delete-error').addClass('d-none').text('');
            $('#deleteModal').modal('show');
        });
        $('#deleteForm').on('submit.cvLifecycle',function(e){
            e.preventDefault();
            var $form=$(this),$button=$form.find(':submit'),$error=$('#cv-delete-error');
            if($form.data('fvc-busy')||!$form.attr('action'))return;
            if(!$.blueUiFeedback.validate($form))return;
            $form.data('fvc-busy',true);$button.prop('disabled',true);
            $error.addClass('d-none').text('');
            $.cvActionFeedback.confirm($form.find('[name=operation]').val()==='delete_draft'?'Delete draft?':'Reverse voucher?').then(function(ok){
            if(!ok){$form.data('fvc-busy',false);$button.prop('disabled',false);return;}
            $.cvActionFeedback.loading();
            $.ajax({url:$form.attr('action'),type:'POST',data:$form.serialize(),dataType:'json',headers:{Accept:'application/json'}})
            .done(function(response){
                if(!response||response.status!=='success'){
                    $.cvActionFeedback.show('error','Voucher operation was not confirmed.');return;
                }
                $form.data('fvc-busy',false);
                $('#deleteModal').modal('hide');
                $.cvActionFeedback.show('success',response.message);
                $('#journalTable').DataTable().ajax.reload(null,false);
            }).fail(function(xhr){
                var payload=xhr.responseJSON||{},message=payload.message;
                if(!message)message=xhr.status===403?'You do not have permission for this action.':xhr.status===419?'Session expired. Refresh and sign in again.':'Voucher operation failed. Please retry.';
                $error.text(message).removeClass('d-none');$.cvActionFeedback.server(xhr,$form,message);
            }).always(function(){$form.data('fvc-busy',false);$button.prop('disabled',false);});
            },function(){$form.data('fvc-busy',false);$button.prop('disabled',false);});
        });
        $('#deleteModal').on('hide.bs.modal.cvLifecycle',function(e){if($('#deleteForm').data('fvc-busy'))e.preventDefault();});

        function renderDataTable() {
            $('#cv-list-error').addClass('d-none').text('');
            const filter_voucher_number = $('#filter_voucher_number').val();
            const filter_amount = $('#filter_amount').val();
            const filter_reference = $('#filter_reference').val();
            const filter_date = $('#filter_date').val();

            // Preserve the shared column-filter adapter and pagination DOM.
            // Reinitialize only once; subsequent filter changes reload existing AJAX data.
            if ($.blueActionMenu) $.blueActionMenu.close();
            if ($.fn.DataTable.isDataTable('#journalTable')) {
                $('#journalTable').DataTable().ajax.reload(null,true);
                return;
            }

            // Initialize DataTable with AJAX
            var $table=$('#journalTable');
            $table.find('tbody .bm-cell-skeleton-row').remove();
            var api=$table.DataTable({
                processing: false,
                dom: 'rt<"cv-footer"ip>',
                serverSide: true,
                autoWidth: false,
                pageLength:25,
                lengthMenu:[[10,25,50,100],[10,25,50,100]],
                drawCallback:function(){
                    if ($.blueVoucherRegisterActions && $.blueVoucherRegisterActions.enhance) {
                        $.blueVoucherRegisterActions.enhance($('#journalTable'));
                    }
                },
                ajax: {
                    url: '{{ route('commision.voucher.index') }}', // Route to get data
                    type: 'GET',
                    data: function(d) {
                        d.filter_voucher_number = $('#filter_voucher_number').val();
                        d.filter_amount = $('#filter_amount').val();
                        d.filter_reference = $('#filter_reference').val();
                        if ($.financeVoucherDataColumns) {
                            const columnState = $.financeVoucherDataColumns.values('#journalTable');
                            d.fvd_column_filters = columnState.filters;
                            d.fvd_date_from = columnState.dates.from;
                            d.fvd_date_to = columnState.dates.to;
                            d.fvd_sort_column = columnState.sort;
                            d.fvd_sort_direction = columnState.direction;
                        }
                        if (isDateChanged) {
                            d.filter_date = $('#filter_date').val(); // Use current date filter
                        }
                    },
                    dataSrc: 'data',
                    error: function(xhr) {
                        if(xhr.statusText==='abort')return;
                        $.financeVoucherFeedback.tableSkeleton($table,false);
                        // DataTables owns the processing indicator; on failed
                        // requests explain the failure without leaking response
                        // payloads or leaving a spinner blocking the directory.
                        $('#journalTable_processing, #journalTable_wrapper .dataTables_processing').hide();
                        var message = xhr.status === 403 ? 'You do not have access to this voucher register.'
                            : xhr.status === 419 ? 'Session expired. Refresh the page and sign in again.'
                            : 'Commission vouchers could not be loaded. Please retry.';
                        $('#cv-list-error').text(message).removeClass('d-none');
                    }
                },
                columns: [{
                        data: 'id'
                    },
                    {
                        data: 'voucher_number', render: $.fn.dataTable.render.text()
                    },
                    {
                        data: 'reference', render: $.fn.dataTable.render.text()
                    },
                    {
                        data: 'date', render: $.fn.dataTable.render.text()
                    },
                    {
                        data: 'description', render: $.fn.dataTable.render.text()
                    },
                    {
                        data: 'total_debit'
                    },
                    {
                        data: 'approval_status',
                        render: $.fn.dataTable.render.text()
                    },
                    {
                        data: 'actions'
                    } // Action column for edit, delete, and print
                ]
            });
            $.blueModernDirectoryTools.mountServerTable({
                table:$table,api:api,card:$table.closest('.bm-voucher-table-card'),title:@json($title),
                readRow:function(row){return [row.id,row.voucher_number,row.reference,row.date,row.description,row.total_debit,row.approval_status];}
            });
        }
    </script>
@endsection
