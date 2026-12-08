{{-- Server-rendered counterpart of blueTableSkeleton.rows: one placeholder per table cell. --}}
@for($skeletonRow = 0; $skeletonRow < ($rowCount ?? 10); $skeletonRow++)
<tr class="bm-skeleton-row bm-skeleton-neutral bm-cell-skeleton-row" aria-hidden="true">
    @foreach($columnWidths as $skeletonColumn => $skeletonWidth)
    <td><span class="bm-skeleton-bar bm-cell-skeleton" style="width:{{ max(22, min(95, $skeletonWidth - (($skeletonRow + $skeletonColumn) % 3) * 10)) }}%"></span></td>
    @endforeach
</tr>
@endfor
