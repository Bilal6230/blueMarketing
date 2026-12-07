<div class="bm-history-footer bm-account-footer" data-total="{{ $pager->total() }}" data-page="{{ $pager->currentPage() }}" data-size="{{ $pager->perPage() }}">
<div class="bm-account-footer-left">
<small class="text-muted bm-history-summary">Showing {{ $pager->firstItem()??0 }}–{{ $pager->lastItem()??0 }} of {{ $pager->total() }} records</small>
<select class="bm-history-size" aria-label="Rows per page">@foreach([10,25,50,100] as $length)<option value="{{ $length }}" @selected($size===$length)>{{ $length }}</option>@endforeach</select>
<a class="btn btn-outline-secondary btn-sm dealer-history-reset" href="{{ route('dealers.history',[$record->id,'tab'=>$historyTab]) }}">Reset filters</a>
</div>
<div class="bm-account-pages bm-history-pages">{{ $pager->links('pagination::bootstrap-4') }}</div>
</div>
