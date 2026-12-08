@extends('admin.layouts.master')
@section('content')

    <div class="content-wrapper bm-ui bm-voucher-directory bm-modern-draft">
        <div class="bm-draft-heading">
            <div><h4>Draft Vouchers</h4><small>Selected project records · Pending draft history</small></div>
            <div class="bm-draft-actions"><button type="button" id="draftResetFilters" class="btn btn-outline-primary btn-sm">Reset filters</button><a href="{{ route('dashboard') }}" class="btn btn-outline-secondary btn-sm">Dashboard</a></div>
        </div>
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        {{-- <span class="{{ $class }}">
                            {{ $title }}
                        </span> --}}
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

        <!-- Main content -->
        <section class="content">
            <div class="container-fluid">
                <div class="row">
                    <div class="col-12 mb-4">
                        <div class="custom_card h-100">
                            <div class="card-body">
                                <div class="mb-3 d-flex align-items-center justify-content-between">
                                    <h5 class="text-lg font-semibold"> {{ $title }}</h5>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12 mb-4">
                        <div class="custom_card h-100">
                            <div class="card-body">
                                <div class="mb-3 d-flex align-items-center justify-content-between">
                                    <h5 class="text-lg font-semibold">Draft Voucher List</h5>
                                </div>
                                @can('finance draft view')
                                    <div class="col-12 mb-4">
                                        <div class="custom_card h-100 shadow-sm">
                                            <div class="card-body">
                                                <div class="d-flex align-items-center justify-content-between mb-3">
                                                    <h5 class="text-lg fw-semibold mb-0">
                                                        <i class="fas fa-file-invoice-dollar me-2 text-info"></i> Draft Voucher
                                                        List
                                                    </h5>
                                                    <button id="toggleFilters" class="btn btn-outline-info btn-sm">
                                                        <i class="fas fa-filter me-1"></i> Filters
                                                    </button>
                                                </div>

                                                <!-- Filter Panel -->
                                                <div id="filtersSection" class="border rounded-3 p-3 mb-4 bg-light"
                                                    style="display: {{ request()->hasAny(['from', 'to', 'head', 'subhead', 'type']) ? 'block' : 'none' }};">

                                                    <form method="GET" action="{{ route('finance.voucher.draft') }}"
                                                        id="filterForm">
                                                        <div class="row g-3 align-items-end">
                                                            <div class="col-md-3">
                                                                <label class="form-label fw-semibold">From Date</label>
                                                                <input type="date" name="from" id="filter_from"
                                                                    class="form-control" value="{{ request('from') }}">
                                                            </div>
                                                            <div class="col-md-3">
                                                                <label class="form-label fw-semibold">To Date</label>
                                                                <input type="date" name="to" id="filter_to"
                                                                    class="form-control" value="{{ request('to') }}">
                                                            </div>
                                                            <div class="col-md-3">
                                                                <label class="form-label fw-semibold">Head Account</label>
                                                                <select name="head[]" id="filter_head" class="form-control tom-select" multiple>
                                                                    @foreach ($headaccounts as $h)
                                                                        <option value="{{ $h->head_accounting_id }}"
                                                                            {{ in_array($h->head_accounting_id, request()->get('head', [])) ? 'selected' : '' }}>
                                                                            {{ $h->headAccounting->name }}
                                                                        </option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                            <div class="col-md-3">
                                                                <label class="form-label fw-semibold">Sub Head Account</label>
                                                                <select name="subhead[]" id="filter_subhead" class="form-control tom-select" multiple>
                                                                    @foreach ($partyaccounts as $s)
                                                                        <option value="{{ $s->subhead_accounting_id }}"
                                                                            {{ in_array($s->subhead_accounting_id, request()->get('subhead', [])) ? 'selected' : '' }}>
                                                                            {{ $s->subheadAccounting->name ?? 'N/A' }}
                                                                        </option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                            <div class="col-md-3">
                                                                <label class="form-label fw-semibold">Min Amount</label>
                                                                <input type="number" step="0.01" min="0"
                                                                    name="amount_min" id="filter_amount_min"
                                                                    class="form-control"
                                                                    value="{{ request('amount_min') }}"
                                                                    placeholder="e.g. 1000">
                                                            </div>

                                                            <div class="col-md-3">
                                                                <label class="form-label fw-semibold">Max Amount</label>
                                                                <input type="number" step="0.01" min="0"
                                                                    name="amount_max" id="filter_amount_max"
                                                                    class="form-control"
                                                                    value="{{ request('amount_max') }}"
                                                                    placeholder="e.g. 50000">
                                                            </div>

                                                            <div class="col-md-3">
                                                                <label class="form-label fw-semibold">Voucher Type</label>
                                                                <select name="type" id="filter_type" class="form-control">
                                                                    <option value="">All</option>
                                                                    <option value="CR"
                                                                        {{ request('type') == 'CR' ? 'selected' : '' }}>Cash In
                                                                    </option>
                                                                    <option value="CP"
                                                                        {{ request('type') == 'CP' ? 'selected' : '' }}>Cash
                                                                        Out</option>
                                                                </select>
                                                            </div>

                                                        </div>
                                                        <div class="mt-4 d-flex gap-3">
                                                            <button type="submit" class="btn btn-primary px-4">
                                                                <i class="fas fa-search me-1"></i> Apply Filters
                                                            </button>

                                                            <a href="{{ route('finance.voucher.draft') }}"
                                                                class="btn btn-secondary px-4">
                                                                <i class="fas fa-undo me-1"></i> Reset
                                                            </a>
                                                        </div>
                                                    </form>
                                                </div>

                                                <!-- Table -->
                                                <div class="bm-modern-export-toolbar bm-export-placeholder" aria-label="Table exports and column controls"><button type="button" class="bm-modern-export-btn" disabled>Column Visibility</button><button type="button" class="bm-modern-export-btn" disabled>Copy</button><button type="button" class="bm-modern-export-btn" disabled>CSV</button><button type="button" class="bm-modern-export-btn" disabled>Excel</button><button type="button" class="bm-modern-export-btn" disabled>PDF</button><button type="button" class="bm-modern-export-btn" disabled>Print</button></div>
                                                <div class="table-responsive bm-draft-scroll">
                                                    @canany(['finance draft edit', 'finance draft delete'])
                                                        @php($draftSkeletonWidths = [45,65,80,80,80,100,60,55,75])
                                                    @else
                                                        @php($draftSkeletonWidths = [45,65,80,80,80,100,60,55])
                                                    @endcanany
                                                    <table id="bmDraftTable" class="table bm-table table-bordered table-hover align-middle mb-0 w-100 bm-pending-directory">
                                                        <thead class="table-light border-bottom">
                                                            <tr>
                                                                <th data-filter="none">#</th>
                                                                <th>Date</th>
                                                                <th>Project</th>
                                                                <th>Head Account</th>
                                                                <th>Sub Head Account</th>
                                                                <th>Detail</th>
                                                                <th>Amount</th>
                                                                <th>Type</th>
                                                                @canany(['finance draft edit', 'finance draft delete'])
                                                                    <th>Action</th>
                                                                @endcanany
                                                            </tr>
                                                        </thead>
                                                        <tbody id="draftVoucherInitialSkeleton">
                                                            @include('admin.partials.table-skeleton-rows', ['columnWidths' => $draftSkeletonWidths, 'rowCount' => 10])
                                                            @forelse ($data as $i)
                                                                <tr>
                                                                    <td>{{ $loop->iteration }}</td>
                                                                    <td>{{ $i->date ?? '-' }}</td>
                                                                    <td>{{ $i->projectHeadSubhead->project->project ?? '-' }}
                                                                    </td>
                                                                    <td>{{ $i->projectHeadSubhead->headAccounting->name ?? '-' }}
                                                                    </td>
                                                                    <td>{{ $i->projectHeadSubhead->subheadAccounting->name ?? '-' }}
                                                                    </td>
                                                                    <td>{{ $i->detail ?? '-' }}</td>
                                                                    <td>{{ number_format($i->amount, 2) }}</td>
                                                                    <td>
                                                                        @if ($i->type == 'CR')
                                                                            <span class="badge bg-success">Cash In</span>
                                                                        @elseif ($i->type == 'CP')
                                                                            <span class="badge bg-danger">Cash Out</span>
                                                                        @else
                                                                            <span class="badge bg-secondary">Other</span>
                                                                        @endif
                                                                    </td>
                                                                    @canany(['finance draft edit', 'finance draft delete'])
                                                                        <td>
                                                                            <div class="btn-group">
                                                                                @can('finance draft edit')
                                                                                    <button class="btn btn-sm btn-info btn-edit"
                                                                                        vocherType="{{ $i->type }}"
                                                                                        data-id="{{ $i->id }}">
                                                                                        <i class="fas fa-pencil-alt"></i>
                                                                                    </button>
                                                                                @endcan
                                                                                @can('finance draft delete')
                                                                                    <button class="btn btn-sm btn-danger btn-delete"
                                                                                        data-id="{{ $i->id }}">
                                                                                        <i class="fas fa-trash"></i>
                                                                                    </button>
                                                                                @endcan
                                                                            </div>
                                                                        </td>
                                                                    @endcanany
                                                                </tr>
                                                                @empty
                                                            @endforelse
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                @endcan
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
    <div class="modal fade" id="viewChangesModal" tabindex="-1" aria-labelledby="viewChangesModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h5 class="modal-title" id="viewChangesModalLabel">
                        <i class="fas fa-exchange-alt me-2"></i> Pending Changes
                    </h5>
                    <!-- Header close button removed -->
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
                        <tbody id="changesTableBody">
                            <!-- Dynamically filled by JS -->
                        </tbody>
                    </table>
                </div>
                <div class="modal-footer">
                    <!-- Footer close button remains -->
                </div>
            </div>
        </div>
    </div>

