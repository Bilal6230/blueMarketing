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
        <form id="bm-booking-create-form" method="POST" action="{{ route('bookings.store') }}">
            <section class="content">
                <div class="container-fluid">
                    @include('admin.booking.editor-tabs')
                    <div class="tab-content bm-booking-tab-content"><div class="tab-pane fade show active" id="bm-booking-buyer" role="tabpanel" aria-labelledby="bm-tab-buyer"><div class="row">

                        <div class="col-12">
                            <div class="card">
                                <div class="card-header">
                                    <h3 class="card-title">Buyer Details</h3>
                                </div><!-- /.card-header -->
                                <div class="card-body">
                                    @csrf
                                    <div class="row">
                                        <div class="col-md-4">
                                            <div class="form-group">
                                                <input type="text" class="form-control" id="booking_id" name="booking_id"
                                                    value="{{ config('booking.lifecycle_enabled', false) ? 'Assigned on draft save' : get_new_booking_number() }}" disabled>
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
</div></div></div></div></div></div>
<div class="tab-pane fade" id="bm-booking-property" role="tabpanel" aria-labelledby="bm-tab-property"><div class="card"><div class="card-header"><h3 class="card-title">Property Details</h3></div><div class="card-body"><div class="row">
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
</div></div></div></div>
<div class="tab-pane fade" id="bm-booking-price" role="tabpanel" aria-labelledby="bm-tab-price"><div class="row">                        <div class="col-12" id="pricing">
                            <div class="card">
                                <div class="card-header">
                                    <h3 class="card-title">Sale Pricing</h3>
                                </div><!-- /.card-header -->
                                <div class="card-body">

<div class="row">
<div class="col-md-4 form-group"><label>Rate per Unit</label><input class="form-control" id="plot_rate" name="plot_rate" readonly></div>
<div class="col-md-4 form-group"><label>Base Plot Value</label><input class="form-control" id="sub_total_price" name="sub_total_price" readonly></div>
<input type="hidden" id="is_corner" name="is_corner" value="0">
<input type="hidden" id="is_park" name="is_park" value="0">
<div class="col-md-4 form-group" data-inventory-charge="corner" style="display:none"><label>Corner Charges</label><input class="form-control" id="carner_price" name="carner_price" value="0" readonly></div>
<div class="col-md-4 form-group" data-inventory-charge="park" style="display:none"><label for="park_facing">Front Facing Charges</label><input class="form-control" id="park_facing" name="park_facing" value="0" readonly></div>
<div class="col-md-4 form-group"><label>Other Property Charges</label><input type="number" min="0" step=".01" class="form-control" id="bm-other-charges" name="other_charges" value="0" @readonly(!auth()->user()->can('update booking price'))></div>
<div class="col-md-4 form-group"><label>Other Charges Description</label><input class="form-control" id="bm-other-charges-reason" name="other_charges_reason" maxlength="1000" @disabled(!auth()->user()->can('update booking price'))></div>
<div class="col-md-4 form-group"><label>Total Before Discount</label><input class="form-control" id="bm-price-gross" readonly></div>
<div class="col-md-4 form-group"><label>Discount Type</label><select class="form-control" id="bm-discount-type" name="discount_type" @disabled(!auth()->user()->can('update booking price'))><option value="fixed">Fixed Amount</option><option value="percentage">Percentage</option></select></div>
<div class="col-md-4 form-group"><label>Discount Percentage</label><input type="number" class="form-control" id="bm-discount-percent" name="discount_percentage" min="0" max="100" step=".0001" disabled></div>
<div class="col-md-4 form-group"><label>Discount Amount</label><input class="form-control" id="discount_value" name="discount_value" value="0" @readonly(!auth()->user()->can('update booking price'))></div>
<div class="col-md-4 form-group"><label>Discount Reason</label><input class="form-control" id="bm-discount-reason" name="discount_reason" maxlength="1000" @disabled(!auth()->user()->can('update booking price'))></div>
<div class="col-md-4 form-group"><label>Approved By (signed-in authorized user)</label><input class="form-control" value="{{ auth()->user()->can('update booking price') ? auth()->user()->name : 'Not authorized' }}" readonly></div>
<div class="col-md-4 form-group"><label>Effective Rate per Unit</label><input class="form-control" id="bm-effective-rate" readonly></div>
<div class="col-md-8 form-group"><label>Final Sale Value After Discount</label><input class="form-control font-weight-bold" id="total_price" name="total_price" readonly></div>
</div>
                                </div><!-- /.card-body -->
                            </div><!-- /.card -->
                        </div><!-- /.col --></div></div>
@include('admin.booking.payment-plan')
@include('admin.booking.agreement-fields')
</div>
<div class="d-flex justify-content-end mb-2"><button type="submit" class="btn btn-primary">{{ config('booking.lifecycle_enabled', false) ? 'Save Draft Booking' : 'Submit' }}</button></div>
                </div><!-- /.container-fluid -->
            </section><!-- /.content -->
        @include('admin.booking.partials.custom-fields-form')
