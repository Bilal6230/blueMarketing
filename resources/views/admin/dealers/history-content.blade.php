<div class="bm-history-workspace" data-history-tab="{{ $historyTab }}" data-history-url="{{ route('dealers.history',$record->id) }}" data-history-filters="{{ json_encode($filters) }}">
<div class="bm-history-heading"><h5 class="mb-0">{{ $record->code }} — {{ $record->name }}</h5><span class="text-muted small">Dealer financial history</span></div>
<nav class="bm-history-tabs" aria-label="Dealer history sections">
@foreach([['overview','Overview','fas fa-chart-pie'],['credits','Commission Credits','fas fa-file-invoice-dollar'],['payments','Payments','fas fa-money-check-alt'],['ledger','Account Ledger','fas fa-book'],['activity','Activity','fas fa-history']] as [$key,$label,$icon])
<a class="bm-history-tab {{ $historyTab===$key?'is-active':'' }}" href="{{ route('dealers.history',['dealer'=>$record->id,'tab'=>$key]) }}" data-history-tab="{{ $key }}" @if($historyTab===$key) aria-current="page" @endif><i class="{{ $icon }} mr-1" aria-hidden="true"></i>{{ $label }}</a>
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
<div class="card-header font-weight-bold">Verified Commission Credits</div>
<div class="table-responsive bm-history-table"><table class="table table-bordered bm-account-table mb-0">
<thead><tr>@foreach(['date'=>'Date','number'=>'CV / Detail','credit'=>'Approved','posted'=>'Paid','outstanding'=>'Outstanding','pending'=>'Pending','held'=>'Held','available'=>'Available'] as $key=>$label)<th>{{ $label }}<button type="button" class="bm-account-col bm-history-col {{ !empty($columnFilters[$key]) || $sort===$key || (in_array($key,['date','created_at']) && (!empty($filters['from']) || !empty($filters['to']))) || ($key==='status' && !empty($filters['payment_status']))?'is-filtered':'' }}" data-column="{{ $key }}" data-label="{{ $label }}" aria-label="Sort or filter {{ $label }}" aria-expanded="false"><i class="fas fa-caret-down" aria-hidden="true"></i></button></th>@endforeach</tr></thead>
<tbody>@forelse($creditRows as $credit)<tr><td>{{ $credit['date'] }}</td><td>{{ $credit['number'] }} / #{{ $credit['id'] }}</td>@foreach(['credit','posted','outstanding','pending','held','available'] as $key)<td class="text-right">{{ number_format((float)$credit[$key],2) }}</td>@endforeach</tr>@empty<tr><td colspan="8" class="text-center text-muted">No verified credits match the filters.</td></tr>@endforelse</tbody></table></div>
@include('admin.dealers.history-footer',['pager'=>$creditRows])

@elseif($historyTab==='payments')
<div class="card-header font-weight-bold">Commission Payment Allocation History</div>
<div class="table-responsive bm-history-table"><table class="table table-bordered bm-account-table mb-0">
<thead><tr>@foreach(['date'=>'Date','number'=>'Payment','detail_id'=>'CV Detail','amount'=>'Allocated','status'=>'Status','release_reason'=>'Release evidence'] as $key=>$label)<th>{{ $label }}<button type="button" class="bm-account-col bm-history-col {{ !empty($columnFilters[$key]) || $sort===$key || (in_array($key,['date','created_at']) && (!empty($filters['from']) || !empty($filters['to']))) || ($key==='status' && !empty($filters['payment_status']))?'is-filtered':'' }}" data-column="{{ $key }}" data-label="{{ $label }}" aria-label="Sort or filter {{ $label }}" aria-expanded="false"><i class="fas fa-caret-down" aria-hidden="true"></i></button></th>@endforeach</tr></thead>
<tbody>@forelse($paymentRows as $payment)<tr><td>{{ $payment['date']??'—' }}</td><td>{{ $payment['number'] }}</td><td>#{{ $payment['detail_id'] }}</td><td class="text-right">{{ number_format((float)$payment['amount'],2) }}</td><td>{{ $payment['status']==='released' && $payment['release_action']==='posted_void_release' ? 'Voided' : ucfirst($payment['status']) }}</td><td>{{ $payment['release_reason']??'—' }} @if($payment['released_at'])<small class="d-block">{{ $payment['released_at'] }}</small>@endif</td></tr>@empty<tr><td colspan="6" class="text-center text-muted">No matching payment allocations.</td></tr>@endforelse</tbody></table></div>
@include('admin.dealers.history-footer',['pager'=>$paymentRows])

