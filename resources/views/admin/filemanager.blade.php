@extends('admin.layouts.master')
@push('style')
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.8.1/font/bootstrap-icons.css">
    <link rel="stylesheet" href="{{ asset('vendor/file-manager/css/file-manager.css') }}">
    <style>
    #fm {height:clamp(260px,calc(100dvh - 245px),900px);min-height:0;overflow:auto}
    #fm .btn-secondary {background:#173554;border-color:#173554;color:#fff}
    #fm .table thead th {position:sticky;top:0;background:#f4f7fb;z-index:1;vertical-align:middle}
    #fm .table td {vertical-align:middle}
    #fm-loading {padding:16px}
    #fm-loading .fm-placeholder {height:14px;background:#e5eaf1;border-radius:4px;margin:10px 0}
    </style>
@endpush
@push('script')
    <script src="{{ asset('js/blue-file-manager-feedback.js') }}?v=1"></script>
    <script src="{{ asset('vendor/file-manager/js/file-manager.js') }}"></script>
    <script>
    $(function() {
        const root=document.getElementById('fm');
        const loading=document.getElementById('fm-loading');
        const observer=new MutationObserver(function(){
            if(root.children.length){loading.hidden=true;observer.disconnect();}
        });
        observer.observe(root,{childList:true,subtree:true});
        if(root.children.length){loading.hidden=true;observer.disconnect();}
        setTimeout(function(){
            if(!root.children.length){
                observer.disconnect();loading.hidden=true;
                $.blueUiFeedback.outcome('error','File Manager could not initialize. Check the published assets and refresh.');
            }
        },12000);

        if (window.fm && window.opener && typeof window.opener.fmSetLink === 'function') {
            window.fm.$store.commit('fm/setFileCallBack', function(fileUrl) {
                window.opener.fmSetLink(fileUrl);
                window.close();
            });
        }
    });
    </script>
@endpush
@section('content')
    <div class="content-wrapper">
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
        </div><!-- /.container-fluid -->
        </div>
        <!-- /.content-header -->
        <!-- Main content -->
        <section class="content">
            <div class="container-fluid">
                <!-- Small boxes (Stat box) -->
                <div class="col-12">
                        <div class="card">
                            <div class="card-body table-responsive p-0">
                                <div class="px-3 py-2 text-muted small">Managed media only. Existing customer and booking documents are not accessible here.</div>
                                <div id="fm-loading" role="status" aria-label="Loading files">
                                    @for($i=0;$i<5;$i++)
                                    <div class="row"><div class="col-4"><div class="fm-placeholder"></div></div><div class="col-3"><div class="fm-placeholder"></div></div><div class="col-2"><div class="fm-placeholder"></div></div><div class="col-3"><div class="fm-placeholder"></div></div></div>
                                    @endfor
                                </div>
                                <div id="fm"></div>
                            </div>
                            <!-- /.card-body -->
                        </div>
                        <!-- /.card -->
                    </div>
                    <!-- /.col -->
                </div>
                <!-- /.row -->
                <!-- /.row (main row) -->
            </div><!-- /.container-fluid -->
        </section>
        <!-- /.content -->
    </div>
@endsection