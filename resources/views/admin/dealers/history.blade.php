@extends('admin.layouts.master')
@section('title','Dealer History')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<link rel="stylesheet" href="{{ asset('css/dealer-history.css') }}?v=2">
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts" style="overflow:hidden!important">
<div class="container-fluid bm-history-page">
<div class="d-flex justify-content-end mb-2">@if(auth()->user()->can('read booking') && auth()->user()->can('view booking report') && auth()->user()->can('read dealer') && auth()->user()->can('read accounting'))<a href="{{ route('booking.dealer-wise-report') }}" class="btn btn-sm btn-outline-primary mr-2">Back to Report</a>@endif<a href="{{ route('dealers.index') }}" class="btn btn-sm btn-outline-primary">Back to Dealers</a></div>
@include('admin.dealers.history-content')
</div>
</div>
@endsection

@push('script')
<script src="{{ asset('js/dealer-history.js') }}?v=1"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
$(function(){
 const $root=$('.bm-history-page');let request=null,sequence=0;
 function mount(){if($.mountDealerHistory)$.mountDealerHistory($root,load);}
 function load(url,push=true){
  const current=++sequence;
  if(request)request.abort();
  const cleanup=$root.data('dealerHistoryCleanup');if(cleanup){cleanup();$root.removeData('dealerHistoryCleanup');}
  const $workspace=$root.find('.bm-history-workspace');
  $workspace.attr('aria-busy','true');
  $root.find('.history-loading,.history-load-error').remove();
  const $loading=$('<div>',{class:'history-loading px-2 py-1',role:'status',text:'Loading history…'});
  for(let i=0;i<3;i++)$loading.append($('<span>',{class:'bm-cell-skeleton d-block mb-1'}));
  $workspace.find('.bm-history-panel').prepend($loading);
  request=$.ajax({url:url,dataType:'html',headers:{'X-Requested-With':'XMLHttpRequest',Accept:'text/html'}})
   .done(function(html){
    if(current!==sequence)return;
    const $next=$('<div>').append($.parseHTML(html,document,false)).children('.bm-history-workspace');
    if($next.length!==1){failure();return;}
    $workspace.replaceWith($next);
    if(push&&window.location.href!==new URL(url,window.location.href).href)history.pushState(null,'',url);
    mount();
   }).fail(function(xhr,status){if(current===sequence&&status!=='abort')failure();})
   .always(function(){if(current===sequence){request=null;$root.find('.history-loading').remove();$root.find('.bm-history-workspace').removeAttr('aria-busy');}});
  function failure(){
   $workspace.find('.bm-history-panel').prepend($('<div>',{class:'alert alert-danger history-load-error',text:'Unable to load history. Please retry.'}));
   mount();
   if(window.Swal)Swal.fire({icon:'error',title:'Unable to load dealer history',text:'Please retry.'});
  }
 }
 $root.on('click','.bm-history-tab,.pagination a,.dealer-history-reset',function(e){
  if(e.ctrlKey||e.metaKey||e.shiftKey||e.altKey)return;
  e.preventDefault();load(this.href);
 });
 $root.on('submit','.dealer-history-filter',function(e){e.preventDefault();load(this.action+'?'+$(this).serialize());});
 $(window).on('popstate.dealerHistory',function(){load(window.location.href,false);});
 mount();
});
</script>
@endpush
