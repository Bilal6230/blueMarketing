@extends('admin.layouts.master')

@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<style>
.finance-change-directory{--fvd-directory-height:calc(100dvh - 150px);--voucher-accent:var(--bm-info);--fvd-accent:var(--bm-info);--voucher-tint:var(--bm-panel-tint)}
.finance-change-directory>.content,.finance-change-directory>.content>.container-fluid{display:flex;flex-direction:column;flex:1 1 0;min-height:0}
.finance-change-directory .bm-voucher-table-card{display:flex;flex-direction:column;flex:1 1 0;min-height:0;overflow:hidden}
.finance-change-directory .card-body{display:flex;flex-direction:column;flex:1 1 0;min-height:0;padding:0}
.finance-change-directory .fvd-datatable-wrapper{display:flex;flex-direction:column;flex:1 1 0;min-height:0}
.finance-change-directory .fvd-datatable-scroll{flex:1 1 0;min-height:0;overflow:auto}
.finance-change-directory table thead th{position:sticky;top:0;z-index:2;font-size:var(--fvd-table-heading);background:var(--voucher-tint);border:1.5px solid var(--fvd-table-border)}
.finance-change-directory table tbody td{font-size:var(--fvd-table-font);border:1.5px solid var(--fvd-table-border)}
.finance-change-directory table tbody tr:nth-child(even){background:var(--fvd-table-alt)}
#financeApprovalTable.bm-pending-directory tbody tr:not(.bm-cell-skeleton-row){display:none!important}
/* Shared heading popup owns sorting; hide only DataTables' native indicators. */
#financeApprovalTable thead th.sorting,#financeApprovalTable thead th.sorting_asc,#financeApprovalTable thead th.sorting_desc{background-image:none!important}
#financeApprovalTable thead th.sorting:before,#financeApprovalTable thead th.sorting:after,#financeApprovalTable thead th.sorting_asc:before,#financeApprovalTable thead th.sorting_asc:after,#financeApprovalTable thead th.sorting_desc:before,#financeApprovalTable thead th.sorting_desc:after{display:none!important;content:none!important}
#financeApprovalTable thead .dt-column-order{display:none!important}
</style>
@endpush

