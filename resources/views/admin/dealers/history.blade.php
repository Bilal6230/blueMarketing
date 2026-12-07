@extends('admin.layouts.master')
@section('title','Dealer History')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/dealer-history.css') }}?v=2">
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts" style="overflow:auto!important">
<div class="container-fluid bm-history-page">
<div class="d-flex justify-content-end mb-2"><a href="{{ route('dealers.index') }}" class="btn btn-sm btn-outline-primary">Back to Dealers</a></div>
@include('admin.dealers.history-content')
</div>
</div>
@endsection

@push('script')
<script src="{{ asset('js/dealer-history.js') }}?v=1"></script>
<script>$(function(){if($.mountDealerHistory)$.mountDealerHistory($('.bm-history-page'),function(url){window.location.href=url;});});</script>
@endpush
