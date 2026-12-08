@extends('admin.layouts.master')

@section('content')
<div class="content-wrapper bm-modern-accounts bm-payment-clearance" id="paymentClearanceDirectory">
    <div class="content-header">
        <div class="container-fluid"><div class="row mb-2">
            <div class="col-sm-6"><h1 class="m-0">{{ $title }}</h1></div>
            <div class="col-sm-6"><ol class="breadcrumb float-sm-right"><li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Dashboard</a></li><li class="breadcrumb-item active">{{ $title }}</li></ol></div>
        </div></div>
    </div>
    <section class="content"><div class="container-fluid bm-payment-clearance-shell">
        <div class="row bm-clearance-summary" id="clearanceCards">
            @foreach([
                'today_total_amount' => ['Today Total Amount','bg-info'],
                'today_pending' => ['Today Pending','bg-warning'],
                'today_passed' => ['Today Passed','bg-success'],
                'today_returned' => ['Today Returned','bg-secondary'],
                'today_bounced' => ['Today Bounced','bg-danger'],
                'all_pending_amount' => ['All Pending Amount','bg-primary'],
            ] as $key => $card)
            <div class="col-md-2 col-sm-6"><div class="small-box {{ $card[1] }}"><div class="inner">
                <h4 id="card_{{ $key }}">0.00</h4><p>{{ $card[0] }}</p><small id="card_{{ $key }}_count">0 record(s)</small>
            </div></div></div>
            @endforeach
        </div>
        <div class="bm-account-card bm-payment-clearance-card">
            <div class="bm-modern-export-toolbar bm-export-placeholder" aria-label="Table exports and column controls"><button type="button" class="bm-modern-export-btn" disabled>Column Visibility</button><button type="button" class="bm-modern-export-btn" disabled>Copy</button><button type="button" class="bm-modern-export-btn" disabled>CSV</button><button type="button" class="bm-modern-export-btn" disabled>Excel</button><button type="button" class="bm-modern-export-btn" disabled>PDF</button><button type="button" class="bm-modern-export-btn" disabled>Print</button></div>
            <div class="bm-payment-clearance-tools"><button type="button" class="btn btn-sm btn-outline-secondary" id="paymentClearanceReset">Reset filters</button><button type="button" class="btn btn-sm btn-outline-primary" id="paymentClearanceReload">Reload</button></div>
            <div class="card-body table-responsive bm-account-table-wrap">
                <table id="paymentClearanceTable" class="table table-bordered bm-account-table">
                    <thead><tr>
                        @foreach([['Date','date'],['Voucher Number','text'],['Source','choices'],['Customer','choices'],['Plot','choices'],['Payment Type','choices'],['Bank','choices'],['Transaction/Cheque No','text'],['Amount','text'],['Passing Date','date'],['Status','choices'],['Cleared Date','date'],['Action','none']] as [$heading,$filter])
                        <th data-filter="{{ $filter }}"><span>{{ $heading }}</span>@if($filter !== 'none')<button type="button" class="bm-account-col" aria-label="Sort or filter {{ $heading }}"><i class="fas fa-caret-down"></i></button>@endif</th>
                        @endforeach
                    </tr></thead>
                    <tbody id="paymentClearanceRows">@include('admin.partials.table-skeleton-rows', ['columnWidths'=>[45,80,55,80,50,60,80,75,55,45,55,45,55], 'rowCount'=>10])</tbody>
                </table>
            </div>
            <div class="bm-account-footer"><div class="bm-account-footer-left"><small id="paymentClearanceSummary">Loading records…</small><select id="paymentClearancePageSize" class="form-control form-control-sm" aria-label="Rows per page"><option value="10">10</option><option value="25" selected>25</option><option value="50">50</option><option value="100">100</option></select></div><div class="bm-account-pages" id="paymentClearancePages" aria-label="Payment Clearance pages"></div></div>
        </div>
    </div></section>
</div>
@endsection

@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}?v=4">
<link rel="stylesheet" href="{{ asset('css/payment-clearance-directory.css') }}?v=1">
@endpush

@section('js')
<script src="{{ asset('js/payment-clearance-directory.js') }}?v=1"></script>
<script>jQuery(function($){$.bluePaymentClearanceDirectory&&$.bluePaymentClearanceDirectory.mount({dataRoute:@json($dataRoute)});});</script>
@endsection