@section('content')
    <div class="content-wrapper bm-ui bm-voucher-directory fvd-fit-viewport finance-change-directory">
        <div class="content">
            <div class="container-fluid mt-2">
                <div class="card bm-card bm-voucher-table-card">
                    <div class="card-header bm-panel-heading d-flex justify-content-between align-items-center">
                        <h4 class="mb-0">{{ $title }}</h4>
                    </div>
                    @include('admin.partials.table-export-placeholder')
                    <div class="card-body">
                        <table id="financeApprovalTable" class="table bm-table table-bordered table-hover bm-pending-directory">
                            <thead>
                                <tr>
                                    <th>Request ID</th>
                                    <th>Table</th>
                                    <th>Record ID</th>
                                    <th>Submitted By</th>
                                    <th>Status</th>
                                    <th>Submitted At</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @include('admin.partials.table-skeleton-rows', ['rowCount'=>10,'columnWidths'=>[50,75,55,75,55,75,45]])
                                @foreach($pendingUpdates as $update)
                                    <tr>
                                        <td>{{ $update->id }}</td>
                                        <td>{{ $update->table_name }}</td>
                                        <td>{{ $update->record_id }}</td>
                                        <td>{{ $update->submittedBy->name ?? 'N/A' }}</td>
                                        <td>
                                            <span class="badge badge-warning text-dark">{{ ucfirst($update->status) }}</span>
                                        </td>
                                        <td>{{ optional($update->created_at)->format('Y-m-d H:i') }}</td>
                                        <td>
                                            <button class="btn btn-success btn-sm approve-btn"
                                                data-url="{{ route('approvals.finance.approve', $update->id) }}">
                                                Approve
                                            </button>
                                            <button class="btn btn-danger btn-sm reject-btn"
                                                data-url="{{ route('approvals.finance.reject', $update->id) }}">
                                                Reject
                                            </button>
                                            <button class="btn btn-sm btn-outline-info btn-view-details"
                                                data-payload-id="finance-approval-payload-{{ $update->id }}">
                                                <i class="fas fa-eye"></i> View Details
                                            </button>
                                            <script type="application/json" id="finance-approval-payload-{{ $update->id }}">
                                                {!! json_encode([
                                                    'old' => $update->old_values,
                                                    'new' => $update->new_values,
                                                    'submitted_name' => $update->submittedBy->name ?? 'Unknown User',
                                                ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}
                                            </script>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="modal fade" id="financeApprovalModal" tabindex="-1" aria-labelledby="financeApprovalModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content fvc-modern-modal">
                <div class="modal-header">
                    <h5 class="modal-title" id="financeApprovalModalLabel">
                        <i class="fas fa-exchange-alt me-2"></i> Finance Change Details
                    </h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <table class="table table-bordered table-hover">
                        <thead>
                            <tr>
                                <th>Field</th>
                                <th>Old Value</th>
                                <th>New Value</th>
                            </tr>
                        </thead>
                        <tbody id="financeChangesTableBody"></tbody>
                    </table>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button></div>
            </div>
        </div>
    </div>
@endsection

@section('js')
    <script>
        $(function() {

            var $table=$('#financeApprovalTable');
            $table.find('tbody tr.bm-cell-skeleton-row').remove();
            var approvalTable=$table.DataTable({
                responsive:false,autoWidth:false,pageLength:25,
                dom:'tip',order:[[5,'desc']],columnDefs:[{targets:6,orderable:false,searchable:false}],
                language:{emptyTable:'No finance change approvals found'}
            });
            $table.removeClass('bm-pending-directory');
            $.financeVoucherComponents.attachDataTableHeadingFilters($table,{scroll:true,kinds:['text','choices','text','choices','choices','date','none']});
            $.financeVoucherComponents.attachDataTablePager($table);
            var exportTools=$.blueModernDirectoryTools.mount({table:$table,card:'.finance-change-directory .bm-voucher-table-card',title:'Finance Change Approvals',strictReport:true,
                getRows:function(){return approvalTable.rows({search:'applied',order:'applied',page:'all'}).nodes().toArray().map(function(row){return $(row).children('td').map(function(index){return index===6?'':$.trim($(this).text());}).get();});}
            });
            function enhanceRows(){
                $.blueActionMenu.enhance($table.find('tbody tr').not('.bm-skeleton-row').children('td:last-child').filter(function(){return $(this).children('button').length>0;}));
                if(exportTools)exportTools.refresh();
            }
            $table.on('draw.dt.financeChange',enhanceRows);enhanceRows();

            function liveReady(){
                return !$('.modal.show,.modal:visible,.swal2-container:visible,.fvc-open:visible').length
                    && !$table.find('input:focus,select:focus,textarea:focus').length
                    && !approvalTable.rows().nodes().toArray().some(row=>$(row).find('.approve-btn,.reject-btn').toArray().some(b=>$(b).data('busy')));
            }
            if($.blueModuleSync)$.blueModuleSync.register('legacy-finance-approvals',function(){
                return $.ajax({url:location.href,dataType:'html',cache:false}).done(function(html){
                    if(!liveReady())return;
                    var fresh=new DOMParser().parseFromString(html,'text/html').querySelector('#financeApprovalTable');
                    if(!fresh)return;
                    var $scroll=$table.closest('.fvd-datatable-scroll'),top=$scroll.scrollTop(),left=$scroll.scrollLeft();
                    var page=approvalTable.page();
                    $.blueActionMenu.close();
                    approvalTable.clear().rows.add(Array.from(fresh.querySelectorAll('tbody tr:not(.bm-cell-skeleton-row)'))).draw(false);
                    approvalTable.page(Math.min(page,Math.max(0,approvalTable.page.info().pages-1))).draw('page');
                    $scroll.scrollTop(top).scrollLeft(left);
                });
            },liveReady);
            const csrfToken = '{{ csrf_token() }}';

            function parsePayloadScript(scriptId, fallbackValue) {
                const script = $('#'+$.escapeSelector(scriptId))[0];
                if (!script) {
                    return fallbackValue;
                }

                try {
                    return JSON.parse(script.textContent || '');
                } catch (error) {
                    console.error('Invalid JSON payload:', error);
                    return fallbackValue;
                }
            }

            function normalizeDisplayValue(value) {
                if (value === null || value === undefined || value === '') {
                    return 'N/A';
                }

                if (typeof value === 'object') {
                    return JSON.stringify(value);
                }

                return String(value);
            }

            function showActionPrompt(title, text, action, confirmText, url, $button) {
                if($button.data('busy'))return;
                if(!$.blueUiFeedback||!$.blueUiFeedback.available()){
                    if($.blueUiFeedback)$.blueUiFeedback.notify('error','Confirmation is unavailable. Refresh before continuing.');
                    return;
                }
                var $row=$button.closest('tr');
                if($row.hasClass('child'))$row=$row.prev();
                $button.data('busy',true);
                $row.find('.approve-btn,.reject-btn').prop('disabled',true);
                $.blueUiFeedback.confirm({icon:'question',title:title,text:text,confirmText:confirmText,
                    cancelText:'Cancel',confirmButtonColor:action==='approve'?'#168348':'#bd293b'
                }).then(function(confirmed){
                    if(!confirmed){$button.data('busy',false);$row.find('.approve-btn,.reject-btn').prop('disabled',false);return;}
                    $.ajax({url:url,type:'POST',data:{_token:csrfToken},dataType:'json',headers:{Accept:'application/json'}})
                    .done(function(response){
                        approvalTable.row($row).remove().draw(false);
                        $.blueUiFeedback.notify('success',response.message||'Finance change '+(action==='approve'?'approved':'rejected')+' successfully.');
                    }).fail(function(xhr){
                        $.blueUiFeedback.failure($(),xhr,'Unable to process finance change.');
                    }).always(function(){$button.data('busy',false);$row.find('.approve-btn,.reject-btn').prop('disabled',false);});
                }).catch(function(){$button.data('busy',false);$row.find('.approve-btn,.reject-btn').prop('disabled',false);});
            }

            $(document).on('click', '.approve-btn', function(e) {
                e.preventDefault();
                showActionPrompt('Approve Finance Change?', 'Approve this finance change request?', 'approve',
                    'Yes, Approve', $(this).data('url'),$(this));
            });

            $(document).on('click', '.reject-btn', function(e) {
                e.preventDefault();
                showActionPrompt('Reject Finance Change?', 'Reject this finance change request?', 'reject',
                    'Yes, Reject', $(this).data('url'),$(this));
            });

            $(document).on('click', '.btn-view-details', function() {
                const payload = parsePayloadScript($(this).data('payload-id'), {});
                const newValues = payload.new || {};
                const oldValues = payload.old || {};
                const submittedName = payload.submitted_name || 'Unknown User';
                const $tbody = $('#financeChangesTableBody');

                $tbody.empty();

                if (Object.keys(newValues).length === 1 && String(newValues.is_active) === '0') {
                    const $row = $('<tr></tr>');
                    const $cell = $('<td colspan="3" class="text-center text-danger fw-bold"></td>');
                    $cell.text(`User ${submittedName} has requested to delete the record.`);

                    if (newValues.delete_reason) {
                        $cell.append($('<div class="mt-2"></div>').text(`Reason: ${newValues.delete_reason}`));
                    }

                    $row.append($cell);
                    $tbody.append($row);
                } else {
                    $.each(newValues, function(key, newVal) {
                        const $row = $('<tr></tr>');
                        $row.append($('<td></td>').text(key));
                        $row.append($('<td></td>').text(normalizeDisplayValue(oldValues[key])));
                        $row.append($('<td class="text-primary fw-semibold"></td>').text(normalizeDisplayValue(newVal)));
                        $tbody.append($row);
                    });
                }

                $('#financeApprovalModal').modal('show');
            });
        });
    </script>
@endsection
