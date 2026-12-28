@extends('admin.layouts.master')

@section('content')
@if(request()->boolean('embed'))
<style>
html,body{margin:0!important;padding:0!important;overflow-x:hidden!important;background:white!important}
.main-sidebar,.main-header,.main-footer,.navbar,.control-sidebar,#load_screen,.preloader{display:none!important;visibility:hidden!important;pointer-events:none!important}
.main-content.page-content{margin:0!important;padding:0!important;min-height:0!important;width:100%!important;max-width:100%!important;position:static!important}
html body.sidebar-mini.sidebar-collapse .main-content.page-content>.content-wrapper,
html body.sidebar-collapse .main-content.page-content>.content-wrapper,
html body.sidebar-mini .main-content.page-content>.content-wrapper,
html body .main-content.page-content>.content-wrapper{margin:0!important;padding:0!important;left:0!important;right:auto!important;width:100%!important;max-width:100%!important;min-height:0!important;box-sizing:border-box!important}
.content-wrapper>.content,.content-wrapper>.content>.container-fluid{padding:0!important;margin:0!important;max-width:100%!important;width:100%!important}
.content-wrapper .card{margin:0!important;border:0!important;box-shadow:none!important;border-radius:0!important}
.content-wrapper .card-header{display:none!important}
.content-wrapper .card-body{padding:14px 18px 20px!important}
#journalForm .row{row-gap:9px}
#journalForm label{font-size:13px;font-weight:700}
#journalForm .form-control{min-height:34px;font-size:13px}
@media(max-width:720px){.content-wrapper .card-body{padding:10px!important}}
</style>
@endif

    <div class="content-wrapper">
        <div class="content">
            <div class="container-fluid mt-1">
                <div class="card shadow-lg border-0">
                    <div class="card-header bg-warning text-white">
                        <h4 class="mb-0">{{ $title }}</h4>
                    </div>
                    <div class="card-body">
                        @if($readOnly ?? false)
                            <div class="alert alert-info mb-3" role="status">
                                <strong>Approved Commission Voucher — View only.</strong>
                                The voucher has been posted to the ledgers. Its accounting entries are
                                protected from direct editing; use the authorized correction/reversal
                                workflow to change a posted voucher.
                            </div>
                        @endif
                        <form id="journalForm" novalidate enctype="multipart/form-data" action="{{ route('commision.voucher.update', request()->boolean('embed') ? ['id'=>$voucher->id,'embed'=>1] : ['id'=>$voucher->id]) }}" method="POST">
                            @csrf
                            @method('PUT')
                            <fieldset @if($readOnly ?? false) disabled @endif>
                            <!-- Voucher Details -->
                            <div class="row mb-4">
                                <div class="col-sm-4">
                                    <div class="input-group">
                                        <label class="fbox">Voucher No.</label>
                                        <div class="input-group">
                                            <input type="text" value="1" name="action" hidden />
                                            <input type="text" class="form-control" name="voucher_number"
                                                value="{{ \App\Services\Finance\CommissionVoucherNumber::display($voucher->voucher_number) }}"
                                                autocomplete="off" readonly>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-sm-4">
                                    <div class="input-group">
                                        <label class="fbox">Reference</label>
                                        <div class="input-group">
                                            <input type="text"
                                                class="form-control @error('reference') is-invalid @enderror"
                                                name="reference" value="{{ $voucher->reference }}" autocomplete="off">
                                            @error('reference')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                </div>
                                <div class="col-sm-4">
                                    <div class="input-group">
                                        <label class="fbox">Date</label>
                                        <div class="input-group">
                                            <input type="text" name="date" class="date form-control"
                                                value="{{ $voucher->date }}" data-input>
                                            <input type="hidden" id="hiddenDate" name="hiddenDate">
                                            @error('date')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Description -->
                            <div class="row mb-4">
                                <div class="col-md-12">
                                    <label for="description" class="form-label"><strong>Description</strong></label>
                                    <textarea id="description" name="description" class="form-control" rows="3" required>{{ $voucher->description }}</textarea>
                                </div>
                            </div>

@php
    $selectedAgreementIds = $voucher->details->pluck('booking_dealer_agreement_id')->filter()->unique()->values();
