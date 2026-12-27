<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ trim($__env->yieldContent('title', $title ?? 'Dashboard')) . ' - ' . Setting::getValue('app_name') }}</title>
    <link rel="icon" href="{{ \App\Support\ProjectBranding::logoUrl() }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    

    <!-- Google Font: Source Sans Pro -->
    <link rel="stylesheet"
        href="https://fonts.googleapis.com/css?family=Source+Sans+Pro:300,400,400i,700&display=fallback">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="{{ asset('template/admin/plugins/fontawesome-free/css/all.min.css') }}">
    <!-- daterange picker -->
    <link rel="stylesheet" href="{{ asset('template/admin/plugins/daterangepicker/daterangepicker.css') }}">
    <!-- Ionicons -->
    <link rel="stylesheet" href="https://code.ionicframework.com/ionicons/2.0.1/css/ionicons.min.css">
    <!-- Theme style -->
    <link rel="stylesheet" href="{{ asset('template/admin/dist/css/adminlte.min.css') }}">
    <!-- iCheck for checkboxes and radio inputs -->
    <link rel="stylesheet" href="{{ asset('template/admin/plugins/icheck-bootstrap/icheck-bootstrap.min.css') }}">
    <!-- Bootstrap Color Picker -->
    <link rel="stylesheet"
        href="{{ asset('template/admin/plugins/bootstrap-colorpicker/css/bootstrap-colorpicker.min.css') }}">

    <!-- overlayScrollbars -->
    <link rel="stylesheet" href="{{ asset('template/admin/plugins/overlayScrollbars/css/OverlayScrollbars.min.css') }}">
    <!-- DataTables -->
    <link rel="stylesheet"
        href="{{ asset('template/admin/plugins/datatables-bs4/css/dataTables.bootstrap4.min.css') }}">
    <link rel="stylesheet"
        href="{{ asset('template/admin/plugins/datatables-responsive/css/responsive.bootstrap4.min.css') }}">
    <link rel="stylesheet"
        href="{{ asset('template/admin/plugins/datatables-buttons/css/buttons.bootstrap4.min.css') }}">

    <!-- Bootstrap Color Picker -->
    <link rel="stylesheet"
        href="{{ asset('template/admin/plugins/bootstrap-colorpicker/css/bootstrap-colorpicker.min.css') }}">


    <!-- Select2 -->
    <link rel="stylesheet" href="{{ asset('template/admin/plugins/select2/css/select2.min.css') }}">
    <link rel="stylesheet"
        href="{{ asset('template/admin/plugins/select2-bootstrap4-theme/select2-bootstrap4.min.css') }}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tom-select/dist/css/tom-select.css">

    <!-- Bootstrap4 Duallistbox -->
    <link rel="stylesheet"
        href="{{ asset('template/admin/plugins/bootstrap4-duallistbox/bootstrap-duallistbox.min.css') }}">
    <!-- BS Stepper -->
    <link rel="stylesheet" href="{{ asset('template/admin/plugins/bs-stepper/css/bs-stepper.min.css') }}">
    <!-- dropzonejs -->
    <link rel="stylesheet" href="{{ asset('template/admin/plugins/dropzone/min/dropzone.min.css') }}">

    <!-- Custom style -->
    <link rel="stylesheet" href="{{ asset('template/admin/dist/css/custom.css') }}?v={{ time() }}">
    <link rel="stylesheet" href="{{ asset('template/admin/dist/css/theme.css') }}?v={{ time() }}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.css">
    <link rel="stylesheet" href="{{ asset('css/blue-table-skeleton.css') }}?v=2">
    <link rel="stylesheet" href="{{ asset('css/blue-design-system.css') }}?v=5">
