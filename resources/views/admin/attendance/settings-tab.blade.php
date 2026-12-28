@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}?v=2">
@endpush
<div class="tab-pane settings-fill-tab {{ $attendanceTabActive ? 'active' : '' }}" id="attendance-machine">
@if(!$attendanceTablesAvailable)
    <div class="alert alert-warning">Attendance device tables are not installed. Contact your administrator.</div>
@elseif(!$canManageAttendanceDevice || !auth()->user()->can('update setting'))
    <div class="alert alert-info">Attendance devices can be managed by an authorized project administrator.</div>
@elseif(!$attendanceProjectId)
    <div class="alert alert-info">Select a project to configure attendance devices.</div>
@else
<style>
#attendance-machine .as-toolbar{display:flex;align-items:center;justify-content:space-between;gap:10px;margin-bottom:12px;flex-wrap:wrap}
#attendance-machine .as-toolbar-actions{display:flex;align-items:center;justify-content:flex-end;flex-wrap:wrap;gap:8px}
#attendance-machine .as-toolbar-actions .btn{white-space:nowrap}
#attendance-machine .as-diagnostics-label{font-size:12px;font-weight:700;color:#335875;white-space:nowrap}
#attendance-machine .as-toolbar-device{margin:0;font-size:12px;font-weight:700;color:#325571;display:flex;align-items:center;gap:6px}
#attendance-machine .as-toolbar-device select{width:175px;height:33px;font-size:13px;margin:0}
#as-mapping-modal .modal-content{border-radius:12px;overflow:hidden}
#as-cloud-push-modal .modal-content{border-radius:12px;overflow:hidden}
#as-cloud-push-modal .modal-header{background:#f3f8fd;border-bottom:1px solid #bfd0de}
#as-cloud-push-modal .modal-body{min-height:0;overflow-y:auto}
#as-cloud-push-modal .as-user-preview{max-height:290px;overflow:auto;border:1px solid #bdd0e2;border-radius:7px}
#as-cloud-push-modal .as-user-preview table{width:100%;font-size:13px;margin:0}
#as-cloud-push-modal .as-user-preview th{position:sticky;top:0;background:#eaf2fa;z-index:2}
#as-cloud-push-modal .as-user-preview td,#as-cloud-push-modal .as-user-preview th{padding:8px;border-bottom:1px solid #dae3ec}
#as-cloud-push-modal input[readonly]{font-size:13px}
#as-cloud-push-modal .as-cloud-tabs .nav-link{border:0;border-bottom:2px solid transparent;border-radius:0;color:#345672;font-weight:700;font-size:13px;padding:10px 15px;background:transparent}
#as-cloud-push-modal .as-cloud-tabs .nav-link.active{color:#1463bd;border-bottom-color:#1976d2}
#as-cloud-push-modal .as-cloud-tab-pane{min-height:265px}
#as-cloud-push-modal .as-user-preview{max-height:330px;overflow:auto}
#as-cloud-push-modal .as-user-preview th{position:sticky;top:0;z-index:3;background:#eaf2fa}
#as-cloud-push-modal .as-user-preview tbody tr:nth-child(even){background:#f4f8fc}
#as-cloud-push-modal .as-cloud-user-name{min-width:175px;width:100%;max-width:320px}

