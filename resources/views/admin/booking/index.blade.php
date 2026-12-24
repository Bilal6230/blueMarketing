@extends('admin.layouts.master')
@push('style')
<style>
/* Plots Sale List: isolated modern directory shell. */
.bm-booking-directory{--bm-booking-blue:#2369e8;font-size:14px;color:#263b55}
.bm-booking-directory .bm-booking-top{display:flex;align-items:center;justify-content:space-between;gap:14px;margin:0 0 12px}
.bm-booking-directory .bm-booking-top h1{margin:0;font-size:22px;font-weight:750;color:#1a355b}
.bm-booking-directory .bm-booking-summary{display:flex;align-items:center;gap:12px;justify-content:space-between;padding:10px 15px;margin-bottom:12px;border:1px solid #d5e4f8;border-left:4px solid #2369e8;border-radius:10px;background:#fff;box-shadow:0 2px 9px #17375a0b}
.bm-booking-directory .bm-booking-summary-label{font-size:12px;font-weight:700;color:#647892}
.bm-booking-directory .bm-booking-summary-amount{font-size:21px;font-weight:800;color:#174f9a}
.bm-booking-directory .bm-booking-card{height:calc(100vh - 258px);min-height:350px;display:flex;flex-direction:column;overflow:hidden;border:1px solid #bed3ed;border-top:3px solid #2878f0;border-radius:10px;background:#fff;box-shadow:0 2px 10px #17375a12}
.bm-booking-directory .bm-booking-toolbar{flex:none;display:flex;align-items:center;gap:7px;flex-wrap:wrap;padding:10px 12px;border-bottom:1px solid #c7d7eb;background:#f7faff}
.bm-booking-directory .bm-booking-toolbar .btn,.bm-booking-directory .bm-booking-toolbar .form-control{height:34px;border-radius:6px;font-size:12.5px}
.bm-booking-directory .bm-booking-toolbar .bm-booking-filter{max-width:165px;min-width:115px;background:#fff}
.bm-booking-directory .bm-booking-toolbar .bm-booking-search{width:190px;max-width:100%}
.bm-booking-directory .bm-booking-toolbar .bm-booking-actions{display:flex;gap:5px;align-items:center;flex-wrap:wrap}
.bm-booking-directory .bm-booking-table-scroll{flex:1 1 auto;min-height:0;overflow:auto;overscroll-behavior:contain}
.bm-booking-directory .bm-booking-table{width:100%!important;min-width:1070px;margin:0!important;border-collapse:separate;border-spacing:0;font-size:13.5px}
.bm-booking-directory .bm-booking-table th{position:sticky;top:0;z-index:2;background:#e8f1fc;color:#153c69;border-top:0!important;border-bottom:2px solid #2878f0!important;font-weight:750;white-space:nowrap;padding:12px 10px!important}
.bm-booking-directory .bm-booking-table td{padding:5px 10px!important;vertical-align:middle!important;color:#243a56;border-color:#c5d3e4!important;line-height:1.35}
.bm-booking-directory .bm-booking-table th{border-color:#b9cce3!important}
.bm-booking-directory .bm-booking-table tbody tr:nth-child(odd){background:#fff}
.bm-booking-directory .bm-booking-table tbody tr:nth-child(even){background:#edf3fa}
.bm-booking-directory .bm-booking-table tbody tr:hover{background:#e4efff}
.bm-booking-directory .bm-booking-plot-link{display:inline-block;padding:7px 12px;border:1px solid #93b8ec;background:#e6f0ff;border-radius:6px;color:#1559ac;font-weight:750;cursor:pointer}
.bm-booking-directory .bm-booking-price-link{color:#1261d8;font-weight:750;text-decoration:none}
.bm-booking-directory .bm-booking-table .btn-group{display:inline-flex;gap:4px;white-space:nowrap}
.bm-booking-directory .bm-booking-table .btn-group .btn{margin:0!important;min-width:26px;min-height:27px;border-radius:5px}
.bm-booking-directory .bm-booking-bottom{flex:none;display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;border-top:1px solid #c7d7eb;padding:9px 12px;background:#fff;font-size:12.5px}
.bm-booking-directory .bm-booking-pager{display:flex;align-items:center;gap:4px;flex-wrap:wrap}
.bm-booking-directory .bm-booking-pager button{min-width:30px;padding:5px 8px;border:1px solid #c6d8f2;border-radius:5px;color:#245da7;background:#fff}
.bm-booking-directory .bm-booking-pager button.active{background:#2569dd;color:#fff;border-color:#2569dd}
.bm-booking-directory .bm-booking-pager button:disabled{opacity:.4;cursor:default}
.bm-booking-directory .bm-booking-table-scroll .dataTables_wrapper{margin:0}
.bm-booking-directory .bm-booking-toolbar .dt-buttons{display:flex;gap:4px;flex-wrap:wrap}
.bm-booking-directory .bm-booking-toolbar .dt-buttons .btn{border:1px solid #b8cfee;background:#fff;color:#20518d;padding:5px 9px;font-size:12px}
.bm-booking-directory .bm-booking-toolbar .dt-buttons .buttons-colvis{background:#e8f1fc}
.bm-booking-directory .bm-booking-table .dataTables_empty{padding:25px!important;text-align:center}
@media(max-width:900px){.bm-booking-directory .bm-booking-card{height:calc(100vh - 280px)}.bm-booking-directory .bm-booking-summary-amount{font-size:17px}.bm-booking-directory .bm-booking-toolbar .bm-booking-search{width:150px}}

/* Keep the document stationary, matching the Users directory. */
body.bm-booking-list-page{overflow:hidden!important}
body.bm-booking-list-page .content-wrapper.bm-booking-directory{height:var(--bm-booking-available-height,calc(100dvh - 166px))!important;max-height:var(--bm-booking-available-height,calc(100dvh - 166px))!important;min-height:0!important;overflow:hidden!important;display:flex;flex-direction:column;padding:10px 0 8px!important}
.bm-booking-directory>.content{flex:1 1 0!important;min-height:0;display:flex;flex-direction:column;overflow:hidden}
.bm-booking-directory>.content>.container-fluid{flex:1 1 0;min-height:0;display:flex;flex-direction:column;overflow:hidden}
.bm-booking-directory .bm-booking-card{height:auto!important;max-height:100%;min-height:0!important;flex:1 1 0!important;overflow:hidden}
.bm-booking-directory .bm-booking-table-scroll{flex:1 1 0!important;height:0!important;min-height:0!important;overflow-y:auto!important;overflow-x:auto!important;scrollbar-gutter:stable}
.bm-booking-directory .bm-booking-table th{z-index:3!important}
.bm-booking-directory .bm-booking-bottom{flex:0 0 auto!important;min-height:48px}
.bm-booking-directory .bm-booking-table tbody td{height:42px!important;font-size:14px!important;border-right:1.5px solid #becfe0!important;border-top:1.5px solid #becfe0!important}
.bm-booking-directory .bm-booking-table thead th{font-size:13px!important;border-right:1.5px solid #aebfd3!important}
.bm-booking-directory .bm-booking-table td.blue-actions-cell{width:75px;min-width:75px;text-align:center}
.bm-booking-directory .bm-booking-table td.blue-actions-cell .blue-actions-toggle{margin:auto}
.bm-booking-directory .bm-booking-table thead th{cursor:default}
.bm-booking-directory .bm-booking-column-btn{float:right;background:transparent;border:0;padding:2px 5px;border-radius:5px;color:#456a92;cursor:pointer}
.bm-booking-directory .bm-booking-column-btn:hover,.bm-booking-directory .bm-booking-column-btn.is-filtered{background:#d0e4ff;color:#175bb5}
.bm-booking-filter-menu{position:fixed;z-index:1100;width:245px;border:1px solid #b8cee9;border-radius:8px;padding:10px;background:#fff;box-shadow:0 12px 30px #102b4a30;font-size:12px;color:#1a355a}
.bm-booking-filter-menu .bm-filter-title{font-weight:750;margin-bottom:7px}
.bm-booking-filter-menu .form-control{font-size:12px;height:34px;margin:7px 0}
.bm-booking-filter-menu button{font-size:12px}
.bm-booking-directory .bm-booking-toolbar .bm-booking-actions{margin-right:auto}
.bm-booking-directory .bm-booking-top{flex:0 0 auto}
.bm-booking-directory .bm-booking-summary{flex:0 0 auto}

/* Strict User-directory parity for exports, sorting, and action colours. */
.bm-booking-directory .bm-booking-toolbar .dt-buttons{gap:5px!important}
.bm-booking-directory .bm-booking-toolbar .dt-buttons .dt-button,
.bm-booking-directory .bm-booking-toolbar .dt-buttons .btn{
  appearance:none!important;display:inline-flex!important;align-items:center!important;
  background:#fff!important;color:#17477d!important;border:1px solid #bed0e8!important;
  box-shadow:none!important;border-radius:5px!important;min-height:29px!important;height:29px!important;
  font-size:12px!important;font-weight:700!important;padding:4px 9px!important;margin:0!important
}
.bm-booking-directory .bm-booking-toolbar .dt-buttons .dt-button:hover{background:#e6f1ff!important}
.bm-booking-directory .bm-booking-table thead th.sorting,
.bm-booking-directory .bm-booking-table thead th.sorting_asc,
.bm-booking-directory .bm-booking-table thead th.sorting_desc{background-image:none!important}
.bm-booking-directory .bm-booking-table thead th.sorting:before,
.bm-booking-directory .bm-booking-table thead th.sorting:after,
.bm-booking-directory .bm-booking-table thead th.sorting_asc:before,
.bm-booking-directory .bm-booking-table thead th.sorting_asc:after,
.bm-booking-directory .bm-booking-table thead th.sorting_desc:before,
.bm-booking-directory .bm-booking-table thead th.sorting_desc:after{display:none!important;content:none!important}
.bm-booking-directory .bm-booking-summary{margin-bottom:9px!important}
.bm-booking-directory .bm-booking-summary-amount{font-size:19px!important}
.bm-booking-directory .bm-booking-table-scroll{position:relative}
.bm-booking-directory .bm-booking-toolbar{background:#f5f8fe}
.bm-booking-directory .bm-booking-table th{background:#e9f1fc!important}
.bm-booking-directory .bm-booking-table .blue-actions-cell{min-width:76px!important}
.bm-booking-directory .bm-booking-table .blue-actions-source{display:none!important}
.bm-booking-directory .bm-booking-table .bm-booking-plot-link{border:1px solid #adc9ec;border-radius:6px;background:#eaf3ff;color:#1759aa;font-weight:700}
.bm-booking-editor-modal .modal-dialog{max-width:1360px;width:calc(100% - 36px);margin:20px auto}
.bm-booking-editor-modal .modal-content{height:auto;max-height:calc(100dvh - 40px);border:1px solid #c3d5eb;border-radius:12px;overflow:hidden}
.bm-booking-editor-modal .modal-header{flex:0 0 auto;background:#f3f8ff;border-bottom:1px solid #c3d5eb;padding:11px 16px}
.bm-booking-editor-modal .modal-body{position:relative;display:block;padding:0!important;min-height:0;overflow:auto;max-height:calc(100dvh - 102px)}
.bm-booking-editor-frame{display:block;width:100%;height:440px;max-height:calc(100dvh - 106px);border:0;background:#f6f9fd;transition:height .15s ease}
#actionBookingModal .modal-dialog{max-width:980px;width:calc(100% - 32px);margin:25px auto}
#deleteBookingModal .modal-dialog{max-width:690px;width:calc(100% - 32px);margin:30px auto}
#actionBookingModal .modal-content,#deleteBookingModal .modal-content{max-height:calc(100dvh - 60px)}
@media(max-width:767px){.bm-booking-editor-modal .modal-dialog{width:calc(100% - 14px);margin:7px auto}.bm-booking-editor-modal .modal-content{max-height:calc(100dvh - 14px)}.bm-booking-editor-frame{max-height:calc(100dvh - 80px)}}

.bm-booking-directory #bmBookingExports .bm-booking-columns-btn{
  order:-1;display:inline-flex;align-items:center;justify-content:center;
  height:29px;padding:4px 9px;border:1px solid #bed0e8;border-radius:5px;
  background:#e7f1ff;color:#17477d;font-size:12px;font-weight:700;cursor:pointer
}
.bm-booking-visibility-menu{position:fixed;z-index:1200;width:225px;max-height:340px;overflow-y:auto;
  background:#fff;border:1px solid #bbcee5;border-radius:9px;padding:11px;
  box-shadow:0 12px 32px #102c4d35;font-size:12px;color:#284462}
.bm-booking-visibility-menu>strong{display:block;margin-bottom:8px;font-size:13px}
.bm-booking-visibility-option{display:flex;align-items:center;gap:8px;margin:0;padding:7px 5px;
  border-top:1px solid #eef2f7;font-weight:500;cursor:pointer}
.bm-booking-visibility-option input{accent-color:#2563eb}
#deleteBookingModal .modal-content,#actionBookingModal .modal-content{border:1px solid #c4d4e9;border-radius:11px;overflow:hidden;box-shadow:0 20px 50px #0e2c4e2b}
#deleteBookingModal .modal-header,#actionBookingModal .modal-header{background:#eef5ff;border-bottom:1px solid #c9d9ed;padding:14px 17px}
#deleteBookingModal .modal-title,#actionBookingModal .modal-title{color:#193e70;font-size:16px;font-weight:750}
#deleteBookingModal .modal-body,#actionBookingModal .modal-body{max-height:calc(100dvh - 210px);overflow-y:auto;padding:17px}
#deleteBookingModal .modal-footer,#actionBookingModal .modal-footer{border-top:1px solid #d4e1f0;padding:12px 17px}
#deleteBookingModal .form-control,#actionBookingModal .form-control{font-size:13px;border:1px solid #c2d4e8;border-radius:6px}
 .bm-booking-directory .bm-booking-table-scroll.bm-booking-refreshing{opacity:.55;pointer-events:none;transition:opacity .16s}

.bm-booking-directory .bm-booking-toolbar .bm-booking-new{margin-left:auto;height:30px!important;
  display:inline-flex;align-items:center;font-weight:750!important;white-space:nowrap}
.bm-booking-directory .bm-booking-toolbar{min-height:47px}
.bm-booking-filter-menu label{display:block;font-weight:700;margin-top:6px;margin-bottom:2px}
.bm-booking-filter-menu input[type=date]{width:100%;font-size:12px}

.bm-booking-skeleton{position:absolute;inset:0;z-index:12;background:#fff;pointer-events:none;overflow:hidden}
.bm-booking-skeleton[hidden]{display:none!important}
.bm-booking-skeleton-line{display:block;height:13px;border-radius:5px;background:linear-gradient(90deg,#e1eaf5 15%,#f5f9ff 48%,#e1eaf5 80%);background-size:220% 100%;animation:bm-booking-skeleton-shimmer 1.25s ease infinite}
@keyframes bm-booking-skeleton-shimmer{to{background-position-x:-220%}}
.bm-booking-skeleton-row{display:grid;grid-template-columns:4% 10% 12% 10% 22% 10% 12% 10% 10%;gap:10px;align-items:center;padding:10px 12px;border-bottom:1px solid #ccdaea;height:42px}
.bm-booking-skeleton-row:nth-child(even){background:#edf3fa}
.bm-booking-skeleton-row .bm-booking-skeleton-line:nth-child(3n){width:72%}
.bm-booking-modal-skeleton{padding:20px;background:#f6f9fd;min-height:180px}
.bm-booking-modal-skeleton-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
.bm-booking-modal-skeleton-panel{padding:18px;border-radius:8px;border:1px solid #d3e0ed;background:#fff}
.bm-booking-modal-skeleton-panel .bm-booking-skeleton-line{margin-bottom:17px;height:30px}
.bm-booking-modal-skeleton-panel .bm-booking-skeleton-line:first-child{height:16px;width:42%}
.bm-booking-modal-skeleton-panel .bm-booking-skeleton-line:last-child{width:55%}
@media(prefers-reduced-motion:reduce){.bm-booking-skeleton-line{animation:none}}
@media(max-width:700px){.bm-booking-modal-skeleton-grid{grid-template-columns:1fr}.bm-booking-skeleton-row{min-width:1000px}}

/* Centre every booking dialog within the available viewport. */
#bmBookingEditorModal.show,#actionBookingModal.show,#deleteBookingModal.show{
  display:flex!important;align-items:center;justify-content:center;
  padding:12px!important
}
#bmBookingEditorModal .modal-dialog,#actionBookingModal .modal-dialog,
#deleteBookingModal .modal-dialog{margin:0 auto!important;flex:0 1 auto}
#bmBookingEditorModal .modal-dialog{max-height:calc(100dvh - 24px)}
#bmBookingEditorModal .modal-content{max-height:calc(100dvh - 24px)}
#bmBookingEditorModal .modal-body{max-height:calc(100dvh - 84px)}
/* Identical plot-number badge dimensions, regardless of plot number length. */
.bm-booking-directory .bm-booking-table .bm-booking-plot-link{
  display:inline-flex!important;align-items:center;justify-content:center;
  box-sizing:border-box;width:74px!important;min-width:74px!important;
  max-width:74px!important;height:29px!important;padding:3px 6px!important;
  white-space:nowrap;overflow:hidden;text-overflow:ellipsis;vertical-align:middle
}
.bm-booking-directory .bm-booking-table tbody td:nth-child(4){
  min-width:140px;white-space:nowrap
}
@media(max-width:767px){
  #bmBookingEditorModal.show,#actionBookingModal.show,#deleteBookingModal.show{padding:7px!important}
}
.bm-booking-directory .bm-booking-status{white-space:normal;max-width:128px;line-height:1.25;text-align:center;font-size:11px;font-weight:600;padding:4px 7px;vertical-align:middle;overflow-wrap:anywhere}
.bm-booking-directory .bm-booking-status .d-block{font-weight:500;margin-top:2px}
#bmBookingHistoryModal .modal-content{border:1px solid #c4d4e9;border-radius:11px}
#bmBookingHistoryModal .modal-header{background:#eef5ff;color:#193e70}
#bmBookingHistoryModal .modal-body{max-height:65vh;overflow:auto}
#bmBookingHistoryModal .bm-history-value{overflow-wrap:anywhere;white-space:pre-wrap}
</style>
@endpush

@section('content')
<div class="content-wrapper bm-booking-directory" id="bmBookingDirectory">
    <section class="content pt-2">
        <div class="container-fluid">
            <div class="bm-booking-top">
                <h1>{{ $title }}</h1>
                <div class="d-none d-md-block">
                    <a href="{{ route('dashboard') }}">Dashboard</a> <span class="text-muted mx-1">/</span> {{ $title }}
                </div>
            </div>
            <div class="bm-booking-summary">
                <div><div class="bm-booking-summary-label">TOTAL ACTIVE SALE AMOUNT</div>
                    <div class="bm-booking-summary-amount">{{ Setting::formatAmount($totalSaleAmount) }}</div></div>

            </div>
            <div class="bm-booking-card" id="bmBookingCard">
                <div class="bm-booking-toolbar">
                    <div id="bmBookingExports" class="bm-booking-actions"></div>
                    @can('view booking report')
                        @if(\Illuminate\Support\Facades\Schema::hasTable('booking_transfer_settlements'))
                        <a href="{{ route('booking.transfer.settlements') }}" class="btn btn-outline-secondary btn-sm">Transfer Settlements</a>
                        @endif
                    @endcan
                    @can('create booking')
                        <a href="{{ route('booking.plot.sale') }}" class="btn btn-success btn-sm font-weight-bold bm-booking-modal-launch bm-booking-new" data-booking-modal-title="New Booking"><i class="fas fa-plus mr-1"></i> New Booking</a>
                    @endcan
                </div>
                <div class="bm-booking-table-scroll" id="bmBookingScroll" aria-busy="true">
                    <div id="bmBookingTableSkeleton" class="bm-booking-skeleton" aria-label="Loading bookings">
                        @for($s=0;$s<8;$s++)
                        <div class="bm-booking-skeleton-row" aria-hidden="true">
                            @for($col=0;$col<9;$col++)<span class="bm-booking-skeleton-line"></span>@endfor
                        </div>
                        @endfor
                    </div>
                                <table id="bmBookingTable" class="table table-bordered table-striped bm-booking-table">
                                    @php
$customColumnsAll=\App\Services\Booking\CustomFields::fields((int)getSelectedTown());
$customColumns=$customColumnsAll->filter(fn($f)=>!empty($f->settings['list']));
$customValues=\App\Services\Booking\CustomFields::values($data->pluck('id')->all());
@endphp
<thead>
                                        <tr>
                                            <th data-column-key="number" data-custom-kind="none">#</th>
                                            <th data-column-key="date" data-custom-kind="date">Date</th>
                                            <th data-column-key="broker" data-custom-kind="choices">Broker</th>
                                            <th data-column-key="plot" data-custom-kind="choices">Plot</th>
                                            <th data-column-key="customer" data-custom-kind="choices">Customer</th>
                                            <th data-column-key="phone" data-custom-kind="text">Phone</th>
                                            <th data-column-key="amount" data-custom-kind="text">Sale Amount</th>
                                            <th class="text-center" data-column-key="status" data-custom-kind="choices">Booking Status</th>
                                            <th data-column-key="plot_status" data-custom-kind="choices">Plot Status</th>
                                            @foreach($customColumns as $cf)<th data-column-key="custom-{{ $cf->id }}" data-custom-kind="{{ in_array($cf->type,['select','radio','toggle','checkbox','multi_select'])?'choices':'text' }}">{{ $cf->name }}</th>@endforeach
                                            @canany(['read booking', 'update booking', 'delete booking', 'finance plot-receipt create'])
                                                <th data-column-key="action" data-custom-kind="none">Action</th>
                                            @endcanany
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($data as $i)
                                            @foreach(($ownershipHistories ?? collect())->get($i->id, collect()) as $ownership)
                                                @php
                                                    $snapshot=json_decode($ownership->snapshot,true);
                                                    $old=$snapshot['booking'];
                                                    $historyFields=['Booking ID'=>$ownership->booking_id,'Customer'=>$snapshot['customer'],'Plot'=>$snapshot['plot'],'Transferred on'=>$ownership->transfer_date,'Sale amount'=>Setting::formatAmount($old['total_price']),'Booking status'=>'Transferred Out'];
                                                    foreach($snapshot['receipts'] as $receipt){
                                                        $historyFields['Receipt #'.$receipt['id'].' — '.$receipt['date']]=Setting::formatAmount($receipt['credit']).' ('.(!$receipt['is_active']?'Inactive':((int)$receipt['payment_type']===1?'Cash':('Passing status: '.($receipt['passing_status']??'Pending')))).')';
                                                    }
                                                    foreach($snapshot['schedule'] as $index=>$installment){
                                                        $historyFields['Installment '.($index+1)]=($installment['due_date']??'').' — '.($installment['amount']??$installment['installment_amount']??'');
                                                    }
                                                @endphp
                                                <tr>
                                                    <td>{{ $loop->parent->iteration }}.{{ $loop->iteration }}</td>
                                                    <td data-order="{{ $ownership->transfer_date }}">{{ Setting::getShortDate($ownership->transfer_date) }}</td>
                                                    <td>{{ $snapshot['broker'] }}</td>
                                                    <td>{{ Setting::getPlotTypeShort($old['plot_type']) }} - {{ $snapshot['plot'] }}</td>
                                                    <td>{{ $snapshot['customer'] }}</td>
                                                    <td>{{ $snapshot['phone'] }}</td>
                                                    <td data-order="{{ $old['total_price'] }}">{{ Setting::formatAmount($old['total_price']) }}</td>
                                                    <td class="text-center"><span class="badge badge-secondary">Transferred Out</span></td>
                                                    <td><span class="badge badge-secondary">Historical</span></td>
                                                    @foreach($customColumns as $cf)<td></td>@endforeach
                                                    @canany(['read booking', 'update booking', 'delete booking', 'finance plot-receipt create'])
                                                        <td class="text-center"><div class="btn-group">@can('read booking')<button type="button" class="btn btn-xs btn-outline-primary bm-booking-history" data-blue-action-label="View historical ownership" aria-label="View historical ownership" title="View historical ownership" data-toggle="modal" data-target="#bmBookingHistoryModal" data-history="{{ json_encode($historyFields) }}"><i class="fas fa-eye"></i></button>@endcan</div></td>
                                                    @endcanany
                                                </tr>
                                            @endforeach
                                            @php
                                                $cancelled=(string)$i->cancel_status==='1' || $i->cancel_posted_at!==null;
                                                $bookingStatus=\App\Services\Booking\BookingDirectoryStatus::label($i,$transferredBookings->has('TRANSFER-'.$i->id) && ($ownershipHistories ?? collect())->get($i->id,collect())->isEmpty());
                                                $plotStatus=!$i->plot || !$i->plot->is_active || $i->plot->trashed()?'Unavailable':($i->plot->sold?'Sold':($i->plot->holdPlots !== null?'On Hold':'Available'));
                                            @endphp
                                            <tr>
                                                <td>{{ $loop->iteration }}</td>
                                                <td data-order="{{ \Illuminate\Support\Carbon::parse($i->booking_date)->format('Y-m-d') }}">{{ Setting::getShortDate($i->booking_date) }}</td>
                                                <td>{{ $i->broker->name ?? "" }}</td>
                                                {{-- <td>{{ Setting::getPlotTypeShort($i->plot_type) }} - <a href="#"> {{
                                                        $i->plot->name }}</a></td> --}}

                                                <td>
                                                    {{ Setting::getPlotTypeShort($i->plot_type) }} -
                                                    @can('view booking report')
                                                    <form action="{{ route('booking.customer.report.display') }}" method="POST"
                                                        style="display: inline;">
                                                        @csrf
                                                        <input type="hidden" name="plot_id" value="{{ $i->plot->id }}">
                                                        <input type="hidden" name="customer_id" value="{{ $i->customer->id }}">
                                                        <input type="hidden" name="action" value="booking_file">

                                                        <button type="submit" class="bm-booking-plot-link"
                                                            >
                                                            {{ $i->plot->name }}
                                                        </button>
                                                    </form>
                                                    @else
                                                        {{ $i->plot->name }}
                                                    @endcan
                                                </td>

                                                <td>{{ $i->customer->first_name . ' ' . $i->customer->last_name . ' ' . $i->customer->relate . ' ' . $i->customer->father_name }}
                                                </td>
                                                <td>{{ $i->customer->phone_number }}</td>
                                                <td data-order="{{ $i->total_price }}">
                                                    @if(!$cancelled && auth()->user()->can('update booking price'))
                                                        <a href="{{ route('booking.edit', ['id' => $i->id]) }}#pricing"
                                                            class="bm-booking-price-link bm-booking-modal-launch" data-booking-modal-title="Edit Booking Pricing">
                                                            {{ Setting::formatAmount($i->total_price) }}
                                                        </a>
                                                    @else
                                                        {{ Setting::formatAmount($i->total_price) }}
                                                    @endif
                                                </td>
                                                <td class="text-center"><span class="bm-booking-status badge {{ $cancelled?'badge-danger':($bookingStatus==='Active'?'badge-success':($bookingStatus==='File transferred'?'badge-info':'badge-secondary')) }}">@if(str_contains($bookingStatus,' — ')){{ str($bookingStatus)->before(' — ') }}<span class="d-block">{{ str($bookingStatus)->after(' — ') }}</span>@else{{ $bookingStatus }}@endif</span></td>
                                                <td><span class="badge {{ $plotStatus==='Available'?'badge-success':($plotStatus==='On Hold'?'badge-warning':'badge-secondary') }}">{{ $plotStatus }}</span></td>
                                                @foreach($customColumns as $cf)
                                                @php $cfStored=$customValues->get($i->id,collect())->get($cf->id); $cfValue=$cfStored ? ($cfStored->value??'') : ($cf->settings['default']??''); @endphp
                                                <td data-search="{{ $cf->type==='password'?'':$cfValue }}">
                                                @if($cf->type==='password'){{ $cfValue?'••••••':'' }}
                                                @elseif(!$cancelled && auth()->user()->can('update booking') && !empty($cf->settings['inline']) && in_array($cf->type,['select','radio','toggle','checkbox','multi_select']))
                                                <div class="bm-custom-inline" data-url="{{ route('booking.custom.value',[$i->id,$cf->id]) }}">@include('admin.booking.partials.custom-field-input',['cfName'=>'value'])</div>
                                                @else {{ $cfValue }} @endif
                                                </td>
                                                @endforeach
                                                @canany(['read booking', 'update booking', 'delete booking', 'finance plot-receipt create'])
                                                    <td>
                                                        <div class="btn-group">
                                                            @can('read booking')
                                                            @can('print booking')
                                                            <a class="btn btn-xs btn-outline-primary" title="Print booking" data-blue-action-label="Print booking" data-blue-action-type="print" target="_blank" rel="noopener" href="{{ route('booking.documents.preview',['final',$i->id]) }}"><i class="fas fa-print"></i></a>
                                                            @endcan
                                                            <button type="button" class="btn btn-xs btn-outline-primary bm-booking-history" title="Booking History" data-blue-action-label="Booking History" data-toggle="modal" data-target="#bmBookingHistoryModal" @can('view booking report') data-report-url="{{ route('booking.history',$i->id) }}" @endcan data-history="{{ json_encode(['Booking ID'=>$i->id,'Booking number'=>$i->final_booking_number ?? $i->id,'Plot'=>$i->plot?->name,'Booking date'=>Setting::getShortDate($i->booking_date),'Customer'=>trim(($i->customer?->first_name??'').' '.($i->customer?->last_name??'')),'Sale amount'=>Setting::formatAmount($i->total_price),'Booking status'=>$bookingStatus,'Current plot status'=>$plotStatus,'Cancellation date'=>$i->cancel_posted_at,'Cancellation effect'=>$cancelled?str_replace('_',' ',(string)$i->cancel_effect):null,'Adjustment'=>$cancelled?Setting::formatAmount($i->cancel_adjustment_amount??0):null,'Recorded cancellation amount'=>$cancelled?Setting::formatAmount($i->cancel_net_amount??0):null,'Reason'=>$cancelled?$i->reason:null,'File transfer recorded'=>$transferredBookings->has('TRANSFER-'.$i->id)?'Yes':'No']) }}"><i class="fas fa-history"></i></button>
                                                            @endcan
                                                            @if(!$cancelled)
                                                            @can('update booking')
                                                                <a href="{{ route('booking.edit', ['id' => $i->id]) }}"
                                                                    class="btn btn-xs ml-1 btn-outline-primary bm-booking-modal-launch"
                                                                    data-booking-modal-title="Edit Booking" title="Edit Booking" aria-label="Edit Booking">
                                                                    <i class="fas fa-pen fa-xs"></i>
                                                                </a>
                                                                <a href="{{ route('booking.edit',['id'=>$i->id]) }}#payment-schedule" class="btn btn-xs ml-1 btn-outline-success bm-booking-modal-launch" data-booking-modal-title="Edit Booking" title="Payment Schedule"><i class="fas fa-calendar-alt fa-xs"></i></a>
                                                                @if (Setting::is_schedule($i->id) >= 2)
                                                                    <a href="{{ route('booking.plot.file-transfer', ['id' => $i->id]) }}"
                                                                        class="btn btn-xs ml-1 btn-warning btn-file-transfer bm-booking-modal-launch" data-booking-modal-title="File Transfer"
                                                                        title="File Transfer">
                                                                        <i class="fas fa-exchange-alt fa-xs"></i>
                                                                    </a>
                                                                    @if($i->lifecycle_status!=='approved' || auth()->user()->can('approve booking draft'))
                                                                    <button
                                                                        class="btn btn-xs ml-1 btn-danger btn-schedule  btn-cancel-booking"
                                                                        data-id="{{ $i->id }}" data-total="{{ $i->total_price }}" data-final="{{ $i->lifecycle_status==='approved' ? 1 : 0 }}" data-state-url="{{ route('booking.final.payment-state',$i->id) }}"
                                                                        title="Booking cancellation" data-toggle="modal"
                                                                        data-target="#actionBookingModal">
                                                                        <i class="fas fa-times fa-xs"></i>
                                                                    </button>
                                                                    @endif
                                                                @endif
                                                            @endcan

                                                            @if(config('booking.lifecycle_enabled',false) && $i->lifecycle_status==='approved' && (int)$i->cancel_status===0 && $i->status==='active')
                                                            @can('finance plot-receipt create')
                                                            <button type="button" class="btn btn-xs btn-outline-primary bm-final-receipt" data-id="{{ $i->id }}" data-customer-id="{{ $i->customer_id }}" data-state-url="{{ route('booking.final.payment-state',$i->id) }}" data-post-url="{{ route('booking.final.receipt',$i->id) }}" data-blue-action-label="Installment Receipt" title="Installment Receipt"><i class="fas fa-money-bill"></i></button>
                                                            @endcan
                                                            @endif
                                                            @can('delete booking')
                                                                <!-- Delete Button -->
                                                                <button class="btn btn-xs ml-1 btn-danger btn-delete-booking" title="Delete Booking" aria-label="Delete Booking" data-blue-action-label="Delete Booking"
                                                                    data-id="{{ $i->id }}" data-plot="{{ $i->plot->name }}"
                                                                    data-toggle="modal" data-target="#deleteBookingModal">
                                                                    <i class="fas fa-trash fa-xs"></i>
                                                                </button>
                                                            @endcan

                                                        @endif
                                                        </div>
                                                    </td>
                                                @endcanany
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                </div>
                <div class="bm-booking-bottom">
                    <div class="d-flex align-items-center flex-wrap" style="gap:8px">
                        <span id="bmBookingInfo" aria-live="polite">Loading records...</span>
                        <select id="bmBookingLength" class="form-control form-control-sm" style="width:72px" aria-label="Rows per page"><option>10</option><option selected>25</option><option>50</option><option>100</option></select>
                        <button id="bmBookingReset" class="btn btn-outline-secondary btn-sm" type="button">Reset filters</button>
                    </div>
                    <div id="bmBookingPager" class="bm-booking-pager" aria-label="Booking pagination"></div>
                </div>
            </div>
        </div>
    </section>
</div>
@endsection

@section('modal')
    @include('admin.booking.partials.custom-columns-modal')
<div class="modal fade" id="bmBookingHistoryModal" tabindex="-1" role="dialog" aria-labelledby="bmBookingHistoryTitle">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
            <div class="modal-header"><h5 class="modal-title" id="bmBookingHistoryTitle">Booking History</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
            <div class="modal-body"><p class="text-muted small">Read-only recorded booking details. Current plot availability may differ from the historical booking.</p><div class="row" id="bmBookingHistoryFields"></div><div id="bmBookingFinancialHistory" hidden><hr><h6>Financial summary</h6><div class="row" id="bmHistorySummary"></div><p id="bmHistoryWarning" class="text-warning small" role="status"></p><h6>Transaction and activity history</h6><div class="table-responsive"><table class="table table-sm table-bordered"><thead><tr><th>Date</th><th>Activity</th><th>Reference</th><th>Amount</th><th>Remarks</th></tr></thead><tbody id="bmHistoryEvents"></tbody></table></div></div></div>
            <div class="modal-footer"><button type="button" class="btn btn-secondary btn-sm" data-dismiss="modal">Close</button></div>
        </div></div>
    </div>
    <div class="modal fade bm-booking-editor-modal" id="bmBookingEditorModal" tabindex="-1" role="dialog" aria-labelledby="bmBookingEditorTitle" aria-hidden="true" data-backdrop="static">
        <div class="modal-dialog modal-xl" role="document">
            <div class="modal-content">
                <div class="modal-header"><h5 class="modal-title" id="bmBookingEditorTitle">Booking</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                </div>
                <div class="modal-body">
                    <div id="bmBookingModalSkeleton" class="bm-booking-skeleton bm-booking-modal-skeleton" aria-label="Loading booking form" role="status">
                        <div class="bm-booking-modal-skeleton-grid">
                            @for($panel=0;$panel<2;$panel++)
                            <div class="bm-booking-modal-skeleton-panel" aria-hidden="true">
                                @for($bar=0;$bar<5;$bar++)<span class="bm-booking-skeleton-line"></span>@endfor
                            </div>
                            @endfor
                        </div>
                    </div>
                    <iframe id="bmBookingEditorFrame" class="bm-booking-editor-frame" title="Booking editor" loading="eager"></iframe>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="finalReceiptModal" tabindex="-1" role="dialog" aria-label="Installment receipt"><div class="modal-dialog modal-xl"><div class="modal-content">
    <div class="modal-header"><h5 class="modal-title">Installment Receipt (PPR)</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
    <form id="finalReceiptForm" novalidate>@csrf
    <div class="modal-body">
    <div class="row mb-2"><div class="col-md-4">Sale: <strong data-sale></strong></div><div class="col-md-4">Verified paid: <strong data-paid></strong></div><div class="col-md-4">Outstanding: <strong data-outstanding></strong></div></div>
    <input type="hidden" name="request_key">
    <div class="row">
    <div class="col-md-3 form-group"><label>Method</label><select name="method" class="form-control"><option value="cash">Cash</option><option value="online">Verified Online</option><option value="cheque">Cleared Cheque</option></select></div>
    <div class="col-md-3 form-group"><label>Amount</label><input name="amount" type="number" min="0.01" step="0.01" required class="form-control"></div>
    <div class="col-md-3 form-group"><label>Outstanding after receipt</label><input readonly class="form-control" data-after></div>
    <div class="col-md-3 form-group"><label>Date</label><input name="date" type="date" max="{{ now()->toDateString() }}" value="{{ now()->toDateString() }}" required class="form-control"></div>
    <div class="col-md-6 form-group" data-source-group hidden><label>Verified source</label><select name="instrument_id" class="form-control" disabled></select></div>
    <div class="col-md-6 form-group"><label>Reason / reference</label><input name="reason" maxlength="300" required class="form-control"></div>
    </div><div class="text-danger" role="alert" data-error></div>
    </div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button><button type="submit" class="btn btn-primary" disabled>Post receipt</button></div>
    </form></div></div></div>
    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteBookingModal" tabindex="-1" role="dialog" aria-labelledby="deleteBookingModalLabel"
        aria-hidden="true">
        <div class="modal-dialog" role="document">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="deleteBookingModalLabel">Confirm Booking Deletion</h5>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <form id="deleteBookingForm" method="POST" novalidate>
                    @csrf
                    @method('DELETE')
                    <div class="modal-body">
                        <p>Please enter the <strong>Plot Number</strong> to confirm deletion:</p>
                        <input type="hidden" name="booking_id" id="booking_id">
                        <input type="text" class="form-control" id="confirm_plot_number" name="confirm_plot_number" placeholder="Enter Plot Number">
                        <small class="text-danger" id="deleteError" style="display: none;">Incorrect plot number!</small>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger" disabled>Confirm Delete</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="modal fade" id="actionBookingModal" tabindex="-1" role="dialog" aria-labelledby="actionBookingModalLabel"
        aria-hidden="true">
        <div class="modal-dialog modal-lg" role="document">
            <div class="modal-content">

                <div class="modal-header">
                    <h5 class="modal-title" id="actionBookingModalLabel">Plot Cancellation</h5>

                    <!-- ✅ FIX: add data-dismiss="modal" -->
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>

                <form id="actionBookingForm" method="POST" novalidate>
                    @csrf

                    <div class="modal-body">
                        <input type="hidden" name="booking_id" id="cancel_booking_id">
                        <input type="hidden" id="cancel_expected_version">
                        <div id="finalCancelSummary" hidden class="alert alert-light border"><div class="row"><div class="col-md-4">Verified receipts: <strong id="finalCancelPaid"></strong></div><div class="col-md-4">Outstanding: <strong id="finalCancelOutstanding"></strong></div><div class="col-md-4">Refund payable: <strong id="finalCancelRefund"></strong></div></div><small id="finalCancelError" class="text-danger"></small></div>

                        <!-- Existing Actions -->
                        <div class="mb-3">
                            <label class="d-block"><strong>Select Action:</strong></label>

                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="action_type"
                                            id="payment_not_received" value="payment_not_received" checked>
                                        <label class="form-check-label" for="payment_not_received">Payment not
                                            received</label>
                                    </div>
                                </div>

                                <div class="col-md-4">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="action_type" id="action_purchase"
                                            value="plot_purchase">
                                        <label class="form-check-label" for="action_purchase">Plot Purchase</label>
                                    </div>
                                </div>

                                <div class="col-md-4">
                                    <div class="form-check">
                                        <input class="form-check-input" type="radio" name="action_type" id="re_sale"
                                            value="re_sale">
                                        <label class="form-check-label" for="re_sale">ReSale</label>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <hr>

                        <!-- Cancellation Accounting Inputs -->
                        <div class="mb-3">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="cancel_effect"><strong>Cancellation Effect</strong></label>
                                    <select class="form-control" name="cancel_effect" id="cancel_effect">
                                        <option value="none" selected>None of them</option>
                                        <option value="charge_customer">Charge Customer (Deduction)</option>
                                        <option value="give_profit">Give Customer Profit</option>
                                    </select>
                                    <small class="text-muted">
                                        Select whether you are charging customer or giving profit.
                                    </small>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="sale_amount"><strong>Sale Amount</strong></label>
                                    <input type="text" class="form-control" id="sale_amount" name="sale_amount" value=""
                                        readonly placeholder="Auto">
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="deduction_amount"><strong>Deduction Amount</strong></label>
                                    <input type="text" class="form-control" id="deduction_amount" name="deduction_amount"
                                        value="" placeholder="Enter deduction"
                                        oninput="if(!$('#actionBookingForm').data('final'))pvFormatAmountNoDecimal(this); pvRecalcCancellationPreview();">
                                    <small class="text-muted">Will be subtracted from Sale Amount.</small>
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="net_amount"><strong>Net Amount</strong></label>
                                    <input type="text" class="form-control" id="net_amount" name="net_amount" value=""
                                        readonly placeholder="Auto">
                                    <small class="text-muted" id="net_amount_hint">
                                        Preview: sale - deduction
                                    </small>
                                </div>
                            </div>

                            <div class="alert alert-light border mb-0" id="cancel_preview_box">
                                <div class="d-flex flex-wrap justify-content-between align-items-center">
                                    <div class="mb-2 mb-md-0">
                                        <strong>Preview:</strong>
                                        <span id="pv_preview_text" class="ml-1">—</span>
                                    </div>
                                    <div>
                                        <span class="badge badge-secondary" id="pv_preview_badge">Pending</span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <hr>

                        <div class="mb-2">
                            <label for="reason"><strong>Reason</strong></label>
                            <textarea name="reason" class="form-control" id="reason" cols="60" rows="3"
                                placeholder="Write reason for cancellation..."></textarea>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success">Update</button>
                    </div>
                </form>

            </div>
        </div>
    </div>
@endsection

@section('js')
    <script>

    $(function(){
        const $f=$('#finalReceiptForm'),$modal=$('#finalReceiptModal'),$source=$f.find('[name=instrument_id]'),$button=$f.find('[type=submit]');
        let state=null,request=null,sourceRequest=null,saving=false;
        function preview(){
            const method=$f.find('[name=method]').val(),item=$source.find(':selected').data('item');
            const outstanding=state?Number(state.outstanding):0,amount=Number($f.find('[name=amount]').val())||0;
            const max=method==='cash'?outstanding:item?Math.min(outstanding,Number(item.remaining_amount)):0;
            $f.find('[name=amount]').attr('max',max.toFixed(2));
            $f.find('[data-after]').val((outstanding-amount).toFixed(2));
            $button.prop('disabled',saving||!state||state.pending>0||state.cancelled||max<=0||amount>max);
        }
        $(document).on('click','.bm-final-receipt',function(){
            if(saving)return;
            if(request)request.abort();if(sourceRequest)sourceRequest.abort();
            state=null;$f[0].reset();$f.attr('action',$(this).attr('data-post-url'));$f.attr('data-customer-id',$(this).attr('data-customer-id'));
            $f.find('[name=request_key]').val(crypto.randomUUID());
            $f.find('[data-error]').text('');$f.find('[data-sale],[data-paid],[data-outstanding]').text('Loading...');
            $source.empty().prop('disabled',true).prop('required',false);$f.find('[data-source-group]').prop('hidden',true);
            preview();$modal.modal('show');
            const req=$.getJSON($(this).attr('data-state-url'));request=req;
            req.done(function(data){if(request!==req)return;state=data;$f.find('[data-sale]').text(data.sale);$f.find('[data-paid]').text(data.paid);$f.find('[data-outstanding]').text(data.outstanding);if(data.pending)$f.find('[data-error]').text('Resolve pending receipts first.');preview();})
            .fail(function(xhr,status){if(status!=='abort'&&request===req)$f.find('[data-error]').text(xhr.responseJSON?.message||'Unable to reconcile booking.');});
        });
        $f.on('input change','[name=amount],[name=instrument_id]',preview);
        $f.on('change','[name=method]',function(){
            if(sourceRequest)sourceRequest.abort();
            const method=this.value;
            $source.empty().prop('disabled',true).prop('required',false);$f.find('[data-source-group]').prop('hidden',method==='cash');preview();
            if(method==='cash')return;
            const req=$.getJSON(@json(route('finance.voucher.passed_sources')),{method:method,direction:'receipt',voucher_series:'PPR',customer_id:$f.attr('data-customer-id')});sourceRequest=req;
            req.done(function(result){if(sourceRequest!==req)return;$source.append($('<option>',{value:'',text:'Select verified source'}));$.each(result.data||[],function(i,item){$source.append($('<option>',{value:item.id,text:item.reference+' — '+item.remaining_amount+' — '+item.bank}).data('item',item));});$source.prop('disabled',false).prop('required',true);preview();})
            .fail(function(xhr,status){if(status!=='abort'&&sourceRequest===req)$f.find('[data-error]').text(xhr.responseJSON?.message||'Unable to load verified sources.');});
        });
        $f.on('submit',function(e){
            e.preventDefault();if(saving||$button.prop('disabled')||!$.blueUiFeedback.validate($f))return;
            saving=true;preview();
            $.blueUiFeedback.confirm({title:'Post this installment receipt?',confirmText:'Yes, Post'}).then(function(ok){
            if(!ok){saving=false;preview();return;}
            $.ajax({url:$f.attr('action'),type:'POST',data:$f.serialize(),dataType:'json',headers:{Accept:'application/json'}})
            .done(function(result){$modal.modal('hide');$(document).trigger('bm-booking-refresh');$.blueUiFeedback.notify('success',result.message);})
            .fail(function(xhr){$f.find('[data-error]').text(xhr.status>=500?'Receipt could not be confirmed. Refresh and check history before retrying.':xhr.responseJSON?.message||'Receipt could not be posted.');})
            .always(function(){saving=false;preview();});
            },function(){saving=false;preview();});
        });
    });

    $(function () {
        if (!$.fn.DataTable || !$('#bmBookingTable').length) return;
        const tableOptions = {
            dom: 't', autoWidth: false, responsive: false, pageLength: 25, lengthChange: false,
            order: [], deferRender: true,
            buttons: [
                {extend:'copyHtml5',text:'Copy',exportOptions:{columns:function(idx,data,node){return $(node).data('column-key')!=='action' && $(node).is(':visible');}}}, {extend:'csvHtml5',text:'CSV',exportOptions:{columns:function(idx,data,node){return $(node).data('column-key')!=='action' && $(node).is(':visible');}}},
                {extend:'excelHtml5',text:'Excel',exportOptions:{columns:function(idx,data,node){return $(node).data('column-key')!=='action' && $(node).is(':visible');}}}, {extend:'pdfHtml5',text:'PDF',exportOptions:{columns:function(idx,data,node){return $(node).data('column-key')!=='action' && $(node).is(':visible');}}},
                {extend:'print',text:'Print',exportOptions:{columns:function(idx,data,node){return $(node).data('column-key')!=='action' && $(node).is(':visible');}}}
            ],
            language: {emptyTable:'No bookings found',zeroRecords:'No matching bookings found'}
        };
        const layoutKey=@json('bm-booking-layout:'.auth()->id().':'.getSelectedTown());
        let layout=[];
        try{layout=JSON.parse(localStorage.getItem(layoutKey)||'[]');if(!Array.isArray(layout))layout=[];}catch(e){layout=[];}
        function arrangeColumns(root){
            const headers=root.find('thead tr').first().children('th').toArray();
            const ids=headers.map(th=>th.dataset.columnKey);
            const ordered=layout.filter((key,i)=>ids.includes(key)&&layout.indexOf(key)===i);
            ids.forEach(key=>{if(!ordered.includes(key))ordered.push(key);});
            const indexes=ordered.map(key=>ids.indexOf(key));
            root.find('thead tr,tbody tr').each(function(){
                const cells=$(this).children().toArray();
                if(cells.length===ids.length)indexes.forEach(i=>this.appendChild(cells[i]));
            });
        }
        arrangeColumns($('#bmBookingTable'));
        let table = $('#bmBookingTable').DataTable(tableOptions);
        const initialDateIndex=table.columns().header().toArray().findIndex(th=>th.dataset.columnKey==='date');
        if(initialDateIndex>=0)table.order([[initialDateIndex,'desc']]).draw();
        table.buttons().container().appendTo('#bmBookingExports');
        // Column Visibility follows Users: one clear checkbox menu, without DataTables' clipped floating collection.
        const $visibilityButton=$('<button>',{type:'button',id:'bmBookingColumns',
            'class':'bm-booking-columns-btn',text:'Column Visibility',
            'aria-expanded':'false','aria-haspopup':'dialog'});
        const $visibilityMenu=$('<div>',{'class':'bm-booking-visibility-menu',
            role:'dialog','aria-label':'Column Visibility'}).hide().appendTo('body');
        const $columnMenuTitle=$('<strong>',{text:'Visible columns'}).appendTo($visibilityMenu);
        function rebuildVisibility(){
        $visibilityMenu.children('label').remove();
        table.columns().every(function(i){
            if($(this.header()).data('column-key')==='action')return;
            const column=this;
            const title=$(column.header()).clone().children('button,.bm-column-drag').remove().end().text().trim()||('Column '+(i+1));
            const $check=$('<input>',{type:'checkbox',checked:column.visible(),'data-index':i});
            $check.on('change',function(){
                if(!this.checked && $visibilityMenu.find('input:checked').length===0){
                    this.checked=true;return;
                }
                column.visible(this.checked,false);
                table.columns.adjust().draw(false);
            });
            $visibilityMenu.append($('<label>',{'class':'bm-booking-visibility-option'})
                .append($check,$('<span>',{text:title})));
        });
        }
        rebuildVisibility();
        $visibilityButton.on('click',function(event){
            event.preventDefault();event.stopPropagation();
            if($visibilityMenu.is(':visible')){$visibilityMenu.hide();$visibilityButton.attr('aria-expanded','false');return;}
            const box=this.getBoundingClientRect();
            $visibilityMenu.css({top:Math.min(window.innerHeight-350,box.bottom+5)+'px',
                left:Math.max(8,Math.min(window.innerWidth-240,box.left))+'px'}).show();
            $visibilityButton.attr('aria-expanded','true');
        });
        $('#bmBookingExports').prepend($visibilityButton);
        @can('update booking')
        $('#bmBookingExports').prepend($('<button>',{type:'button',class:'bm-booking-columns-btn',text:'+ Add Column','data-toggle':'modal','data-target':'#bookingCustomColumns'}));
        function syncCustomOptions(form, suppliedDefault){
            const type=form.find('[name=type]').val(),choice=['select','radio','multi_select'].includes(type);
            const placeholder=['text','textarea','number','decimal','email','tel','password','url','currency','percentage'].includes(type);
            const hasDefault=!['password','multi_select'].includes(type);
            const inline=['select','radio','multi_select','checkbox','toggle'].includes(type)&&form.find('[name=list]').is(':checked');
            const previous=suppliedDefault===undefined?form.find('[name=default]').val():suppliedDefault;
            form.find('.bm-custom-options').prop('hidden',!choice);
            form.find('[name=options]').prop('required',choice).prop('disabled',!choice);
            form.find('.bm-custom-placeholder').prop('hidden',!placeholder);
            form.find('[name=placeholder]').prop('disabled',!placeholder);
            form.find('.bm-custom-default').prop('hidden',!hasDefault);
            form.find('.bm-custom-setting-inline').prop('hidden',!inline);
            form.find('[name=inline]').prop('disabled',!inline);
            let control;
            if(['select','radio','checkbox','toggle'].includes(type)){
                control=$('<select>',{class:'form-control',name:'default'}).append($('<option>',{value:'',text:'No default'}));
                const options=['checkbox','toggle'].includes(type)?['0','1']:String(form.find('[name=options]').val()||'').split(',').map(v=>v.trim()).filter(Boolean);
                [...new Set(options)].forEach(v=>control.append($('<option>',{value:v,text:['checkbox','toggle'].includes(type)?(v==='1'?'On':'Off'):v})));
            }else if(type==='textarea'){
                control=$('<textarea>',{class:'form-control',name:'default',rows:2});
            }else{
                const inputType=['decimal','currency','percentage'].includes(type)?'number':type==='password'||type==='multi_select'?'text':type;
                control=$('<input>',{class:'form-control',name:'default',type:inputType});
                if(inputType==='number')control.attr('step',type==='number'?'1':'any');
            }
            control.prop('disabled',!hasDefault);
            if(hasDefault&&previous!=null)control.val(previous);
            form.find('.bm-custom-default-control').empty().append(control);
        }
        $(document).on('change','#bmCustomDefinitionForm [name=type]',function(){syncCustomOptions($(this).closest('form'),'');});
        $(document).on('input change','#bmCustomDefinitionForm [name=options],#bmCustomDefinitionForm [name=list]',function(){syncCustomOptions($(this).closest('form'));});
        $(document).on('shown.bs.modal','#bookingCustomColumns',function(){syncCustomOptions($('#bmCustomDefinitionForm'));});
        $(document).on('click','.bm-custom-reset',function(){
            const form=$('#bmCustomDefinitionForm');form[0].reset();form.attr('action',form.data('create-url'));form.find('[name=_method]').val('POST');form.find('.bm-custom-save').text('Add Column');form.find('.is-invalid').removeClass('is-invalid');form.find('.invalid-feedback').remove();syncCustomOptions(form,'');
        });
        $(document).on('click','.bm-custom-edit',function(){
            const d=JSON.parse($(this).attr('data-definition')),form=$('#bmCustomDefinitionForm');
            form.attr('action',$(this).data('url'));form.find('[name=_method]').val('PUT');
            ['name','type','position'].forEach(k=>form.find('[name='+k+']').val(d[k]));
            form.find('[name=placeholder]').val(d.settings.placeholder??'');
            form.find('[name=options]').val((d.settings.options||[]).join(', '));
            ['required','list','create','edit','inline'].forEach(k=>form.find('[name='+k+']').prop('checked',!!d.settings[k]));
            form.find('.bm-custom-save').text('Update Column');syncCustomOptions(form,d.settings.default??'');form.find('[name=name]').focus();
        });
        $(document).on('change','.bm-custom-inline select,.bm-custom-inline input[type=checkbox]',function(){
            const el=$(this), value=el.is(':checkbox')?(el.is(':checked')?'1':'0'):el.val();
            el.prop('disabled',true);
            $.blueUiFeedback.confirm({title:'Update custom value?',confirmText:'Yes, Update'}).then(ok=>{if(!ok){refreshBookingRows();el.prop('disabled',false);return;}
            $.ajax({url:el.closest('.bm-custom-inline').data('url'),method:'POST',data:{_token:@json(csrf_token()),value:value},headers:{Accept:'application/json'}})
            .done(result=>{$.blueUiFeedback.notify('success',result.message);refreshBookingRows();})
            .fail(xhr=>{$.blueUiFeedback.failure(el.closest('.bm-custom-inline'),xhr,xhr.responseJSON?.message||'Unable to save custom value');refreshBookingRows();})
            .always(()=>el.prop('disabled',false));
            },()=>{el.prop('disabled',false);refreshBookingRows();});
        });
        let draggedDefinition=null;
        $(document).on('dragstart','.bm-definition-drag',function(e){draggedDefinition=$(this).closest('tr')[0];e.originalEvent.dataTransfer.setData('text/plain',String(draggedDefinition.dataset.fieldId));});
        $(document).on('dragend','.bm-definition-drag',function(){draggedDefinition=null;});
        $(document).on('dragover','#bmCustomSavedRows tr[data-field-id]',function(e){if(draggedDefinition)e.preventDefault();});
        $(document).on('drop','#bmCustomSavedRows tr[data-field-id]',function(e){
            if(!draggedDefinition)return;e.preventDefault();const source=draggedDefinition;draggedDefinition=null;if(source===this)return;
            const rows=$('#bmCustomSavedRows tr[data-field-id]').toArray(),ids=rows.map(row=>Number(row.dataset.fieldId));
            const from=rows.indexOf(source),to=rows.indexOf(this);ids.splice(from,1);ids.splice(to,0,Number(source.dataset.fieldId));
            $.blueUiFeedback.confirm({title:'Save custom column order?',confirmText:'Yes, Save'}).then(ok=>{
                if(!ok)return;
                $.ajax({url:@json(\Illuminate\Support\Facades\Route::has('booking.custom.reorder') ? route('booking.custom.reorder') : url('admin/booking/custom-fields/reorder')),method:'POST',data:{_token:@json(csrf_token()),ids:ids},headers:{Accept:'application/json'}})
                .done(result=>{layout=layout.filter(key=>!key.startsWith('custom-'));try{localStorage.setItem(layoutKey,JSON.stringify(layout));}catch(e){}$.blueUiFeedback.notify('success',result.message);refreshBookingRows(true);})
                .fail(xhr=>$.blueUiFeedback.failure($('#bmCustomDefinitionForm'),xhr,xhr.responseJSON?.message||'Unable to save order.'));
            });
        });
        $(document).on('submit','#bookingCustomColumns form',function(e){
            e.preventDefault();
            const form=$(this),button=form.find(':submit'),deleting=form.find('[name=_method]').val()==='DELETE';
            if(form.data('saving')||(!deleting&&!$.blueUiFeedback.validate(form)))return;
            form.data('saving',true);button.prop('disabled',true);
            const finish=()=>{form.removeData('saving');button.prop('disabled',false);};
            const send=()=>$.ajax({url:form.attr('action'),method:'POST',data:form.serialize(),headers:{Accept:'application/json'}})
                .done(result=>{$.blueUiFeedback.notify('success',result.message);refreshBookingRows(true);})
                .fail(xhr=>$.blueUiFeedback.failure(form,xhr,xhr.responseJSON?.message||'Unable to save column.'))
                .always(finish);
            const editing=form.find('[name=_method]').val()==='PUT';
            $.blueUiFeedback.confirm({title:deleting?'Delete custom column?':editing?'Update custom column?':'Add custom column?',text:deleting?'Existing values will be retained.':'Do you want to save this column?',confirmText:deleting?'Yes, Delete':editing?'Yes, Update':'Yes, Add'}).then(ok=>ok?send():finish(),finish);
        });
        @endcan
        $(document).on('mousedown.bmBookingVisibility',function(e){
            if(!$(e.target).closest('#bmBookingColumns,.bm-booking-visibility-menu').length){
                $visibilityMenu.hide();$visibilityButton.attr('aria-expanded','false');
            }
        });

        const clean = str => $('<div>').html(String(str || '')).text().trim();
        const parseDate = str => {
            const value = clean(str).replace(/<[^>]+>/g,'');
            const match = value.match(/(\d{1,2})-([A-Za-z]{3})-(\d{4})/);
            if (!match) return '';
            const month = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'].indexOf(match[2]);
            return month < 0 ? '' : match[3] + '-' + String(month + 1).padStart(2,'0') + '-' + match[1].padStart(2,'0');
        };
        let bookingDateStart='',bookingDateEnd='';
        const scopedFilter = function(settings, data, index) {
            if (settings.nTable.id !== 'bmBookingTable') return true;
            const from = bookingDateStart, to = bookingDateEnd;
            if (!from && !to) return true;
            const node = table.row(index).node();
            const dateIndex=table.columns().header().toArray().findIndex(th=>th.dataset.columnKey==='date');
            const date = $(table.cell(index,dateIndex).node()).attr('data-order') || parseDate(data[dateIndex]);
            return (!from || date >= from) && (!to || date <= to);
        };
        $.fn.dataTable.ext.search.push(scopedFilter);
        function renderFooter() {
            const info=table.page.info();
            $('#bmBookingInfo').text('Showing '+(info.recordsDisplay ? info.start + 1 : 0)+'–'+info.end+' of '+info.recordsDisplay+' records'+(info.recordsTotal !== info.recordsDisplay ? ' (filtered from '+info.recordsTotal+')' : ''));
            const $pager=$('#bmBookingPager').empty();
            function add(label,page,disabled,active) {
                const $btn=$('<button type="button">').text(label).prop('disabled',disabled).toggleClass('active',!!active);
                $btn.on('click',function(){table.page(page).draw('page')});
                $pager.append($btn);
            }
            add('Previous','previous',info.page===0);
            const first=Math.max(0,Math.min(info.page-1,info.pages-3));
            for(let n=first;n<Math.min(info.pages,first+3);n++)add(String(n+1),n,false,n===info.page);
            add('Next','next',info.page>=info.pages-1);
        }
        // Use the existing create/edit lifecycle in a contained modal.
        $(document).on('click','.bm-booking-modal-launch',function(event){
            event.preventDefault();
            const $link=$(this),url=new URL($link.attr('href'),window.location.href);
            url.searchParams.set('booking_modal','1');
            $('#bmBookingEditorTitle').text($link.attr('data-booking-modal-title')||'Booking');
            $('#bmBookingModalSkeleton').prop('hidden',false);
            $('#bmBookingEditorFrame').css('height','440px').attr('src',url.toString());
            $('#bmBookingEditorModal').modal('show');
        });
        function resizeBookingEditor(){
            const frame=document.getElementById('bmBookingEditorFrame');
            if(!frame || !frame.getAttribute('src'))return;
            try{
                const doc=frame.contentDocument;
                if(!doc || doc.readyState==='loading')return;
                const wrapper=doc.querySelector('.content-wrapper');
                if(!wrapper)return;
                const size=Math.ceil(wrapper.getBoundingClientRect().height+12);
                frame.style.height=Math.min(Math.max(size,180),Math.max(250,window.innerHeight-106))+'px';
                $('#bmBookingModalSkeleton').prop('hidden',true);
            }catch(error){$('#bmBookingModalSkeleton').prop('hidden',true);}
        }
        $('#bmBookingEditorFrame').on('load',function(){resizeBookingEditor();});
        $(window).on('resize.bmBookingEditor',resizeBookingEditor);
        window.addEventListener('message',function(event){
            if(event.origin!==window.location.origin || event.source!==document.getElementById('bmBookingEditorFrame').contentWindow)return;
            if(event.data && event.data.type==='bm-booking-editor-size')resizeBookingEditor();
            if(event.data && event.data.type==='bm-booking-editor-saving'){
                $('#bmBookingModalSkeleton').prop('hidden',!event.data.saving);
            }
        });
        $('#bmBookingEditorModal').on('hidden.bs.modal',function(){
            $('#bmBookingEditorFrame').removeAttr('src').css('height','440px');
            $('#bmBookingModalSkeleton').prop('hidden',true);
        });
        function refreshBookingRows(rebuild){
            const $scroll=$('#bmBookingScroll');
            $scroll.attr('aria-busy','true');
            $('#bmBookingTableSkeleton').prop('hidden',false);
            if($.blueActionMenu)$.blueActionMenu.close();
            $.ajax({url:window.location.href,method:'GET',dataType:'html'})
                .done(function(html){
                    const fresh=$('<div>').append($.parseHTML(html,document,false));
                    if(!fresh.find('#bmBookingTable').length){
                        $.blueUiFeedback.notify('error','Could not refresh bookings. Please refresh manually.');
                        return;
                    }
                    arrangeColumns(fresh.find('#bmBookingTable'));
                    const $newRows=fresh.find('#bmBookingTable tbody tr');
                    if(rebuild===true){
                        const freshTable=fresh.find('#bmBookingTable');
                        table.buttons().destroy();
                        table.destroy();
                        $('#bmBookingTable').replaceWith(freshTable);
                        table=$('#bmBookingTable').DataTable(tableOptions);
                        table.buttons().container().appendTo('#bmBookingExports');
                        rebuildVisibility();
                        attachBookingFilters();
                        enableHeaderDrag();
                        table.on('draw',onBookingDraw);
                        onBookingDraw();
                        $('#bookingCustomColumns .modal-body').html(fresh.find('#bookingCustomColumns .modal-body').html());
                        syncCustomOptions($('#bmCustomDefinitionForm'),'');
                    }else{
                        table.clear();
                        if($newRows.length)table.rows.add($newRows);
                        table.page('first').draw();
                    }
                    const $summary=fresh.find('.bm-booking-summary-amount').first();
                    if($summary.length)$('.bm-booking-summary-amount').text($summary.text());
                }).fail(function(){
                    $.blueUiFeedback.notify('error','Could not refresh bookings. Please refresh manually.');
                }).always(function(){
                    $scroll.attr('aria-busy','false');
                    $('#bmBookingTableSkeleton').prop('hidden',true);
                });
        }
        $(document).on('bm-booking-refresh',refreshBookingRows);
        window.addEventListener('message',function(event){
            if(event.origin!==window.location.origin || event.source!==document.getElementById('bmBookingEditorFrame').contentWindow || !event.data)return;
            if(event.data.type==='bm-booking-error'){
                $.blueUiFeedback.outcome('error',event.data.message||'Booking could not be saved.');
                return;
            }
            if(event.data.type!=='bm-booking-saved')return;
            $.blueUiFeedback.outcome('success',event.data.message||'Booking saved successfully.').then(function(ok){
                if(!ok)return;
                $('#bmBookingEditorModal').modal('hide');
                refreshBookingRows();
            });
        });
        // Match Users directory: one floating + action button per row.
        let historyRequest=null;
        $(document).on('click','.bm-booking-history',function(){
            if(historyRequest)historyRequest.abort();
            const data=JSON.parse($(this).attr('data-history')||'{}'),$fields=$('#bmBookingHistoryFields').empty();
            $.each(data,function(label,value){
                if(value===null||value==='')return;
                $('<div>',{class:label==='Reason'?'col-12 mb-3':'col-12 col-sm-6 col-lg-3 mb-3'})
                    .append($('<small>',{class:'text-muted d-block',text:label}),$('<strong>',{class:'bm-history-value',text:String(value)})).appendTo($fields);
            });
            const url=$(this).attr('data-report-url'),$panel=$('#bmBookingFinancialHistory'),$summary=$('#bmHistorySummary').empty(),$events=$('#bmHistoryEvents').empty(),$warning=$('#bmHistoryWarning');
            $panel.prop('hidden',!url);$warning.text('');
            if(!url)return;
            $warning.text('Loading financial history...');
            const money=value=>value===null||value===undefined?'Unavailable':Number(value).toLocaleString('en-PK',{minimumFractionDigits:2,maximumFractionDigits:2});
            const req=$.getJSON(url);historyRequest=req;
            req.done(function(report){
                if(historyRequest!==req)return;
                const labels={sale:'Recorded sale',paid:'Counted receipts',outstanding:'Outstanding',payable:'Refund payable',refunded:'Refunded',remaining:'Remaining refund'};
                $.each(labels,function(key,label){
                    $('<div>',{class:'col-12 col-sm-6 col-lg-3 mb-2'}).append($('<div>',{class:'border rounded p-2'}).append($('<small>',{class:'text-muted d-block',text:label}),$('<strong>',{text:money(report.summary[key])}))).appendTo($summary);
                });
                $warning.text(report.summary.warning||'');
                $.each(report.events,function(i,event){
                    const $tr=$('<tr>');
                    $.each([event.date,event.type,event.reference,event.amount==null?'—':money(event.amount),event.note],function(j,v){$tr.append($('<td>',{text:v||'—'}));});
                    $events.append($tr);
                });
            }).fail(function(xhr,status){
                if(status!=='abort'&&historyRequest===req)$warning.text('Unable to load financial history. Reopen the modal to retry.');
            });
        });
        function enhanceBookingActions(){
            $('#bmBookingTable tbody td').filter(function(){
                return $(this).find('.btn-group').length > 0;
            }).each(function(){
                const $cell=$(this);
                const $actions=$cell.children('.btn-group');
                $actions.children().detach().appendTo($cell);
                $actions.remove();
                $cell.children('a,button').each(function(){
                    const $item=$(this);
                    $item.attr('data-blue-action-label',$item.attr('title')||$item.attr('aria-label')||'Booking action');
                    const label=($item.attr('data-blue-action-label')||'').toLowerCase();
                    $item.attr('data-blue-action-type',
                        $item.hasClass('bm-booking-history')?'view':
                        $item.hasClass('btn-warning')?'revise':
                        $item.hasClass('btn-danger')?'delete':
                        $item.hasClass('btn-success')?'approve':'edit');
                });
                $cell.addClass('blue-actions-cell');
            });
            if($.blueActionMenu)$.blueActionMenu.enhance($('#bmBookingTable tbody td.blue-actions-cell'));
        }
        // Use the shared heading renderer with explicit booking column semantics.
        function attachBookingFilters(){
            const kinds=$('#bmBookingTable thead th').map(function(){return $(this).data('custom-kind')||'none';}).get();
            $.financeVoucherComponents.attachDataTableHeadingFilters($('#bmBookingTable'),{kinds:kinds});
        }
        attachBookingFilters();
        let draggedColumn=null;
        function enableHeaderDrag(){
            $('#bmBookingTable thead th[data-column-key]').each(function(){
                if($(this).find('.bm-column-drag').length)return;
                $(this).prepend($('<span>',{class:'bm-column-drag mr-1',title:'Drag to reorder column','aria-label':'Drag to reorder column',text:'⋮⋮'}).attr('draggable','true').css('cursor','grab'));
            });
        }
        $(document).on('dragstart','.bm-column-drag',function(e){
            draggedColumn=$(this).closest('th').data('column-key');e.originalEvent.dataTransfer.setData('text/plain',draggedColumn);e.originalEvent.dataTransfer.effectAllowed='move';
        });
        $(document).on('dragover','#bmBookingTable thead th',function(e){if(draggedColumn)e.preventDefault();});
        $(document).on('dragend','.bm-column-drag',function(){draggedColumn=null;});
        $(document).on('drop','#bmBookingTable thead th',function(e){
            if(!draggedColumn)return;e.preventDefault();
            const target=$(this).data('column-key'),source=draggedColumn;draggedColumn=null;
            if(source===target)return;
            const ids=table.columns().header().toArray().map(th=>th.dataset.columnKey);
            const from=ids.indexOf(source),to=ids.indexOf(target);if(from<0||to<0)return;
            ids.splice(from,1);ids.splice(to,0,source);layout=ids;
            try{localStorage.setItem(layoutKey,JSON.stringify(layout));}catch(e){}
            refreshBookingRows(true);
        });
        enableHeaderDrag();
        $('#bmBookingScroll').on('scroll',function(){if($.blueActionMenu)$.blueActionMenu.close();});
        function syncBookingHeight(){
            const root=document.getElementById('bmBookingDirectory');
            if(!root)return;
            const footer=document.querySelector('.main-footer');
            const footerHeight=footer?footer.getBoundingClientRect().height:0;
            const available=Math.max(350,window.innerHeight-root.getBoundingClientRect().top-footerHeight-8);
            root.style.setProperty('--bm-booking-available-height',available+'px');
        }
        $('body').addClass('bm-booking-list-page');
        syncBookingHeight();
        $(window).on('resize.bmBooking',syncBookingHeight);
        enhanceBookingActions();
        function onBookingDraw(){renderFooter();enhanceBookingActions();if($.blueActionMenu)$.blueActionMenu.close();}
        table.on('draw',onBookingDraw);
        $('#bmBookingLength').on('change',function(){table.page.len(Number(this.value)).draw()});
        $('#bmBookingReset').on('click',function(){
            bookingDateStart='';bookingDateEnd='';
            ($('#bmBookingTable').data('fvc-heading-filters')||[]).forEach(function(item){item.filter.$clear.trigger('click');});
            table.search('').columns().search('').page.len(25).draw();
            $('#bmBookingLength').val('25');
        });
        renderFooter();
        $('#bmBookingTableSkeleton').prop('hidden',true);
        $('#bmBookingScroll').attr('aria-busy','false');
    });
    </script>
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>

        $(document).ready(function () {

            let plotName = ""; // Store correct plot name for validation

            // Open modal and set values
            $(document).on('click', '.btn-delete-booking', function () {
                let bookingId = $(this).data("id");
                plotName = String($(this).attr("data-plot") || "").trim(); // Store correct plot name

                $("#booking_id").val(bookingId); // Set hidden booking_id
                $("#confirm_plot_number").val(""); // Clear input field
                $("#deleteBookingForm :submit").prop("disabled",true);
                $("#deleteError").hide(); // Hide error message
            });
            $(document).on('click', '.btn-cancel-booking', function () {
                const $form=$("#actionBookingForm"),$btn=$form.find('[type=submit]');
                const id=$(this).data('id'),isFinal=Number($(this).data('final'))===1;
                const old=$form.data('stateRequest');if(old)old.abort();
                $form[0].reset();$form.data('final',isFinal).removeData('paymentState');
                $('#cancel_booking_id').val(id);$('#cancel_expected_version').val('');
                $('#sale_amount').val($(this).data('total'));
                $('#finalCancelSummary').prop('hidden',!isFinal);
                $('#reason').prop('required',isFinal);
                $('#finalCancelError').text('');$('#finalCancelPaid,#finalCancelOutstanding,#finalCancelRefund').text('—');
                $btn.prop('disabled',isFinal);
                if(!isFinal){pvFormatAmountNoDecimal($('#sale_amount')[0]);pvRecalcCancellationPreview();return;}
                const req=$.getJSON($(this).data('state-url'));
                $form.data('stateRequest',req);
                req.done(function(state){
                    if($form.data('stateRequest')!==req)return;
                    $form.data('paymentState',state);$('#cancel_expected_version').val(state.version);
                    $('#sale_amount').val(state.sale);$('#finalCancelPaid').text(state.paid);$('#finalCancelOutstanding').text(state.outstanding);
                    pvRecalcCancellationPreview();
                }).fail(function(xhr,status){if(status!=='abort'&&$form.data('stateRequest')===req)$('#finalCancelError').text(xhr.responseJSON?.message||'Unable to reconcile booking.');});

            });

            $("#confirm_plot_number").on("input",function(){
                $("#deleteBookingForm :submit").prop("disabled",$(this).val().trim()!==plotName||$("#deleteBookingForm").data("saving"));
            });
            // Handle form submission for deletion
            $("#deleteBookingForm").submit(function (e) {
                e.preventDefault(); // Prevent default form submission

                const $form=$(this),$submit=$form.find(":submit");if($form.data("saving"))return;
                let enteredPlotName = $("#confirm_plot_number").val().trim(); // Trim spaces

                if (enteredPlotName !== plotName) {
                    $.blueValidationFeedback.showFields([{field:$("#confirm_plot_number"),message:"Enter the exact plot number."}]);
                    $("#deleteError").hide();
                    return false;
                }

                let bookingId = $("#booking_id").val();
                let deleteUrl = "{{ route('booking.destroy', ':id') }}".replace(':id', bookingId);

                $form.data("saving",true);$submit.prop("disabled",true);
                function finish(){$form.removeData("saving");$submit.prop("disabled",false);}
                $.blueUiFeedback.confirm({title:"Delete booking?",confirmText:"Yes, Delete"}).then(function(ok){if(!ok){finish();return;}
                $.ajax({
                    url: deleteUrl,
                    type: "DELETE", // Use DELETE method
                    data: {
                        _token: "{{ csrf_token() }}", // CSRF token for security
                        booking_id: bookingId,
                        confirm_plot_number: enteredPlotName
                    },
                    success: function (response) {
                        $("#deleteBookingModal").modal("hide"); // Close modal
                        $(document).trigger('bm-booking-refresh'); // Refresh only the booking table
                    },
                    error: function (xhr) {
                        const message=(xhr.responseJSON&&xhr.responseJSON.message)
                            ||(xhr.status===409
                                ?'This booking has linked financial history and cannot be deleted. Use the audited cancellation workflow.'
                                :'Booking could not be deleted. Please check permissions and try again.');
                        $.blueUiFeedback.failure($form,xhr,message);
                    },complete:finish
                });
                },finish);
            });
            $("#actionBookingForm").on("submit", function (e) {
                e.preventDefault();

                const $form = $(this);
                if($form.data("saving")||$form.find("[type=submit]").prop("disabled"))return;
                const bookingId = $("#cancel_booking_id").val();

                if (!bookingId) {
                    Swal.fire({ icon: "error", title: "Missing booking", text: "Booking ID not found." });
                    return;
                }

                // Build URL
                const actionUrl = "{{ route('booking.cancel', ':id') }}".replace(":id", bookingId);

                // ✅ payload (don’t forget these)
                const payload = {
                    _token: "{{ csrf_token() }}",
                    booking_id: bookingId,
                    expected_version: $("#cancel_expected_version").val(),

                    // existing fields
                    action_type: $('input[name="action_type"]:checked').val(),
                    reason: $("#reason").val(),

                    // cancellation accounting fields
                    cancel_effect: $("#cancel_effect").val(), // charge_customer | give_profit
                    sale_amount: $("#sale_amount").val(),     // formatted
                    deduction_amount: $("#deduction_amount").val(), // formatted
                    net_amount: $("#net_amount").val(),       // formatted
                };

                if($form.data('final') && (!$form.data('paymentState') || !payload.expected_version || !String(payload.reason||'').trim()))return;
                if(!$.blueUiFeedback.validate($form))return;
                // Basic front validation (optional)
                if (!payload.action_type) {
                    Swal.fire({ icon: "warning", title: "Action required", text: "Please select an action type." });
                    return;
                }

                const $submitBtn = $form.find('button[type="submit"]');
                $form.data("saving",true);
                $submitBtn.prop("disabled", true).text("Updating...");
                function finishAction(){$form.removeData("saving");$submitBtn.prop("disabled",false).text("Update");if($form.data("final"))pvRecalcCancellationPreview();}
                $.blueUiFeedback.confirm({title:$form.data("final")?"Cancel this final booking and post its accounting reversal?":"Update booking action?",confirmText:"Yes, Confirm"}).then(function(ok){if(!ok){finishAction();return;}

                $.ajax({
                    url: actionUrl,
                    type: "POST",
                    data: payload,
                    dataType: "json",
                    success: function (response) {
                        $("#actionBookingModal").modal("hide");

                        Swal.fire({
                            icon: "success",
                            title: "Updated",
                            text: response?.message || "Plot cancellation updated successfully.",
                            confirmButtonText: "OK",
                        }).then(() => {
                            // reload only after user closes swal
                            $(document).trigger('bm-booking-refresh');
                        });
                    },
                    error: function (xhr) {
                        let msg = "Something went wrong. Please try again.";

                        // Laravel validation errors (422)
                        if (xhr.status === 422 && xhr.responseJSON) {
                            const errors = xhr.responseJSON.errors || {};
                            const firstKey = Object.keys(errors)[0];
                            if (firstKey && errors[firstKey]?.length) {
                                msg = errors[firstKey][0];
                            } else if (xhr.responseJSON.message) {
                                msg = xhr.responseJSON.message;
                            }
                        } else if (xhr.responseJSON?.message) {
                            msg = xhr.responseJSON.message;
                        }

                        Swal.fire({
                            icon: "error",
                            title: "Failed",
                            text: xhr.status>=500?'Cancellation could not be confirmed. Refresh and check booking status before retrying.':msg,
                        });
                    },
                    complete: finishAction
                });
                },finishAction);
            });

        });

        function pvFormatAmountNoDecimal(input) {
            if (!input) return;

            let raw = String(input.value ?? '');
            raw = raw.split('.')[0];
            raw = raw.replace(/[^0-9]/g, '');
            raw = raw.replace(/^0+(?=\d)/, '');
            raw = raw.replace(/\B(?=(\d{3})+(?!\d))/g, ',');

            input.value = raw;
        }

        function pvParseIntAmount(v) {
            v = String(v ?? '').split('.')[0].replace(/[^0-9]/g, '');
            return v ? (parseInt(v, 10) || 0) : 0;
        }
        function pvRecalcCancellationPreview() {
            const $form=$('#actionBookingForm');
            if($form.data('final')){
                const state=$form.data('paymentState');if(!state)return;
                const effect=$('#cancel_effect').val(),raw=String($('#deduction_amount').val()||'0').replace(/,/g,'');
                const paid=Math.round(Number(state.paid)*100),adjust=Math.round(Number(raw)*100);
                const unpaid=$form.find('[name=action_type]:checked').val()==='payment_not_received';
                const valid=/^\d{1,10}(\.\d{1,2})?$/.test(raw)&&Number.isFinite(adjust)&&
                    (effect!=='none'||adjust===0)&&(effect!=='charge_customer'||adjust<=paid)&&
                    (!unpaid||(paid===0&&effect==='none'))&&!state.pending&&!state.cancelled;
                const refund=effect==='give_profit'?paid+adjust:effect==='charge_customer'?paid-adjust:paid;
                $('#finalCancelRefund,#net_amount').val((refund/100).toFixed(2));$('#finalCancelRefund').text(valid?(refund/100).toFixed(2):'—');
                $('#net_amount_hint').text('Refund payable from verified receipts');
                $('#pv_preview_text').text('Final refund payable: '+(valid?(refund/100).toFixed(2):'Unavailable'));
                $('#finalCancelError').text(valid?'':state.pending?'Resolve pending receipts first.':unpaid&&paid!==0?'Payment not received requires zero receipts. Choose Plot Purchase or ReSale.':unpaid&&effect!=='none'?'Payment not received cannot include an adjustment.':'Review cancellation action and adjustment.');
                $form.find('[type=submit]').prop('disabled',!!$form.data('saving')||!valid);
                return;
            }

            const sale = pvParseIntAmount($('#sale_amount')[0]?.value);
            const amount = pvParseIntAmount($('#deduction_amount')[0]?.value); // same input used for both
            const effect = $('#cancel_effect')[0]?.value || 'charge_customer';

            if (!sale) {
                const txt = $('#pv_preview_text')[0];
                const badge = $('#pv_preview_badge')[0];
                if (txt) txt.textContent = 'Sale amount not loaded yet.';
                if (badge) {
                    badge.className = 'badge badge-secondary';
                    badge.textContent = 'Pending';
                }
                const netEl = $('#net_amount')[0];
                if (netEl) netEl.value = '';
                return;
            }

            // ✅ core fix: profit adds, charge subtracts
            let netRaw = (effect === 'give_profit') ? (sale + amount) : (sale - amount);

            // optional safety: don’t go negative in charge mode
            if (effect !== 'give_profit') netRaw = Math.max(0, netRaw);

            const netFormatted = netRaw.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');

            const netEl = $('#net_amount')[0];
            if (netEl) netEl.value = netFormatted;

            const amtFormatted = amount.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');
            const saleFormatted = sale.toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',');

            const txt = $('#pv_preview_text')[0];
            const badge = $('#pv_preview_badge')[0];

            if (effect === 'charge_customer') {
                if (txt) txt.textContent = `Charge mode → Sale: ${saleFormatted}, Deduction: ${amtFormatted} → Net: ${netFormatted}`;
                if (badge) {
                    badge.className = 'badge badge-warning';
                    badge.textContent = 'Charge Customer';
                }
            } else {
                if (txt) txt.textContent = `Profit mode → Sale: ${saleFormatted}, Profit: ${amtFormatted} → Net: ${netFormatted}`;
                if (badge) {
                    badge.className = 'badge badge-success';
                    badge.textContent = 'Give Profit';
                }
            }
        }

        $(function() {
            const effectEl = $('#cancel_effect')[0];
            if (effectEl) $(effectEl).on('change', pvRecalcCancellationPreview);

            $('#actionBookingForm').on('change','[name=action_type]',pvRecalcCancellationPreview);
            $('#actionBookingModal').on('shown.bs.modal', function () {
                if($('#actionBookingForm').data('final')){pvRecalcCancellationPreview();return;}
                ['sale_amount', 'deduction_amount', 'net_amount'].forEach(id => {
                    const el = $('#'+$.escapeSelector(id))[0];
                    if (el && el.value) pvFormatAmountNoDecimal(el);
                });
                pvRecalcCancellationPreview();
            });
        });
        function pvFormatAmountNoDecimal(input) {
            if (!input) return;

            let raw = String(input.value ?? '');
            raw = raw.split('.')[0];
            raw = raw.replace(/[^0-9]/g, '');
            raw = raw.replace(/^0+(?=\d)/, '');
            raw = raw.replace(/\B(?=(\d{3})+(?!\d))/g, ',');

            input.value = raw;
        }
    </script>
@endsection
