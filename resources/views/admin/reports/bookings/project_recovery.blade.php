@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}?v=report-summary-6">
@endpush
@section('content')
    <div class="content-wrapper bm-modern-accounts" data-account-kind="project-recovery-report">
        <!-- Content Header (Page header) -->
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1 class="m-0">{{ $title }}</h1>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Dashboard</a></li>
                            <li class="breadcrumb-item active">{{ $title }}</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main content -->
        <section class="content">
            <div class="container-fluid">

                <!-- Summary Cards -->
                <div class="row bm-directory-summary">
                    <!-- Card 1 -->
                    <div class="col-md-3">
                        <div class="card shadow" style="background-color: #fd7e14; color: #fff; border-radius: 10px;">
                            <div class="card-body text-center">
                                <h5 style="font-weight: bold;">Reconciled Due Amount ({{ \Carbon\Carbon::today()->format('d M Y') }})</h5>
                                <p class="h4">{{ Setting::roundformatAmount($sum_due_amount) }}</p>
                            </div>
                        </div>
                    </div>

                    <!-- Card 2 -->
                    <div class="col-md-3">
                        <div class="card shadow" style="background-color: #4caf50; color: #fff; border-radius: 10px;">
                            <div class="card-body text-center">
                                <h5 style="font-weight: bold;">Counted Receipts</h5>
                                <p class="h4">{{ Setting::roundformatAmount($sum_received) }}</p>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-3"><div class="card shadow" style="background-color:#607d8b;color:#fff;border-radius:10px"><div class="card-body text-center"><h5 style="font-weight:bold">Transferred Credit</h5><p class="h4">{{ Setting::roundformatAmount($sum_transferred ?? 0) }}</p></div></div></div>
                    <!-- Card 3 -->
                    <div class="col-md-3">
                        <div class="card shadow" style="background-color: #2196f3; color: #fff; border-radius: 10px;">
                            <div class="card-body text-center">
                                <h5 style="font-weight: bold;">Outstanding Due</h5>
                                <p class="h4">{{ Setting::roundformatAmount($sum_balance) }}</p>
                            </div>
                        </div>
                    </div>
                </div>

                @if($unreconciled)<div class="alert alert-warning bm-directory-notice">{{ $unreconciled }} booking(s) require reconciliation. Their amounts are excluded from summary totals; totals are partial.</div>@endif
                <!-- Table -->
                <div class="card bm-account-card bm-directory-listing">

                            <!-- Table Content -->
                            @include('admin.partials.table-export-placeholder')
                            <div class="card-body table-responsive bm-account-table-wrap">
                                <table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th>Date</th>
                                            <th data-filter="choices">Broker</th>
                                            <th data-filter="choices">Plot</th>
                                            <th data-filter="choices">Customer</th>
                                            <th>Phone</th>
                                            <th>Due Amount</th>
                                            <th>Received</th><th>Transferred Credit</th>
                                            <th>Short Balance</th>
                                            <th>Overall Balance</th>
                                        </tr>
                                    </thead>
                                    <tbody>
 @include('admin.partials.table-skeleton-rows', ['rowCount'=>10,'columnWidths'=>[45,75,75,65,85,75,75,75,75,75,75]])
                                        @foreach ($data as $i)
                                            <tr>
                                                <td>{{ $loop->iteration }}</td>
                                                <td>{{ Setting::getShortDate($i->booking_date) }}</td>
                                                <td>{{ $i->broker->name ?? "" }}</td>
                                                <td>{{ Setting::getPlotTypeShort($i->plot_type) }} - <a href="#">{{ $i->plot->name ?? 'N/A' }}</a></td>
                                                <td>{{ $i->customer->first_name ?? 'N/A' }} {{ $i->customer->last_name ?? '' }}</td>
                                                <td>{{ $i->customer->phone_number ?? 'N/A' }}</td>
                                                <td>{{ Setting::roundformatAmount($recoveryRows[$i->id]['due']) }}</td>
                                                <td>{{ $recoveryRows[$i->id]['paid']===null?'Reconciliation required':Setting::roundformatAmount($recoveryRows[$i->id]['paid']) }}</td>
                                                <td>{{ $recoveryRows[$i->id]['transferred']===null?'Unavailable':Setting::roundformatAmount($recoveryRows[$i->id]['transferred']) }}</td>
                                                <td>{{ $recoveryRows[$i->id]['balance']===null?'Unavailable':Setting::roundformatAmount($recoveryRows[$i->id]['balance']) }}</td>
                                                <td>{{ $recoveryRows[$i->id]['overall_balance']===null?'Unavailable':Setting::roundformatAmount($recoveryRows[$i->id]['overall_balance']) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                            <!-- /.card-body -->
                </div>
            </div>
        </section>
    </div>
@endsection

@section('js')
<script src="{{ asset('js/modern-account-directory.js') }}?v=phase11-reports"></script>
    <script>
        $(document).ready(function() {
            $(document).on("click", '.btn-edit', function() {
                let id = $(this).attr("data-id");
                // Your edit logic here
            });
        });
    </script>
@endsection

@section('modal')
    <!-- Add your modals here if needed -->
@endsection
