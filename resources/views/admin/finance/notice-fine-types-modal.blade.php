<div class="modal fade bm-user-modal" id="notice-fine-modal" tabindex="-1" aria-labelledby="notice-fine-title">
 <div class="modal-dialog modal-dialog-centered modal-lg"><div class="modal-content">
  <div class="modal-header"><h5 class="modal-title" id="notice-fine-title">Project Notice Fine Types</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
  <form id="notice-fine-form" method="POST" action="{{ route('setting.notice-fine-types.save') }}" data-url="{{ route('setting.notice-fine-types.show') }}" data-ajax="off" novalidate>
   @csrf
   <input type="hidden" name="project_id">
   <input type="hidden" name="version">
   <div class="modal-body" style="max-height:60vh;overflow:auto">
    <p class="text-muted">Select only verified penalty charge types for the selected project. This changes financial notice classification, not existing vouchers or ledger amounts.</p>
    <p id="notice-fine-state" aria-live="polite" class="text-muted">Loading project charge types…</p>
    <fieldset id="notice-fine-fields" disabled>
     <legend class="h6">Fine policy *</legend>
     <div class="custom-control custom-radio mb-2"><input class="custom-control-input" type="radio" name="mode" id="notice-fine-selected" value="selected" required><label class="custom-control-label" for="notice-fine-selected">Use selected penalty charge types</label></div>
     <div class="custom-control custom-radio mb-3"><input class="custom-control-input" type="radio" name="mode" id="notice-fine-none" value="none" required><label class="custom-control-label" for="notice-fine-none">I confirm this project has no penalty charge types</label></div>
     <div class="form-group" id="notice-fine-selection">
      <label for="notice-fine-search">Available project charge types</label>
      <input type="search" id="notice-fine-search" class="form-control mb-2" placeholder="Filter charge types" autocomplete="off">
      <div id="notice-fine-options" class="border rounded p-2" style="max-height:230px;overflow:auto"></div>
      <small id="notice-fine-count" aria-live="polite" class="text-muted"></small>
     </div>
    </fieldset>
    <button type="button" class="btn btn-outline-secondary btn-sm d-none" id="notice-fine-retry">Retry loading</button>
   </div>
   <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary" disabled>Save Mapping</button></div>
  </form>
 </div></div>
</div>
@push('script')
<script src="{{ asset('js/notice-fine-mapping.js') }}?v=1"></script>
@endpush
