@extends('admin.layouts.master')
@section('title','Booking & Dealer Financial Dashboard')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<style>
.bd-financial{height:calc(100dvh - 112px);min-height:0!important;display:flex;flex-direction:column;overflow:hidden;color:#253f60}
.bd-financial .bd-heading{flex-shrink:0;padding:12px 16px;display:flex;justify-content:space-between;align-items:center;gap:8px}
.bd-financial .bd-heading h1{font-size:20px;font-weight:700;margin:0;color:#173a75}
.bd-financial .bd-panel{margin:0 12px 12px;flex:1 1 0%;min-height:0;display:flex;flex-direction:column;border:1px solid #b9cbe0;border-top:3px solid #2563eb;border-radius:7px;background:#fff;overflow:hidden}
.bd-financial .bd-body{overflow:hidden;min-height:0;flex:1;display:flex;flex-direction:column;padding:12px 16px}
.bd-tabs{flex-shrink:0;background:#f5f9ff;border-bottom:2px solid #c4d2e3;gap:4px;padding:5px 5px 0;flex-wrap:nowrap;overflow-x:auto}
.bd-tabs .nav-link{white-space:nowrap;font-size:13px;font-weight:650;color:#344d6c;border:1px solid transparent;border-radius:6px 6px 0 0}
.bd-tabs .nav-link.active{background:#fff;border-color:#c4d2e3;color:#185fc1;box-shadow:inset 0 -3px #2563eb}
.bd-tab-content{flex:1 1 0%;min-height:0;display:flex;flex-direction:column;overflow:hidden}
.bd-tab-content>.tab-pane.active{display:flex;flex-direction:column;flex:1 1 0%;min-height:0;overflow:auto;overscroll-behavior:contain}
.bd-tab-content .bd-table-wrap{flex:1 1 0%;min-height:0;overflow:auto}
.bd-table-wrap th{position:sticky;top:0;z-index:1;background:#e8f0fa}
.bd-financial #bd-warning{flex-shrink:0;margin-bottom:8px;padding:6px 10px;font-size:13px}
.bd-financial .bd-metric{min-height:80px;padding:10px}
.bd-financial .bd-metric label{margin-bottom:4px}
.bd-financial .bd-overview .row>[class*="col-"]{margin-bottom:10px!important}
.bd-financial .bd-metric{border:1px solid #bdcde0;border-radius:6px;background:#f5f9ff;padding:12px;min-height:94px}
.bd-financial .bd-metric strong{display:block;font-size:23px;color:#173a75;overflow-wrap:anywhere;font-variant-numeric:tabular-nums}
.bd-financial .bd-metric label{font-size:13px;color:#344d6c}
.bd-financial .bd-skeleton{height:26px;width:75%;border-radius:4px;background:linear-gradient(90deg,#e4eaf2,#f4f7fc,#e4eaf2);background-size:200% 100%;animation:bdLoading 1.2s infinite}
@keyframes bdLoading{to{background-position:-200% 0}}
@media(prefers-reduced-motion:reduce){.bd-financial .bd-skeleton{animation:none}}
.bd-financial .bd-footer{padding:10px 16px;border-top:1px solid #bdcde0;background:#f5f9ff;flex-shrink:0}
.bd-chart-grid{display:grid;grid-template-columns:repeat(12,minmax(64px,1fr));gap:8px;min-width:800px}
.bd-chart-bars{height:140px;display:flex;align-items:flex-end;justify-content:center;gap:5px;border-bottom:1px solid #b9cbe0}
.bd-chart-bar{width:38%;max-width:32px;border-radius:3px 3px 0 0}
.bd-chart-sale{background:#2563eb}.bd-chart-recovery{background:#16865b}
.bd-chart-scroll{overflow-x:auto}

.bd-financial .bd-tabs{overflow-y:hidden;max-height:none!important}
.bd-financial .bd-tab-content,.bd-financial .tab-pane{min-width:0}
.bd-financial .bd-tab-content>.tab-pane.active{overflow-x:hidden}
.bd-financial .bd-overview .row{margin-left:0;margin-right:0;flex-shrink:0}
.bd-financial .bd-overview .row>[class*="col-"]{padding-left:5px;padding-right:5px;min-width:0}
.bd-financial .bd-metric{min-height:66px;padding:7px 10px}
.bd-financial .bd-metric strong{font-size:19px}
.bd-financial .bd-metric label{font-size:12px;margin-bottom:2px}
.bd-financial .bd-chart-scroll{flex:1 1 0%;min-height:0;display:flex;flex-direction:column;padding-bottom:12px}
.bd-financial .bd-chart-grid{flex:1;min-height:0;grid-template-columns:repeat(12,minmax(0,1fr));min-width:0}
.bd-financial .bd-chart-grid>.text-center{display:flex;flex-direction:column;min-height:0}
.bd-financial .bd-chart-bars{height:auto;flex:1;min-height:0}
.bd-financial .bd-chart-grid small{flex-shrink:0;white-space:nowrap}
@media(max-width:700px){.bd-financial .bd-chart-grid{min-width:650px}}
</style>
@endpush
@section('content')
<div class="content-wrapper bd-financial">
<div class="bd-heading"><div><h1>Booking &amp; Dealer Financial Dashboard</h1><small>{{ $project->project }} · Current lifetime position</small></div><button type="button" class="btn btn-primary btn-sm" id="bd-refresh"><i class="fas fa-sync-alt mr-1"></i> Refresh</button></div>
<div class="bd-panel">
<ul class="nav nav-tabs bd-tabs" role="tablist" aria-label="Financial dashboard sections">
@foreach(['overview'=>['Overview','fas fa-chart-pie'],'chart'=>['Sales & Recovery','fas fa-chart-bar'],'monthly'=>['Monthly Breakdown','fas fa-table'],'reconciliation'=>['Reconciliation','fas fa-clipboard-check']] as $key=>[$label,$icon])
<li class="nav-item"><a id="bd-tab-{{ $key }}" class="nav-link {{ $key==='overview'?'active':'' }}" data-toggle="tab" href="#bd-pane-{{ $key }}" role="tab" aria-controls="bd-pane-{{ $key }}" aria-selected="{{ $key==='overview'?'true':'false' }}"><i class="{{ $icon }} mr-1" aria-hidden="true"></i>{{ $label }}</a></li>
@endforeach
</ul>
<div class="bd-body">
<div id="bd-warning" role="status" class="alert alert-warning d-none"></div>
<div class="tab-content bd-tab-content">
<section id="bd-pane-overview" class="tab-pane active bd-overview" role="tabpanel" aria-labelledby="bd-tab-overview">
<h5 class="mb-2">Customer &amp; Sales Position</h5>
<div class="row">
@foreach(['sale'=>'Total Sale Value','recovery'=>'Current Owner Recovery','customer_due'=>'Customer Outstanding'] as $key=>$label)
<div class="col-md-4 mb-3"><div class="bd-metric"><label>{{ $label }}</label><strong data-metric="{{ $key }}"><span class="bd-skeleton d-block"></span></strong><small>PKR</small></div></div>
@endforeach
</div>
<div class="row mb-2"><div class="col-sm-4 small">Current owner receipts: <strong data-metric="current_receipts">—</strong></div><div class="col-sm-4 small">Transferred credit (noncash): <strong data-metric="transferred_credit">—</strong></div><div class="col-sm-4 small">Excess recovery: <strong data-metric="customer_excess">—</strong></div></div>
<h5 class="mb-2">Dealer Commission Position</h5>
<div class="row">
@foreach(['agreed'=>'Agreed Commission','approved'=>'Approved Commission','paid'=>'Posted Commission Payments','outstanding'=>'Commission Outstanding','available'=>'Available for Payment'] as $key=>$label)
<div class="col-sm-6 col-lg-4 mb-3"><div class="bd-metric"><label>{{ $label }}</label><strong data-metric="{{ $key }}"><span class="bd-skeleton d-block"></span></strong><small>PKR</small></div></div>
@endforeach
</div>
<div class="row mb-3"><div class="col-sm-6">Pending payment reservations: <strong data-metric="pending">—</strong></div><div class="col-sm-6">Held allocations: <strong data-metric="held">—</strong></div></div>
<p class="text-muted small">Sales include current active finalized bookings, including legacy finalized records. Recovery is the current owner's verified receipts plus documented transferred credit; former-owner receipts are historical only. Excess recovery is shown separately. Agreed commission covers active approved bookings; approved CV liabilities include verified unpaid obligations regardless of current booking status. Pending and held payments reserve capacity but do not reduce posted outstanding. This is a current position, not a historical as-of report.</p>
</section>
<section id="bd-pane-chart" class="tab-pane" role="tabpanel" aria-labelledby="bd-tab-chart">
<h5>Sales &amp; Recovery — Last 12 Months</h5>
<p class="small text-muted">Current active finalized bookings grouped by booking date; current owner receipts grouped by receipt date and verified shifted credit by transfer date. Current position, not historical sales or cash-flow reconstruction.</p>
<div class="small mb-2"><span class="text-primary font-weight-bold">■ Sale value</span> <span class="text-success font-weight-bold ml-3">■ Recovery</span></div>
<div class="bd-chart-scroll"><div id="bd-chart" class="bd-chart-grid" role="img" aria-label="Monthly sales and recovery chart"></div></div>
</section>
<section id="bd-pane-monthly" class="tab-pane" role="tabpanel" aria-labelledby="bd-tab-monthly"><h5>Monthly Breakdown (PKR)</h5><div class="table-responsive bd-table-wrap"><table class="table table-bordered bm-account-table mb-0"><thead><tr><th>Month</th><th class="text-right">Sale value</th><th class="text-right">Recovery</th></tr></thead><tbody id="bd-monthly"></tbody></table></div></section>
<section id="bd-pane-reconciliation" class="tab-pane" role="tabpanel" aria-labelledby="bd-tab-reconciliation"><h5>Reconciliation notes</h5><p class="small text-muted">Up to 100 notes. Other permanent-account movements are not automatically treated as commission.</p><p id="bd-notes-status" role="status" class="text-muted">Loading reconciliation…</p><ul id="bd-issues" class="mb-0"></ul></section>
</div>
</div>
<div class="bd-footer d-flex justify-content-between flex-wrap"><span id="bd-count">Loading financial position…</span><small id="bd-updated" aria-live="polite"></small></div>
</div>
</div>
@endsection
@section('js')
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
$(function(){
 const $refresh=$('#bd-refresh'),$values=$('[data-metric]');
 let busy=false;
 function money(v){const parts=String(v).split('.');return parts[0].replace(/\B(?=(\d{3})+(?!\d))/g,',')+'.'+(parts[1]||'00').padEnd(2,'0');}
 function chart(rows){
  const $chart=$('#bd-chart').empty(),$table=$('#bd-monthly').empty();
  const max=Math.max(1,...rows.flatMap(r=>[Number(r.sale),Number(r.recovery)]));
  $.each(rows,function(_,r){
   const $item=$('<div>',{class:'text-center'}),$bars=$('<div>',{class:'bd-chart-bars'});
   $.each(['sale','recovery'],function(_,k){
    $bars.append($('<div>',{class:'bd-chart-bar bd-chart-'+k,title:r.label+' '+k+': PKR '+money(r[k])}).css('height',Math.max(0,Number(r[k])/max*100)+'%'));
   });
   $item.append($bars,$('<small>').text(r.label));$chart.append($item);
   $table.append($('<tr>').append($('<td>').text(r.label),$('<td>',{class:'text-right'}).text(money(r.sale)),$('<td>',{class:'text-right'}).text(money(r.recovery))));
  });
 }
 function load(){
  if(busy)return;busy=true;$refresh.prop('disabled',true);
  $values.empty().append($('<span>',{class:'bd-skeleton d-block'}));
  $('#bd-chart').empty().append($('<span>',{class:'bd-skeleton d-block'}));$('#bd-monthly').empty();
  $('#bd-warning').addClass('d-none');$('#bd-issues').empty();$('#bd-notes-status').text('Loading reconciliation…');$('#bd-updated').text('');
  $.ajax({url:@json(route('booking.financial-dashboard')),dataType:'json',headers:{Accept:'application/json'}})
  .done(function(data){
   chart(data.monthly||[]);
   $values.each(function(){const key=$(this).attr('data-metric');$(this).text(data.totals[key]==null?'Unavailable':money(data.totals[key]));});
   if(data.booking_incomplete||data.dealer_incomplete)$('#bd-warning').text('Partial verified totals: '+data.booking_incomplete+' booking(s) and '+data.dealer_incomplete+' dealer(s) require reconciliation. Do not treat these totals as complete.').removeClass('d-none');
   const $issues=$('#bd-issues').empty();$.each(data.issues,function(_,note){$issues.append($('<li>').text(note));});
   $('#bd-notes-status').text(data.issues.length?data.issues.length+' reconciliation note(s) shown.':'No reconciliation notes reported.');
   $('#bd-count').text(data.booking_count+' finalized bookings · '+data.dealer_count+' dealers');
   $('#bd-updated').text('Updated '+new Date().toLocaleTimeString());
  }).fail(function(){
   $('#bd-chart').empty().text('Monthly figures unavailable');$('#bd-notes-status').text('Reconciliation unavailable. Refresh to retry.');
   $values.text('Unavailable');$('#bd-count').text('Financial position unavailable');
   $('#bd-warning').text('Unable to load financial position. Refresh to retry.').removeClass('d-none');
   if(window.Swal)Swal.fire({icon:'error',title:'Unable to load dashboard',text:'Please retry or check access permissions.'});
  }).always(function(){busy=false;$refresh.prop('disabled',false);});
 }
 $refresh.on('click',load);load();
});
</script>
@endsection
