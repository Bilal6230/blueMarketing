@extends('admin.layouts.master')
@push('style')
<link rel="stylesheet" href="{{ asset('css/modern-account-directory.css') }}">
<style>
.bm-cheque-report .bm-account-table td{white-space:normal}
.bm-cheque-report .bm-account-table td:nth-child(8),.bm-cheque-report .bm-account-table td:nth-child(9),.bm-cheque-report .bm-account-table td:nth-child(11){white-space:nowrap}
#modal-edit .modal-content{max-height:calc(100vh - 48px);overflow:auto}
#modal-edit .modal-header{background:#f2f6fc;border-bottom:1px solid #bdcde0}
</style>
@endpush
@section('content')
<div class="content-wrapper bm-modern-accounts bm-cheque-report" data-account-kind="cheque-report">
<div class="content-header"><div class="container-fluid"><div class="row align-items-center"><div class="col-sm-8"><h1 class="m-0">Bankers Check Report</h1></div><div class="col-sm-4 text-right"><small>Filtered total: <strong id="cheque-filter-total">{{ Setting::formatAmount($totalAmount) }}</strong></small></div></div></div></div>
<section class="content"><div class="container-fluid"><div class="row"><div class="col-12"><div class="card bm-account-card">
<div class="bm-modern-export-toolbar bm-export-placeholder">@foreach(['Copy','CSV','Excel','PDF','Print','Column Visibility'] as $label)<button type="button" class="bm-modern-export-btn" disabled>{{ $label }}</button>@endforeach</div>
<div class="card-body table-responsive bm-account-table-wrap"><table id="bmAccountDirectory" data-initial-skeleton="true" class="table table-bordered bm-account-table bm-pending-directory">
                                    <thead>
                                        <tr>
                                            <th>#</th>
                                            <th data-filter="choices">Customer</th>
                                            <th>Phone</th>
                                            <th data-filter="choices">Plot</th>
                                            <th data-filter="choices">Type</th>
                                            <th data-filter="choices">Transaction Type</th>
                                            <th data-filter="choices">Bank</th>
                                            <th>Cheque No.</th>
                                            <th>Amount</th>
                                            <th data-filter="choices">Status</th>
                                            <th>Date</th>
                                            <th>Note</th>
                                            <th>Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
 @include('admin.partials.table-skeleton-rows', ['rowCount'=>10,'columnWidths'=>[45,85,75,65,65,65,75,75,75,65,75,85,45]])
                                        @foreach ($data as $i)
                                            <tr>
                                                <td>{{ $loop->iteration }}</td>
                                                <td>
                                                    @if ($i->customer_list)
                                                        {{ $i?->customer_list?->first_name }}
                                                        {{ $i?->customer_list?->last_name }}
                                                    @else
                                                        {{ $i?->ledger?->projectHeadSubhead?->subheadAccounting?->name ?? 'N/A' }}
                                                    @endif
                                                </td>
                                                <td>
                                                    @if ($i->customer_list)
                                                        {{ $i?->customer_list?->phone_number }}
                                                    @else
                                                        {{ $i?->ledger?->projectHeadSubhead?->subheadAccounting?->phone ?? 'N/A' }}
                                                    @endif
                                                </td>
                                                <td>{{ $i->plot_list ? Setting::getPlotTypeShort($i->plot_list->type) . '-' . $i->plot_list->name : '' }}
                                                </td>
                                                <td>
                                                    <span
                                                        class="badge {{ getPaymentTypeDetails($i->payment_type)['badge'] }}"
                                                        style="width: 80%">
                                                        {{ getPaymentTypeDetails($i->payment_type)['name'] }}
                                                    </span>
                                                </td>
                                                <td>{{ $i->transaction_type ?? 'N/A' }}</td>
                                                <td>{{ getBankNameById($i->bank_id) }}</td>
                                                <td>
                                                    <a href="{{ route('admin.reports.check_history', ['id' => $i->id]) }}" data-cheque-history="true" class="btn btn-link">
                                                        {{ $i->t_number }}
                                                    </a>
                                                </td>
                                                <td>{{ number_format((float)\App\Services\Finance\FinancialAmountColumns::sourceMagnitude($i),2) }}</td>

                                                <td>
                                                    <span
                                                        class="badge {{ collect(check_status())->firstWhere('id', $i->passing_status)['badge'] }}"
                                                        style="width: 80px">
                                                        {{ collect(check_status())->firstWhere('id', $i->passing_status)['name'] }}
                                                    </span>
                                                </td>

                                                <td>{{ $i->passing_date ? substr((string)$i->passing_date,0,10) : '' }}</td>
                                                <td>{{ $i->note }}</td>
                                                {{-- @canany(['pass cheque']) --}}
                                                <td class="blue-actions-cell">
