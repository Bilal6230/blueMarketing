@extends(request()->header('X-Booking-Workspace') === 'fragment' ? 'admin.booking.partials.workspace-fragment-layout' : 'admin.layouts.master')
@push('style')
<style data-plot-workspace-style>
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
#actionBookingModal .form-control.is-invalid{border-color:#dc3545}
#actionBookingModal .swal2-container{z-index:20000!important}
.bm-cancel-review{font-size:14px;text-align:left;color:#243a56}
.bm-cancel-review dl{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:7px 12px;margin:0}
.bm-cancel-review dt,.bm-cancel-review dd{margin:0;overflow-wrap:anywhere}
.bm-cancel-review dd{text-align:right;font-weight:600}
.bm-cancel-review .bm-cancel-final{border-top:2px solid #c4d4e9;margin-top:14px;padding-top:12px;text-align:center;font-size:1.25rem;font-weight:800;color:#1456a3}
#actionBookingModal [hidden]{display:none!important}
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
.bm-booking-table.bm-booking-pending tbody tr:not(.bm-cell-skeleton-row){display:none!important}
.bm-booking-modal-skeleton{padding:20px;background:#f6f9fd;min-height:180px}
.bm-booking-modal-skeleton-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
.bm-booking-modal-skeleton-panel{padding:18px;border-radius:8px;border:1px solid #d3e0ed;background:#fff}
.bm-booking-modal-skeleton-panel .bm-booking-skeleton-line{margin-bottom:17px;height:30px}
.bm-booking-modal-skeleton-panel .bm-booking-skeleton-line:first-child{height:16px;width:42%}
.bm-booking-modal-skeleton-panel .bm-booking-skeleton-line:last-child{width:55%}
@media(prefers-reduced-motion:reduce){.bm-booking-skeleton-line{animation:none}}
@media(max-width:700px){.bm-booking-modal-skeleton-grid{grid-template-columns:1fr}}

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
<div class="content-wrapper bm-booking-directory" id="bmBookingDirectory" data-booking-tab="sale">
    <section class="content pt-2">
        <div class="container-fluid">
            <div class="bm-booking-top">
                <div class="bm-booking-heading"><h1>Plot Management</h1>@include('admin.booking.partials.workspace-tabs',['activeBookingTab'=>'sale'])</div>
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
                    <div id="bmBookingExports" class="bm-booking-actions">
                        <div class="dt-buttons bm-booking-export-placeholder" aria-label="Loading export controls">
                            @foreach(['Column Visibility','Copy','CSV','Excel','PDF','Print'] as $label)<button type="button" class="btn btn-sm" disabled>{{ $label }}</button>@endforeach
                        </div>
                    </div>
                    @can('view booking report')
                        @if(\App\Services\Booking\TransferSettlementStore::available())
                        <a href="{{ route('booking.transfer.settlements') }}" class="btn btn-outline-secondary btn-sm">Transfer Settlements</a>
                        @endif
                    @endcan
                </div>
                <div class="bm-booking-table-scroll" id="bmBookingScroll" aria-busy="true">
                                <table id="bmBookingTable" class="table table-bordered table-striped bm-booking-table bm-booking-pending">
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
                                        @include('admin.partials.table-skeleton-rows',['rowCount'=>10,'columnWidths'=>array_merge([45,70,68,55,80,65,60,58,58],array_fill(0,$customColumns->count(),65),auth()->user()->canAny(['read booking','update booking','delete booking','finance plot-receipt create'])?[45]:[])])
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
                                                                @if (Setting::is_schedule($i->id) >= 2)
                                                                    <a href="{{ route('booking.plot.file-transfer', ['id' => $i->id]) }}"
                                                                        class="btn btn-xs ml-1 btn-warning btn-file-transfer bm-booking-modal-launch" data-booking-modal-title="File Transfer"
                                                                        title="File Transfer">
                                                                        <i class="fas fa-exchange-alt fa-xs"></i>
                                                                    </a>
                                                                    @if($i->lifecycle_status!=='approved' || auth()->user()->can('approve booking draft'))
                                                                    <button
                                                                        class="btn btn-xs ml-1 btn-danger btn-schedule  btn-cancel-booking"
                                                                        data-id="{{ $i->id }}" data-total="{{ $i->total_price }}" data-final="{{ $i->lifecycle_status==='approved' ? 1 : 0 }}"
                                                                        data-booking-number="{{ $i->final_booking_number ?? $i->id }}"
                                                                        data-plot="{{ $i->plot?->name }}" data-customer="{{ trim(($i->customer?->first_name ?? '').' '.($i->customer?->last_name ?? '')) }}"
                                                                        data-state-url="{{ route('booking.final.payment-state',$i->id) }}" data-post-url="{{ route('booking.cancel',$i->id) }}"
                                                                        title="Booking cancellation" data-toggle="modal"
                                                                        data-target="#actionBookingModal">
                                                                        <i class="fas fa-times fa-xs"></i>
                                                                    </button>
                                                                    @endif
                                                                @endif
                                                            @endcan

                                                            @can('delete booking')
                                                                <!-- Delete Button -->
                                                                <button class="btn btn-xs ml-1 btn-danger btn-delete-booking" title="Delete Booking" aria-label="Delete Booking" data-blue-action-label="Delete Booking"
                                                                    data-id="{{ $i->id }}" data-plot="{{ $i->plot->name }}"
                                                                    data-toggle="modal" data-target="#deleteBookingModal">
                                                                    <i class="fas fa-trash fa-xs"></i>
                                                                </button>
                                                            @endcan

                                                        @endif
                                                            @if((string)$i->cancel_status==='1' && $i->cancel_posted_at
                                                                && config('correspondence.enabled',false) && Route::has('correspondence.notices.cancellation')
                                                                && auth()->user()->can('read plot') && auth()->user()->can('view booking report')
                                                                && auth()->user()->can('correspondence notice view') && auth()->user()->can('correspondence notice generate'))
                                                            <a href="{{ route('correspondence.notices.cancellation',['booking'=>$i->id]) }}" class="btn btn-xs btn-outline-primary" title="Cancellation Notice" data-blue-action-label="Cancellation Notice"><i class="fas fa-file-alt"></i></a>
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
                    <div id="bmBookingPager" class="bm-booking-pager" aria-label="Booking pagination"><button disabled type="button">1</button></div>
                </div>
            </div>
        </div>
    </section>
</div>
@endsection

@section('modal')
<div id="bmBookingWorkspaceModals">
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
                        <input type="hidden" name="expected_version" id="cancel_expected_version">
                        <div id="finalCancelSummary" class="alert alert-light border" aria-live="polite">
                            <div class="row"><div class="col-md-4">Received Amount: <strong id="finalCancelPaid">—</strong></div>
                                <div class="col-md-4">Outstanding: <strong id="finalCancelOutstanding">—</strong></div>
                                <div class="col-md-4">Refund Payable: <strong id="finalCancelRefund">—</strong></div></div>
                        </div>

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
                                    </select>
                                    <small class="text-muted">Select whether to charge a deduction or give customer profit.</small>
                                </div>
                                <div class="col-md-6 mb-3" id="cancel_method_group" hidden>
                                    <label for="adjustment_method"><strong>Adjustment Method</strong></label>
                                    <select class="form-control" name="adjustment_method" id="adjustment_method" disabled>
                                        <option value="fixed">Fixed amount</option>
                                        <option value="percentage">Percentage of received amount</option>
                                    </select>
                                    <small class="text-muted">Percentages are calculated on Received Amount, not sale value.</small>
                                </div>
                            </div>

                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="sale_amount"><strong>Sale Amount</strong></label>
                                    <input type="text" class="form-control" id="sale_amount" name="sale_amount" value=""
                                        readonly placeholder="Auto">
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="deduction_amount"><strong id="cancel_adjustment_label">Adjustment</strong></label>
                                    <input type="text" inputmode="decimal" class="form-control" id="deduction_amount" name="deduction_amount"
                                        value="" placeholder="No adjustment" disabled maxlength="18" aria-describedby="cancel_adjustment_hint cancel_adjustment_value">
                                    <small class="text-muted d-block" id="cancel_adjustment_hint">No deduction or profit applies.</small>
                                    <small class="font-weight-bold text-primary d-block" id="cancel_adjustment_value" hidden></small>
                                </div>

                                <div class="col-md-4 mb-3">
                                    <label for="net_amount"><strong>Net Amount</strong></label>
                                    <input type="text" class="form-control" id="net_amount" name="net_amount" value=""
                                        readonly placeholder="Auto">
                                    <small class="text-muted" id="net_amount_hint">
                                        Sale amount adjusted by deduction or customer profit.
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
                            <textarea name="reason" class="form-control" id="reason" cols="60" rows="3" maxlength="2000"
                                placeholder="Write reason for cancellation..."></textarea>
                        </div>
                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-success" disabled>Update</button>
                    </div>
                </form>

            </div>
        </div>
    </div>
</div>
@endsection

@section('js')
@include('admin.booking.partials.workspace-scripts')
@endsection
