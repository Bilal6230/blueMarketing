@extends('admin.layouts.master')
@section('content')
<link rel="stylesheet" href="{{ asset('css/finance-report-modern.css') }}?v=3">
    <div class="content-wrapper fvr-report bm-voucher-directory">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1 class="m-0">{{ $title }}</h1>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Dashboard</a></li>
                            <li class="breadcrumb-item active">{{ $title }}</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>
        @if(\App\Services\Finance\FinanceWorkflowAccess::selected())<div class="alert alert-info mb-1">New finance postings only. Historical balances are pending reconciliation.</div>@endif
        <section class="fvr-card bm-voucher-table-card">
          <div class="fvr-toolbar"><div class="fvr-buttons" id="cashBookExports"></div>
            <div class="fvr-controls"><label for="fundingAccount">Account</label><select id="fundingAccount" data-report-project="{{ $reportProject }}" data-report-kind="{{ $bankBook ? 'bank' : 'cash' }}" class="form-control form-control-sm" style="width:auto"><option value="">All accounts</option>@foreach($fundingAccounts as $account)<option value="{{ $account->account_mapping_id }}" @selected((string)($reportFilters['funding_account_id']??'')===(string)$account->account_mapping_id)>{{ $account->display_title }}</option>@endforeach</select></div></div>
          <input type="hidden" id="startdate" value="{{ $reportFilters['start_date']??'' }}"><input type="hidden" id="enddate" value="{{ $reportFilters['end_date']??'' }}">
          <div id="fundingReportRange" class="small text-muted px-3" aria-live="polite">@if(!empty($reportFilters['start_date'])){{ $reportFilters['start_date'] }} – {{ $reportFilters['end_date'] }}@endif</div>
          <div class="fvr-table-viewport">
                                <table id="your-datatable-id" class="table table-striped table-bordered "
                                    style="width:100%">

                                    <thead>
                                        <tr>
                                            <th>ID</th>
                                            <th>Voucher Number</th>
                                            <th>Date <button type="button" class="fvd-column-trigger btn btn-sm" id="cashBookDateFilter" aria-label="Filter date"><i class="fas fa-caret-down"></i></button></th>
                                            <th>Voucher Type</th>
                                            <th>Accountant</th>
                                            <th>Funding Account</th>
                                            <th>Counter Account</th>
                                            <th style="width: 5px">Ref</th>
                                            <th>Detail</th>
                                            <th>Debit</th>
                                            <th>Credit</th>
                                            <th>Balance</th>

                                            <!-- Add more columns based on your data model -->
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <!-- Table body content -->
                                    </tbody>
                                    <tfoot>
                                        <tr id='page'>
                                            <th colspan="9" style="text-align:right; color:red">Page:</th>
                                            <th></th>
                                            <th></th>
                                            <th></th>
                                        </tr>
                                    </tfoot>
                                </table>
          </div>
        </section>
    </div>
    <div class="modal fade" id="fundingBookDetails" tabindex="-1" role="dialog" aria-labelledby="fundingBookDetailTitle" aria-hidden="true">
      <div class="modal-dialog modal-lg"><div class="modal-content"><div class="modal-header"><h5 id="fundingBookDetailTitle" class="modal-title">Voucher allocation</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
      <div class="modal-body"><p id="fundingBookDetailMeta"></p><p id="fundingBookDetailDescription"></p><table class="table table-sm"><thead><tr><th>Account</th><th>Debit</th><th>Credit</th></tr></thead><tbody id="fundingBookAllocation"></tbody></table><p class="text-muted">Active ledger posting. Historical approval status is not inferred.</p></div>
      <div class="modal-footer"><a id="fundingBookOriginal" class="btn btn-outline-primary d-none" target="_blank" rel="noopener">Open original voucher</a><button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button></div></div></div>
    </div>
@endsection