<a class="btn btn-sm btn-outline-primary" data-blue-action-label="History" href="{{ route('admin.reports.check_history', ['id' => $i->id]) }}" data-cheque-history="true" title="History"><i class="fas fa-history"></i></a>
@can('pass cheque')
                                                    <div class="btn-group">
                                                        @if((int)$i->passing_status===0 && in_array($i->transaction_type,['CR','PPR'],true))
                                                            <button class="btn btn-sm btn-primary btn-edit" type="button"
                                                                data-id="{{ $i->id }}"><i
                                                                    class="fas fa-pencil-alt"></i></button>
                                                        @endif

                                                    </div>
                                                    {{-- @endif --}}


                                                @endcan
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table></div>
<div class="bm-account-footer bm-account-footer-placeholder"><small>Loading records...</small></div>
</div></div></div></div></section></div>
@endsection
@section('js')
<script src="{{ asset('js/modern-account-directory.js') }}?v=cheque-report-4"></script>
<script>
$(function(){
 const $modal=$('#modal-edit'),$form=$('#cheque-update-form');
 $(document).on('click','a[data-cheque-history]',function(e){
  e.preventDefault();
  const url=new URL(this.href,location.href);url.searchParams.set('history_modal','1');
  $('#chequeHistoryFrame').attr('src',url.href);$('#chequeHistoryModal').modal('show');
 });
 $('#chequeHistoryModal').on('hidden.bs.modal',function(){$('#chequeHistoryFrame').attr('src','about:blank');});
 let busy=false,load=null,accounts=null;
 function alertError(message){Swal.fire({icon:'error',title:'Unable to complete action',text:message});}
 function clearErrors(){$form.find('.cheque-error').remove();$form.find('.is-invalid').removeClass('is-invalid').removeAttr('aria-invalid');}
 function errors(fields,message){
  clearErrors();let first=true;
  Object.entries(fields).forEach(([name,msg])=>{
   const $field=$form.find('[name]').filter(function(){return this.name===name;}).first();
   if(!$field.length)return;
   if($.blueValidationFeedback)$.blueValidationFeedback.invalid($field,first);
   first=false;
   const $target=$field.hasClass('select2-hidden-accessible')?$field.next('.select2'):$field;
   $target.after($('<small>',{class:'cheque-error text-danger d-block',text:Array.isArray(msg)?msg[0]:msg}));
  });
  alertError(message);
 }
 $(document).on('click','.bm-cheque-report .btn-edit',function(){
  if(busy||load)return;
  clearErrors();$form[0].reset();
  $('#e_accounts_id').val('').trigger('change');$('#e_passing_status').val('').trigger('change');
  load=$.ajax({url:@json(route('customer.ledger.show')),type:'POST',dataType:'json',data:{id:$(this).data('id'),_token:@json(csrf_token())}})
   .done(function(response){
    const d=response.data;if(!d||Number(d.passing_status)!==0){alertError('This payment is no longer pending.');return;}
    $('#cheque-source-id').val(d.id);$('#cheque-post-date').val(String(d.bank_post_at||d.date||'').slice(0,10));$('#note').val(d.note||'');
    $modal.modal('show');
   }).fail(()=>alertError('Unable to load payment details.')).always(()=>{load=null;});
 });
 $('#e_accounts_id').on('change',function(){
  if(accounts)accounts.abort();
  const head=$(this).val(),$party=$('#e_subaccounts_id').empty().append($('<option>',{value:'',text:'Select an option'})).trigger('change');
  if(!head)return;
  $party.prop('disabled',true);
  accounts=$.ajax({url:@json(route('get_account')),type:'POST',dataType:'json',data:{projectID:@json(getSelectedTown()),accountID:head,action:'get_child',_token:@json(csrf_token())}})
   .done(function(rows){rows.filter(x=>String(x.head_accounting_id)===String(head)).forEach(x=>$party.append($('<option>',{value:x.subhead_accounting_id,text:x.subhead_accounting.name})));})
   .fail(function(xhr,status){if(status!=='abort')alertError('Unable to load accounts.');})
   .always(function(){$party.prop('disabled',false);});
 });
 $form.on('submit',function(e){
  e.preventDefault();if(busy||accounts&&accounts.readyState!==4)return;
  clearErrors();const fields={},status=$('#e_passing_status').val();
  if(!['1','2','3'].includes(status))fields.passing_status='Select a status.';
  if(!$.trim($('#note').val()))fields.note='Note is required.';
  if(status==='1'){
   if(!$('#cheque-post-date').val())fields.bank_post_at='Passing date is required.';
   if(!$('#e_accounts_id').val())fields.accounts_id='Select an account head.';
   if(!$('#e_subaccounts_id').val())fields.subaccounts_id='Select a party account.';
  }
  if(Object.keys(fields).length){errors(fields,'Please correct the highlighted fields.');return;}
  busy=true;
  Swal.fire({icon:'warning',title:'Confirm update',text:'Save this cheque status? This may create a financial posting.',showCancelButton:true,confirmButtonText:'Update'}).then(function(result){
   if(!result.isConfirmed){busy=false;return;}
   const $submit=$form.find('[type=submit]').prop('disabled',true);
   $.ajax({url:$form.attr('action'),type:'POST',data:$form.serialize(),dataType:'json',headers:{Accept:'application/json'}})
    .done(function(data){if(data.success!==true){alertError(data.message||'Update failed.');return;}$modal.modal('hide');Swal.fire({icon:'success',title:'Updated',text:data.message});$(document).trigger('bm:account-refresh',[true]);})
    .fail(function(xhr){const data=xhr.responseJSON||{};errors(data.errors||{},data.message||'Update failed.');})
    .always(function(){busy=false;$submit.prop('disabled',false);});
  });
 });
});
</script>
@endsection
@section('modal')
<div class="modal fade" id="chequeHistoryModal" tabindex="-1" aria-labelledby="chequeHistoryModalTitle">
 <div class="modal-dialog modal-xl modal-dialog-centered"><div class="modal-content">
 <div class="modal-header"><h5 class="modal-title" id="chequeHistoryModalTitle">Cheque History</h5><button type="button" class="close" data-dismiss="modal" aria-label="Close">&times;</button></div>
 <div class="modal-body" style="height:70vh;padding:0;overflow:hidden"><iframe title="Cheque history" id="chequeHistoryFrame" style="border:0;width:100%;height:100%;display:block" src="about:blank"></iframe></div>
 <div class="modal-footer"><button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button></div>
 </div></div>
