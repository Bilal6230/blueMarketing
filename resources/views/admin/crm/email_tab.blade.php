<div class="tab-pane" id="crm-email">
    <p class="small text-muted">Private email history. Gmail SMTP is restricted to approved test recipients; array sandbox does not contact customers.</p>
    <div id="crm-email-state" role="status"></div><div id="crm-email-rows"></div>
    <button type="button" id="crm-email-prev" class="btn btn-outline-primary btn-sm">Previous</button>
    <button type="button" id="crm-email-next" class="btn btn-outline-primary btn-sm">Next</button>
    @if(\App\Services\Communication\CrmEmail::enabled() && auth()->user()->can('create calllog'))
    <form id="crm-email-form" class="mt-3" data-ajax="off" enctype="multipart/form-data">
        @csrf
        <p>Recipient: {{ $data->email ?: 'No email configured' }}</p>
        <div class="form-group"><label for="crm-email-subject">Subject</label><input id="crm-email-subject" name="subject" class="form-control" required maxlength="200"></div>
        <div class="form-group"><label for="crm-email-template">Template</label><select id="crm-email-template" name="template" class="form-control"><option value="custom">Custom text</option><option value="follow_up">Follow-up</option></select></div>
        <div class="form-group"><label for="crm-email-body">Message</label><textarea id="crm-email-body" name="body" class="form-control" required maxlength="16000"></textarea></div>
        <div class="form-group"><label for="crm-email-attachments">Attachments (PDF, JPG, PNG; max 3, 512 KiB each, 1 MiB combined)</label><input id="crm-email-attachments" type="file" name="attachments[]" multiple accept=".pdf,.jpg,.jpeg,.png" class="form-control"></div>
        <input type="hidden" name="reply_to"><div id="crm-email-reply"></div>
        <button type="button" id="crm-email-clear" class="btn btn-outline-secondary btn-sm">Clear reply</button>
        <button type="submit" class="btn btn-primary btn-sm">Prepare email</button>
    </form>
    @endif
</div>
