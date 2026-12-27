@extends('admin.layouts.master')
@section('title','Cancellation Notice')
@section('content')
<div class="content-wrapper">
 <section class="content-header"><h1>Cancellation Notice</h1></section>
 <section class="content"><div class="container-fluid"><div class="card">
 <div class="card-header"><strong>Recorded cancellation — Booking {{ $booking->id }}</strong><a class="btn btn-sm btn-outline-primary float-right" href="{{ route('correspondence.notices.register') }}">Notice Register</a></div>
 <div class="card-body" style="max-height:calc(100vh - 220px);overflow:auto">
 <p>Plot {{ $booking->plot_no }} · {{ $booking->customer_name }} · recorded {{ substr($booking->cancel_posted_at,0,10) }}</p>
 <a class="btn btn-sm btn-{{ $language==='en'?'primary':'outline-primary' }}" href="{{ route('correspondence.notices.cancellation',['booking'=>$booking->id,'language'=>'en']) }}">English</a>
 <a class="btn btn-sm btn-{{ $language==='ur'?'primary':'outline-primary' }}" href="{{ route('correspondence.notices.cancellation',['booking'=>$booking->id,'language'=>'ur']) }}">Urdu</a>
 <iframe sandbox title="Cancellation Notice preview" style="width:100%;height:340px;border:1px solid #b9cbe1;margin-top:10px" srcdoc="{{ $html }}"></iframe>
 <small class="text-muted">This notice records an existing cancellation. It does not cancel, refund or post a voucher.</small>
 <form id="cancellationNoticeGenerate" class="mt-3" data-url="{{ route('correspondence.notices.generateCancellation',$booking->id) }}" data-register="{{ route('correspondence.notices.register') }}">
 <input type="hidden" name="language" value="{{ $language }}">@csrf
 <button type="submit" class="btn btn-primary">Confirm and generate notice</button>
 </form>
 </div></div></div></section>
</div>
@endsection
@push('script')
<script>
$(function(){
 $('#cancellationNoticeGenerate').on('submit',async function(ev){
 ev.preventDefault();const f=$(this),b=f.find('button');if(b.prop('disabled'))return;
 b.prop('disabled',true);
 try{
  if(!await $.blueUiFeedback.confirm({title:'Generate cancellation notice?',text:'The preview will be recorded for this cancelled booking, not sent to the customer.',confirmText:'Generate'}))return;
  await $.ajax({type:'POST',url:f.data('url'),dataType:'json',data:{...Object.fromEntries(new FormData(this)),confirmed:'yes'}});
  await $.blueUiFeedback.outcome('success','Cancellation notice generated.');location.assign(f.data('register'));
 }catch(e){await $.blueUiFeedback.failure(f,e,'Unable to generate cancellation notice.');}finally{b.prop('disabled',false);}
 });
});
</script>
@endpush