@endsection

@section('js')
    <script>
        $(document).on('init.dt',function(event,settings){
            if(settings && settings.nTable && settings.nTable.id==='bmDraftTable'){
                $('#bmDraftTable').removeClass('bm-pending-directory')
                    .find('tbody .bm-cell-skeleton-row').remove();
            }
        });
        $(document).on('click.draftFilters','#draftResetFilters',function(){
            if($.financeVoucherComponents)$.financeVoucherComponents.resetDataTableHeadingFilters('#bmDraftTable');
        });
        $(function () {
            // Draft edit handlers access .tomselect immediately after fetching
            // a record, so initialize once up front with the shared finance
            // lifecycle. Do not clear server-selected values automatically.
            if($.financeVoucherFeedback)
                $.financeVoucherFeedback.enhanceSelects($('.js-tomselect'));
            $('#modal-edit,#modal-delete,#viewChangesModal')
                .addClass('fvc-modern-modal fvc-modal-blue');
        });
        $(document).ready(function() {
            $(document).on('click', '.btn-view-changes', function() {
                const newValues = $(this).data('new') || '{}';
                const oldValues = $(this).data('old');
                const submittedBy = $(this).data('submitted_by') || 'Unknown User';
                const record_id = $(this).data('record_id') || $(this).data('id');
                const $tbody = $('#changesTableBody');
                const $modalFooter = $('#viewChangesModal .modal-footer');

                $tbody.empty();
                $modalFooter.find('.btn-approve, .btn-reject').remove(); // Remove old buttons if any

                // 🛑 Check if this is a delete request (only is_active changed to 0)
                if (Object.keys(newValues).length === 1 && newValues.is_active == 0) {
                    $tbody.html(`
                <tr>
                    <td colspan="3" class="text-center text-danger fw-bold">
                        <i class="fas fa-trash-alt me-2"></i>
                        User <span class="text-primary">${submittedBy}</span> has requested to <strong>delete</strong> the ledger.
                        ${newValues.delete_reason ? `<br><strong>Reason:</strong> ${newValues.delete_reason}` : ''}
                    </td>
                </tr>
            `);
                } else {
                    // 📝 Show normal field changes
                    $.each(newValues, function(key, newVal) {
                        const oldVal = oldValues[key] ?? '<em class="text-muted">N/A</em>';
                        const safeNewVal = newVal ?? '<em class="text-muted">N/A</em>';
                        $tbody.append(`
                    <tr>
                        <td><strong>${key}</strong></td>
                        <td>${oldVal}</td>
                        <td class="text-primary fw-semibold">${safeNewVal}</td>
                    </tr>
                `);
                    });
                }

                const approveBtn = $(`
            <button class="btn btn-outline-success btn-approve" data-id="${record_id}" data-table="draft_ledgers">
                <i class="fas fa-check"></i> Approve
            </button>
        `);
                const rejectBtn = $(`
            <button class="btn btn-outline-danger btn-reject" data-id="${record_id}" data-table="draft_ledgers">
                <i class="fas fa-times"></i> Reject
            </button>
        `);

                // Append buttons before the Close button
                $modalFooter.prepend(approveBtn, rejectBtn);

                // Show Bootstrap modal
                const modal = new bootstrap.Modal($('#viewChangesModal')[0]);
                modal.show();
            });

            // Approve voucher
            $(document).on('click', '.btn-approve', function(e) {
                e.preventDefault();
                const id = $(this).data('id');
                const table = $(this).data('table');
                const container = $(this).closest('.admin_approval'); // full container to remove

                Swal.fire({
                    title: 'Approve Voucher?',
                    text: 'Are you sure you want to approve this voucher?',
                    icon: 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, Approve',
                    cancelButtonText: 'Cancel',
                    customClass: {
                        confirmButton: 'btn btn-success me-2',
                        cancelButton: 'btn btn-secondary'
                    },
                    buttonsStyling: false
                }).then((result) => {
                    if (result.isConfirmed) {
                        $.ajax({
                            url: "{{ route('finance.voucher.approve', ['id' => 'ID_PLACEHOLDER']) }}"
                                .replace('ID_PLACEHOLDER', id),
                            type: 'POST',
                            data: {
                                _token: '{{ csrf_token() }}',
                                table: table
                            },
                            success: function() {
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Approved!',
                                    text: 'Voucher approved successfully.',
                                    timer: 100,
                                    showConfirmButton: false
                                });
                                // 🗑 Remove container completely
                                window.location.reload();

                            },
                            error: function(xhr) {
                                const error = xhr.responseJSON?.message ||
                                    'Something went wrong.';
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Error',
                                    text: error
                                });
                            }
                        });
                    }
                });
            });

            // Reject voucher
            $(document).on('click', '.btn-reject', function(e) {
                e.preventDefault();
                const id = $(this).data('id');
                const table = $(this).data('table');
                const container = $(this).closest('.admin_approval');

                Swal.fire({
                    title: 'Reject Voucher?',
                    text: 'Are you sure you want to reject this voucher?',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Yes, Reject',
                    cancelButtonText: 'Cancel',
                    customClass: {
                        confirmButton: 'btn btn-danger me-2',
                        cancelButton: 'btn btn-secondary'
                    },
                    buttonsStyling: false
                }).then((result) => {
                    if (result.isConfirmed) {
                        $.ajax({
                            url: "{{ route('finance.voucher.reject', ['id' => 'ID_PLACEHOLDER']) }}"
                                .replace('ID_PLACEHOLDER', id),
                            type: 'POST',
                            data: {
                                _token: '{{ csrf_token() }}',
                                table: table,
                            },
                            success: function() {
                                Swal.fire({
                                    icon: 'success',
                                    title: 'Rejected!',
                                    text: 'Voucher rejected successfully.',
                                    timer: 100,
                                    showConfirmButton: false
                                });
                                // 🗑 Remove container completely
                                window.location.reload();
                            },
                            error: function(xhr) {
                                const error = xhr.responseJSON?.message ||
                                    'Something went wrong.';
                                Swal.fire({
                                    icon: 'error',
                                    title: 'Error',
                                    text: error
                                });
                            }
                        });
                    }
                });
            });

        });
        $(document).ready(function() {
            $('#toggleFilters').on('click', function() {
                $('#filtersSection').slideToggle(200);
            });
        });
    </script>
    <script>
        $(function() {
            const $textarea = $('.text-area');
            const $charCount = $('#char-count');

            if ($textarea.length && $charCount.length) {
                $textarea.on('input', function() {
                    $charCount.text(this.value.length);
                });
                $charCount.text($textarea.val().length);
            }
        });
    </script>
    <script>
        function submitForm() {
            $('#voucherForm')[0].submit();
        }

        function saveAsLedger() {
            const form = $('#editForm')[0];
            form.action = "{{ route('ledger.store') }}";
            // A posting flow needs its own audited response contract and stays
            // native until that endpoint is approved for AJAX.
            $(form).data('fvc-post-as-voucher',true);
        }
        $(function(){
            $('#editForm').on('submit.fvcDraft',function(event){
                var $form=$(this);
                if($form.data('fvc-post-as-voucher'))return;
                event.preventDefault();
                if($form.data('fvc-busy'))return;
                var $body=$('#modal-edit .modal-body'),$buttons=$form.find('button[type="submit"]');
                $form.data('fvc-busy',true);$buttons.prop('disabled',true);
                if($.financeVoucherFeedback)$.financeVoucherFeedback.skeleton($body,true);
                $.ajax({
                    url:$form.attr('action'),type:'POST',data:new FormData(this),
                    processData:false,contentType:false,dataType:'json',
                    headers:{Accept:'application/json'}
                }).done(function(response){
                    if(response&&response.status==='success'){
                        if($.financeVoucherFeedback)$.financeVoucherFeedback.toast('success',response.message||'Draft saved.');
                        $('#modal-edit').modal('hide');
                        $(document).trigger('finance:draft-saved',[response]);
                    }else if($.financeVoucherFeedback){
                        $.financeVoucherFeedback.toast('error','Draft was not confirmed as saved.');
                    }
                }).fail(function(xhr){
                    if($.financeVoucherFeedback)$.financeVoucherFeedback.toast('error',
                        $.financeVoucherFeedback.error(xhr,'Could not save draft.'));
                }).always(function(){
                    $form.data('fvc-busy',false);$buttons.prop('disabled',false);
                    if($.financeVoucherFeedback)$.financeVoucherFeedback.skeleton($body,false);
                });
            });
            $('#modal-edit').on('hidden.bs.modal',function(){
                $('#editForm').data('fvc-post-as-voucher',false)
                    .attr('action',@json(route('ledger.save_as_draft')));
            });
        });

        $(document).ready(function() {
            $('#acct_type').change(function() {
                var acctType = $(this).val();

                console.log(acctType);
                if (acctType) {
                    $.ajax({
                        url: '{{ route('get_account') }}',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            acct_type: acctType,
                            action: 'get_head',
                            active_only: true,
                            _token: '{{ csrf_token() }}'
                        },
                        success: function(data) {
                            let accountsEl = $('#accounts_id')[0]; // DOM element
                            let tsAccounts = accountsEl.tomselect; // TomSelect instance

                            let subAccountsEl = $('#subaccounts_id')[0];
                            let tsSubAccounts = subAccountsEl.tomselect;

                            if (tsAccounts) {
                                // tsAccounts.addOption({
                                //     value: '',
                                //     text: 'Select an option'
                                // });
                                tsAccounts.setValue('', true);
                                tsAccounts.clearOptions(); // clear old options

                                $.each(data, function(key, value) {
                                    tsAccounts.addOption({
                                        value: value.head_accounting_id,
                                        text: value.head_accounting.name
                                    });
                                });

                                tsAccounts.refreshOptions(false);
                            }

                            if (tsSubAccounts) {
                                tsSubAccounts.setValue('', true);
                                tsSubAccounts.clearOptions(); // also clear subaccounts
                            }
                        },
                        error: function() {
                            console.log('Error fetching accounts');
                        }
                    });
                } else {
                    let tsAccounts = $('#accounts_id')[0].tomselect;
                    let tsSubAccounts = $('#subaccounts_id')[0].tomselect;

                    if (tsAccounts) tsAccounts.clearOptions();
                    if (tsSubAccounts) tsSubAccounts.clearOptions();
                }
            });


            // Similar change event for 'accounts_id' dropdown to fetch subaccounts based on account selection
            $('#accounts_id').change(function() {
                var accountID = $(this).val();

                if (accountID) {
                    $.ajax({
                        url: '{{ route('get_account') }}',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            accountID: accountID,
                            action: 'get_child',
                            active_only: true,
                            _token: '{{ csrf_token() }}'
                        },
                        success: function(data) {
                            let subAccountsSelect = $('#subaccounts_id')[0].tomselect;

                            // Filter only matching items
                            let filteredData = $.grep(data, function(item) {
                                return item.head_accounting_id == accountID;
                            });

                            // Clear and add placeholder
                            // subAccountsSelect.addOption({
                            //     value: '',
                            //     text: 'Select an option'
                            // });
                            subAccountsSelect.setValue('', true);
                            subAccountsSelect.clearOptions();

                            // Append new options
                            $.each(filteredData, function(key, value) {
                                subAccountsSelect.addOption({
                                    value: value.subhead_accounting_id,
                                    text: value.subhead_accounting.name +
                                        ' — Balance: ' + value.balance
                                });
                            });

                            // Refresh TomSelect dropdown
                            subAccountsSelect.refreshOptions(false);

                            // Auto-select acct_type if found
                            if (filteredData.length > 0) {
                                let acct_type = filteredData[0].head_accounting.acct_type;
                                let acctTypeSelect = $('#acct_type')[0].tomselect;
                                acctTypeSelect.setValue(acct_type, true);
                            }
                        }
                    });
                } else {
                    $('#subaccounts_id')[0].tomselect.clearOptions();
                }
            });

            $('#subaccounts_id').change(function() {
                var subaccountId = $(this).val();

                if (subaccountId !== '') {
                    $.ajax({
                        url: '{{ route('get-subaccount-details') }}',
                        type: 'POST',
                        data: {
                            subaccounts_id: subaccountId,
                            _token: '{{ csrf_token() }}'
                        },
                        success: function(response) {
                            let headId = response.headId;
                            let acctSelect = $('#accounts_id')[0].tomselect;
                            acctSelect.setValue(headId, true);
                            let acct_type = response.acct_type;
                            let acctTypeSelect = $('#acct_type')[0].tomselect;
                            acctTypeSelect.setValue(acct_type, true);
                            console.log(headId, acct_type);

                            // $('#accounts_id').val(response.headId).trigger('change');
                            $('#cnic').text(response['cnic']); // Access data using the keys
                            $('#phone').text(response['phone']);
                            $('#balance').text(response['balance']);
                        },
                        error: function(error) {
                            console.log(error);
                        }
                    });
                }
            });

            $('#customer_id').change(function(e) {
                e.preventDefault();
                var customerId = $(this).val();

                if (customerId) {
                    fetchPlots(customerId);
                } else {
                    $('#plot_id').empty();
                    $('#plot_id').append('<option value="">Select an options</option>');
                }

            });

            $('#plot_id').change(function(e) {
                e.preventDefault();
                var plotId = $(this).val();
                if (plotId) {
                    $.ajax({
                        url: '/admin/get-plot-customer', // URL to your route
                        type: 'POST', // Use POST method for sending data
                        data: {
                            _token: '{{ csrf_token() }}', // Add CSRF token
                            plot_id: plotId // Pass project ID to server
                        },
                        success: function(data) {
                            let customerId = data.id;
                            // Update the UI based on the response
                            // let headId = response.headId;
                            let customerSelect = $('#customer_id')[0].tomselect;
                            customerSelect.setValue(customerId, true);
                            // let $select = $('#customer_id');
                            // let $options = $select.find('option');
                            // let $matchingOption = $options.filter(function() {
                            //     return $(this).val() == customerId;
                            // });
                            // if ($matchingOption.length > 0) {
                            //     $options.prop('selected', false); // clear previous selections
                            //     $matchingOption.prop('selected', true); // select matching one
                            //     $matchingOption.detach().appendTo($select);
                            // }
                        }
                    });
                }
            });
            // One shared finance dropdown implementation; never initialize
            // Select2 alongside the global TomSelect controls.
            $(function(){
                if($.financeVoucherFeedback)
                    $.financeVoucherFeedback.enhanceSelects($('#filter_head,#filter_subhead'));
            });


            function fetchPlots(customerId) {
                $.ajax({
                    url: '/admin/get-plots-list',
                    type: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        project_id: '{{ getSelectedTown() }}',
                        customer_id: customerId
                    },
                    success: function(data) {
                        let plotEl = $('#plot_id')[0]; // DOM element
                        let tsPlot = plotEl.tomselect; // TomSelect instance
                        if (tsPlot) {
                            // tsPlot.addOption({
                            //     value: '',
                            //     text: 'Select an option'
                            // });
                            tsPlot.setValue('', true);
                            tsPlot.clearOptions(); // clear old options

                            $.each(data, function(key, plot) {
                                var plotType = (plot.type == 1) ? 'R- ' : 'C- ';
                                tsPlot.addOption({
                                    value: plot.plot_id,
                                    text: plotType + ' ' + plot.name
                                });
                            });

                            tsPlot.refreshOptions(false);
                        }
                        // $('#plot_id').empty();
                        // $('#plot_id').append('<option value="">Select an options</option>');
                        // $.each(data, function(key, plot) {
                        //     var plotType = (plot.type == 1) ? 'R- ' : 'C- ';
                        //     $('#plot_id').append('<option value="' + plot.plot_id + '">' +
                        //         plotType + ' ' + plot.name + '  </option>');
                        // });
                    }
                });
            }



            $('#e_acct_type').change(function() {
                var acctType = $(this).val();

                // console.log(e_projectID);
                if (acctType) {
                    $.ajax({
                        url: '{{ route('get_account') }}',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            acct_type: acctType,
                            action: 'get_head',
                            active_only: true,
                            _token: '{{ csrf_token() }}'
                        },
                        success: function(data) {
                            // $('#e_accounts_id').empty();
                            // $('#e_subaccounts_id').empty();
                            let accountsEl = $('#e_accounts_id')[0]; // DOM element
                            let tsAccounts = accountsEl.tomselect; // TomSelect instance

                            let subAccountsEl = $('#e_subaccounts_id')[0];
                            let tsSubAccounts = subAccountsEl.tomselect;

                            if (tsAccounts) {
                                // tsAccounts.addOption({
                                //     value: '',
                                //     text: 'Select an option'
                                // });
                                tsAccounts.setValue('', true);
                                tsAccounts.clearOptions(); // clear old options

                                $.each(data, function(key, value) {
                                    tsAccounts.addOption({
                                        value: value.head_accounting_id,
                                        text: value.head_accounting.name
                                    });
                                });

                                tsAccounts.refreshOptions(false);
                            }

                            if (tsSubAccounts) {
                                tsSubAccounts.setValue('', true);
                                tsSubAccounts.clearOptions(); // also clear subaccounts
                            }
                            // You may implement a similar AJAX call to fetch subheadaccounts based on the selected account
                        }
                    });
                } else {
                    if (tsAccounts) {
                        tsAccounts.setValue('', true);
                        tsAccounts.clearOptions(); // also clear subaccounts
                    }
                    if (tsSubAccounts) {
                        tsSubAccounts.setValue('', true);
                        tsSubAccounts.clearOptions(); // also clear subaccounts
                    }
                }
            });

            $('#e_accounts_id').change(function() {
                var accountID = $(this).val();


                if (accountID) {
                    $.ajax({
                        url: '{{ route('get_account') }}',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            accountID: accountID,
                            action: 'get_child',
                            active_only: true,
                            _token: '{{ csrf_token() }}'
                        },
                        success: function(data) {
                            let subAccountsSelect = $('#e_subaccounts_id')[0].tomselect;

                            // Filter only matching items
                            let filteredData = $.grep(data, function(item) {
                                return item.head_accounting_id == accountID;
                            });

                            // Clear and add placeholder
                            // subAccountsSelect.addOption({
                            //     value: '',
                            //     text: 'Select an option'
                            // });
                            subAccountsSelect.setValue('', true);
                            subAccountsSelect.clearOptions();

                            // Append new options
                            $.each(filteredData, function(key, value) {
                                subAccountsSelect.addOption({
                                    value: value.subhead_accounting_id,
                                    text: value.subhead_accounting.name +
                                        ' — Balance: ' + value.balance
                                });
                            });

                            // Refresh TomSelect dropdown
                            subAccountsSelect.refreshOptions(false);

                            // Auto-select acct_type if found
                            if (filteredData.length > 0) {
                                let acct_type = filteredData[0].head_accounting.acct_type;
                                let acctTypeSelect = $('#e_acct_type')[0].tomselect;
                                acctTypeSelect.setValue(acct_type, true);
                            }
                        }
                    });
                } else {
                    $('#subaccounts_id')[0].tomselect.clearOptions();
                }
            });

            $('#e_subaccounts_id').change(function() {
                var subaccountId = $(this).val();

                if (subaccountId !== '') {
                    $.ajax({
                        url: '{{ route('get-subaccount-details') }}',
                        type: 'POST',
                        data: {
                            subaccounts_id: subaccountId,
                            _token: '{{ csrf_token() }}'
                        },
                        success: function(response) {
                            let headId = response.headId;
                            let acctSelect = $('#e_accounts_id')[0].tomselect;
                            acctSelect.setValue(headId, true);
                            let acct_type = response.acct_type;
                            let acctTypeSelect = $('#e_acct_type')[0].tomselect;
                            acctTypeSelect.setValue(acct_type, true);
                            console.log(headId, acct_type);
                        },
                        error: function(error) {
                            console.log(error);
                        }
                    });
                }
            });

            $('#e_customer_id').change(function(e) {
                e.preventDefault();
                var customerId = $(this).val();

                if (customerId) {
                    eFetchPlots(customerId);
                } else {
                    $('#plot_id').empty();
                    $('#plot_id').append('<option value="">Select an options</option>');
                }

            });

            function eFetchPlots(customerId) {
                $.ajax({
                    url: '/admin/get-plots-list',
                    type: 'POST',
                    data: {
                        _token: '{{ csrf_token() }}',
                        project_id: '{{ getSelectedTown() }}',
                        customer_id: customerId
                    },
                    success: function(data) {
                        let plotEl = $('#e_plot_id')[0]; // DOM element
                        let tsPlot = plotEl.tomselect; // TomSelect instance
                        if (tsPlot) {
                            // tsPlot.addOption({
                            //     value: '',
                            //     text: 'Select an option'
                            // });
                            tsPlot.setValue('', true);
                            tsPlot.clearOptions(); // clear old options

                            $.each(data, function(key, plot) {
                                var plotType = (plot.type == 1) ? 'R- ' : 'C- ';
                                tsPlot.addOption({
                                    value: plot.plot_id,
                                    text: plotType + ' ' + plot.name
                                });
                            });

                            tsPlot.refreshOptions(false);
                        }
                    }
                });
            }

            $('#e_plot_id').change(function(e) {
                e.preventDefault();
                var plotId = $(this).val();
                if (plotId) {
                    $.ajax({
                        url: '/admin/get-plot-customer', // URL to your route
                        type: 'POST', // Use POST method for sending data
                        data: {
                            _token: '{{ csrf_token() }}', // Add CSRF token
                            plot_id: plotId // Pass project ID to server
                        },
                        success: function(data) {
                            let customerId = data.id;
                            // Update the UI based on the response
                            // let headId = response.headId;
                            let customerSelect = $('#e_customer_id')[0].tomselect;
                            customerSelect.setValue(customerId, true);
                            // let $select = $('#customer_id');
                            // let $options = $select.find('option');
                            // let $matchingOption = $options.filter(function() {
                            //     return $(this).val() == customerId;
                            // });
                            // if ($matchingOption.length > 0) {
                            //     $options.prop('selected', false); // clear previous selections
                            //     $matchingOption.prop('selected', true); // select matching one
                            //     $matchingOption.detach().appendTo($select);
                            // }
                        }
                    });
                }
            });
            $('#e_payment_type').change(function(e) {

                e.preventDefault();

                if ($(this).val() != '1') {
                    $('.bank_group').css('display', 'block');
                } else {

                    $('.bank_group').css('display', 'none');
                }
            });

            $(document).on("click", '.btn-edit', function() {
                let id = $(this).attr("data-id");
                $('#id').val(id);
                let vocherType = $(this).attr("vocherType");
                if (vocherType == 'CP') {
                    $('.pass-class').removeClass('cash-in');
                    $('.pass-class').addClass('cash-out');
                } else if (vocherType == 'CR') {
                    $('.pass-class').removeClass('cash-out');
                    $('.pass-class').addClass('cash-in');
                }
                $('#modal-loading').modal({
                    backdrop: 'static',
                    keyboard: false,
                    show: true
                });
                $.ajax({
                    url: "{{ route('draft.ledger.show') }}",
                    type: "POST",
                    dataType: "JSON",
                    data: {
                        id: id,
                        _token: "{{ csrf_token() }}"
                    },
                    success: function(data) {
                        var data = data.data;
                        console.log(data);

                        $("#e_reference").val(data.reference);

                        flatpickr('#e_date', {
                            enableTime: false,
                            dateFormat: "Y-m-d",
                            defaultDate: data
                                .date
                        });

                        $("#e_voucher").val(data.type + '-0000' + data.type_id);

                        if (data.type == 'CR') {
                            $("#e_amount").val(data.amount_in);

                        } else if (data.type == 'CP') {
                            $("#e_amount").val(data.amount_out);

                        }

                        $("#e_detail").val(data.detail);
                        $('#modal-loading').modal('hide');
                        $('#modal-edit').modal({
                            backdrop: 'static',
                            keyboard: false,
                            show: true
                        });
                        let acct_type = data?.project_head_subhead?.head_accounting?.acct_type;
                        let eAccTypeSelect = $('#e_acct_type')[0].tomselect;
                        eAccTypeSelect.setValue(acct_type, true);


                        let headId = data?.project_head_subhead?.head_accounting?.id;
                        let eAccSelect = $('#e_accounts_id')[0].tomselect;
                        eAccSelect.setValue(headId, true);
                        let subheadId = data?.project_head_subhead?.subhead_accounting?.id;
                        let eSubAccSelect = $('#e_subaccounts_id')[0].tomselect;
                        eSubAccSelect.setValue(subheadId, true);

                        let customerId = data.customer_id;
                        let customerSelect = $('#e_customer_id')[0].tomselect;
                        customerSelect.setValue(customerId, true);

                        let plotId = data.plot_id;
                        let plotSelect = $('#e_plot_id')[0].tomselect;
                        plotSelect.setValue(plotId, true);

                        let paymentType = data.payment_type;
                        let paymentTypeSelect = $('#e_payment_type')[0].tomselect;
                        paymentTypeSelect.setValue(paymentType, true);
                        if (paymentType == '1' || paymentType == null || paymentType == '') {
                            $('.bank_group').css('display', 'none');
                        } else if (paymentType != '1') {
                            $('.bank_group').css('display', 'block');
                        }
                        let bank_id = data.bank_id;
                        let bankSelect = $('#e_bank_id')[0].tomselect;
                        bankSelect.setValue(bank_id, true);

                        let t_number = data.t_number;
                        $('#e_t_number').val(t_number);

                        let passing_date = data.passing_date;
                        $('#e_passing_date').val(passing_date);
                    },
                });
            });

            $(document).on("click", '.btn-delete', function() {
                let id = $(this).attr("data-id");
                let name = $(this).attr("data-name");
                $("#did").val(id);
                $('#modal-delete').modal({
                    backdrop: 'static',
                    keyboard: false,
                    show: true
                });
            });

            $('#numberInput').on('input', function() {
                convertToWords();
            });


        });


        function convertToWords() {
            var amount=Number(String($('#e_amount').val()||'').replace(/,/g,'')),words='';
            if(Number.isFinite(amount)&&amount>0&&window.numberToWords&&typeof numberToWords.toWords==='function')
                words=numberToWords.toWords(amount);
            $('#draftAmountWords').val(words);
        }
        $(document).on('input change','#e_amount',convertToWords);
        $(document).on('shown.bs.modal','#modal-edit',convertToWords);
        function formatAmount(input) {
            let value = input.value.replace(/[^0-9]/g, '').replace(/^0+/, '');

            value = value.replace(/\B(?=(\d{3})+(?!\d))/g, ',');

            input.value = value;
        }
    </script>
    <script src="{{ asset('js/finance-draft-actions.js') }}?v=1"></script>
    <script>
        $(function(){
            $.blueFinanceDraftActions.mount({
                approveUrl:@json(route('finance.voucher.approve',['id'=>'ID_PLACEHOLDER'])),
                rejectUrl:@json(route('finance.voucher.reject',['id'=>'ID_PLACEHOLDER'])),
                csrf:@json(csrf_token()),
                canApprove:@json(auth()->user()?->can('finance draft approve') ?? false),
                canReject:@json(auth()->user()?->can('finance draft reject') ?? false)
            });
        });
    </script>
