{{-- Navigation tabs share a canonical workspace URL and preserve native server-side permissions. --}}
@push('style')
@if(request()->header('X-Booking-Workspace') !== 'fragment')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/modern-user-directory.css') }}?v=2">
@endif
<style data-plot-workspace-style>
.bm-booking-heading{display:flex;align-items:center;gap:18px;flex-wrap:wrap}.bm-booking-heading h1{white-space:nowrap}.bm-booking-workspace-tabs [aria-busy=true]{opacity:.65}
.bm-booking-workspace-tabs{flex:0 0 auto;margin:0;border-bottom:0;display:flex;flex-wrap:wrap;gap:4px}
.bm-booking-workspace-tabs .nav-link{font-weight:650;font-size:13px;color:#45617e;padding:7px 13px;border:1px solid transparent;border-radius:7px}
.bm-booking-workspace-tabs .nav-link.active{color:#17477d;background:#fff;border-color:#c4d2e3;box-shadow:inset 0 2px 0 #2563eb}
.bm-booking-workspace-tabs .nav-link:focus-visible{outline:2px solid #2563eb;outline-offset:-3px}
</style>
@endpush
<nav aria-label="Plot Management" class="bm-booking-workspace-tabs nav nav-tabs">
    @can('read booking proposal')
    <a class="nav-link {{ $activeBookingTab==='proposal'?'active':'' }}" href="{{ route('booking.workspace',['tab'=>'proposal']) }}" @if($activeBookingTab==='proposal') aria-current="page" @endif>Proposal</a>
    @endcan
    @if(config('booking.lifecycle_enabled',false))
    @can('read booking')
    <a class="nav-link {{ $activeBookingTab==='draft'?'active':'' }}" href="{{ route('booking.workspace',['tab'=>'draft']) }}" @if($activeBookingTab==='draft') aria-current="page" @endif>Draft Booking</a>
    @endcan
    @endif
    @can('read booking')
    <a class="nav-link {{ $activeBookingTab==='sale'?'active':'' }}" href="{{ route('booking.workspace',['tab'=>'sale']) }}" @if($activeBookingTab==='sale') aria-current="page" @endif>Plot Sale</a>
    @endcan
</nav>
