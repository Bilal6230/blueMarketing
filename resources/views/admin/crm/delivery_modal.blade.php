@if(!empty($agencyProject['project']) && \App\Support\Crm\DeliveryKanban::mayMove($user,$data))
@php($delivery=$agencyProject['project'])
<div class="modal fade" id="crm-delivery-modal" tabindex="-1" aria-labelledby="crm-delivery-title"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content">
<form id="crm-delivery-form" action="{{ route('crm.delivery.move',$data->id) }}" method="POST" data-ajax="off" novalidate>@csrf
<div class="modal-header"><h5 class="modal-title" id="crm-delivery-title">Move delivery stage</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
<div class="modal-body">
<input type="hidden" name="from" value="{{ $delivery->status }}"><input type="hidden" name="version" value="{{ $delivery->updated_at }}"><input type="hidden" name="request_key" value="{{ (string)\Illuminate\Support\Str::uuid() }}">
<div class="form-group"><label>Next stage</label><select name="stage" class="form-control" required><option value="">Select stage</option>@foreach(\App\Support\Crm\DeliveryKanban::STAGES as $code=>$label)@if(\App\Support\Crm\DeliveryKanban::allowed($delivery->status,$code) && (!in_array($code,['approval','completed'],true)||app(\App\Support\Crm\SalesPipeline::class)->mayApprove($user,(int)$data->project_id)))<option value="{{ $code }}">{{ $label }}</option>@endif @endforeach</select></div>
<div class="form-group"><label>Delivery deadline (optional)</label><input type="date" name="due_date" min="{{ $delivery->start_date }}" value="{{ $delivery->due_date }}" class="form-control"></div>
<div class="form-group"><label>Reason / review notes</label><textarea name="reason" class="form-control" required maxlength="1000" rows="3"></textarea></div>
</div><div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
</form></div></div></div>
@endif
