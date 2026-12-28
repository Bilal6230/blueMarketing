<div class="d-flex flex-wrap align-items-center justify-content-between mb-2">
    <strong>Agreement &amp; commission position</strong>
    <div>
        <button type="button" class="btn btn-outline-primary btn-sm cv-agreement-page" data-page="1"><i class="fas fa-sync-alt"></i> Refresh</button>
        @can('read dealer agreement revision')
            <a class="btn btn-outline-secondary btn-sm" href="{{ route('booking.dealer-revisions.index',['agreement'=>$agreement->id]) }}" target="_blank" rel="noopener">Agreement revisions <i class="fas fa-external-link-alt"></i></a>
        @endcan
    </div>
</div>
<div class="small mb-2 text-muted">Current terms: {{ ucfirst($agreement->commission_type) }} · {{ str_replace('_',' ',$agreement->basis) }} @if($agreement->percentage!==null) · {{ $agreement->percentage }}% @endif</div>
@if(!($evidence['authorization_ready'] ?? false))
    <div class="alert alert-warning py-2">{{ \App\Services\Booking\DealerCommissionReservation::message($evidence['blocker']??'CV_RECONCILIATION_REQUIRED') }} Unverified amounts are not treated as zero.</div>
@endif
<div class="row">
@foreach(['agreed'=>'Agreed commission','recorded_sale'=>'Recorded net sale','sale'=>'Verified net sale','paid'=>'Confirmed recovery','threshold'=>'Frozen threshold (%)','eligible'=>'Eligible commission','created'=>'Commission vouchers created','remaining'=>'Remaining agreed commission','available'=>'Available to create'] as $key=>$label)
    @php
        $value=$evidence[$key]??($key==='agreed'?$agreement->agreed_amount:null);
    @endphp
    <div class="col-6 col-md-4 mb-2"><div class="border rounded p-2 h-100">
        <small class="text-muted d-block">{{ $label }}</small><strong>{{ $value===null?'—':number_format((float)$value,$key==='threshold'?4:2) }}</strong>
    </div></div>
@endforeach
</div>
<small class="text-muted">Created includes active verified drafts and posted commission. Remaining is agreed less created. Available additionally applies the frozen recovery threshold. Final capacity is rechecked on save/approval.</small>
<details class="mt-2" open>
    <summary class="font-weight-bold">Commission voucher history ({{ $total }} linked credit rows)</summary>
    <div class="table-responsive mt-2">
        <table class="table table-sm table-bordered mb-1">
            <thead><tr><th>Voucher</th><th>Date</th><th>Linked credit</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($rows as $row)
                <tr><td>{{ $row['number'] }}</td><td>{{ $row['date'] }}</td><td class="text-right">{{ number_format((float)$row['credit'],2) }}</td><td>{{ $row['state'] }}</td></tr>
            @empty
                <tr><td colspan="4" class="text-muted">No linked commission vouchers.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="d-flex justify-content-between align-items-center">
        <small>Page {{ $page }} of {{ $lastPage }}</small>
        <div>
            <button type="button" class="btn btn-outline-secondary btn-sm cv-agreement-page" data-page="{{ max(1,$page-1) }}" @disabled($page<=1)>Previous</button>
            <button type="button" class="btn btn-outline-secondary btn-sm cv-agreement-page" data-page="{{ $page+1 }}" @disabled($page >= $lastPage)>Next</button>
        </div>
    </div>
</details>
