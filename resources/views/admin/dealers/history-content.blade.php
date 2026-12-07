<div class="bm-history-workspace" data-history-tab="{{ $historyTab }}">
<div class="bm-history-heading"><h5 class="mb-0">{{ $record->code }} — {{ $record->name }}</h5><span class="text-muted small">Dealer financial history</span></div>
<nav class="bm-history-tabs" aria-label="Dealer history sections">
@foreach([['overview','Overview','fas fa-chart-pie'],['credits','Commission Credits','fas fa-file-invoice-dollar'],['payments','Payments','fas fa-money-check-alt'],['ledger','Account Ledger','fas fa-book'],['activity','Activity','fas fa-history']] as [$key,$label,$icon])
<a class="bm-history-tab {{ $historyTab===$key?'is-active':'' }}" href="{{ route('dealers.history',array_merge(['dealer'=>$record->id],$filters,['tab'=>$key])) }}" data-history-tab="{{ $key }}" @if($historyTab===$key) aria-current="page" @endif><i class="{{ $icon }} mr-1" aria-hidden="true"></i>{{ $label }}</a>
@endforeach
</nav>
<section class="bm-history-panel" aria-label="Dealer history content">
@if($historyTab==='overview')
<div class="bm-history-overview">
<div class="card-header font-weight-bold">Commission Ledger &amp; Outstanding Balance</div>
<div class="card-body py-2">
@if(!$commission['complete'])
<div class="alert alert-warning py-2">Reconciliation required. Totals below include verified credits only and must not be treated as complete.</div>
@endif
<div class="row">
@foreach(['credit'=>'Approved Commission','posted'=>'Posted Payments','outstanding'=>'Outstanding Payable','pending'=>'Pending Payments','held'=>'Held Allocations','available'=>'Available for Payment'] as $key=>$label)
<div class="col-6 col-lg-4 mb-2"><div class="bm-history-metric"><small class="text-muted d-block">{{ $label }}</small><strong class="bm-history-value">{{ number_format((float)$commission['totals'][$key],2) }}</strong></div></div>
@endforeach
</div>
<small class="text-muted d-block">Current lifetime totals; date and status filters affect commission credit and payment detail rows only. Pending payments reserve capacity but do not reduce outstanding payable.</small>
@if($commission['difference']!==null)
<div class="mt-2">Permanent ledger balance: <strong>{{ number_format((float)$commission['ledger_balance'],2) }}</strong> · Other / unreconciled net movement: <strong>{{ number_format((float)$commission['difference'],2) }}</strong></div>
<small class="text-muted">Difference between permanent-account net payable and verified commission outstanding; no legacy transactions are automatically attributed.</small>
@endif
@if(count($commission['issues']))
<details class="mt-2"><summary>Reconciliation notes ({{ count($commission['issues']) }})</summary><ul class="mb-0">@foreach($commission['issues'] as $issue)<li>{{ $issue }}</li>@endforeach</ul></details>
@endif
</div>
</div>
@elseif($historyTab==='credits')
<form method="GET" action="{{ route('dealers.history',$record->id) }}" class="dealer-history-filter px-3 pt-2">
<input type="hidden" name="tab" value="{{ $historyTab }}">
<div class="form-row align-items-end">
<div class="col-6 col-md-3 form-group mb-2"><label>From</label><input type="date" name="from" class="form-control form-control-sm" value="{{ $filters['from']??'' }}"></div>
<div class="col-6 col-md-3 form-group mb-2"><label>To</label><input type="date" name="to" class="form-control form-control-sm" value="{{ $filters['to']??'' }}"></div>
<div class="col-8 col-md-3 form-group mb-2"><label>Payment status</label><select name="payment_status" class="form-control form-control-sm"><option value="">All statuses</option>@foreach(['posted','pending','held','rejected','released'] as $status)<option value="{{ $status }}" @selected(($filters['payment_status']??'')===$status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
<div class="col-4 col-md-3 form-group mb-2"><button class="btn btn-primary btn-sm">Apply</button> <a class="btn btn-outline-secondary btn-sm dealer-history-reset" href="{{ route('dealers.history',[$record->id,'tab'=>$historyTab]) }}">Reset</a></div>
</div>
</form>
<div class="card-header font-weight-bold">Verified Commission Credits</div>
<div class="table-responsive bm-history-table"><table class="table table-bordered bm-account-table mb-0">
<thead><tr><th>Date</th><th>CV / Detail</th>@foreach(['Approved','Paid','Outstanding','Pending','Held','Available'] as $label)<th class="text-right">{{ $label }}</th>@endforeach</tr></thead>
<tbody>@forelse($creditRows as $credit)<tr><td>{{ $credit['date'] }}</td><td>{{ $credit['number'] }} / #{{ $credit['id'] }}</td>@foreach(['credit','posted','outstanding','pending','held','available'] as $key)<td class="text-right">{{ number_format((float)$credit[$key],2) }}</td>@endforeach</tr>@empty<tr><td colspan="8" class="text-center text-muted">No verified credits match the filters.</td></tr>@endforelse</tbody></table></div>
<div class="bm-history-footer"><small>Showing {{ $creditRows->firstItem()??0 }}–{{ $creditRows->lastItem()??0 }} of {{ $creditRows->total() }} records</small>{{ $creditRows->links('pagination::bootstrap-4') }}</div>

@elseif($historyTab==='payments')
<form method="GET" action="{{ route('dealers.history',$record->id) }}" class="dealer-history-filter px-3 pt-2">
<input type="hidden" name="tab" value="{{ $historyTab }}">
<div class="form-row align-items-end">
<div class="col-6 col-md-3 form-group mb-2"><label>From</label><input type="date" name="from" class="form-control form-control-sm" value="{{ $filters['from']??'' }}"></div>
<div class="col-6 col-md-3 form-group mb-2"><label>To</label><input type="date" name="to" class="form-control form-control-sm" value="{{ $filters['to']??'' }}"></div>
<div class="col-8 col-md-3 form-group mb-2"><label>Payment status</label><select name="payment_status" class="form-control form-control-sm"><option value="">All statuses</option>@foreach(['posted','pending','held','rejected','released'] as $status)<option value="{{ $status }}" @selected(($filters['payment_status']??'')===$status)>{{ ucfirst($status) }}</option>@endforeach</select></div>
<div class="col-4 col-md-3 form-group mb-2"><button class="btn btn-primary btn-sm">Apply</button> <a class="btn btn-outline-secondary btn-sm dealer-history-reset" href="{{ route('dealers.history',[$record->id,'tab'=>$historyTab]) }}">Reset</a></div>
</div>
</form>
<div class="card-header font-weight-bold">Commission Payment Allocation History</div>
<div class="table-responsive bm-history-table"><table class="table table-bordered bm-account-table mb-0">
<thead><tr><th>Date</th><th>Payment</th><th>CV Detail</th><th class="text-right">Allocated</th><th>Status</th><th>Release evidence</th></tr></thead>
<tbody>@forelse($paymentRows as $payment)<tr><td>{{ $payment['date']??'—' }}</td><td>{{ $payment['number'] }}</td><td>#{{ $payment['detail_id'] }}</td><td class="text-right">{{ number_format((float)$payment['amount'],2) }}</td><td>{{ $payment['status']==='released' && $payment['release_action']==='posted_void_release' ? 'Voided' : ucfirst($payment['status']) }}</td><td>{{ $payment['release_reason']??'—' }} @if($payment['released_at'])<small class="d-block">{{ $payment['released_at'] }}</small>@endif</td></tr>@empty<tr><td colspan="6" class="text-center text-muted">No matching payment allocations.</td></tr>@endforelse</tbody></table></div>
<div class="bm-history-footer"><small>Showing {{ $paymentRows->firstItem()??0 }}–{{ $paymentRows->lastItem()??0 }} of {{ $paymentRows->total() }} records</small>{{ $paymentRows->links('pagination::bootstrap-4') }}</div>

@elseif($historyTab==='ledger')
<div class="card-header font-weight-bold">Permanent Account — {{ $record->account?->subheadAccounting?->name }}</div>
<div class="card-body py-2"><div class="row">
<div class="col-md-3">Debit: <strong>{{ number_format((float)$totals->debit,2) }}</strong></div>
<div class="col-md-3">Credit: <strong>{{ number_format((float)$totals->credit,2) }}</strong></div>
<div class="col-md-3">Net payable (Cr − Dr): <strong>{{ number_format((float)bcsub((string)$totals->credit,(string)$totals->debit,2),2) }}</strong></div>
<div class="col-md-3">Legacy broker references: <strong>{{ $legacyBookings }}</strong></div></div>
<small class="text-muted">All active permanent-account ledger entries; not a commission eligibility or payment allocation report. Legacy count uses exact child-account identity, including historical bookings.</small></div>
<div class="table-responsive bm-history-table"><table class="table table-bordered bm-account-table mb-0"><thead><tr><th>Date</th><th>Voucher</th><th>Description</th><th class="text-right">Debit</th><th class="text-right">Credit</th></tr></thead>
<tbody>@forelse($entries as $row)<tr><td>{{ $row->date }}</td><td>{{ $row->type }}-{{ $row->voucher_number }}</td><td>{{ $row->detail }}</td><td class="text-right">{{ number_format((float)$row->amount_in,2) }}</td><td class="text-right">{{ number_format((float)$row->amount_out,2) }}</td></tr>@empty<tr><td colspan="5" class="text-center text-muted">No active ledger entries.</td></tr>@endforelse</tbody></table></div>
<div class="bm-history-footer"><small>Showing {{ $entries->firstItem()??0 }}–{{ $entries->lastItem()??0 }} of {{ $entries->total() }} records</small>{{ $entries->links('pagination::bootstrap-4') }}</div>
@else
<div class="card-header font-weight-bold">Registration Activity (latest 50 captured events)</div><div class="table-responsive bm-history-table"><table class="table table-bordered bm-account-table mb-0"><thead><tr><th>Date</th><th>Action</th><th>Actor</th><th>Changed fields</th></tr></thead><tbody>
@forelse($audit as $event)<tr><td>{{ $event->created_at }}</td><td>{{ str_replace('dealers.','',$event->route_name) }}</td><td>{{ $event->actor ?? '#'.$event->actor_id }}</td><td>{{ implode(', ',array_keys(json_decode($event->after_values??'{}',true)??[])) ?: 'Recorded change' }}</td></tr>@empty<tr><td colspan="4" class="text-muted text-center">No captured activity available.</td></tr>@endforelse
</tbody></table></div>
@endif
</section>
</div>
