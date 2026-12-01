@extends('admin.layouts.master')
@section('title','Correspondence Editor')
@push('style')
<style>
.bm-correspondence-preview{padding:12px 16px}
.bm-correspondence-preview .card{height:calc(100dvh - 180px);min-height:320px;display:flex;flex-direction:column;border:1px solid #bed3ed;border-top:3px solid #2369e8;border-radius:10px;overflow:hidden;margin:0}
.bm-correspondence-preview .card-header{flex:none;background:#f7faff;padding:12px 16px}
.bm-correspondence-preview .card-body{flex:1;min-height:0;padding:0;overflow:hidden}
.bm-correspondence-preview iframe{width:100%;height:100%;border:0;display:block}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-correspondence-preview">
<div class="card bm-card">
<div class="card-header d-flex align-items-center justify-content-between flex-wrap">
<div><h4 class="mb-1">Correspondence Editor</h4><span class="text-muted">Phase 01 · Word paste, Urdu / English and print layout</span></div>
<span class="badge badge-warning">Sample only · Not saved</span>
</div>
<div class="card-body">
<iframe title="Letterhead editor and print preview" sandbox="allow-scripts allow-modals" src="{{ route('correspondence.prototype.frame') }}"></iframe>
</div>
</div>
</div>
@endsection
