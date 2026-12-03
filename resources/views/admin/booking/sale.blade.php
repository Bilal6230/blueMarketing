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
        @if($errors->any())
            <div class="alert alert-danger mx-3" role="alert">
                <strong>Booking could not be saved.</strong>
                <ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif
        <form method="POST" action="{{ route('bookings.store') }}">
            <section class="content">
                <div class="container-fluid">
                    <div class="row">

                        <div class="col-md-7">
                            <div class="card">
                                <div class="card-header">
                                    <h3 class="card-title">Buyer & Property Details</h3>
                                </div><!-- /.card-header -->
                                <div class="card-body">
                                    @csrf
                                    <div class="row">
                                        <div class="col-md-4">
                                            <div class="form-group">
                                                <input type="text" class="form-control" id="booking_id" name="booking_id"
                                                    value="{{ get_new_booking_number() }}" disabled>
                                            </div>
                                        </div>

                                        <div class="col-md-4">
                                            <div class="form-group">
                                                {{-- <label for="booking_date">Booking Date</label> --}}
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

                                        <input type="hidden" name="project_id" id="project_id" value="{{ $selectedProject->id }}">
                                        <div class="col-12 mb-2"><small class="text-muted">Selected project: <strong>{{ $selectedProject->project }}</strong> (global selector)</small></div>
                                        <div class="col-12 form-group">
                                            <label for="customer_id">CRM Customer *</label>
                                            <select name="customer_id" id="customer_id" required><option value="">Search name, mobile, phone, CNIC or CRM ID</option></select>
                                            @can('create lead')<small><a href="{{ route('crm.lead.index') }}" target="_blank" rel="noopener">Create customer in CRM</a> — return here and search after saving.</small>@endcan
                                        </div>
                                        @include('admin.booking.buyer-preview',['buyer'=>null])
                                        <div class="col-md-4">
                                            <div class="form-group">
                                                {{-- <label for="plot_type">Plot Type</label> --}}
                                                <select class="form-control select2" name="plot_type" id="plot_type" required>
                                                    <option value="">Select Plot type</option>
                                                    <option value="1">Residential</option>
                                                    <option value="2">Commercial</option>

                                                </select>
                                                @error('plot_type')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror

                                            </div>
                                        </div>

                                        <div class="col-md-4">
                                            <div class="form-group">
                                                <select class="form-control select2" name="plot_id" id="plot_id" required>
                                                    <option value="">Select Plot</option>
                                                </select>
                                                @error('plot_id')
                                                    <div class="invalid-feedback">{{ $message }}</div>
                                                @enderror
                                            </div>
                                        </div>

                                        <div class="col-md-4">
                                            <div class="form-group">
                                                <input type="text" class="form-control" id="plot_size" name="plot_size"
                                                    required placeholder="Plot Size" readonly>
                                                <small id="booking-plot-unit" class="text-muted"></small>
                                            </div>
                                        </div>


                                        <div class="col-md-6 d-none">
                                            <div class="form-group">
                                                <select class="form-control select2" name="broker_id" id="broker_id">
                                                    <option value="">Select Broker</option>

                                                    @foreach ($brokers as $v)
                                                        <option value="{{ $v->id }}">{{ $v->name }}</option>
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
                                                <select class="form-control" id="status" name="status" required
                                                    placeholder="Status">
                                                      <option value="active" {{ old('status', 'active') === 'active' ? 'selected' : '' }}>Active</option>
                                                      <option value="inactive" {{ old('status') === 'inactive' ? 'selected' : '' }}>Inactive</option>
                                                </select>
                                            </div>
                                        </div>

                                        <div class="col-md-12">
                                            <div class="form-group">
                                                <textarea class="form-control" id="details" name="details" rows="3"
                                                    placeholder="Details"></textarea>

                                            </div>
                                        </div>
                                        @include('admin.booking.agreement-fields')
                                    </div><!-- /.row -->
                                    <button type="submit" class="btn btn-primary">Submit</button>
                                </div><!-- /.card-body -->
                            </div><!-- /.card -->
                        </div><!-- /.col -->


                        <div class="col-md-5">
                            <div class="card">
                                <div class="card-header">
                                    <h3 class="card-title">Sale Pricing</h3>
                                </div><!-- /.card-header -->
                                <div class="card-body">

                                    <div class="row">
                                        <div class="col-md-3">
                                            <div class="form-group">
                                                <input type="text" class="form-control"
                                                    id="plot_rate" name="plot_rate" placeholder="Rate / Marla " readonly>
                                            </div>
                                        </div>
                                        <div class="col-md-9">
                                            <div class="form-group">
                                                <input type="text" class="form-control" id="sub_total_price"
                                                    name="sub_total_price" placeholder="Total Price" readonly>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row">
                                        <div class="col-md-3">
                                            <div class="form-group">
                                                <select class="form-control" id="is_park" name="is_park" required
                                                    placeholder="Park Facing">
                                                    <option value="1">Yes</option>
                                                    <option value="0" selected>No</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-md-9">
                                            <div class="form-group">
                                                <input type="text" class="form-control" id="park_facing" name="park_facing"
                                                    placeholder="Park Facing Charges " readonly>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="row">
                                        <div class="col-md-3">
                                            <div class="form-group">
                                                <select class="form-control" id="is_corner" name="is_corner" required
                                                    placeholder="Corner Facing">
                                                    <option value="1">Yes</option>
                                                    <option value="0" selected>No</option>
                                                </select>
                                            </div>
                                        </div>
                                        <div class="col-md-9">
                                            <div class="form-group">
                                                <input type="text" class="form-control" id="carner_price"
                                                    name="carner_price" placeholder="Carner Charges " readonly>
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
                                                    name="discount_value" placeholder="Discount Amount (optional)" value="{{ old('discount_value','0') }}">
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
                                                    placeholder="Grand Total" readonly>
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
        $(document).ready(function () {
            const buyerUrl=@json(route('booking.buyer-options'));
            const $buyer=$('#customer_id');
            const buyerControl=new TomSelect($buyer[0],{
                valueField:'id',labelField:'text',searchField:['text','buyer_name','father_name','cnic','mobile','phone'],maxOptions:30,loadThrottle:300,preload:'focus',shouldLoad:()=>true,
                load:function(query,callback){
                    $.ajax({url:buyerUrl,data:{q:query},dataType:'json'}).done(function(r){callback(r.items);}).fail(function(){callback();});
                },
                onChange:function(value){
                    const buyer=this.options[value]||{};
                    $.each(['buyer_name','father_name','cnic','mobile','phone','address','email','whatsapp'],function(_,key){$('#booking-buyer-'+key).val(buyer[key]||'');});
                    $('#booking-buyer-version').val(buyer.version||'');
                    $('.bm-buyer-edit,.bm-crm-sync').prop('checked',false).trigger('change');
                }
            });
            const previousBuyer=@json(old('customer_id'));
            if(previousBuyer)$.ajax({url:buyerUrl,data:{id:previousBuyer},dataType:'json'}).done(function(r){if(r.items.length){buyerControl.addOption(r.items[0]);buyerControl.setValue(String(previousBuyer));}});
            $(window).on('focus.bookingBuyer',function(){buyerControl.clearOptions();buyerControl.loadedSearches={};});
            let plotRequest=null;
            let dealerIndex=0;
            $('.bm-add-booking-dealer').on('click',function(){
                if($('.bm-dealer-row').length>=20)return;
                const row=$($('#bm-booking-dealer-template').html());
                row.find('[data-field]').each(function(){$(this).attr('name','dealers['+dealerIndex+']['+$(this).data('field')+']');});dealerIndex++;
                $('#bm-booking-dealers').append(row);row.find('[data-field=commission_type]').trigger('change');
            });
            $(document).on('click','.bm-remove-booking-dealer',function(){$(this).closest('.bm-dealer-row').remove();});
            function updateDealerAmounts(){ $('.bm-dealer-row').each(function(){const r=$(this),fixed=r.find('[data-field=commission_type]').val()==='fixed',basis=r.find('[data-field=basis]'),percent=r.find('[data-field=percentage]'),amount=r.find('[data-field=amount]');
                if(fixed){basis.val('fixed');percent.val('').prop('disabled',true);amount.prop('readonly',false).prop('required',true);}
                else{if(basis.val()==='fixed')basis.val('after_discount');percent.prop('disabled',false).prop('required',true);amount.prop('readonly',true).prop('required',false);let base=Number(String($('#total_price').val()||'0').replace(/,/g,''))||0;if(basis.val()==='before_discount')base+=Number(String($('#discount_value').val()||'0').replace(/,/g,''))||0;amount.val((base*(Number(percent.val())||0)/100).toFixed(2));}
            }); }
            $(document).on('input change','.bm-dealer-row input,.bm-dealer-row select',updateDealerAmounts);
            $(document).on('change','.bm-buyer-edit',function(){const enabled=$(this).is(':checked');$('.bm-buyer-field').prop('readonly',!enabled);$('.bm-crm-sync').prop('disabled',!enabled);if(!enabled)$('.bm-crm-sync').prop('checked',false);});
            function fetch_plot_list(plot_type) {
                if(plotRequest)plotRequest.abort();
                $('#plot_id').empty().append($('<option>',{value:'',text:'Loading plots...'})).trigger('change');
                plotRequest=$.ajax({
                    url: '/admin/get-plots', // URL to your route
                    type: 'POST', // Use POST method for sending data
                    data: {
                        _token: '{{ csrf_token() }}', // Add CSRF token
                        plot_type: plot_type, // Pass project ID to server
                        project_id: '{{ getSelectedTown() }}',
                        booking_date: $('input[name="booking_date"]').val()
                    },
                    success: function (data) {
                        $('#plot_id').empty();
                        $('#plot_id').append('<option value="">Select Plot</option>');
                        $.each(data, function (key, plot) {
                            $('#plot_id').append($('<option>', {
                                value: plot.id,
                                text: plot.name,
                                'data-size': plot.size,
                                'data-unit': plot.unit || '',
                                'data-corner': plot.is_corner ? '1':'0',
                                'data-rate': plot.suggested_rate ?? '',
                                'data-corner-percent': plot.corner_charge_percent ?? '',
                                'data-facing-percent': plot.facing_charge_percent ?? ''
                            }));
                        });
                        $('#plot_id').trigger('change');
                    },error:function(xhr,status){if(status!=='abort')$('#plot_id').empty().append($('<option>',{value:'',text:'Unable to load plots'})).trigger('change');}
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

            $('input[name="booking_date"]').on('change', function () {
                const plotType = $('#plot_type').val();
                if (plotType) fetch_plot_list(plotType);
            });

            $('#plot_id').change(function (e) {
                e.preventDefault();
                // on change plot id get plot size from selected plot data-size and append it to plot size field
                var selectedPlotSize = $(this).find(':selected').data('size'); // Get the data-size attribute of the selected plot
                $('#plot_size').val(selectedPlotSize || '');
                $('#booking-plot-unit').text($(this).find(':selected').attr('data-unit') || '');
                $('#is_corner').val($(this).find(':selected').attr('data-corner') || '0').trigger('change'); // Set the value of the plot size input field to the selected plot's size
                var suggestedRate = $(this).find(':selected').data('rate');
                $('#plot_rate').val(suggestedRate === undefined ? '' : suggestedRate);
                $('#sub_total_price').val('0');
                if (selectedPlotSize && suggestedRate) $('#sub_total_price').val((Number(selectedPlotSize)*Number(suggestedRate)).toFixed(2));
                if (selectedPlotSize > 0) {
                    $('#plot_rate').prop('readonly', false); // Make plot_rate input field writable
                } else {
                    $('#plot_rate').prop('readonly', true); // Make plot_rate input field readonly
                }
                updateConfiguredCharges();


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
                updateConfiguredCharges();
            });

            $('#is_corner').change(function () {
                if ($(this).val() == 1) {
                    $('#carner_price').prop('readonly', false);
                } else {
                    $('#carner_price').val('');
                    $('#carner_price').prop('readonly', true);
                }
                updateConfiguredCharges();
            });

            // Event listener for plot size and plot rate change
            $('#plot_size, #plot_rate').change(function () {
                var numberInput = $('#plot_rate').val();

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
                    updateConfiguredCharges();
                    updateGrandTotal();

                }
            });
            function updateConfiguredCharges() {
                const option = $('#plot_id').find(':selected');
                const subtotal = parseFloat($('#sub_total_price').val().replace(/,/g, '')) || 0;
                const facingPercent = option.attr('data-facing-percent');
                const cornerPercent = option.attr('data-corner-percent');
                if ($('#is_park').val() == 1 && facingPercent !== undefined && facingPercent !== '') {
                    $('#park_facing').val((Math.round((subtotal * parseFloat(facingPercent) / 100 + Number.EPSILON) * 100) / 100).toFixed(2)).prop('readonly', true);
                } else if ($('#is_park').val() == 0) {
                    $('#park_facing').val('0').prop('readonly', true);
                }
                if ($('#is_corner').val() == 1 && cornerPercent !== undefined && cornerPercent !== '') {
                    $('#carner_price').val((Math.round((subtotal * parseFloat(cornerPercent) / 100 + Number.EPSILON) * 100) / 100).toFixed(2)).prop('readonly', true);
                } else if ($('#is_corner').val() == 0) {
                    $('#carner_price').val('0').prop('readonly', true);
                }
                updateGrandTotal();
            }
            function updateGrandTotal() {
                var subTotalPrice = parseFloat($('#sub_total_price').val().replace(/,/g, '')) || 0;
                var parkFacing = parseFloat($('#park_facing').val().replace(/,/g, '')) || 0;
                var carnerPrice = parseFloat($('#carner_price').val().replace(/,/g, '')) || 0;
                var discount_value = parseFloat($('#discount_value').val().replace(/,/g, '')) || 0;

                var grandTotal = (subTotalPrice + parkFacing + carnerPrice) - discount_value;
                var formattedGrandTotal = grandTotal.toLocaleString();
                $('#total_price').val(formattedGrandTotal);
                updateDealerAmounts();
            }
            // A blank Discount must never be required as a trigger for
            // computing the read-only Grand Total on Booking creation.
            $('form[action="{{ route('bookings.store') }}"]').on('submit',function(event){
                if($.trim($('#discount_value').val())==='')$('#discount_value').val('0');
                var rate=parseFloat(String($('#plot_rate').val()||'').replace(/,/g,''))||0;
                var size=parseFloat(String($('#plot_size').val()||'').replace(/,/g,''))||0;
                if(rate>0&&size>0){
                    $('#sub_total_price').val((rate*size).toLocaleString('en-US'));
                    updateConfiguredCharges();
                }
                updateGrandTotal();
                var total=parseFloat(String($('#total_price').val()||'').replace(/,/g,''))||0;
                if(total<=0){
                    event.preventDefault();
                    if(window.Swal)Swal.fire({icon:'warning',title:'Invalid Booking Price',
                        text:'Select a plot with a positive rate. Discount can be zero.'});
                    else alert('Select a plot with a positive sale price.');
                }
            });
            // Event listener for sub total price, park facing, and carner price change
            $('#sub_total_price, #park_facing, #carner_price , #discount_value').on('input', function () {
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
            });




        });

        function formatAmount(input) {
            // Remove non-numeric characters and leading zeros
            let value = input.value.replace(/[^0-9]/g, '').replace(/^0+/, '');

            // Add commas for thousands separator
            value = value.replace(/\B(?=(\d{3})+(?!\d))/g, ',');

            // Update the input value
            input.value = value;
        }

    </script>



@endsection

@if(request()->boolean('booking_modal'))
    @push('script')
        <script src="{{ asset('js/booking-modal-bridge.js') }}?v=1"></script>
    @endpush
@endif
