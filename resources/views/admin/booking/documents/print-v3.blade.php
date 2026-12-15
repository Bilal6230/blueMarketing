@php
$d=$payload['data'];
$proposal=$payload['kind']==='proposal';
$draft=$payload['kind']==='draft';
$heading=$payload['heading']??!$proposal;
$buyer=$d['buyer']??[];
$plot=$d['plot']??[];
$p=$d['pricing']??[];
$a=$d['agreement']??[];
$plan=$d['plan']??null;
$regular=$plan['regular']??[];
$additional=$plan['additional']??[];
$non=static fn($v)=>$v===null||trim((string)$v)===''?'NON':$v;
$blank=static fn($v)=>$v===null||trim((string)$v)===''?'':$v;
$money=static fn($v)=>$v===null||$v===''?'NON':number_format((float)$v,2);
$unit=match((string)($plot['unit']??'')){'1'=>'Square Feet','2'=>'Marla','3'=>'Kanal',default=>$non($plot['unit']??null)};
$size=$plot['size']??null;
$sizeText=$size===null?'NON':rtrim(rtrim(number_format((float)$size,4,'.',''),'0'),'.');
$discount=(string)($p['discount']??0);
$gross=bcadd((string)$d['total'],$discount,2);
$perUnit=static fn($v)=>$size!==null && (float)$size>0?bcdiv(bcadd(bcdiv((string)$v,(string)$size,5),'0.005',5),'1',2):null;
$percent=bccomp($gross,'0',2)>0?bcdiv(bcmul($discount,'100',6),$gross,4):'0';
$extra=[];
foreach(['corner_charge'=>'Corner Charges','park_charge'=>($d['facing_charge_name']??'Park Facing').' Charges'] as $key=>$label)if(bccomp((string)($p[$key]??0),'0',2)>0)$extra[]=$label.': '.$money($p[$key]);
if(bccomp((string)($d['other_charges']??0),'0',2)>0)$extra[]='Other Charges: '.$money($d['other_charges']);
$frequency=[1=>'Monthly',3=>'Three-Monthly',6=>'Six-Monthly',12=>'Annual'][(int)($plan['frequency']??0)]??'NON';
$regularAmounts=array_values(array_unique(array_map(fn($r)=>$money($r['amount']),$regular)));
$regularText=$regularAmounts?implode(' / ',$regularAmounts):'NON';
$additionalText=implode(', ',array_map(fn($r)=>$r['name'].' '.$r['date'].' ('.$money($r['amount']).')',$additional));
$location=implode(', ',array_filter([$plot['sector']??null,$plot['block']??null]));
$notice=$proposal?'NONBINDING PROPOSAL — NOT A BOOKING OR RECEIPT':($draft?'DRAFT — NOT AN APPROVED BOOKING OR RECEIPT':(in_array($d['status'],['cancelled','inactive'],true)?strtoupper($d['status']).' BOOKING — HISTORICAL RECORD':'BOOKING — NOT A PAYMENT RECEIPT'));
$remarks=implode('; ',array_filter([$additionalText,$a['remarks']??null]));
@endphp
<!doctype html><html lang="en"><head><meta charset="utf-8"><title>{{ $d['number'] }}</title>
<style>
@@page{size:{{ (float)$payload['paper']['width'] }}mm {{ (float)$payload['paper']['height'] }}mm;margin:0}*{box-sizing:border-box}body{margin:0;background:#e6edf5;color:#111;font:10pt Arial,sans-serif}.toolbar{position:sticky;top:0;background:white;padding:12px;text-align:center;z-index:4}.toolbar button{padding:9px 18px;background:#0669aa;color:white;border:0;border-radius:4px;cursor:pointer}.toolbar a{margin:0 15px}.sheet{width:{{ (float)$payload['paper']['width'] }}mm;min-height:{{ (float)$payload['paper']['height'] }}mm;margin:16px auto;background:white;padding:12mm 12mm 10mm;position:relative;overflow-wrap:anywhere}.agreement h1{text-align:center;color:#006bad;font-size:18pt;margin:0;font-weight:900}.address{text-align:center;color:#854300;font-size:9pt;font-weight:bold}.agreement h2{text-align:center;color:#c00000;font-size:12pt;margin:2mm 0 6mm}.bar{background:#416db6;color:white;font:11pt Georgia,serif;padding:2mm 3mm;margin:3mm 0}.bar.first{background:#0071b9}.line{display:table;width:100%;table-layout:fixed}.line>div{display:table-cell;padding:2mm 2mm;vertical-align:top}.rule{border-bottom:1px solid #333}.field{font-weight:normal}.value{font-weight:600}.note{font-size:8pt;background:#e1edf7;padding:1mm}.notice-title{border-top:2px solid #b00000;color:#b00000;font-weight:bold;font-size:8pt;padding:1mm}.declaration{font-weight:bold;line-height:1.3}.sign{padding-top:5mm}.meta{font-size:8pt;color:#555;text-align:center;margin-top:3mm}.proposal{padding:38mm 27mm 24mm;font-size:15pt;line-height:1.35}.proposal .content{position:relative}.proposal p{margin:0 0 4mm}.proposal .validity{margin-top:9mm;font-size:12pt}.schedule-table{width:100%;border-collapse:collapse}.schedule-table th,.schedule-table td{border:1px solid #999;padding:2mm;text-align:left}.schedule-table th{background:#e1edf7}.money{text-align:right!important}tr,.line,.bar,.sign{break-inside:avoid}.continuation{break-before:page}.sheet{break-after:auto}@@media print{body{background:white}.toolbar{display:none}.sheet{margin:0;print-color-adjust:exact;-webkit-print-color-adjust:exact}}
.proposal{padding:35mm 12% 18mm;font-size:12pt;line-height:1.3}.proposal p{margin:0 0 3mm}.proposal .content{left:{{ (float)$payload['offset_x'] }}mm;top:{{ (float)$payload['offset_y'] }}mm}.draft-watermark{position:absolute;top:43%;left:0;width:100%;text-align:center;transform:rotate(-35deg);font:bold 70pt Arial;color:#dedede;pointer-events:none}.agreement-content{position:relative}.sheet{padding-left:8mm;padding-right:8mm}.proposal{padding-left:12%;padding-right:12%}
@if($payload['paper']['width']<180)
.agreement{font-size:8pt;padding:7mm}.agreement h1{font-size:13pt}.agreement h2{font-size:10pt}.bar{font-size:9pt;margin:2mm 0;padding:1mm}.line>div{padding:1mm}.proposal{font-size:10pt;padding-top:26mm}.proposal p{margin-bottom:2mm}
@endif
/* Shared agreement geometry: Legal reference, proportionally adapted to the selected paper.
   Content remains in normal flow so long values are never clipped. */
.agreement{padding:13mm 12mm 12mm;font:9.5pt/1.24 Arial,sans-serif;min-height:{{ (float)$payload['paper']['height'] }}mm}
.agreement h1{font-size:17pt;letter-spacing:.15pt}
.agreement .address{font-size:8pt}
.agreement h2{font-size:11pt;margin:1mm 0 5mm}
.agreement .meta{font-size:7pt;margin:0 0 2mm}
.agreement .bar{font-size:10.5pt;margin:2mm 0 2mm;padding:2mm 2.5mm;line-height:1.15}
.agreement .line>div{padding:1.9mm 1.5mm;vertical-align:middle}
.agreement .rule{border-bottom:.6pt solid #333}
.agreement p{margin:3mm 0}
.agreement .declaration{font-size:9.5pt;line-height:1.23}
.agreement .note{font-size:8pt;line-height:1.2;padding:1.2mm}
.agreement .notice-title{font-size:8pt;padding:1mm}
.agreement .sign{padding-top:0}
.agreement .sign>div{padding:3mm 1.5mm}
.agreement .rule[style]{height:4mm!important}
.agreement .fill-field{display:flex;align-items:baseline;gap:1mm}
.agreement .fill-field>span:first-child{flex:0 1 auto}
.agreement .fill-value{flex:1;min-width:6mm;border-bottom:.6pt solid #444;min-height:1em;overflow-wrap:anywhere;font-weight:normal}
.agreement .signature-label{color:#315b9b;font-size:8.5pt}
.agreement .signature-group{break-inside:avoid}
.agreement .buyer-row>div:first-child{width:50%}
.agreement .property-row>div:nth-child(1){width:17%}
.agreement .property-row>div:nth-child(2){width:23%}
.agreement .property-row>div:nth-child(3){width:28%}
.agreement .property-row>div:nth-child(4){width:32%}
.agreement .witness-row>div:first-child{width:39%}
.agreement .witness-row>div:nth-child(2){width:30%}
.agreement .witness-row>div:nth-child(3){width:31%}
.agreement .pricing-start{margin-top:3mm}
.agreement .remarks{min-height:8mm;padding-top:2mm;color:#006bad;border-bottom:.5pt solid #b7cde1}
.agreement .authorization-end{border-top:.6pt solid #444;padding-top:1mm}
.draft-watermark{top:43%;font-size:90pt;color:#e0e0e0}
@if($payload['paper']['height']<=335 || $payload['paper']['width']<200)
.agreement{padding:9mm 10mm;font-size:8.5pt;line-height:1.16}
.agreement h1{font-size:15pt}
.agreement h2{font-size:10pt;margin:1mm 0 3mm}
.agreement .bar{font-size:9.5pt;padding:1.4mm 2mm;margin:1.4mm 0}
.agreement .line>div{padding:1.1mm 1mm}
.agreement p{margin:1.8mm 0}
.agreement .declaration{font-size:8.5pt}
.agreement .sign>div{padding:1.8mm 1mm}
.agreement .remarks{min-height:5mm}
@endif
@if($payload['paper']['height']<=220 || $payload['paper']['width']<160)
.agreement{padding:5mm;font-size:7pt;line-height:1.12}
.agreement h1{font-size:11pt}
.agreement h2,.agreement .bar{font-size:8pt}
.agreement .bar{padding:.8mm 1mm;margin:1mm 0}
.agreement .line>div{padding:.5mm .8mm}
.agreement .note,.agreement .notice-title,.agreement .meta,.agreement .address,.agreement .declaration,.agreement .signature-label{font-size:7pt}
.agreement .sign>div{padding:.8mm}
.agreement .pricing-start{margin-top:1mm}
.agreement .remarks{min-height:3mm;padding-top:0}
.draft-watermark{font-size:65pt}
@endif
@@media print{
.agreement{min-height:0;height:auto;margin:0}
.agreement-content{break-inside:auto}
}
.brand-head{position:absolute;top:0;left:0;width:100%;height:36mm;overflow:hidden;background:#fff}
.wave{position:absolute;width:115%;height:23mm;left:-5%;top:-8mm;background:#00356b;border-radius:0 0 55% 38%;transform:rotate(-4deg)}
.wave.light{background:#0099d5;top:-12mm;transform:rotate(5deg)}
.brand-logo{position:absolute;top:7mm;left:12mm;width:40mm;height:22mm;object-fit:contain}
.brand-name{position:absolute;right:10mm;top:18mm;color:#173b64;font-size:21pt;letter-spacing:1px;text-align:right}
.brand-name small{display:block;font-size:8pt;letter-spacing:0}
.proposal .watermark{position:absolute;left:27%;top:43%;width:46%;opacity:.075;pointer-events:none}
.proposal-footer{margin-top:12mm;border-bottom:8mm solid #006bad;color:#173b64;font-size:9pt;padding-bottom:3mm}
/* Preserve reserved stationery geometry when headings are not printed. */
.preprinted-heading,.preprinted-agreement .bar{visibility:hidden}
.agreement .line>div{font-size:.90em}
.agreement .fill-field>span:first-child{font-size:.94em}
.agreement .buyer-row .fill-value{font-size:.88em;line-height:1.2}
.agreement .fill-value{min-width:0;overflow-wrap:anywhere}
.proposal .brand-head{height:32mm}
.proposal .brand-name{font-size:15pt;right:6mm;top:19mm}
.proposal .brand-name small{font-size:6pt}
.proposal .brand-logo{width:28mm;left:6mm;top:5mm;height:17mm}
.proposal-footer{margin-top:4mm;border-bottom-width:4mm;position:relative}
@if($payload['paper']['width']<180)
.proposal .brand-head{height:24mm}
.proposal .brand-name{font-size:10pt;top:14mm}
.proposal .brand-name small{font-size:5pt}
.proposal .brand-logo{width:23mm;height:12mm;top:3mm}
@endif
/* Physical sheet-relative dimensions, not viewport-relative percentage padding.
   Screen and print use the same content width and vertical geometry. */
.branded-proposal{display:flex;flex-direction:column;align-items:stretch;min-height:calc({{ (float)$payload['paper']['height'] }}mm - 1mm);padding:{{ round((float)$payload['paper']['height']*.215,2) }}mm {{ round((float)$payload['paper']['width']*.17,2) }}mm 0;font-size:{{ round(min(20,max(8,min((float)$payload['paper']['width']*.087,(float)$payload['paper']['height']*.058))),2) }}pt;line-height:1.23}
.branded-proposal .brand-head{height:{{ round((float)$payload['paper']['height']*.185,2) }}mm;background:transparent;overflow:visible}
.branded-proposal .proposal-wave{position:absolute;left:0;top:0;width:100%;height:100%;display:block}
.branded-proposal .brand-logo{left:5%;top:12%;width:26%;height:65%;object-fit:contain}
.branded-proposal .brand-name{right:10%;top:65%;font-size:{{ round(min(26,(float)$payload['paper']['width']*.135),2) }}pt;letter-spacing:.7pt}
.branded-proposal .brand-name small{font-size:{{ round(min(9,(float)$payload['paper']['width']*.045),2) }}pt}
.branded-proposal .watermark{left:50%;top:56%;width:44%;transform:translate(-50%,-50%);opacity:.075}
.branded-proposal .content{z-index:1;width:100%;min-width:0;flex:none;overflow-wrap:break-word;word-break:normal}
.branded-proposal p{margin:0 0 {{ round((float)$payload['paper']['height']*.012,2) }}mm}
.branded-proposal .validity{font-size:.85em;margin-top:{{ round((float)$payload['paper']['height']*.027,2) }}mm;margin-bottom:{{ round((float)$payload['paper']['height']*.012,2) }}mm}
.branded-proposal .proposal-footer{position:relative;align-self:center;flex:none;width:{{ (float)$payload['paper']['width'] }}mm;margin:auto 0 0;padding:{{ round((float)$payload['paper']['height']*.012,2) }}mm {{ round((float)$payload['paper']['width']*.045,2) }}mm {{ round((float)$payload['paper']['height']*.055,2) }}mm;border:0;font-size:{{ round(min(10,(float)$payload['paper']['width']*.05),2) }}pt;line-height:1.4;break-inside:avoid}
.branded-proposal .proposal-footer .proposal-wave{top:auto;bottom:0;height:{{ round((float)$payload['paper']['height']*.10,2) }}mm}
.branded-proposal .proposal-contact{position:relative;z-index:1}
</style></head><body>
<div class="toolbar"><button id="print-document" type="button">Print / Save as PDF</button><a href="{{ $previewUrl }}">Back to print configuration</a>{{ $payload['paper']['name'] }} · {{ $payload['paper']['width'] }} × {{ $payload['paper']['height'] }} mm · 100% scale · Headers/footers off</div>
@if($proposal)
<section class="sheet proposal{{ $heading ? ' branded-proposal' : '' }}">@if($heading)<div class="brand-head"><svg class="proposal-wave" viewBox="0 0 1000 200" preserveAspectRatio="none" aria-hidden="true"><path fill="#09254f" d="M0 0H1000V100C780 70 610 24 440 25S120 125 0 155Z"/><path fill="#008dcc" d="M0 145C180 65 290 6 440 25S730 95 1000 135V10C800 14 630 45 440 65S100 210 0 145Z"/></svg><img class="brand-logo" src="{{ asset('images/logo/blue-marketing-logo.png') }}" alt="Blue Marketing"><div class="brand-name">BLUE MARKETING<small>Business Development &amp; Real Estate Marketing Company</small></div></div>
<img class="watermark" src="{{ asset('images/logo/blue-marketing-logo.png') }}" alt="">
@endif<div class="content">
<p>Proposal: {{ $non($d['number']) }}</p>
<p>Proposal For: {{ $non($buyer['buyer_name']??$buyer['name']??null) }}</p>
<p>PLOT: NO {{ $non($plot['name']??null) }}@if(!empty($plot['block'])), {{ $plot['block'] }}@endif, {{ $sizeText }} {{ $unit }}</p>
<p>Price Per {{ $unit }}: {{ $money($p['plot_rate']??null) }}</p>
<p>Extra Charges: {{ $extra?implode(', ',$extra):'NON' }}</p>
<p>Total Amount: {{ $money($gross) }}</p>
<p>Discount/{{ $unit }}: {{ $money($perUnit($discount)) }} ({{ $percent }}%)</p>
<p>Total Discount: {{ $money($discount) }}</p>
<p>Final Price/{{ $unit }}: {{ $money($perUnit($d['total'])) }}</p>
<p>Final Total Value: {{ $money($d['total']) }}</p>
<p>Initial Advance: {{ $money($plan['advance']??null) }}</p>
<p>{{ $plan===null?'NON':count($regular) }} Installments {{ $frequency }}: {{ $regularText }}</p>
<p>Additional Payments: {{ $non($additionalText) }}</p>
@if(!empty($d['proposal_terms']))<p style="white-space:pre-wrap;overflow-wrap:anywhere">Terms: {{ $d['proposal_terms'] }}</p>@endif
<p class="validity">Note: This Proposal is valid until {{ $non($d['valid_until']??null) }} if plot available.</p>
</div>@if($heading)<footer class="proposal-footer"><div class="proposal-contact"><div>0300-3821088</div><div>Shop no 215, A Block Phase-1 Etihad Garden, Rahim Yar Khan</div><div>facebook.com/BlueMarketingPK &nbsp; · &nbsp; www.bluemarketing.com.pk</div></div><svg class="proposal-wave" viewBox="0 0 1000 140" preserveAspectRatio="none" aria-hidden="true"><path fill="#008dcc" d="M0 140H1000V0C865 85 840 15 740 55S430 140 0 140Z"/><path fill="#09254f" d="M0 140H1000V25C860 130 800 130 680 103S420 140 0 140Z"/></svg></footer>@endif</section>
@else
<section class="sheet agreement{{ $draft ? ' draft-agreement' : '' }}{{ $heading ? '' : ' preprinted-agreement' }}">@if($draft)<div class="draft-watermark" aria-hidden="true">DRAFT</div>@endif<div class="agreement-content">
<div class="agreement-heading{{ $heading ? '' : ' preprinted-heading' }}"><h1>{{ strtoupper($payload['project']) }}</h1><div class="address">{{ strtoupper($non($payload['project_address']??null)) }}</div><h2>PLOT BOOKING &amp; SALE AGREEMENT</h2></div>
<div class="meta">{{ $notice }} · {{ strtoupper($payload['copy']) }} COPY · Version {{ $revision }}</div>
<div class="line"><div>Agreement/File no. <b>{{ $non($d['number']) }}</b></div><div style="text-align:right">Date: <b>{{ $non($d['date']??null) }}</b></div></div>
<div class="bar first">BUYER/ APPLICANT INFORMATION</div>
<div class="line buyer-row"><div><div class="fill-field"><span>Buyer Name:</span><span class="fill-value">{{ $non($buyer['buyer_name']??$buyer['name']??null) }}</span></div></div><div><div class="fill-field"><span>Father / Husband:</span><span class="fill-value">{{ $non($buyer['father_name']??null) }}</span></div></div></div>
<div class="line"><div><div class="fill-field"><span>CNIC NO:</span><span class="fill-value">{{ $non($buyer['cnic']??null) }}</span></div></div><div><div class="fill-field"><span>Mobile No:</span><span class="fill-value">{{ $non($buyer['mobile']??$buyer['phone']??null) }}</span></div></div></div>
<div class="line"><div><div class="fill-field"><span>Address:</span><span class="fill-value">{{ $non($buyer['address']??null) }}</span></div></div></div>
<div class="bar">PLOT/PROPERTY DETAILS</div>
<div class="line property-row"><div><div class="fill-field"><span>Plot No:</span><span class="fill-value">{{ $non($plot['name']??null) }}</span></div></div><div><div class="fill-field"><span>Plot Type:</span><span class="fill-value">{{ match((string)($plot['type']??'')){'1'=>'Residential','2'=>'Commercial',default=>'NON'} }}</span></div></div><div><div class="fill-field"><span>Size &amp; Unit:</span><span class="fill-value">{{ $sizeText }} {{ $unit }}</span></div></div><div><div class="fill-field"><span>Location / Block:</span><span class="fill-value">{{ $non($location) }}</span></div></div></div>
<div class="bar">PRICE &amp; PAYMENT PLAN</div>
<div class="line rule pricing-start"><div>Price Per Unit: <b>{{ $money($p['plot_rate']??null) }}</b></div><div>Extra Charges: <b>{{ $extra?implode('; ',array_map(fn($charge)=>str_replace(' Charges:',':',$charge),$extra)):'NON' }}</b></div><div>Total Value: <b>{{ $money($gross) }}</b></div></div>
<div class="line rule"><div>Discount: <b>{{ $money($discount) }} ({{ $percent }}%)</b></div><div>Net Rate / {{ $unit }}: <b>{{ $money($perUnit($d['total'])) }}</b></div><div>Net Total: <b>{{ $money($d['total']) }}</b></div></div>
<div class="line rule"><div>Advance: <b>{{ $money($plan['advance']??null) }}</b></div><div>Frequency: <b>{{ $frequency }}</b></div><div>Plan Period: <b>{{ $regular&&isset($plan['frequency'])?count($regular)*(int)$plan['frequency'].' months':'NON' }}</b></div></div>
<div class="line rule"><div>Installments: <b>{{ $plan===null?'NON':count($regular) }}</b></div><div>Installment Amount: <b>{{ $regularText }}</b></div><div>First Due Date: <b>{{ $non($regular[0]['date']??null) }}</b></div></div>
<div class="line"><div>Booking Date: <b>{{ $non($a['token_date']??$d['date']??null) }}</b></div><div>Dealer / Reference: <b>{{ $non(implode(', ',array_filter(array_merge($d['dealer_names']??[],[$a['reference']??null])))) }}</b></div><div>Received By: <b>{{ $non($d['received_by']??null) }}</b></div></div>
<p class="remarks">Other Schedule/Remarks: <b>{{ $non($remarks) }}</b></p>
<div class="notice-title">IMPORTANT PAYMENT EVIDENCE NOTICE:</div><div class="note">All booking advances, token money and subsequent official Payment Slip issued by {{ $payload['project'] }}. A separate official Payment Slip must be issued for every payment. The buyer must retain each slip as proof of payment. No payment shall be treated as acknowledged by the Center without an official Payment Slip.</div>
<div class="bar">BUYER DECLARATION &amp; AUTHORIZATION ( MUKHTARNAMA)</div>
<p class="declaration">I confirm that I have read and understood the details stated above and that they are correct. The attached payment schedule, if any, shall form part of this agreement.</p>
<div class="rule" style="height:4mm"></div>
<div class="line"><div><div class="fill-field"><span>Representative:</span><span class="fill-value">{{ $blank($a['representative_name']??null) }}</span></div></div><div><div class="fill-field"><span>Father / Husband:</span><span class="fill-value">{{ $blank($a['representative_father']??null) }}</span></div></div></div>
<div class="line"><div><div class="fill-field"><span>Rep. CNIC:</span><span class="fill-value">{{ $blank($a['representative_cnic']??null) }}</span></div></div><div><div class="fill-field"><span>Rep. Mobile:</span><span class="fill-value">{{ $blank($a['representative_mobile']??null) }}</span></div></div></div>
<div class="line"><div><div class="fill-field"><span>Rep. Address:</span><span class="fill-value">{{ $blank($a['representative_address']??null) }}</span></div></div></div>
<p class="declaration authorization-end">I, the undersigned buyer, hereby authorize the above-named representative, if filled in, to act on my behalf only in matters relating to the plot described in this.</p>
<div class="signature-group"><div class="bar first">SIGNATURE &amp; WITNESSES</div>
@if($draft)
<div class="line sign"><div><div class="fill-field signature-label"><span>BUYER SIGNATURE:</span><span class="fill-value"></span></div></div><div><div class="fill-field signature-label"><span>PROJECT REP.:</span><span class="fill-value"></span></div></div></div>
@elseif(!in_array($d['status'],['cancelled','inactive'],true))
<div class="line sign"><div><div class="fill-field signature-label" aria-label="Buyer signature"><span>BUYER SIGNATURE:</span><span class="fill-value"></span></div></div><div><div class="fill-field signature-label"><span>PROJECT REP.:</span><span class="fill-value"></span></div></div></div>
@endif
@foreach([1,2] as $n)
<div class="line sign witness-row"><div><div class="fill-field"><span>Witness {{ $n }} Name:</span><span class="fill-value">{{ $blank($a['witness'.$n.'_name']??null) }}</span></div></div><div><div class="fill-field"><span>CNIC:</span><span class="fill-value">{{ $blank($a['witness'.$n.'_cnic']??null) }}</span></div></div><div><div class="fill-field"><span>Signature:</span><span class="fill-value"></span></div></div></div>
@endforeach
</div>
@if(!empty($d['legacy_buyer_missing']))<p>Historical buyer snapshot unavailable. Verify original signed record.</p>@endif
</div></section>
@endif
<script src="{{ asset('template/admin/plugins/jquery/jquery.min.js') }}"></script><script src="{{ asset('js/booking-document-print.js') }}?v=3"></script></body></html>
