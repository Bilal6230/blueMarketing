{{-- All known tab adapters are loaded once; fragment responses contain no executable script. --}}
<script src="{{ asset('js/modern-account-directory.js') }}?v=plot-workspace-1"></script>
<script src="{{ asset('js/booking-proposal-editor.js') }}?v=8"></script>
<script src="{{ asset('js/booking-cancellation.js') }}?v=2"></script>
@include('admin.booking.partials.workspace-proposal-script')
@include('admin.booking.partials.workspace-draft-script')
@include('admin.booking.partials.workspace-sale-script')
<script src="{{ asset('js/booking-workspace.js') }}?v=1"></script>