@endphp
@if($selectedAgreementIds->count()>1)<div class="alert alert-warning">This voucher has multiple booking agreements. Reviewed correction is required.</div>@endif
                            <div class="row align-items-start">
                                <div class="col-12 col-md-4">
                                    @include('admin.reports.vouchers.partials.commission-supporting-documents')
                                </div>
                                <div class="col-12 col-md-8">
                                    @include('admin.reports.vouchers.partials.commission-booking-selector')
                                </div>
                            </div>
                            <!-- Dynamic Table for Journal Entries -->
                            <div class="table-responsive mb-4">
                                <table class="table table-bordered fvc-entry-table" id="journalTable">
                                    <thead class="bg-warning text-white">
                                        <tr>
                                            <th>Account</th>
                                            <th>Sub-Account</th>
                                            <th>Description</th>
                                            <th>Debit</th>
                                            <th>Credit</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($voucher->details as $index => $detail)
                                            <tr>
                                                <td>
                                                    <input type="hidden" name="detail_ids[]" value="{{ $detail->id }}">
                                                    @if($linkedCommission ?? false)
                                                    <input type="hidden" name="accounts[]" value="{{ $detail->account->head_accounting_id }}">
                                                    <span>{{ $detail->account->headAccounting->name ?? 'Unavailable' }}</span>
                                                    @else
                                                    <select name="accounts[]" class="form-control account-select fvc-tom-select"
                                                        required>
                                                        <option value="">Select Account</option>
                                                        @foreach ($accounts as $account)
                                                            <option value="{{ $account->head_accounting_id }}"
                                                                {{ $detail->account->head_accounting_id == $account->head_accounting_id ? 'selected' : '' }}>
                                                                {{ $account->headAccounting->name }}
                                                            </option>
                                                        @endforeach
                                                    </select>
                                                    @endif
                                                </td>
                                                <td>
                                                    @if($linkedCommission ?? false)
                                                    <input type="hidden" name="sub_accounts[]" value="{{ $detail->account->id }}">
                                                    <span>{{ $detail->account->subheadAccounting->name ?? 'Unavailable' }}</span>
                                                    @else
                                                    @php
                                                        $headSubHeadAccounts = App\Models\ProjectHeadSubhead::with([
                                                            'subheadAccounting',
                                                            'headAccounting',
                                                        ])
                                                            ->where([
                                                                'head_accounting_id' =>
                                                                    $detail->account->head_accounting_id,
                                                            ])
                                                            ->where(['project_id' => $selectedProjectId])
                                                            ->get();
                                                    @endphp
                                                    <select name="sub_accounts[]"
                                                        class="form-control sub-account-select fvc-tom-select" required>
                                                        <option value="">Select Sub-Account</option>
                                                        @if ($detail->account)
                                                            @foreach ($headSubHeadAccounts as $subheadaccount)
                                                                <option value="{{ $subheadaccount->id }}"
                                                                    {{ $detail->account->subhead_accounting_id == $subheadaccount->subheadAccounting->id ? 'selected' : '' }}>
                                                                    {{ $subheadaccount->subheadAccounting->name ?? 'N/A' }}
                                                                </option>
                                                            @endforeach
                                                        @endif
                                                    </select>
                                                    @endif
                                                </td>
                                                <td>
                                                    <input type="text" name="line_description[]" class="form-control"
                                                        value="{{ $detail->description }}">
                                                </td>
                                                <td>
                                                    <input type="number" name="credit[]" class="form-control"
                                                        step="0.01" value="{{ $detail->credit }}" @readonly(($linkedCommission ?? false) && bccomp((string)$detail->credit,'0',2)===0)>
                                                </td>
                                                <td>
                                                    <input type="number" name="debit[]" class="form-control" step="0.01"
                                                        value="{{ $detail->debit }}" @readonly(($linkedCommission ?? false) && bccomp((string)$detail->debit,'0',2)===0)>
                                                </td>

                                                
