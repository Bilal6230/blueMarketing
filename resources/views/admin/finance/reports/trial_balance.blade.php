@extends('admin.layouts.master')

@section('content')
<div class="content-wrapper">
    <div class="content-header"><div class="container-fluid"><h1 class="m-0">Trial Balance</h1></div></div>
    <section class="content"><div class="container-fluid">
        <div class="card"><div class="card-body">
            <form id="trialBalanceReportForm" data-report-project="{{ getSelectedTown() }}" method="GET" action="{{ route('finance.reports.trial_balance.show') }}" class="row align-items-end" novalidate data-ajax="off" data-report-form>
                <div class="col-md-3"><label>From</label><input type="date" name="from" value="{{ $from }}" class="form-control" required></div>
                <div class="col-md-3"><label>To</label><input type="date" name="to" value="{{ $to }}" class="form-control" required></div>
                <div class="col-md-2"><button class="btn btn-primary btn-block" type="submit">Show</button></div>
            </form>
        </div></div>
    </div></section>
</div>
@endsection

@section('js')
<script>
$(function(){
 $(document).on('submit.blueReportForm','[data-report-form]',function(e){
  var $form=$(this);
  if(!$.blueUiFeedback.validate($form)){e.preventDefault();e.stopImmediatePropagation();return;}
  var from=$form.find('[name=from]').val(),to=$form.find('[name=to]').val();
  if(from&&to&&from>to){e.preventDefault();e.stopImmediatePropagation();$.blueValidationFeedback.showFields([{field:$form.find('[name=to]'),message:'End date cannot be before start date.'}]);$.blueUiFeedback.notify('error','Check the date range.','Validation failed');}
 });
});
</script>
@endsection
