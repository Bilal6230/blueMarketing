@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<style>
/* Bound each flex ancestor so only the table wrapper scrolls. */
#bm-notification-center{box-sizing:border-box!important;min-height:0!important;height:calc(100dvh - 110px)!important;max-height:calc(100dvh - 110px)!important}
@media(max-width:767px){#bm-notification-center{height:calc(100dvh - 100px)!important;max-height:calc(100dvh - 100px)!important}}
#bm-notification-center > .content,#bm-notification-center > .content > .container-fluid,#bm-notification-center > .content > .container-fluid > .row,#bm-notification-center > .content > .container-fluid > .row > .col-12{display:flex!important;flex:1 1 0%!important;min-height:0!important;max-height:100%!important;overflow:hidden!important}
#bm-notification-center > .content > .container-fluid > .row > .col-12{flex-direction:column!important}
#bm-notification-center .bm-account-card{flex:1 1 0%!important;min-height:0!important;max-height:100%!important;overflow:hidden!important}
#bm-notification-center .bm-account-card > .bm-account-table-wrap{display:block!important;flex:1 1 0%!important;height:0!important;min-height:0!important;max-height:none!important;overflow-y:auto!important;overflow-x:auto!important;scrollbar-gutter:stable}
#bm-notification-center .bm-account-card > .bm-account-footer{flex:0 0 auto!important;margin-top:0!important}

#bm-notification-center .bm-account-table th{position:sticky;top:0;z-index:3}
#bm-notification-center .bm-account-table td{white-space:normal;overflow-wrap:anywhere}
#bm-notification-center .bm-account-table td:nth-child(2){min-width:220px;max-width:540px}
#bm-notification-center .bm-notification-unread td{background:#eaf3ff}
#bm-notification-center .bm-center-heading-filter{float:right;border:0;background:transparent;color:#345a85}
#bm-notification-center .bm-account-footer{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;padding:8px}
#bm-notification-center .bm-account-footer-left,#bm-notification-center .bm-account-pages{display:flex;align-items:center;gap:6px}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts" id="bm-notification-center" data-list="{{ route('notifications.index',[],false) }}" data-all="{{ route('notifications.read-all',[],false) }}">
 <div class="content-header"><div class="container-fluid"><div class="d-flex align-items-center justify-content-between flex-wrap">
  <div><h1 class="m-0">Notification Center</h1><small class="text-muted" data-center-count>Loading notifications…</small></div>
  <button type="button" class="btn btn-outline-primary btn-sm" data-center-all>Mark all as read</button>
 </div></div></div>
 <section class="content"><div class="container-fluid"><div class="row"><div class="col-12">
  <div class="card bm-account-card"><div class="bm-account-table-wrap">
   <table class="bm-account-table"><thead><tr>
    <th data-center-filter="date">Latest Activity</th><th data-center-filter="search">Notification</th><th data-center-filter="modules">Module</th><th data-center-filter="priorities">Priority</th><th data-center-filter="statuses">Status</th><th>Actions</th>
   </tr></thead><tbody data-center-rows>
    @include('admin.partials.table-skeleton-rows',['columnWidths'=>[70,90,65,50,50,55],'rowCount'=>8])
   </tbody></table>
  </div><div class="bm-account-footer"><div class="bm-account-footer-left"><small data-center-summary></small><select aria-label="Rows per page" data-center-size><option>10</option><option selected>25</option><option>50</option><option>100</option></select><button type="button" class="btn btn-outline-secondary btn-sm" data-center-reset>Reset filters</button></div><nav class="bm-account-pages" data-center-pages aria-label="Notification pages"></nav></div></div>
 </div></div></div></section>
</div>
@endsection
@push('script')
<script src="{{ asset('js/bm-notification-center.js') }}?v=1"></script>
@endpush
