<div class="tab-pane {{ ($erpAssistantTabActive ?? false) ? 'active' : '' }}" id="erp-assistant-settings" data-settings-direct="1">
  <div class="card border shadow-sm mb-0">
    <div class="card-header bg-white"><h4 class="settings-section-title mb-1"><i class="fas fa-robot mr-2"></i> ERP AI Assistant</h4>
      <p class="text-muted small mb-0">Configure the project-scoped ERP assistant independently from CRM AI monitoring. All credentials are encrypted in the existing Service Integrations table.</p></div>
    <div class="card-body">
      <form id="erp-assistant-config" data-ajax="off" novalidate action="{{ route('erp-assistant.save') }}">
        @csrf
        <input type="hidden" name="revision" value="0">
        <div class="row">
          <div class="form-group col-md-4"><label for="ai-name">Agent name *</label><input class="form-control" id="ai-name" name="name" value="Robin" maxlength="40" required></div>
          <div class="form-group col-md-4"><label for="ai-mode">Mode *</label><select class="form-control" id="ai-mode" name="mode" required>
            <option value="disabled">Disabled</option><option value="mock">Local mock (no API charges)</option><option value="live">Live provider</option></select></div>
          <div class="form-group col-md-4"><label for="ai-provider">AI provider *</label><select class="form-control" id="ai-provider" name="provider" required>
            <option value="groq">Groq</option><option value="openai">OpenAI</option></select></div>
          <div class="form-group col-md-6"><label for="ai-model">Model ID *</label><input class="form-control" id="ai-model" name="model" maxlength="128" required></div>
          <div class="form-group col-md-6"><label for="ai-key">API key</label><input class="form-control" id="ai-key" name="api_key" type="password" maxlength="512" autocomplete="new-password" placeholder="Enter provider key"></div>
          <div class="form-group col-md-6"><label for="ai-speech">Speech to text *</label><select class="form-control" id="ai-speech" name="speech" required>
            <option value="browser">Browser recognition + Roman Urdu cleanup</option><option value="groq">Groq Whisper Large v3 (higher accuracy)</option><option value="openai">OpenAI GPT-Transcribe</option></select></div>
          <div class="form-group col-md-6"><label for="ai-limit">Daily provider request limit *</label><input class="form-control" id="ai-limit" name="daily_limit" type="number" min="1" max="10000" value="80" required><small class="text-muted">Shared by all users, including transcription and failed calls. No automatic rollover to another paid provider.</small></div>
        </div>
        <div class="alert alert-info">Live mode sends typed commands or recorded speech and prior command draft fields to the selected provider. Do not enter confidential client data with a free test key. Use a dummy project for testing. Actions remain subject to the selected project, existing permissions, validation and confirmation. Navigation and supported creation forms use existing ERP screens; sensitive financial, booking and administrative workflows keep their normal human approvals.</div>
        @can('update setting')<button type="submit" class="btn btn-primary" disabled><i class="fas fa-save mr-1"></i> Save AI Settings</button>@endcan
        <span class="ml-2 text-muted" role="status" data-ai-settings-status></span>
      </form>
    </div>
  </div>
</div>
@push('script')
<script src="{{ asset('js/erp-assistant-settings.js') }}?v=1"></script>
@endpush
