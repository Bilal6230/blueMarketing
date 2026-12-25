<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>Transfer Credit TR-{{ $row->transfer_number }}</title>
<style>body{font:14px Arial,sans-serif;margin:24px}table{border-collapse:collapse;width:100%}th,td{border:1px solid #333;padding:7px;text-align:left} @media print{button{display:none}}</style>
</head><body>
@include('admin.partials.project_print_identity',['brandingProjectId'=>$row->project_id])
<h2>Transfer Settlement / Credit TR-{{ $row->transfer_number }}</h2>
<p>Booking: {{ $booking->final_booking_number ?? $booking->id }} | Transfer date: {{ $row->transfer_date }} | Method: {{ ucfirst($row->mode) }}</p>
<p>From: {{ $old->first_name }} {{ $old->last_name }} | To: {{ $new->first_name }} {{ $new->last_name }}</p>
<p>Shifted credit Rs. {{ $row->shift_amount }} | Refund payable Rs. {{ $row->refund_amount }}</p>
<table><thead><tr><th>Original slip</th><th>Date</th><th>Payment method</th><th>Original amount</th><th>Shifted amount</th></tr></thead><tbody>
@foreach(json_decode($row->source_receipts,true) as $receipt)
@if(bccomp($receipt['shifted_amount'],'0',2)>0)
<tr><td>{{ $receipt['number'] }}</td><td>{{ $receipt['date'] }}</td><td>{{ $receipt['method'] }}</td><td>{{ $receipt['amount'] }}</td><td>{{ $receipt['shifted_amount'] }}</td></tr>
@endif
@endforeach
</tbody></table>
<p>This document records transferred credit only; it is not a new cash or bank receipt.</p>
@if($row->affidavit_number)<p>Affidavit: {{ $row->affidavit_number }} ({{ $row->affidavit_date }})</p>@endif
@if(!empty($row->financial_terms['reference']))<p>Reference: {{ $row->financial_terms['reference'] }}</p>@endif
@if(!empty($row->financial_terms['details']))<p>Details: {{ $row->financial_terms['details'] }}</p>@endif
<p>{{ $row->note }}</p><button onclick="window.print()">Print</button>
</body></html>
