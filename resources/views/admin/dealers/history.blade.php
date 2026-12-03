@extends('admin.layouts.master')
@section('title','Dealer History')
@section('content')
<div class="container-fluid py-2">
<div class="d-flex align-items-center mb-2"><h5 class="mr-auto mb-0">{{ $record->code }} — {{ $record->name }}</h5><a href="{{ route('dealers.index') }}" class="btn btn-outline-primary btn-sm">Back to Dealers</a></div>
<div class="card"><div class="card-header font-weight-bold">Permanent Account — {{ $record->account?->subheadAccounting?->name }}</div>
<div class="card-body py-2"><div class="row">
<div class="col-md-3">Debit: <strong>{{ number_format((float)$totals->debit,2) }}</strong></div>
<div class="col-md-3">Credit: <strong>{{ number_format((float)$totals->credit,2) }}</strong></div>
<div class="col-md-3">Net payable (Cr − Dr): <strong>{{ number_format((float)bcsub((string)$totals->credit,(string)$totals->debit,2),2) }}</strong></div>
<div class="col-md-3">Legacy broker references: <strong>{{ $legacyBookings }}</strong></div></div>
<small class="text-muted">All active permanent-account ledger entries; not a commission eligibility or payment allocation report. Legacy count uses exact child-account identity, including historical bookings.</small></div>
<div class="table-responsive" style="max-height:45vh;overflow:auto"><table class="table table-striped table-bordered mb-0"><thead><tr><th>Date</th><th>Voucher</th><th>Description</th><th class="text-right">Debit</th><th class="text-right">Credit</th></tr></thead>
<tbody>@forelse($entries as $row)<tr><td>{{ $row->date }}</td><td>{{ $row->type }}-{{ $row->voucher_number }}</td><td>{{ $row->detail }}</td><td class="text-right">{{ number_format((float)$row->amount_in,2) }}</td><td class="text-right">{{ number_format((float)$row->amount_out,2) }}</td></tr>@empty<tr><td colspan="5" class="text-center text-muted">No active ledger entries.</td></tr>@endforelse</tbody></table></div>
<div class="card-footer">{{ $entries->links('pagination::bootstrap-4') }}</div></div>
<div class="card"><div class="card-header font-weight-bold">Registration Activity (latest 50 captured events)</div><div class="table-responsive" style="max-height:30vh;overflow:auto"><table class="table table-striped table-bordered mb-0"><thead><tr><th>Date</th><th>Action</th><th>Actor</th><th>Changed fields</th></tr></thead><tbody>
@forelse($audit as $event)<tr><td>{{ $event->created_at }}</td><td>{{ str_replace('dealers.','',$event->route_name) }}</td><td>{{ $event->actor ?? '#'.$event->actor_id }}</td><td>{{ implode(', ',array_keys(json_decode($event->after_values??'{}',true)??[])) ?: 'Recorded change' }}</td></tr>@empty<tr><td colspan="4" class="text-muted text-center">No captured activity available.</td></tr>@endforelse
</tbody></table></div></div></div>
@endsection
