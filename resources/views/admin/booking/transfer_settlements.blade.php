@extends('admin.layouts.master')
@section('content')
<div class="content-wrapper">
    <section class="content-header"><h1>File Transfer Settlements</h1></section>
    <section class="content">
        <div class="card bm-account-card bm-directory-listing"><div class="card-body">
            <p>Refunds remain payable until a payment voucher posts against the old owner account. Direct shifts do not affect cash or bank.</p>
            <div class="table-responsive bm-account-table-wrap"><table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
                <thead><tr><th>Transfer</th><th>Booking</th><th>Old owner</th><th>New owner</th><th>Mode</th><th>Shifted credit</th><th>Refund</th><th>Pending refund</th><th>Refund method / date</th><th>Actions</th></tr></thead>
                <tbody>
                    @include('admin.partials.table-skeleton-rows',['rowCount'=>10,'columnWidths'=>[70,70,100,100,70,90,90,90,100,70]])
                @forelse($rows as $row)
                    <tr><td>TR-{{ $row->transfer_number }}</td><td>{{ $row->booking_id }}</td><td>{{ $row->old_first }} {{ $row->old_last }}</td><td>{{ $row->new_first }} {{ $row->new_last }}</td><td>{{ ucfirst($row->mode) }}</td><td>{{ $row->shift_amount }}</td><td>{{ $row->refund_amount }}</td><td>{{ $row->refund_pending }}</td><td>{{ $row->refund_method }} {{ $row->refund_due_date }}</td><td><a href="{{ route('booking.transfer.print',$row->id) }}" target="_blank" rel="noopener">Print</a> @if($row->affidavit_path) @can('update booking') <a href="{{ route('booking.transfer.affidavit',$row->id) }}">Affidavit</a> @endcan @endif</td></tr>
                @empty @endforelse
                </tbody>
            </table></div>
        </div></div>
    </section>
</div>
@endsection

@section('js')
<script src="{{ asset('js/modern-account-directory.js') }}?v=phase11-reports"></script>
@endsection
