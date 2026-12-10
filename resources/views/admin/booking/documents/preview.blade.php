<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Booking document preview</title>
<link rel="stylesheet" href="{{ asset('css/booking-document-ui.css') }}?v=4">
</head><body class="doc-preview-page"><main class="doc-shell">
<header class="doc-top"><div><div class="eyebrow">Booking management / Print centre</div><h1>{{ ucfirst($kind) }} document</h1><p class="muted">{{ $project->project }} · {{ $data['number'] }}</p></div><span class="status-pill">{{ ucfirst($data['status']) }}</span></header>
<div class="doc-grid"><section class="doc-card doc-config"><h2>Print configuration</h2>
<div class="doc-summary"><div><small>Customer</small><strong>{{ $data['buyer']['buyer_name']??$data['buyer']['name']??'—' }}</strong></div><div><small>Plot</small><strong>{{ $data['plot']['name']??'—' }}</strong></div><div><small>Total amount</small><strong>Rs. {{ number_format((float)$data['total'],2) }}</strong></div><div><small>Paper size</small><strong>Selectable below</strong></div></div>
@if($kind!=='final')
<p class="note warning">{{ $kind==='proposal'?($settings['proposal_heading']?'Branded letterhead enabled.':'Content only — use your preprinted letterhead.'):'Draft — not an approved booking or receipt.' }}</p>
@endif
<form id="print-issue" action="{{ route('booking.documents.issue',[$kind,$id]) }}" method="POST">
@csrf
<input type="hidden" name="expected_version" value="{{ \App\Http\Controllers\BookingDocumentController::version($data) }}">
<div class="offset-grid"><label class="field">Print mode <select name="mode">
<option value="full">{{ $kind==='proposal'?($settings['proposal_heading']?'Branded letterhead':'Content only'):'Full document' }}</option>
@if($kind==='final' && !in_array($data['status'],['cancelled','inactive'],true))
<option value="data">Preprinted stationery — data only</option>
@endif
</select></label>
<label class="field">Copy <select name="copy"><option value="customer">Customer copy</option><option value="office">Office copy</option></select></label></div>
<label class="field">Paper size <select name="paper">@foreach($papers as $key=>$paper)<option value="{{ $key }}" @selected($key===($kind==='proposal'?'a5':'legal'))>{{ $paper['name'] }} — {{ $paper['width'] }} × {{ $paper['height'] }} mm</option>@endforeach</select></label>
<p class="note">Print at 100% scale. Select the matching paper size in the printer dialog. Disable browser headers and footers.</p>
<div id="print-error" role="alert"></div><div class="doc-actions"><button class="btn" type="submit">Generate print document</button></div>
</form>
<p class="muted" id="mode-note">Full document includes headings, labels and tables.</p>
@can('manage booking print settings')
<div class="inline-settings"><h2>Project print settings</h2>
<form id="print-settings" action="{{ route('booking.documents.settings.update') }}" method="POST">
@csrf
@method('PUT')
<input type="hidden" name="mode" value="{{ $settings['mode'] }}">
<div class="offset-grid"><label class="field">Horizontal offset (mm)<input type="number" name="offset_x" min="-15" max="15" step="0.01" value="{{ $settings['offset_x'] }}" required></label>
<label class="field">Vertical offset (mm)<input type="number" name="offset_y" min="-15" max="15" step="0.01" value="{{ $settings['offset_y'] }}" required></label></div>
<p class="muted">Offsets apply to proposal content and data-only stationery. Save a named custom size below; reload the page to select it.</p>
<div class="offset-grid"><label class="field">Proposal header / footer<select name="proposal_heading"><option value="0" @selected(!$settings['proposal_heading'])>Off — content only</option><option value="1" @selected($settings['proposal_heading'])>On — branded letterhead</option></select></label><label class="field">Draft / Plot Sale headings<select name="agreement_heading"><option value="0" @selected(!$settings['agreement_heading'])>Off — preprinted headings</option><option value="1" @selected($settings['agreement_heading'])>On — full headings</option></select></label></div><label class="field">Custom paper name<input name="paper_name" maxlength="60" placeholder="e.g. Company letterhead"></label><div class="offset-grid"><label class="field">Width (mm)<input type="number" name="paper_width" min="100" max="400" step="0.01"></label><label class="field">Height (mm)<input type="number" name="paper_height" min="140" max="600" step="0.01"></label></div>
<div id="settings-feedback" role="status"></div>
<div class="doc-actions"><button class="btn secondary" type="submit">Save settings</button></div>
</form></div>
@endcan
</section><section class="doc-card doc-history"><h2>Historical print versions</h2><div class="table-wrap">
<table><thead><tr><th>Revision</th><th>Mode / Copy</th><th>Created</th><th>Action</th></tr></thead><tbody>
@forelse($history as $row)
<tr><td>{{ $row->revision }}</td><td>{{ $row->mode==='data'?'Data only':'Full' }} / {{ ucfirst($row->copy) }}</td><td>{{ $row->created_at }}</td><td><a href="{{ route('booking.documents.show',[$kind,$row->id]) }}">Reprint snapshot</a></td></tr>
@empty
<tr><td colspan="4">No saved print versions.</td></tr>
@endforelse
</tbody></table></div>

</section></div></main>
<script src="{{ asset('template/admin/plugins/jquery/jquery.min.js') }}"></script>
<script src="{{ asset('js/booking-document-print.js') }}?v=4"></script>
</body></html>