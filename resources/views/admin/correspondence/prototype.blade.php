@extends('admin.layouts.master')
@section('title','Letterhead Editor')
@push('style')
<link rel="stylesheet" href="{{ asset('template/admin/plugins/summernote/summernote-lite.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/correspondence-editor.css') }}?v=1">
@endpush
@section('content')
<div class="content-wrapper bm-correspondence-workspace" id="bmCorrespondence">
    <div class="bm-correspondence-heading">
        <div><h1>Letterhead Editor</h1><span>Compose official letters and notices in Urdu or English.</span></div>
        <div class="bm-correspondence-actions">
            <span class="bm-correspondence-state">Sample · Not saved</span>
            <button type="button" class="btn btn-outline-primary" id="corReset"><i class="fas fa-redo mr-1"></i> Reset sample</button>
            <button type="button" class="btn btn-primary" id="corPreview" disabled><i class="fas fa-print mr-1"></i> Print preview</button>
        </div>
    </div>
    <div class="bm-correspondence-grid">
        <section class="card bm-card bm-correspondence-editor-card">
            <div class="bm-correspondence-card-title"><strong><i class="fas fa-edit mr-2"></i> Document</strong><span id="corEditorState" role="status">Loading editor…</span></div>
            <div class="bm-correspondence-editor-scroll">
                <div id="corEditor"><p><strong>Reference:</strong> SYS-2026-0001 — sample only</p>
                    <p dir="rtl" lang="ur" style="font-family:Jameel Noori Nastaleeq;font-size:24px;line-height:2">محترم جناب، آپ کو مطلع کیا جاتا ہے کہ بقایا جات کی ادائیگی مقررہ تاریخ تک کر دیں۔</p>
                    <table><thead><tr><th>Plot</th><th>Due</th><th>Paid</th></tr></thead><tbody><tr><td>A-01</td><td>600,000</td><td>450,000</td></tr></tbody></table>
                    <p dir="rtl" lang="ur" style="font-family:Jameel Noori Nastaleeq;font-size:24px;line-height:2">واجب الادا رقم: 150,000 روپے۔</p>
                </div>
            </div>
            <div class="bm-correspondence-footer"><span>Paste formatted text or tables from MS Word.</span><span id="corCount">0 words</span></div>
        </section>
        <aside class="card bm-card bm-correspondence-settings">
            <div class="bm-correspondence-card-title"><strong><i class="fas fa-sliders-h mr-2"></i> Page setup</strong></div>
            <div class="bm-correspondence-settings-scroll">
                <label for="corSize">Paper size</label>
                <select id="corSize" class="form-control"><option value="a4">A4 — 210 × 297 mm</option><option value="legal">Legal — 216 × 356 mm</option><option value="letter">Letter — 216 × 279 mm</option><option value="executive">Executive — 184 × 267 mm</option><option value="custom">Custom size</option></select>
                <div id="corCustom" class="bm-correspondence-fields mt-2" hidden>
                    <div><label for="corWidth">Width (mm)</label><input class="form-control" id="corWidth" type="number" min="100" max="500" value="210"></div>
                    <div><label for="corHeight">Height (mm)</label><input class="form-control" id="corHeight" type="number" min="100" max="500" value="297"></div>
                </div>
                <div class="bm-correspondence-rule"></div>
                <strong>Margins (mm)</strong><small class="d-block text-muted mb-2">Leave room for your pre-printed header and footer.</small>
                <div class="bm-correspondence-fields">
                    @foreach(['Top'=>35,'Bottom'=>25,'Left'=>20,'Right'=>20] as $side=>$value)
                    <div><label for="cor{{ $side }}">{{ $side }}</label><input class="form-control" id="cor{{ $side }}" type="number" min="0" max="100" value="{{ $value }}"></div>
                    @endforeach
                </div>
                <div class="bm-correspondence-rule"></div>
                <strong>Typography</strong>
                <div class="bm-correspondence-fields mt-2">
                    <div><label for="corFont">Base size (pt)</label><input class="form-control" id="corFont" type="number" min="8" max="36" value="12"></div>
                    <div><label for="corLine">Line height</label><input class="form-control" id="corLine" type="number" min="1" max="3" step=".1" value="1.6"></div>
                </div>
                <small id="corFontStatus" class="d-block mt-3 text-muted"></small>
                <div class="bm-correspondence-rule"></div>
                <strong>Printable area</strong>
                <div class="bm-correspondence-paper-diagram" aria-hidden="true"><div id="corPaperDiagram"><div id="corPaperArea"></div></div></div>
                <div id="corAreaText" class="text-center text-muted small"></div>
                <div id="corSetupError" class="text-danger small mt-2" role="alert"></div>
            </div>
        </aside>
    </div>
    <dialog id="corPrintDialog" class="bm-correspondence-dialog">
        <div class="bm-correspondence-dialog-header"><strong>Print preview</strong><button type="button" class="btn btn-sm btn-outline-secondary" id="corClosePreview">Close</button></div>
        <iframe id="corPrintFrame" title="Document print preview" sandbox="allow-scripts allow-modals"></iframe>
    </dialog>
</div>
@endsection
@push('script')
<script src="{{ asset('template/admin/plugins/summernote/summernote-lite.min.js') }}"></script>
<script src="{{ asset('js/correspondence-editor.js') }}?v=1"></script>
@endpush
