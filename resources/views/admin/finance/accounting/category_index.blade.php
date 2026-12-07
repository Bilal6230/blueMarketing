@extends('admin.layouts.master')
@push('style')<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">@endpush

@section('content')
    <div class="content-wrapper bm-modern-accounts" data-account-kind="joint">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1 class="m-0">Joint Accounts</h1>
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

        <section class="content">
            <div class="container-fluid">
                <div class="card bm-account-card">

                    {{-- Create Form --}}
                    <div class="card-header bm-account-create-source">
                        @can('create accounting')
                        <form action="{{ route('accounting.category_store') }}" method="POST">
                            @csrf
                            <div class="row">
                                <div class="col-sm-4">
                                    <label>Head Accounts</label>
                                    <select class="form-control select2" name="accounts_id" id="accounts_id" required>
                                        <option value="">Select Head</option>
                                        @foreach ($headaccounts as $head)
                                            <option value="{{ $head->id }}">{{ $head->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('accounts_id')
                                        <div class="text-danger">{{ $message }}</div>
                                    @enderror
                                </div>

                                <div class="col-sm-4">
                                    <label>Sub Head Accounts</label>
                                    <select class="form-control select2" name="subaccounts_id" id="subaccounts_id" required>
                                        <option value="">Select Sub Head</option>
                                        @foreach ($subheadaccounts as $sub)
                                            <option value="{{ $sub->id }}">{{ $sub->name }}</option>
                                        @endforeach
                                    </select>
                                    @error('subaccounts_id')
                                        <div class="text-danger">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>
                            <div class="mt-3">
                                <button type="submit" class="btn btn-primary">Save</button>
                            </div>
                        </form>
                        @endcan
                    </div>

                    {{-- Data Table --}}
                    <div class="bm-modern-export-toolbar bm-export-placeholder" aria-label="Table export toolbar loading">
  <button type="button" class="bm-modern-export-btn" disabled>Copy</button>
  <button type="button" class="bm-modern-export-btn" disabled>CSV</button>
  <button type="button" class="bm-modern-export-btn" disabled>Excel</button>
  <button type="button" class="bm-modern-export-btn" disabled>PDF</button>
  <button type="button" class="bm-modern-export-btn" disabled>Print</button>
  <button type="button" class="bm-modern-export-btn bm-modern-col-toggle" disabled>Column Visibility</button>
</div>
    <div class="card-body table-responsive bm-account-table-wrap">
                        <table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
                            <thead>
                                <tr>
                                    <th>#</th>
                                    <th>Head Account</th>
                                    <th>Sub Head Account</th>
                                    @canany(['update accounting','delete accounting'])<th>Actions</th>@endcanany
                                </tr>
                            </thead>
                            <tbody>
                                        @for ($skeletonIndex = 0; $skeletonIndex < 6; $skeletonIndex++)
                                            <tr class="bm-cell-skeleton-row" aria-hidden="true">
                                                <td><span class="bm-cell-skeleton"></span></td>
                                                <td><span class="bm-cell-skeleton"></span></td>
                                                <td><span class="bm-cell-skeleton"></span></td>
                                                @canany(['update accounting','delete accounting'])<td><span class="bm-cell-skeleton"></span></td>@endcanany
                                            </tr>
                                        @endfor
                                @foreach ($categoryMappings as $index => $map)
                                    <tr>
                                        <td>{{ $index + 1 }}</td>
                                        <td>{{ $map->head_name ?? 'N/A' }}</td>
                                        <td>{{ $map->subhead_name ?? 'N/A' }}</td>
                                        @canany(['update accounting','delete accounting'])
                                        <td>
                                            @can('update accounting')
                                            <button type="button" class="btn btn-warning btn-sm editBtn" data-blue-action-label="Edit mapping"
                                                data-id="{{ $map->id }}">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            @endcan
                                            @can('delete accounting')
                                            <button type="button" class="btn btn-danger btn-sm deleteBtn" data-blue-action-label="Delete mapping"
                                                data-id="{{ $map->id }}">
                                                <i class="fas fa-trash"></i>
                                            </button>
                                            @endcan
                                        </td>
                                        @endcanany
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
<div class="bm-account-footer bm-account-footer-placeholder" aria-label="Table pagination loading">
  <div class="bm-account-footer-left">
    <small class="text-muted">Loading records...</small>
    <select disabled aria-label="Rows per page"><option selected>25</option></select>
    <button type="button" class="btn btn-outline-secondary btn-sm" disabled>Reset filters</button>
  </div>
  <div class="bm-account-pages"><button type="button" class="dv-page-btn" disabled>1</button></div>
</div>

                </div>
            </div>
        </section>

        {{-- Edit Modal --}}
        {{-- Put this in your category_index blade (replace current edit modal & js) --}}

        {{-- Edit Modal --}}
        <div class="modal fade bm-account-finance-modal" id="editModal" tabindex="-1" aria-labelledby="editModalLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="editModalLabel">Edit Joint Account Mapping</h5>
                        <button type="button" class="close" data-dismiss="modal"><span>&times;</span></button>
                    </div>

                    <form id="editForm">
                        @csrf
                        <div class="modal-body">
                            <input type="hidden" id="edit_id">

                            <div class="form-group">
                                <label>Head Accounts</label>
                                <select id="edit_heads" name="head_ids[]" required class="form-control select2" multiple="multiple"
                                    style="width:100%;">
                                    <!-- options populated via JS -->
                                </select>
                                <small class="form-text text-muted">Select one or more head accounts for this
                                    subhead.</small>
                            </div>

                            <div class="form-group">
                                <label>Sub Head Account</label>
                                <input type="text" id="edit_subhead" class="form-control" readonly>
                            </div>

                            <!-- Optional: show existing pivot rows for debugging/visibility (you can remove) -->
                            <div class="form-group">
                                <label>Existing Pivot IDs</label>
                                <div id="pivotList" class="small text-muted"></div>
                            </div>

                        </div>

                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
                            <button type="submit" class="btn btn-primary">Update</button>
                        </div>
                    </form>

                </div>
            </div>
        </div>



    </div>
@endsection

@section('js')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    @if (session('error'))
        <script>
            Swal.fire({
                icon: 'error',
                title: 'Error',
                html: `{!! session('error') !!}`
            });
        </script>
    @endif
    <script>
        $(function() {
            // initialize Select2 (ensure select2 CSS/JS loaded in layout)
            function initSelect2() {
                if ($.fn.select2) {
                    $('#edit_heads').select2({
                        dropdownParent: $('#editModal'),
                        width: '100%'
                    });
                }
            }
            initSelect2();

            // Open Edit Modal
            $(document).on('click', '.editBtn', function() {
                let id = $(this).data('id');

                $.ajax({
                    url: "{{ url('admin/finance/accounting/category/edit') }}/" + id,
                    type: 'GET',
                    dataType: 'json',
                    success: function(res) {
                        if (res.status !== 'success') {
                            Swal.fire('Error', res.message || 'Could not fetch data', 'error');
                            return;
                        }

                        let data = res.data;
                        let heads = res.heads || []; // array of all heads
                        let selectedId = data.selected_head_id || null;

                        $('#edit_id').val(data.id);
                        $('#edit_subhead').val(data.subhead_name || '');

                        let $select = $('#edit_heads');
                        $select.empty();

                        // Populate all head options, and mark the one that matches selectedId
                        $.each(heads, function(i, head) {
                            let isSelected = (String(head.id) === String(selectedId));
                            let opt = $('<option>', {
                                value: head.id,
                                text: head.name,
                                selected: isSelected
                            });
                            $select.append(opt);
                        });

                        // If you use Select2, refresh it and ensure selected value is set
                        if ($.fn.select2) {
                            // set the value explicitly in case select2 needs it
                            $select.val(selectedId ? String(selectedId) : null).trigger(
                                'change');
                        }

                        $.blueValidationFeedback.clear($('#editForm'));

                        $('#editModal').modal('show');
                    },
                    error: function(xhr) {
                        Swal.fire('Error', 'Server error while fetching record', 'error');
                    }
                });
            });

            // Shared validation and save confirmation; retain the existing reassignment endpoint.
            $('#editForm').attr('novalidate','novalidate').attr('data-ajax','off').on('submit', function(e) {
                e.preventDefault();
                var $form=$(this),$button=$form.find('[type=submit]').first();
                if($form.data('jointBusy'))return;
                var id=$('#edit_id').val(),head_ids=$('#edit_heads').val()||[];
                if(!$.blueUiFeedback.validate($form))return;
                if(!head_ids.length){
                    $.blueValidationFeedback.showErrors($form,{'head_ids[]':['Please select at least one Head Account.']});
                    $.blueUiFeedback.notify('error','Please select at least one Head Account.','Validation failed');
                    return;
                }
                $form.data('jointBusy',true);$button.prop('disabled',true);
                function finish(){$form.removeData('jointBusy');$button.prop('disabled',false);}
                $.blueUiFeedback.confirm({title:'Confirm save',text:'Save this account reassignment?',confirmText:'Save'}).then(function(confirmed){
                    if(!confirmed){finish();return;}
                    $.ajax({
                        url: "{{ url('admin/finance/accounting/category/update') }}/"+id,
                        type:'POST',dataType:'json',
                        data:{_token:"{{ csrf_token() }}",head_ids:head_ids}
                    }).done(function(res){
                        if(res.status==='success'){
                            $('#editModal').modal('hide');
                            $.blueUiFeedback.notify('success',res.message||'Saved');
                            $(document).trigger('bm:account-refresh',[true]);
                        }else $.blueUiFeedback.notify(res.status==='warning'?'warning':'error',res.message||'Update failed');
                    }).fail(function(xhr){$.blueUiFeedback.failure($form,xhr,'Unable to update Joint Account.');}).always(finish);
                },finish);
            });

            // Delete button (unchanged)
            $(document).on('click', '.deleteBtn', function() {
                let id = $(this).data('id');

                Swal.fire({
                    title: 'Delete or Reassign?',
                    text: "Do you want to delete this record or assign it to another head/subhead?",
                    icon: 'warning',
                    showCancelButton: true,
                    showDenyButton: true,
                    confirmButtonText: '<span style="color:white;">Delete</span>',
                    denyButtonText: '<span style="color:white;">Assign to Other</span>',
                    cancelButtonText: 'Cancel',
                    reverseButtons: true,
                    customClass: {
                        confirmButton: 'btn btn-danger', // 🔴 Delete (Red)
                        denyButton: 'btn btn-success', // 🟢 Reassign (Green)
                        cancelButton: 'btn btn-secondary'
                    },
                    buttonsStyling: false // Important to apply Bootstrap classes
                }).then((result) => {
                    if (result.isConfirmed) {
                        // === DELETE DIRECTLY ===
                        $.ajax({
                            url: "{{ url('admin/finance/accounting/category/delete') }}/" +
                                id,
                            type: 'DELETE',
                            data: {
                                _token: "{{ csrf_token() }}"
                            },
                            success: function(r) {
                                Swal.fire(r.status === 'success' ? 'Deleted' : 'Error',
                                    r.message, r.status);
                                if (r.status === 'success') $(document).trigger('bm:account-refresh');
                            },
                            error: function() {
                                Swal.fire('Error', 'Server error', 'error');
                            }
                        });
                    } else if (result.isDenied) {
                        $.ajax({
                            url: "{{ url('admin/finance/accounting/category/edit') }}/" +
                                id,
                            type: 'GET',
                            dataType: 'json',
                            success: function(res) {
                                if (res.status !== 'success') {
                                    Swal.fire('Error', res.message ||
                                        'Could not fetch data', 'error');
                                    return;
                                }

                                let data = res.data;
                                let heads = res.heads || []; // array of all heads
                                let selectedId = data.selected_head_id || null;

                                $('#edit_id').val(data.id);
                                $('#edit_subhead').val(data.subhead_name || '');

                                let $select = $('#edit_heads');
                                $select.empty();

                                // Populate all head options, and mark the one that matches selectedId
                                $.each(heads, function(i, head) {
                                    let isSelected = (String(head.id) ===
                                        String(selectedId));
                                    let opt = $('<option>', {
                                        value: head.id,
                                        text: head.name,
                                        selected: isSelected
                                    });
                                    $select.append(opt);
                                });

                                // If you use Select2, refresh it and ensure selected value is set
                                if ($.fn.select2) {
                                    // set the value explicitly in case select2 needs it
                                    $select.val(selectedId ? String(selectedId) : null)
                                        .trigger(
                                            'change');
                                }

                                $.blueValidationFeedback.clear($('#editForm'));

                                $('#editModal').modal('show');
                            },
                            error: function(xhr) {
                                Swal.fire('Error', 'Server error while fetching record',
                                    'error');
                            }
                        });
                    }
                });
            });

            // Unified table pagination and heading filters are managed by modern-account-directory.js.

        });
    </script>
    <script src="{{ asset('js/modern-account-directory.js') }}"></script>
@endsection
