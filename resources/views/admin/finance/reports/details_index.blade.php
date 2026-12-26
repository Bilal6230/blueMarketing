@extends('admin.layouts.master')
@section('content')
    <div class="content-wrapper">
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1 class="m-0">{{ $title }}</h1>
                    </div>
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Dashboard</a></li>
                            <li class="breadcrumb-item active">{{ $title }}</li>
                        </ol>
                    </div>
                </div>
            </div>
        </div>
        <section class="content">
            <div class="container-fluid">
                <div class="row">
                    <div class="col-12">
                        <div class="card">
                            @can('report party_ledger')
                                <div class="card-header">
                                    <div>
                                        @php
                                            $fromDate = old('fdate') ?: now()->subMonths(6)->format('d-m-Y');
                                            $toDate = old('tdate') ?: now()->format('d-m-Y');
                                        @endphp




                                        <form action="{{ route('finance.reports.details_show') }}" method="POST"
                                            enctype="multipart/form-data" target="_blank" data-ajax="off" novalidate data-report-form id="partyLedgerReportForm">
                                            @csrf
                                            <input type="hidden" name="projects_id" value="{{ $selectedProjectId }}">
                                            <div class="row">
                                                <div class="col-sm-2">
                                                    <div class="input-group">
                                                        <label class="fbox">From Date</label>
                                                        <div class="input-group">
                                                            <input type="text" name="fdate" class="date form-control"
                                                                data-input value="{{ $fromDate }}">
                                                            <input type="hidden" id="hiddenFromDate" name="hiddenFromDate"
                                                                value="{{ $fromDate }}">
                                                            @error('fdate')
                                                                <div class="invalid-feedback">{{ $message }}</div>
                                                            @enderror
                                                        </div>
                                                    </div>
                                                </div>

                                                <div class="col-sm-2">
                                                    <div class="input-group">
                                                        <label class="fbox">To Date</label>
                                                        <div class="input-group">
                                                            <input type="text" name="tdate" class="date form-control"
                                                                data-input value="{{ $toDate }}">
                                                            <input type="hidden" id="hiddenToDate" name="hiddenToDate"
                                                                value="{{ $toDate }}">

                                                            @error('tdate')
                                                                <div class="invalid-feedback">{{ $message }}</div>
                                                            @enderror
                                                        </div>
                                                    </div>
                                                </div>

                                                <div class="col-sm-4">
                                                    <div class="input-group">
                                                        <label class="fbox">Accounts</label>
                                                        <div class="input-group">
                                                            <select class="form-control select2" name="accounts_id"
                                                                id="accounts_id">
                                                                <option value="">Select Head</option>
                                                                @foreach ($headaccounts as $head)
                                                                    <option value="{{ $head->id }}"
                                                                        {{ old('accounts_id') == $head->id ? 'selected' : '' }}>
                                                                        {{ $head->name }}
                                                                    </option>
                                                                @endforeach
                                                            </select>
                                                            @error('accounts_id')
                                                                <div class="invalid-feedback">{{ $message }}</div>
                                                            @enderror
                                                        </div>
                                                    </div>
                                                </div>
                                                <div class="col-sm-4">
                                                    <div class="input-group">
                                                        <label class="fbox">SubAccounts</label>
                                                        <div class="input-group">
                                                            <select class="form-control select2" name="subaccounts_id[]"
                                                                id="subaccounts_id" multiple>

                                                                @foreach ($subheadaccounts as $sub)
                                                                    <option value="{{ $sub->id }}" data-heads="{{ $subaccountHeads->get($sub->id, collect())->implode(',') }}"
                                                                        {{ collect(old('subaccounts_id'))->contains($sub->id) ? 'selected' : '' }}>
                                                                        {{ $sub->name }}
                                                                    </option>
                                                                @endforeach
                                                            </select>

                                                            @error('subaccounts_id')
                                                                <div class="invalid-feedback">{{ $message }}</div>
                                                            @enderror
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="modal-footer justify-content-between">
                                                <button type="submit" class="btn btn-primary">Show</button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            @endcan


                        </div>
                    </div>
                </div>
            </div>
        </section>
    </div>
@endsection

@section('js')
<script>
$(function(){
 $(document).on('submit.blueReportForm','[data-report-form]',function(e){
  var $form=$(this);
  if(!$.blueUiFeedback.validate($form)){e.preventDefault();e.stopImmediatePropagation();return;}
  var from=$form.find('[name=fdate]').val(),to=$form.find('[name=tdate]').val();
  function asIso(value){return /^\d{2}-\d{2}-\d{4}$/.test(value)?value.split('-').reverse().join('-'):null;}
  if(!asIso(from)||!asIso(to)||asIso(from)>asIso(to)){e.preventDefault();e.stopImmediatePropagation();$.blueValidationFeedback.showFields([{field:$form.find('[name=tdate]'),message:'Check the report date range (DD-MM-YYYY).'}]);$.blueUiFeedback.notify('error','Check the date range.','Validation failed');}
 });
});
</script>
    <script>
        $(function() {
            // All options come from the selected project's actual mapping.
            // Filter locally rather than fetching posting balances just to select
            // a ledger account. Includes historical accounts for reports.
            const $head = $('#accounts_id'), $subs = $('#subaccounts_id');
            const original = $subs.find('option[value!=""]').clone();
            function filterSubs() {
                const head = String($head.val() || '');
                const selected = $subs.val() || [];
                $subs.empty().append(original.filter(function() {
                    return !head || String($(this).attr('data-heads') || '').split(',').includes(head);
                }).clone());
                $subs.val(selected.filter(value => $subs.find('option').toArray().some(option => option.value === value))).trigger('change');
            }
            $head.on('change.partyLedger', filterSubs);
            filterSubs();
        });
    </script>
    <script>
        $(window).on("load", function() {
            const fInput = $("input[name='fdate']")[0]; // original input
            const hiddenFrom = $('#hiddenFromDate')[0];

            // Use the value from hidden input if exists, otherwise 6 months ago
            const fromValue = hiddenFrom.value || new Date(new Date().setMonth(new Date().getMonth() - 6));

            flatpickr(fInput, {
                dateFormat: "d-m-Y",
                defaultDate: fromValue,
                allowInput: true,
                onChange: function(selectedDates, dateStr) {
                    hiddenFrom.value = dateStr || '';
                }
            });

            // TO DATE
            const tInput = $("input[name='tdate']")[0];
            const hiddenTo = $('#hiddenToDate')[0];
            const toValue = hiddenTo.value || new Date();

            flatpickr(tInput, {
                dateFormat: "d-m-Y",
                defaultDate: toValue,
                allowInput: true,
                onChange: function(selectedDates, dateStr) {
                    hiddenTo.value = dateStr || '';
                }
            });
        });
    </script>
@endsection
