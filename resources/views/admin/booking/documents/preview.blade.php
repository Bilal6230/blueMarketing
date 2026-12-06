<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Booking document preview</title>
<style>body{font:15px Arial,sans-serif;background:#eef3f9;color:#183653;margin:24px}main{max-width:850px;margin:auto;background:white;border:1px solid #c4d3e5;border-radius:10px;padding:24px}label{display:block;margin:12px 0}select,button{font:inherit;padding:8px 12px}button{background:#1557ad;color:white;border:0;border-radius:5px;cursor:pointer}table{border-collapse:collapse;width:100%}td,th{border:1px solid #cad8e6;padding:8px;text-align:left}a{color:#1557ad}.warning{color:#9b4b00}#print-error{color:#b91c1c}</style>
</head><body><main>
<h2>{{ ucfirst($kind) }} document — {{ $data['number'] }}</h2>
<p>{{ $project->project }} | {{ ucfirst($data['status']) }} | Rs. {{ $data['total'] }}</p>
@if($kind!=='final')
<p class="warning">Full document mode is mandatory for proposals and drafts. This is not a payment receipt.</p>
@endif
<form id="print-issue" action="{{ route('booking.documents.issue',[$kind,$id]) }}" method="POST">
@csrf
<input type="hidden" name="expected_version" value="{{ \App\Http\Controllers\BookingDocumentController::version($data) }}">
<label>Print mode <select name="mode">
<option value="full">Full document</option>
@if($kind==='final' && !in_array($data['status'],['cancelled','inactive'],true))
<option value="data" @selected($settings['mode']==='data')>Preprinted stationery — data only</option>
@endif
</select></label>
<label>Copy <select name="copy"><option value="customer">Customer copy</option><option value="office">Office copy</option></select></label>
<p>Paper: 8.5 × 13 inches. Print at 100% scale. Disable browser headers and footers. Data-only mode requires physical calibration.</p>
<div id="print-error" role="alert"></div><button type="submit">Generate print document</button>
</form>
<h3>Historical print versions</h3>
<table><thead><tr><th>Revision</th><th>Created</th><th>Action</th></tr></thead><tbody>
@forelse($history as $row)
<tr><td>{{ $row->revision }}</td><td>{{ $row->created_at }}</td><td><a href="{{ route('booking.documents.show',[$kind,$row->id]) }}">Reprint snapshot</a></td></tr>
@empty
<tr><td colspan="3">No saved print versions.</td></tr>
@endforelse
</tbody></table>
@can('manage booking print settings')
<p><a href="{{ route('booking.documents.settings') }}">Project print settings</a></p>
@endcan
</main>
<script src="{{ asset('template/admin/plugins/jquery/jquery.min.js') }}"></script>
<script src="{{ asset('js/booking-document-print.js') }}"></script>
</body></html>