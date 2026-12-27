<div class="tab-pane settings-fill-tab {{ $financialMappingTabActive ? 'active' : '' }}" id="financial-account-mapping" data-settings-direct="1">
<style>
#financial-account-mapping .fam-shell{display:flex;flex-direction:column;height:100%;min-height:0;gap:12px}
#financial-account-mapping .fam-card{border:1.5px solid #b0c5d9;border-radius:9px;overflow:hidden;display:flex;flex-direction:column;flex:1;min-height:0}
#financial-account-mapping .fam-scroll{overflow:auto;flex:1;min-height:0}
#financial-account-mapping table{width:100%;font-size:14px;margin:0;border-collapse:separate;border-spacing:0}
#financial-account-mapping th{position:sticky;top:0;background:#eaf2f9;z-index:1;font-size:13px;color:#304a6c}
#financial-account-mapping th,#financial-account-mapping td{padding:12px;border:1px solid #c3cfdb;vertical-align:middle}
#financial-account-mapping tbody tr:nth-child(even){background:#edf3f9}
#fam-modal .ts-wrapper{width:100%;border:0;padding:0}
#fam-modal .ts-control{min-height:38px;border:1px solid #b6c9da;border-radius:6px}
#fam-modal select.tomselected{display:none!important}
.fam-dropdown{z-index:1100!important}
#financial-account-mapping tr.fam-target td{background:#fff2cc;border-top:2px solid #d69e26;border-bottom:2px solid #d69e26}
</style>
@if(!$financialMappingReady)
 <div class="alert alert-warning">Financial account mapping migration is required.</div>
@elseif(!$canManageFinanceSettings)
 <div class="alert alert-info">Select your authorized project to configure financial accounts.</div>
@else
 <div class="fam-shell">
  <div class="d-flex align-items-start justify-content-between flex-wrap"><div><h4 class="settings-section-title mb-1">Financial Account Mapping</h4><p class="text-muted mb-0">Link accounts used automatically by financial transactions for the selected project.</p></div><button type="button" class="btn btn-sm btn-outline-primary" id="notice-fine-configure">Notice Fine Types</button></div>
  <div class="fam-card">
   <div class="d-flex align-items-center justify-content-between p-3 border-bottom bg-light"><strong>Financial Posting Accounts</strong><small id="fam-count" class="text-muted"></small></div>
   <div class="fam-scroll"><table><thead><tr><th>Account Purpose</th><th>Head Account</th><th>Sub Head Account</th><th>Status</th><th class="text-center">Action</th></tr></thead><tbody>
    @foreach($financialMappingLabels as $key=>$label)
     @php($linked=$financialMappingOptions->firstWhere('id',(int)$financialMappingValues->get($key)))
     <tr data-role="{{ $key }}" data-mapping="{{ $linked?->id ?? '' }}">
      <td><strong class="fam-label">{{ $label }}</strong><div class="text-muted small fam-help">{{ match($key) {
'labour.payable'=>'Records direct labour wages payable when no contractor is selected.',
'stock.inventory'=>'Records inventory value for stock transactions.',
'dealer.commission_group'=>'Select an account under the liability Head used to create new dealer commission accounts.',
'booking.advance'=>'Holds customer advances before booking approval.',
'booking.advance_cash'=>'Used for automatic cash receipts and refunds in booking.',
'booking.sales'=>'Records residential property sales. Existing posted sale accounts are preserved.',
'booking.sales_commercial'=>'Records commercial property sales. Link a distinct active account before approving a commercial booking.',
'booking.receivable'=>'Select an account under the head used for customer-specific booking receivables.',
'booking.deduction'=>'Records deductions charged during cancellation.',
'booking.resale_profit'=>'Records project profit from property resale.',
'booking.party_profit'=>'Records profit due to the previous buyer.',
'booking.transfer_fee'=>'Records property transfer fee income.',
'booking.broker'=>'Select an account under the Head used for booking brokers.',
'booking.old_sale'=>'Select an account under the Head used for previous buyers.',
'extra_charge.receivable'=>'Template account for customer-specific additional charge receivables.',
'extra_charge.income'=>'Records additional charge income.',
'extra_charge.cash'=>'Used for cash settlement of additional charges.',
'extra_charge.bank'=>'Used for bank settlement of additional charges.',
default=>'Account used automatically for this operation.'
} }}</div></td>
      <td class="fam-head">{{ $linked?->headAccounting?->name ?? '—' }}</td><td class="fam-sub">{{ $linked?->subheadAccounting?->name ?? '—' }}</td>
      <td><span class="fam-status badge badge-{{ $linked ? 'success' : 'warning' }}">{{ $linked ? 'Configured' : 'Not configured' }}</span></td>
      <td class="text-center"><button type="button" class="btn btn-sm btn-outline-primary fam-edit">{{ $linked ? 'Edit Account' : 'Link Account' }}</button></td>
     </tr>
    @endforeach
   </tbody></table></div>
  </div>
 </div>
 <div class="modal fade" id="fam-modal" tabindex="-1" aria-labelledby="fam-title" aria-hidden="true"><div class="modal-dialog modal-lg"><div class="modal-content">
  <div class="modal-header bg-light"><h5 class="modal-title" id="fam-title">Link Account</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
  <form id="fam-form" data-ajax="off" novalidate method="POST" action="{{ route('setting.financial-account-mapping.save') }}">@csrf
   <input type="hidden" name="account_key">
   <div class="modal-body"><p class="text-muted" id="fam-help"></p><div class="row">
    <div class="col-md-6 mb-3"><label for="fam-head">Head Account *</label><select id="fam-head" name="fam_head" required><option value="">Search Head Account</option>@foreach($financialMappingOptions->unique('head_accounting_id')->sortBy(fn($a)=>$a->headAccounting->name) as $a)<option value="{{ $a->head_accounting_id }}">{{ $a->headAccounting->name }}</option>@endforeach</select></div>
    <div class="col-md-6 mb-3"><label for="fam-sub">Sub Head Account *</label><select id="fam-sub" name="account_mapping_id" required><option value="">Search Sub Head Account</option>@foreach($financialMappingOptions as $a)<option value="{{ $a->id }}" data-head="{{ $a->head_accounting_id }}">{{ $a->subheadAccounting->name }}</option>@endforeach</select></div>
   </div><small class="text-muted">Choose either account first. The other field will update automatically.</small></div>
   <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">Save Mapping</button></div>
  </form>
 </div></div></div>
 @include('admin.finance.notice-fine-types-modal')
@endif
</div>
@push('script')
<script src="{{ asset('js/settings-financial-mapping.js') }}?v=2"></script>
@endpush