</div>
    {{-- Modal Update --}}
    <div class="modal fade" id="modal-edit">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header ">
                    <h4 class="modal-title">Update Cheque</h4>
                    <button type="button" class="close" data-dismiss="modal" aria-label="Close">
                        <span aria-hidden="true">&times;</span>
                    </button>
                </div>
                <div class="modal-body">
                    <form id="cheque-update-form" novalidate action="{{ route('report.check.bank.posting') }}" method="POST"
                        enctype="multipart/form-data">
                        @csrf
                        @method('PUT')
                        <div class="row">

                            <div class="col-sm-12">
                                <div class="row">

                                    <div class="col-sm-3">
                                        <div class="input-group">
                                            <label class="fbox">Voucher No.</label>
                                            <div class="input-group">
                                                <input type="text" value="1" name="action" hidden />
                                                <input type="text" class="form-control " name="voucher" id="cheque-voucher"
                                                    value="{{ 'BR' }}-{{ get_new_voucher_number('BR') }}"
                                                    autocomplete="off" readonly>

                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-3">
                                        <div class="form-group">
                                            <label for="customer">Status</label>
                                            <select class="form-control select2" name="passing_status"
                                                id="e_passing_status">
                                                <option value=""> All </option>
                                                @foreach (check_status() as $v)
                                                    <option value="{{ $v['id'] }}"
                                                        {{ $old_passing_status == $v['id'] ? 'selected' : '' }}>
                                                        {{ $v['name'] }}</option>
                                                @endforeach
                                            </select>
                                            @error('passing_status')
                                                <div class="invalid-feedback">{{ $message }}</div>
                                            @enderror
                                        </div>
                                    </div>

                                    <div class="col-sm-6">
                                        <div class="input-group">
                                            <label class="fbox">Passing Date</label>
                                            <div class="input-group">
                                                <input type="date" id="cheque-post-date" name="bank_post_at"
                                                    class="form-control" data-input>
                                                <!-- Add a hidden input to store the selected date in a format you want -->
                                                {{-- <input type="hidden" id="hiddenDate" name="hiddenDate"> --}}
                                                {{-- <input type="text" id="datepicker" class="form-control @error('date') is-invalid @enderror" name="date" value="{{ old('date') ?: date('d-m-yy') }}" autocomplete="off"> --}}
                                                @error('date')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                        </div>

                        <div class="row">
                            <div class="col-sm-12">
                                <div class="input-group">
                                    <label class="fbox">Detail</label>
                                    <div class="input-group">
                                        <textarea id="note" class="form-control @error('note') is-invalid @enderror" placeholder="Note" name="note"
                                            style=" height: 150px;" maxlength="255">{{ old('note') }}</textarea>
                                        @error('note')
                                            <div class="invalid-feedback">{{ $message }}</div>
                                        @enderror
                                    </div>

                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label class="fbox">Head</label>
                                    <select class="form-control " name="accounts_id" id="e_accounts_id">
                                        <option value=""> Passing Account </option>
                                        @foreach ($head_account_list as $head_account)
                                            <option value="{{ $head_account->head_accounting_id }}">
                                                {{ $head_account->headAccounting->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('accounts_id')
                                        <div class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>
                            </div>

                            <div class="col-sm-6">
                                <div class="input-group">
                                    <label class="fbox">Party Account</label>
                                    <div class="input-group">
                                        <select class="form-control select2" name="subaccounts_id" id="e_subaccounts_id">
                                            <option value="">Select an option</option>
                                            @foreach ($subhead_account_list as $subhead_account)
                                                <option value="{{ $subhead_account->subhead_accounting_id }}">
                                                    {{ $subhead_account->subheadAccounting->name }}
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
                            <input type="hidden" name="id" id="cheque-source-id">
                            <button type="button" class="btn btn-default" data-dismiss="modal">Close</button>
                            <button type="submit" class="btn btn-primary">Update</button>
                        </div>
                    </form>
                </div>
                <!-- /.modal-content -->
            </div>
            <!-- /.modal-dialog -->
        </div>
    </div>
@endsection
