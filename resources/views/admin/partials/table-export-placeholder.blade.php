<div class="bm-modern-export-toolbar bm-export-placeholder" aria-label="Table export toolbar loading">
    @foreach (['Copy', 'CSV', 'Excel', 'PDF', 'Print', 'Column Visibility'] as $exportLabel)
        <button type="button" @class(['bm-modern-export-btn', 'bm-modern-col-toggle' => $loop->last]) disabled>{{ $exportLabel }}</button>
    @endforeach
</div>
