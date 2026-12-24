@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}?v=2">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}?v=2">
<style>
.plot-editor .modal-dialog{max-width:950px;width:calc(100% - 34px);margin:24px auto}
.plot-editor .modal-content{border:0;border-radius:12px;overflow:hidden;box-shadow:0 20px 65px #132b4a35;display:flex;max-height:calc(100vh - 48px)}
.plot-editor .modal-header{background:#f5f9fe;border-bottom:1px solid #d1e0ed;padding:15px 20px;flex-shrink:0}
.plot-editor .modal-title{color:#173f6e;font-size:19px;font-weight:750}
.plot-editor .modal-body{overflow:auto;min-height:0;padding:18px 20px;overscroll-behavior:contain}
.plot-editor .modal-footer{position:sticky;bottom:0;background:#fafcff;border-top:1px solid #ccdae8;z-index:2;padding:12px 20px}
.plot-editor .modal-body form>.row{margin-bottom:3px}
.plot-editor .modal-body .row>.col-sm-3,.plot-editor .modal-body .row>.col-sm-6,.plot-editor .modal-body .row>.col-sm-12{margin-bottom:13px}
.plot-editor .modal-body .input-group{display:flex;flex-direction:column;align-items:stretch;width:100%;min-width:0}
.plot-editor .modal-body .input-group>.input-group{width:100%;display:flex;flex-direction:column}
.plot-editor .modal-body .input-group .fbox,.plot-editor .modal-body .form-group .fbox{display:block;width:100%;margin-bottom:6px;font-size:14px;font-weight:650;color:#29496b}
.plot-editor .modal-body .form-control{width:100%;min-width:0;height:40px;border:1px solid #b6c9dd;border-radius:6px;font-size:14px;padding:7px 11px}
.plot-editor .modal-body textarea.form-control{height:auto;min-height:87px}
.plot-editor .plot-section-heading{font-size:13px;font-weight:750;color:#215a98;margin:5px 0 12px}
.plot-editor select.tomselected,.plot-editor select.ts-hidden-accessible{display:none!important}
.plot-editor .ts-wrapper{width:100%;border:0!important;background:transparent!important;padding:0!important;box-shadow:none!important}
.plot-editor .ts-control{min-height:40px;border-color:#b6c9dd!important;border-radius:6px;font-size:14px}
@media(max-width:700px){.plot-editor .modal-dialog{width:calc(100% - 16px);margin:8px auto}.plot-editor .modal-content{max-height:calc(100vh - 16px)}.plot-editor .modal-body{padding:14px}}

.bm-plot-directory .bm-account-table tbody td{height:53px!important}
.bm-plot-directory .bm-account-table thead th{position:sticky;top:0;z-index:3}
.bm-plot-directory .bm-plot-toolbar-actions{display:flex;align-items:center;justify-content:flex-end;gap:8px;flex-wrap:wrap;padding:6px 12px}
.bm-plot-directory .bm-modern-export-toolbar .bm-plot-toolbar-actions{margin-left:auto!important;padding:0;justify-content:flex-end}
.bm-plot-directory .bm-modern-export-toolbar .bm-plot-toolbar-actions .btn{font-size:12px!important;border-radius:6px;padding:7px 12px;font-weight:650}
.bm-plot-directory .bm-account-table td:last-child{text-align:center;min-width:85px}
.bm-plot-directory .bm-account-table .btn-edit,.bm-plot-directory .bm-account-table .btn-delete{font-size:12px}
.bm-plot-directory .bm-account-table td:nth-child(4) a{font-weight:650}
.bm-plot-directory .bm-modern-export-toolbar .bm-modern-column-menu{order:0!important;margin-left:3px!important}
.bm-plot-directory .bm-modern-export-toolbar .bm-plot-toolbar-actions{order:20!important;margin-left:auto!important}
.bm-plot-directory .bm-account-table{min-width:1100px}
</style>
@endpush


@section('content')
    <div class="content-wrapper bm-modern-accounts bm-plot-directory" data-account-kind="hold-plot">
        <!-- Content Header (Page header) -->
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1 class="m-0">{{ $title }}</h1>
                    </div><!-- /.col -->
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Dashboard</a></li>
                            <li class="breadcrumb-item active">{{ $title }}</li>
                        </ol>
                    </div><!-- /.col -->
                </div><!-- /.row -->
            </div>
            <!-- /.container-fluid -->
        </div>
        <!-- /.content-header -->

        <!-- Main content -->
        <section class="content">
            <div class="container-fluid">
                <div class="row">
                    <div class="col-12">
                        <div class="card bm-account-card">
<div class="bm-modern-export-toolbar bm-export-placeholder" aria-label="Table tools loading">
                                <button type="button" class="bm-modern-export-btn" disabled>Copy</button>
                                <button type="button" class="bm-modern-export-btn" disabled>CSV</button>
                                <button type="button" class="bm-modern-export-btn" disabled>Excel</button>
                                <button type="button" class="bm-modern-export-btn" disabled>PDF</button>
                                <button type="button" class="bm-modern-export-btn" disabled>Print</button>
                                <button type="button" class="bm-modern-export-btn bm-modern-col-toggle" disabled>Column Visibility</button>
                            </div>
                            
                            @can('create plot')
                                <div class="bm-plot-toolbar-actions">
                                        <a href="#" class="btn btn-sm btn-primary" data-toggle="modal"
                                            data-target="#modal-tambah" data-backdrop="static" data-keyboard="false"><i
                                                class="fas fa-plus"></i> Put on Hold</a>
                                    </div>
                            @endcan
                            <!-- /.card-header -->
                            <div class="card-body table-responsive bm-account-table-wrap">
                                <table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th data-filter="choices">Unit Type</th>
                                            <th data-filter="choices">Unit Name</th>
                                            <th data-filter="choices">Size</th>
                                            <th data-filter="choices">Road</th>
                                            <th data-filter="choices">Booking Status</th>
                                            <th data-filter="choices">Status</th>
                                            <th>Reason</th>
                                            <th data-filter="choices">Hold Source</th>
                                            @canany(['update plot', 'delete plot'])
                                                <th>Action</th>
                                            @endcanany
                                        </tr>
                                    </thead>
                                    <tbody>
@include('admin.partials.table-skeleton-rows', ['rowCount'=>10,'columnWidths'=>auth()->user()->canAny(['update plot','delete plot']) ? [45,70,75,75,70,65,65,75,65,45] : [45,70,75,75,70,65,65,75,65]])
                                        @foreach ($data as $i)
                                            <tr>
                                                <td>{{ $loop->iteration }}</td>
                                                <td>{{ $i->type == 1 ? 'Residential' : Setting::getPlotType($i->type) }}</td>
                                                <td>
                                                    <a href="{{ route('project.plot.history', $i->id) }}" target="_blank">
                                                        {{ $i->name }}
                                                    </a>
                                                </td>

                                                <td>{{ $i->size }} {{ Setting::getUnitTypes($i->unit) }}</td>
                                                <td>{{ Setting::getRoadSide($i->road_id) }} </td>
                                                <td>{{ $i->sold ? 'Sold' : 'Held' }}</td>
                                                <td>{{ Setting::getStatus($i->is_active) }}</td>
                                                <td>{{ $i?->holdPlots?->reason ?? '' }}</td>
<td>{{ $i->holdPlots?->booking_id !== null ? 'Booking' : 'Manual' }}</td>
                                                @canany(['update plot', 'delete plot'])
                                                    <td>
                                                        @if ($i->sold == 0 && $i->holdPlots?->booking_id === null)
                                                            <div class="btn-group">
                                                                @can('delete plot')
                                                                    <button type="button" class="btn btn-sm btn-outline-danger bm-release-hold" title="Release hold"
                                                                        data-id="{{ $i->id }}"
                                                                        data-name="{{ $i->name }}"><i
                                                                            class="fas fa-unlock"></i></button>
                                                                @endcan
                                                            </div>
                                                        @endif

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
                            <!-- /.card-body -->
                        </div>

                        <!-- /.card -->


                    </div>
                    <!-- /.col -->
                </div>
                <!-- /.row -->
            </div><!-- /.container-fluid -->
        </section>
        <!-- /.content -->
    </div>
@endsection

@section('js')
<script src="{{ asset('js/modern-account-directory.js') }}?v=hold2"></script>
    <script>
        $(document).ready(function() {

            $(document).on("click", '.bm-release-hold', function() {
                let id = $(this).attr("data-id");
                let name = $(this).attr("data-name");
                $("#did").val(id);
                $("#delete-data").text(name);
                $('#modal-delete').modal({
                    backdrop: 'static',
                    keyboard: false,
                    show: true
                });
            });
        });
        $(document).ready(function() {
            let plotRequest;
            function fetch_plot_list(plot_type) {
                if(plotRequest) plotRequest.abort();
                $('#plot_id').empty().append($('<option>',{value:'',text:'Loading plots...'})).prop('disabled',true).trigger('change');
                $('#modal-tambah [type=submit]').prop('disabled',true);
                plotRequest = $.ajax({
                    url: '/admin/get-plots', // URL to your route
                    type: 'POST', // Use POST method for sending data
                    data: {
                        _token: '{{ csrf_token() }}', // Add CSRF token
                        plot_type: plot_type, // Pass project ID to server
                        allplots: true, // Pass project ID to server
                        project_id: '{{ getSelectedTown() }}'
                    },
                    success: function(data) {
                        $('#plot_id').empty();
                        $('#plot_id').append('<option value="">Select Plot</option>');
                        $.each(data, function(key, plot) {
                            $('#plot_id').append($('<option>',{value:plot.id,text:plot.name}));
                        });
                    },
                    error: function(xhr,status){if(status!=='abort')$('#plot_id').empty().append($('<option>',{value:'',text:'Unable to load plots'}));},
                    complete: function(xhr,status){if(status!=='abort'){
                            $('#plot_id').prop('disabled',false).trigger('change');
                            $('#modal-tambah [type=submit]').prop('disabled',false);
                        }}
                });
            }
            $(document).on("change", '#plot_type', function() {
                // Get selected project ID
                var plotType = $(this).val();
                // If a project is selected, fetch customers
                if (plotType) {
                    fetch_plot_list(plotType);
                } else {
                    if(plotRequest) plotRequest.abort();
                    $('#plot_id').prop('disabled',false).empty();
                    $('#modal-tambah [type=submit]').prop('disabled',false);
                    $('#plot_id').append('<option value="">Select Plot</option>').trigger('change');
                }
            });
        })
    </script>
@endsection

@section('modal')
    {{-- Modal Add --}}
    <div class="modal fade plot-editor" id="modal-tambah">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title">Put Plot on Hold</h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form action="{{ route('project.plot.hold') }}" method="POST"><div class="modal-body">
                        @csrf
                        <div class="row">
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <label class="fbox">Plot Type</label>
                                    <div class="input-group">
                                        <select class="form-control" name="type" id="plot_type" required>
                                            <option value="">Select Plot Type</option>
                                            <option value="1">Residential</option>
                                            <option value="2">Commercial</option>
                                        </select>
                                        @error('type')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <label class="fbox">Plots</label>
                                    <div class="input-group">
                                        <select class="form-control select2" name="plot_id" id="plot_id" required>
                                            <option value="">Select Plot</option>
                                        </select>
                                        @error('plot_id')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-sm-12">

                                <div class="form-group">
                                    <label class="fbox">Reason</label>
                                    <textarea class="form-control" rows="3" placeholder="Enter ..." spellcheck="false" name="reason" required>{{ old('reason') }}</textarea>
                                </div>
                            </div>

                        </div>

                </div>
                <div class="modal-footer justify-content-between">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary">Save</button>
                </div>
                </form>
            </div>
            <!-- /.modal-content -->
        </div>
        <!-- /.modal-dialog -->
    </div>
    {{-- Modal delete --}}
    <div class="modal fade" id="modal-delete">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title">Release Plot Hold</h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form action="{{ route('project.plot.unhold') }}" method="POST"><div class="modal-body">
                        @csrf
                        @method('DELETE')
                        <p class="modal-text">Are you sure you want to release the hold on this plot? <b id="delete-data"></b></p>
                        <input type="hidden" name="id" id="did">
                </div>
                <div class="modal-footer justify-content-between">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-danger">Release Hold</button>
                </div>
                </form>
            </div>
            <!-- /.modal-content -->
        </div>
        <!-- /.modal-dialog -->
    </div>
@endsection