</form>
    </div><!-- /.content-wrapper -->
@endsection

@section('js')
<script src="{{ asset('js/booking-payment-plan.js') }}?v=4"></script>
<script src="{{ asset('js/booking-editor-tabs.js') }}?v=1"></script>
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
            const previous=@json(session()->getOldInput());
            const restore=String(previous.project_id||'')===String($('#project_id').val());
            function restoreFields(values,prefix=''){
                Object.entries(values||{}).forEach(([key,value])=>{
                    const name=prefix?prefix+'['+key+']':key;
                    if(value!==null&&typeof value==='object'){restoreFields(value,name);return;}
                    const fields=$('form[action="{{ route('bookings.store') }}"] :input').filter(function(){return this.name===name&&!this.disabled&&!this.readOnly&&this.type!=='file'&&this.type!=='hidden';});
                    fields.each(function(){if(this.type==='checkbox'||this.type==='radio')this.checked=String(this.value)===String(value);else $(this).val(value??'');});
                });
            }
            const previousBuyer=restore?previous.customer_id:null;
            if(previousBuyer)$.ajax({url:buyerUrl,data:{id:previousBuyer},dataType:'json'}).done(function(r){if(r.items.length){buyerControl.addOption(r.items[0]);buyerControl.setValue(String(previousBuyer));if(previous.buyer_edit){$('.bm-buyer-edit').prop('checked',true).trigger('change');restoreFields({buyer:previous.buyer,crm_sync:previous.crm_sync});}}});
            $(window).on('focus.bookingBuyer',function(){buyerControl.clearOptions();buyerControl.loadedSearches={};});
            let plotRequest=null;
            const canChangePrice=@json(auth()->user()->can('update booking price'));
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
            function fetch_plot_list(plot_type, restorePlot=false) {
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
                                'data-park': plot.is_park ? '1':'0',
                                'data-facing-name': plot.facing_name || '',
                                'data-rate': plot.suggested_rate ?? '',
                                'data-corner-percent': plot.corner_charge_percent ?? '',
                                'data-facing-percent': plot.facing_charge_percent ?? ''
                            }));
                        });
                        if(restorePlot)$('#plot_id').val(String(previous.plot_id||''));
                        $('#plot_id').trigger('change');
                        if(restorePlot&&$('#plot_id').val()){
                            restoreFields(previous);
                            if(canChangePrice){
                                ['plot_rate','park_facing','carner_price'].forEach(id=>{const field=$('#'+id);if(!field.prop('readonly')&&previous[id]!=null)field.val(previous[id]).data('manual-charge',true);});
                            }
                            updateBasePrice();
                        }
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
                    if(plotRequest)plotRequest.abort();
                    $('#plot_id').append('<option value="">Select Plot</option>').trigger('change');
                }
            });

            $('input[name="booking_date"]').on('change', function () {
                const plotType = $('#plot_type').val();
                if (plotType) fetch_plot_list(plotType);
            });

            $('#plot_id').change(function () {
                const option=$(this).find(':selected'),selected=!!$(this).val();
                $('#plot_size').val(option.attr('data-size')||'');
                const unit=option.attr('data-unit')||'';
                $('#booking-plot-unit').text(({1:'Square Feet',2:'Marla',3:'Kanal'})[unit]||unit);
                $('#is_corner').val(selected&&option.attr('data-corner')==='1'?'1':'0');
                $('#is_park').val(selected&&option.attr('data-park')==='1'?'1':'0');
                $('[data-inventory-charge="park"] label').text((option.attr('data-facing-name')||'Front Facing')+' Charges');
                const rate=option.attr('data-rate')||'';
                $('#plot_rate').val(rate).prop('readonly',!selected||(!canChangePrice&&!!rate));
                $('#park_facing,#carner_price').val('0').data('manual-charge',false);
                updateBasePrice();
            });

            function updateBasePrice(){
                const size=Number(String($('#plot_size').val()||'').replace(/,/g,''))||0;
                const rate=Number(String($('#plot_rate').val()||'').replace(/,/g,''))||0;
                $('#sub_total_price').val((Math.round((size*rate+Number.EPSILON)*100)/100).toFixed(2));
                updateConfiguredCharges();
            }
            $('#plot_size, #plot_rate').on('input change',updateBasePrice);
            function updateConfiguredCharges() {
                const option=$('#plot_id').find(':selected');
                const subtotal=Number(String($('#sub_total_price').val()||'0').replace(/,/g,''))||0;
                function charge(flag,field,key,percent){
                    const enabled=$(flag).val()==='1',amount=$(field);
                    $('[data-inventory-charge="'+key+'"]').toggle(enabled);
                    amount.prop('readonly',!enabled||!canChangePrice);
                    if(!enabled)amount.val('0').data('manual-charge',false);
                    else if(!amount.data('manual-charge')){
                        amount.val((Math.round((subtotal*(Number(percent)||0)/100+Number.EPSILON)*100)/100).toFixed(2));
                    }
                }
                charge('#is_park','#park_facing','park',option.attr('data-facing-percent'));
                charge('#is_corner','#carner_price','corner',option.attr('data-corner-percent'));
                updateGrandTotal();
            }
            function updateGrandTotal() {
                var subTotalPrice = parseFloat($('#sub_total_price').val().replace(/,/g, '')) || 0;
                var parkFacing = parseFloat($('#park_facing').val().replace(/,/g, '')) || 0;
                var carnerPrice = parseFloat($('#carner_price').val().replace(/,/g, '')) || 0;
                var discount_value = parseFloat($('#discount_value').val().replace(/,/g, '')) || 0;

                const other=Number($('#bm-other-charges').val())||0;
                $('#bm-other-charges-reason').prop('required',other>0);
                const gross=subTotalPrice+parkFacing+carnerPrice+other;
                const percentage=$('#bm-discount-type').val()==='percentage';
                const authorized=@json(auth()->user()->can('update booking price'));
                $('#bm-discount-percent').prop('disabled',!percentage||!authorized);
                $('#discount_value').prop('readonly',percentage||!authorized);
                if(percentage){discount_value=Math.round((gross*(Number($('#bm-discount-percent').val())||0)/100+Number.EPSILON)*100)/100;$('#discount_value').val(discount_value.toFixed(2));}
                else $('#bm-discount-percent').val(gross>0?(discount_value/gross*100).toFixed(4):'0.0000');
                $('#bm-price-gross').val(gross.toFixed(2));
                $('#bm-discount-reason').prop('required',discount_value>0&&authorized);
                var grandTotal = gross - discount_value;
                const size=Number($('#plot_size').val())||0;
                $('#bm-effective-rate').val(size>0?(grandTotal/size).toFixed(2):'');
                var formattedGrandTotal = grandTotal.toLocaleString('en-US',{minimumFractionDigits:2,maximumFractionDigits:2});
                $('#total_price').val(formattedGrandTotal);
                updateDealerAmounts();
                $(document).trigger('bm:booking-price-updated');
            }
            // A blank Discount must never be required as a trigger for
            // computing the read-only Grand Total on Booking creation.
            $('form[action="{{ route('bookings.store') }}"]').attr('novalidate','novalidate').on('submit',function(event){
                event.preventDefault();
                const $form=$(this);if($form.data('confirming')||!$.blueUiFeedback.validate($form))return;
                if($.trim($('#discount_value').val())==='')$('#discount_value').val('0');
                var rate=parseFloat(String($('#plot_rate').val()||'').replace(/,/g,''))||0;
                var size=parseFloat(String($('#plot_size').val()||'').replace(/,/g,''))||0;
                if(rate>0&&size>0){
                    updateBasePrice();
                }
                updateGrandTotal();
                var total=parseFloat(String($('#total_price').val()||'').replace(/,/g,''))||0;
                if(total<=0){
                    event.preventDefault();
                    $.blueValidationFeedback.showFields([{field:$('#plot_rate'),message:'Select a plot with a positive rate.'}]);
                    $.blueUiFeedback.notify('error','Select a plot with a positive rate. Discount can be zero.','Invalid Booking Price');
                    return;
                }
                $form.data('confirming',true);
                $.blueUiFeedback.confirm({title:'Save booking?',confirmText:'Yes, Save'}).then(function(ok){if(ok)$form[0].submit();}).finally(function(){$form.removeData('confirming');});
            });
            $('#park_facing,#carner_price').on('input change',function(){
                $(this).data('manual-charge',true);
                updateGrandTotal();
            });
            $('#discount_value').on('input change',updateGrandTotal);
            $('#bm-discount-type,#bm-discount-percent,#bm-other-charges').on('input change',updateGrandTotal);
            if(restore){
                restoreFields(previous);
                Object.values(previous.dealers||{}).slice(0,20).forEach(dealer=>{
                    $('.bm-add-booking-dealer').first().trigger('click');
                    const row=$('#bm-booking-dealers .bm-dealer-row').last();
                    Object.entries(dealer||{}).forEach(([key,value])=>row.find('[data-field]').filter(function(){return $(this).data('field')===key;}).val(value));
                    updateDealerAmounts();
                });
                $('#broker_id,#plot_type').trigger('change.select2');
                if($('#plot_type').val())fetch_plot_list($('#plot_type').val(),true);
            }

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
        <script src="{{ asset('js/booking-modal-bridge.js') }}?v=2"></script>
    @endpush
@endif
