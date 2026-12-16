<section aria-label="Recovery summary">
    <h6 class="text-primary font-weight-bold">Recovery · {{ $summary['as_of'] }}</h6>
    <p class="small text-muted">Verified bookings only in aging totals. Oldest-due-first is a read-only estimate, not a posted installment allocation. Cancelled and archived sales excluded.</p>
    <div class="row mb-2">
        @foreach(['overdue'=>'Overdue','due_today'=>'Due today','upcoming'=>'Upcoming','credit'=>'Excess receipts','review'=>'Bookings requiring review'] as $key=>$label)
        <div class="col-sm-6 col-lg mb-2"><div class="border rounded p-2 bg-light"><small class="d-block text-muted">{{ $label }}</small><strong>{{ $summary['totals'][$key] }}</strong></div></div>
        @endforeach
    </div>
    @if($summary['totals']['review'])<p class="alert alert-warning small">Totals are partial: bookings requiring review are excluded from aging.</p>@endif
    <div class="row mb-3">
        @foreach($summary['totals']['aging'] as $bucket=>$amount)
        <div class="col-sm-6 col-lg-3 mb-2"><div class="border rounded p-2"><small class="d-block">{{ $bucket }} days overdue</small><strong>{{ $amount }}</strong></div></div>
        @endforeach
    </div>
    @forelse($summary['rows'] as $row)
        <details class="border rounded p-2 mb-2">
            <summary class="font-weight-bold">{{ $row['reference'] }} · {{ $row['plot'] }} — {{ $row['state'] }} · Outstanding: {{ $row['outstanding'] ?? 'Unavailable' }}</summary>
            <div class="small mt-2">Assigned primary owner: {{ $row['owner'] }} · Sale: {{ $row['sale'] }} · Received: {{ $row['received'] ?? 'Unavailable' }}</div>
            <div class="small text-muted">{{ $row['evidence'] ?? '' }} @if($row['rescheduled']) · Schedule amended @endif</div>
            @if($row['history_url'])<a target="_blank" rel="noopener" href="{{ $row['history_url'] }}">Original booking history</a>@endif
            @if($row['installments'])
            <div class="table-responsive mt-2"><table class="table table-sm table-bordered table-striped mb-0">
                <thead><tr><th>Installment</th><th>Due date</th><th>Scheduled</th><th>Projected paid</th><th>Remaining</th><th>Payment status</th><th>Due status</th></tr></thead>
                <tbody>@foreach($row['installments'] as $line)
                    <tr><td>{{ $line['name'] }}</td><td>{{ $line['date'] }}</td><td>{{ $line['amount'] }}</td><td>{{ $line['allocated'] }}</td><td>{{ $line['remaining'] }}</td><td>{{ $line['status'] }}</td><td>{{ $line['status']==='Paid'?'Settled':ucfirst(str_replace('_',' ',$line['timing'])) }}</td></tr>
                @endforeach</tbody>
            </table></div>
            @else<p class="small text-muted mb-0">Installment balances unavailable until source reconciliation.</p>@endif
            @if(isset($row['confirmations']))
            <h6 class="mt-3">Payment confirmation evidence</h6>
            <p class="small text-muted">{{ $row['confirmations']['state'] }}. Current balance is not a historical receipt-time balance. No customer message is sent.</p>
            @if($row['confirmations']['rows'])
            <div class="table-responsive"><table class="table table-sm table-bordered table-striped">
            <thead><tr><th>Receipt reference</th><th>Date</th><th>Confirmed amount</th><th>Current net balance</th><th>Delivery</th></tr></thead>
            <tbody>@foreach($row['confirmations']['rows'] as $receipt)
            <tr><td>{{ $receipt['reference'] }}</td><td>{{ $receipt['date'] }}</td><td>{{ $receipt['amount'] }}</td><td>{{ $receipt['current_balance'] }}</td><td>{{ $receipt['delivery'] }}</td></tr>
            @endforeach</tbody></table></div>
            @endif
            @endif
        </details>
    @empty<p class="text-muted">No authorized active purchases for recovery.</p>@endforelse
</section>
