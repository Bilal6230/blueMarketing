@php
    $assistantDisplayName = app(\App\Services\Assistant\AssistantSettings::class)->displayName();
@endphp
<div id="erp-assistant" data-ai-layout="floating" hidden
     data-drag-scope="{{ hash_hmac('sha256', 'erp-ai-position:'.Auth::id(), config('app.key')) }}"
     data-status="{{ route('erp-assistant.status') }}" data-command="{{ route('erp-assistant.command') }}"
     data-document-upload="{{ route('erp-assistant.documents.upload') }}" data-document-preview="{{ route('erp-assistant.documents.preview') }}" data-document-remove="{{ route('erp-assistant.documents.remove') }}"
     data-audio="{{ route('erp-assistant.audio') }}" data-normalize="{{ route('erp-assistant.normalize') }}" data-tasks="{{ route('employee-tasks.index',[],false) }}"
     data-schedules="{{ route('employee-task-recurrences.index',[],false) }}">
  <button type="button" class="erp-ai-float" data-ai-toggle aria-label="Open {{ $assistantDisplayName }}" aria-expanded="false" aria-controls="erp-ai-panel" aria-describedby="erp-ai-drag-help" aria-keyshortcuts="ArrowLeft ArrowRight ArrowUp ArrowDown Shift+ArrowLeft Shift+ArrowRight Shift+ArrowUp Shift+ArrowDown Home" title="Open {{ $assistantDisplayName }} · Drag to move">@include('admin.partials.erp-assistant-mascot')<span class="erp-ai-indicator"></span></button>
  <span id="erp-ai-drag-help" class="erp-ai-drag-help">Drag to move {{ $assistantDisplayName }}. With focus on this button, use arrow keys to move, Shift and arrow keys to move farther, or Home to reset the position. Press Enter or Space to open or close.</span>
  <button type="button" class="erp-ai-sidebar-launch" data-ai-sidebar aria-label="Open {{ $assistantDisplayName }} sidebar" title="Open {{ $assistantDisplayName }} sidebar" aria-expanded="false" aria-controls="erp-ai-panel"><i class="fas fa-columns" aria-hidden="true"></i><span>AI</span></button>
  <section id="erp-ai-panel" class="erp-ai-panel" aria-label="{{ $assistantDisplayName }} AI assistant" hidden>
    <header class="erp-ai-header"><span class="erp-ai-avatar">@include('admin.partials.erp-assistant-mascot')</span>
      <div class="erp-ai-heading"><strong data-ai-name>{{ $assistantDisplayName }}</strong><small data-ai-mode>ERP Assistant</small></div>
      <button type="button" class="erp-ai-icon erp-ai-layout-switch" data-ai-layout-switch title="Expand to sidebar" aria-label="Expand to sidebar" aria-pressed="false"><i class="fas fa-expand-alt" aria-hidden="true"></i></button>
      <button type="button" class="erp-ai-icon" data-ai-reset title="Clear draft" aria-label="Clear draft"><i class="fas fa-redo-alt"></i></button>
      <button type="button" class="erp-ai-icon" data-ai-toggle aria-label="Close {{ $assistantDisplayName }}"><i class="fas fa-minus"></i></button>
    </header>
    <div class="erp-ai-notice" data-ai-notice></div>
    <div class="erp-ai-messages" data-ai-messages role="log" aria-live="polite"></div>
    <div class="erp-ai-examples" data-ai-choice hidden aria-label="Choose task type">
      <button type="button" class="erp-ai-chip" data-ai-example="Simple">Simple task</button>
      <button type="button" class="erp-ai-chip" data-ai-example="Scheduled">Scheduled task</button>
    </div>
    <div class="erp-ai-examples" data-ai-task-examples>
      <button type="button" class="erp-ai-chip" data-ai-example="Show employee tasks">Tasks</button>
      <button type="button" class="erp-ai-chip" data-ai-example="Create a task">New task</button>
      <button type="button" class="erp-ai-chip" data-ai-example="Show schedules">Schedules</button>
    </div>
    <div class="erp-ai-examples"><button type="button" class="erp-ai-chip" data-ai-example="Open dashboard">Dashboard</button></div>
    <button type="button" class="erp-ai-review" data-ai-review hidden><i class="fas fa-check-circle mr-1"></i> Review &amp; Save</button>
    <div class="erp-ai-documents" data-ai-documents hidden aria-label="Uploaded documents">
      <div class="erp-ai-document-info">Choose extracted file parts to include with your next instruction. In live mode, selected text is sent to the configured AI provider; uploads alone do not call AI.</div>
      <div data-ai-document-list></div>
      <pre class="erp-ai-document-preview" data-ai-document-preview hidden tabindex="0" aria-label="Extracted file text"></pre>
    </div>
    <form data-ai-form data-ajax="off" novalidate class="erp-ai-composer">
      <button type="button" data-ai-mic class="erp-ai-mic" title="Start or stop hands-free voice" aria-label="Start hands-free voice session"><i class="fas fa-microphone"></i></button>
      <button type="button" data-ai-attach class="erp-ai-mic" title="Attach a document (Excel, Word, PDF, CSV, text, JSON, image; up to 10 MB)" aria-label="Attach a document"><i class="fas fa-paperclip"></i></button>
      <input type="file" data-ai-file hidden accept=".csv,.tsv,.xlsx,.docx,.pdf,.txt,.md,.log,.json,.jpg,.jpeg,.png,.webp" aria-label="Select a document">
      <textarea name="command" maxlength="2000" rows="2" aria-label="Command" placeholder="Type or speak a command…"></textarea>
      <button type="submit" aria-label="Send command" class="erp-ai-send"><i class="fas fa-paper-plane"></i></button>
    </form>
    <div class="erp-ai-footer"><div data-ai-state role="status"></div></div>
  </section>
</div>
<link rel="stylesheet" href="{{ asset('css/erp-assistant.css') }}?v=3">
<link rel="stylesheet" href="{{ asset('css/erp-assistant-mascot.css') }}?v=1">
<link rel="stylesheet" href="{{ asset('css/erp-assistant-drag.css') }}?v=1">
<script src="{{ asset('js/erp-assistant-mascot.js') }}?v=1"></script>
<script src="{{ asset('js/erp-assistant-drag.js') }}?v=2"></script>
<script src="{{ asset('js/erp-assistant-module-forms.js') }}?v=5"></script>
<script src="{{ asset('js/erp-assistant-directory-queries.js') }}?v=2"></script>
<script src="{{ asset('js/erp-assistant-voice.js') }}?v=5"></script>
<script src="{{ asset('js/erp-assistant.js') }}?v=15"></script>
