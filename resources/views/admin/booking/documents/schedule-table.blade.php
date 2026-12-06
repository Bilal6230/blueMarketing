<table class="schedule-table"><thead><tr><th style="width:9%">#</th><th>Payment</th><th style="width:24%">Due date</th><th style="width:24%">Amount</th></tr></thead><tbody>
@forelse($chunk as $row)
<tr><td>{{ $start+$loop->iteration }}</td><td>{{ $row['name'] }} {{ $row['details']??'' }}</td><td>{{ $row['date'] }}</td><td class="money">{{ number_format((float)$row['amount'],2) }}</td></tr>
@empty
<tr><td colspan="4">No recorded schedule.</td></tr>
@endforelse
</tbody></table>