@endsection

@section('modal')
    {{-- Modal Update --}}
    <div class="modal fade" tabindex="-1" id="modal-edit">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header bg-info text-white">
                    <h4 class="modal-title">Edit Voucher</h4>
                    <button type="button" class="close text-white" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form action="{{ route('ledger.save_as_draft') }}" method="POST" enctype="multipart/form-data"
                        id="editForm">
                        @csrf
                        <div class="row">
                            <div class="col-sm-12 mb-2">
                                <div class="row">
                                    <div class="col-sm-3">
                                        <div class="input-group">
                                            <label class="fbox">Serial No.</label>
                                            <div class="input-group">

                                                <input id="e_reference" type="text"
                                                    class="form-control @error('reference') is-invalid @enderror"
                                                    name="reference" value="{{ old('reference') }}" autocomplete="off">
                                                @error('reference')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-sm-3">
                                        <div class="input-group">
                                            <label class="fbox">Reference No.</label>
                                            <div class="input-group">
                                                <input type="text" value="1" name="action" hidden />
                                                <input id="e_voucher" type="text" class="form-control "
                                                    name="voucher" autocomplete="off" readonly>

                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-sm-6">
                                        <div class="input-group">
                                            <label class="fbox">Date</label>
                                            <div class="input-group">
                                                <input type="text" id="e_date" name="date"
                                                    class="date_database form-control" data-input>
                                                @error('date')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>

                        <div class="row">
                            <div class="col-sm-12 mb-2">
                                <div class="row">
                                    <div class="col-sm-6">
                                        <div class="input-group">
                                            <label class="fbox">Account Type</label>
                                            <div class="input-group">
                                                <select class="js-tomselect" placeholder=" " name="acct_type"
                                                    id="e_acct_type">
                                                    <option value="">Select Account Type</option>
                                                    @foreach ($accountTypes as $type)
                                                        <option value="{{ $type->id }}">{{ $type->name }}</option>
                                                    @endforeach
                                                </select>
                                                @error('projects_id')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-sm-6">
                                        <div class="input-group">
                                            <label class="fbox">Accounts</label>
                                            <div class="input-group">
                                                <select class="js-tomselect" placeholder=" " name="accounts_id"
                                                    id="e_accounts_id">
                                                    <option value=""></option>
                                                    @foreach ($headaccounts as $v)
                                                        <option value="{{ $v->head_accounting_id }}">
                                                            {{ $v->headAccounting->name ?? '' }}</option>
                                                    @endforeach
                                                    {{-- @foreach ($headaccounts as $v)
                                                        <option value="{{ $v->id }}">{{ $v->name }}</option>
                                                    @endforeach --}}
                                                </select>
                                                @error('accounts_id')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>

                                </div>
                            </div>
                            <div class="col-sm-12">
                                <div class="row">
                                    <div class="col-sm-8">
                                        <div class="input-group">
                                            <label class="fbox">Child Account</label>
                                            <div class="input-group">
                                                <select class="js-tomselect" placeholder=" " name="subaccounts_id"
                                                    id="e_subaccounts_id">
                                                    <option value=""></option>
                                                    @foreach ($partyaccounts as $v)
                                                        @php
                                                            $balance = $v->balance ?? 0;
                                                            $balanceClass =
                                                                $balance < 0 ? 'text-danger' : 'text-success';
                                                        @endphp
                                                        <option value="{{ $v->subhead_accounting_id }}">
                                                            {{ $v->subheadAccounting->name ?? '' }}
                                                            @if ($v->projectBankAccount)
                                                                — Bank: {{ $v->projectBankAccount->bank_name }} / {{ $v->projectBankAccount->account_title }}
                                                            @endif
                                                            &
                                                            Balance = <span
                                                                class="{{ $balanceClass }}">{{ number_format($balance, 2) }}</span>
                                                        </option>
                                                    @endforeach
                                                </select>
                                                @error('subaccounts_id')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-sm-4">
                                        <div class="input-group">
                                            <label class="fbox">Amount</label>
                                            <div class="input-group">
                                                <input id="e_amount" oninput="formatAmount(this)" type="text"
                                                    class="form-control @error('amount') is-invalid @enderror"
                                                    placeholder="Amount" name="amount" value="{{ old('amount') }}">
                                                @error('amount')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>


                                </div>
                            </div>
                            <div class="col-sm-12">
                                <div class="row">
                                    <div class="mb-3 col-sm-12">
                                        <label for="draftAmountWords" class="fbox">Amount in Words</label>
                                        <input id="draftAmountWords" class="form-control" type="text"
                                            placeholder="Amount in words will appear automatically" disabled readonly
                                            style="background:#f1f5f9;color:#20364d;font-size:15px;font-weight:600;opacity:1">
                                    </div>
                                    <div class="mb-3 col-sm-6">
                                        <div class="input-group">
                                            <label class="fbox">Customer</label>
                                            <div class="input-group">
                                                <select class="js-tomselect" name="customer_id" id="e_customer_id">
                                                    <option value=""></option>
                                                    @foreach ($customers as $v)
                                                        <option value="{{ $v->id }}"
                                                            data-phone="{{ $v->mobile_number }}"
                                                            data-nic_number="{{ $v->nic_number }}"
                                                            data-home_address="{{ $v->home_address }}">
                                                            {{ $v->first_name }} {{ $v->last_name }}
                                                            {{ $v->relate }} {{ $v->father_name }} -
                                                            {{ $v->phone_number }}</option>
                                                    @endforeach
                                                </select>
                                                @error('customer_id')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>
                                    <div class="mb-3 col-sm-6">
                                        <div class="input-group">
                                            <label class="fbox">Plot No.</label>
                                            <div class="input-group">
                                                <select class="js-tomselect" placeholder=" " name="plot_id"
                                                    id="e_plot_id">
                                                    <option value=""></option>
                                                    @foreach ($plots as $v)
                                                        @php
                                                            $plotType = $v->type == 1 ? 'R- ' : 'C- ';
                                                            $plotName = $plotType . $v->name;
                                                        @endphp
                                                        <option value="{{ $v->plot_id }}">
                                                            {{ $plotName ?? '' }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                @error('plot_id')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>
                                    <div class="mb-3 col-sm-3">
                                        <div class="input-group">
                                            <label class="fbox">Payment Type</label>
                                            <div class="input-group">
                                                <select class="js-tomselect" placeholder=" " name="payment_type"
                                                    id="e_payment_type">
                                                    <option value="1">Cash</option>
                                                    <option value="2">Online</option>
                                                    <option value="3">Check</option>
                                                </select>
                                                @error('payment_type')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>
                                    <div class="mb-3 col-sm-3">
                                        <div class="input-group bank_group" style="display: none">
                                            <label class="fbox">Number</label>
                                            <div class="input-group">
                                                <input id="e_t_number" type="text"
                                                    class="form-control @error('t_number') is-invalid @enderror"
                                                    placeholder="Transaction Number" name="t_number"
                                                    value="{{ old('t_number') }}">
                                                @error('amount')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>
                                    <div class="mb-3 col-sm-3">
                                        <div class="input-group bank_group" style="display: none">
                                            <label class="fbox">Bank</label>
                                            <div class="input-group">
                                                <select class="js-tomselect" name="bank_id" id="e_bank_id">
                                                    <option value="">Bank</option>

                                                    @foreach (getPakistanBanks() as $v)
                                                        <option value="{{ $v['id'] }}">{{ $v['name'] }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </div>

                                        </div>
                                    </div>
                                    <div class="mb-3 col-sm-3">
                                        <div class="input-group bank_group" style="display: none">
                                            <label class="fbox">Passing Date</label>
                                            <div class="input-group">
                                                <input type="text" id="e_passing_date" name="passing_date"
                                                    class="date form-control" data-input>
                                                @error('passing_date')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>


                        </div>
                        <div class="row">
                            <div class="col-sm-12">
                                <div class="input-group">
                                    <label class="fbox">Detail</label>
                                    <div class="input-group">
                                        <textarea id="e_detail" class="form-control @error('detail') is-invalid @enderror" placeholder="Detail"
                                            name="detail" style=" height: 150px;" maxlength="255">{{ old('detail') }}</textarea>
                                        @error('detail')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                </div>
                            </div>
                        </div>

                        <div class="modal-footer justify-content-between">
                            <input type="hidden" name="id" id="id">
                            <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                            <div class="update-buttons">
                                <button type="submit" class="btn btn-success">Update</button>
                                <button type="submit" class="btn btn-primary" onclick="saveAsLedger()">Save as
                                    Voucher</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
    {{-- Modal delete --}}
    <div class="modal fade" id="modal-delete">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title">Delete Voucher</h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form id="draftDeleteForm" action="{{ route('draft.ledger.destroy') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        @method('DELETE')
                        <p class="modal-text">Are you sure you want to delete? <b id="delete-data"></b></p>
                        <input type="hidden" name="id" id="did">
                        <div class="modal-footer justify-content-between">
                            <button type="button" class="btn btn-default" data-dismiss="modal">No</button>
                            <button type="submit" class="btn btn-danger">Yes</button>
                        </div>
                </form>
                </div>
            </div>
        </div>
    </div>
@endsection
