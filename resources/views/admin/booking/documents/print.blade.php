@php($d=$payload['data'])
@php($full=$payload['mode']==='full')
@php($kind=$payload['kind'])
@php($notice=$kind==='proposal'?'NONBINDING PROPOSAL — NOT A BOOKING OR RECEIPT':($kind==='draft'?'DRAFT — NOT AN APPROVED BOOKING OR RECEIPT':(in_array($d['status'],['cancelled','inactive'],true)?strtoupper($d['status']).' BOOKING — HISTORICAL RECORD':'BOOKING — NOT A PAYMENT RECEIPT')))
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><title>{{ $d['number'] }} — document {{ $revision }}</title>
<style>
@@page{size:8.5in 13in;margin:0}*{box-sizing:border-box}body{margin:0;background:#e6ebf0;font:11pt Arial,sans-serif;color:#000}
.sheet{position:relative;width:8.5in;min-height:13in;padding:20mm;margin:12px auto;background:white;overflow-wrap:anywhere}
.content{position:relative;left:{{ $payload['offset_x'] }}mm;top:{{ $payload['offset_y'] }}mm}
h1{font-size:20pt;margin:0 0 3mm}h2{font-size:13pt;margin:5mm 0 2mm}.notice{border:1px solid #000;padding:3mm;font-weight:bold;text-align:center;margin:3mm 0}.watermark{position:absolute;top:45%;left:8%;width:84%;text-align:center;transform:rotate(-30deg);font-size:42pt;font-weight:bold;color:#ddd;pointer-events:none}
table{width:100%;border-collapse:collapse;table-layout:fixed}td,th{padding:2mm;vertical-align:top;text-align:left;border:1px solid #777}th{font-weight:bold}.money{text-align:right}.data td,.data th{border-color:transparent}.label{font-weight:bold}.signatures{display:flex;gap:12mm;margin-top:16mm;break-inside:avoid}.signature{flex:1;border-top:1px solid #000;padding-top:2mm}.meta{font-size:9pt;margin-top:3mm}.toolbar{position:sticky;top:0;background:#fff;padding:12px;text-align:center;z-index:1}
.section{break-inside:avoid}tr{break-inside:avoid}.sheet{break-after:page}.sheet:last-of-type{break-after:auto}
@@media print{body{background:white}.toolbar{display:none}.sheet{margin:0;box-shadow:none}.watermark{color:#ddd;print-color-adjust:exact}}
</style></head><body>
<div class="toolbar"><button id="print-document" type="button">Print / Save as PDF</button> — 8.5 × 13 in, 100% scale, headers/footers off</div>
<section class="sheet {{ $full?'full':'data' }}">
@if($kind==='draft')
<div class="watermark">DRAFT</div>
@endif
<div class="content">
@if($full)
<h1>{{ $payload['project'] }}</h1><h2>{{ $kind==='proposal'?'Booking Proposal':($kind==='draft'?'Draft Booking':'Booking Form') }}</h2>
<div class="notice">{{ $notice }}</div>
@endif
<div class="meta">{{ strtoupper($payload['copy']) }} COPY | {{ $d['number'] }} | Print version {{ $revision }} | {{ ucfirst($d['status']) }}</div>
<table><tbody>
@foreach(['Document date'=>$d['date']??null,'Valid until'=>$d['valid_until']??null,'Buyer'=>$d['buyer']['buyer_name']??$d['buyer']['name']??null,'Father name'=>$d['buyer']['father_name']??null,'CNIC'=>$d['buyer']['cnic']??null,'Mobile'=>$d['buyer']['mobile']??null,'Phone'=>$d['buyer']['phone']??null,'Address'=>$d['buyer']['address']??null,'Email'=>$d['buyer']['email']??null,'Plot'=>$d['plot']['name']??null,'Size'=>$d['plot']['size']??null,'Inventory unit'=>$d['plot']['unit']??null] as $label=>$value)
<tr><td style="width:32%">{{ $full ? $label : '' }}</td><td>{{ $value??'—' }}</td></tr>
@endforeach
</tbody></table>
@if(!empty($d['legacy_buyer_missing']))
<p>Historical buyer snapshot unavailable. Verify original signed record.</p>
@endif
<h2>{{ $full ? 'Pricing (PKR)' : '' }}</h2>
<table><tbody>
@foreach(['Rate'=>$d['pricing']['plot_rate']??null,'Park-facing'=>$d['pricing']['park_charge']??0,'Corner'=>$d['pricing']['corner_charge']??0,'Other charges'=>$d['other_charges'],'Discount'=>$d['pricing']['discount']??0,'Total sale value'=>$d['total']] as $label=>$value)
<tr><td>{{ $full ? $label : '' }}</td><td class="money">{{ $value===null?'—':number_format((float)$value,2) }}</td></tr>
@endforeach
</tbody></table>
@if($kind!=='proposal')
<h2>{{ $full ? 'Agreement and witnesses' : '' }}</h2>
<table><tbody>
@foreach(['Reference'=>'reference','Token date'=>'token_date','Declaration recorded'=>'declaration','Representative'=>'representative_name','Representative CNIC'=>'representative_cnic','Witness 1'=>'witness1_name','Witness 1 CNIC'=>'witness1_cnic','Witness 2'=>'witness2_name','Witness 2 CNIC'=>'witness2_cnic'] as $label=>$key)
<tr><td>{{ $full ? $label : '' }}</td><td>{{ $key==='declaration'?(isset($d['agreement'][$key])?($d['agreement'][$key]?'Yes':'No'):'—'):($d['agreement'][$key]??'—') }}</td></tr>
@endforeach
</tbody></table>
@endif
<div class="meta">Payment schedule follows. Snapshot issued {{ $issuedAt }}.</div>
</div></section>
@foreach(array_chunk($d['rows'],18) ?: [[]] as $chunk)
<section class="sheet full">
@if($kind==='draft')
<div class="watermark">DRAFT</div>
@endif
<div class="content" style="left:0;top:0">
<h1>{{ $payload['project'] }}</h1><div class="notice">{{ $notice }}</div>
<div class="meta">{{ $d['number'] }} | {{ strtoupper($payload['copy']) }} COPY | Version {{ $revision }} | Schedule {{ $loop->iteration }} of {{ $loop->count }}</div>
<h2>Payment schedule (PKR)</h2>
<table><thead><tr><th style="width:9%">#</th><th>Payment</th><th style="width:24%">Due date</th><th style="width:24%">Amount</th></tr></thead><tbody>
@forelse($chunk as $row)
<tr><td>{{ ($loop->parent->iteration-1)*18+$loop->iteration }}</td><td>{{ $row['name'] }} {{ $row['details']??'' }}</td><td>{{ $row['date'] }}</td><td class="money">{{ number_format((float)$row['amount'],2) }}</td></tr>
@empty
<tr><td colspan="4">No recorded schedule.</td></tr>
@endforelse
</tbody></table>
@if($loop->last)
<p>Planned payments do not establish receipt or clearance.</p>
@if($kind==='final' && !in_array($d['status'],['cancelled','inactive'],true))
<div class="signatures"><div class="signature">Buyer signature</div><div class="signature">Authorized representative</div></div>
<div class="signatures"><div class="signature">Witness 1</div><div class="signature">Witness 2</div></div>
@endif
@endif
</div></section>
@endforeach
<script src="{{ asset('template/admin/plugins/jquery/jquery.min.js') }}"></script><script src="{{ asset('js/booking-document-print.js') }}"></script>
</body></html>