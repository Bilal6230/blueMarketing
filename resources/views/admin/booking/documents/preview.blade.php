<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Booking document preview</title>
<link rel="stylesheet" href="{{ asset('css/booking-document-ui.css') }}?v=1">
</head><body><main class="doc-shell">
<header class="doc-top"><div><div class="eyebrow">Booking management / Print centre</div><h1>{{ ucfirst($kind) }} document</h1><p class="muted">{{ $project->project }} · {{ $data['number'] }}</p></div><span class="status-pill">{{ ucfirst($data['status']) }}</span></header>
<div class="doc-grid"><section class="doc-card"><h2>Print configuration</h2>
<div class="doc-summary"><div><small>Customer</small><strong>{{ $data['buyer']['buyer_name']??$data['buyer']['name']??'—' }}</strong></div><div><small>Plot</small><strong>{{ $data['plot']['name']??'—' }}</strong></div><div><small>Total amount</small><strong>Rs. {{ number_format((float)$data['total'],2) }}</strong></div><div><small>Paper size</small><strong>8.5 × 13 in</strong></div></div>
@if($kind!=='final')
<p class="note warning">Full document mode is mandatory for proposals and drafts. This is not a payment receipt.</p>
@endif
<form id="print-issue" action="{{ route('booking.documents.issue',[$kind,$id]) }}" method="POST">
@csrf
<input type="hidden" name="expected_version" value="{{ \App\Http\Controllers\BookingDocumentController::version($data) }}">
<label class="field">Print mode <select name="mode">
<option value="full">Full document</option>
@if($kind==='final' && !in_array($data['status'],['cancelled','inactive'],true))
<option value="data" @selected($settings['mode']==='data')>Preprinted stationery — data only</option>
@endif
</select></label>
<label class="field">Copy <select name="copy"><option value="customer">Customer copy</option><option value="office">Office copy</option></select></label>
<p class="note">Paper: 8.5 × 13 inches. Print at 100% scale. Disable browser headers and footers. Data-only mode requires physical calibration.</p>
<div id="print-error" role="alert"></div><div class="doc-actions"><button class="btn" type="submit">Generate print document</button></div>
</form>
<div class="sheet-guide" aria-hidden="true"><b>Document layout guide</b><span></span><span></span><span></span><span></span><span></span><span></span></div><p class="muted" id="mode-note">Full document includes headings, labels and tables.</p></section><section class="doc-card"><h2>Historical print versions</h2><div class="table-wrap">
<table><thead><tr><th>Revision</th><th>Created</th><th>Action</th></tr></thead><tbody>
@forelse($history as $row)
<tr><td>{{ $row->revision }}</td><td>{{ $row->created_at }}</td><td><a href="{{ route('booking.documents.show',[$kind,$row->id]) }}">Reprint snapshot</a></td></tr>
@empty
<tr><td colspan="3">No saved print versions.</td></tr>
@endforelse
</tbody></table></div>
@can('manage booking print settings')
<div class="doc-actions"><a class="btn secondary" href="{{ route('booking.documents.settings') }}">Project print settings</a></div>
@endcan
</section></div></main>
<script src="{{ asset('template/admin/plugins/jquery/jquery.min.js') }}"></script>
<script src="{{ asset('js/booking-document-print.js') }}?v=2"></script>
</body></html>