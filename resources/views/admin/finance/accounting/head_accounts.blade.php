@extends('admin.layouts.master')
@push('style')<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">@endpush
@section('content')
    <div class="content-wrapper bm-modern-accounts" data-account-kind="head">
        <!-- Content Header (Page header) -->
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1 class="m-0">{{ $title }}</h1>
                    </div><!-- /.col -->
                    <div class="col-sm-6">
                        @can('read accounting')
                        <button type="button" class="btn btn-sm btn-outline-primary mr-2" id="bm-manage-account-types"><i class="fas fa-tags mr-1"></i> Manage Types</button>
                        @endcan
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
                            @can('create accounting')
                                <div class="card-header bm-account-create-source">
                                    {{-- <h3 class="card-title">
                                        <a href="#" class="btn btn-sm btn-success" data-toggle="modal" data-target="#modal-tambah" data-backdrop="static" data-keyboard="false"><i class="fas fa-plus"></i> Add</a>
                                    </h3> --}}
                                    <div>
                                        <form action="{{ route('accounting.head_store') }}" method="POST"
                                            enctype="multipart/form-data">
                                            @csrf
                                            <div class="row">
                                                <div class="col-sm-6">
                                                    <div class="input-group">
                                                        <label class="fbox">Head Account Name</label>
                                                        <div class="input-group">
                                                            <input type="text"
                                                                class="form-control @error('name') is-invalid @enderror"
                                                                placeholder="Head Account Name" name="name" required maxlength="255"
                                                                value="{{ old('name') }}">
                                                            @error('name')
                                                                <div class="invalid-feedback">{{ $message }}</div>
                                                            @enderror
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="col-sm-3">
                                                    <div class="input-group">
                                                        <label>Type</label>
                                                        <div class="input-group">
                                                            <select class="form-control" name="acct_type">
                                                                <option value="">Pending — Assign Later</option>
                                                                @foreach ($accountTypes as $type)
                                                                    <option value="{{ $type->id }}"
                                                                        {{ old('acct_type') == $type->id ? 'selected' : '' }}>
                                                                        {{ $type->name }}
                                                                    </option>
                                                                @endforeach
                                                            </select>
                                                            @error('is_active')
                                                                <div class="invalid-feedback">{{ $message }}</div>
                                                            @enderror
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="col-sm-3">
                                                    <div class="input-group">
                                                        <label>Status</label>
                                                        <div class="input-group">
                                                            <select class="form-control" name="is_active">
                                                                <option value="1">Active</option>
                                                                <option value="0">Disable</option>
                                                            </select>
                                                            @error('is_active')
                                                                <div class="invalid-feedback">{{ $message }}</div>
                                                            @enderror
                                                        </div>
                                                    </div>
                                                </div>

                                            </div>

                                            <div class="modal-footer justify-content-between">
                                                <button type="submit" class="btn btn-primary">Save</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            @endcan
                            <!-- /.card-header -->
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
                                            <th>Name</th>
                                            <th>Type</th>
                                            <th>Status</th>
                                            <th>Created</th>
                                            @canany(['update accounting','delete accounting'])
                                                <th>Action</th>
                                            @endcanany
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @for ($skeletonIndex = 0; $skeletonIndex < 6; $skeletonIndex++)
                                            <tr class="bm-cell-skeleton-row" aria-hidden="true">
                                                <td><span class="bm-cell-skeleton"></span></td>
                                                <td><span class="bm-cell-skeleton"></span></td>
                                                <td><span class="bm-cell-skeleton"></span></td>
                                                <td><span class="bm-cell-skeleton"></span></td>
                                                <td><span class="bm-cell-skeleton"></span></td>
                                                @canany(['update accounting','delete accounting'])<td><span class="bm-cell-skeleton"></span></td>@endcanany
                                            </tr>
                                        @endfor
                                        @foreach ($data as $i)
                                            <tr>
                                                <td>{{ $loop->iteration }}</td>
                                                <td>
                                                    {{ $i->name }}
                                                </td>
                                                <td>
                                                    @php $effectiveType = $accountTypeAssignments->has($i->id) ? $accountTypeAssignments->get($i->id) : $i->acct_type; @endphp
                                                    @if($effectiveType && isset($typeNames[$effectiveType]))
                                                        {{ $typeNames[$effectiveType] }}
                                                    @else
                                                        <span class="badge badge-warning px-2 py-1">Pending</span>
                                                    @endif
                                                </td>
                                                <td><span class="bm-account-status {{ (int) $i->is_active === 1 ? '' : 'inactive' }}">{{ (int) $i->is_active === 1 ? 'Active' : 'Inactive' }}</span></td>
                                                <td>{{ optional($i->created_at)->format('Y-m-d H:i:s') }}</td>
                                                @canany(['update accounting','delete accounting'])
                                                    <td>
                                                        <div class="btn-group">
                                                            @can('update accounting')
                                                                <button class="btn btn-sm btn-primary btn-edit"
                                                                    data-id="{{ $i->id }}"><i
                                                                        class="fas fa-pencil-alt"></i></button>
                                                            @endcan
                                                            @can('delete accounting')
                                                                <button class="btn btn-sm btn-danger btn-delete"
                                                                    data-id="{{ $i->id }}"
                                                                    data-name="{{ $i->name }}"><i
                                                                        class="fas fa-trash"></i></button>
                                                            @endcan
                                                        </div>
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
                    url: "{{ route('accounting.head_show') }}",
                    type: "POST",
                    dataType: "JSON",
                    data: {
                        id: id,
                        _token: "{{ csrf_token() }}"
                    },
                    success: function(data) {
                        
                        var data = data.data;
                        $("#name").val(data.name);
                        $("#id").val(data.id);
                        $('#modal-edit [name="is_active"]').val(String(data.is_active));
                        $('#head_status_change_reason').val('');
                        $("#acct_type").val(data.acct_type == null ? '' : String(data.acct_type)); // ✅ This sets the correct option selected
                        $('#modal-loading').modal('hide');
                        $('#modal-edit').modal({
                            backdrop: 'static',
                            keyboard: false,
                            show: true
                        });
                    },
                });
            });

            $(document).on("click", '.btn-delete', function() {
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
    </script>
    <script src="{{ asset('js/modern-account-directory.js') }}"></script>
@endsection

@push('style')
<style>
#bm-types-modal .modal-content{border:1.5px solid #aabed4;border-radius:11px;overflow:hidden}
#bm-types-modal .modal-header{background:#f0f6ff;border-bottom:1.5px solid #b4c9df}
#bm-types-modal .bm-types-list{max-height:42vh;overflow-y:auto}
#bm-types-modal .bm-types-list td,#bm-types-modal .bm-types-list th{padding:10px;border-color:#b9cbdc;vertical-align:middle;font-size:14px}
#bm-types-modal .bm-types-list tr:nth-child(even){background:#edf4fa}
#bm-types-modal .bm-type-btns{white-space:nowrap}
#bm-types-modal .bm-type-btns .btn{margin-left:4px}
</style>
@endpush
@push('script')
<script>
$(function(){
    var $modal=$('#bm-types-modal'),$tbody=$('#bm-types-rows'),$form=$('#bm-type-form');
    if(!$modal.length)return;
    var listingUrl=@json(route('accounting.types.index')),
        createUrl=@json(route('accounting.types.store')),
        actionBase=@json(url('admin/finance/accounting/account-types')),
        csrf=@json(csrf_token()),
        busy=false;
    function toast(msg,error){$.blueUiFeedback.notify(error?'error':'success',msg);}

    function err(xhr){return $.financeVoucherFeedback.error(xhr,'Unable to complete the request.');}
    function render(types){
        $tbody.empty();
        $.each(types,function(_,t){
            var $tr=$('<tr>'),
                $name=$('<td>').text(t.name),
                $scope=$('<td>').text(t.global?'Global · All Projects':'Current Project'),
                $status=$('<td>').text(t.status?'Active':'Inactive'),
                $actions=$('<td>',{'class':'bm-type-btns text-right'});
            @can('update accounting')
            $actions.append($('<button>',{type:'button','class':'btn btn-sm btn-outline-primary bm-edit-type'}).text('Edit').data('type',t));
            @endcan
            if(t.global){
                $actions.append($('<span>',{'class':'text-muted small ml-2',title:'Global type cannot be deleted'}).text('No Delete'));
            }else{
                @can('delete accounting')
                $actions.append($('<button>',{type:'button','class':'btn btn-sm btn-outline-danger bm-delete-type'}).text('Delete').data('type',t));
                @endcan
            }
            $tr.append($name,$scope,$status,$actions);
            $tbody.append($tr);
        });
        if(!types.length)$tbody.append($('<tr>').append($('<td>',{colspan:4,'class':'text-center py-3'}).text('No account types found.')));
        var active=types.filter(function(t){return !!t.status;});
        $('select[name=acct_type]').each(function(){
            var chosen=$(this).val(),$select=$(this);
            $select.empty().append($('<option>',{value:''}).text('Pending — Assign Later'));
            $.each(active,function(_,t){$select.append($('<option>').val(t.id).text(t.name));});
            if($select.find('option[value="'+chosen+'"]').length)$select.val(chosen);
        });
    }
    function refresh(){
        var stop=$.blueTableSkeleton.begin($tbody,{directory:true,columns:4,rows:5});
        return $.getJSON(listingUrl).done(function(data){render(data.types||[]);})
          .fail(function(xhr){toast(err(xhr),true);}).always(stop);
    }
    $('#bm-manage-account-types').on('click',function(){
        $.blueValidationFeedback.clear($form);$form[0].reset();$form.find('[name=id]').val('');
        $form.find('[name=status]').val('1');
        $('#bm-type-form-title').text('Add Project Type');
        $modal.modal('show');refresh();
    });
    $tbody.on('click','.bm-edit-type',function(){
        var t=$(this).data('type');
        $.blueValidationFeedback.clear($form);
        $form.find('[name=id]').val(t.id);
        $form.find('[name=name]').val(t.name);
        $form.find('[name=status]').val(String(t.status));
        $('#bm-type-form-title').text(t.global?'Edit Global Type · All Projects':'Edit Project Type');
        $form.find('[name=name]').trigger('focus');
    });
    $form.attr('novalidate','novalidate').on('submit',function(e){
        e.preventDefault();e.stopImmediatePropagation();
        if(busy)return;
        var id=$form.find('[name=id]').val(),name=$.trim($form.find('[name=name]').val());
        if(!$.blueUiFeedback.validate($form))return;
        busy=true;$form.find('button[type=submit]').prop('disabled',true);
        function finish(){busy=false;$form.find('button[type=submit]').prop('disabled',false);}
        $.blueUiFeedback.confirm({title:'Confirm save',text:'Save this account type?',confirmText:'Save'}).then(function(confirmed){
        if(!confirmed){finish();return;}
        $.ajax({url:id?actionBase+'/'+encodeURIComponent(id):createUrl,
            method:id?'PUT':'POST',headers:{Accept:'application/json','X-CSRF-TOKEN':csrf},
            data:{name:name,status:$form.find('[name=status]').val()},dataType:'json'
        }).done(function(res){
            toast(res.message||'Type saved.',false);
            $form[0].reset();$form.find('[name=id]').val('');
            $('#bm-type-form-title').text('Add Project Type');
            refresh().done(function(){
                if(res.type && res.type.status && $modal.is(':visible')) {
                    $('select[name=acct_type]').filter(':visible').val(String(res.type.id));
                }
            });
        }).fail(function(xhr){$.blueUiFeedback.failure($form,xhr,'Unable to save account type.');})
          .always(finish);
        },finish);
    });
    $tbody.on('click','.bm-delete-type',function(){
        if(busy)return;
        var t=$(this).data('type'),$button=$(this);
        busy=true;$button.prop('disabled',true);
        function finish(){busy=false;$button.prop('disabled',false);}
        $.blueUiFeedback.confirm({title:'Delete unused type?',text:t.name,confirmText:'Delete'}).then(function(confirmed){
            if(!confirmed){finish();return;}
            $.ajax({url:actionBase+'/'+encodeURIComponent(t.id),method:'DELETE',
                headers:{Accept:'application/json','X-CSRF-TOKEN':csrf}
            }).done(function(res){toast(res.message||'Type deleted.',false);refresh();})
              .fail(function(xhr){toast(err(xhr),true);}).always(finish);
        },finish);
    });
});
</script>
@endpush
@section('modal')
    <div class="modal fade" id="bm-types-modal" tabindex="-1" role="dialog" aria-labelledby="bm-types-title" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title font-weight-bold" id="bm-types-title">Manage Account Types</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
                <div class="modal-body">
                    <p class="text-muted small">The six standard chart categories are shared across projects. Global types can be edited but not deleted; name and status changes affect all projects. Legacy types may remain for existing account history. Custom types belong only to the selected project.</p>
                    @canany(['create accounting','update accounting'])
                    <form id="bm-type-form" class="border rounded p-3 mb-3" data-ajax="off">
                        <div class="font-weight-bold mb-2" id="bm-type-form-title">Add Project Type</div>
                        <input type="hidden" name="id" value="">
                        <div class="row align-items-end">
                            <div class="col-md-6"><label for="bm-type-name">Type Name</label>
                                <input id="bm-type-name" name="name" required maxlength="255" type="text" maxlength="80" required class="form-control" placeholder="e.g. Contractor"></div>
                            <div class="col-md-3"><label for="bm-type-status">Status</label>
                                <select id="bm-type-status" name="status" class="form-control"><option value="1">Active</option><option value="0">Inactive</option></select></div>
                            <div class="col-md-3"><button type="submit" class="btn btn-primary btn-block">Save Type</button></div>
                        </div>
                    </form>
                    @endcan
                    <div class="bm-types-list">
                        <table class="table table-bordered mb-0"><thead><tr><th>Name</th><th>Scope</th><th>Status</th><th>Actions</th></tr></thead>
                        <tbody id="bm-types-rows"><tr><td colspan="4" class="text-center">Loading...</td></tr></tbody></table>
                    </div>
                </div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Close</button></div>
            </div>
        </div>
    </div>

    {{-- Modal Add --}}
    {{-- <div class="modal fade" id="modal-tambah">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title">Add User</h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form action="{{ route('accounting.head_store') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <div class="row">
                            <div class="col-sm-3">
                                <div class="input-group">
                                    <label class="fbox">Main Account Name</label>
                                    <div class="input-group">
                                        <input type="text" class="form-control @error('name') is-invalid @enderror" placeholder="Main Account Name" name="name" required maxlength="255" value="{{ old('name') }}">
                                        @error('name')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                        </div>
                        <div class="row">


                            <div class="col-sm-12">

                                <div class="input-group">
                                    <label>Status</label>
                                    <div class="input-group">
                                        <select class="form-control" name="is_active">
                                            <option value="1">Active</option>
                                            <option value="0">Disable</option>
                                        </select>
                                        @error('is_active')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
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
    </div> --}}
    {{-- Modal Update --}}
    <div class="modal fade bm-account-finance-modal" id="modal-edit">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title">Edit Main Account</h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form action="{{ route('accounting.head_update') }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        @method('PUT')
                        <div class="row">
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <label class="fbox">First Name</label>
                                    <div class="input-group">
                                        <input id="name" type="text"
                                            class="form-control @error('name') is-invalid @enderror"
                                            placeholder="First Name" name="name" required maxlength="255" value="{{ old('name') }}">
                                        @error('name')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                            <div class="col-sm-6">
                                <div class="input-group">
                                    <label>Type</label>
                                    <div class="input-group">
                                        <select class="form-control" id="acct_type" name="acct_type">
                                            <option value="">Pending — Assign Later</option>
                                            @foreach ($accountTypes as $type)
                                                <option value="{{ $type->id }}">{{ $type->name }}</option>
                                            @endforeach
                                        </select>
                                        @error('is_active')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-sm-4">
                                <div class="input-group mt-2">
                                    <label>Status</label>
                                    <div class="input-group">
                                        <select id="is_active" class="form-control" name="is_active">
                                            <option value="1">Active</option>
                                            <option value="0">Disable</option>
                                        </select>
                                        @error('is_active')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="form-group mt-2">
                            <label for="head_status_change_reason">Status change reason</label>
                            <textarea id="head_status_change_reason" class="form-control @error('status_change_reason') is-invalid @enderror"
                                name="status_change_reason" rows="2" maxlength="500"
                                placeholder="Required only when changing Active/Inactive status"></textarea>
                            @error('status_change_reason')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="modal-footer justify-content-between mt-2">
                            <input type="hidden" name="id" id="id">
                            <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                            <button type="submit" class="btn btn-primary">Save</button>
                        </div>
                    </form>
                </div>
                <!-- /.modal-content -->
            </div>
            <!-- /.modal-dialog -->
        </div>
    </div>
    {{-- Modal delete --}}
    <div class="modal fade bm-account-finance-modal" id="modal-delete">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title">Delete Main Account</h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form action="{{ route('accounting.head_destroy') }}" method="POST" enctype="multipart/form-data">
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