@section('js')
    <script>
        $(document).ready(function () {

            $.financeVoucherFeedback.bindTableSkeleton('#your-datatable-id');
            var openingBalance = '0.00', closingBalance = '0.00';
            var table = $('#your-datatable-id').DataTable({
                ordering:false,
                ajax: {
                    url: "{{ route('fetch-data-url') }}",
                    type: "POST",
                    dataSrc: function(result) {
                        openingBalance = result.opening_balance || '0.00';
                        closingBalance = result.closing_balance || '0.00';
                        return result.data || [];
                    },
                    data: function (d) {
                        d._token = "{{ csrf_token() }}";
                        d.{{ $bankBook ? 'bank_book' : 'cash_book' }} = 1;
                        d.funding_account_id = $('#fundingAccount').val();
                        d.start_date = $('#startdate').val();
                        d.end_date = $('#enddate').val();
                    }
                },
                columns: [{
                    data: 'id',
                    name: 'id',
                    orderable: false
                },
                {
                    data: 'display_voucher_number',
                    name: 'display_voucher_number',
                    render: function(value, type) {
                        if (type !== 'display') return value;
                        return $('<button>', {type:'button',class:'btn btn-link btn-sm p-0 funding-book-detail'}).text(value || 'View').prop('outerHTML');
                    },
                    orderable: false
                },
                {
                    data: 'date',
                    name: 'date',
                    orderable: false
                },
                {
                    data: 'type',
                    name: 'type',
                    orderable: false
                },
                {
                    data: 'accountent_name',
                    name: 'accountent_name',
                    orderable: false
                },
                {
                    data: 'subhead_account_name',
                    name: 'project_head_subheads.subheadAccounting.name',
                    orderable: false
                },
                {
                    data: 'counter_account',
                    name: 'counter_account',
                    defaultContent: '',
                    render: $.fn.dataTable.render.text(),
                    orderable: false
                },
                {
                    data: 'reference',
                    name: 'reference',
                    orderable: false
                },
                {
                    data: 'detail',
                    name: 'detail',
                    orderable: false
                },
                {
                    data: 'debit',
                    name: 'debit',
                    orderable: false
                },
                {
                    data: 'credit',
                    name: 'credit',
                    orderable: false
                },
                {
                    data: 'balance_amount',
                    name: 'balance_amount',
                    defaultContent: '0.00'
                },
                    // Add more columns based on your data model
                ],
                createdRow: function (row, data, dataIndex) {
                    // Handle the text color change for 'head_account_name' column
                    changeColumnTextColor(row, data, 'debit', 'green');
                    changeColumnTextColor(row, data, 'credit', 'red');
                    changeColumnTextColor(row, data, 'balance_amount', 'red');
                },
                dom: 'Brtip', // Enable Buttons
                buttons: [{
                    extend: 'copy',
                    text: 'Copy',
                    className: 'btn btn-info-light'
                },
                {
                    extend: 'csv',
                    text: 'CSV',
                    className: 'btn btn-primary-light'
                },
                {
                    extend: 'excel',
                    text: 'Excel',
                    className: 'btn btn-success-light'
                },
                {
                    extend: 'pdf',
                    text: 'PDF',
                    className: 'btn btn-danger-light'
                },
                {
                    extend: 'print',
                    text: 'Print me!',
                    className: 'btn btn-info'
                },
                {
                    extend: 'pageLength',
                    className: 'btn btn-info'
                },
                {
                    extend: 'colvis',
                    className: 'btn btn-info'
                },
                ],
                columnDefs: [
                    // { targets: [3, 4], visible: false } // Indexes of columns to hide (0-indexed)
                ],
                initComplete: function () {
                    $.financeVoucherComponents.attachDataTableHeadingFilters($('#your-datatable-id'),{kinds:['none','text','none','choices','choices','choices','choices','text','text','text','text','none']});
                    // Running balances depend on original ledger order; disable reordering here.
                    ($('#your-datatable-id').data('fvc-heading-filters')||[]).forEach(function(item){item.filter.$sort.hide();});
                    var $buttons=$('#your-datatable-id_wrapper .dt-buttons');$buttons.appendTo('#cashBookExports');
                    $.financeVoucherComponents.attachDataTablePager('#your-datatable-id');
                    var widget=$.financeVoucherComponents.createFilter({kind:'heading'});widget.setTitle('Date Filter');widget.$sort.hide();
                    function dates(){widget.dates({from:$('#startdate').val(),to:$('#enddate').val()},function(key,value){
                      var $field=$(key==='from'?'#startdate':'#enddate'),old=$field.val();$field.val(value);
                      if($('#startdate').val()&&$('#enddate').val()&&$('#startdate').val()>$('#enddate').val()){$field.val(old);$.blueUiFeedback.notify('warning','Start date cannot be after end date.');dates();return;}
                      $field.trigger('change');
                    });}
                    $('#cashBookDateFilter').on('click',function(e){e.stopPropagation();dates();widget.position($(this));});
                    widget.$clear.on('click',function(){$('#startdate,#enddate').val('');$('#startdate').trigger('change');dates();});
                    $(document).on('click.cashBookDate',function(e){if(!$(e.target).closest('#cashBookDateFilter,.fvc-filter-popover').length)widget.close();});
                },
                footerCallback: function (row, data, start, end, display) {
                    var api = this.api();

                    // Calculate the sum of the "debit" column for the current page
                    var amountInSumPage = api.column(9, {
                        page: 'current'
                    }).data().reduce(function (acc, value) {
                        return acc + (Number(value) || 0);
                    }, 0);

                    // Calculate the sum of the "credit" column for the current page
                    var amountOutSumPage = api.column(10, {
                        page: 'current'
                    }).data().reduce(function (acc, value) {
                        return acc + (Number(value) || 0);
                    }, 0);

                    // Calculate the sum of the "debit" column for all pages
                    var amountInSumAll = api.column(9, {
                        search: 'applied'
                    }).data().reduce(function (acc, value) {
                        return acc + (Number(value) || 0);
                    }, 0);

                    // Calculate the sum of the "credit" column for all pages
                    var amountOutSumAll = api.column(10, {
                        search: 'applied'
                    }).data().reduce(function (acc, value) {
                        return acc + (Number(value) || 0);
                    }, 0);


                    // Set the sum in the footer
                    $(api.column(9, {
                        page: 'current'
                    }).footer()).html('Cash in: ' + amountInSumPage.toFixed(2));
                    $(api.column(10, {
                        page: 'current'
                    }).footer()).html('Cash out: ' + amountOutSumPage.toFixed(2));
                    $(api.column(11).footer()).text('Opening: ' + openingBalance + ' | Closing: ' + closingBalance);
                }
            });

            $('#your-datatable-id').on('click', '.funding-book-detail', function() {
                var row=table.row($(this).closest('tr')).data();
                if(!row)return;
                $('#fundingBookDetailTitle').text(row.display_voucher_number || 'Voucher allocation');
                $('#fundingBookDetailMeta').text([row.date,row.type,row.subhead_account_name,row.reference].filter(Boolean).join(' | '));
                $('#fundingBookDetailDescription').text(row.detail || '');
                var $body=$('#fundingBookAllocation').empty();
                (row.allocation||[]).forEach(function(leg){
                    $('<tr>').append($('<td>').text(leg.account),$('<td>').text(leg.debit),$('<td>').text(leg.credit)).appendTo($body);
                });
                $('#fundingBookOriginal').attr('href',row.original_url || '#').toggleClass('d-none',!row.original_url);
                $('#fundingBookDetails').modal('show');
            });
            $('#startdate, #enddate, #fundingAccount').on('change', function () {
                if($('#startdate').val()&&$('#enddate').val()&&$('#startdate').val()>$('#enddate').val()){$.blueUiFeedback.notify('warning','Start date cannot be after end date.');return;}
                $('#fundingReportRange').text([$('#startdate').val(),$('#enddate').val()].filter(Boolean).join(' – '));
                table.ajax.reload();
            });
        });

        // Function to change text color of a specific column by name
        function changeColumnTextColor(row, data, columnName, color) {
            var columnIndex = getColumnIndex(columnName);

            if (columnIndex !== null) {
                $('td', row).eq(columnIndex).css('color', color);
            }
        }

        // Function to get the column index by name
        function getColumnIndex(columnName) {
            var table = $('#your-datatable-id').DataTable();
            var columnIndex = null;

            $.each(table.settings().init().columns, function (index, column) {
                if (column.name === columnName) {
                    columnIndex = index;
                    return false; // Break the loop
                }
            });

            return columnIndex;
        }
    </script>
@endsection
