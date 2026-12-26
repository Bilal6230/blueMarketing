<div class="tab-pane bm-profile-directory {{ ($serviceIntegrationTabActive ?? false) ? 'active' : '' }}" id="service-integrations" data-settings-direct="1">
    <div class="d-flex align-items-center justify-content-between mb-2">
        <h4 class="settings-section-title mb-0">Service Integrations</h4>
        <button id="si-add" type="button" class="btn btn-success btn-sm" disabled><i class="fas fa-plus"></i> Add</button>
    </div>
    <p class="text-muted small">Installation-wide provider settings. Database values override environment defaults. Existing delivery approvals remain unchanged.</p>
    <div id="service-integration-status" role="status" class="small text-muted"></div>
    <div class="table-responsive bm-account-table-wrap">
        <table id="si-table" class="table table-bordered bm-account-table mb-0">
            <thead><tr><th>#</th><th>Service</th><th>Provider / Account</th><th>Source</th><th>Status</th><th>Last Tested</th><th>Action</th></tr></thead>
            <tbody>@include('admin.partials.table-skeleton-rows',['columnWidths'=>[30,85,75,55,65,70,45],'rowCount'=>6])</tbody>
        </table>
    </div>
</div>
