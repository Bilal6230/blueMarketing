@extends('admin.layouts.master')
@section('title','Letterhead Editor')
@push('style')
<link rel="stylesheet" href="{{ asset('template/admin/plugins/summernote/summernote-lite.min.css') }}">
<link rel="stylesheet" href="{{ asset('css/correspondence-editor.css') }}?v=3">
@endpush
@section('content')
<div class="content-wrapper bm-correspondence-workspace" id="bmCorrespondence" data-can-template-view="{{ auth()->user()->can('correspondence template view') ? 1 : 0 }}" data-can-template-create="{{ auth()->user()->can('correspondence template create') ? 1 : 0 }}" data-can-template-edit="{{ auth()->user()->can('correspondence template edit') ? 1 : 0 }}" data-can-template-delete="{{ auth()->user()->can('correspondence template delete') ? 1 : 0 }}" data-can-profile-view="{{ auth()->user()->can('correspondence profile view') ? 1 : 0 }}" data-can-profile-create="{{ auth()->user()->can('correspondence profile create') ? 1 : 0 }}" data-can-profile-edit="{{ auth()->user()->can('correspondence profile edit') ? 1 : 0 }}" data-can-profile-delete="{{ auth()->user()->can('correspondence profile delete') ? 1 : 0 }}" data-can-letter-print="{{ auth()->user()->can('correspondence letter print') ? 1 : 0 }}" data-template-url="{{ route('correspondence.templates.index') }}" data-csrf="{{ csrf_token() }}" data-profile-url="{{ route('correspondence.profiles.index') }}" data-print-url="{{ route('correspondence.print.generate') }}" data-snapshots-url="{{ route('correspondence.print.snapshots') }}" data-print-preview-url="{{ route('correspondence.print.preview') }}">
    <div class="bm-correspondence-heading">
        <div><h1>Letterhead Editor</h1><span>Compose official letters and notices in Urdu or English.</span></div>
        <div class="bm-correspondence-actions">
            <span class="bm-correspondence-state">Draft · Not issued</span>
            <button @cannot('correspondence template view') style="display:none!important" @endcannot type="button" class="btn btn-outline-primary" id="corManage">Templates</button><button @cannot('correspondence template create') style="display:none!important" @endcannot type="button" class="btn btn-outline-primary" id="corSaveTemplate">Save as template</button><button type="button" class="btn btn-outline-primary" id="corReset"><i class="fas fa-redo mr-1"></i> New document</button>
            <button @cannot('correspondence letter print') style="display:none!important" @endcannot type="button" class="btn btn-outline-primary" id="corTestPrint">Test print</button><button @cannot('correspondence letter print') style="display:none!important" @endcannot type="button" class="btn btn-outline-primary" id="corGeneratePdf">Generate PDF</button><button @cannot('correspondence letter print') style="display:none!important" @endcannot type="button" class="btn btn-outline-primary" id="corBulkPdf">Bulk test</button><button @cannot('correspondence letter print') style="display:none!important" @endcannot type="button" class="btn btn-outline-primary" id="corSavedPdfs">Saved PDFs</button><button @cannot('correspondence letter print') style="display:none!important" @endcannot type="button" class="btn btn-primary" id="corPreview" disabled><i class="fas fa-print mr-1"></i> Print preview</button>
        </div>
    </div>
    <div class="bm-correspondence-grid">
        <section class="card bm-card bm-correspondence-editor-card">
            <div class="bm-correspondence-card-title"><strong><i class="fas fa-edit mr-2"></i> Document</strong><span id="corEditorState" role="status">Loading editor…</span></div>
            <div class="cor-tags"><label for="corTag">Dynamic variables</label><select id="corTag" class="form-control form-control-sm"><option value="">Choose variable</option>@foreach(\App\Services\Correspondence\TemplateContent::TAGS as $tag)<option value="{{ $tag }}">{{ $tag }}</option>@endforeach</select><button type="button" class="btn btn-sm btn-outline-primary" id="corInsertTag">Insert</button><button type="button" @cannot('correspondence template view') style="display:none!important" @endcannot class="btn btn-sm btn-outline-primary" id="corSamplePreview">Sample preview</button></div>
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
                <label for="corProfile">Saved letterhead</label><select id="corProfile" class="form-control"><option value="">Custom / unsaved</option></select><div class="d-flex flex-wrap mt-2 mb-2" style="gap:5px"><button @cannot('correspondence profile create') style="display:none!important" @endcannot type="button" id="corProfileSave" class="btn btn-sm btn-outline-primary">Save new</button><button @cannot('correspondence profile edit') style="display:none!important" @endcannot type="button" id="corProfileUpdate" class="btn btn-sm btn-outline-primary">Update</button><button @cannot('correspondence profile delete') style="display:none!important" @endcannot type="button" id="corProfileDelete" class="btn btn-sm btn-outline-danger">Delete</button></div>
                <label for="corSize">Paper size</label>
                <select id="corSize" class="form-control"><option value="a4">A4 — 210 × 297 mm</option><option value="legal">Legal — 216 × 356 mm</option><option value="letter">Letter — 216 × 279 mm</option><option value="executive">Executive — 184 × 267 mm</option><option value="custom">Custom size</option></select>
                <div id="corCustom" class="bm-correspondence-fields mt-2" hidden>
                    <div><label for="corWidth">Width (mm)</label><input class="form-control" id="corWidth" type="number" min="100" max="500" value="210"></div>
                    <div><label for="corHeight">Height (mm)</label><input class="form-control" id="corHeight" type="number" min="100" max="500" value="297"></div>
                </div>
                <div class="bm-correspondence-rule"></div>
                <strong>Margins</strong> <select id="corUnit" aria-label="Margin unit"><option value="mm">mm</option><option value="in">inches</option></select><small class="d-block text-muted mb-2">Reserve blank space for your pre-printed letterhead: top for logo/company details, bottom for printed contact details. These margins do not create header or footer artwork.</small>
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
                <strong>Print options</strong><div class="mt-2"><label><input type="checkbox" id="corSerial"> System serial</label> <label><input type="checkbox" id="corDate"> Date</label> <label><input type="checkbox" id="corQr"> QR code</label></div><div id="corPlotQrFields" hidden><label for="corPlotQr">Plot database ID (optional)</label><input id="corPlotQr" class="form-control" type="number" min="1" step="1" placeholder="Empty = sample verification QR"><small class="text-muted">Plot QR opens the protected customer ledger.</small></div><small class="text-muted">Sample only, no official serial issued.</small><div class="bm-correspondence-rule"></div><strong>Printable area</strong>
                <div class="bm-correspondence-paper-diagram" aria-hidden="true"><div id="corPaperDiagram"><div id="corPaperArea"></div></div></div>
                <div id="corAreaText" class="text-center text-muted small"></div>
                <div id="corSetupError" class="text-danger small mt-2" role="alert"></div>
            </div>
        </aside>
    </div>
    <dialog id="corTemplateDialog" class="cor-template-dialog">
        <div class="bm-correspondence-dialog-header"><strong>Template Manager</strong><button type="button" class="btn btn-sm btn-outline-secondary" data-cor-close="corTemplateDialog">Close</button></div>
        <div class="cor-template-tools"><input id="corSearch" class="form-control" placeholder="Search name or category"><button @cannot('correspondence template create') style="display:none!important" @endcannot id="corNew" class="btn btn-primary" type="button">Add template</button><button @cannot('correspondence template create') style="display:none!important" @endcannot id="corDefaults" class="btn btn-outline-primary" type="button">Install missing default notices</button></div>
        <div class="small text-muted px-3 py-2" id="corDefaultsStatus" role="status" aria-live="polite">Loading default notice availability…</div>
        <div class="cor-template-scroll"><table class="table table-striped table-bordered"><thead><tr><th>Name</th><th>Category</th><th>Language</th><th>Actions</th></tr></thead><tbody id="corTemplateRows"></tbody></table></div>
        <div class="cor-template-tools"><span id="corPageInfo"></span><button id="corPrev" type="button" class="btn btn-sm btn-outline-primary">Previous</button><button id="corNext" type="button" class="btn btn-sm btn-outline-primary">Next</button></div>
    </dialog>
    <dialog id="corSaveDialog" class="cor-template-dialog cor-save-dialog">
        <form id="corTemplateForm">
        <div class="bm-correspondence-dialog-header"><strong id="corSaveTitle">Save template</strong><button type="button" class="btn btn-sm btn-outline-secondary" data-cor-close="corSaveDialog">Close</button></div>
        <div class="p-3"><label for="corTemplateName">Template name</label><input id="corTemplateName" class="form-control mb-3" maxlength="150" required>
        <label for="corCategory">Category (select or type new)</label><input id="corCategory" class="form-control mb-3" list="corCategories" maxlength="100" required><datalist id="corCategories">@foreach(['First Notice','Final Notice','Circular','Job Letter','Warning Notice','Experience Letter','Quotation','Billing Letter','Reminder','Office Order'] as $category)<option value="{{ $category }}">@endforeach</datalist>
        <label for="corLanguage">Language</label><select id="corLanguage" class="form-control"><option value="ur">Urdu</option><option value="en">English</option><option value="mixed">Mixed</option></select></div>
        <div class="cor-template-tools"><button type="submit" class="btn btn-primary" id="corCommitTemplate">Save</button></div>
        </form>
    </dialog>
    <dialog id="corProfileDialog" class="cor-template-dialog cor-save-dialog"><form id="corProfileForm" novalidate><div class="bm-correspondence-dialog-header"><strong id="corProfileTitle">Save letterhead</strong><button type="button" class="btn btn-sm btn-outline-secondary" data-cor-close="corProfileDialog">Close</button></div><div class="p-3"><label for="corProfileName">Profile name</label><input id="corProfileName" class="form-control" maxlength="150" required></div><div class="cor-template-tools"><button class="btn btn-primary" type="submit">Save profile</button></div></form></dialog>
    <dialog id="corPdfDialog" class="cor-template-dialog cor-save-dialog"><div class="bm-correspondence-dialog-header"><strong>PDF generation</strong><button type="button" class="btn btn-sm btn-outline-secondary" data-cor-close="corPdfDialog">Close</button></div><div class="p-3"><label for="corCopies">Sample recipients (1–150)</label><input id="corCopies" class="form-control" type="number" min="1" max="150" value="100"><p id="corPdfStatus" class="mt-2" role="status"></p><button type="button" id="corRunPdf" class="btn btn-primary">Generate</button><a id="corPdfLink" class="btn btn-outline-primary" target="_blank" rel="noopener" hidden>Open saved PDF</a><a id="corVerifyLink" class="btn btn-outline-primary mt-2" target="_blank" rel="noopener" hidden>Verify sample QR</a></div></dialog>
    <dialog id="corSnapshotsDialog" class="cor-template-dialog"><div class="bm-correspondence-dialog-header"><strong>Saved sample PDFs</strong><button type="button" class="btn btn-sm btn-outline-secondary" data-cor-close="corSnapshotsDialog">Close</button></div><div class="cor-template-scroll"><table class="table table-striped table-bordered"><thead><tr><th>Snapshot</th><th>Created</th><th>Action</th></tr></thead><tbody id="corSnapshotRows"></tbody></table></div></dialog>
    <div id="corToast" role="status" aria-live="polite" hidden></div>
    <dialog id="corPrintDialog" class="bm-correspondence-dialog">
        <div class="bm-correspondence-dialog-header"><strong>Print preview</strong><button type="button" class="btn btn-sm btn-outline-secondary" id="corClosePreview">Close</button></div>
        <iframe id="corPrintFrame" title="Document print preview" sandbox="allow-scripts allow-modals"></iframe>
    </dialog>
</div>
@endsection
@push('script')
<script src="{{ asset('template/admin/plugins/summernote/summernote-lite.min.js') }}"></script>
<script src="{{ asset('js/correspondence-editor.js') }}?v=99"></script>
<script src="{{ asset('js/correspondence-templates.js') }}?v=100"></script>
<script src="{{ asset('js/correspondence-print.js') }}?v=100"></script>
@endpush
