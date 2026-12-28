{{-- The assistant profile shares the AI Integration modal, not a separate Settings tab. --}}
@php
    $assistantDisplayName = app(\App\Services\Assistant\AssistantSettings::class)->displayName();
@endphp
<form id="erp-assistant-config" class="si-config-form" data-ajax="off" novalidate hidden action="{{ route('erp-assistant.save') }}" data-ai-usage="{{ url('admin/erp-assistant/admin/usage') }}" data-ai-limits="{{ url('admin/erp-assistant/admin/user-limits') }}" data-ai-audit="{{ url('admin/erp-assistant/admin/audit') }}">
        @csrf
        <input type="hidden" name="revision" value="0">
        <div class="ai-settings-tabs" role="tablist" aria-label="Assistant settings">
          <button type="button" class="ai-settings-tab active" data-ai-settings-tab="configuration" role="tab" aria-selected="true" aria-controls="ai-panel-configuration" id="ai-tab-configuration"><i class="fas fa-sliders-h" aria-hidden="true"></i><span>Configuration</span></button>
          <button type="button" class="ai-settings-tab" data-ai-settings-tab="limits" role="tab" aria-selected="false" aria-controls="ai-panel-limits" id="ai-tab-limits"><i class="fas fa-shield-alt" aria-hidden="true"></i><span>Limits &amp; retention</span></button>
          <button type="button" class="ai-settings-tab" data-ai-settings-tab="knowledge" role="tab" aria-selected="false" aria-controls="ai-panel-knowledge" id="ai-tab-knowledge"><i class="fas fa-book-open" aria-hidden="true"></i><span>Knowledge</span></button>
          <button type="button" class="ai-settings-tab" data-ai-settings-tab="usage" role="tab" aria-selected="false" aria-controls="ai-panel-usage" id="ai-tab-usage"><i class="fas fa-chart-bar" aria-hidden="true"></i><span>Usage / users</span></button>
          <button type="button" class="ai-settings-tab" data-ai-settings-tab="audit" role="tab" aria-selected="false" aria-controls="ai-panel-audit" id="ai-tab-audit"><i class="fas fa-history" aria-hidden="true"></i><span>Chat audit</span></button>
        </div>
        <div class="modal-body ai-settings-body">
        <section data-ai-settings-panel="configuration" id="ai-panel-configuration" role="tabpanel" aria-labelledby="ai-tab-configuration">
        <div class="ai-section-heading"><div><h6>Assistant configuration</h6><span>Identity, availability and provider settings</span></div></div>
        <div class="ai-form-card"><h6>General</h6><div class="row">
          <div class="form-group col-md-4"><label for="ai-name">Agent name *</label><input class="form-control" id="ai-name" name="name" value="{{ $assistantDisplayName }}" maxlength="40" required></div>
          <div class="form-group col-md-4"><label for="ai-enabled">Overall <span data-assistant-display-name>{{ $assistantDisplayName }}</span> status *</label><select class="form-control" id="ai-enabled" name="enabled" required>
            <option value="0">Inactive</option><option value="1">Active</option></select></div>
          <div class="form-group col-md-4"><label for="ai-mode">Provider mode *</label><select class="form-control" id="ai-mode" name="mode" required>
            <option value="mock">Local mock (no API charges)</option><option value="live">Live provider</option></select></div>
        </div></div>
        <div class="ai-form-card ai-provider-card"><h6>Provider &amp; voice</h6><div class="row">
          <div class="form-group col-md-4"><label for="ai-provider">AI provider *</label><select class="form-control" id="ai-provider" name="provider" required>
            @foreach(\App\Services\Assistant\AssistantSettings::PROVIDERS as $provider => $providerLabel)
              <option value="{{ $provider }}">{{ $providerLabel }}</option>
            @endforeach</select></div>
          <div class="form-group col-md-4"><label for="ai-model">Model ID *</label><input class="form-control" id="ai-model" name="model" maxlength="128" required></div>
          <div class="form-group col-md-4"><label for="ai-key">API key</label><input class="form-control" id="ai-key" name="api_key" type="password" maxlength="512" autocomplete="new-password" placeholder="Enter provider key"></div>
          <div class="form-group col-md-6"><label for="ai-speech">Speech to text *</label><select class="form-control" id="ai-speech" name="speech" required>
            <option value="browser">Browser recognition</option><option value="groq">Groq Whisper Large v3</option><option value="openai">OpenAI GPT-Transcribe</option></select></div>

        </div></div>
        </section>
        <section data-ai-settings-panel="limits" id="ai-panel-limits" role="tabpanel" aria-labelledby="ai-tab-limits" hidden>
          <div class="ai-section-heading"><div><h6>Limits &amp; retention</h6><span>Shared allowance, user limits and history cleanup</span></div></div>
          <div class="ai-form-card"><h6>Global daily allowance</h6><div class="row">
            <div class="form-group col-md-4"><label for="ai-limit">Global daily provider requests *</label><input class="form-control" id="ai-limit" name="daily_limit" type="number" min="1" max="10000" value="80" required></div>
            <div class="form-group col-md-4"><label for="ai-global-tokens">Global daily tokens</label><input class="form-control" id="ai-global-tokens" name="daily_token_limit" type="number" min="0" max="1000000000" placeholder="No additional cap"></div>
            <div class="form-group col-md-4"><label for="ai-global-audio">Global daily audio seconds</label><input class="form-control" id="ai-global-audio" name="daily_audio_seconds_limit" type="number" min="0" max="8640000" placeholder="No additional cap"></div>
          </div></div>
          <div class="ai-form-card"><h6>Default per-user allowance</h6><div class="row">
            <div class="form-group col-md-4"><label for="ai-user-requests">Default user daily requests</label><input class="form-control" id="ai-user-requests" name="default_user_daily_limit" type="number" min="0" max="10000" placeholder="No additional cap"></div>
            <div class="form-group col-md-4"><label for="ai-user-tokens">Default user daily tokens</label><input class="form-control" id="ai-user-tokens" name="default_user_daily_token_limit" type="number" min="0" max="1000000000" placeholder="No additional cap"></div>
            <div class="form-group col-md-4"><label for="ai-user-audio">Default user daily audio seconds</label><input class="form-control" id="ai-user-audio" name="default_user_daily_audio_seconds_limit" type="number" min="0" max="8640000" placeholder="No additional cap"></div>
          </div></div>
          <div class="ai-form-card"><h6>History &amp; attachments</h6><div class="row">
            <div class="form-group col-md-4"><label for="ai-chat-retention">Detailed history retention (days) *</label><input class="form-control" id="ai-chat-retention" name="chat_retention_days" type="number" min="7" max="365" value="90" required></div>
            <div class="form-group col-md-4"><label for="ai-file-retention">Document retention (days) *</label><input class="form-control" id="ai-file-retention" name="file_retention_days" type="number" min="1" max="90" value="30" required></div>
            <div class="form-group col-md-4"><label for="ai-audio-retention">Retain original audio</label><select class="form-control" id="ai-audio-retention" name="retain_raw_audio"><option value="0">Off (transcripts only)</option><option value="1">On (max 7 days)</option></select></div>
          </div></div>
          <div class="ai-help">All users share the global allowance. Blank means no additional cap; 0 blocks a dimension. Provider limits remain separate.</div>
        </section>
        <section data-ai-settings-panel="knowledge" id="ai-panel-knowledge" role="tabpanel" aria-labelledby="ai-tab-knowledge" hidden>
          <div class="ai-section-heading"><div><h6>Project knowledge</h6><span>Built-in guidance is ready to use</span></div></div>
          <div class="ai-knowledge-card" data-ai-builtin-knowledge>
            <div class="ai-knowledge-top">
              <span class="ai-knowledge-icon"><i class="fas fa-book-open" aria-hidden="true"></i></span>
              <div class="ai-knowledge-copy"><h6>Built-in ERP knowledge</h6><span>Project workflows, rules and examples load automatically. No manual setup or upload is required.</span></div>
              <span class="ai-status-badge ai-status-active"><i class="fas fa-check-circle" aria-hidden="true"></i> Automatic</span>
            </div>
            <div class="ai-knowledge-grid">
              @foreach(\App\Services\Assistant\AssistantKnowledge::GROUPS as $knowledgeGroup)
                <div class="ai-knowledge-domain"><i class="fas fa-check" aria-hidden="true"></i><span>{{ $knowledgeGroup }}</span></div>
              @endforeach
            </div>
          </div>
          <div class="ai-section-heading ai-guidance-heading">
            <div><h6>Optional company-specific guidance</h6><span>Add business preferences only; no credentials or sensitive records. Permissions remain enforced.</span></div>
            @can('update setting')<button type="button" class="btn btn-sm btn-outline-primary ai-nowrap" data-ai-guidance-add><i class="fas fa-plus mr-1" aria-hidden="true"></i> Add guidance</button>@endcan
          </div>
          <div class="ai-guidance-empty" data-ai-guidance-empty hidden><i class="far fa-lightbulb" aria-hidden="true"></i><span>No custom guidance. Built-in knowledge is already active.</span></div>
          <div data-ai-guidance-list class="ai-guidance-list"></div>
        </section>
        <section data-ai-settings-panel="usage" id="ai-panel-usage" role="tabpanel" aria-labelledby="ai-tab-usage" hidden>
          <div class="ai-section-heading">
            <div><h6>Usage overview</h6><span>Installation-wide totals · Selected project users</span></div>
            <div class="ai-report-controls">
              <label for="ai-usage-date">Usage date <span>(PKT)</span></label>
              <input class="form-control form-control-sm" type="date" id="ai-usage-date" data-ai-usage-date>
              <button class="btn btn-outline-primary btn-sm ai-nowrap" type="button" data-ai-usage-refresh><i class="fas fa-sync-alt mr-1" aria-hidden="true"></i> Refresh</button>
            </div>
          </div>
          <div data-ai-global-usage class="ai-usage-metrics" aria-live="polite"></div>
          <div class="ai-form-card ai-user-limit-editor" data-ai-user-editor hidden>
            <h6>Edit limits: <span data-ai-edit-user-name></span></h6>
            <div class="ai-help mb-2">Leave blank to inherit the default user limit. Enter 0 to block this dimension.</div>
            <div class="row">
              <div class="form-group col-md-4"><label for="ai-user-override-requests">Daily requests</label><input class="form-control" type="number" min="0" max="10000" id="ai-user-override-requests" data-ai-user-limit="daily_limit" disabled></div>
              <div class="form-group col-md-4"><label for="ai-user-override-tokens">Daily tokens</label><input class="form-control" type="number" min="0" max="1000000000" id="ai-user-override-tokens" data-ai-user-limit="daily_token_limit" disabled></div>
              <div class="form-group col-md-4"><label for="ai-user-override-audio">Daily audio seconds</label><input class="form-control" type="number" min="0" max="8640000" id="ai-user-override-audio" data-ai-user-limit="daily_audio_seconds_limit" disabled></div>
            </div>
            <div class="ai-editor-actions">
              <button type="button" class="btn btn-sm btn-outline-secondary" data-ai-user-cancel>Cancel</button>
              @can('update setting')
              @can('update user')<button type="button" class="btn btn-sm btn-primary" data-ai-user-save>Save user limits</button>@endcan
              @endcan
            </div>
          </div>
          <div class="ai-report-card">
            <div class="ai-report-title"><strong>User usage &amp; limits</strong><span>Project usage · Shared daily allowance across projects</span></div>
            <div class="table-responsive bm-account-table-wrap ai-report-scroll">
              <table class="table table-bordered bm-account-table ai-report-table ai-usage-table mb-0" aria-label="Project user assistant usage">
                <thead><tr><th scope="col">User</th><th scope="col">Requests</th><th scope="col">Tokens</th><th scope="col">Voice (sec)</th><th scope="col">Outcomes</th><th scope="col">Est. cost (USD)</th><th scope="col">Remaining</th><th scope="col">Effective limits</th></tr></thead>
                <tbody data-ai-usage-rows></tbody>
              </table>
            </div>
            <div class="bm-account-footer ai-report-footer" data-ai-pagination="usage"><span data-ai-page-info></span><div class="ai-pager-buttons"><button type="button" class="btn btn-sm btn-outline-secondary" data-ai-page-prev aria-label="Previous page"><i class="fas fa-chevron-left" aria-hidden="true"></i><span>Previous</span></button><button type="button" class="btn btn-sm btn-outline-secondary" data-ai-page-next aria-label="Next page"><span>Next</span><i class="fas fa-chevron-right" aria-hidden="true"></i></button></div></div>
          </div>
          <div class="ai-help">— = unavailable measurement. No cap = no configured ERP limit. Provider limits are separate.</div>
        </section>
        <section data-ai-settings-panel="audit" id="ai-panel-audit" role="tabpanel" aria-labelledby="ai-tab-audit" hidden>
          <div class="ai-section-heading">
            <div><h6>Chat audit</h6><span>Selected project · Session activity and outcomes</span></div>
            <button type="button" class="btn btn-sm btn-outline-primary ai-nowrap" data-ai-audit-refresh><i class="fas fa-sync-alt mr-1" aria-hidden="true"></i> Refresh</button>
          </div>
          <div class="ai-report-card">
            <div class="ai-report-title"><strong>Session activity</strong><span><i class="fas fa-lock mr-1" aria-hidden="true"></i> Metadata only</span></div>
            <div class="table-responsive bm-account-table-wrap ai-report-scroll">
              <table class="table table-bordered bm-account-table ai-report-table ai-audit-table mb-0" aria-label="Project chat audit">
                <thead><tr><th scope="col">User</th><th scope="col">Status</th><th scope="col">Started</th><th scope="col">Last activity</th><th scope="col">Messages</th><th scope="col">Action outcomes</th><th scope="col">Usage</th><th scope="col">Feedback</th></tr></thead>
                <tbody data-ai-audit-rows></tbody>
              </table>
            </div>
            <div class="bm-account-footer ai-report-footer" data-ai-pagination="audit"><span data-ai-page-info></span><div class="ai-pager-buttons"><button type="button" class="btn btn-sm btn-outline-secondary" data-ai-page-prev aria-label="Previous page"><i class="fas fa-chevron-left" aria-hidden="true"></i><span>Previous</span></button><button type="button" class="btn btn-sm btn-outline-secondary" data-ai-page-next aria-label="Next page"><span>Next</span><i class="fas fa-chevron-right" aria-hidden="true"></i></button></div></div>
          </div>
          <div class="ai-help">Chat contents, titles, files and credentials are private. Browser and HTTP outcomes are not proof of a committed business transaction.</div>
        </section>
        </div>
        <div class="modal-footer">
          <span class="mr-auto text-muted small" role="status" data-ai-settings-status></span>
          <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
          @can('update setting')<button type="submit" class="btn btn-primary" disabled><i class="fas fa-save mr-1"></i> Save <span data-assistant-display-name>{{ $assistantDisplayName }}</span> Settings</button>@endcan
        </div>
      </form>
@push('script')
<script src="{{ asset('js/erp-assistant-settings.js') }}?v=8"></script>
@endpush
