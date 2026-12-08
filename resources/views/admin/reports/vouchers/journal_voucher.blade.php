@extends('admin.layouts.master')

@section('content')
@if(request()->boolean('embed'))
<style>
.main-sidebar,.main-header,.main-footer,.navbar,.control-sidebar,#load_screen,.preloader{display:none!important;visibility:hidden!important;pointer-events:none!important}
html,body{width:100%!important;min-width:0!important;margin:0!important;padding:0!important;overflow-x:hidden!important;background:#fff!important}
.wrapper{margin:0!important;padding:0!important;width:100%!important;max-width:none!important;min-height:0!important}
.main-content.page-content{margin:0!important;margin-left:0!important;left:0!important;right:0!important;padding:0!important;width:100%!important;max-width:none!important;min-height:0!important;height:auto!important;overflow:visible!important}
body.sidebar-collapse .main-content.page-content,body.sidebar-mini .main-content.page-content{margin-left:0!important}
/* AdminLTE sidebar-collapse offsets .content-wrapper by ~4.6rem.
   Override the exact high-specificity layout selector only for embed=1. */
html body.sidebar-mini.sidebar-collapse .main-content.page-content > .content-wrapper,
html body.sidebar-collapse .main-content.page-content > .content-wrapper,
html body.sidebar-mini .main-content.page-content > .content-wrapper,
html body .main-content.page-content > .content-wrapper{
    margin-left:0!important;margin-right:0!important;
    left:0!important;right:0!important;transform:none!important;
    width:100%!important;max-width:100%!important;
    float:none!important;box-sizing:border-box!important;
}
html body .main-content.page-content > .content-wrapper > .content,
html body .main-content.page-content > .content-wrapper > .content > .container-fluid{
    margin-left:0!important;margin-right:0!important;
    padding-left:0!important;padding-right:0!important;
    width:100%!important;max-width:100%!important;box-sizing:border-box!important;
}
html body .main-content.page-content > .content-wrapper .card-body{
    box-sizing:border-box!important;max-width:100%!important;
}
.content-wrapper{margin:0!important;padding:0!important;width:100%!important;max-width:none!important;min-height:0!important;background:#fff!important}
.content-wrapper>.content,.content-wrapper>.content>.container-fluid{margin:0!important;padding:0!important;width:100%!important;max-width:none!important}
.content-wrapper .card{width:100%!important;max-width:none!important;margin:0!important;border:0!important;border-radius:0!important;box-shadow:none!important}
.content-wrapper .card-header{display:none!important}
.content-wrapper .card-body{padding:14px 18px 22px!important}
#journalForm{width:100%!important;max-width:none!important;margin:0!important}
#journalForm>.row{margin-left:-6px!important;margin-right:-6px!important;margin-bottom:13px!important}
#journalForm>.row>[class*="col-"]{padding-left:6px!important;padding-right:6px!important}
#journalForm .input-group{display:flex!important;flex-direction:column!important;width:100%!important;min-width:0!important}
#journalForm .input-group>.form-control,#journalForm .input-group>input{width:100%!important;max-width:100%!important;flex:0 0 auto!important}
#journalForm .fbox,#journalForm label{font-size:13px!important;font-weight:700!important;color:#203758!important;margin-bottom:5px!important}
#journalForm .form-control{font-size:14px!important;min-height:34px;border-radius:5px!important}
#journalForm textarea{min-height:75px!important;resize:vertical}
#journalForm .table-responsive{width:100%!important;margin:0 0 12px!important;overflow-x:auto!important}
#journalForm #journalTable{width:100%!important;min-width:760px!important;table-layout:fixed!important;margin-bottom:0!important;font-size:13px}
#journalForm #journalTable th{background:#e8f1ff!important;color:#203758!important;border-bottom:2px solid #087cff!important;vertical-align:middle!important;padding:9px 6px!important}
#journalForm #journalTable td{vertical-align:middle!important;padding:6px!important}
#journalForm #journalTable td .form-control{min-width:0!important;width:100%!important}
#journalForm #journalTable .btn{padding:5px 8px!important;font-size:13px!important}
#journalForm>.text-center{text-align:right!important;margin:0!important;padding-top:10px!important;border-top:1px solid #e3eaf6}
#journalForm>.text-center .btn-primary{background:#0876ef!important;border-color:#0876ef!important}
@media(max-width:720px){.content-wrapper .card-body{padding:10px!important}#journalForm #journalTable{min-width:760px!important}}
</style>
@endif
    <div class="content-wrapper">
        <div class="content">
            <div class="container-fluid mt-1">
                <div class="card shadow-lg border-0">
                    <div class="card-header bg-primary text-white">
                        <h4 class="mb-0">{{ $title }}</h4>
                    </div>
                    <div class="card-body">
                        @if ($errors->any())
                            <div class="alert alert-danger" role="alert">
                                <strong>Journal voucher could not be saved:</strong>
                                <ul class="mb-0">
                                    @foreach ($errors->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                        @if($journalPilotApprovalBlocked ?? false)
                            <div class="alert alert-warning" role="alert">
                                This project requires Journal Voucher approval. Direct posting through
                                the isolated V2 pilot is not enabled. Create / posting is unavailable
                                until the approval-aware V2 workflow is configured.
                            </div>
                        @endif
                        <form id="journalForm" novalidate data-journal-editor="create" data-journal-register="{{ route($type === 'SV' ? 'sales.voucher.index' : 'journal.voucher.index') }}" novalidate action="{{ $type === 'SV' ? route('sales.voucher.store') : route('journal.voucher.store') }}" method="POST">
                            <div class="alert alert-danger d-none journal-feedback-unavailable" role="alert">Shared confirmation is unavailable. Refresh before saving.</div>
                            @csrf
                            {{-- A stable key for this rendered form; browser retries reuse it.
                                 Legacy installs without metadata keep the old no-key path. --}}
                            @if ($financeRetryReady ?? false)
                                <input type="hidden" name="idempotency_key" value="{{ $financeRetryKey }}">
                            @endif
                            <!-- Voucher Details -->
                            <div class="row mb-4">
                                <div class="col-sm-4">
                                    <div class="input-group">
                                        <label class="fbox">Voucher No.</label>
                                        <div class="input-group">
                                            <input type="text" value="1" name="action" hidden />
                                            <input type="text" class="form-control " name="voucher_number"
                                                value="{{ $type }}-{{ $type === 'JV' ? str_pad((string)($previewVoucherNumber ?? (getLastJvVNumber() + 1)),7,'0',STR_PAD_LEFT) : ($previewVoucherNumber ?? 1) }}"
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
                                                name="reference" value="{{ old('reference') }}" autocomplete="off">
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
                                            <input type="text" name="date" class="date form-control" value="{{ old('date') }}" data-input>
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
                                    <textarea id="description" name="description" class="form-control" rows="3" required>{{ old('description') }}</textarea>
                                </div>
                            </div>

                            <!-- Dynamic Table for Journal Entries -->
                            <div class="table-responsive mb-4">
                           <table class="table table-bordered fvc-entry-table" id="journalTable" style="table-layout: fixed;">

    <colgroup>
        <col style="width: 15%">  <!-- Account (DECREASED) -->
        <col style="width: 15%">  <!-- Sub-Account (DECREASED) -->
        <col style="width: 35%">  <!-- Description (INCREASED) -->
        <col style="width: 10%">  <!-- Debit -->
        <col style="width: 10%">  <!-- Credit -->
        <col style="width: 15%">  <!-- Action -->
    </colgroup>

    <thead class="bg-primary text-white">
        <tr>
            <th style="background-color:black">Account</th>
            <th style="background-color:black">Sub-Account</th>
            <th style="background-color:black">Description</th>
            <th style="background-color:black">Debit (Out)</th>
            <th style="background-color:black">Credit (IN)</th>
            <th style="background-color:black">Action</th>
        </tr>
    </thead>
                                    <tbody>
                                        @foreach (old('accounts', ['', '']) as $rowIndex => $selectedAccount)
                                        <tr>
                                            <td>
                                                <select name="accounts[]" class="form-control fvc-tom-select account-select"
                                                    required>
                                                    <option value="">Select Account</option>
                                                    @foreach ($accounts as $account)
                                                        <option value="{{ $account->head_accounting_id }}" @selected((string) $selectedAccount === (string) $account->head_accounting_id)>
                                                            {{ $account->headAccounting->name }}</option>
                                                    @endforeach
                                                </select>
                                            </td>
                                            <td>
                                                <select name="sub_accounts[]"
                                                    class="form-control fvc-tom-select sub-account-select" required>
                                                    <option value="">Select Sub-Account</option>
                                                    @php($restoredSub = $restoredSubAccounts->get(old("sub_accounts.$rowIndex")))
                                                    @if ($restoredSub && (string) $restoredSub->head_accounting_id === (string) $selectedAccount)
                                                        <option value="{{ $restoredSub->id }}" selected>{{ $restoredSub->subheadAccounting->name }}</option>
                                                    @endif
                                                </select>
                                            </td>
                                            <td><input type="text" name="line_description[]" value="{{ old('line_description.' . $rowIndex) }}" class="form-control"></td>
                                            <td><input type="number" name="credit[]" value="{{ old('credit.' . $rowIndex) }}" class="form-control" step="0.01">
                                            </td>
                                            <td><input type="number" name="debit[]" value="{{ old('debit.' . $rowIndex) }}" class="form-control" step="0.01">
                                            </td>
                                            <td>
                                                <button type="button" class="btn btn-success btn-sm add-row">
                                                    <i class="fas fa-plus"></i>
                                                </button>
                                                <button type="button" class="btn btn-danger btn-sm remove-row">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </td>
                                        </tr>
                                        @endforeach
                                    </tbody>
                                    <tfoot>
                                        <tr>
                                            <td colspan="3" class="text-end"><strong>Total:</strong></td>
                                            <td><input type="text" id="totalCredit" class="form-control" readonly></td>
                                            <td><input type="text" id="totalDebit" class="form-control" readonly></td>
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
                            <div class="text-center">
                                <button type="submit" class="btn btn-primary" @disabled($journalPilotApprovalBlocked ?? false)>
                                    <i class="fas fa-save"></i> Save {{ $type === 'SV' ? 'Sales' : 'Journal' }} Voucher
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection

@section('js')
    <script src="{{ asset('js/journal-voucher-editor.js') }}"></script>
    <script>
        $(document).ready(function() {
            // The JV iframe is its own document. Initialize the shared single
            // TomSelect control here as well as on every dynamically added row.
            if($.financeVoucherFeedback)
                $.financeVoucherFeedback.enhanceSelects($('#journalTable select.fvc-tom-select'));
            // Add a new row to the table
            $(document).on('click', '.add-row', function() {
                const newRow = `
                <tr>
                    <td>
                        <select name="accounts[]" class="form-control fvc-tom-select account-select" required>
                            <option value="">Select Account</option>
                            @foreach ($accounts as $account)
                                <option value="{{ $account->head_accounting_id }}">{{ $account->headAccounting->name }}</option>
                            @endforeach
                        </select>
                    </td>
                    <td>
                        <select name="sub_accounts[]" class="form-control fvc-tom-select sub-account-select" required>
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
                var $row=$(newRow).appendTo('#journalTable tbody');
                if($.financeVoucherFeedback)
                    $.financeVoucherFeedback.enhanceSelects($row.find('select.fvc-tom-select'));
            });

            // Remove a row from the table
            $(document).on('click', '.remove-row', function() {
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

            calculateTotals();

            $(function(){ calculateTotals(); });

            // Dependent TomSelect values must be updated through its API, not
            // by replacing <option> nodes underneath an initialized control.
            // Replacing native options and calling sync() left a broken,
            // unstyled, full-height sub-account list in the JV iframe.
            $(document).on('change.fvcJournalChildren','.account-select',function(){
                var accountID=$(this).val();
                var $child=$(this).closest('tr').find('.sub-account-select');
                var element=$child[0],ts=element&&element.tomselect;
                function resetChildren(items){
                    if(ts){
                        ts.clear(true);
                        ts.clearOptions();
                        ts.addOption({value:'',text:'Select Sub-Account'});
                        $.each(items,function(_,item){ts.addOption(item);});
                        ts.refreshOptions(false);
                    }else{
                        $child.empty().append($('<option>',{value:'',text:'Select Sub-Account'}));
                        $.each(items,function(_,item){
                            $child.append($('<option>',{value:item.value,text:item.text}));
                        });
                    }
                }
                resetChildren([]);
                if(!accountID)return;
                $.ajax({
                    url:@json(route('get_account')),type:'POST',dataType:'json',
                    data:{projectID:@json(getSelectedTown()),accountID:accountID,
                        action:'get_child',active_only:true,_token:@json(csrf_token())}
                }).done(function(response){
                    var options=[];
                    $.each($.isArray(response)?response:[],function(_,item){
                        if(item&&item.subhead_accounting&&item.id)
                            options.push({value:String(item.id),
                                text:String(item.subhead_accounting.name||'')});
                    });
                    resetChildren(options);
                    if(!options.length && $.financeVoucherFeedback)
                        $.financeVoucherFeedback.toast('error',
                            'No active Sub-Accounts found for the selected Account.');
                }).fail(function(xhr){
                    if($.financeVoucherFeedback)
                        $.financeVoucherFeedback.toast('error',
                            $.financeVoucherFeedback.error(xhr,'Unable to load Sub-Accounts.'));
                });
            });

        });
    </script>
@endsection
