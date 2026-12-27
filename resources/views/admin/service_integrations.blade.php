@push('style')
<style>
.si-unified-content{min-height:0}
.si-unified-content .si-config-form{display:flex;flex-direction:column;min-height:0;flex:1 1 auto;overflow:hidden;margin:0}
.si-unified-content .si-config-form[hidden],.si-unified-content .si-ai-tabs[hidden]{display:none!important}
.si-unified-content .si-config-form .modal-body{overflow:auto;min-height:0}
.si-unified-content .si-ai-tabs{flex:0 0 auto}
</style>
@endpush
<div class="tab-pane bm-profile-directory {{ ($serviceIntegrationTabActive ?? false) ? 'active' : '' }}" id="service-integrations" data-assistant-name="{{ app(\App\Services\Assistant\AssistantSettings::class)->displayName() }}" data-settings-direct="1" data-open-ai="{{ ($erpAssistantTabActive ?? false) ? '1' : '0' }}">
    <div class="d-flex align-items-center justify-content-between mb-2">
        <h4 class="settings-section-title mb-0">Service Integrations</h4>
        <button id="si-add" type="button" class="btn btn-success btn-sm" disabled><i class="fas fa-plus"></i> Add</button>
    </div>
    <p class="text-muted small">Installation-wide provider settings. Database values override environment defaults. AI Integration contains independent <span data-assistant-summary-name>{{ app(\App\Services\Assistant\AssistantSettings::class)->displayName() }}</span> Assistant and CRM Monitoring profiles. Existing approvals remain unchanged.</p>
    <div id="service-integration-status" role="status" class="small text-muted"></div>
    <div class="table-responsive bm-account-table-wrap">
        <table id="si-table" class="table table-bordered bm-account-table mb-0">
            <thead><tr><th>#</th><th>Service</th><th>Provider / Account</th><th>Source</th><th>Status</th><th>Last Tested</th><th>Action</th></tr></thead>
            <tbody>@include('admin.partials.table-skeleton-rows',['columnWidths'=>[30,85,75,55,65,70,45],'rowCount'=>6])</tbody>
        </table>
    </div>
    @include('admin.settings.erp-assistant')
</div>