@media(max-width:768px){#as-cloud-push-modal .modal-dialog{margin:10px}#as-cloud-push-modal .modal-content{max-height:calc(100vh - 20px)}}
#as-mapping-modal .modal-header{background:#f3f8fd;border-bottom:1px solid #bfd0de}
#as-mapping-modal .as-mapping-grid input,#as-mapping-modal .as-mapping-grid select{font-size:14px;min-height:38px}
@media(max-width:600px){#as-mapping-modal .as-mapping-grid{grid-template-columns:1fr}}

@media(max-width:900px){#attendance-machine .as-toolbar-actions{justify-content:flex-start}}

#attendance-machine .as-syncbar{display:flex;flex-wrap:wrap;align-items:end;gap:9px;padding:10px 12px;margin-bottom:10px;background:#f4f8fc;border:1px solid #bed2e3;border-radius:8px}
#attendance-machine .as-syncbar label{display:block;font-weight:650;font-size:12px;margin:0 0 3px}
#attendance-machine .as-syncbar input{max-width:175px}
#attendance-machine .as-user-preview{max-height:260px;overflow:auto;border:1px solid #bdd0e2;border-radius:7px;margin-bottom:10px;background:white}
#attendance-machine .as-user-preview table{width:100%;font-size:13px;margin:0}
#attendance-machine .as-user-preview th{position:sticky;top:0;background:#eaf2fa;z-index:2}
#attendance-machine .as-user-preview th,#attendance-machine .as-user-preview td{padding:8px;border-bottom:1px solid #dae3ec}
#attendance-machine .as-sync-output{max-height:130px;overflow:auto;white-space:pre-wrap;background:#fff;border:1px solid #c9d5e1;border-radius:6px;padding:9px;font-size:12px;margin:0 0 10px}
#attendance-machine .as-syncbar .btn{min-height:35px}
#attendance-machine .as-toolbar h4{font-size:19px;font-weight:700;color:#204d78;margin:0}
#attendance-machine{height:100%;min-height:0;overflow:hidden}
#attendance-machine #as-workspace{height:100%;min-height:0;display:flex;flex-direction:column}
#attendance-machine .as-layout{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(0,1fr);gap:14px;flex:1;min-height:0}
#attendance-machine .as-card{border:1.5px solid #a9bfd2;border-top:3px solid #2082d7;border-radius:9px;background:#fff;min-width:0;min-height:0;overflow:hidden;display:flex;flex-direction:column}
#attendance-machine .as-card-head{background:#f4f8fc;border-bottom:1px solid #c2d3e2;padding:10px 12px;display:flex;justify-content:space-between;align-items:center}
#attendance-machine .as-card-head h5{font-size:15px;font-weight:700;color:#174c7b;margin:0}
#attendance-machine .as-card-body{padding:12px;display:flex;flex-direction:column;min-height:0;flex:1}
#attendance-machine .as-table-scroll{flex:1;min-height:0;overflow:auto;overscroll-behavior:contain}
#attendance-machine .as-table{width:100%;font-size:14px;margin:0}
#attendance-machine .as-table th{position:sticky;top:0;z-index:1;background:#eaf2f9;border-bottom:2px solid #9abbd5;white-space:nowrap}
#attendance-machine .as-table td,#attendance-machine .as-table th{padding:9px 8px;vertical-align:middle}
#attendance-machine .as-table tbody tr:nth-child(even){background:#f1f6fa}
#attendance-machine .as-table tbody tr:hover{background:#e6f2fb}
#attendance-machine .as-actions{display:flex;gap:5px;flex-wrap:wrap}
#attendance-machine .as-actions .btn{min-height:32px;padding:5px 9px;border-width:1.5px;font-weight:650}
#attendance-machine .as-actions .btn i{margin-right:4px}
#attendance-machine .as-filters{display:flex;align-items:center;gap:8px;flex-wrap:wrap;padding:9px 10px;background:#f8fbfe;border-bottom:1px solid #bed0df}
#attendance-machine .as-search-wrap{position:relative;flex:1;min-width:145px}
#attendance-machine .as-search-wrap i{position:absolute;left:11px;top:11px;color:#6b829a}
#attendance-machine .as-filters .as-search{padding-left:31px!important;min-height:35px;height:35px}
#attendance-machine .as-filters select{width:auto;min-width:125px;max-width:175px;height:35px;min-height:35px}
#attendance-machine .as-filter-count{font-size:12px;color:#526e87;white-space:nowrap}
#attendance-machine .as-table td,#attendance-machine .as-table th{border-color:#bacbd9}
#attendance-machine .as-no-results{display:none}
#attendance-machine .as-no-results.is-visible{display:table-row}
#attendance-machine .bm-modern-export-toolbar{display:flex;align-items:center;gap:6px;flex-wrap:wrap;min-height:46px;padding:7px 9px;border-bottom:1.5px solid #aebfd3;background:#f8fbfe}
#attendance-machine .bm-modern-export-btn{padding:5px 9px;border:1px solid #b9cbe0;border-radius:5px;background:#fff;color:#174879;font-size:12px;font-weight:650;cursor:pointer}
#attendance-machine .bm-modern-export-btn:hover{background:#e9f3ff;border-color:#347edb}
#attendance-machine .bm-modern-column-menu{position:relative}
#attendance-machine .bm-modern-column-options{position:absolute;left:0;top:100%;z-index:25;min-width:190px;padding:10px;background:white;border:1px solid #bccddf;box-shadow:0 8px 22px #203a5428}
#attendance-machine .bm-modern-column-option{display:flex;align-items:center;gap:7px;margin:4px 0}
#attendance-machine .bm-account-col{float:right;background:transparent;border:0;border-radius:5px;color:#4e6a8b;padding:3px 7px;cursor:pointer}
#attendance-machine .bm-account-col:hover,#attendance-machine .bm-account-col.is-filtered{background:#d6e8fc;color:#185fc1}
#attendance-machine .bm-account-footer{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap;min-height:45px;padding:7px 10px;border-top:1.5px solid #becfe0;background:white;flex:none}
#attendance-machine .bm-account-footer-left{display:flex;align-items:center;gap:8px}
#attendance-machine .bm-account-footer select{height:29px;border:1px solid #becfe0;border-radius:5px;font-size:12px}
#attendance-machine .as-directory-footer .dv-page-btn{margin-left:3px}
#attendance-machine .blue-actions-cell{text-align:center;min-width:58px}
#attendance-machine .blue-actions-source{display:none!important}
#attendance-machine .as-card .bm-account-table thead th{background:#eaf2fa;border-bottom:2px solid #2563eb}
#attendance-machine .as-card .bm-account-table tbody tr:nth-child(even){background:#eaf1f8}
#attendance-machine .as-card .bm-account-table tbody tr:nth-child(odd){background:#fff}
#attendance-machine .as-note{font-size:12px;color:#65798b}
#as-mapping-modal .as-mapping-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;align-items:end}
#as-mapping-modal label,#as-device-modal label{font-weight:650;font-size:14px;display:block;margin-bottom:5px}
#as-mapping-modal .as-input-error,#as-device-modal .as-input-error{color:#b42318;font-size:12px}
#attendance-machine .as-table-empty{text-align:center;color:#698197;padding:22px!important}
#attendance-machine .as-busy{opacity:.65;pointer-events:none}
#as-device-modal .modal-content{border-radius:12px;overflow:hidden}
#as-device-modal .modal-header{background:#f3f8fd;border-bottom:1px solid #bfd0de}
#as-device-modal .as-form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:12px 16px}
#as-device-modal .as-form-wide{grid-column:1/-1}
#as-device-modal .as-form-grid input,#as-device-modal .as-form-grid select{width:100%;font-size:14px}
#as-device-modal .as-readonly-note{font-size:12px;color:#697c90}
@media(max-width:1100px){#attendance-machine{height:auto;overflow:visible}#attendance-machine #as-workspace{height:auto}#attendance-machine .as-layout{grid-template-columns:1fr;min-height:0}#attendance-machine .as-card{min-height:300px}#attendance-machine .as-table-scroll{min-height:140px;max-height:400px}}
@media(max-width:650px){#as-mapping-modal .as-mapping-grid,#as-device-modal .as-form-grid{grid-template-columns:1fr}#as-device-modal .as-form-wide{grid-column:auto}}
</style>
<div id="as-workspace"
    data-device-url="{{ route('attendance.device.settings',['device'=>987654321]) }}"
    data-delete-url="{{ route('attendance.device.delete',['device'=>987654321]) }}"
    data-mapping-delete-url="{{ route('attendance.mapping.delete',['mapping'=>987654321]) }}"
    data-sync-url="{{ route('attendance.device.sync',['device'=>987654321]) }}"
    data-test-url="{{ route('attendance.device.test',['device'=>987654321]) }}"
    data-users-url="{{ route('attendance.device.users',['device'=>987654321]) }}"
    data-staff-import-url="{{ route('attendance.device.staff-import',['device'=>987654321]) }}"
    data-preview-url="{{ route('attendance.device.preview',['device'=>987654321]) }}"
    data-push-register-url="{{ route('attendance.device.push-register',['device'=>987654321]) }}"
    data-push-status-url="{{ route('attendance.device.push-status',['device'=>987654321]) }}"
    data-cloud-users-url="{{ route('attendance.device.cloud-users',['device'=>987654321]) }}"
    data-cloud-create-staff-url="{{ route('attendance.device.cloud-create-staff',['device'=>987654321]) }}"
    data-cloud-preview-url="{{ route('attendance.device.cloud-preview',['device'=>987654321]) }}"
    data-cloud-backfill-url="{{ route('attendance.device.cloud-backfill',['device'=>987654321]) }}"
    data-cloud-auto-import-url="{{ route('attendance.device.cloud-auto-import',['device'=>987654321]) }}">
    <div class="as-toolbar">
        <div><h4>Attendance Machine</h4><small class="text-muted">Manage devices and employee mappings for the selected project</small></div>
        <div class="as-toolbar-actions">
            <label class="as-toolbar-device" for="as-map-device">Select Device
                <select id="as-map-device" class="form-control form-control-sm" aria-label="Select attendance device">
                    <option value="">Select saved device</option>
                    @foreach($attendanceDevices as $item)
                        <option value="{{ $item->id }}">{{ $item->name }}</option>
                    @endforeach
                </select>
            </label>
            @unless(app()->environment('local'))
            <button type="button" class="btn btn-outline-primary btn-sm" id="as-cloud-push" disabled><i class="fas fa-cloud-upload-alt mr-1"></i> Cloud Push Setup</button>
            @endunless
            <button type="button" class="btn btn-outline-success btn-sm" id="as-new-mapping" disabled><i class="fas fa-user-plus mr-1"></i> Map Employee</button>
            @if(app()->environment('local'))
                <span class="as-diagnostics-label" title="Select device in Employee ID Mapping first">Local Device Diagnostics</span>
                <button type="button" id="as-fetch-users" class="btn btn-outline-primary btn-sm" disabled><i class="fas fa-users mr-1"></i> Fetch Machine Employees</button>
                <button type="button" id="as-test-device" class="btn btn-outline-info btn-sm" disabled><i class="fas fa-plug mr-1"></i> Test Connection</button>
            @endif
            <button type="button" class="btn btn-primary" id="as-new-device"><i class="fas fa-plus mr-1"></i> Add Device</button>
        </div>
    </div>
    <div class="as-layout">
        <section class="as-card settings-fill-card">
            <header class="as-card-head"><h5>Device Configuration</h5><small id="as-device-count" class="text-muted">{{ $attendanceDevices->count() }} devices</small></header>
            <div class="as-filters d-none" aria-label="Device table filters">
                <div class="as-search-wrap"><i class="fas fa-search" aria-hidden="true"></i><input type="search" class="form-control as-search" id="as-device-search" placeholder="Search devices..." aria-label="Search devices"></div>
                <select class="form-control" id="as-connection-filter" aria-label="Filter by connection"><option value="">All connections</option><option value="network">Network</option><option value="cloud">Cloud</option><option value="webhook">Webhook</option><option value="sdk">SDK</option><option value="other">Other</option></select>
                <span class="as-filter-count" id="as-device-visible-count"></span>
            </div>
            <div class="as-table-scroll settings-fill-scroll bm-account-table-wrap">
                <table id="as-device-table" class="table table-bordered as-table bm-account-table">
                    <thead><tr><th>Device</th><th>Connection</th><th>Status</th><th>Actions</th></tr></thead>
                    <tbody id="as-device-rows">
                    @forelse($attendanceDevices as $item)
                        <tr data-id="{{ $item->id }}">
                            <td><strong class="as-device-name">{{ $item->name }}</strong><div class="as-note">{{ $item->vendor }} {{ $item->model }}</div></td>
                            <td><span class="as-device-connection">{{ ucfirst($item->connection_type) }}</span><div class="as-note as-device-host">{{ $item->host ?: 'Not provided' }}</div></td>
                            <td><div><small class="text-muted">Local:</small> <span class="badge {{ $item->enabled ? 'badge-success' : 'badge-warning' }}">{{ $item->enabled ? 'Verified' : 'Not verified' }}</span></div>
                                <div class="mt-1"><small class="text-muted">Cloud:</small>
                                @if($item->push_last_seen_at)
                                    <span class="badge badge-success" title="Last event: {{ $item->push_last_seen_at }}">Receiving</span>
                                @elseif($item->push_token_hash)
                                    <span class="badge badge-info">Registered / waiting</span>
                                @else
                                    <span class="badge badge-secondary">Not configured</span>
                                @endif</div></td>
                            <td class="blue-actions-cell"><div class="as-actions">
                                <button type="button" class="btn btn-sm btn-outline-primary as-edit-device" data-id="{{ $item->id }}" aria-label="Edit device"><i class="fas fa-pen" aria-hidden="true"></i>Edit</button>
                                <button type="button" class="btn btn-sm btn-outline-info as-select-device" data-id="{{ $item->id }}"><i class="fas fa-users" aria-hidden="true"></i>Map IDs</button>
                                <button type="button" class="btn btn-sm btn-outline-danger as-delete-device" data-id="{{ $item->id }}"><i class="fas fa-trash-alt" aria-hidden="true"></i>Delete</button>
                            </div></td>
                        </tr>
                    @empty
                        <tr class="as-empty-device"><td colspan="4" class="as-table-empty">No devices configured. Click Add Device to begin.</td></tr>
                    @endforelse
                    <tr class="as-no-results as-device-no-results"><td colspan="4" class="as-table-empty">No matching devices found.</td></tr>
                    </tbody>
                </table>
            </div>
            <div class="p-2 border-top as-note">Device mappings are retained. Local Sync is available after testing credentials and mapping the employee IDs; the production server cannot access private LAN devices directly.</div>
        </section>
        <section class="as-card settings-fill-card">
            <header class="as-card-head"><h5>Employee ID Mapping</h5><small class="text-muted" id="as-mapping-count">0 mappings</small></header>
            <div class="as-card-body">
                <div class="as-filters mt-3 d-none" aria-label="Employee mapping table filters">
                    <div class="as-search-wrap"><i class="fas fa-search" aria-hidden="true"></i><input type="search" class="form-control as-search" id="as-mapping-search" placeholder="Search employees or IDs..." aria-label="Search employee mappings"></div>
                    <span class="as-filter-count" id="as-mapping-visible-count"></span>
                </div>
                <div class="as-table-scroll settings-fill-scroll bm-account-table-wrap">
                    <table id="as-mapping-table" class="table table-bordered as-table bm-account-table">
                        <thead><tr><th>Employee</th><th>Device ID</th><th>Action</th></tr></thead>
                        <tbody id="as-mapping-rows"><tr><td colspan="3" class="as-table-empty">Select a saved device to view employee mappings.</td></tr></tbody>
                    </table>
                </div>
            </div>
        </section>
    </div>
</div>

    <div class="modal fade" id="as-cloud-push-modal" tabindex="-1" role="dialog" aria-labelledby="as-cloud-push-modal-title" aria-hidden="true">
  <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
    <div class="modal-content">
      <div class="modal-header">
        <div><h5 class="modal-title font-weight-bold" id="as-cloud-push-modal-title">Hikvision Cloud Push Setup</h5><small class="text-muted" id="as-cloud-push-device-name"></small></div>
        <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
      </div>

      <div class="modal-body p-0">
        <div class="as-cloud-topbar p-3 border-bottom d-flex align-items-center justify-content-between flex-wrap" style="gap:10px">
          <div class="d-flex align-items-center flex-wrap" style="gap:9px">
            <span class="badge badge-secondary px-2 py-2" id="as-cloud-connection">Not checked</span>
            <span class="font-weight-bold" id="as-cloud-received">0 events</span>
            <small class="text-muted" id="as-cloud-last-seen"></small>
          </div>
          <button type="button" class="btn btn-sm btn-outline-primary" id="as-cloud-push-check"><i class="fas fa-sync-alt mr-1"></i> Refresh</button>
          <span class="sr-only" id="as-cloud-push-status" role="status">Not checked</span>
        </div>
        <nav class="nav nav-tabs px-3 pt-2 as-cloud-tabs" aria-label="Cloud attendance sections">
          <button type="button" class="nav-link active" data-cloud-tab="attendance">Attendance</button>
          <button type="button" class="nav-link" data-cloud-tab="staff">Machine Employees</button>
          <button type="button" class="nav-link" data-cloud-tab="receiver">Connection Settings</button>
        </nav>
        <section class="as-cloud-tab-pane p-3" data-cloud-pane="attendance">
          <div class="d-flex justify-content-between align-items-center flex-wrap" style="gap:8px">
            <h6 class="font-weight-bold mb-0">Attendance Events</h6>
            <button type="button" class="btn btn-primary btn-sm" id="as-cloud-preview"><i class="fas fa-search mr-1"></i> Preview Events</button>
          </div>
          <div id="as-cloud-attendance-status" class="small text-muted mt-2" role="status"></div>
          <div id="as-cloud-attendance-preview" class="d-none mt-2">
            <div class="d-flex flex-wrap mb-2" style="gap:7px">
              <span class="badge badge-secondary px-2 py-2" id="as-cloud-scanned">Scanned: 0</span>
              <span class="badge badge-info px-2 py-2" id="as-cloud-eligible">Recognized: 0</span>
              <span class="badge badge-success px-2 py-2" id="as-cloud-mapped">Mapped: 0</span>
              <span class="badge badge-warning px-2 py-2" id="as-cloud-unmapped">Unmapped: 0</span>
            </div>
            <div class="as-user-preview mt-2" style="max-height:310px">
              <table class="table table-sm mb-0"><thead><tr><th>Punch time</th><th>Machine ID</th><th>Event</th><th>Mapping</th><th>Action</th></tr></thead>
                <tbody id="as-cloud-attendance-rows"></tbody></table>
            </div>
            <details class="mt-2 small text-muted">
              <summary class="font-weight-bold" style="cursor:pointer">Event diagnostics</summary>
              <div class="mt-2" id="as-cloud-event-types"></div>
              <div class="mt-1" id="as-cloud-event-codes"></div>
              <div class="mt-1" id="as-cloud-missing-ids"></div>
            </details>
            <div class="d-flex flex-wrap align-items-center border-top pt-3 mt-3" style="gap:12px">
              <button type="button" class="btn btn-success btn-sm" id="as-cloud-import-history" disabled>Import Attendance History</button>
              <label class="mb-0 small font-weight-bold"><input type="checkbox" id="as-cloud-auto-import"> Auto-sync new punches</label>
            </div>
          </div>
        </section>
        <section class="as-cloud-tab-pane p-3 d-none" data-cloud-pane="staff">
          <div class="d-flex justify-content-between flex-wrap align-items-center" style="gap:8px">
            <h6 class="font-weight-bold mb-0">Machine Employee IDs</h6>
            <div class="d-flex align-items-center flex-wrap" style="gap:7px">
              <label class="btn btn-outline-secondary btn-sm mb-0" for="as-cloud-roster-import">Import Local Roster</label>
              <input id="as-cloud-roster-import" type="file" accept=".json,application/json" class="d-none">
              <button type="button" class="btn btn-outline-primary btn-sm" id="as-cloud-users-load">Load IDs</button>
            </div>
          </div>
          <div class="small text-muted mt-2" id="as-cloud-users-status"></div>
          <div class="as-user-preview mt-2" style="max-height:330px">
            <table class="table table-sm mb-0">
              <thead><tr><th style="width:36px"><input type="checkbox" id="as-cloud-users-all" aria-label="Select all unmapped employees"></th>
              <th>Machine ID</th><th>Employee name</th><th>Events</th><th>Status</th><th>Action</th></tr></thead>
              <tbody id="as-cloud-users-rows"><tr><td colspan="5" class="text-center text-muted">Load machine IDs to begin.</td></tr></tbody>
            </table>
          </div>
          <div class="d-flex justify-content-end align-items-center mt-2 flex-wrap" style="gap:8px">
            <span class="small text-muted" id="as-cloud-users-selected">0 selected</span>
            <button type="button" class="btn btn-success btn-sm" id="as-cloud-users-create" disabled>Create Selected Staff & Map IDs</button>
          </div>
        </section>
        <section class="as-cloud-tab-pane p-3 d-none" data-cloud-pane="receiver">
          <div class="d-flex justify-content-between align-items-center flex-wrap" style="gap:8px">
            <h6 class="font-weight-bold mb-0">Hikvision HTTP Listening</h6>
            <button type="button" class="btn btn-sm btn-outline-danger" id="as-cloud-push-generate">Generate / Rotate URL</button>
          </div>
          <div id="as-cloud-push-credentials" class="d-none mt-3">
            <div class="alert alert-warning py-2 small">Copy the new URL now and update Hikvision HTTP Listening. The previous URL stops working.</div>
            <div class="row">
              <div class="col-md-4 mb-2"><label class="small font-weight-bold">Domain</label><input id="as-cloud-host" class="form-control form-control-sm" readonly></div>
              <div class="col-md-2 mb-2"><label class="small font-weight-bold">Port</label><input id="as-cloud-port" class="form-control form-control-sm" readonly></div>
              <div class="col-md-2 mb-2"><label class="small font-weight-bold">Protocol</label><input id="as-cloud-protocol" class="form-control form-control-sm" readonly></div>
              <div class="col-md-4 mb-2"><label class="small font-weight-bold">URL / Path</label><input id="as-cloud-path" class="form-control form-control-sm" readonly></div>
            </div>
          </div>
          <details class="mt-3" id="as-cloud-receiver-details">
            <summary class="small font-weight-bold" style="cursor:pointer">Recent receiver diagnostics</summary>
            <div id="as-cloud-push-samples" class="mt-2 d-none">
              <div class="as-user-preview" style="max-height:240px">
                <table class="table table-sm mb-0"><thead><tr><th>Received</th><th>Type</th><th>Format</th><th>Bytes</th><th>Fields</th></tr></thead>
                  <tbody id="as-cloud-push-sample-rows"></tbody></table>
              </div>
            </div>
          </details>
        </section>
      </div>
      <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Close</button></div>
    </div>
  </div>
</div>
<div class="modal fade" id="as-mapping-modal" tabindex="-1" role="dialog" aria-labelledby="as-mapping-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-md modal-dialog-centered" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <div><h5 id="as-mapping-modal-title" class="modal-title font-weight-bold">Map Employee</h5><small class="text-muted" id="as-mapping-device-label"></small></div>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <form id="as-mapping-form" novalidate method="POST" action="{{ route('attendance.mapping.save') }}" data-ajax="off" class="p-3">
                    @csrf
                    <input type="hidden" name="device_id" value="">
                    <div class="as-note mb-3">Select an existing Staff Employee and enter the matching machine user ID. ERP login users are not created.</div>
                    <div class="as-mapping-grid">
                        <div><label>Staff Employee</label><select name="employee_profile_id" class="form-control" required disabled><option value="">Select staff employee</option>@foreach($attendanceEmployees as $employee)<option value="{{ $employee->id }}">{{ $employee->displayName() }} ({{ $employee->employee_code }})</option>@endforeach</select></div>
                        <div><label>Device user ID</label><input name="device_user_id" class="form-control" maxlength="100" required disabled placeholder="e.g. 1205"></div>
                        
                    </div>
                    <small class="as-input-error" data-field="device_user_id"></small>
                    <div class="mt-3 d-flex justify-content-end" style="gap:8px"><button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-success" disabled>Save Mapping</button></div>
                </form>
        </div>
    </div>
</div>
<div class="modal fade" id="as-device-modal" tabindex="-1" role="dialog" aria-labelledby="as-device-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title font-weight-bold" id="as-device-modal-title">Add Attendance Device</h5>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <form id="as-device-form" novalidate method="POST" action="{{ route('attendance.device.save') }}" data-ajax="off">
                @csrf
                <input type="hidden" name="device_id" value="">
                <div class="modal-body">
                    <div class="as-form-grid">
                        <div><label>Device Name *</label><input name="name" class="form-control" required maxlength="120" placeholder="Office Hikvision"><small class="as-input-error" data-field="name"></small></div>
                        <div><label>Vendor</label><input name="vendor" class="form-control" maxlength="120" placeholder="Hikvision"></div>
                        <div><label>Model *</label><input name="model" class="form-control" required maxlength="120" placeholder="Device model"><small class="as-input-error" data-field="model"></small></div>
                        <div><label>Connection Type</label><select name="connection_type" class="form-control">@foreach(['network'=>'Local network','cloud'=>'Cloud service','webhook'=>'Webhook','sdk'=>'Vendor SDK','other'=>'Other'] as $type=>$label)<option value="{{ $type }}">{{ $label }}</option>@endforeach</select></div>
                        <div class="as-form-wide"><label>IP Address / Hostname / Endpoint</label><input name="host" class="form-control" maxlength="255" placeholder="192.168.0.195"></div>
                        <div><label>Port *</label><input name="port" class="form-control" type="number" min="1" max="65535" required value="80"><small class="as-input-error" data-field="port"></small></div>
                        <div><label>Protocol / API Version</label><input name="protocol" class="form-control" maxlength="80" placeholder="ISAPI"></div>
                        <div><label>Username / API Key Name</label><input name="username" class="form-control" maxlength="120" autocomplete="off"></div>
                        <div><label>Password / Secret</label><input name="password" type="password" class="form-control" maxlength="500" autocomplete="new-password" placeholder="Optional"><small id="as-device-secret-note" class="text-danger d-none">Stored password uses another APP_KEY. Re-enter the device password to restore local access.</small></div>
                    </div>
                    <p class="as-readonly-note mt-3 mb-0"><i class="fas fa-lock mr-1"></i> Secrets are encrypted. Saving registers device settings only. Use Local Attendance Sync after verifying the connection and employee IDs.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="fas fa-check mr-1"></i> Save Device</button>
                </div>
            </form>
        </div>
    </div>
</div>
@if(app()->environment('local'))
<div class="modal fade" id="as-report-modal" tabindex="-1" role="dialog" aria-labelledby="as-report-title" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable" role="document">
        <div class="modal-content" style="border-radius:11px;overflow:hidden">
            <div class="modal-header" style="background:#f3f8fd;border-bottom:1.5px solid #c1d3e2">
                <div><h5 class="modal-title font-weight-bold" id="as-report-title">Attendance Machine</h5><small class="text-muted" id="as-report-subtitle">Local device · read-only</small></div>
                <button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button>
            </div>
            <div class="modal-body">
                <div id="as-report-status" role="status" aria-live="polite" class="alert alert-info mb-2">Loading...</div>
                <div id="as-report-tools" class="d-none mb-2 d-flex align-items-center flex-wrap" style="gap:8px">
                    <input id="as-report-search" type="search" class="form-control form-control-sm" style="max-width:300px" placeholder="Search employee, ID, event..." aria-label="Search attendance records">
                    <select id="as-report-filter" class="form-control form-control-sm" style="max-width:190px"><option value="all">All records</option></select>
                    <span id="as-report-count" class="text-muted small ml-auto"></span>
                </div>
                <div id="as-report-table-wrap" class="d-none" style="max-height:min(56vh,560px);overflow:auto;border:1px solid #b8cede;border-radius:7px">
                    <table class="table table-sm table-bordered table-striped mb-0" style="font-size:13px">
                        <thead id="as-report-thead" style="position:sticky;top:0;z-index:1;background:#e8f2fa"></thead>
                        <tbody id="as-report-tbody"></tbody>
                    </table>
                </div>
                <div id="as-report-pages" class="d-none mt-2 d-flex justify-content-between align-items-center">
                    <span class="small text-muted" id="as-report-page-label"></span>
                    <div><button type="button" class="btn btn-sm btn-outline-primary" id="as-report-prev">Previous</button> <button type="button" class="btn btn-sm btn-outline-primary" id="as-report-next">Next</button></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Close</button>
                @can('create employee')<button type="button" id="as-report-create-staff" class="btn btn-primary d-none" disabled>Create Selected as Staff</button>@endcan
                <button type="button" id="as-report-export-roster" class="btn btn-outline-primary d-none">Export Full Roster for Live ERP</button>
                <button type="button" id="as-report-import" class="btn btn-success d-none">Confirm Attendance Import</button>
            </div>
        </div>
    </div>
</div>
@endif
@endif
</div>
@push('script')
@if($attendanceTablesAvailable && $canManageAttendanceDevice && $attendanceProjectId && auth()->user()->can('update setting'))
<script>
$(function(){
    'use strict';
    var $workspace=$('#as-workspace'),$modal=$('#as-device-modal'),$deviceForm=$('#as-device-form'),
        $mapForm=$('#as-mapping-form'),$mapSelect=$('#as-map-device'),$mapModal=$('#as-mapping-modal');
    if(!$workspace.length || !$modal.length) return;
    // The Settings tab and its cards use overflow clipping for independent
    // scrolling. Bootstrap modals must live outside those containers or the
    // dialog can be hidden even though Bootstrap receives the show command.
    // Keep the same modal instance, its form and all existing AJAX handlers.
    $modal.appendTo('body');
    $mapModal.appendTo('body');
    // The ERP's shared submit interceptor is registered on document. These
    // forms explicitly opt out so only this AJAX flow owns their response.
    var selectedId='',selectionRequest=0,busy=false;
    @if(app()->environment('local'))
    var $report=$('#as-report-modal').appendTo('body'),reportRows=[],reportFields=[],reportPage=0,
        reportFilter='all',reportBusy=false,reportPageSize=25,reportSelectedDevice='',reportMode='',selectedMachineIds=new Set();
    function updateSyncButtons(){
        $('#as-test-device,#as-fetch-users')
          .prop('disabled',!selectedId||reportBusy);
    }
    function reportMessage(text,error){
        $('#as-report-status').removeClass('alert-info alert-danger alert-success')
          .addClass(error?'alert-danger':'alert-info').text(text);
    }
    function openReport(title,subtitle){
        reportRows=[];reportFields=[];reportPage=0;reportFilter='all';reportMode='';selectedMachineIds.clear();
        reportSelectedDevice=selectedId;
        $('#as-report-title').text(title);
        $('#as-report-subtitle').text(subtitle||'');
        $('#as-report-search').val('');
        $('#as-report-filter').empty().append($('<option>').val('all').text('All records'));
        $('#as-report-tools,#as-report-table-wrap,#as-report-pages,#as-report-import,#as-report-create-staff,#as-report-export-roster').addClass('d-none');
        reportMessage('Loading from the selected device...',false);
        $report.modal('show');
    }
    function reportBusyState(value){
        reportBusy=value;updateSyncButtons();
    }
    function reportTable(fields,rows,filters){
        reportFields=fields;reportRows=rows;reportPage=0;
        var $head=$('#as-report-thead').empty(),$tr=$('<tr>');
        $.each(fields,function(_,field){$tr.append($('<th>').text(field[1]));});
        $head.append($tr);
        $('#as-report-filter').empty().append($('<option>').val('all').text('All records'));
        $.each(filters||[],function(_,name){$('#as-report-filter').append($('<option>').val(name).text(name));});
        $('#as-report-tools,#as-report-table-wrap,#as-report-pages').removeClass('d-none');
        reportRender();
    }
    function reportRender(){
        var search=$.trim($('#as-report-search').val()||'').toLowerCase(),
            choice=$('#as-report-filter').val()||'all';
        var filtered=reportRows.filter(function(row){
            if(choice!=='all'&&String(row.classification||row.erp_state||'')!==choice)return false;
            return !search||reportFields.some(function(field){return String(row[field[0]]||'').toLowerCase().includes(search);});
        });
        var pages=Math.max(1,Math.ceil(filtered.length/reportPageSize));
        reportPage=Math.min(reportPage,pages-1);
        var start=reportPage*reportPageSize,$body=$('#as-report-tbody').empty();
        $.each(filtered.slice(start,start+reportPageSize),function(_,row){
            var $tr=$('<tr>');
            $.each(reportFields,function(_,field){
                if(field[0]==='_select'){
                    var disabled=row.erp_state!=='Not mapped'||!row.name||!String(row.name).trim(),
                        $box=$('<input>',{type:'checkbox','class':'as-staff-selection','aria-label':'Select '+row.name})
                          .prop('disabled',disabled).prop('checked',selectedMachineIds.has(String(row.device_user_id)))
                          .attr('data-machine-id',row.device_user_id);
                    $tr.append($('<td>').append($box));
                }else $tr.append($('<td>').text(row[field[0]]===null||row[field[0]]===undefined?'—':row[field[0]]));
            });
            $body.append($tr);
        });
        if(!filtered.length)$body.append($('<tr>').append($('<td>').attr('colspan',reportFields.length).addClass('text-center text-muted py-3').text('No matching records.')));
        $('#as-report-count').text(filtered.length+' of '+reportRows.length+' records'+(reportMode==='employees'?' · '+selectedMachineIds.size+' selected':''));
        $('#as-report-page-label').text('Page '+(reportPage+1)+' of '+pages);
        $('#as-report-prev').prop('disabled',reportPage===0);
        $('#as-report-next').prop('disabled',reportPage>=pages-1);
    }
    $('#as-report-search,#as-report-filter').on('input change',function(){reportPage=0;reportRender();});
    $report.on('change','.as-staff-selection',function(){
        var id=String($(this).attr('data-machine-id'));
        if(this.checked)selectedMachineIds.add(id);else selectedMachineIds.delete(id);
        $('#as-report-create-staff').prop('disabled',selectedMachineIds.size===0);
        reportRender();
    });
    $('#as-report-prev').on('click',function(){if(reportPage>0){reportPage--;reportRender();}});
    $('#as-report-next').on('click',function(){reportPage++;reportRender();});
    function dateRange(){
        var from=$('#as-sync-from').val(),to=$('#as-sync-to').val();
        if(!from||!to||from>to){notify('Select a valid attendance date range.',true);return null;}
        return {from:from,to:to};
    }
    function reportError(xhr,fallback){
        var body=xhr.responseJSON||{};
        reportMessage(body.message||fallback||'Unable to read machine data.',true);
    }
    $workspace.on('click','#as-fetch-users',function(){
        if(!selectedId||reportBusy)return;
        var deviceId=selectedId;
        openReport('Machine Employees','Hikvision directory · read-only · ERP mapping shown');
        reportBusyState(true);
        $.ajax({
            url:$workspace.attr('data-users-url').replace('987654321',encodeURIComponent(deviceId)),
            type:'GET',dataType:'json',timeout:120000,headers:{Accept:'application/json'}
        }).done(function(response){
            if(reportSelectedDevice!==deviceId)return;
            var rows=(response.users||[]).map(function(u){
                var machineName=String(u.name||'').trim().toLowerCase(),
                    erpName=String(u.erp_user_name||'').trim().toLowerCase(),
                    state=!erpName?'Not mapped':(machineName&&machineName!==erpName?'Review name':'Mapped');
                return {...u,erp_state:state,erp_user_name:u.erp_user_name||'Not mapped'};
            });
            var reviewCount=rows.filter(function(row){return row.erp_state==='Review name';}).length;
            reportMode='employees';
            reportMessage((response.message||'Employees loaded.')+(reviewCount?' '+reviewCount+' mapping(s) have different machine and staff names; review them.':'')+' Select only verified, unmapped people to create Staff Master records. No machine data will be modified.',false);
            reportTable([
                ['_select','Select'],['device_user_id','Machine ID'],['name','Machine Name'],['phone','Phone'],
                ['email','Email'],['erp_user_name','Staff Employee'],['erp_state','Mapping']
            ],rows,['Mapped','Review name','Not mapped']);
            $('#as-report-create-staff').removeClass('d-none').prop('disabled',true);
            $('#as-report-export-roster').removeClass('d-none');
        }).fail(function(xhr){reportError(xhr,'Machine employee lookup failed.');})
          .always(function(){reportBusyState(false);});
    });
    $report.on('click','#as-report-export-roster',function(){
        if(reportMode!=='employees'||!reportRows.length||!reportSelectedDevice)return;
        $.getJSON(deviceUrl(reportSelectedDevice)).done(function(response){
            var device=response.device||{};
            var data={format:'bluemarketing-hikvision-roster-v1',
                device_host:device.host,device_model:device.model,
                users:reportRows.map(function(u){return {
                    device_user_id:String(u.device_user_id||''),
                    name:String(u.name||'').trim().slice(0,150)
                };}).filter(function(u){return u.device_user_id;})};
            var blob=new Blob([JSON.stringify(data,null,2)],{type:'application/json'});
            var link=document.createElement('a');
            link.href=URL.createObjectURL(blob);
            link.download='hikvision-roster-'+reportSelectedDevice+'.json';
            document.body.appendChild(link);link.click();link.remove();
            setTimeout(function(){URL.revokeObjectURL(link.href);},1000);
            notify(data.users.length+' machine employees exported for live ERP.',false);
        }).fail(function(xhr){notify(errorMessage(xhr),true);});
    });
    $report.on('click','#as-report-create-staff',function(){
        if(!selectedMachineIds.size||reportBusy||reportMode!=='employees')return;
        var ids=Array.from(selectedMachineIds),deviceId=reportSelectedDevice;
        function submitSelected(){
            reportBusyState(true);
            $('#as-report-create-staff').prop('disabled',true);
            reportMessage('Creating only the selected employees in Staff Master. No machine records are being changed...',false);
            $.ajax({
                url:$workspace.attr('data-staff-import-url').replace('987654321',encodeURIComponent(deviceId)),
                type:'POST',data:{device_user_ids:ids},
                dataType:'json',timeout:120000,
                headers:{'X-CSRF-TOKEN':@json(csrf_token()),Accept:'application/json'}
            }).done(function(result){
                var skipped=Object.keys(result.skipped||{}).map(function(k){return k+': '+result.skipped[k];});
                reportMessage((result.message||'Staff created.')+(skipped.length?' Skipped: '+skipped.join('; '):'')+
                    ' Close this dialog to refresh Staff Master and mappings.',false);
                $('#as-report-create-staff').addClass('d-none');
                $report.one('hidden.bs.modal',function(){window.location.reload();});
            }).fail(function(xhr){
                reportError(xhr,'Could not import staff. No machine data was modified.');
                $('#as-report-create-staff').prop('disabled',false);
            }).always(function(){reportBusyState(false);});
        }
        {
            $.blueUiFeedback.confirm({title:'Create '+ids.length+' Staff Employee(s)?',
                text:'Only the selected machine names/IDs will create new standalone Staff Master records and device mappings. ERP logins will not be created. Existing employees will not be merged. Review names before proceeding.',
                confirmText:'Create Staff'
            }).then(function(ok){if(ok&&!reportBusy&&deviceId===reportSelectedDevice)submitSelected();});
        }
    });
    $workspace.on('click','#as-test-device',function(){
        if(!selectedId||reportBusy)return;
        var deviceId=selectedId;
        openReport('Test Machine Connection','Read-only Hikvision ISAPI diagnostic');
        reportBusyState(true);
        $.ajax({
            url:$workspace.attr('data-test-url').replace('987654321',encodeURIComponent(deviceId)),
            type:'POST',dataType:'json',timeout:25000,
            headers:{'X-CSRF-TOKEN':@json(csrf_token()),Accept:'application/json'}
        }).done(function(response){
            reportMessage(response.message||'Connection verified.',false);
        }).fail(function(xhr){reportError(xhr,'Connection test failed.');})
          .always(function(){reportBusyState(false);});
    });
    $workspace.on('click','#as-sync-preview',function(){
        if(!selectedId||reportBusy)return;
        var dates=dateRange();if(!dates)return;
        var deviceId=selectedId;
        openReport('Attendance Preview','Read-only events · '+dates.from+' to '+dates.to);
        reportBusyState(true);
        $.ajax({
            url:$workspace.attr('data-preview-url').replace('987654321',encodeURIComponent(deviceId)),
            type:'POST',data:dates,dataType:'json',timeout:120000,
            headers:{'X-CSRF-TOKEN':@json(csrf_token()),Accept:'application/json'}
        }).done(function(response){
            if(reportSelectedDevice!==deviceId)return;
            reportMessage('Received '+response.total+' events; '+response.recognized+' recognized, '+response.mapped+
                ' mapped for ERP review, '+response.unrecognized+' not classified as attendance. No data changed.',false);
            reportTable([
                ['time','Device Date / Time'],['device_user_id','Machine ID'],
                ['machine_employee','Machine Employee'],['erp_employee','ERP Employee'],['event_code','Event Code'],
                ['attendance_status','Machine Status'],['classification','Classification']
            ],response.rows||[],['Ready for review','Needs mapping','Not attendance']);
        }).fail(function(xhr){reportError(xhr,'Attendance preview failed.');})
          .always(function(){reportBusyState(false);});
    });
    $workspace.on('click','#as-sync-import',function(){
        if(!selectedId||reportBusy)return;
        var dates=dateRange();if(!dates)return;
        openReport('Import Attendance','Selected date range: '+dates.from+' to '+dates.to);
        reportMessage('This writes only allowlisted, employee-mapped machine events to ERP attendance. Unmapped records cannot be imported. Existing manual punches will not be overwritten. Preview and review mappings first.',false);
        $('#as-report-import').removeClass('d-none').data('range',dates).data('device',selectedId);
    });
    $('#as-report-import').on('click',function(){
        if(reportBusy)return;
        var dates=$(this).data('range'),deviceId=String($(this).data('device')||'');
        if(!dates||!deviceId||selectedId!==deviceId)return;
        var $button=$(this).addClass('d-none');
        reportBusyState(true);
        reportMessage('Importing verified mapped machine events...',false);
        $.ajax({
            url:$workspace.attr('data-sync-url').replace('987654321',encodeURIComponent(deviceId)),
            type:'POST',dataType:'json',timeout:120000,
            headers:{'X-CSRF-TOKEN':@json(csrf_token()),Accept:'application/json'},
            data:{from:dates.from,to:dates.to,import:1}
        }).done(function(response){
            reportMessage((response.message||'')+'\n'+(response.output||''),false);
            if(/^IMPORTED:/m.test(response.output||'')){
                $('#as-device-rows tr[data-id="'+deviceId+'"] td:eq(2) .badge')
                  .removeClass('badge-warning').addClass('badge-success').text('Sync verified');
            }
        }).fail(function(xhr){
            var data=xhr.responseJSON||{};
            reportMessage((data.message||'Attendance import failed.')+'\n'+(data.output||''),true);
        }).always(function(){reportBusyState(false);});
    });
    @endif
    function notify(message,error){$.blueUiFeedback.notify(error?'error':'success',message);}
    function errorMessage(xhr){return $.financeVoucherFeedback.error(xhr,'Unable to complete attendance action.');}
    function setBusy(value){
        busy=value;
        $workspace.toggleClass('as-busy',value);
        $modal.find('button[type=submit]').prop('disabled',value);
        $('#as-new-device').prop('disabled',value);
        $('#as-new-mapping').prop('disabled',value||!selectedId);
    }
    function mappingEnabled(value){
        $mapForm.find('[name=employee_profile_id],[name=device_user_id],button[type=submit]').prop('disabled',!value);
    }
    function resetMappings(message){
        $('#as-mapping-rows').empty().append($('<tr>').append($('<td>',{colspan:3,'class':'as-table-empty'}).text(message)));
        $('#as-mapping-count').text('0 mappings');
        applyMappingFilters();
        $.blueValidationFeedback.clear($mapForm);
        $mapForm[0].reset();$mapForm.find('[name=device_id]').val('');
        mappingEnabled(false);
        $('#as-new-mapping').prop('disabled',true);
        $(document).trigger('attendance:tables-updated');
    }
    function applyDeviceFilters(){
        var query=$.trim($('#as-device-search').val()||'').toLowerCase(),kind=$('#as-connection-filter').val()||'',shown=0,total=0;
        $('#as-device-rows tr[data-id]').each(function(){
            var $row=$(this),text=$row.text().toLowerCase(),
                connection=$.trim($row.find('.as-device-connection').text()).toLowerCase(),
                visible=text.indexOf(query)!==-1&&(!kind||connection===kind);
            $row.toggle(visible);total++;if(visible)shown++;
        });
        $('#as-device-visible-count').text(shown+' / '+total);
        $('.as-device-no-results').toggleClass('is-visible',total>0&&shown===0);
    }
    function applyMappingFilters(){
        var query=$.trim($('#as-mapping-search').val()||'').toLowerCase(),shown=0,total=0;
        $('#as-mapping-rows tr[data-mapping-id]').each(function(){
            var visible=$(this).text().toLowerCase().indexOf(query)!==-1;
            $(this).toggle(visible);total++;if(visible)shown++;
        });
        $('#as-mapping-visible-count').text(shown+' / '+total);
        $('#as-mapping-rows .as-mapping-no-results').toggleClass('is-visible',total>0&&shown===0);
    }
    $('#as-device-search,#as-connection-filter').on('input change',applyDeviceFilters);
    $('#as-mapping-search').on('input',applyMappingFilters);
    function populateMappings(items,id){
        var $rows=$('#as-mapping-rows').empty();
        $mapForm[0].reset();$mapForm.find('[name=device_id]').val(id);
        mappingEnabled(true);
        $('#as-new-mapping').prop('disabled',false);
        $('#as-mapping-count').text(items.length+' mappings');
        if(!items.length){$rows.append($('<tr>').append($('<td>',{colspan:3,'class':'as-table-empty'}).text('No employee mappings for this device.')));applyMappingFilters();$(document).trigger('attendance:tables-updated');return;}
        $.each(items,function(_,item){
            $rows.append($('<tr>').attr('data-mapping-id',item.id)
                .append($('<td>').text(item.user_name+(item.legacy_user_mapping?' (Legacy ERP user · re-map)':'')),$('<td>').text(item.device_user_id),
                    $('<td>',{'class':'blue-actions-cell'}).append(
                        $('<button>',{type:'button','class':'btn btn-sm btn-outline-primary as-edit-mapping'}).text('Edit')
                            .attr('data-employee-profile-id',item.employee_profile_id||'').attr('data-device-user-id',item.device_user_id),
                        $('<button>',{type:'button','class':'btn btn-sm btn-outline-danger ml-1 as-delete-mapping'}).text('Delete')
                            .attr('data-id',item.id))));
        });
        $rows.append($('<tr>',{'class':'as-no-results as-mapping-no-results'}).append($('<td>',{colspan:3,'class':'as-table-empty'}).text('No matching employee mappings.')));
        applyMappingFilters();
        $(document).trigger('attendance:tables-updated');
    }
    function deviceUrl(id,action){
        return $workspace.attr(action==='delete'?'data-delete-url':'data-device-url').replace('987654321',encodeURIComponent(id));
    }
    function chooseDevice(id){
        var token=++selectionRequest;
        $('#as-report-modal').modal('hide');
        if(!id){
            selectedId='';$mapSelect.val('');resetMappings('Select a saved device to view employee mappings.');
            $('#as-cloud-push').prop('disabled',true);
            $('#as-cloud-push-modal').modal('hide');
            @if(app()->environment('local'))
            updateSyncButtons();
            @endif
            return $.Deferred().resolve(null).promise();
        }
        $mapSelect.val(id);
        $('#as-cloud-push').prop('disabled',false);
        $('#as-cloud-push-modal').modal('hide');
        $('#as-cloud-push-samples,#as-cloud-push-credentials').addClass('d-none');
        var stop=$.blueTableSkeleton.begin($('#as-mapping-rows'),{directory:true,rows:5});
        return $.ajax({url:deviceUrl(id),method:'GET',headers:{Accept:'application/json'},dataType:'json'})
            .done(function(data){
                if(token!==selectionRequest)return;
                selectedId=String(data.device.id);$mapSelect.val(selectedId);
                @if(app()->environment('local'))
                updateSyncButtons();
                @endif
                populateMappings(data.device.mappings||[],selectedId);
            }).fail(function(xhr){
                if(token!==selectionRequest)return;
                $mapSelect.val(selectedId);notify(errorMessage(xhr),true);
            }).always(stop);
    }
    function fillDevice(device){
        $.blueValidationFeedback.clear($deviceForm);
        $deviceForm[0].reset();
        $deviceForm.find('.as-input-error').text('');
        $.each(['id','name','vendor','model','connection_type','host','port','protocol','username'],function(_,name){
            var inputName=name==='id'?'device_id':name;
            $deviceForm.find('[name="'+inputName+'"]').val(device[inputName]===undefined ? (name==='id'?device.id:'') : device[inputName]);
        });
        $deviceForm.find('[name=password]').val('').attr('placeholder',device.password_reentry_required?'Re-enter device password':device.has_password?'Saved secret · leave blank to keep':'Optional secret');
        $('#as-device-secret-note').toggleClass('d-none',!device.password_reentry_required);
        $('#as-device-modal-title').text('Edit Attendance Device');
        $modal.modal('show');
    }
    function updateRow(device){
        var $rows=$('#as-device-rows'),$row=$rows.find('tr[data-id="'+device.id+'"]');
        var $new=$('<tr>').attr('data-id',device.id);
        var $actions=$('<div>',{'class':'as-actions'})
          .append($('<button>',{type:'button','class':'btn btn-sm btn-outline-primary as-edit-device'}).html('<i class="fas fa-pen" aria-hidden="true"></i>Edit').attr('data-id',device.id),
                  $('<button>',{type:'button','class':'btn btn-sm btn-outline-info as-select-device'}).html('<i class="fas fa-users" aria-hidden="true"></i>Map IDs').attr('data-id',device.id),
                  $('<button>',{type:'button','class':'btn btn-sm btn-outline-danger as-delete-device'}).html('<i class="fas fa-trash-alt" aria-hidden="true"></i>Delete').attr('data-id',device.id));
        $new.append($('<td>').append($('<strong>',{'class':'as-device-name'}).text(device.name),$('<div>',{'class':'as-note'}).text((device.vendor||'')+' '+(device.model||''))),
            $('<td>').append($('<span>').text(device.connection_type),$('<div>',{'class':'as-note'}).text(device.host||'Not provided')),
            $('<td>').append(
                $('<div>').append($('<small>',{'class':'text-muted'}).text('Local: '),$('<span>',{'class':'badge '+(device.enabled?'badge-success':'badge-warning')}).text(device.enabled?'Verified':'Not verified')),
                $('<div>',{'class':'mt-1'}).append($('<small>',{'class':'text-muted'}).text('Cloud: '),
                    $('<span>',{'class':'badge '+(device.cloud_last_seen_at?'badge-success':device.cloud_registered?'badge-info':'badge-secondary')})
                    .text(device.cloud_last_seen_at?'Receiving':device.cloud_registered?'Registered / waiting':'Not configured'))),
            $('<td>',{'class':'blue-actions-cell'}).append($actions));
        $rows.find('.as-empty-device').remove();
        if($row.length)$row.replaceWith($new);else $rows.append($new);
        var $option=$mapSelect.find('option[value="'+device.id+'"]');
        if(!$option.length)$option=$('<option>').val(device.id).appendTo($mapSelect);
        $option.text(device.name);
        $('#as-device-count').text($rows.find('tr[data-id]').length+' devices');
        applyDeviceFilters();
        $(document).trigger('attendance:tables-updated');
    }
    applyDeviceFilters();
    applyMappingFilters();
    $('#as-new-device').on('click',function(){
        $deviceForm[0].reset();
        $deviceForm.find('[name=device_id]').val('');
        $deviceForm.find('[name=port]').val('80');
        $deviceForm.find('.as-input-error').text('');
        $('#as-device-secret-note').addClass('d-none');
        $('#as-device-modal-title').text('Add Attendance Device');
        $modal.modal('show');
    });
    $workspace.on('click','.as-edit-device',function(){
        var id=$(this).attr('data-id');
        if(busy)return;
        setBusy(true);
        $.ajax({url:deviceUrl(id),method:'GET',headers:{Accept:'application/json'},dataType:'json'})
            .done(function(data){fillDevice(data.device);})
            .fail(function(xhr){notify(errorMessage(xhr),true);})
            .always(function(){setBusy(false);});
    }).on('click','.as-select-device',function(){
        chooseDevice($(this).attr('data-id')).done(function(){
            $('#as-new-mapping').trigger('click');
        });
    }).on('click','.as-delete-device',function(){
        var id=$(this).attr('data-id'),$row=$(this).closest('tr');
        function remove(){
            setBusy(true);
            $.ajax({url:deviceUrl(id,'delete'),type:'POST',
                data:{_method:'DELETE',_token:$deviceForm.find('[name=_token]').val()},
                headers:{Accept:'application/json'},dataType:'json'})
              .done(function(data){
                  $row.remove();$mapSelect.find('option[value="'+id+'"]').remove();
                  if(selectedId===String(id)){
                      var next=$mapSelect.find('option[value!=""]').first().val()||'';
                      chooseDevice(next);
                  }
                  var n=$('#as-device-rows tr[data-id]').length;
                  $('#as-device-count').text(n+' devices');
                  if(!n)$('#as-device-rows').append($('<tr>',{'class':'as-empty-device'}).append($('<td>',{colspan:4,'class':'as-table-empty'}).text('No devices configured. Click Add Device to begin.')));
                  applyDeviceFilters();
                  $(document).trigger('attendance:tables-updated');
                  notify(data.message||'Device removed.',false);
              }).fail(function(xhr){notify(errorMessage(xhr),true);})
              .always(function(){setBusy(false);});
        }
        if(busy)return;setBusy(true);
        $.blueUiFeedback.confirm({title:'Delete Attendance Device?',text:'Deletion is blocked if employee mappings exist.',confirmText:'Delete'}).then(function(ok){if(ok)remove();else setBusy(false);},function(){setBusy(false);});
    });
    function cloudEndpoint(kind){
        return $workspace.attr('data-push-'+kind+'-url').replace('987654321',encodeURIComponent(selectedId));
    }
    function cloudTab(tab){
        $('#as-cloud-push-modal [data-cloud-tab]').each(function(){
            $(this).toggleClass('active',$(this).attr('data-cloud-tab')===tab)
              .attr('aria-selected',$(this).attr('data-cloud-tab')===tab?'true':'false');
        });
        $('#as-cloud-push-modal [data-cloud-pane]').each(function(){
            $(this).toggleClass('d-none',$(this).attr('data-cloud-pane')!==tab);
        });
    }
    $('#as-cloud-push-modal').on('click','[data-cloud-tab]',function(){
        var tab=$(this).attr('data-cloud-tab');
        cloudTab(tab);
        if(tab==='staff'&&!$('#as-cloud-users-rows .as-cloud-user-pick').length)loadCloudStaff();
    });
    $('#as-cloud-push').on('click',function(){
        if(!selectedId)return;
        $('#as-cloud-push-device-name').text($mapSelect.find('option:selected').text());
        $('#as-cloud-push-credentials,#as-cloud-push-samples,#as-cloud-attendance-preview').addClass('d-none');
        cloudRoster=null;
        $('#as-cloud-users-rows').empty().append($('<tr>').append($('<td>',{colspan:6,'class':'text-center text-muted'}).text('Load machine IDs to begin.')));
        $('#as-cloud-users-selected').text('0 selected');
        $('#as-cloud-users-status').text('');
        $('#as-cloud-users-create').prop('disabled',true);
        $('#as-cloud-users-all').prop('checked',false);
        $('#as-cloud-attendance-status').text('');
        cloudTab('attendance');
        $('#as-cloud-push-modal').modal('show');
        $('#as-cloud-push-check').trigger('click');
    });
    $('#as-cloud-push-modal').on('hidden.bs.modal',function(){
        // A generated secret URL must not remain visible after closing the modal.
        $('#as-cloud-path,#as-cloud-host,#as-cloud-port,#as-cloud-protocol').val('');
        $('#as-cloud-push-credentials,#as-cloud-push-samples').addClass('d-none');
        $('#as-cloud-push-sample-rows,#as-cloud-attendance-rows').empty();
        $('#as-cloud-import-history').prop('disabled',true);
    });
    $('#as-cloud-push-generate').on('click',function(){
        if(!selectedId)return;
        var actionDevice=String(selectedId),$action=$(this);
        if($action.data('confirmBusy'))return;
        $action.data('confirmBusy',true);
        $.blueUiFeedback.confirm({title:'Rotate secret URL?',text:'The previous HTTP Listening URL will stop working.',confirmText:'Generate'}).then(function(ok){
        if(!ok||actionDevice!==String(selectedId))return;
        $('#as-cloud-push-status').text('Generating...');
        $.ajax({url:cloudEndpoint('register'),type:'POST',data:{_token:$deviceForm.find('[name=_token]').val()},dataType:'json',
            headers:{Accept:'application/json'}})
            .done(function(data){
                var url=new URL(data.url);
                if(url.protocol!=='https:'){
                    $('#as-cloud-push-status').text('APP_URL must use HTTPS before configuring the machine.');
                    return;
                }
                $('#as-cloud-host').val(url.hostname);
                $('#as-cloud-port').val(data.port);
                $('#as-cloud-protocol').val(data.protocol);
                $('#as-cloud-path').val(url.pathname);
                $('#as-cloud-push-credentials').removeClass('d-none');
                $('#as-cloud-connection').removeClass('badge-secondary badge-success').addClass('badge-info').text('Registered');
                $('#as-cloud-push-status').text('URL generated');
            }).fail(function(xhr){$('#as-cloud-push-status').text(errorMessage(xhr));});
        }).finally(function(){$action.removeData('confirmBusy');});
    });
    $('#as-cloud-push-check').on('click',function(){
        if(!selectedId)return;
        $('#as-cloud-push-status').text('Checking...');
        $.getJSON(cloudEndpoint('status')).done(function(data){
            var connected=!!data.last_seen_at;
            $('#as-cloud-connection').removeClass('badge-success badge-info badge-secondary')
                .addClass(connected?'badge-success':data.registered?'badge-info':'badge-secondary')
                .text(connected?'Receiving':data.registered?'Registered':'Not configured');
            $('#as-cloud-received').text((data.received_count||0)+' events');
            $('#as-cloud-last-seen').text(connected?'Last received '+data.last_seen_at:'');
            $('#as-cloud-push-status').text(connected?'Receiving events':data.registered?'Registered, no events yet':'Not configured');
            var $body=$('#as-cloud-push-sample-rows').empty(), samples=data.recent_samples||[];
            $('#as-cloud-push-samples').toggleClass('d-none',!samples.length);
            samples.forEach(function(item){
                $('<tr>').append(
                    $('<td>').text(item.received_at||'—'),
                    $('<td>').text(item.type||'unknown'),
                    $('<td>').text(item.content_type||'—'),
                    $('<td>').text(item.bytes||0),
                    $('<td>').text((item.known_fields||[]).join(', ')||'No recognized keys')
                ).appendTo($body);
            });
            var $statusRow=$('#as-device-rows tr[data-id="'+selectedId+'"] td').eq(2);
            if($statusRow.length){
                var $cloud=$statusRow.find('.badge').eq(1);
                $cloud.removeClass('badge-success badge-info badge-secondary')
                    .addClass(data.last_seen_at?'badge-success':data.registered?'badge-info':'badge-secondary')
                    .text(data.last_seen_at?'Receiving':data.registered?'Registered / waiting':'Not configured');
            }
        }).fail(function(xhr){$('#as-cloud-push-status').text(errorMessage(xhr));});
    });
    function cloudAttendanceUrl(kind){
        return $workspace.attr('data-cloud-'+kind+'-url').replace('987654321',encodeURIComponent(selectedId));
    }
    function refreshCloudAttendance(){
        if(!selectedId)return;
        $('#as-cloud-preview').prop('disabled',true);
        $('#as-cloud-attendance-status').text('Loading...');
        var stop=$.blueTableSkeleton.begin($('#as-cloud-attendance-rows'),{directory:true,rows:5});
        return $.getJSON(cloudAttendanceUrl('preview')).done(function(data){
            var p=data.preview||{}, $rows=$('#as-cloud-attendance-rows').empty();
            $('#as-cloud-attendance-preview').removeClass('d-none');
            $('#as-cloud-scanned').text('Scanned: '+(p.scanned||0)+(p.capped?' (first 5000)':''));
            $('#as-cloud-eligible').text('Recognized: '+(p.eligible||0));
            $('#as-cloud-mapped').text('Mapped: '+(p.mapped||0));
            $('#as-cloud-unmapped').text('Unmapped: '+(p.unmapped||0));
            $('#as-cloud-event-types').text('Event types: '+Object.entries(p.types||{}).map(function(t){return t[0]+': '+t[1];}).join(' · '));
            $('#as-cloud-event-codes').text('Hikvision major/minor codes: '+(Object.entries(p.event_codes||{}).map(function(t){return t[0]+' ('+t[1]+')';}).join(', ')||'None'));
            $('#as-cloud-missing-ids').text('Unmapped machine IDs: '+(Object.keys(p.unmapped_ids||{}).join(', ')||'None'));
            (p.recent||[]).forEach(function(item){
                var $action=$('<td>');
                if(item.mapping==='Needs mapping'&&item.device_user_id){
                    $action.append($('<button>',{type:'button','class':'btn btn-outline-primary btn-sm as-cloud-map-id'})
                      .text('Map ID').attr('data-machine-id',item.device_user_id));
                }
                $('<tr>').append(
                    $('<td>').text(item.time||'—'),$('<td>').text(item.device_user_id||'—'),
                    $('<td>').text(item.code||'—'),
                    $('<td>').text(item.mapping||'—'),$action
                ).appendTo($rows);
            });
            if(!(p.recent||[]).length)$rows.append($('<tr>').append($('<td>',{colspan:5,'class':'text-center text-muted'}).text('No recognized mapped punch events in this scan.')));
            $('#as-cloud-import-history').prop('disabled',!(p.mapped>0));
            $('#as-cloud-auto-import').prop('checked',!!data.auto_import).prop('disabled',!(p.mapped>0)&&!data.auto_import);
            $('#as-cloud-attendance-status').text('');
        }).fail(function(xhr){
            $('#as-cloud-attendance-status').text(errorMessage(xhr));
        }).always(function(){stop();$('#as-cloud-preview').prop('disabled',false);});
    }
    $('#as-cloud-preview').on('click',refreshCloudAttendance);

    var cloudRoster=null;
    $('#as-cloud-roster-import').on('change',function(){
        var file=this.files&&this.files[0];
        if(!file)return;
        if(file.size>400000){$('#as-cloud-users-status').text('Roster file is too large.');return;}
        var reader=new FileReader();
        reader.onload=function(){
            try {
                var result=JSON.parse(String(reader.result||''));
                if(result.format!=='bluemarketing-hikvision-roster-v1'||
                    !Array.isArray(result.users)||!result.users.length||result.users.length>3000||
                    !result.device_host||!result.device_model)throw Error('Invalid Hikvision roster export');
                $.getJSON(deviceUrl(selectedId)).done(function(r){
                    var d=r.device||{};
                    if(result.device_host!==d.host||result.device_model!==d.model){
                        $('#as-cloud-users-status').text('Roster belongs to another device. Host and model must match.');
                        return;
                    }
                    var seen=new Set();
                    result.users=result.users.map(function(u){
                        return {device_user_id:String(u.device_user_id||'').trim().slice(0,100),
                            name:String(u.name||'').trim().slice(0,150)};
                    }).filter(function(u){
                        if(!u.device_user_id||seen.has(u.device_user_id))return false;
                        seen.add(u.device_user_id);return true;
                    });
                    cloudRoster=result;
                    loadCloudStaff();
                }).fail(function(xhr){$('#as-cloud-users-status').text(errorMessage(xhr));});
            }catch(e){
                $('#as-cloud-users-status').text('Select the JSON exported from Local → Fetch Machine Employees.');
            }
        };
        reader.readAsText(file);
        $(this).val('');
    });
    function cloudSelectedStaff(){
        var selected=[];
        $('#as-cloud-users-rows .as-cloud-user-pick:checked').each(function(){
            var $r=$(this).closest('tr');
            selected.push({device_user_id:$(this).attr('data-id'),
                name:$.trim($r.find('.as-cloud-user-name').val()||'')});
        });
        return selected;
    }
    function cloudUpdateSelected(){
        var n=cloudSelectedStaff().length;
        $('#as-cloud-users-selected').text(n+' selected');
        $('#as-cloud-users-create').prop('disabled',n===0||n>50);
    }
    function loadCloudStaff(){
        if(!selectedId)return;
        $('#as-cloud-users-load').prop('disabled',true);
        $('#as-cloud-users-status').text('Loading...');
        var stop=$.blueTableSkeleton.begin($('#as-cloud-users-rows'),{directory:true,rows:5});
        return $.getJSON(cloudAttendanceUrl('users')).done(function(data){
            var $body=$('#as-cloud-users-rows').empty(), users=data.users||[];
            if(cloudRoster){
                var observed={};
                users.forEach(function(u){observed[String(u.device_user_id)]=u;});
                cloudRoster.users.forEach(function(u){
                    var id=String(u.device_user_id);
                    if(observed[id]){
                        if(!observed[id].name&&u.name)observed[id].name=u.name;
                    }else{
                        var row={device_user_id:id,name:u.name,mapped:false,events:0};
                        users.push(row);observed[id]=row;
                    }
                });
                users.sort(function(a,b){return String(a.device_user_id).localeCompare(String(b.device_user_id),undefined,{numeric:true});});
            }
            users.forEach(function(user){
                var id=String(user.device_user_id||'');
                var $pick=$('<input>',{type:'checkbox','class':'as-cloud-user-pick',
                    'aria-label':'Select machine ID '+id}).attr('data-id',id).prop('disabled',!!user.mapped);
                var $name=$('<input>',{type:'text','class':'form-control form-control-sm as-cloud-user-name',
                    maxlength:150,placeholder:'Enter verified employee name'}).val(user.name||'').prop('disabled',!!user.mapped);
                var $row=$('<tr>').append(
                    $('<td>').append($pick),
                    $('<td>').append($('<strong>').text(id)),
                    $('<td>').append($name),
                    $('<td>').text(user.events||0),
                    $('<td>').text(user.mapped?'Mapped':'Not mapped'),
                    $('<td>').append(user.mapped?'':
                      $('<button>',{type:'button','class':'btn btn-sm btn-outline-primary as-cloud-map-existing'})
                        .text('Map Existing').attr('data-machine-id',id))
                );
                $body.append($row);
            });
            if(!users.length)$body.append($('<tr>').append($('<td>',{colspan:6,'class':'text-center text-muted'})
               .text('No machine IDs received yet.')));
            $('#as-cloud-users-status').text(cloudRoster
                ?users.length+' machine IDs (local roster imported)'
                :users.length+' observed machine IDs · Import Local Roster to include users without punches.');
            $('#as-cloud-users-all').prop('checked',false);
            cloudUpdateSelected();
        }).fail(function(xhr){$('#as-cloud-users-status').text(errorMessage(xhr));})
          .always(function(){stop();$('#as-cloud-users-load').prop('disabled',false);});
    }
    $('#as-cloud-users-load').on('click',loadCloudStaff);
    $('#as-cloud-users-rows').on('change','.as-cloud-user-pick',cloudUpdateSelected);
    $('#as-cloud-users-all').on('change',function(){
        $('#as-cloud-users-rows .as-cloud-user-pick:not(:disabled)').slice(0,50)
            .prop('checked',$(this).is(':checked'));
        cloudUpdateSelected();
    });
    $('#as-cloud-users-create').on('click',function(){
        var entries=cloudSelectedStaff();
        if(!entries.length)return;
        if(entries.length>50){$('#as-cloud-users-status').text('Select at most 50 employees per batch.');return;}
        if(entries.some(function(e){return e.name.length<2;})){
            $('#as-cloud-users-status').text('Enter each selected employee name first.');
            return;
        }
        var actionDevice=String(selectedId),$action=$(this);
        if($action.data('confirmBusy'))return;
        $action.data('confirmBusy',true);
        $.blueUiFeedback.confirm({title:'Create '+entries.length+' Staff employees?',text:'Map selected machine IDs; existing staff names will be skipped.',confirmText:'Create'}).then(function(ok){
        if(!ok||actionDevice!==String(selectedId))return;
        $('#as-cloud-users-create').prop('disabled',true);
        $('#as-cloud-users-status').text('Creating...');
        $.ajax({url:cloudAttendanceUrl('create-staff'),type:'POST',
            data:JSON.stringify(Object.assign({employees:entries},cloudRoster?{
                local_roster:cloudRoster.users,local_device_host:cloudRoster.device_host,
                local_device_model:cloudRoster.device_model}:{})),
            contentType:'application/json',dataType:'json',
            headers:{Accept:'application/json','X-CSRF-TOKEN':$deviceForm.find('[name=_token]').val()}})
          .done(function(data){
             var n=Object.keys(data.skipped||{}).length;
             $('#as-cloud-users-status').text((data.created_count||0)+' created and mapped'+(n?' · '+n+' skipped':''));
             notify(data.message||'Staff created and mapped.',false);
             loadCloudStaff();
             refreshCloudAttendance();
             $.getJSON(deviceUrl(selectedId)).done(function(deviceData){
                 if(deviceData.device)populateMappings(deviceData.device.mappings||[],selectedId);
             });
          }).fail(function(xhr){
             $('#as-cloud-users-status').text(errorMessage(xhr));
             notify(errorMessage(xhr),true);
          }).always(function(){cloudUpdateSelected();});
        }).finally(function(){$action.removeData('confirmBusy');});
    });

    function openCloudMapping(machineId){
        $('#as-cloud-push-modal').one('hidden.bs.modal',function(){
            $('#as-new-mapping').trigger('click');
            $mapForm.find('[name=device_user_id]').val(machineId);
        }).modal('hide');
    }
    $('#as-cloud-attendance-rows').on('click','.as-cloud-map-id',function(){
        openCloudMapping($(this).attr('data-machine-id'));
    });
    $('#as-cloud-users-rows').on('click','.as-cloud-map-existing',function(){
        openCloudMapping($(this).attr('data-machine-id'));
    });
    $('#as-cloud-import-history').on('click',function(){
        if(!selectedId)return;
        var actionDevice=String(selectedId),$action=$(this);
        if($action.data('confirmBusy'))return;
        $action.data('confirmBusy',true);
        $.blueUiFeedback.confirm({title:'Import attendance history?',text:'Existing manual attendance will be preserved.',confirmText:'Import'}).then(function(ok){
        if(!ok||actionDevice!==String(selectedId))return;
        var $button=$(this).prop('disabled',true);
        var cursor=0, batch=0, totals={scanned:0,imported:0,created_punches:0,updated_punches:0,manual_skipped:0};
        var importDevice=String(selectedId);
        function nextBatch(){
            if(importDevice!==String(selectedId)){
                $('#as-cloud-attendance-status').text('Selected device changed. Import stopped.');$button.prop('disabled',false);return;
            }
            $('#as-cloud-attendance-status').text('Importing history · '+totals.scanned+' events scanned...');
            $.ajax({url:cloudAttendanceUrl('backfill'),type:'POST',
                data:{_token:$deviceForm.find('[name=_token]').val(),confirm:1,after_id:cursor},
                headers:{Accept:'application/json'},dataType:'json'})
            .done(function(data){
                var stats=data.stats||{};
                ['scanned','imported','created_punches','updated_punches','manual_skipped'].forEach(function(key){
                    totals[key]+=(Number(stats[key])||0);
                });
                batch++;
                if(stats.has_more&&Number(stats.next_cursor)>cursor){
                    cursor=Number(stats.next_cursor);
                    nextBatch();
                    return;
                }
                $('#as-cloud-attendance-status').text(
                    'History completed · '+totals.scanned+' checked · '+totals.imported+
                    ' unique events · '+totals.created_punches+' daily punches created · '+
                    totals.updated_punches+' updated · '+totals.manual_skipped+' manual days preserved.');
                $button.prop('disabled',false);
                notify('Attendance history imported successfully.',false);
            }).fail(function(xhr){
                $('#as-cloud-attendance-status').text(
                    'Import stopped after '+totals.scanned+' events. '+errorMessage(xhr)+
                    (cursor?' Press Import Attendance History to safely retry from the beginning.':''));
                notify(errorMessage(xhr),true);
                $button.prop('disabled',false);
            });
        }
        nextBatch();
        }).finally(function(){$action.removeData('confirmBusy');});
    });
    $('#as-cloud-auto-import').on('change',function(){
        if(!selectedId)return;
        var $input=$(this),enabled=$input.is(':checked');
        var actionDevice=String(selectedId);
        $input.prop('checked',!enabled).prop('disabled',true);
        $.blueUiFeedback.confirm({title:enabled?'Enable automatic attendance?':'Disable automatic attendance?',text:'Only future verified and mapped events are affected.',confirmText:'Apply'}).then(function(ok){
        if(!ok||actionDevice!==String(selectedId)){$input.prop('disabled',false);return;}
        $input.prop('checked',enabled);
        $.ajax({url:cloudAttendanceUrl('auto-import'),type:'POST',
            data:{_token:$deviceForm.find('[name=_token]').val(),enabled:enabled?1:0},
            headers:{Accept:'application/json'},dataType:'json'})
          .done(function(data){$('#as-cloud-attendance-status').text(data.message||'Cloud import updated.');notify(data.message||'Cloud import updated.',false);})
          .fail(function(xhr){$input.prop('checked',!enabled);$('#as-cloud-attendance-status').text(errorMessage(xhr));notify(errorMessage(xhr),true);})
          .always(function(){$input.prop('disabled',false);});
        },function(){$input.prop('disabled',false);});
    });
    $mapSelect.on('change',function(){chooseDevice($(this).val());});
    $deviceForm.on('submit',function(e){
        e.preventDefault();e.stopImmediatePropagation();
        if(busy)return;
        if(!$.blueUiFeedback.validate($deviceForm))return;
        var send=function(){
            setBusy(true);$deviceForm.find('.as-input-error').text('');
            $.ajax({url:$deviceForm.attr('action'),method:'POST',data:$deviceForm.serialize(),
                headers:{Accept:'application/json'},dataType:'json'})
              .done(function(data){
                  updateRow(data.device);$modal.modal('hide');
                  if(!selectedId)chooseDevice(String(data.device.id));
                  else if(selectedId===String(data.device.id))populateMappings(data.device.mappings||[],selectedId);
                  notify(data.message||'Device saved.',false);
              }).fail(function(xhr){$.blueUiFeedback.failure($deviceForm,xhr,'Unable to save device.');})
              .always(function(){setBusy(false);});
        };
        setBusy(true);
        $.blueUiFeedback.confirm({title:'Save Attendance Device?',confirmText:'Save'}).then(function(ok){if(ok)send();else setBusy(false);},function(){setBusy(false);});
    });
    $mapForm.on('submit',function(e){
        e.preventDefault();e.stopImmediatePropagation();
        if(busy||!selectedId)return;
        if(!$.blueUiFeedback.validate($mapForm))return;
        function send(){
            setBusy(true);$mapForm.find('.as-input-error').text('');
            $.ajax({url:$mapForm.attr('action'),method:'POST',data:$mapForm.serialize(),
                headers:{Accept:'application/json'},dataType:'json'})
              .done(function(data){
                  if(selectedId===String(data.device.id))populateMappings(data.device.mappings||[],selectedId);
                  $mapModal.modal('hide');
                  notify(data.message||'Employee mapping saved.',false);
              }).fail(function(xhr){$.blueUiFeedback.failure($mapForm,xhr,'Unable to save mapping.');})
              .always(function(){setBusy(false);});
        }
        setBusy(true);
        $.blueUiFeedback.confirm({title:'Confirm Machine ID Mapping',text:'Link this machine ID to the selected Staff Employee? IDs already linked to another employee cannot be reassigned. Historical attendance remains unchanged.',confirmText:'Link Employee'}).then(function(ok){if(ok)send();else setBusy(false);},function(){setBusy(false);});
    });
    $workspace.on('click','.as-delete-mapping',function(){
        var mappingId=$(this).attr('data-id'),deviceId=selectedId;
        function remove(){
            setBusy(true);
            $.ajax({url:$workspace.attr('data-mapping-delete-url').replace('987654321',encodeURIComponent(mappingId)),
                method:'POST',data:{_method:'DELETE',_token:$deviceForm.find('[name=_token]').val()},
                headers:{Accept:'application/json'},dataType:'json'})
                .done(function(data){
                    if(selectedId===deviceId)populateMappings(data.device.mappings||[],selectedId);
                    notify(data.message||'Mapping removed.',false);
                }).fail(function(xhr){notify(errorMessage(xhr),true);})
                .always(function(){setBusy(false);});
        }
        if(busy)return;
        setBusy(true);
        $.blueUiFeedback.confirm({title:'Remove Employee Mapping?',text:'This only removes the employee ID link; it does not delete attendance records.',confirmText:'Remove'}).then(function(ok){if(ok)remove();else setBusy(false);},function(){setBusy(false);});
    });
    $('#as-new-mapping').on('click',function(){
        if(!selectedId||busy)return;
        $mapForm[0].reset();
        $mapForm.find('[name=device_id]').val(selectedId);
        $mapForm.find('.as-input-error').text('');
        $('#as-mapping-modal-title').text('Map Employee');
        $('#as-mapping-device-label').text('Device: '+($mapSelect.find('option:selected').text()||''));
        mappingEnabled(true);
        $mapModal.modal('show');
    });
    $workspace.on('click','.as-edit-mapping',function(){
        if(!selectedId||busy)return;
        $mapForm.find('[name=device_id]').val(selectedId);
        mappingEnabled(true);
        $mapForm.find('.as-input-error').text('');
        $('#as-mapping-modal-title').text('Edit Employee Mapping');
        $('#as-mapping-device-label').text('Device: '+($mapSelect.find('option:selected').text()||''));
        $mapForm.find('[name=employee_profile_id]').val($(this).attr('data-employee-profile-id'));
        $mapForm.find('[name=device_user_id]').val($(this).attr('data-device-user-id'));
        $mapModal.modal('show');
    });
    // Load first saved device automatically; saved does not mean verified.
    var firstSavedDevice=$mapSelect.find('option[value!=""]').first().val()||'';
    if(firstSavedDevice)chooseDevice(firstSavedDevice);
});
</script>
@endif
<script src="{{ asset('js/settings-attendance-directory.js') }}?v=2"></script>
@endpush
