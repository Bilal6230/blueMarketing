@foreach($rows as $row)
<tr>
<td>{{ $row['id'] }}</td><td>{{ $row['name'] }}</td><td>{{ $row['phone'] }}</td><td>{{ $row['email'] }}</td>
<td>{{ $row['business'] }}</td><td>{{ $row['source'] }}</td><td>{{ $row['city'] }}</td>
<td class="blue-actions-cell"><button type="button" class="btn btn-outline-primary btn-sm crm-profile-open"
 data-blue-action-label="Customer 360" data-blue-action-type="view" data-id="{{ $row['id'] }}">View Profile</button></td>
</tr>
@endforeach
