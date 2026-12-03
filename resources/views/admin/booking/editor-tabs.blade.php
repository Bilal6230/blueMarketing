<style>
.bm-booking-tabs{gap:4px;flex-wrap:wrap;margin-bottom:12px!important;border-bottom:1px solid #c3d5eb}
.bm-booking-tabs .nav-link{font-size:14px;font-weight:600;color:#315477;padding:10px 15px;border-radius:6px 6px 0 0}
.bm-booking-tabs .nav-link.active{background:#fff;color:#174ea6;border-color:#c3d5eb #c3d5eb #fff;box-shadow:inset 0 3px #2563eb}
.bm-booking-tab-content .card{border:1px solid #c3d5eb;border-radius:8px}
.bm-booking-tab-content .card-header{background:#f3f8ff}
.bm-booking-tab-content .form-group{margin-bottom:12px}
.bm-booking-tab-content .card-body{padding:14px 18px}
.bm-booking-tab-content .ts-wrapper .ts-control input{border:0!important;box-shadow:none!important;padding:0!important}
.bm-booking-tab-content .ts-wrapper .ts-control{min-height:36px;border:1px solid #c3d5eb;border-radius:5px}
</style>
<ul class="nav nav-tabs bm-booking-tabs" role="tablist">
@foreach(['buyer'=>['Buyer Details','bm-booking-buyer'],'property'=>['Property Details','bm-booking-property'],'price'=>['Sale Pricing','bm-booking-price'], ...(!isset($booking)?['schedule'=>['Payment Schedule','bm-booking-schedule']]:[]),'dealers'=>['Dealer Agreements','bm-booking-dealers-pane'],'office'=>['Office Details','bm-booking-office'],'declaration'=>['Declaration & Witnesses','bm-booking-declaration']] as $key=>$tab)
<li class="nav-item"><a class="nav-link {{ $loop->first?'active':'' }}" id="bm-tab-{{ $key }}" data-toggle="tab" href="#{{ $tab[1] }}" role="tab" aria-controls="{{ $tab[1] }}" aria-selected="{{ $loop->first?'true':'false' }}">{{ $tab[0] }}</a></li>
@endforeach
</ul>
