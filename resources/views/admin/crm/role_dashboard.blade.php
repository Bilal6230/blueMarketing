<details class="mb-2" id="crm-role-dashboard" data-url="{{ route('crm.dashboard.roles',[],false) }}">
<summary class="font-weight-bold">Role dashboard — authorized project workload</summary>
<div class="d-flex align-items-center flex-wrap mt-2 mb-2" style="gap:8px">
<label class="mb-0" for="crm-role-profile">Dashboard</label><select id="crm-role-profile" class="form-control form-control-sm w-auto" disabled></select>
<button type="button" class="btn btn-outline-primary btn-sm" id="crm-role-refresh">Refresh</button>
</div>
<div role="status" class="small text-muted" id="crm-role-status">Open to load role metrics.</div>
<div class="crm-dashboard-metrics" id="crm-role-metrics"></div>
<small class="d-block text-muted">Role metrics reflect authorized records in the selected project, independent of lead table filters. Financial totals remain in the permission-controlled Recovery overview.</small>
</details>
