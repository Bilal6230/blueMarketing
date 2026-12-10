@php($d=$payload['data'])
@php($full=$payload['mode']==='full')
@php($kind=$payload['kind'])
@php($firstCount=$full ? ($kind==='proposal'?8:4) : 0)
@php($firstRows=array_slice($d['rows'],0,$firstCount))
@php($remainingRows=array_slice($d['rows'],$firstCount))
@php($continuations=array_chunk($remainingRows,18))
@php($hasSignatures=$kind==='final' && !in_array($d['status'],['cancelled','inactive'],true))
@php($notice=$kind==='proposal'?'NONBINDING PROPOSAL — NOT A BOOKING OR RECEIPT':($kind==='draft'?'DRAFT — NOT AN APPROVED BOOKING OR RECEIPT':(in_array($d['status'],['cancelled','inactive'],true)?strtoupper($d['status']).' BOOKING — HISTORICAL RECORD':'BOOKING — NOT A PAYMENT RECEIPT')))
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>{{ $d['number'] }} — document {{ $revision }}</title>
<style>
@@page{size:{{ (float)($payload['paper']['width']??215.9) }}mm {{ (float)($payload['paper']['height']??330.2) }}mm;margin:0}
*{box-sizing:border-box}body{margin:0;background:#e6edf5;font:10pt Arial,sans-serif;color:#172b43}
.sheet{position:relative;width:{{ (float)($payload['paper']['width']??215.9) }}mm;min-height:{{ (float)($payload['paper']['height']??330.2) }}mm;padding:15mm 16mm;margin:18px auto;background:white;overflow-wrap:anywhere;box-shadow:0 3px 15px #173a7525}
.content{position:relative;left:{{ $payload['offset_x'] }}mm;top:{{ $payload['offset_y'] }}mm}
h1{font-size:22pt;line-height:1.15;margin:0 0 2mm;color:#173b64}h2{font-size:12pt;margin:4mm 0 2mm;color:#173b64}.doc-heading{border-bottom:2px solid #173b64;padding-bottom:3mm;margin-bottom:3mm}.notice{border:1px solid #526b87;padding:2mm;font-weight:bold;text-align:center;margin:3mm 0;font-size:9pt}.watermark{position:absolute;top:45%;left:8%;width:84%;text-align:center;transform:rotate(-30deg);font-size:60pt;font-weight:bold;color:#ddd;pointer-events:none}
table{width:100%;border-collapse:collapse;table-layout:fixed}td,th{padding:1.6mm 2mm;vertical-align:top;text-align:left;border:1px solid #91a6bc}th{font-weight:bold;background:#edf2f7;color:#173b64}.money{text-align:right;font-variant-numeric:tabular-nums}.fields td:nth-child(odd){font-size:9pt;font-weight:bold;color:#476079;background:#f4f7fa;width:20%}.fields td:nth-child(even){width:30%}.price-total td{font-weight:bold;border-top:2px solid #173b64}.signatures{display:flex;gap:12mm;margin-top:10mm;break-inside:avoid}.signature{flex:1;border-top:1px solid #000;padding-top:2mm;font-size:9pt}.meta{font-size:9pt;margin:2mm 0 3mm;color:#476079}.toolbar{position:sticky;top:0;background:#fff;padding:12px 20px;display:flex;align-items:center;justify-content:center;gap:14px;flex-wrap:wrap;z-index:2;border-bottom:1px solid #c9d6e5}.toolbar button{background:#225fc5;color:white;border:0;border-radius:6px;padding:10px 16px;font:600 14px Arial;cursor:pointer}.toolbar small{color:#526b87}.toolbar label{font:13px Arial}
.data{color:#000}.data .fields td,.data td,.data th{border-color:transparent;background:transparent}.data .stationery-label{color:#8094aa;font-weight:normal}.data .price-total td{border-color:transparent}.data .signature{border-color:transparent}
tr,.signatures{break-inside:avoid}.sheet{break-after:page}.sheet:last-of-type{break-after:auto}
.back-config{color:#225fc5;text-decoration:none;font:600 13px Arial}.mode-label{font:600 13px Arial;color:#173b64}.data .stationery-label{color:#476079} .data .fields td:nth-child(odd){font-weight:bold}
@@media screen{.data.hide-guides .stationery-label{visibility:hidden}.data:not(.hide-guides) .fields td,.data:not(.hide-guides) td{border:1px dashed #91a6bc}.data:not(.hide-guides) .stationery-label{color:#8094aa}}
@@media print{body{background:white;color:#000}.toolbar{display:none}.sheet{margin:0;box-shadow:none}.watermark{color:#ddd;print-color-adjust:exact}h1,h2,th,.fields td:nth-child(odd),.meta{color:#000}th,.fields td:nth-child(odd){background:transparent}.data .stationery-label{visibility:hidden}}
</style></head><body>
<div class="toolbar"><button id="print-document" type="button">Print / Save as PDF</button><a class="back-config" href="{{ $previewUrl }}">Back to print configuration</a><strong class="mode-label">{{ $full ? 'Full document' : 'Preprinted stationery — data only' }}</strong><small>{{ $payload['paper']['name']??'8.5 × 13 in' }} · 100% scale · Headers/footers off</small>
@if(!$full)
<label><input id="stationery-guides" type="checkbox" checked> Show alignment guides (screen only)</label><small>For preprinted stationery only. For a complete bordered document, go back and select Full document.</small>
@endif
</div>
<section class="sheet {{ $full?'full':'data' }}">
@if($kind==='draft')
<div class="watermark">DRAFT</div>
@endif
<div class="content">
@if($full)
<div class="doc-heading"><h1>{{ $payload['project'] }}</h1><h2>{{ $kind==='proposal'?'Booking Proposal':($kind==='draft'?'Draft Booking':'Booking Form') }}</h2></div>
<div class="notice">{{ $notice }}</div>
@endif
<div class="meta">{{ strtoupper($payload['copy']) }} COPY | {{ $d['number'] }} | Print version {{ $revision }} | {{ ucfirst($d['status']) }}</div>
@php($fields=['Document date'=>$d['date']??null,'Valid until'=>$d['valid_until']??null,'Buyer'=>$d['buyer']['buyer_name']??$d['buyer']['name']??null,'Father name'=>$d['buyer']['father_name']??null,'CNIC'=>$d['buyer']['cnic']??null,'Mobile'=>$d['buyer']['mobile']??null,'Phone'=>$d['buyer']['phone']??null,'Email'=>$d['buyer']['email']??null,'Plot'=>$d['plot']['name']??null,'Size'=>$d['plot']['size']??null,'Inventory unit'=>$d['plot']['unit']??null,'Address'=>$d['buyer']['address']??null])
<h2 class="{{ $full?'':'stationery-label' }}">Buyer and plot details</h2>
<table class="fields"><tbody>
@foreach(array_chunk($fields,2,true) as $pair)
<tr>
@foreach($pair as $label=>$value)
<td class="{{ $full?'':'stationery-label' }}">{{ $label }}</td><td>{{ $value??($full?'—':'') }}</td>
@endforeach
</tr>
@endforeach
</tbody></table>
@if(!empty($d['legacy_buyer_missing']))
<p>Historical buyer snapshot unavailable. Verify original signed record.</p>
@endif
<h2 class="{{ $full?'':'stationery-label' }}">Pricing (PKR)</h2>
<table><tbody>
@foreach(['Rate'=>$d['pricing']['plot_rate']??null,'Park-facing'=>$d['pricing']['park_charge']??0,'Corner'=>$d['pricing']['corner_charge']??0,'Other charges'=>$d['other_charges'],'Discount'=>$d['pricing']['discount']??0,'Total sale value'=>$d['total']] as $label=>$value)
<tr class="{{ $loop->last?'price-total':'' }}"><td class="{{ $full?'':'stationery-label' }}">{{ $label }}</td><td class="money">{{ $value===null?'—':number_format((float)$value,2) }}</td></tr>
@endforeach
</tbody></table>
@if($kind!=='proposal')
<h2 class="{{ $full?'':'stationery-label' }}">Agreement and witnesses</h2>
<table class="fields"><tbody>
@foreach(array_chunk(['Reference'=>'reference','Token date'=>'token_date','Declaration recorded'=>'declaration','Representative'=>'representative_name','Representative CNIC'=>'representative_cnic','Representative father'=>'representative_father','Representative mobile'=>'representative_mobile','Representative address'=>'representative_address','Witness 1'=>'witness1_name','Witness 1 CNIC'=>'witness1_cnic','Witness 2'=>'witness2_name','Witness 2 CNIC'=>'witness2_cnic'],2,true) as $pair)
<tr>
@foreach($pair as $label=>$key)
<td class="{{ $full?'':'stationery-label' }}">{{ $label }}</td><td>{{ $key==='declaration'?(isset($d['agreement'][$key])?($d['agreement'][$key]?'Yes':'No'):($full?'—':'')):($d['agreement'][$key]??($full?'—':'')) }}</td>
@endforeach
</tr>
@endforeach
</tbody></table>
@if($full && !empty($d['agreement']['remarks']))
<p class="meta">Remarks: {{ $d['agreement']['remarks'] }}</p>
@endif
@endif
@if($full)
<h2>Payment schedule (PKR)</h2>
@include('admin.booking.documents.schedule-table',['chunk'=>$firstRows,'start'=>0])
@if(count($continuations))
<p class="meta">Remaining installments continue on the following sheets.</p>
@else
<p class="meta">Planned payments do not establish receipt or clearance.</p>
@if($hasSignatures)
@include('admin.booking.documents.signatures')
@endif
@endif
@else
<p class="meta">Payment schedule follows on a separate full sheet.</p>
@endif
<div class="meta">Snapshot issued {{ $issuedAt }}.</div>
</div></section>
@foreach($continuations ?: (!$full ? [[]] : []) as $chunk)
<section class="sheet full">
@if($kind==='draft')
<div class="watermark">DRAFT</div>
@endif
<div class="content" style="left:0;top:0">
<h1>{{ $payload['project'] }}</h1><div class="notice">{{ $notice }}</div>
<div class="meta">{{ $d['number'] }} | {{ strtoupper($payload['copy']) }} COPY | Version {{ $revision }} | Schedule {{ $loop->iteration }} of {{ $loop->count }}</div>
<h2>Payment schedule (PKR)</h2>
@include('admin.booking.documents.schedule-table',['chunk'=>$chunk,'start'=>$firstCount+($loop->iteration-1)*18])
@if($loop->last)
<p>Planned payments do not establish receipt or clearance.</p>
@if($hasSignatures)
@include('admin.booking.documents.signatures')
@endif
@endif
</div></section>
@endforeach
<script src="{{ asset('template/admin/plugins/jquery/jquery.min.js') }}"></script><script src="{{ asset('js/booking-document-print.js') }}?v=3"></script>
</body></html>