<link rel="stylesheet" href="{{ asset('css/finance-voucher-compact.css') }}?v=1">
    <link rel="stylesheet" href="{{ asset('css/blue-action-menu.css') }}?v=3">
    <link rel="stylesheet" href="{{ asset('css/bm-capsule-navigation.css') }}?v=9">
    {{-- Critical first-frame table rules MUST arrive in HEAD before initial HTML is painted. --}}
    <style>
      .bm-modern-draft #bmDraftTable.bm-pending-directory tbody tr:not(.bm-cell-skeleton-row),
      .bm-modern-extra #example1.bm-pending-directory tbody tr:not(.bm-cell-skeleton-row) {display:none!important}
      .bm-voucher-directory .bm-skeleton-row td {height:44px;padding:8px 7px;vertical-align:middle}
      .bm-voucher-directory .bm-skeleton-neutral .bm-skeleton-bar {display:block;height:12px;border-radius:5px;background:linear-gradient(90deg,color-mix(in srgb,var(--voucher-accent,#1769e0) 13%,white) 22%,color-mix(in srgb,var(--voucher-accent,#1769e0) 5%,white) 42%,color-mix(in srgb,var(--voucher-accent,#1769e0) 13%,white) 67%);background-size:220% 100%;animation:bm-skeleton-pulse 1.3s ease-in-out infinite}
      @media(prefers-reduced-motion:reduce){.bm-voucher-directory .bm-skeleton-neutral .bm-skeleton-bar{animation:none}}
    </style>
    @if(request()->boolean('booking_modal') && request()->is('admin/booking/*'))
    <style>
      /* Only the booking editor iframe: suppress the application chrome. */
      html,body{height:100%;overflow:auto!important;background:#f6f9fd!important}
      body .main-header,body .main-footer,body .main-sidebar,body .control-sidebar,
      body .bm-capsule-flyout,body .bm-sidebar-edge,
      body .content-wrapper .content-header{display:none!important}
      body .main-content.page-content,body .content-wrapper{
        margin:0!important;width:100%!important;max-width:100%!important;
        min-height:0!important;height:auto!important;padding:4px 2px!important;
        background:#f6f9fd!important
      }
      body .content-wrapper .content{padding:0!important}
      body .content-wrapper .container-fluid{padding:8px 12px!important}
      body .content-wrapper .card{border:1px solid #c6d7eb!important;border-radius:9px!important}
      body .content-wrapper .card-header{background:#f4f9ff!important}
      body .content-wrapper .form-control{font-size:13px;border-radius:6px}
      body .content-wrapper label{font-size:13px;font-weight:650}
      body .content-wrapper button[type=submit]{font-weight:700}
      /* Shared modal footer remains outside all booking form cards. */
      body .content-wrapper .bm-booking-editor-footer{
        width:100%;display:flex;align-items:center;justify-content:flex-end;
        gap:9px;padding:0 19px 12px;margin:0;min-height:48px
      }
      body .content-wrapper .bm-booking-editor-footer .bm-booking-modal-submit{
        min-width:110px;min-height:35px;border-radius:6px;
        font-size:13px;font-weight:750;padding:7px 16px
      }
      body .content-wrapper .card{margin-bottom:10px!important}
    </style>
    @endif
    @stack('style')
    <link rel="stylesheet" href="{{ asset('css/blue-modern-directory-tools.css') }}?v=5">
    <style>
                .card-loader-overlay {
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(255, 255, 255, 0.9);
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            z-index: 1000;
            border-radius: 8px;
        }

        .custom_card {
            position: relative;
        }

        .voucher-tab-wrapper {
            position: relative;
        }

        .voucher-tab-remove {
            position: absolute;
            top: -8px;
            right: -8px;
            width: 20px;
            height: 20px;
            border-radius: 50%;
            background: #dc3545;
            color: white;
            border: none;
            font-size: 12px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 10;
        }

        .voucher-tab-remove:hover {
            background: #c82333;
        }

        .voucher-tab-remove i {
            font-size: 10px;
        }
        .switch {
            position: relative;
            display: inline-block;
            width: 45px;
            height: 21px;
            margin-bottom: 0;
            margin-top: 15px;
            margin-left: 11px;
        }

        .switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .slider {
            position: absolute;
            cursor: pointer;
            inset: 0;
            background-color: #dc3545;
            transition: .4s;
            border-radius: 50px;
        }

        .slider:before {
            position: absolute;
            content: "";
            height: 15px;
            width: 15px;
            left: 4px;
            bottom: 3px;
            background-color: white;
            transition: .4s;
            border-radius: 50%;
            box-shadow: 0 2px 6px rgba(0, 0, 0, .2);
        }

        input:checked + .slider {
            background-color: #28a745;
        }

        input:checked + .slider:before {
            transform: translateX(24px);
        }

        .slider.round {
            border-radius: 34px;
        }

        .status-loading {
            pointer-events: none;
            opacity: 0.6;
        }

    </style>
    <link rel="stylesheet" href="{{ asset('css/bm-notification-inbox.css') }}?v=4">
</head>

<body class="sidebar-collapse layout-fixed layout-navbar-fixed bm-capsule-shell">
    @php
        if (!$errors->isEmpty()) {
            alert()
                ->error('Notification', implode('<br>', $errors->all()))
                ->toToast()
                ->toHtml();
        }
    @endphp
    <div class="wrapper">
        {{-- The shell renders immediately; AJAX sections own their skeleton loading state. --}}

        <!-- Navbar -->
        @include('admin.layouts.navbar')
        <!-- /.navbar -->

        {{-- Keep exactly one permission-filtered navigation source. The legacy
             AdminLTE sidebar container is deliberately not rendered: it would
             reserve 4.6rem in sidebar-mini / sidebar-collapse mode. --}}
        <nav id="bm-menu-source" hidden aria-hidden="true">
            <ul class="nav nav-pills nav-sidebar flex-column">
                @include('admin.layouts.sidebar-menu')
            </ul>
        </nav>
        {{-- Floating capsule uses the same authorized links, not a second menu. --}}
        {{-- Collapsed sidebar activation strip: inactive on Dashboard. --}}
        <div id="bm-sidebar-edge" class="bm-sidebar-edge" aria-hidden="true"></div>
        <aside id="bm-capsule-flyout" class="bm-capsule-flyout" aria-label="Module navigation" aria-hidden="true">
            <button type="button" id="bm-sidebar-toggle" class="bm-sidebar-toggle"
                aria-label="Close navigation sidebar" title="Close sidebar">
                <i class="fas fa-chevron-left" aria-hidden="true"></i>
            </button>
            <div class="bm-capsule-cap">
                <span id="bm-capsule-symbol" class="bm-capsule-symbol"></span>
                <div>
                    <div id="bm-capsule-title" class="bm-capsule-title"></div>
                    <div class="bm-capsule-caption">{{ config('app.product_name') }} navigation</div>
                </div>
                <span id="bm-capsule-pin" class="bm-capsule-pin">Hover preview</span>
            </div>
            <nav id="bm-capsule-items" class="bm-capsule-items" aria-label="Module links"></nav>
        </aside>


        <!-- Content Wrapper. Contains page content -->
        <div class="main-content page-content">
            @yield('content')
        </div>
        <!-- /.content-wrapper -->

        @yield('modal')
        @include('admin.layouts.modal')
        <script src="{{ asset('template/admin/plugins/sweetalert2/sweetalert2.all.min.js') }}"></script>
        @include('sweetalert::alert', ['sharedSweetAlertLoaded' => true])
        @include('admin.layouts.footer')
    </div>
    <!-- ./wrapper -->
    <!-- jQuery -->
    <script src="{{ asset('template/admin/plugins/jquery/jquery.min.js') }}"></script>
    <script src="{{ asset('js/blue-table-skeleton.js') }}?v=3"></script>
    <meta name="blue-app-branding-url" content="{{ url('/api/v1/mobile/app-branding') }}">
    <script src="{{ asset('js/blue-realtime-sync.js') }}?v=2"></script>
    <script src="{{ asset('js/blue-app-media.js') }}?v=2"></script>
    <script src="{{ asset('js/blue-validation-feedback.js') }}?v=10"></script>
    <script src="{{ asset('js/blue-ui-feedback.js') }}?v=9"></script>
    <script src="{{ asset('js/finance-voucher-feedback.js') }}?v=14"></script>
    <script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
    <script src="https://cdn.jsdelivr.net/npm/tom-select/dist/js/tom-select.complete.min.js"></script>
    <script src="{{ asset('js/blue-modern-directory-tools.js') }}?v=10"></script>
    @yield('js')
    @include('admin.layouts.script')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/toastr.js/latest/toastr.min.js"></script>
    <!-- jQuery UI 1.11.4 -->
    <script src="{{ asset('template/admin/plugins/jquery-ui/jquery-ui.min.js') }}"></script>
    <!-- Resolve conflict in jQuery UI tooltip with Bootstrap tooltip -->
    <!-- DataTables  & Plugins -->
    <script src="{{ asset('template/admin/plugins/datatables/jquery.dataTables.min.js') }}"></script>
    <script src="{{ asset('template/admin/plugins/datatables-bs4/js/dataTables.bootstrap4.min.js') }}"></script>

    <script src="{{ asset('template/admin/plugins/datatables-responsive/js/dataTables.responsive.min.js') }}"></script>
    <script src="{{ asset('template/admin/plugins/datatables-responsive/js/responsive.bootstrap4.min.js') }}"></script>
    <script src="{{ asset('template/admin/plugins/datatables-buttons/js/dataTables.buttons.min.js') }}"></script>

    <script src="{{ asset('template/admin/plugins/datatables-buttons/js/dataTables.buttons.min.js') }}"></script>
    <script src="{{ asset('template/admin/plugins/jszip/jszip.min.js') }}"></script>
    <script src="{{ asset('template/admin/plugins/pdfmake/pdfmake.min.js') }}"></script>
    <script src="{{ asset('template/admin/plugins/pdfmake/vfs_fonts.js') }}"></script>
    <script src="{{ asset('template/admin/plugins/datatables-buttons/js/buttons.html5.min.js') }}"></script>
    <script src="{{ asset('template/admin/plugins/datatables-buttons/js/buttons.print.min.js') }}"></script>
    <script src="{{ asset('template/admin/plugins/datatables-buttons/js/buttons.colVis.min.js') }}"></script>

    <!-- jQuery Mapael -->
    <script src="{{ asset('template/admin/plugins/jquery-mousewheel/jquery.mousewheel.js') }}"></script>
    <script src="{{ asset('template/admin/plugins/raphael/raphael.min.js') }}"></script>
    <script src="{{ asset('template/admin/plugins/jquery-mapael/jquery.mapael.min.js') }}"></script>
    {{-- <script src="{{ asset('template/admin/plugin/jquery-mapael/maps/usa_states.min.js') }}"></script> --}}


    <!-- Select2 -->
    <script src="{{ asset('template/admin/plugins/select2/js/select2.full.min.js') }}"></script>
    <!-- Bootstrap4 Duallistbox -->
    <script src="{{ asset('template/admin/plugins/bootstrap4-duallistbox/jquery.bootstrap-duallistbox.min.js') }}">
    </script>
    <!-- InputMask -->
    <script src="{{ asset('template/admin/plugins/moment/moment.min.js') }}"></script>
    <script src="{{ asset('template/admin/plugins/inputmask/jquery.inputmask.min.js') }}"></script>

    <!-- date-range-picker -->
    <script src="{{ asset('template/admin/plugins/daterangepicker/daterangepicker.js') }}"></script>

    <!-- bootstrap color picker -->
    <script src="{{ asset('template/admin/plugins/bootstrap-colorpicker/js/bootstrap-colorpicker.min.js') }}"></script>
    <!-- Tempusdominus Bootstrap 4 -->
    <script src="{{ asset('template/admin/plugins/tempusdominus-bootstrap-4/js/tempusdominus-bootstrap-4.min.js') }}">
    </script>
    <!-- BS-Stepper -->
    <script src="{{ asset('template/admin/plugins/bs-stepper/js/bs-stepper.min.js') }}"></script>

    <!-- dropzonejs -->
    <script src="{{ asset('template/admin/plugins/dropzone/min/dropzone.min.js') }}"></script>



    <!-- ChartJS -->
    <script src="{{ asset('template/admin/plugins/chart.js/Chart.min.js') }}"></script>
    <script>
        $.widget.bridge('uibutton', $.ui.button)
    </script>


    <!-- Bootstrap 4 -->
    <script src="{{ asset('template/admin/plugins/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
    <!-- overlayScrollbars -->
    <script src="{{ asset('template/admin/plugins/overlayScrollbars/js/jquery.overlayScrollbars.min.js') }}"></script>
    @unless($embeddedVoucher ?? false)
        <!-- AdminLTE App -->
        <script src="{{ asset('template/admin/dist/js/adminlte.js') }}"></script>
        <script defer src="{{ asset('js/bm-capsule-navigation.js') }}?v=9"></script>

        <!-- AdminLTE dashboard demo (This is only for demo purposes) -->
        <script src="{{ asset('template/admin/dist/js/pages/dashboard2.js') }}"></script>
    @endunless
    <script src="{{ asset('js/pakistani-amount-words.js') }}"></script>



    <!-- Page specific script -->
    <script>
        $(function() {
            $("#example1").DataTable({
                "responsive": true,
                "lengthChange": false,
                "autoWidth": false,
                "buttons": ["copy", "csv", "excel", "pdf", "print", "colvis"]
            }).buttons().container().appendTo('#example1_wrapper .col-md-6:eq(0)');
        });

        $(function() {
            // Initialize Select2 Elements
            $('.select2').select2();

            $('.select2bs4').select2({
                theme: 'bootstrap4'
            });

            // Datemask dd/mm/yyyy
            $('#datemask').inputmask('dd/mm/yyyy', {
                'placeholder': 'dd/mm/yyyy'
            });
            // Datemask2 mm/dd/yyyy
            $('#datemask2').inputmask('mm/dd/yyyy', {
                'placeholder': 'mm/dd/yyyy'
            });
            // Money Euro
            $('[data-mask]').inputmask();

            // Date picker
            $('#reservationdate').datetimepicker({
                format: 'L'
            });

            // Date and time picker
            $('#reservationdatetime').datetimepicker({
                icons: {
                    time: 'far fa-clock'
                }
            });

            // Date range picker
            $('#reservation').daterangepicker();

            // Date range picker with time picker
            $('#reservationtime').daterangepicker({
                timePicker: true,
                timePickerIncrement: 30,
                locale: {
                    format: 'MM/DD/YYYY hh:mm A'
                }
            });

            // Date range as a button
            $('#daterange-btn').daterangepicker({
                    ranges: {
                        'Today': [moment(), moment()],
                        'Yesterday': [moment().subtract(1, 'days'), moment().subtract(1, 'days')],
                        'Last 7 Days': [moment().subtract(6, 'days'), moment()],
                        'Last 30 Days': [moment().subtract(29, 'days'), moment()],
                        'This Month': [moment().startOf('month'), moment().endOf('month')],
                        'Last Month': [moment().subtract(1, 'month').startOf('month'), moment().subtract(1,
                            'month').endOf('month')]
                    },
                    startDate: moment().subtract(29, 'days'),
                    endDate: moment()
                },
                function(start, end) {
                    $('#reportrange span').html(start.format('MMMM D, YYYY') + ' - ' + end.format(
                        'MMMM D, YYYY'));
                }
            );

            // Timepicker
            $('#timepicker').datetimepicker({
                format: 'LT'
            });

            // Bootstrap Duallistbox
            $('.duallistbox').bootstrapDualListbox();

            // Colorpicker
            $('.my-colorpicker1').colorpicker();
            $('.my-colorpicker2').colorpicker();

            $('.my-colorpicker2').on('colorpickerChange', function(event) {
                $('.my-colorpicker2 .fa-square').css('color', event.color.toString());
            });

            $('#search_number').click(function() {
                var number = $("#number").val();

                $.ajax({
                    type: "post",
                    url: "{{ route('lead.search') }}",
                    data: {
                        number: number,
                        _token: "{{ csrf_token() }}"
                    },
                    dataType: "JSON",
                    success: function(response) {
                        $("#msg").html("");
                        var data = response.data;
                        let text = "";
                        if (!data) {
                            $('#msg')
                                .html("No record found")
                                .addClass('message-error')
                                .removeClass('message-success');
                            return;
                        }

                        var msg =
                            '<div class="lead-message">' +
                                '<span class="message-alert"><b>Name:</b> ' + data.name + '</span><br>' +
                                '<span class="message-alert"><b>Project:</b> ' + data.project + '</span><br>' +
                                '<b>Created At:</b> ' + data.created_at + '<br>' +
                                '<b>Updated At:</b> ' + data.updated_at + '<br>';

                        const assigne = data.assignTo || [];
                        if (assigne.length > 0) {
                            msg += "<b>Assign To:</b><br>";
                            assigne.forEach(function(item) {
                                text += "- " + item.name + "<br>";
                            });
                        }

                        msg += text;

                        const currentUserId = {{ Auth::id() }};

                        const isSuperAdmin ={{ Auth::user()->getRoleNames()->first() == 'superadmin' ? 'true' : 'false' }};
                        const assignedIds = data.assignTo ? data.assignTo.map(a => a.id) : [];
                        if (isSuperAdmin || assignedIds.includes(currentUserId)) {
                            const editUrl =
                                "{{ url(config('adminPrefix') . 'admin/crm/lead') }}";
                            msg +=
                                '<br><button class="btn btn-primary" id="editLeadBtn" data-url="' +
                                editUrl + '">Edit Lead</button>';
                        } else {
                            msg +=
                                '<br><button class="btn btn-warning" id="requestEditBtn">Request Edit</button>';
                        }

                        $('#msg')
                            .html(msg)
                            .addClass('message-success')
                            .removeClass('message-error');

                        $(document).off('click', '#editLeadBtn').on('click', '#editLeadBtn',
                            function() {
                                window.location.href = $(this).data('url');
                            });

                        $(document).off('click', '#requestEditBtn').on('click',
                            '#requestEditBtn',
                            function(e) {
                                e.preventDefault(); // stop form submission or reload

                                $.ajax({
                                    url: "{{ route('request.edit.btn') }}",
                                    type: "POST",
                                    data: {
                                        table_name: "leads",
                                        record_id: data.id,
                                        _token: "{{ csrf_token() }}"
                                    },
                                   success: function (response) {

                                    let leadMessage = $('.lead-message');

                                    // reset state
                                    leadMessage
                                        .removeClass('lead-success lead-warning lead-error request-edit-sent');

                                    // ✅ silent success (no message)
                                    if (!response.message) {
                                        leadMessage
                                            .addClass('lead-success request-edit-sent')
                                            .append('<div class="lead-note">Edit request sent successfully.</div>');
                                        return;
                                    }

                                    // ✅ request already exists
                                    if (response.status === "exists") {
                                        leadMessage
                                            .addClass('lead-warning')
                                            .append('<div class="lead-note">' + response.message + '</div>');
                                    }
                                    // ✅ success with message
                                    else if (response.status === "success") {
                                        leadMessage
                                            .addClass('lead-success request-edit-sent')
                                            .append('<div class="lead-note">' + response.message + '</div>');
                                    }
                                    // ❌ fallback
                                    else {
                                        leadMessage
                                            .addClass('lead-error')
                                            .append('<div class="lead-note">Unexpected response.</div>');
                                    }
                                },

                                    error: function(xhr) {
                                        let alertBox = $('#soft-alert');
                                        alertBox.removeClass(
                                                'alert-success alert-warning')
                                            .addClass('alert-danger');
                                        alertBox.text(
                                                "Something went wrong. Please try again."
                                                )
                                            .fadeIn(300).delay(2500).fadeOut(
                                                500);
                                    }
                                });
                            });

                    },
                    error: function() {
                        $("#msg").html("");
                        $('#msg')
                            .html("No Record Found")
                            .addClass('message-error')
                            .removeClass('message-success');
                    }
                });
            });

        });
    </script>


    <script>
        $(function() {
            flatpickr('.date', {
                enableTime: false, // Set to true if you want to include time
                dateFormat: "Y-m-d", // Set the desired date format
                altInput: true,
                altFormat: "F j, Y", // Set the format for the alternative input (displayed to the user)
                defaultDate: "{{ session('last_submit_date', now()) }}", // Set the default date to the last submitted date stored in the session, or use the current date as a fallback
                onChange: function(selectedDates, dateStr, instance) {
                    // Update the hidden input with the selected date in the desired format
                    $('#hiddenDate').val(dateStr);
                }
            });
        });
    </script>

    <script>
        $(document).ready(function() {
            $('.select2').select2({
                theme: 'bootstrap4' // Adjust this based on your Bootstrap version
            });
        });
    </script>

    <script>
        $(document).ready(function() {
            // On change event of the dropdown
            $('#actionDropdown').change(function() {
                var selectedValue = $(this).val(); // Get the selected value
                var token = "{{ csrf_token() }}";
                $.ajax({
                    url: '{{ route('project.select_town') }}',
                    method: 'POST',
                    data: {
                        action: selectedValue,
                        _token: token // Include CSRF token
                    },
                    success: function(response) {
                        console.log(response); // Log the response if needed
                        location.reload();
                    },
                    error: function(xhr, status, error) {
                        console.error(error); // Log any errors
                    }
                });
            });
        });
    </script>



    <script>
    $(function () {
        // All dynamic panel navigation and forms are handled through jQuery.
        const getPanel = element => $(element).closest('[data-ajax-panel],.tab-pane');
        const getSelector = $panel => $panel.is('[data-ajax-panel]')
            ? '[data-ajax-panel="'+$.escapeSelector($panel.attr('data-ajax-panel'))+'"]'
            : ($panel.attr('id') ? '#'+$.escapeSelector($panel.attr('id')) : null);
        const swapPanel = ($panel, html, selector) => {
            const $fresh = $(html).find(selector).addBack(selector).first();
            if (!$fresh.length) throw new Error('Updated section not found. Reload and try again.');
            $panel.replaceWith($fresh);
            return $fresh;
        };
        const notifyUpdated = $updated => $(document).trigger('ajax:panel-updated',[{panel:$updated[0]}]);
        $(document).on('submit','form',function(event){
            const $form=$(this);
            if (event.isDefaultPrevented()||$form.data('ajax')==='off')return;
            const $panel=getPanel(this),selector=getSelector($panel);
            if (!selector)return;
            event.preventDefault();
            if($form.data('shared-confirm-busy'))return;
            const sharedConfirm=$form.attr('data-shared-confirm');
            if(sharedConfirm&&!$.blueUiFeedback.validate($form))return;
            $form.data('shared-confirm-busy',true);
            const submitRequest=function(){
            const $buttons=$form.find('button[type="submit"],button:not([type])').prop('disabled',true).attr('data-ajax-busy','1');
            $panel.addClass('ajax-panel-loading');
            const method=($form.attr('method')||'GET').toUpperCase();
            const payload=new FormData($form[0]);
            const submitter=event.originalEvent?.submitter;
            if (submitter?.name)payload.append(submitter.name,submitter.value);
            const url=$form.attr('action')||window.location.href;
            $.ajax({
                url,method,data:method==='GET'?$form.serialize():payload,
                processData:method==='GET',contentType:method==='GET'?'application/x-www-form-urlencoded; charset=UTF-8':false,
                dataType:'html',headers:{'X-Requested-With':'XMLHttpRequest','Accept':'text/html'}
            }).done((html,_status,xhr)=>{
                try{
                    const $updated=swapPanel($panel,html,selector);
                    if(xhr.responseURL)window.history.replaceState({},'',xhr.responseURL);
                    String($form.data('ajaxRefresh')||'').split(',').map(v=>v.trim()).filter(Boolean).forEach(name=>{
                        const selector='[data-ajax-panel="'+$.escapeSelector(name)+'"]';
                        const $target=$(selector),$fresh=$(html).find(selector).addBack(selector).first();
                        if($target.length&&$fresh.length)$target.replaceWith($fresh);
                    });
                    const $alert=$(html).find('.alert-danger,.alert-success,.alert-warning').first();
                    if($alert.length&&!$updated.find('.alert-danger,.alert-success,.alert-warning').length)$updated.prepend($alert.clone());
                    $updated.removeClass('ajax-panel-loading');
                    if(sharedConfirm&&$alert.length)$.blueUiFeedback.notify($alert.hasClass('alert-danger')?'error':$alert.hasClass('alert-warning')?'warning':'success',$alert.text().trim());
                    notifyUpdated($updated);
                }catch(error){
                    $panel.removeClass('ajax-panel-loading');
                    $panel.prepend($('<div>',{'class':'alert alert-danger ajax-error',text:error.message}));
                    if(sharedConfirm)$.blueUiFeedback.notify('error','Unable to refresh the panel. Verify the saved record before retrying.');
                }
            }).fail(xhr=>{
                if(sharedConfirm&&xhr.responseJSON){$panel.removeClass('ajax-panel-loading');$.blueUiFeedback.failure($form,xhr,'Unable to save changes.');return;}
                if(xhr.status===422&&xhr.responseText){
                    try{
                        const $updated=swapPanel($panel,xhr.responseText,selector);
                        $updated.removeClass('ajax-panel-loading');
                        notifyUpdated($updated);
                        return;
                    }catch(_){}
                }
                $panel.removeClass('ajax-panel-loading');
                $panel.find('.ajax-error').remove();
                $panel.prepend($('<div>',{'class':'alert alert-danger ajax-error',text:'Unable to save changes.'}));
                if(sharedConfirm)$.blueUiFeedback.notify('error','Unable to confirm the operation. Check the record before retrying.');
            }).always(()=>{$buttons.prop('disabled',false).removeAttr('data-ajax-busy');$form.removeData('shared-confirm-busy');});
            };
            if(sharedConfirm){$.blueUiFeedback.confirm({title:sharedConfirm,confirmText:'Yes, Confirm'}).then(function(ok){if(ok)submitRequest();else $form.removeData('shared-confirm-busy');},function(){$form.removeData('shared-confirm-busy');});}else if($form.data('confirm')&&!window.confirm($form.data('confirm'))){$form.removeData('shared-confirm-busy');}else submitRequest();
        });
        $(document).on('click','[data-ajax-link],[data-ajax-panel] .pagination a',function(event){
            const $panel=getPanel(this),selector=getSelector($panel);
            if(!selector)return;
            event.preventDefault();
            $panel.addClass('ajax-panel-loading');
            $.ajax({
                url:$(this).attr('href'),method:'GET',dataType:'html',
                headers:{'X-Requested-With':'XMLHttpRequest','Accept':'text/html'}
            }).done((html,_status,xhr)=>{
                try{
                    const $updated=swapPanel($panel,html,selector);
                    if(xhr.responseURL)window.history.replaceState({},'',xhr.responseURL);
                    $updated.removeClass('ajax-panel-loading');
                    notifyUpdated($updated);
                }catch(_){$panel.removeClass('ajax-panel-loading');}
            }).fail(()=>$panel.removeClass('ajax-panel-loading'));
        });
    });
    </script>
    <style>[data-ajax-panel],.tab-pane{transition:opacity .15s ease}.ajax-panel-loading{opacity:.58;pointer-events:none;position:relative}.ajax-panel-loading:after{content:'Saving…';position:absolute;z-index:20;top:12px;right:14px;padding:6px 12px;border-radius:999px;background:#14243a;color:#fff;font-size:12px;box-shadow:0 5px 18px #10243a33}</style>
    <script src="{{ asset('js/blue-action-menu.js') }}?v=7"></script>
    <script src="{{ asset('js/blue-voucher-register-actions.js') }}?v=1"></script>
    <script src="{{ asset('js/blue-voucher-pagination.js') }}?v=1"></script>
    <script src="{{ asset('js/blue-voucher-column-filter.js') }}?v=3"></script>
    <script src="{{ asset('js/finance-voucher-components.js') }}?v=14"></script>
    @stack('script')
{{-- Canonical design system loads after every page-specific style and script. --}}
<link rel="stylesheet" href="{{ asset('css/finance-voucher-system.css') }}?v=3">
<link rel="stylesheet" href="{{ asset('css/finance-voucher-components.css') }}?v=15">

<script src="{{ asset('js/finance-voucher-header-filters.js') }}?v=21"></script>
<script src="{{ asset('js/finance-voucher-heading-columns.js') }}?v=4"></script>
<script src="{{ asset('js/finance-voucher-datatable-columns.js') }}?v=11"></script>
    <script src="{{ asset('js/bm-notification-inbox.js') }}?v=8"></script>
    @auth
      @if(app(\App\Services\Assistant\AssistantSettings::class)->activeFor(auth()->user()))
        @include('admin.partials.erp-assistant')
      @endif
    @endauth
</body>

</html>
