@php
    $documents = isset($voucher) ? app(\App\Services\Finance\CommissionSupportingDocuments::class)->list($voucher) : [];
@endphp
<div class="form-group mb-3">
    <label for="cvSupportingDocument"><strong>Supporting attachment (optional)</strong></label>
    @if(!isset($voucher) || ($voucher->status==='draft' && !($readOnly??false)))
        <input id="cvSupportingDocument" name="attachment" type="file" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
        <small class="text-muted">PDF, JPG or PNG, up to 10 MB. Existing documents are retained.</small>
    @else
        <small class="text-muted d-block">Posted voucher documents are protected.</small>
    @endif
    @foreach($documents as $document)
        <div class="mt-1"><a href="{{ route('commision.voucher.document',[$voucher->id,$document['id']]) }}" target="_blank" rel="noopener"><i class="fas fa-paperclip"></i> {{ $document['name'] }}</a></div>
    @endforeach
</div>
