<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Project print settings</title><style>body{font:15px Arial;color:#183653;background:#eef3f9;margin:24px}main{max-width:650px;background:#fff;border:1px solid #ccd9e8;padding:24px;border-radius:8px;margin:auto}label{display:block;margin:16px 0}input,select,button{font:inherit;padding:8px}#print-error{color:#b91c1c}</style></head><body><main>
<h2>Print settings — {{ $project->project }}</h2>
<form id="print-settings" action="{{ route('booking.documents.settings.update') }}" method="POST">
@csrf
@method('PUT')
<label>Default final booking mode <select name="mode"><option value="full">Full document</option><option value="data" @selected($settings['mode']==='data')>Data only</option></select></label>
<label>Horizontal offset (mm) <input type="number" name="offset_x" min="-15" max="15" step="0.01" value="{{ $settings['offset_x'] }}" required></label>
<label>Vertical offset (mm) <input type="number" name="offset_y" min="-15" max="15" step="0.01" value="{{ $settings['offset_y'] }}" required></label>
<p>Offsets apply to data-only mode. Drafts and proposals always print complete documents. Test alignment on actual stationery at 100% scale.</p>
<div id="print-error" role="alert"></div><button type="submit">Save settings</button>
</form></main><script src="{{ asset('template/admin/plugins/jquery/jquery.min.js') }}"></script><script src="{{ asset('js/booking-document-print.js') }}"></script></body></html>