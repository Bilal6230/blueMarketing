@extends('admin.layouts.master')

@section('content')
    <div class="content-wrapper">
        <!-- Content Header (Page header) -->
        <div class="content-header">
            <div class="container-fluid">
                <div class="row mb-2">
                    <div class="col-sm-6">
                        <h1>{{ $title }}</h1>
                    </div><!-- /.col -->
                    <div class="col-sm-6">
                        <ol class="breadcrumb float-sm-right">
                            <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">Dashboard</a></li>
                            <li class="breadcrumb-item active">{{ $title }}</li>
                        </ol>
                    </div><!-- /.col -->
                </div><!-- /.row -->
            </div><!-- /.container-fluid -->
        </div><!-- /.content-header -->

        <!-- Main content -->
        <form id="booking-transfer-form" method="POST" enctype="multipart/form-data" novalidate data-ajax="off" action="{{ route('bookings.transfer') }}">
            <section class="content">
                <div class="container-fluid">
                    <div class="row">

                        <div class="col-md-7">
                            <div class="card">
                                <div class="card-header">
                                    <h3 class="card-title">Booking Form </h3>
                                </div><!-- /.card-header -->
                                <div class="card-body">
                                    @csrf
                                    <input type="hidden" name="expected_updated_at" value="{{ $booking->updated_at?->format('Y-m-d H:i:s.u') }}">
                                    <input type="hidden" name="expected_project_id" value="{{ $booking->project_id }}">
                                    <input type="hidden" name="expected_customer_id" value="{{ $booking->customer_id }}">
                                    <input type="hidden" name="expected_plot_id" value="{{ $booking->plot_id }}">
                                    <input type="hidden" name="expected_plot_type" value="{{ $booking->plot_type }}">
                                    <input type="hidden" name="expected_plot_size" value="{{ $booking->plot_size }}">
                                    <input type="hidden" name="expected_plot_rate" value="{{ $booking->plot_rate }}">
                                    <input type="hidden" name="expected_is_park" value="{{ $booking->is_park }}">
                                    <input type="hidden" name="expected_park_facing" value="{{ $booking->park_facing }}">
                                    <input type="hidden" name="expected_is_corner" value="{{ $booking->is_corner }}">
                                    <input type="hidden" name="expected_carner_price" value="{{ $booking->carner_price }}">
                                    <input type="hidden" name="expected_dicount_value" value="{{ $booking->dicount_value }}">
                                    <input type="hidden" name="expected_total_price" value="{{ $booking->total_price }}">
                                    <input type="hidden" name="expected_booking_date" value="{{ $booking->booking_date }}">
                                    <input type="hidden" name="expected_status" value="{{ $booking->status }}">
                                    <input type="hidden" name="expected_broker_id" value="{{ $booking->broker_id }}">
                                    <div class="row">
                                        <div class="col-md-4">
                                            <div class="form-group">
                                                <input type="text" class="form-control" id="booking_id" name="booking_id"
                                                    value="0000{{ $booking->id }}" disabled>
                                            </div>
                                        </div>

                                        <div class="col-md-4">
                                            <div class="form-group">
                                                {{-- <label for="booking_date">Booking Date</label> --}}
                                                <input type="hidden" name="id" value="{{ $booking->id }}">
                                                <div class="input-group">
                                                    <input type="text" name="booking_date" class="date form-control"
                                                        data-input>
                                                    <!-- Add a hidden input to store the selected date in a format you want -->
                                                    <input type="hidden" id="hiddenDate" name="hiddenDate">
                                                    {{-- <input type="text" id="datepicker"
                                                        class="form-control @error('date') is-invalid @enderror" name="date"
                                                        value="{{ old('date') ?: date('d-m-yy') }}" autocomplete="off"> --}}
                                                    @error('booking_date')
                                                        <div class="invalid-feedback">{{ $message }}</div>
                                                    @enderror
                                                </div>
                                            </div>
                                        </div>

                                        <div class="col-md-4">
                                            <div class="form-group">
                                                {{-- <label for="reference">Reference</label> --}}
                                                <input type="text" class="form-control" id="reference" name="reference"
                                                    placeholder="Referance">
                                            </div>
                                        </div>

                                        <div class="col-md-6">
                                            <div class="form-group">
                                                {{-- <label for="project">Project</label> --}}
                                                <div class="input-group">
                                                    <input type="hidden" name="project_id"
                                                        value="{{ $booking->project_id }}">
                                                    <select class="form-control select2 " name="project_id" id="project_id"
                                                        disabled>
                                                        <option value="">Select Project</option>

                                                        @foreach ($projects as $v)
                                                            <option value="{{ $v->id }}" {{ $booking->project_id == $v->id ? 'selected' : '' }}>{{ $v->project }}</option>
                                                        @endforeach
                                                    </select>
                                                    @error('project_id')
                                                        <div class="invalid-feedback">{{ $message }}</div>
                                                    @enderror
                                                </div>
                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                {{-- <label for="customer">Customer</label> --}}
                                                <input type="hidden" name="old_customer_id"
                                                    value="{{ $booking->customer_id }}">
                                                <select name="customer_id" id="customer_id" required>
                                                    <option value="">Select Customer</option>
                                                    @foreach ($customers as $v)
                                                        <option value="{{ $v->id }}" {{ $booking->customer_id == $v->id ? 'selected' : '' }}>
                                                            {{ $v->first_name . ' ' . $v->last_name . ' ' . $v->relate . ' ' . $v->father_name . ' - ' . $v->phone_number }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                @error('customer_id')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>
                                        <div class="col-md-4">
                                            <div class="form-group">
                                                {{-- <label for="plot_type">Plot Type</label> --}}
                                                <input type="hidden" name="plot_type" value="{{ $booking->plot_type }}">
                                                <select class="form-control select2" name="plot_type" id="plot_type"
                                                    disabled>
                                                    <option value="" {{ $booking->plot_type == '' ? 'selected' : '' }}>Select
                                                        Plot type</option>
                                                    <option value="1" {{ $booking->plot_type == '1' ? 'selected' : '' }}>
                                                        Residential</option>
                                                    <option value="2" {{ $booking->plot_type == '2' ? 'selected' : '' }}>
                                                        Commercial</option>

                                                </select>
                                                @error('plot_type')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror

                                            </div>
                                        </div>

                                        <div class="col-md-4">
                                            <div class="form-group">
                                                <input type="hidden" name="plot_id" value="{{ $booking->plot_id }}">
                                                <select class="form-control select2" name="plot_id" id="plot_id" disabled>
                                                    <option value="">Select Plot</option>
                                                    @foreach ($plots as $v)
                                                        <option value="{{ $v->id }}" data-size='{{ $v->size }}' {{ $booking->plot_id == $v->id ? 'selected' : '' }}>{{ $v->name }}
                                                        </option>
                                                    @endforeach
                                                </select>
                                                @error('plot_id')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>

                                        <div class="col-md-4">
                                            <div class="form-group">
                                                <input type="text" class="form-control" id="plot_size" name="plot_size"
                                                    value="{{ $booking->plot_size }}" required
                                                    placeholder="Plot Size (Marla)" readonly>
                                            </div>
                                        </div>


                                        <div class="col-md-6">
                                            <div class="form-group">
                                                <input type="hidden" name="broker_id" value="{{ $booking->broker_id }}">
                                                <select class="form-control select2" name="broker_id" id="broker_id"
                                                    disabled>
                                                    <option value="">Select Broker</option>

                                                    @foreach ($brokers as $v)
                                                        <option value="{{ $v->id }}" {{ $booking->broker_id == $v->id ? 'selected' : '' }}>{{ $v->name }}</option>
                                                    @endforeach
                                                </select>
                                                @error('broker_id')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror

                                            </div>
                                        </div>
                                        <div class="col-md-6">
                                            <div class="form-group">
                                                {{-- <label for="status">Status</label> --}}
                                                <input type="hidden" name="status"
                                                    value="{{ $booking->status }}">
                                                <select class="form-control" id="status" name="status" required
                                                    placeholder="Status" disabled>
                                                    <option value="active" {{ $booking->status == 'active' ? 'selected' : '' }}>Active
                                                    </option>
                                                    <option value="inactive" {{ $booking->status == 'inactive' ? 'selected' : '' }}>Inactive
                                                    </option>
                                                </select>
                                            </div>
                                        </div>

                                        <div class="col-md-12">
                                            <div class="form-group">
                                                <textarea class="form-control" id="details" name="details" rows="3"
                                                    placeholder="Details"></textarea>

                                            </div>
                                        </div>
                                    </div><!-- /.row -->
                                    <button type="submit" id="booking-transfer-submit" class="btn btn-primary">Submit</button>
                                </div><!-- /.card-body -->
                            </div><!-- /.card -->
                        </div><!-- /.col -->


                        <div class="col-md-5">
                            <div class="card">
                                <div class="card-header">
                                    <h3 class="card-title">Booking Form </h3>
                                </div><!-- /.card-header -->
                                <div class="card-body">

                                    <div class="row">
                                        <div class="col-md-3">
                                            <div class="form-group">
                                                <input type="text" oninput="formatAmount(this)" class="form-control"
                                                    id="plot_rate" name="plot_rate" value="{{ $booking->plot_rate ?? '' }}"
                                                    placeholder="Rate / Marla" {{ ($booking->plot_rate ?? 0) == 0 ? 'readonly' : '' }}>
                                            </div>
                                        </div>
                                        <div class="col-md-9">
                                            <div class="form-group">
                                                <input type="text" class="form-control" id="sub_total_price"
                                                    name="sub_total_price" @if($booking->sub_total_price > 0)
                                                    value="{{ $booking->sub_total_price ?? '' }}" @endif
                                                    placeholder="Total Price" readonly>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-3">
                                            <div class="form-group">
                                                <select class="form-control" id="is_park" name="is_park" required
                                                    placeholder="Park Facing">
                                                    <option value="1" {{ $booking->is_park == '1' ? 'selected' : '' }}>Yes
                                                    </option>
                                                    <option value="0" {{ $booking->is_park == '0' ? 'selected' : '' }}>No
                                                    </option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-md-9">
                                            <div class="form-group">
                                                <input type="text" class="form-control" id="park_facing" name="park_facing"
                                                    @if ($booking->park_facing > 0)
                                                    value="{{ $booking->park_facing ?? '' }}" @endif
                                                    placeholder="Park Facing Charges " {{ $booking->is_park == '0' ? 'readonly' : '' }}>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="row">
                                        <div class="col-md-3">
                                            <div class="form-group">
                                                <select class="form-control" id="is_corner" name="is_corner" required
                                                    placeholder="Corner Facing">
                                                    <option value="1" {{ $booking->is_corner == '1' ? 'selected' : '' }}>Yes
                                                    </option>
                                                    <option value="0" {{ $booking->is_corner == '0' ? 'selected' : '' }}>No
                                                    </option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-md-9">
                                            <div class="form-group">
                                                <input type="text" class="form-control" id="carner_price"
                                                    name="carner_price" @if($booking->carner_price > 0)
                                                    value="{{ $booking->carner_price ?? '' }}" @endif
                                                    placeholder="Carner Charges " {{ $booking->is_corner == '0' ? 'readonly' : '' }}>
                                            </div>
                                        </div>
                                    </div>

                                    @if($settlementEnabled ?? false)
                                    <h5 class="mt-3">Transfer settlement</h5>
                                    <div class="row">
                                        <div class="col-md-6 form-group">
                                            <label for="transfer_mode">Transfer method <span class="text-danger">*</span></label>
                                            <select id="transfer_mode" name="transfer_mode" class="form-control" required>
                                                <option value="">Select method</option>
                                                <option value="refund">Refund + new payment slip</option>
                                                <option value="shift">Direct payment shift</option>
                                                <option value="mixed">Partial refund + direct shift</option>
                                            </select>
                                        </div>
                                        <div class="col-md-6 form-group">
                                            <label for="extra_charge_policy">Outstanding extra charges <span class="text-danger">*</span></label>
                                            <select id="extra_charge_policy" name="extra_charge_policy" class="form-control" required>
                                                <option value="clear">Clear before transfer</option>
                                                <option value="shift">Shift outstanding to new owner</option>
                                            </select>
                                        </div>
                                    </div>
                                    @if($transferReceiptTotal !== null)<p class="small">Verified current owner receipts and transferred credit: <strong>Rs. {{ $transferReceiptTotal }}</strong></p>@else<p class="small text-warning">Receipt balance requires reconciliation.</p>@endif
                                    <p class="small text-muted">Refund and shifted amounts must equal the prior owner's verified payable. Refunds are added to the pending refund register; no cash or bank payment is assumed.</p>
                                    <div class="row transfer-refund d-none">
                                        <div class="col-md-4 form-group"><label for="refund_amount">Refund amount (Rs.) *</label><input class="form-control" name="refund_amount" id="refund_amount" inputmode="decimal" disabled></div>
                                        <div class="col-md-4 form-group"><label for="refund_method">Refund method *</label><select class="form-control" name="refund_method" id="refund_method" disabled><option value="">Select</option><option value="cash">Cash</option><option value="bank">Bank</option><option value="cheque">Cheque</option></select></div>
                                        <div class="col-md-4 form-group"><label for="refund_due_date">Refund date *</label><input type="date" class="form-control" name="refund_due_date" id="refund_due_date" disabled></div>
                                    </div>
                                    <div class="row transfer-shift d-none">
                                        <div class="col-md-6 form-group"><label for="shift_amount">Shift amount (Rs.) *</label><input class="form-control" name="shift_amount" id="shift_amount" inputmode="decimal" disabled></div>
                                        <div class="col-md-6 form-group"><label for="affidavit_number">Affidavit number *</label><input class="form-control" name="affidavit_number" id="affidavit_number" maxlength="100" disabled></div>
                                        <div class="col-md-6 form-group"><label for="affidavit_date">Affidavit date *</label><input type="date" class="form-control" name="affidavit_date" id="affidavit_date" disabled></div>
                                        <div class="col-md-6 form-group"><label for="affidavit_scan">Affidavit scan *</label><input type="file" class="form-control" name="affidavit_scan" id="affidavit_scan" accept=".pdf,.jpg,.jpeg,.png" disabled></div>
                                        <div class="col-12 form-group"><label><input type="checkbox" name="original_slips_received" value="1" disabled> Original payment slips received back *</label></div>
                                    </div>
                                    <div class="form-group"><label for="transfer_note">Transfer note</label><textarea class="form-control" name="transfer_note" id="transfer_note" maxlength="3000"></textarea></div>
                                    <div class="form-group"><label for="fee_method">Transfer fee payment method</label><select class="form-control" id="fee_method" name="fee_method"><option value="on_account">On account (pay separately)</option><option value="cash">Cash (pay separately)</option><option value="bank">Bank (pay separately)</option><option value="cheque">Cheque (pay separately)</option></select></div>
                                    @endif
                                    <div class="row">
                                        <div class="col-md-3">
                                            <div class="form-group">
                                                <select class="form-control" id="party" name="party" required
                                                    placeholder="Corner Facing">
                                                    <option value="old">Old Party</option>
                                                    <option value="new">New Party</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-md-9">
                                            <div class="form-group">
                                                <input type="text" class="form-control" id="party_fee" name="party_fee"
                                                    placeholder="Fee pay by">
                                            </div>
                                        </div>
                                    </div>

                                    <div class="row">
                                        <div class="col-md-12">
                                            <hr>
                                        </div>

                                    </div>
                                    <div class="row">
                                        <div class="col-md-3">
                                            <div class="form-group">
                                                <label for="grand_total">Discount</label>
                                            </div>
                                        </div>
                                        <div class="col-md-9">
                                            <div class="form-group">
                                                <input type="text" class="form-control" id="discount_value"
                                                    name="discount_value" value="{{ $booking->discount_value ?? '' }}"
                                                    placeholder="Discount Amount ">
                                            </div>
                                        </div>
                                    </div>

                                    <div class="row">
                                        <div class="col-md-3">
                                            <div class="form-group">
                                                <label for="grand_total">Grand Total</label>
                                            </div>
                                        </div>
                                        <div class="col-md-9">
                                            <div class="form-group">
                                                <input type="text" class="form-control" id="total_price" name="total_price"
                                                    value="{{ $booking->total_price ?? '' }}" placeholder="Grand Total"
                                                    readonly>
                                            </div>
                                        </div>
                                    </div>

                                </div><!-- /.card-body -->
                            </div><!-- /.card -->
                        </div><!-- /.col -->
                    </div><!-- /.row -->
                </div><!-- /.container-fluid -->
            </section><!-- /.content -->
        </form>
    </div><!-- /.content-wrapper -->
@endsection

@section('js')
<script>
$(function(){
    const $form=$('#booking-transfer-form'),$button=$('#booking-transfer-submit'),$customer=$('#customer_id');
    const embedded=new URLSearchParams(location.search).get('booking_modal')==='1'&&window.parent!==window;
    let busy=false,customerRequest=null;
    const customerUrl=@json(route('booking.transfer.customer-options'));
    if($customer.hasClass('select2-hidden-accessible'))$customer.select2('destroy');
    if($customer[0].tomselect)$customer[0].tomselect.destroy();
    if(window.TomSelect){
        // Match the New Booking customer control: TomSelect supplies its own bordered control.
        $customer.removeClass('form-control');
        new TomSelect($customer[0],{
            valueField:'id',labelField:'text',searchField:['text'],maxOptions:30,loadThrottle:300,
            preload:'focus',shouldLoad:()=>true,
            load:function(query,callback){
                if(customerRequest)customerRequest.abort();
                const request=$.ajax({url:customerUrl,data:{q:query},dataType:'json'});
                customerRequest=request;
                request.done(function(result){callback(result.items||[]);})
                    .fail(function(xhr,status){callback();if(status!=='abort')$.blueUiFeedback.notify('error','Customer search failed. Please retry.');})
                    .always(function(){if(customerRequest===request)customerRequest=null;});
            }
        });
    }else{
        $customer.addClass('form-control').select2({width:'100%',ajax:{url:customerUrl,dataType:'json',delay:300,
            data:params=>({q:params.term||''}),processResults:result=>({results:result.items||[]})}});
    }
    function setBusy(value){
        busy=value;$button.prop('disabled',value).text(value?'Processing...':'Submit');
    }
    function submitTransfer(event){
        event.preventDefault();event.stopImmediatePropagation();
        if(busy)return;
        if(!$.blueUiFeedback.validate($form))return;
        setBusy(true);
        $.blueUiFeedback.confirm({title:'Confirm file transfer?',text:'Save the entered transfer details for this booking?',confirmText:'Yes, Transfer'}).then(function(ok){
            if(!ok){setBusy(false);return;}
            // Keep the editor visible, including confirmation and validation feedback.
            $.ajax({url:$form.attr('action'),type:'POST',data:new FormData($form[0]),processData:false,contentType:false,dataType:'json',headers:{Accept:'application/json','X-Requested-With':'XMLHttpRequest'}})
                .done(function(result){
                    if(result.success!==true){$.blueUiFeedback.notify('error',result.message||'File transfer could not be completed.');return;}
                    if(embedded)window.parent.postMessage({type:'bm-booking-saved',message:result.message||'File transfer completed successfully.'},location.origin);
                    else $.blueUiFeedback.notify('success',result.message||'File transfer completed successfully.').then(function(){window.location.href=@json(url('admin/booking/plot'));});
                }).fail(function(xhr){$.blueUiFeedback.failure($form,xhr,'File transfer could not be confirmed. Check booking history before retrying.');})
                .always(function(){setBusy(false);});
        },function(){setBusy(false);});
    }
    $('#transfer_mode').on('change.blueTransfer',function(){
        const mode=$(this).val();
        [['.transfer-refund',mode==='refund'||mode==='mixed'],['.transfer-shift',mode==='shift'||mode==='mixed']].forEach(function(pair){
            $(pair[0]).toggleClass('d-none',!pair[1]).find(':input').prop('disabled',!pair[1]).prop('required',pair[1]);
        });
    }).trigger('change.blueTransfer');
    $form.on('submit.blueTransfer',submitTransfer);
    $button.on('click.blueTransfer',submitTransfer);
});
</script>
    <script>
        $(document).ready(function () {
            function fetch_plot_list(plot_type) {
                $.ajax({
                    url: '/admin/get-plots', // URL to your route
                    type: 'POST', // Use POST method for sending data
                    data: {
                        _token: '{{ csrf_token() }}', // Add CSRF token
                        plot_type: plot_type, // Pass project ID to server
                        project_id: '{{ getSelectedTown() }}'
                    },
                    success: function (data) {
                        $('#plot_id').empty();
                        $('#plot_id').append('<option value="">Select Plot</option>');
                        $.each(data, function (key, plot) {
                            $('#plot_id').append('<option value="' + plot.id + '" data-size="' + plot.size + '" >' + plot.name + '</option>');
                        });
                    }
                });
            }

            $('#plot_type').change(function () {
                // Get selected project ID
                var plotType = $(this).val();

                // If a project is selected, fetch customers
                if (plotType) {
                    fetch_plot_list(plotType);
                } else {

                    $('#plot_id').empty();
                    $('#plot_id').append('<option value="">Select Plot</option>');
                }
            });

            $('#plot_id').change(function (e) {
                e.preventDefault();
                // on change plot id get plot size from selected plot data-size and append it to plot size field
                var selectedPlotSize = $(this).find(':selected').data('size'); // Get the data-size attribute of the selected plot
                $('#plot_size').val(selectedPlotSize); // Set the value of the plot size input field to the selected plot's size
                if (selectedPlotSize > 0) {
                    $('#plot_rate').prop('readonly', false); // Make plot_rate input field writable
                } else {
                    $('#plot_rate').prop('readonly', true); // Make plot_rate input field readonly
                }


            });

            // Event listener for plot size change
            $('#plot_size').change(function () {

                // Remove any non-numeric characters from the input value
                var sanitizedValue = $(this).val().replace(/[^0-9.]/g, '');
                // Update the input value with the sanitized value
                $(this).val(sanitizedValue);

                // Check if plot size is empty
                if ($(this).val() === '') {
                    // If plot size is empty, disable plot rate and total price fields
                    $('#plot_rate').prop('readonly', true);
                } else {
                    // If plot size is not empty, enable plot rate and total price fields
                    $('#plot_rate').val('');
                    $('#plot_rate').prop('readonly', false);
                }
            });

            // Event listener for #is_park change
            $('#is_park').change(function () {
                if ($(this).val() == 1) {
                    $('#park_facing').prop('readonly', false);
                } else {
                    $('#park_facing').val('');
                    $('#park_facing').prop('readonly', true);
                }
            });

            $('#is_corner').change(function () {
                if ($(this).val() == 1) {
                    $('#carner_price').prop('readonly', false);
                } else {
                    $('#carner_price').val('');
                    $('#carner_price').prop('readonly', true);
                }
            });

            // Event listener for plot size and plot rate change
            $('#plot_size, #plot_rate').on('input', function () {
                plotTotalPrice();
            });
            plotTotalPrice();
            function plotTotalPrice() {
                var numberInput = $('#plot_rate').val();
                console.log(numberInput);


                // Remove commas for thousands separator
                var numericValue = numberInput.replace(/,/g, '');
                var plotSize = parseFloat($('#plot_size').val());
                var plotRate = parseFloat(numericValue);

                // Check if both plot size and plot rate are not empty
                if (plotSize && plotRate) {
                    // Calculate total price by multiplying plot size and plot rate
                    var totalPrice = plotSize * plotRate;

                    // Format totalPrice with commas for thousands separator
                    var formattedPrice = totalPrice.toLocaleString();

                    // Set the value of #total_price
                    $('#sub_total_price').val(formattedPrice);
                    updateGrandTotal();
                }
            }
            function updateGrandTotal() {
                var subTotalPrice = parseFloat($('#sub_total_price').val().replace(/,/g, '')) || 0;
                var parkFacing = parseFloat($('#park_facing').val().replace(/,/g, '')) || 0;
                var carnerPrice = parseFloat($('#carner_price').val().replace(/,/g, '')) || 0;
                var discount_value = parseFloat($('#discount_value').val().replace(/,/g, '')) || 0;

                var grandTotal = (subTotalPrice + parkFacing + carnerPrice) - discount_value;
                var formattedGrandTotal = grandTotal.toLocaleString();
                $('#total_price').val(formattedGrandTotal);
            }
            // Event listener for sub total price, park facing, and carner price change
            $('#sub_total_price, #park_facing, #carner_price , #discount_value').on('input', function () {
                totalPrice();
            });
            totalPrice();
            function totalPrice() {
                var subTotalPrice = parseFloat($('#sub_total_price').val().replace(/,/g, '')) || 0; // Remove commas for thousands separator

                // Retrieve park facing and ensure it defaults to 0 if empty
                var parkFacing = parseFloat($('#park_facing').val().replace(/,/g, '')) || 0; // Remove commas for thousands separator

                // Retrieve carner price and ensure it defaults to 0 if empty
                var carnerPrice = parseFloat($('#carner_price').val().replace(/,/g, '')) || 0; // Remove commas for thousands separator

                var discount_value = parseFloat($('#discount_value').val().replace(/,/g, '')) || 0; // Remove commas for thousands separator

                // Check if sub total price, park facing, and carner price are valid numbers
                if (!isNaN(parkFacing) && !isNaN(carnerPrice)) {
                    // Calculate total price by adding sub total price, park facing, and carner price
                    var totalPrice = (subTotalPrice + parkFacing + carnerPrice) - discount_value;

                    // Format totalPrice with commas for thousands separator
                    var formattedPrice = totalPrice.toLocaleString();

                    // Set the value of #total_price
                    $('#total_price').val(formattedPrice);
                }
            }




        });
       

    </script>
<script>
function formatAmount(input) {
  if (!input) return;

  // Take only the part before the decimal point
  let raw = String(input.value ?? '');
  raw = raw.split('.')[0];                 // "100000.00" -> "100000"
  raw = raw.replace(/[^0-9]/g, '');        // remove commas/anything non-digit
  raw = raw.replace(/^0+(?=\d)/, '');      // remove leading zeros but keep single 0

  // Add commas
  raw = raw.replace(/\B(?=(\d{3})+(?!\d))/g, ',');

  input.value = raw;
}

// Format on page load
$(function () {
  const ids = ['plot_rate', 'total_price', 'carner_price', 'discount_value', 'party_fee'];

  ids.forEach((id) => {
    const el = $('#'+$.escapeSelector(id))[0];
    if (el && el.value) formatAmount(el);
  });
});
</script>



@endsection

@if(request()->boolean('booking_modal'))
    @push('script')
        <script>
$(function(){
    // File Transfer owns its submission; do not install the generic native-submit bridge.
    const form=document.getElementById('booking-transfer-form'),button=document.getElementById('booking-transfer-submit');
    if(new URLSearchParams(location.search).get('booking_modal')!=='1'||window.parent===window)return;
    const root=document.querySelector('.content-wrapper');
    if(!root||!form||!button)return;
    const footer=document.createElement('div');footer.className='bm-booking-editor-footer';
    button.setAttribute('form',form.id);button.classList.add('bm-booking-modal-submit');footer.appendChild(button);root.appendChild(footer);
    const resize=()=>window.parent.postMessage({type:'bm-booking-editor-size'},location.origin);
    if(window.ResizeObserver)new ResizeObserver(resize).observe(root);
    $(window).on('load.blueTransfer',resize);resize();
});
</script>
    @endpush
@endif