<td>
                                                    @unless($linkedCommission ?? false)
                                                    <button type="button" class="btn btn-success btn-sm add-row">
                                                        <i class="fas fa-plus"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-danger btn-sm remove-row">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                    @endunless
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <td colspan="3" class="text-end"><strong>Total:</strong></td>
                                            <td><input type="text" id="totalCredit" class="form-control"
                                                    value="{{ $voucher->total_credit }}" readonly></td>
                                            <td><input type="text" id="totalDebit" class="form-control"
                                                    value="{{ $voucher->total_debit }}" readonly></td>
                                            <td></td>
                                        </tr>
                                    </tfoot>
                                </table>
                            <div class="form-group mt-2">
                                <label for="journalAmountWords" class="fbox">Amount in Words</label>
                                <input id="journalAmountWords" class="form-control" type="text"
                                    placeholder="Amount in words will appear automatically" disabled readonly
                                    style="background:#f1f5f9;color:#20364d;font-size:15px;font-weight:600;opacity:1">
                            </div>
                            </div>

                            <!-- Submit Button -->
                            @unless($readOnly ?? false)
                            <div class="text-center">
                                <button type="submit" class="btn btn-warning">
                                    <i class="fas fa-save"></i> Update Commision Voucher
                                </button>
                            </div>
                            @endunless
                            </fieldset>
                        </form>
                        @if($canApproveDraft ?? false)
                            @can('finance cv approve')
                                <form id="commissionApproveForm" novalidate action="{{ route('commision.voucher.approve', request()->boolean('embed') ? ['id'=>$voucher->id,'embed'=>1] : ['id'=>$voucher->id]) }}" method="POST" class="text-center mt-3">
                                    @csrf
                                    <input type="hidden" name="request_key" value="{{ old('request_key', (string) \Illuminate\Support\Str::uuid()) }}">
                                    <button type="submit" class="btn btn-success">Approve saved voucher and post</button>
                                </form>
                            @endcan
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection



