<aside class="main-sidebar sidebar-dark-primary elevation-4">
    <!-- Brand Logo -->
    <a href="{{ route('dashboard') }}" class="brand-link">
        <img src="{{ \App\Support\ProjectBranding::logoUrl() }}" class="brand-image img-circle elevation-3"
            style="opacity: .9;object-fit:contain" alt="Selected project logo">
        <span class="brand-text font-weight-light">{{ Setting::getValue('app_short_name') }}</span>
    </a>

    <!-- Sidebar -->
    <div class="sidebar">
        <!-- Sidebar user panel (optional) -->
        <div class="user-panel mt-3 pb-3 mb-3 d-flex">
            <div class="image">
                {{-- <img src="/storage/{{  Auth::user()->avatar }}" class="img-circle elevation-2" alt="User Image"> --}}
                <img src="{{ \App\Support\ProjectBranding::logoUrl() }}" alt="Selected project logo">
            </div>
            <div class="info">
                <a href="#" class="d-block">{{ Auth::user()->name }} <small></small></a>
            </div>
        </div>

        <!-- Sidebar Menu -->
        <nav class="mt-2">
            <ul class="nav nav-pills nav-sidebar flex-column nav-child-indent" data-widget="treeview" role="menu"
                data-accordion="false">
                @include('admin.layouts.sidebar-menu')
                @if(false)
                <li class="nav-item">
                    <a href="{{ route('dashboard') }}"
                        class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-home"></i>
                        <p>Dashboard</p>
                    </a>
                </li>
                @can('read landing page')
                    <li class="nav-item">
                        <a href="{{ route('landing-page.admin.index') }}" class="nav-link {{ request()->routeIs('landing-page.admin.*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-palette"></i><p>Landing Page Manager</p>
                        </a>
                    </li>
                @endcan
                @php $i = 1; @endphp
                @foreach ($modulemenus as $menus)
                    @if ($menus['menu_count'] == 1)
                        @foreach ($menus['menus'] as $menu)
                            @if ($i == 1)
                                @php
                                    $perm[] = $menu['permission'];
                                @endphp
                                @canany($perm)
                                    <li class="nav-header ml-2">MASTER DATA</li>
                                @endcanany
                            @endif
                            @can($menu['permission'])
                                <li class="nav-item">
                                    <a href="{{ route($menu['route']) }}"
                                        class="nav-link {{ request()->routeIs($menu['route']) == strtolower($menu['name']) ? 'active' : '' }}">
                                        <i class="nav-icon {{ $menu['icon'] }}"></i>
                                        <p>{{ $menu['name'] }}</p>
                                    </a>
                                </li>
                            @endcan
                            @php $i++; @endphp
                        @endforeach
                    @endif
                @endforeach
                @foreach ($modulemenus as $menus)
                    @if ($menus['menu_count'] > 1)
                        @foreach ($menus['menus'] as $menu)
                            @if (count($menus['menus']) > 1)
                                @if ($loop->iteration == 1)
                                    @php
                                        $perm[] = $menu['permission'];
                                    @endphp
                                    @canany($perm)
                                        <li class="nav-header ml-2">{{ strtoupper($menus['module']) }}</li>
                                    @endcanany
                                @endif
                                @can($menu['permission'])
                                    <li class="nav-item">
                                        <a href="{{ route($menu['route']) }}"
                                            class="nav-link {{ request()->routeIs($menu['route']) == strtolower($menu['name']) ? 'active' : '' }}">
                                            <i class="nav-icon {{ $menu['icon'] }}"></i>
                                            <p>{{ $menu['name'] }}</p>
                                        </a>
                                    </li>
                                @endcan
                            @endif
                        @endforeach
                    @endif
                @endforeach



                @canany(['read user', 'read role', 'read permission', 'read accounting'])
                    <li class="nav-item">
                        <a href="#" class="nav-link {{ request()->routeIs('accounting*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-plus"></i>
                            <p>Accounting<i class="right fas fa-angle-left"></i></p>
                        </a>
                        <ul class="nav nav-treeview"
                            style="display: {{ request()->routeIs('accounting*') ? 'block' : 'none' }};">
                            @can('read accounting')
                                <li class="nav-item">
                                    <a href="{{ route('accounting.groups') }}"
                                        class="nav-link {{ request()->routeIs('accounting.groups') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i><p>Account Groups</p>
                                    </a>
                                </li>
                            @endcan
                            @can('read user')
                                <li class="nav-item">
                                    <a href="{{ route('accounting.head_index') }}"
                                        class="nav-link {{ request()->routeIs('accounting.head_index') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Main Account</p>
                                    </a>
                                </li>
                            @endcan
                            @can('read user')
                                <li class="nav-item">
                                    <a href="{{ route('accounting.subhead_index') }}"
                                        class="nav-link {{ request()->routeIs('accounting.subhead_index') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Party Account</p>
                                    </a>
                                </li>
                            @endcan

                            @can('read user')
                                <li class="nav-item">
                                    <a href="{{ route('accounting.category_index') }}"
                                        class="nav-link {{ request()->routeIs('accounting.category_index') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Joint Account</p>
                                    </a>
                                </li>
                            @endcan
                            @can('read user')
                                <li class="nav-item">
                                    <a href="{{ route('accounting.Accountant') }}"
                                        class="nav-link {{ request()->routeIs('accounting.Accountant') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Accountant</p>
                                    </a>
                                </li>
                            @endcan

                        </ul>
                    </li>
                @endif

                @canany(['read project', 'read sector', 'read area'])
                    <li class="nav-item">
                        <a href="#" class="nav-link {{ request()->routeIs('project*', 'area*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-chart-pie"></i>
                            <p>Project Setup<i class="right fas fa-angle-left"></i></p>
                        </a>
                        <ul class="nav nav-treeview"
                            style="display: {{ request()->routeIs('project*', 'area*') ? 'block' : 'none' }};">
                            @can('read project')
                                <li class="nav-item">
                                    <a href="{{ route('project.index') }}"
                                        class="nav-link {{ request()->routeIs('project.index') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Project List</p>
                                    </a>
                                </li>
                            @endcan

                            @can('read sector')
                                <li class="nav-item">
                                    <a href="{{ route('project.zone.index') }}"
                                        class="nav-link {{ request()->routeIs('project.zone.index') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Sectors</p>
                                    </a>
                                </li>
                            @endcan

                            @can('read area')
                                <li class="nav-item">
                                    <a href="{{ route('area.index') }}"
                                        class="nav-link {{ request()->routeIs('area.index') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Area</p>
                                    </a>
                                </li>
                            @endcan

                            @can('read plot')
                                <li class="nav-item">
                                    <a href="{{ route('project.plot.index') }}"
                                        class="nav-link {{ request()->routeIs('project.plot.index') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Plots</p>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a href="{{ route('project.plot.hold_plot') }}"
                                        class="nav-link {{ request()->routeIs('project.plot.hold_plot') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Hold Plots</p>
                                    </a>
                                </li>
                            @endcan

                        </ul>
                    </li>
                @endcanany

                @if(auth()->user()?->can('read slip') || auth()->user()?->can('add slip') || collect(['finance online view','finance cheque view','finance directory view','finance directory approve','finance bank-deposit view','finance bank-withdrawal view','finance plot-receipt view','finance plot-purchase view','finance draft view','finance jv view','finance sv view','finance cv view'])->contains(fn($ability)=>auth()->user()?->can($ability)))
                    <li class="nav-item">
                        <a href="#" class="nav-link {{ request()->routeIs('finance.voucher*', 'finance.daily-vouchers.*', 'finance.cheques.*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-ticket-alt"></i>
                            <p>Vouchers<i class="right fas fa-angle-left"></i></p>
                        </a>
                        <ul class="nav nav-treeview"
                            style="display: {{ request()->routeIs('finance.voucher*', 'finance.daily-vouchers.*', 'finance.cheques.*', 'finance.online.*') ? 'block' : 'none' }};">



                                @can('finance online view')
                                <li class="nav-item"><a href="{{ route('finance.online.index') }}" class="nav-link {{ request()->routeIs('finance.online.*') ? 'active' : '' }}"><i class="far fa-circle nav-icon"></i><p>Online Transactions</p></a></li>
                                @endcan
                                @can('finance cheque view')
                                <li class="nav-item"><a href="{{ route('finance.cheques.index') }}" class="nav-link {{ request()->routeIs('finance.cheques.*') ? 'active' : '' }}"><i class="far fa-circle nav-icon"></i><p>Cheque Management</p></a></li>
                                @endcan
                                @can('finance directory view')
                                <li class="nav-item">
                                    <a href="{{ route('finance.daily-vouchers.index') }}" class="nav-link {{ request()->routeIs('finance.daily-vouchers.*') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i><p>Daily Voucher Directory</p>
                                    </a>
                                </li>
                                @endcan
                                @if(\App\Http\Controllers\Finance\VoucherController::canAccessFinanceApprovalsForUser(auth()->user()))
                                <li class="nav-item">
                                    <a href="{{ route('finance.daily-vouchers.approvals.index') }}" class="nav-link {{ request()->routeIs('finance.daily-vouchers.approvals.*') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i><p>Voucher Approvals</p>
                                    </a>
                                </li>
                                @endif
                                @if(auth()->user()?->can('finance bank-deposit view') && \App\Services\Finance\VoucherAvailability::enabled((int)getSelectedTown(),'BD'))
                                <li class="nav-item"><a href="{{ route('finance.voucher.transfer.workspace', ['kind' => 'deposit']) }}" class="nav-link {{ request()->routeIs('finance.voucher.transfer.workspace') && request()->route('kind') === 'deposit' ? 'active' : '' }}"><i class="far fa-circle nav-icon"></i><p>Bank Deposit</p></a></li>
                                @endif
                                @if(auth()->user()?->can('finance bank-withdrawal view') && \App\Services\Finance\VoucherAvailability::enabled((int)getSelectedTown(),'BW'))
                                <li class="nav-item"><a href="{{ route('finance.voucher.transfer.workspace', ['kind' => 'withdrawal']) }}" class="nav-link {{ request()->routeIs('finance.voucher.transfer.workspace') && request()->route('kind') === 'withdrawal' ? 'active' : '' }}"><i class="far fa-circle nav-icon"></i><p>Bank Withdrawal</p></a></li>
                                @endif
                                @if(auth()->user()?->can('finance plot-receipt view') && \App\Services\Finance\VoucherAvailability::enabled((int)getSelectedTown(),'PPR'))
                                <li class="nav-item"><a href="{{ route('finance.voucher.plot-receipt.workspace') }}" class="nav-link {{ request()->routeIs('finance.voucher.plot-receipt.*') ? 'active' : '' }}"><i class="far fa-circle nav-icon"></i><p>Plot Receive Payment</p></a></li>
                                @endif
                                @if(auth()->user()?->can('finance plot-purchase view') && \App\Services\Finance\VoucherAvailability::enabled((int)getSelectedTown(),'PP'))
                                <li class="nav-item"><a href="{{ route('finance.voucher.plot-purchase.workspace') }}" class="nav-link {{ request()->routeIs('finance.voucher.plot-purchase.*') ? 'active' : '' }}"><i class="far fa-circle nav-icon"></i><p>Plot Purchase Voucher</p></a></li>
                                @endif
                                @can('finance draft view')
                                <li class="nav-item">
                                    <a href="{{ route('finance.voucher.draft') }}"
                                        class="nav-link {{ request()->routeIs('finance.voucher.draft') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Draft Voucher</p>
                                    </a>
                                </li>
                                @endcan




                                {{-- <li class="nav-item">
                                    <a href="{{ route('finance.voucher.index') }}" class="nav-link {{ request()->routeIs('finance.voucher.index') ? 'active':'' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Cash Voucher</p>
                                    </a>
                                </li> --}}

                            @can('finance jv view')
                                @if(\App\Services\Finance\VoucherAvailability::enabled((int)getSelectedTown(),'JV'))
                                <li class="nav-item">
                                    <a href="{{ route('journal.voucher.index') }}"
                                        class="nav-link {{ request()->routeIs('journal.voucher.index') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Journal Voucher</p>
                                    </a>
                                </li>
                                @endif
                            @endcan
                            @can('finance sv view')
                                @if(\App\Services\Finance\VoucherAvailability::enabled((int)getSelectedTown(),'SV'))
                                <li class="nav-item">
                                    <a href="{{ route('sales.voucher.index') }}"
                                        class="nav-link {{ request()->routeIs('sales.voucher.index') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Sales Voucher</p>
                                    </a>
                                </li>
                                @endif
                            @endcan
                            @can('finance cv view')
                                @if(\App\Services\Finance\VoucherAvailability::enabled((int)getSelectedTown(),'CV'))
                                <li class="nav-item">
                                    <a href="{{ route('commision.voucher.index') }}"
                                        class="nav-link {{ request()->routeIs('commision.voucher.index') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Commision Voucher</p>
                                    </a>
                                </li>
                                @endif
                            @endcan
                            @canany(['read slip', 'add slip'])
                                <li class="nav-item">
                                    <a href="{{ route('payment_schedule.extra_charge') }}"
                                        class="nav-link {{ request()->routeIs('payment_schedule.extra_charge') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Extra Charge</p>
                                    </a>
                                </li>
                            @endcan


                        </ul>
                    </li>
                @endcanany

                @canany(['report party_report', 'report cashbook', 'party_ledger'])
                    <li class="nav-item">
                        <a href="#" class="nav-link {{ request()->routeIs('finance.reports*') ? 'active' : '' }}">
                            <i class="fas fa-print nav-icon"></i>
                            <p>Finance Reports<i class="right fas fa-angle-left"></i></p>
                        </a>
                        <ul class="nav nav-treeview"
                            style="display: {{ request()->routeIs('finance.reports*') ? 'block' : 'none' }};">

                            @can('report party_ledger')
                                <li class="nav-item">
                                    <a href="{{ route('finance.reports.details_index') }}"
                                        class="nav-link {{ request()->routeIs('finance.reports.details_index') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Party Ledger</p>
                                    </a>
                                </li>
                            @endcan
                            @can('report cashbook')
                                <li class="nav-item">
                                    <a href="{{ route('finance.reports.show_ledger') }}"
                                        class="nav-link {{ request()->routeIs('finance.reports.show_ledger') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Cash Book</p>
                                    </a>
                                </li>
                            @endcan

                            @can('report party_report')
                                <li class="nav-item"><a href="{{ route('finance.reports.bank_book') }}" class="nav-link {{ request()->routeIs('finance.reports.bank_book') ? 'active' : '' }}"><i class="far fa-circle nav-icon"></i><p>Bank Book</p></a></li>
                                <li class="nav-item">
                                    <a href="{{ route('finance.reports.trial_balance') }}
                                        class="nav-link {{ request()->routeIs('finance.reports.trial_balance') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Trial Balance</p>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a href="{{ route('finance.reports.show_ledger_party') }}"
                                        class="nav-link {{ request()->routeIs('finance.reports.show_ledger_party') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Party Wise Report</p>
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a href="{{ route('finance.reports.show_ledger_head', ['name' => 'Head Wise', 'type' => 'Head']) }}"
                                        class="nav-link {{ request()->routeIs('finance.reports.show_ledger_head') && request('name') === 'Head Wise' ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Head Wise Report</p>
                                    </a>
                                </li>

                                <li class="nav-item">
                                    <a href="{{ route('finance.reports.show_ledger_head', ['name' => 'Account type Balance Ledger', 'type' => 'account']) }}"
                                        class="nav-link {{ request()->routeIs('finance.reports.show_ledger_head') && request('name') === 'Account type Balance Ledger' ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Account type Balance Report</p>
                                    </a>
                                </li>
                            @endcan

                            @can('cheque report')
                                <li class="nav-item">
                                    <a href="{{ route('report.check') }}"
                                        class="nav-link {{ request()->routeIs('report.check') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Cheque Report</p>
                                    </a>
                                </li>
                            @endcan

                        </ul>
                    </li>
                @endcanany

                @php
                    $leadApprovalPermissionExists = \Spatie\Permission\Models\Permission::where('name', 'assign lead')->exists();
                    $canLeadApprovals = $leadApprovalPermissionExists
                        ? auth()->user()->can('assign lead')
                        : (auth()->user()->can('update lead') &&
                            auth()->user()->hasAnyRole(['admin', 'superadmin', 'super-admin']));
                    $canFinanceApprovals = \App\Http\Controllers\Finance\VoucherController::canAccessFinanceApprovalsForUser(auth()->user());
                @endphp
                @if ($canLeadApprovals || $canFinanceApprovals)
                    <li class="nav-item">
                        <a href="#" class="nav-link {{ request()->routeIs('approvals.*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-check-double"></i>
                            <p>Approvals<i class="right fas fa-angle-left"></i></p>
                        </a>
                        <ul class="nav nav-treeview"
                            style="display: {{ request()->routeIs('approvals.*') ? 'block' : 'none' }};">
                            @if ($canLeadApprovals)
                                <li class="nav-item">
                                    <a href="{{ route('approvals.leads.index') }}"
                                        class="nav-link {{ request()->routeIs('approvals.leads.*') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Lead Assignment Requests</p>
                                    </a>
                                </li>
                            @endif
                            @if ($canFinanceApprovals)
                                <li class="nav-item">
                                    <a href="{{ route('approvals.finance.index') }}"
                                        class="nav-link {{ request()->routeIs('approvals.finance.*') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Finance Change Approvals</p>
                                    </a>
                                </li>
                            @endif
                        </ul>
                    </li>
                @endif

                @canany(['read lead'])
                    <li class="nav-item">
                        <a href="#" class="nav-link  {{ request()->routeIs('crm*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-hands-helping"></i>
                            <p>CRM<i class="right fas fa-angle-left"></i></p>
                        </a>
                        <ul class="nav nav-treeview"
                            style="display: {{ request()->routeIs('crm*') ? 'block' : 'none' }};">
                            @can('read lead')
                                <li class="nav-item">
                                    <a href="{{ route('crm.lead.index') }}"
                                        class="nav-link {{ request()->routeIs('crm.lead.index') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>All Lead</p>
                                    </a>
                                </li>
                            @endcan

                            @can('read lead')
                                <li class="nav-item">
                                    <a href="{{ route('lead.work') }}"
                                        class="nav-link {{ request()->routeIs('lead.work') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Start Work</p>
                                    </a>
                                </li>
                            @endcan

                        </ul>
                    </li>
                @endcanany

                @canany(['lead report', 'read lead', 'cheque report'])
                    <li class="nav-item">
                        <a href="#" class="nav-link {{ request()->routeIs('report*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-paste"></i>
                            <p>CRM Reports<i class="right fas fa-angle-left"></i></p>
                        </a>
                        <ul class="nav nav-treeview"
                            style="display: {{ request()->routeIs('report*') ? 'block' : 'none' }};">
                            {{-- @can('read lead')
                                <li class="nav-item">
                                    <a href="{{ route('report.users') }}" class="nav-link">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Agent Report</p>
                                    </a>
                                </li>
                            @endcan --}}

                            @if(auth()->user()->can('lead report') && auth()->user()->can('read lead'))
                                <li class="nav-item"><a href="{{ route('report.crm-insights.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>CRM Operational Reports</p></a></li>
                            @endif
                            @can('lead report')
                                <li class="nav-item">
                                    <a href="{{ route('report.lead.index') }}" class="nav-link">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>All Leads</p>
                                    </a>
                                </li>
                            @endcan

                        </ul>
                    </li>
                @endcanany




                @canany(['read project', 'read sector', 'read area', 'read plot', 'view inventory'])
                    <li class="nav-item">
                        <a href="#" class="nav-link {{ request()->routeIs('booking*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-chart-pie"></i>
                            <p>Sales Reports<i class="right fas fa-angle-left"></i></p>
                        </a>
                        <ul class="nav nav-treeview"
                            style="display: {{ request()->routeIs('booking*') ? 'block' : 'none' }};">
                            @canany(['read booking','read booking proposal'])
                                <li class="nav-item">
                                    <a href="{{ route('booking.workspace',['tab'=>auth()->user()->can('read booking proposal')?'proposal':'sale']) }}"
                                        class="nav-link {{ request()->routeIs('booking.workspace','booking.plot.index','booking.proposals.index','booking.drafts') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Plot Management</p>
                                    </a>
                                </li>
                            @endcanany

                            @can('read plot')
                                <li class="nav-item">
                                    <a href="{{ route('booking.customer.report.form') }}"
                                        class="nav-link {{ request()->routeIs('booking.customer.report.form') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Customer Report</p>
                                    </a>
                                </li>
                            @endcan
                            @can('read plot')
                                <li class="nav-item">
                                    <a href="{{ route('booking.plot.recovery_list') }}"
                                        class="nav-link {{ request()->routeIs('booking.plot.recovery_list') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Project Report</p>
                                    </a>
                                </li>
                            @endcan
                            @can('view inventory')
                                <li class="nav-item">
                                    <a href="{{ route('booking.plot.inventory') }}"
                                        class="nav-link {{ request()->routeIs('booking.plot.inventory') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Inventory Report</p>
                                    </a>
                                </li>
                            @endcan

                        </ul>
                    </li>
                @endcanany

                @canany(['read user', 'read role', 'read permission'])
                    <li class="nav-item">
                        <a href="#" class="nav-link {{ request()->routeIs('user*') ? 'active' : '' }}">
                            <i class="fas fa-lock nav-icon"></i>
                            <p>Access<i class="right fas fa-angle-left"></i></p>
                        </a>
                        <ul class="nav nav-treeview"
                            style="display: {{ request()->routeIs('user*') ? 'block' : 'none' }};">
                            @can('read user')
                                <li class="nav-item">
                                    <a href="{{ route('user.index') }}"
                                        class="nav-link {{ request()->routeIs('user.index') ? 'active' : '' }}">
                                        <i class="fas fa-user nav-icon"></i>
                                        <p>User</p>
                                    </a>
                                </li>
                            @endcan
                            @can('read role')
                                <li class="nav-item">
                                    <a href="{{ route('role.index') }}"
                                        class="nav-link {{ request()->routeIs('role.index') ? 'active' : '' }}">
                                        <i class="fas fa-user-cog nav-icon"></i>
                                        <p>Role</p>
                                    </a>
                                </li>
                            @endcan
                            @can('read permission')
                                <li class="nav-item">
                                    <a href="{{ route('permission.index') }}"
                                        class="nav-link {{ request()->routeIs('permission.index') ? 'active' : '' }}">
                                        <i class="fas fa-unlock nav-icon"></i>
                                        <p>Permission</p>
                                    </a>
                                </li>
                            @endcan
                        </ul>
                    </li>
                @endcanany
                @canany('labour module')
                    <li class="nav-item">
                        <a href="{{ route('labours.index') }}"
                            class="nav-link {{ request()->routeIs('labours') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-user"></i> {{-- Labour icon --}}
                            <p>Labour</p>
                        </a>
                    </li>
                @endcanany

                @canany('stock module')
                    <li class="nav-item">
                        <a href="{{ route('stocks.index') }}"
                            class="nav-link {{ request()->routeIs('stocks') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-boxes"></i> {{-- Stock icon --}}
                            <p>Stock</p>
                        </a>
                    </li>
                @endcanany

                {{-- @canany(['read expence'])
                    <li class="nav-item">
                        <a href="#" class="nav-link  {{ request()->routeIs('expence*') ? 'active':'' }}">
                            <i class="nav-icon fas fa-plus"></i>
                            <p>Expense<i class="right fas fa-angle-left"></i></p>
                        </a>
                        <ul class="nav nav-treeview" style="display: {{ request()->routeIs('expence*') ? 'block':'none' }};">
                            @can('read expence')
                                <li class="nav-item">
                                    <a href="#" class="nav-link ">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Expense Categories </p>
                                    </a>
                                </li>
                            @endcan

                            @can('read expence')
                                <li class="nav-item">
                                    <a href="#" class="nav-link">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Add Expense</p>
                                    </a>
                                </li>
                            @endcan

                            @can('read expence')
                            <li class="nav-item">
                                <a href="{{ route('crm.lead.assign') }}" class="nav-link">
                                    <i class="far fa-circle nav-icon"></i>
                                    <p>Today Expense Report</p>
                                </a>
                            </li>
                        @endcan


                        </ul>
                    </li>
                @endcanany --}}


                @canany(['read setting', 'filemanager'])
                    <li class="nav-item">
                        <a href="#" class="nav-link  {{ request()->routeIs('setting*','finance.voucher-settings.*') ? 'active' : '' }}">
                            <i class="nav-icon fas fa-wrench"></i>
                            <p>Setting<i class="right fas fa-angle-left"></i></p>
                        </a>
                        <ul class="nav nav-treeview"
                            style="display: {{ request()->routeIs('setting*','finance.voucher-settings.*') ? 'block' : 'none' }};">
                            @can('read setting')
                                @if(\App\Http\Controllers\Finance\VoucherController::canAccessFinanceApprovalsForUser(auth()->user()))
                                <li class="nav-item"><a href="{{ route('finance.voucher-settings.index') }}" class="nav-link {{ request()->routeIs('finance.voucher-settings.*')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Voucher Settings</p></a></li>
                                @endif
                                <li class="nav-item">
                                    <a href="{{ route('setting.index') }}"
                                        class="nav-link {{ request()->routeIs('setting.index') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>Setting</p>
                                    </a>
                                </li>
                            @endcan

                            @can('filemanager')
                                <li class="nav-item">
                                    <a href="{{ route('filemanager') }}"
                                        class="nav-link {{ request()->routeIs('filemanager') ? 'active' : '' }}">
                                        <i class="far fa-circle nav-icon"></i>
                                        <p>File Manager</p>
                                    </a>
                                </li>
                            @endcan
                        </ul>
                    </li>
                @endcanany
                <li class="nav-item">
                    <a href="{{ route('employee-tasks.index') }}" class="nav-link {{ request()->routeIs('employee-tasks.*') ? 'active' : '' }}">
                        <i class="nav-icon fas fa-tasks"></i><p>Employee Tasks</p>
                    </a>
                </li>

                <li class="nav-header"></li>
                <li class="nav-item">
                    <a href="#" class="nav-link bg-danger" data-toggle="modal" data-target="#modal-logout"
                        data-backdrop="static" data-keyboard="false">
                        <i class="fas fa-sign-out-alt nav-icon"></i>
                        <p>Sign Out</p>
                    </a>
                </li>
                <li class="nav-header"></li>
                @endif
            </ul>
        </nav>
        <!-- /.sidebar-menu -->
    </div>
    <!-- /.sidebar -->
</aside>
