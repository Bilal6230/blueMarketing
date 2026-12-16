@if($summary !== null)
<section class="border rounded mb-3 p-3" aria-label="Customer purchase summary">
    <h6 class="font-weight-bold text-primary mb-3">Purchase Summary</h6>
    <div class="row mb-3">
        @foreach(['count'=>'Active purchases','sale'=>'Active sale total','paid'=>'Received','outstanding'=>'Outstanding (net)'] as $key=>$label)
        <div class="col-sm-6 col-lg-3 mb-2">
            <div class="border rounded p-2 bg-light">
                <small class="text-muted d-block">{{ $label }}</small>
                <strong>{{ $summary['totals'][$key] ?? 'Unavailable' }}</strong>
            </div>
        </div>
        @endforeach
    </div>
    @if(!$summary['financial'])
    <p class="small text-muted">Payment balances require booking report and accounting permissions.</p>
    @elseif($summary['totals']['unverified'])
    <p class="alert alert-warning small">Some active purchases require reconciliation. Combined payment balances are unavailable.</p>
    @endif
    <div class="table-responsive">
        <table class="table table-sm table-bordered table-striped mb-2">
            <thead><tr><th>Booking / date</th><th>Plot</th><th>Status</th><th>Sale</th><th>Received</th><th>Outstanding</th><th>Schedule / payment</th><th>Original</th></tr></thead>
            <tbody>
            @forelse($summary['rows'] as $row)
            <tr>
                <td>{{ $row['reference'] }}<br><small>{{ $row['date'] }}</small></td>
                <td>{{ $row['plot'] }}</td>
                <td><span class="badge {{ $row['active']?'badge-success':'badge-secondary' }}">{{ $row['status'] }}</span></td>
                <td>{{ $row['sale'] }}</td>
                <td>{{ $row['paid'] ?? '—' }}</td>
                <td>{{ $row['outstanding'] ?? '—' }}
                    @if($row['refund_remaining']!==null)<small class="d-block">Refund remaining: {{ $row['refund_remaining'] }}</small>@endif
                </td>
                <td>{{ $row['schedule_count'] ?? '—' }} schedule entries
                    @if($row['scheduled']!==null)<small class="d-block">Scheduled: {{ $row['scheduled'] }}</small>@endif
                    <small class="d-block">{{ $row['payment_state'] }}</small>
                    @if($row['evidence'])<small class="d-block text-muted">{{ $row['evidence'] }}</small>@endif
                </td>
                <td>
                    @if($row['history_url'])<a class="d-block" target="_blank" rel="noopener" href="{{ $row['history_url'] }}">Booking history</a>@endif
                    @if($row['print_url'])<a class="d-block" target="_blank" rel="noopener" href="{{ $row['print_url'] }}">Print / PDF</a>@endif
                </td>
            </tr>
            @empty
            <tr><td colspan="8" class="text-muted">No authorized purchases recorded.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <p class="text-muted small mb-0">Historical and cancelled sales are excluded from active totals. Legacy receipt attribution is identified separately. Individual installment allocation belongs to recovery. Loyalty rewards are not configured.</p>
</section>
@endif
