{{-- The assistant profile shares the AI Integration modal, not a separate Settings tab. --}}
@php
    $assistantDisplayName = app(\App\Services\Assistant\AssistantSettings::class)->displayName();
@endphp
<form id="erp-assistant-config" class="si-config-form" data-ajax="off" novalidate hidden action="{{ route('erp-assistant.save') }}" data-ai-usage="{{ url('admin/erp-assistant/admin/usage') }}" data-ai-limits="{{ url('admin/erp-assistant/admin/user-limits') }}" data-ai-audit="{{ url('admin/erp-assistant/admin/audit') }}">
        @csrf
        <input type="hidden" name="revision" value="0">
        <div class="modal-body">

        <div class="nav nav-pills flex-wrap mb-3" role="tablist" aria-label="Assistant settings">
          <button type="button" class="nav-link btn btn-link px-2 py-1 active" data-ai-settings-tab="configuration" role="tab" aria-selected="true">Configuration</button>
          <button type="button" class="nav-link btn btn-link px-2 py-1" data-ai-settings-tab="limits" role="tab" aria-selected="false">Limits &amp; retention</button>
          <button type="button" class="nav-link btn btn-link px-2 py-1" data-ai-settings-tab="knowledge" role="tab" aria-selected="false">Knowledge</button>
          <button type="button" class="nav-link btn btn-link px-2 py-1" data-ai-settings-tab="usage" role="tab" aria-selected="false">Usage / users</button>
          <button type="button" class="nav-link btn btn-link px-2 py-1" data-ai-settings-tab="audit" role="tab" aria-selected="false">Chat audit</button>
        </div>
        <section data-ai-settings-panel="configuration">
        <div class="row">
          <div class="form-group col-md-4"><label for="ai-name">Agent name *</label><input class="form-control" id="ai-name" name="name" value="{{ $assistantDisplayName }}" maxlength="40" required></div>
          <div class="form-group col-md-4"><label for="ai-enabled">Overall <span data-assistant-display-name>{{ $assistantDisplayName }}</span> status *</label><select class="form-control" id="ai-enabled" name="enabled" required>
            <option value="0">Inactive</option><option value="1">Active</option></select></div>
          <div class="form-group col-md-4"><label for="ai-mode">Provider mode *</label><select class="form-control" id="ai-mode" name="mode" required>
            <option value="mock">Local mock (no API charges)</option><option value="live">Live provider</option></select></div>
          <div class="form-group col-md-4"><label for="ai-provider">AI provider *</label><select class="form-control" id="ai-provider" name="provider" required>
            @foreach(\App\Services\Assistant\AssistantSettings::PROVIDERS as $provider => $providerLabel)
              <option value="{{ $provider }}">{{ $providerLabel }}</option>
            @endforeach</select></div>
          <div class="form-group col-md-4"><label for="ai-model">Model ID *</label><input class="form-control" id="ai-model" name="model" maxlength="128" required></div>
          <div class="form-group col-md-4"><label for="ai-key">API key</label><input class="form-control" id="ai-key" name="api_key" type="password" maxlength="512" autocomplete="new-password" placeholder="Enter provider key"></div>
          <div class="form-group col-md-6"><label for="ai-speech">Speech to text *</label><select class="form-control" id="ai-speech" name="speech" required>
            <option value="browser">Browser recognition</option><option value="groq">Groq Whisper Large v3</option><option value="openai">OpenAI GPT-Transcribe</option></select></div>

        </div>
        </section>
        <section data-ai-settings-panel="limits" hidden>
          <div class="row">
            <div class="form-group col-md-4"><label for="ai-limit">Global daily provider requests *</label><input class="form-control" id="ai-limit" name="daily_limit" type="number" min="1" max="10000" value="80" required></div>
            <div class="form-group col-md-4"><label for="ai-global-tokens">Global daily tokens</label><input class="form-control" id="ai-global-tokens" name="daily_token_limit" type="number" min="0" max="1000000000" placeholder="No additional cap"></div>
            <div class="form-group col-md-4"><label for="ai-global-audio">Global daily audio seconds</label><input class="form-control" id="ai-global-audio" name="daily_audio_seconds_limit" type="number" min="0" max="8640000" placeholder="No additional cap"></div>
            <div class="form-group col-md-4"><label for="ai-user-requests">Default user daily requests</label><input class="form-control" id="ai-user-requests" name="default_user_daily_limit" type="number" min="0" max="10000" placeholder="No additional cap"></div>
            <div class="form-group col-md-4"><label for="ai-user-tokens">Default user daily tokens</label><input class="form-control" id="ai-user-tokens" name="default_user_daily_token_limit" type="number" min="0" max="1000000000" placeholder="No additional cap"></div>
            <div class="form-group col-md-4"><label for="ai-user-audio">Default user daily audio seconds</label><input class="form-control" id="ai-user-audio" name="default_user_daily_audio_seconds_limit" type="number" min="0" max="8640000" placeholder="No additional cap"></div>
            <div class="form-group col-md-4"><label for="ai-chat-retention">Detailed history retention (days) *</label><input class="form-control" id="ai-chat-retention" name="chat_retention_days" type="number" min="7" max="365" value="90" required></div>
            <div class="form-group col-md-4"><label for="ai-file-retention">Document retention (days) *</label><input class="form-control" id="ai-file-retention" name="file_retention_days" type="number" min="1" max="90" value="30" required></div>
            <div class="form-group col-md-4"><label for="ai-audio-retention">Retain original audio</label><select class="form-control" id="ai-audio-retention" name="retain_raw_audio"><option value="0">Off (transcripts only)</option><option value="1">On (max 7 days)</option></select></div>
          </div>
          <div class="small text-muted">All users share the global allowance. Blank means no additional cap; 0 blocks a dimension. Provider limits remain separate.</div>
        </section>
        <section data-ai-settings-panel="knowledge" hidden>
          <div class="border rounded p-2 mb-3" data-ai-builtin-knowledge>
            <div class="d-flex align-items-center justify-content-between flex-wrap">
              <strong>Built-in ERP knowledge</strong><span class="badge badge-success">Automatic</span>
            </div>
            <div class="small text-muted mt-1">Project workflows, rules and examples are maintained in the application and loaded automatically for each relevant request. No manual setup or upload is required.</div>
            <div class="d-flex flex-wrap mt-2">
              @foreach(\App\Services\Assistant\AssistantKnowledge::GROUPS as $knowledgeGroup)
                <span class="badge badge-light border mr-1 mb-1">{{ $knowledgeGroup }}</span>
              @endforeach
            </div>
          </div>
          <div class="d-flex align-items-center justify-content-between mb-2">
            <div><strong class="small">Optional company-specific guidance</strong><div class="small text-muted">Only add extra terminology or business preferences. Core rules and permissions cannot be overridden. Never enter credentials or sensitive record data.</div></div>
            @can('update setting')<button type="button" class="btn btn-sm btn-outline-primary ml-2" data-ai-guidance-add><i class="fas fa-plus mr-1"></i> Add guidance</button>@endcan
          </div>
          <div data-ai-guidance-list></div>
        </section>
        <section data-ai-settings-panel="usage" hidden>
          <div class="d-flex justify-content-between align-items-center flex-wrap mb-2">
            <label class="small mb-1" for="ai-usage-date">Usage date (Pakistan time)</label>
            <div class="d-flex align-items-center">
              <input class="form-control form-control-sm mr-2" type="date" id="ai-usage-date" data-ai-usage-date>
              <button class="btn btn-outline-primary btn-sm text-nowrap" type="button" data-ai-usage-refresh><i class="fas fa-sync-alt mr-1"></i> Refresh</button>
            </div>
          </div>
          <div data-ai-global-usage class="border rounded p-2 mb-3" aria-live="polite"></div>
          <div class="small text-muted mb-2">Selected project's actual usage by user. Remaining limits apply across projects and are bounded by the shared ERP budget. Unknown measurements are not estimated.</div>
          <div class="table-responsive bm-account-table-wrap">
            <table class="table table-bordered bm-account-table mb-0" aria-label="Project user assistant usage">
              <thead><tr><th>User</th><th>Requests</th><th>Tokens (in / out / cached)</th><th>Voice seconds</th><th>Outcomes</th><th>Est. cost (USD)</th><th>Remaining (req / tokens / sec)</th><th>Limits</th></tr></thead>
              <tbody data-ai-usage-rows></tbody>
            </table>
          </div>
          <div class="d-flex justify-content-between align-items-center mt-2" data-ai-pagination="usage"><span class="small" data-ai-page-info></span><div><button type="button" class="btn btn-sm btn-outline-secondary mr-1" data-ai-page-prev>Previous</button><button type="button" class="btn btn-sm btn-outline-secondary" data-ai-page-next>Next</button></div></div>
          <div class="border rounded p-2 mt-3" data-ai-user-editor hidden>
            <div class="font-weight-bold mb-2" data-ai-edit-user-name></div>
            <div class="small text-muted mb-2">Leave blank to inherit the default user limit. Enter 0 to block this dimension.</div>
            <div class="row">
              <div class="form-group col-md-4"><label for="ai-user-override-requests">Daily requests</label><input class="form-control" type="number" min="0" max="10000" id="ai-user-override-requests" data-ai-user-limit="daily_limit" disabled></div>
              <div class="form-group col-md-4"><label for="ai-user-override-tokens">Daily tokens</label><input class="form-control" type="number" min="0" max="1000000000" id="ai-user-override-tokens" data-ai-user-limit="daily_token_limit" disabled></div>
              <div class="form-group col-md-4"><label for="ai-user-override-audio">Daily audio seconds</label><input class="form-control" type="number" min="0" max="8640000" id="ai-user-override-audio" data-ai-user-limit="daily_audio_seconds_limit" disabled></div>
            </div>
            <div class="text-right">
              <button type="button" class="btn btn-sm btn-outline-secondary" data-ai-user-cancel>Cancel</button>
              @can('update setting')
              @can('update user')<button type="button" class="btn btn-sm btn-primary" data-ai-user-save>Save user limits</button>@endcan
              @endcan
            </div>
          </div>
        </section>
        <section data-ai-settings-panel="audit" hidden>
          <div class="d-flex justify-content-between align-items-center mb-2"><span class="small text-muted">Selected project, metadata only. Chat contents, titles, files and credentials are private. Browser reports and HTTP status do not independently prove a business commit.</span><button type="button" class="btn btn-sm btn-outline-primary ml-2" data-ai-audit-refresh><i class="fas fa-sync-alt mr-1"></i> Refresh</button></div>
          <div class="table-responsive bm-account-table-wrap">
            <table class="table table-bordered bm-account-table mb-0" aria-label="Project chat audit">
              <thead><tr><th>User</th><th>Status</th><th>Started</th><th>Last activity</th><th>Prompts / replies</th><th>Actions (prepared / browser / native HTTP)</th><th>Calls / files</th><th>Likes / dislikes</th></tr></thead>
              <tbody data-ai-audit-rows></tbody>
            </table>
          </div>
          <div class="d-flex justify-content-between align-items-center mt-2" data-ai-pagination="audit"><span class="small" data-ai-page-info></span><div><button type="button" class="btn btn-sm btn-outline-secondary mr-1" data-ai-page-prev>Previous</button><button type="button" class="btn btn-sm btn-outline-secondary" data-ai-page-next>Next</button></div></div>
        </section>
        </div>
        <div class="modal-footer">
          <span class="mr-auto text-muted small" role="status" data-ai-settings-status></span>
          <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
          @can('update setting')<button type="submit" class="btn btn-primary" disabled><i class="fas fa-save mr-1"></i> Save <span data-assistant-display-name>{{ $assistantDisplayName }}</span> Settings</button>@endcan
        </div>
      </form>
@push('script')
<script src="{{ asset('js/erp-assistant-settings.js') }}?v=7"></script>
@endpush