@elseif($historyTab==='ledger')
<div class="card-header font-weight-bold">Permanent Account — {{ $record->account?->subheadAccounting?->name }}</div>
<div class="card-body py-2"><div class="row">
<div class="col-md-3">Debit: <strong>{{ number_format((float)$totals->debit,2) }}</strong></div>
<div class="col-md-3">Credit: <strong>{{ number_format((float)$totals->credit,2) }}</strong></div>
<div class="col-md-3">Net payable (Cr − Dr): <strong>{{ number_format((float)bcsub((string)$totals->credit,(string)$totals->debit,2),2) }}</strong></div>
<div class="col-md-3">Legacy broker references: <strong>{{ $legacyBookings }}</strong></div></div>
<small class="text-muted">All active permanent-account ledger entries; not a commission eligibility or payment allocation report. Legacy count uses exact child-account identity, including historical bookings.</small></div>
<div class="table-responsive bm-history-table"><table class="table table-bordered bm-account-table mb-0"><thead><tr>@foreach(['date'=>'Date','number'=>'Voucher','detail'=>'Description','amount_in'=>'Debit','amount_out'=>'Credit'] as $key=>$label)<th>{{ $label }}<button type="button" class="bm-account-col bm-history-col {{ !empty($columnFilters[$key]) || $sort===$key || (in_array($key,['date','created_at']) && (!empty($filters['from']) || !empty($filters['to']))) || ($key==='status' && !empty($filters['payment_status']))?'is-filtered':'' }}" data-column="{{ $key }}" data-label="{{ $label }}" aria-label="Sort or filter {{ $label }}" aria-expanded="false"><i class="fas fa-caret-down" aria-hidden="true"></i></button></th>@endforeach</tr></thead>
<tbody>@forelse($entries as $row)<tr><td>{{ $row->date }}</td><td>{{ $row->type }}-{{ $row->voucher_number }}</td><td>{{ $row->detail }}</td><td class="text-right">{{ number_format((float)$row->amount_in,2) }}</td><td class="text-right">{{ number_format((float)$row->amount_out,2) }}</td></tr>@empty<tr><td colspan="5" class="text-center text-muted">No active ledger entries.</td></tr>@endforelse</tbody></table></div>
@include('admin.dealers.history-footer',['pager'=>$entries])
@else
<div class="card-header font-weight-bold">Registration Activity (latest 50 captured events)</div><div class="table-responsive bm-history-table"><table class="table table-bordered bm-account-table mb-0"><thead><tr>@foreach(['created_at'=>'Date','action'=>'Action','actor'=>'Actor','changed_fields'=>'Changed fields'] as $key=>$label)<th>{{ $label }}<button type="button" class="bm-account-col bm-history-col {{ !empty($columnFilters[$key]) || $sort===$key || (in_array($key,['date','created_at']) && (!empty($filters['from']) || !empty($filters['to']))) || ($key==='status' && !empty($filters['payment_status']))?'is-filtered':'' }}" data-column="{{ $key }}" data-label="{{ $label }}" aria-label="Sort or filter {{ $label }}" aria-expanded="false"><i class="fas fa-caret-down" aria-hidden="true"></i></button></th>@endforeach</tr></thead><tbody>
@forelse($activityRows as $event)<tr><td>{{ $event->created_at }}</td><td>{{ str_replace('dealers.','',$event->route_name) }}</td><td>{{ $event->actor ?? '#'.$event->actor_id }}</td><td>{{ implode(', ',array_keys(json_decode($event->after_values??'{}',true)??[])) ?: 'Recorded change' }}</td></tr>@empty<tr><td colspan="4" class="text-muted text-center">No captured activity available.</td></tr>@endforelse
</tbody></table></div>
@include('admin.dealers.history-footer',['pager'=>$activityRows])
@endif
</section>
</div>
