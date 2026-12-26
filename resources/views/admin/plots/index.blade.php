@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}?v=2">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}?v=2">
<style>
.plot-editor .modal-dialog{max-width:950px;width:calc(100% - 34px);margin:24px auto}
.plot-editor .modal-content{border:0;border-radius:12px;overflow:hidden;box-shadow:0 20px 65px #132b4a35;display:flex;max-height:calc(100vh - 48px)}
.plot-editor .modal-header{background:#f5f9fe;border-bottom:1px solid #d1e0ed;padding:15px 20px;flex-shrink:0}
.plot-editor .modal-title{color:#173f6e;font-size:19px;font-weight:750}
.plot-editor .modal-content>form{display:flex;flex-direction:column;min-height:0;overflow:hidden}
.plot-editor .modal-body{overflow:auto;min-height:0;padding:18px 20px;overscroll-behavior:contain}
.plot-editor .modal-footer{position:sticky;bottom:0;background:#fafcff;border-top:1px solid #ccdae8;z-index:2;padding:12px 20px}
.plot-editor .modal-body>.row{margin-bottom:3px}
.plot-editor .modal-body .row>.col-sm-3,.plot-editor .modal-body .row>.col-sm-6,.plot-editor .modal-body .row>.col-sm-12{margin-bottom:13px}
.plot-editor .modal-body .input-group{display:flex;flex-direction:column;align-items:stretch;width:100%;min-width:0}
.plot-editor .modal-body .input-group>.input-group{width:100%;display:flex;flex-direction:column}
.plot-editor .modal-body .input-group .fbox,.plot-editor .modal-body .form-group .fbox{display:block;width:100%;margin-bottom:6px;font-size:14px;font-weight:650;color:#29496b}
.plot-editor .modal-body .form-control{width:100%;min-width:0;height:40px;border:1px solid #b6c9dd;border-radius:6px;font-size:14px;padding:7px 11px}
.plot-editor .modal-body textarea.form-control{height:auto;min-height:87px}
.plot-editor .plot-section-heading{font-size:13px;font-weight:750;color:#215a98;margin:5px 0 12px}
.plot-editor .modal-body .row>.col-sm-4,.plot-editor .modal-body .row>.col-sm-5{margin-bottom:13px}
#bm-plot-block-manager .modal-content{border:1.5px solid #aabed4;border-radius:11px;overflow:hidden}
#bm-plot-block-manager .modal-header{background:#f0f6ff;border-bottom:1.5px solid #b4c9df}
#bm-plot-block-manager .bm-plot-block-list{max-height:42vh;overflow:auto}
#bm-plot-block-manager .bm-plot-block-list th,#bm-plot-block-manager .bm-plot-block-list td{border-color:#b9cbdc;padding:10px;vertical-align:middle;font-size:14px}
#bm-plot-block-manager .bm-plot-block-list th{position:sticky;top:0;background:#eaf2f9;z-index:1}
#bm-plot-block-manager .bm-plot-block-list tbody tr:nth-child(even){background:#edf4fa}
#bm-plot-block-manager .bm-block-actions{white-space:nowrap}
#bm-plot-block-manager .bm-block-actions .btn{margin-left:4px}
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
.bm-plot-directory .bm-modern-export-toolbar .bm-modern-column-menu{order:10!important;margin-left:3px!important}
.bm-plot-directory .bm-modern-export-toolbar .bm-plot-toolbar-actions{order:20!important;margin-left:auto!important}
.bm-plot-directory .bm-account-table{min-width:1100px}
</style>
@endpush

@section('content')
    <div class="content-wrapper bm-modern-accounts bm-plot-directory" data-account-kind="plot">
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
                            {{-- Keep actions outside the replaceable placeholder. Old cached
                                 toolbar scripts must never delete an authorized Add button. --}}
                            <div class="bm-plot-toolbar-actions">
                                <a href="{{ route('project.plot.map') }}" class="btn btn-sm btn-outline-primary">
                                    <i class="fas fa-map-marked-alt mr-1"></i> Interactive Plot Map
                                </a>
                                @if($plotFlags['block'])
                                    @canany(['create plot', 'update plot', 'delete plot'])
                                        <button type="button" class="btn btn-sm btn-outline-primary bm-manage-plot-blocks">
                                            <i class="fas fa-tags mr-1" aria-hidden="true"></i>Manage Blocks
                                        </button>
                                    @endcanany
                                @endif
                                @can('create plot')
                                <a href="#" class="btn btn-sm btn-success btn-add-plot" data-toggle="modal" data-target="#modal-tambah" data-backdrop="static" data-keyboard="false"><i class="fas fa-plus"></i> Add</a>
                                @endcan
                            </div>
                            @if(!empty($plotDirectoryFilters))
                                <div class="alert alert-info py-1 px-3 mb-1" role="status">Directory filters:
                                    @foreach($plotDirectoryFilters as $label=>$value) @if($value) <strong>{{ ucfirst($label) }}: {{ $value }}</strong> · @endif @endforeach
                                    <a href="{{ route('project.plot.index') }}">Clear directory filters</a>
                                </div>
                            @endif
                            <!-- /.card-header -->
                            <div class="card-body table-responsive bm-account-table-wrap">
                                <table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            
                                            <th>Plot Type</th>
                                            <th>Plot Number</th>
                                            <th>Size</th>
                                            <th>Rate per Unit</th>
                                            <th>Road</th>
                                            <th>Sold</th>
                                            <th>Status</th>
                                            @canany(['update plot', 'delete plot'])
                                                <th>Action</th>
                                            @endcanany
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @for($skeletonIndex = 0; $skeletonIndex < 6; $skeletonIndex++)
                                        <tr class="bm-cell-skeleton-row" aria-hidden="true">
                                            @for($column = 0; $column < 8; $column++)<td><span class="bm-cell-skeleton"></span></td>@endfor
                                            @canany(['update plot','delete plot'])<td><span class="bm-cell-skeleton"></span></td>@endcanany
                                        </tr>
                                        @endfor

                                        @foreach ($data as $i)
                                            <tr>
                                                <td>{{ $loop->iteration }}</td>
                                                <td>{{ ['1'=>'Residential','2'=>'Commercial','3'=>'Others'][(string)$i->type] ?? 'Others' }}</td>
                                                <td>
                                                    <a href="{{ route('project.plot.history', $i->id) }}" target="_blank">
                                                        {{ $i->name }}
                                                    </a>
                                                </td>

                                                <td>{{ str_contains((string)$i->size,'.') ? rtrim(rtrim((string)$i->size,'0'),'.') : $i->size }} {{ Setting::getUnitTypes($i->unit) }}</td>
                                                @php($purchaseRate = ($purchaseRates ?? collect())->get($i->id))
                                                <td data-order="{{ $i->amount ?? 0 }}">
                                                    @if((float)($i->amount ?? 0) === 0.0)
                                                        <span class="text-muted">Sale rate not set</span>
                                                    @else
                                                        {{ number_format($i->amount ?? 0, 2) }}
                                                    @endif
                                                    @if($purchaseRate)
                                                        <small class="d-block text-muted">Purchase rate: {{ number_format($purchaseRate->unit_rate, 2) }} / {{ Setting::getUnitTypes($purchaseRate->unit) }}</small>
                                                    @endif
                                                </td>
                                                <td>{{ Setting::getRoadSide($i->road_id) }} </td>
                                                <td>{{ Setting::sale_status($i->sold) }}</td>
                                                <td>{{ Setting::getStatus($i->is_active) }}</td>
                                                @canany(['update plot', 'delete plot'])
                                                    <td>
                                                        @can('update plot')
                                                            <button type="button" class="btn btn-sm btn-outline-primary bm-assign-plot-map mb-1"
                                                                data-plot-id="{{ $i->id }}" data-plot-name="{{ $i->name }}"
                                                                title="{{ $i->map_polygon ? 'Edit map assignment' : 'Assign plot on map' }}">
                                                                <i class="fas fa-map-marker-alt mr-1"></i>{{ $i->map_polygon ? 'Edit Tag' : 'Assign Plot' }}
                                                            </button>
                                                        @endcan
                                                        @if ($i->sold == 0)
                                                            <div class="btn-group">
                                                                @can('update plot')
                                                                    <button class="btn btn-sm btn-primary btn-edit"
                                                                        data-id="{{ $i->id }}"><i
                                                                            class="fas fa-pencil-alt"></i></button>
                                                                @endcan
                                                                @can('delete plot')
                                                                    <button class="btn btn-sm btn-danger btn-delete"
                                                                        data-id="{{ $i->id }}"
                                                                        data-name="{{ $i->name }}"><i
                                                                            class="fas fa-trash"></i></button>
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
    <script src="{{ asset('js/modern-account-directory.js') }}?v=plots1"></script>
    <script src="{{ asset('js/plot-classification.js') }}?v=3"></script>

    @if ($errors->any())
        <script>
            $(document).ready(function() {
                $('#modal-tambah').modal('show');
            });
        </script>
    @endif

    <script>
        $(document).ready(function() {
            $(document).on("click", '.btn-edit', function() {
                let id = $(this).attr("data-id");
                $('#modal-loading').modal({
                    backdrop: 'static',
                    keyboard: false,
                    show: true
                });
                $.ajax({
                    url: "{{ route('project.plot.show') }}",
                    type: "POST",
                    dataType: "JSON",
                    data: {
                        id: id,
                        _token: "{{ csrf_token() }}"
                    },
                    success: function(data) {
                        var data = data.data;
                        $("#edit_amount").val(data.amount ?? '0.00');
                        $("#project_id").val(data.project_id);
                        $("#old_project").val(data.project_id);
                        $("#type").val(data.type);
                        $("#is_active").val(data.is_active);
                        $("#name").val(data.name);
                        $("#size").val(data.size);
                        $("#unit").val(data.unit);
                        $("#is_corner").val(data.is_corner);
                        $("#road_id").val(data.road_id);
                        $("#facing_id").val(data.facing_id);
                        $("#modal-edit [name=description]").val(data.description || "");
                        $(document).trigger('bm:plot-classification-edit', [data]);
                        

                        $("#id").val(data.id);
                        $('#modal-loading').modal('hide');
                        $('#modal-edit').modal({
                            backdrop: 'static',
                            keyboard: false,
                            show: true
                        });
                    },
                    error: function(xhr) {
                        $('#modal-loading').modal('hide');
                        $.blueUiFeedback.failure($(),xhr,'Unable to load plot details.');
                    }
                });
            });

            $('#modal-tambah,#modal-edit').on('show.bs.modal',function(){
                $.blueValidationFeedback.clear($(this).find('form'));
            });
            var plotBusy=false;
            $('#modal-tambah form,#modal-edit form,#modal-delete form').on('submit.plotFeedback',function(event){
                event.preventDefault();
                var $form=$(this),$modal=$form.closest('.modal'),$button=$modal.find('[type=submit]').first(),label=$button.html();
                if(plotBusy||!$.blueUiFeedback.validate($form))return;
                var deleting=$modal.attr('id')==='modal-delete',creating=$modal.attr('id')==='modal-tambah';
                plotBusy=true;$button.prop('disabled',true);
                function release(){plotBusy=false;$button.prop('disabled',false).html(label);}
                function save(){
                    $button.text('Saving...');
                    $.ajax({url:$form.attr('action'),type:'POST',data:new FormData($form[0]),processData:false,contentType:false,dataType:'json',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}})
                    .done(function(result){
                        if(!result.success){if(creating)$.blueUiFeedback.reportForm($form,'create-plot','error',result.message||'Unable to save plot.');$.blueUiFeedback.notify('error',result.message||'Unable to save plot.');return;}
                        if(creating)$.blueUiFeedback.reportForm($form,'create-plot',result.plot_id?'success':'unknown',result.plot_id?(result.message||'Plot saved.'):'Server did not confirm plot creation. Check the original page.');
                        $modal.modal('hide');
                        if($modal.attr('id')==='modal-tambah')$form[0].reset();
                        $(document).trigger('bm:account-refresh',[true]);
                        $.blueUiFeedback.notify('success',result.message).then(function(){
                            if(result.tag_on_map)$(document).trigger('bm:plot-tag',[result.plot_id]);
                        });
                    }).fail(function(xhr){if(creating)$.blueUiFeedback.reportFormFailure($form,'create-plot',xhr,'Unable to save plot. Check the validation or error message.');$.blueUiFeedback.failure($form,xhr,'Unable to complete plot action.');}).always(release);
                }
                if(deleting){save();return;}
                var confirmation={title:'Confirm save',text:'Save this plot?',confirmText:'Save'};
                (creating?$.blueUiFeedback.confirmForm($form,confirmation,'create-plot'):$.blueUiFeedback.confirm(confirmation)).then(function(confirmed){
                    if(confirmed)save();else release();
                },release);
            });

            $(document).on("click", '.btn-add-plot', function() {
                $("#amount").val('0.00');
                
            });

            

            $(document).on("click", '.btn-delete', function() {
                let id = $(this).attr("data-id");
                let name = $(this).attr("data-name");
                $("#did").val(id);
                $("#delete-data").html(name);
                $('#modal-delete').modal({
                    backdrop: 'static',
                    keyboard: false,
                    show: true
                });
            });
        });
    </script>
@endsection

@push('script')
<script>
$(function(){
    var $modal=$('#bm-plot-tag-modal'),$frame=$('#bm-plot-tag-frame');
    if(!$modal.length)return;
    var base=@json(route('project.plot.map'));
    function openPlotTag(id,name){
        if(!id)return;
        $('#bm-plot-tag-title').text('Assign Plot on Map · '+(name||'Plot'));
        $frame.attr('src',base+'?plot='+encodeURIComponent(id)+'&embed=1');
        $modal.modal({backdrop:'static',keyboard:false,show:true});
    }
    $(document).on('click','.bm-assign-plot-map',function(){
        openPlotTag($(this).attr('data-plot-id'),$(this).attr('data-plot-name'));
    });
    $(document).on('bm:plot-tag',function(event,id){openPlotTag(id,'New Plot');});
    $modal.on('hidden.bs.modal',function(){$frame.attr('src','about:blank');});
    window.addEventListener('message',function(event){
        if(event.origin!==window.location.origin||event.source!==$frame[0].contentWindow)return;
        if(event.data&&event.data.event==='plot-map-saved'){
            $modal.modal('hide');
            $(document).trigger('bm:account-refresh',[true]);
        }
    });
    var query=new URLSearchParams(window.location.search),newPlot=query.get('tag_plot');
    if(newPlot && /^\d+$/.test(newPlot)) {
        var row=$('.bm-assign-plot-map').filter(function(){return $(this).attr('data-plot-id')===newPlot;}).first();
        openPlotTag(newPlot,row.attr('data-plot-name')||'New Plot');
        query.delete('tag_plot');
        history.replaceState(null,'',window.location.pathname+(query.toString()?'?'+query.toString():''));
    }
});
</script>
@endpush

@section('modal')
    @include('admin.plots.block-manager')
    {{-- Modal Add --}}
    @can('update plot')
    <div class="modal fade" id="bm-plot-tag-modal" tabindex="-1" role="dialog" aria-labelledby="bm-plot-tag-title" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered" style="max-width:96vw" role="document">
            <div class="modal-content" style="height:min(91vh,920px);border-radius:11px;overflow:hidden">
                <div class="modal-header py-2 bg-light">
                    <h5 class="modal-title font-weight-bold" id="bm-plot-tag-title">Assign Plot on Master Map</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
                </div>
                <div class="modal-body p-0" style="min-height:0;flex:1">
                    <iframe id="bm-plot-tag-frame" title="Interactive plot boundary assignment" style="width:100%;height:100%;border:0" loading="lazy"></iframe>
                </div>
                <div class="modal-footer py-2"><small class="text-muted mr-auto">Select the SVG boundary, then Save Boundary. Existing bookings remain unchanged.</small>
                    <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Close</button></div>
            </div>
        </div>
    </div>
    @endcan
    <div class="modal fade plot-editor" id="modal-tambah">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title">Add Plot</h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form action="{{ route('project.plot.store') }}" data-ajax="off" novalidate method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    
                        @csrf
                        <div class="row">
                            <div class="col-sm-6">

                                <div class="input-group">
                                    <label class="fbox">Project</label>
                                    <div class="input-group">
                                        <select class="form-control" disabled aria-label="Selected Project">
                                            @foreach (Setting::get_active_project(getSelectedTown()) as $v)
                                                <option value="{{ $v->id }}">{{ $v->project }}</option>
                                            @endforeach
                                        </select>
                                        <input type="hidden" name="project_id" value="{{ getSelectedTown() }}">
                                        @error('project_id')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <label class="fbox">Plot Type</label>
                                    <div class="input-group">
                                        <select class="form-control" name="type" required>
                                            
                                                <option value="1">Residential</option><option value="2">Commercial</option><option value="3">Others</option>
                                            
                                        </select>
                                        @error('type')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-sm-3">
                                <div class="input-group">
                                    <label class="fbox">Plot Number</label>
                                    <div class="input-group">
                                        <input type="text" class="form-control @error('name') is-invalid @enderror"
                                            placeholder="e.g. A-10" name="name" required maxlength="255" value="{{ old('name') }}">
                                        @error('name')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="col-sm-3">

                                <div class="input-group">
                                    <label class="fbox">Plot Size</label>
                                    <div class="input-group">
                                        <input type="text" class="form-control @error('size') is-invalid @enderror"
                                            placeholder="e.g. 5" name="size" required inputmode="decimal" value="{{ old('size') }}">
                                        
                                        @error('size')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-3">

                                <div class="input-group">
                                    <label class="fbox">Size Unit</label>
                                    <div class="input-group">
                                        <select class="form-control" name="unit" required>
                                            
                                                <option value="1">Square Feet</option><option value="2">Marla</option><option value="3">Kanal</option>
                                            

                                        </select>
                                        
                                        @error('unit')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-3">
                                <div class="input-group">
                                    <label class="fbox">Rate per Unit (Marla / Sq ft / Kanal)</label>
                                    <div class="input-group">
                                        <input type="text" id="amount"
                                            class="form-control @error('amount') is-invalid @enderror"
                                            placeholder="Rate per selected unit" name="amount" required
                                            value="{{ old('amount', '0.00') }}">
                                        @error('amount')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-3">
                                <div class="input-group">
                                    <label class="fbox">Corner </label>
                                    <div class="input-group">
                                        <select class="form-control" name="is_corner" required>
                                            <option value="1">Yes</option>
                                            <option value="0" selected>No</option>
                                        </select>
                                        @error('is_corner')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            @include('admin.plots.classification-fields', ['classificationEditor' => 'add'])
                        </div>

                        <div class="row">
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <label class="fbox">Road Size</label>
                                    <div class="input-group">
                                        <select class="form-control" name="road_id" required>
                                            @foreach (Setting::get_active_roads() as $v)
                                                <option value="{{ $v->id }}">{{ $v->name }}</option>
                                            @endforeach

                                        </select>
                                        @error('road_id')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="col-sm-6">

                                <div class="input-group">
                                    <label class="fbox">Front Facing</label>
                                    <div class="input-group">
                                        <select class="form-control" name="facing_id" required>
                                            @foreach (Setting::get_active_facing() as $v)
                                                <option value="{{ $v->id }}">{{ $v->name }}</option>
                                            @endforeach
                                        </select>
                                        @error('facing_id')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                        </div>

                        <div class="form-group border rounded p-2">
                            <label class="mb-0" style="font-size:14px;font-weight:650">
                                <input type="checkbox" name="tag_on_map" value="1">
                                Tag this plot on the master map after saving
                            </label>
                            <div class="small text-muted">Save plot first; its map boundary is linked in the interactive map dialog.</div>
                        </div>
                        <div class="row">
                            <div class="col-sm-12">

                                <div class="form-group">
                                    <label class="fbox">Description / Notes</label>
                                    <textarea class="form-control" rows="3" placeholder="Enter ..." spellcheck="false" name="description"></textarea>
                                </div>
                            </div>

                        </div>


                        <div class="input-group">
                            <label class="fbox">Status</label>
                            <div class="input-group">
                                <select class="form-control" name="is_active" required>
                                    <option value="1">Active</option>
                                    <option value="0">Disable</option>
                                </select>
                                @error('is_active')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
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
    {{-- Modal Update --}}
    <div class="modal fade plot-editor" id="modal-edit">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title">Edit Plot</h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form action="{{ route('project.plot.update') }}" data-ajax="off" novalidate method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    
                        @csrf
                        @method('PUT')
                        <div class="row">
                            <div class="col-sm-6">

                                <div class="input-group">
                                    <label class="fbox">Project</label>
                                    <div class="input-group">
                                        <select class="form-control" disabled aria-label="Selected Project" id="project_id">
                                            @foreach (Setting::get_active_project(getSelectedTown()) as $v)
                                                <option value="{{ $v->id }}">{{ $v->project }}</option>
                                            @endforeach
                                        </select>
                                        <input type="hidden" name="project_id" value="{{ getSelectedTown() }}">
                                        @error('project_id')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <label class="fbox">Plot Type</label>
                                    <div class="input-group">
                                        <select class="form-control" name="type" required id="type">
                                            
                                                <option value="1">Residential</option><option value="2">Commercial</option><option value="3">Others</option>
                                            
                                        </select>
                                        @error('type')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                    
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-sm-3">
                                <div class="input-group">
                                    <label class="fbox">Plot Number</label>
                                    <div class="input-group">
                                        <input readonly id="name" type="text"
                                            class="form-control @error('name') is-invalid @enderror"
                                            placeholder="e.g. A-10" name="name" required maxlength="255" value="{{ old('name') }}">
                                        @error('name')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="col-sm-3">

                                <div class="input-group">
                                    <label class="fbox">Plot Size</label>
                                    <div class="input-group">
                                        <input id="size" type="text"
                                            class="form-control @error('size') is-invalid @enderror"
                                            placeholder="e.g. 5" name="size" required value="{{ old('size') }}">
                                        
                                        @error('size')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-3">

                                <div class="input-group">
                                    <label class="fbox">Size Unit</label>
                                    <div class="input-group">
                                        <select class="form-control" name="unit" required id="unit">
                                            
                                                <option value="1">Square Feet</option><option value="2">Marla</option><option value="3">Kanal</option>
                                            

                                        </select>
                                        
                                        @error('unit')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-3">
                                <div class="input-group">
                                    <label class="fbox">Rate per Unit (Marla / Sq ft / Kanal)</label>
                                    <div class="input-group">
                                        <input id="edit_amount" type="text"
                                            class="form-control @error('amount') is-invalid @enderror"
                                            placeholder="Rate per selected unit" name="amount" required
                                            value="{{ old('amount', '0.00') }}">
                                        @error('amount')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-3">
                                <div class="input-group">
                                    <label class="fbox">Corner </label>
                                    <div class="input-group">
                                        <select class="form-control" name="is_corner" required id="is_corner">
                                            <option value="1">Yes</option>
                                            <option value="0" selected>No</option>
                                        </select>
                                        @error('is_corner')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            @include('admin.plots.classification-fields', ['classificationEditor' => 'edit'])
                        </div>

                        <div class="row">
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <label class="fbox">Road Size</label>
                                    <div class="input-group">
                                        <select class="form-control" name="road_id" required id="road_id">
                                            @foreach (Setting::get_active_roads() as $v)
                                                <option value="{{ $v->id }}">{{ $v->name }}</option>
                                            @endforeach

                                        </select>
                                        @error('road_id')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                            <div class="col-sm-6">

                                <div class="input-group">
                                    <label class="fbox">Front Facing</label>
                                    <div class="input-group">
                                        <select class="form-control" name="facing_id" required id="facing_id">
                                            @foreach (Setting::get_active_facing() as $v)
                                                <option value="{{ $v->id }}">{{ $v->name }}</option>
                                            @endforeach
                                        </select>
                                        @error('facing_id')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                        </div>

                        <div class="row">
                            <div class="col-sm-12">

                                <div class="form-group">
                                    <label class="fbox">Textarea</label>
                                    <textarea class="form-control" rows="3" placeholder="Enter ..." spellcheck="false" name="description"></textarea>
                                </div>
                            </div>

                        </div>


                        <div class="input-group">
                            <label class="fbox">Status</label>
                            <div class="input-group">
                                <select class="form-control" name="is_active" required id="is_active">
                                    <option value="1">Active</option>
                                    <option value="0">Disable</option>
                                </select>
                                @error('is_active')
                                    <div class="invalid-feedback">{{ $message }}</div>
                                @enderror
                            </div>
                        </div>




                </div>
                <div class="modal-footer justify-content-between">
                    <input type="hidden" name="id" id="id">
                    <input type="hidden" name="old_project" id="old_project">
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
                    <h4 class="modal-title">Clear Data</h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form action="{{ route('project.plot.destroy') }}" data-ajax="off" novalidate method="POST" enctype="multipart/form-data">
                <div class="modal-body">
                    
                        @csrf
                        @method('DELETE')
                        <p class="modal-text">Are you sure you want to delete? <b id="delete-data"></b></p>
                        <input type="hidden" name="id" id="did">
                </div>
                <div class="modal-footer justify-content-between">
                    <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-danger">Delete</button>
                </div>
                </form>
            </div>
            <!-- /.modal-content -->
        </div>
        <!-- /.modal-dialog -->
    </div>
@endsection