@section('js')
<script src="{{ asset('js/commission-action-feedback.js') }}?v=2"></script>
<script src="{{ asset('js/commission-booking-selector.js') }}?v=7"></script>
    <script>
        $(document).ready(function() {
            var fvcFeedback=$.financeVoucherFeedback;
            function updateSelects($scope){
                if(fvcFeedback)fvcFeedback.enhanceSelects($scope.find('select.fvc-tom-select'));
            }
            updateSelects($('#journalForm'));
            @if($readOnly ?? false)
            // Dynamic TomSelect controls also need explicit disabling. This
            // is UX-only; the server still rejects posted voucher mutations.
            $('#journalForm').find('select.fvc-tom-select').each(function(){
                $(this).prop('disabled',true);
                if(this.tomselect)this.tomselect.disable();
            });
            @endif
            // Add a new row to the table
            $(document).on('click', '.add-row', function() {
                const newRow = `
                <tr>
                    <td>
                                    <input type="hidden" name="detail_ids[]" value="">
                        <select name="accounts[]" class="form-control account-select fvc-tom-select" required>
                            <option value="">Select Account</option>
                            @foreach ($accounts as $account)
                                <option value="{{ $account->head_accounting_id }}">{{ $account->headAccounting->name }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td>
                        <select name="sub_accounts[]" class="form-control sub-account-select fvc-tom-select" required>
                            <option value="">Select Sub-Account</option>
                        </select>
                    </td>
                    <td><input type="text" name="line_description[]" class="form-control"></td>
                    <td><input type="number" name="credit[]" class="form-control" step="0.01"></td>
                    <td><input type="number" name="debit[]" class="form-control" step="0.01"></td>
                    
<td>
                        <button type="button" class="btn btn-danger btn-sm remove-row">
                            <i class="fas fa-trash"></i>
                        </button>
                    </td>
                </tr>`;
                var $newRow=$(newRow);

                $('#journalTable tbody').append($newRow);
                updateSelects($('#journalTable tbody tr:last'));
            });

            // Remove a row from the table
            $(document).on('click', '.remove-row', function() {
                $(this).closest('tr').find('select.fvc-tom-select').each(function(){if(this.tomselect)this.tomselect.destroy();});
                $(this).closest('tr').remove();
                calculateTotals();
            });

            // Update Total Debit and Credit
            $(document).on('input', 'input[name="debit[]"], input[name="credit[]"]', function() {
                calculateTotals();
            });

            // Calculate Totals
            function calculateTotals() {
                let totalDebit = 0;
                let totalCredit = 0;

                $('input[name="debit[]"]').each(function() {
                    totalDebit += parseFloat($(this).val()) || 0;
                });
                $('input[name="credit[]"]').each(function() {
                    totalCredit += parseFloat($(this).val()) || 0;
                });

                $('#totalDebit').val(totalDebit.toFixed(2));
                $('#totalCredit').val(totalCredit.toFixed(2));
                var wordingAmount=totalDebit>0 ? totalDebit : totalCredit;
                $('#journalAmountWords').val(wordingAmount>0 && window.numberToWords
                    && typeof numberToWords.toWords==='function' ? numberToWords.toWords(wordingAmount) : '');
            }

            $(function(){ calculateTotals(); });

            $('#journalForm,#commissionApproveForm').on('submit.cvWrite',function(event){
                event.preventDefault();
                const $form=$(this),$button=$form.find('button[type="submit"]');
                if($form.data('fvc-busy'))return;
                const approving=this.id==='commissionApproveForm';
                const feedback=$.blueUiFeedback;
                if(!feedback.validate($form))return;
                if(!approving&&Number($('#totalDebit').val())!==Number($('#totalCredit').val())){
                    $.cvActionFeedback.invalid('Debit and credit totals must match.',$form.find('[name="debit[]"]').first());
                    return;
                }
                $form.data('fvc-busy',true);
                const label=$button.prop('disabled',true).html();
                function finish(){$form.removeData('fvc-busy');$button.prop('disabled',false).html(label);}
                feedback.confirm({
                    title:approving?'Approve Commission Voucher?':'Update Commission Voucher?',
                    confirmText:approving?'Approve and Post':'Update Voucher'
                }).then(function(confirmed){
                    if(!confirmed){finish();return;}
                    $button.text('Processing?');
                    $.ajax({url:$form.attr('action'),type:'POST',data:new FormData($form[0]),processData:false,
                        contentType:false,dataType:'json',headers:{Accept:'application/json'}})
                    .done(function(response){
                        if(!response||response.status!=='success'){
                            feedback.notify('error','The server did not confirm the voucher action.');
                            return;
                        }
                        if(window.parent!==window&&window.parent.jQuery){
                            window.parent.jQuery(window.parent.document).trigger('finance:commission-saved',[response]);
                        }else{
                            feedback.notify('success',response.message||'Commission voucher saved.').then(function(){
                                window.location.assign(response.redirect||@json(route('commision.voucher.index')));
                            });
                        }
                    }).fail(function(xhr){
                        feedback.failure($form,xhr,approving?'Commission approval failed.':'Commission voucher could not be updated.');
                    }).always(finish);
                },finish);
            });

            // Fetch Sub-Accounts dynamically via AJAX when account is selected
            $(document).on('change', '.account-select', function() {
                const accountID = $(this).val();
                const subAccountSelect = $(this).closest('tr').find('.sub-account-select');
                if(subAccountSelect[0]&&subAccountSelect[0].tomselect)subAccountSelect[0].tomselect.destroy();

                if (accountID) {
                    $.ajax({
                        url: '{{ route('get_account') }}',
                        type: 'POST',
                        dataType: 'json',
                        data: {
                            projectID: @json((int) $selectedProjectId),
                            accountID: accountID,
                            action: 'get_child',
                            active_only: true,
                            _token: '{{ csrf_token() }}' // CSRF token for Laravel
                        },
                        success: function(response) {
                            // Clear and populate the sub-account dropdown
                            subAccountSelect.empty().append(
                                '<option value="">Select Sub-Account</option>');

                            if (response.length > 0) {
                                $.each(response, function(index, item) {
                                    if (item.subhead_accounting) {
                                        subAccountSelect.append('<option value="' + item
                                            .id + '">' + item.subhead_accounting
                                            .name + '</option>');
                                    }
                                });
                            } else {
                                alert('No sub-accounts found for the selected account.');
                            }
                        },
                        error: function(xhr, status, error) {
                            if(fvcFeedback)fvcFeedback.toast('error','Unable to load sub-accounts.');
                        },
                        complete: function(){updateSelects(subAccountSelect.closest('tr'));}
                    });
                } else {
                    // Reset the sub-account dropdown if no account is selected
                    subAccountSelect.empty().append('<option value="">Select Sub-Account</option>');
                    updateSelects(subAccountSelect.closest('tr'));
                }
            });
        });
    </script>
@endsection
