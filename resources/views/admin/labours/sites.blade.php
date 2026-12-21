@foreach ($sites as $site)
    @php
        $siteData = $site->toArray();
        if ($site->project_head_subhead_id) {
            $siteData['subhead_accounting_id'] = \App\Models\ProjectHeadSubhead::where('project_id',$site->project_id)->whereKey($site->project_head_subhead_id)->value('subhead_accounting_id') ?? $site->subhead_accounting_id;
        }
    @endphp
    <tr data-id="{{ $site->id }}" data-name="{{ $site->site_name }}" data-address="{{ $site->site_address }}">
        <td>{{ $site->site_code ?: 'Legacy — edit to assign code' }}</td>
        <td>{{ $site->site_name }}</td>
        <td>{{ $site->site_address }}</td>
        <td>{{ ($site->is_active ?? true) ? 'Active' : 'Inactive' }}</td>
        <td>@can('create labour')<button class="icon-btn editSiteBtn"
                title="Edit Site" data-id="{{ $site->id }}"
                siteData="{{ json_encode($siteData) }}"><i class="fa fa-edit"></i></button>@endcan
        </td>
    </tr>
@endforeach
