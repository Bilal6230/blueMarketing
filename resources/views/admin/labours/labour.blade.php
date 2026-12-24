@foreach ($labours as $labour)
@php($assignedSiteId = $labour->assignedSite((int)getSelectedTown()))
<tr data-id="{{ $labour->id }}"
    data-name="{{ $labour->name }}"
    data-mobile="{{ $labour->phone }}"
    data-role="{{ $labour->role }}"
    data-rate="{{ $labour->daily_wage }}"
    data-advance="0">

    <td><a href="{{ Route('labour.history', $labour->id) }}" target="_blank">{{ $labour->name ?? '' }}</a></td>
    <td>{{ $labour->phone ?? '' }}</td>
    <td>{{ $labour->role ?? '' }}</td>
    <td>{{ $sites->firstWhere('id',$assignedSiteId)?->site_name ?? 'Unassigned site' }}</td>
    <td class="right">PKR {{ $labour->daily_wage ?? '' }}</td>
    <td class="right">PKR {{ $labour->advance ?? '' }}</td>

    <td class="actions">
        @can('update labour')
        <!-- Edit Labour -->
        <button type="button"
                class="icon-btn editLabourBtn"
                title="Edit Labour"
                data-id="{{ $labour->id }}"
                data-assigned-site="{{ $assignedSiteId }}"
                labourData='@json($labour)'>
            <i class="fa fa-edit"></i>
        </button>

        <!-- Change Rate -->
        <button type="button"
            class="icon-btn changeRateBtn"
            title="Change Rate"
            data-id="{{ $labour->id }}"
            data-name="{{ $labour->name }}"
            data-rate="{{ $labour->daily_wage }}"
            data-last-voucher="{{ $labour->last_voucher_created_at ? \Carbon\Carbon::parse($labour->last_voucher_created_at)->format('Y-m-d') : now()->format('Y-m-d') }}">
            <i class="fa fa-money-bill-wave"></i>
        </button>
        @endcan
    </td>
</tr>
@endforeach

