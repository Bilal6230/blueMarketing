{{-- The assistant profile shares the AI Integration modal, not a separate Settings tab. --}}
@php
    $assistantDisplayName = app(\App\Services\Assistant\AssistantSettings::class)->displayName();
@endphp
<form id="erp-assistant-config" class="si-config-form" data-ajax="off" novalidate hidden action="{{ route('erp-assistant.save') }}">
        @csrf
        <input type="hidden" name="revision" value="0">
        <div class="modal-body">
          <p class="text-muted small">Configure the project-scoped ERP assistant independently from CRM Monitoring. Both profiles are saved in the existing encrypted Service Integrations table.</p>
        <div class="row">
          <div class="form-group col-md-4"><label for="ai-name">Agent name *</label><input class="form-control" id="ai-name" name="name" value="{{ $assistantDisplayName }}" maxlength="40" required></div>
          <div class="form-group col-md-4"><label for="ai-enabled">Overall <span data-assistant-display-name>{{ $assistantDisplayName }}</span> status *</label><select class="form-control" id="ai-enabled" name="enabled" required>
            <option value="0">Inactive — disable {{ $assistantDisplayName }} for everyone</option><option value="1">Active — permitted users only</option></select><small class="text-muted">Inactive preserves provider, model and credentials. Assign the Use ERP Assistant permission in Roles, then manage each user's <span data-assistant-display-name>{{ $assistantDisplayName }}</span> switch on the Users page.</small></div>
          <div class="form-group col-md-4"><label for="ai-mode">Provider mode *</label><select class="form-control" id="ai-mode" name="mode" required>
            <option value="mock">Local mock (no API charges)</option><option value="live">Live provider</option></select></div>
          <div class="form-group col-md-4"><label for="ai-provider">AI provider *</label><select class="form-control" id="ai-provider" name="provider" required>
            <option value="groq">Groq</option><option value="openai">OpenAI</option></select></div>
          <div class="form-group col-md-6"><label for="ai-model">Model ID *</label><input class="form-control" id="ai-model" name="model" maxlength="128" required></div>
          <div class="form-group col-md-6"><label for="ai-key">API key</label><input class="form-control" id="ai-key" name="api_key" type="password" maxlength="512" autocomplete="new-password" placeholder="Enter provider key"></div>
          <div class="form-group col-md-6"><label for="ai-speech">Speech to text *</label><select class="form-control" id="ai-speech" name="speech" required>
            <option value="browser">Browser recognition + Roman Urdu cleanup</option><option value="groq">Groq Whisper Large v3 (higher accuracy)</option><option value="openai">OpenAI GPT-Transcribe</option></select></div>
          <div class="form-group col-md-6"><label for="ai-limit">Daily provider request limit *</label><input class="form-control" id="ai-limit" name="daily_limit" type="number" min="1" max="10000" value="80" required><small class="text-muted">Shared by all users, including transcription and failed calls. No automatic rollover to another paid provider.</small></div>
        </div>
        <div class="alert alert-info">Live mode sends typed commands or recorded speech and prior command draft fields to the selected provider. Do not enter confidential client data with a free test key. Use a dummy project for testing. Actions remain subject to the selected project, existing permissions, validation and confirmation. Navigation and supported creation forms use existing ERP screens; sensitive financial, booking and administrative workflows keep their normal human approvals.</div>
        </div>
        <div class="modal-footer">
          <span class="mr-auto text-muted small" role="status" data-ai-settings-status></span>
          <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
          @can('update setting')<button type="submit" class="btn btn-primary" disabled><i class="fas fa-save mr-1"></i> Save <span data-assistant-display-name>{{ $assistantDisplayName }}</span> Settings</button>@endcan
        </div>
      </form>
@push('script')
<script src="{{ asset('js/erp-assistant-settings.js') }}?v=4"></script>
@endpush
