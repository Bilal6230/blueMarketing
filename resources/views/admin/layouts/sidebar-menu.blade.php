@php
 $tree = fn(array $patterns) => collect($patterns)->contains(fn($p) => request()->routeIs($p));
 $leadApprovalPermissionExists = \Spatie\Permission\Models\Permission::where('name','assign lead')->exists();
 $canLeadApprovals = $leadApprovalPermissionExists ? auth()->user()->can('assign lead') : (auth()->user()->can('update lead') && auth()->user()->hasAnyRole(['admin','superadmin','super-admin']));
 $canFinanceApprovals = \App\Http\Controllers\Finance\VoucherController::canAccessFinanceApprovalsForUser(auth()->user());
@endphp
<li class="nav-item"><a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard')?'active':'' }}"><i class="nav-icon fas fa-home"></i><p>Dashboard</p></a></li>

<li class="nav-header">MAIN MENU</li>
@if(auth()->user()->canAny(['read dealer','read setting','read project','read accounting','read plot','read sector','read area','read labour','read employee','read user','create employee task','update employee task'])
    || \App\Support\Stock\StockAbility::allows(auth()->user(),'items','view')
    || \App\Support\Stock\StockAbility::allows(auth()->user(),'parties','view'))
<li class="nav-item {{ $tree(['setting.*','finance.voucher-settings.*','project.index','project.zone.*','project.plot.index','area.*','accounting.*','staff.*','employee-definitions.*','employee-task-recurrences.*','dealers.*'])?'menu-open':'' }}">
<a href="#" class="nav-link"><i class="nav-icon fas fa-book"></i><p>Definitions &amp; Settings<i class="right fas fa-angle-left"></i></p></a>
<ul class="nav nav-treeview">
  @canany(['read project','read sector','read area','read setting'])
  <li class="nav-header bm-definition-heading">PROJECTS</li>
  @can('read project')<li class="nav-item"><a href="{{ route('project.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Projects</p></a></li>@endcan
  @can('read sector')<li class="nav-item"><a href="{{ route('project.zone.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Sectors</p></a></li>@endcan
  @can('read area')<li class="nav-item"><a href="{{ route('area.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Areas</p></a></li>@endcan
  @can('read setting')<li class="nav-item"><a href="{{ route('setting.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>System Settings</p></a></li>@endcan
  @endcanany
  @canany(['read plot','read dealer'])
  <li class="nav-header bm-definition-heading">PLOTS &amp; INVENTORY</li>
  @endcanany
  @can('read dealer')<li class="nav-item"><a href="{{ route('dealers.index') }}" class="nav-link {{ request()->routeIs('dealers.*')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Dealer Definition</p></a></li>@endcan
  @can('read plot')
  <li class="nav-item"><a href="{{ route('project.plot.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Add Plots</p></a></li>
  @endcan
  @canany(['read accounting','read setting'])
  <li class="nav-header bm-definition-heading">ACCOUNTS</li>
  @can('read accounting')
  <li class="nav-item"><a href="{{ route('accounting.head_index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Main Accounts</p></a></li>
  <li class="nav-item"><a href="{{ route('accounting.subhead_index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Party Accounts</p></a></li>
  <li class="nav-item"><a href="{{ route('accounting.category_index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Joint Accounts</p></a></li>
  @endcan
  @can('read setting')<li class="nav-item"><a href="{{ route('setting.index',['tab'=>'bank-accounts']) }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Cash and Bank Accounts</p></a></li>@endcan
  @endcanany
  @if($canFinanceApprovals && auth()->user()->can('read setting'))
  <li class="nav-header bm-definition-heading">VOUCHER</li>
  <li class="nav-item"><a href="{{ route('finance.voucher-settings.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Vouchers Settings</p></a></li>
  @endif
  @can('read labour')
  <li class="nav-header bm-definition-heading">LABOUR</li>
  <li class="nav-item"><a href="{{ route('labours.index',['definition'=>'sites']) }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Site List</p></a></li>
  <li class="nav-item"><a href="{{ route('labours.index',['definition'=>'addLabour']) }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Add Labour</p></a></li>
  @endcan
  @if(\App\Support\Stock\StockAbility::allows(auth()->user(),'items','view') || \App\Support\Stock\StockAbility::allows(auth()->user(),'parties','view'))
  <li class="nav-header bm-definition-heading">MATERIAL &amp; SUPPLY</li>
  @if(\App\Support\Stock\StockAbility::allows(auth()->user(),'items','view'))<li class="nav-item"><a href="{{ route('stocks.index',['definition'=>'items']) }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Items Definition</p></a></li>@endif
  @if(\App\Support\Stock\StockAbility::allows(auth()->user(),'parties','view'))<li class="nav-item"><a href="{{ route('stocks.index',['definition'=>'parties']) }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Parties</p></a></li>@endif
  @endif
  @canany(['read employee','read user'])
  <li class="nav-header bm-definition-heading">ATTENDANCE</li>
  @can('read employee')<li class="nav-item"><a href="{{ route('staff.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Staff &amp; Employee</p></a></li>@endcan
  @canany(['read user','read employee'])<li class="nav-item"><a href="{{ route('employee-definitions.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Departments</p></a></li>@endcanany
  @endcanany
  @canany(['create employee task','update employee task'])
  <li class="nav-header bm-definition-heading">TASK MANAGEMENT</li>
  <li class="nav-item"><a href="{{ route('employee-task-recurrences.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Task Name &amp; Repeat Setting</p></a></li>
  @endcanany
</ul></li>
@endif

@php
 $financeView = fn(string $module) => auth()->user()->can(\App\Support\Finance\FinanceActionPermission::name($module,'view'));
 $voucherVisible = fn(string $series) => \App\Services\Finance\VoucherAvailability::enabled((int)getSelectedTown(),$series);
 $dailyVoucherLinks = [
  'CR' => ['Credit Voucher (CR)','cr'],
  'DR' => ['Debit Voucher (DR)','dr'],
  'CCR' => ['Cash Receive Voucher (CCR)','ccr'],
  'CDR' => ['Cash Payment Voucher (CDR)','cdr'],
  'BOR' => ['Bank Receipt Voucher (BOR)','bor'],
  'BOP' => ['Bank Payment Voucher (BOP)','bop'],
 ];
 $hasDailyMenu = collect(['online','cheque','directory','bank-deposit','bank-withdrawal',
   'plot-receipt','plot-purchase','draft','jv','sv','cv','extra-charge'])
   ->contains(fn($module) => $financeView($module))
   || collect($dailyVoucherLinks)->contains(fn($item,$series) => $financeView($item[1]) && $voucherVisible($series))
   ;
@endphp
@if($hasDailyMenu)
<li class="nav-item {{ $tree(['finance.voucher.*','finance.daily-vouchers.*','finance.cheques.*','finance.online.*','journal.voucher.*','sales.voucher.*','commision.voucher.*','payment_schedule.*'])?'menu-open':'' }}"><a href="#" class="nav-link"><i class="nav-icon fas fa-edit"></i><p>Daily Entries<i class="right fas fa-angle-left"></i></p></a><ul class="nav nav-treeview">
 @if($financeView('online'))<li class="nav-item"><a href="{{ route('finance.online.index') }}" class="nav-link {{ request()->routeIs('finance.online.*')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Online Transactions</p></a></li>@endif
 @if($financeView('cheque'))<li class="nav-item"><a href="{{ route('finance.cheques.index') }}" class="nav-link {{ request()->routeIs('finance.cheques.*')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Cheque Management</p></a></li>@endif
 @if($financeView('directory'))<li class="nav-item"><a href="{{ route('finance.daily-vouchers.index') }}" class="nav-link {{ request()->routeIs('finance.daily-vouchers.index') && !request()->filled('type')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Voucher Directory</p></a></li>@endif
 @foreach($dailyVoucherLinks as $voucherType=>$voucherInfo)
  @if($financeView($voucherInfo[1]) && $voucherVisible($voucherType))
  <li class="nav-item"><a href="{{ route('finance.daily-vouchers.index',['type'=>$voucherType]) }}" class="nav-link {{ request()->routeIs('finance.daily-vouchers.index') && request()->query('type')===$voucherType?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>{{ $voucherInfo[0] }}</p></a></li>
  @endif
 @endforeach
 @if(\App\Services\Finance\VoucherApproverAccess::mayApprove(auth()->user()))<li class="nav-item"><a href="{{ route('finance.daily-vouchers.approvals.index') }}" class="nav-link {{ request()->routeIs('finance.daily-vouchers.approvals.*')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Voucher Approvals</p></a></li>@endif
 @if($financeView('bank-deposit') && $voucherVisible('BD'))<li class="nav-item"><a href="{{ route('finance.voucher.transfer.workspace',['kind'=>'deposit']) }}" class="nav-link {{ request()->routeIs('finance.voucher.transfer.workspace') && request()->route('kind')==='deposit'?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Bank Deposit</p></a></li>@endif
 @if($financeView('bank-withdrawal') && $voucherVisible('BW'))<li class="nav-item"><a href="{{ route('finance.voucher.transfer.workspace',['kind'=>'withdrawal']) }}" class="nav-link {{ request()->routeIs('finance.voucher.transfer.workspace') && request()->route('kind')==='withdrawal'?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Bank Withdrawal</p></a></li>@endif
 @if($financeView('plot-receipt') && $voucherVisible('PPR'))<li class="nav-item"><a href="{{ route('finance.voucher.plot-receipt.workspace') }}" class="nav-link {{ request()->routeIs('finance.voucher.plot-receipt.*')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Plot Receive Payment</p></a></li>@endif
 @if($financeView('plot-purchase') && $voucherVisible('PP'))<li class="nav-item"><a href="{{ route('finance.voucher.plot-purchase.workspace') }}" class="nav-link {{ request()->routeIs('finance.voucher.plot-purchase.*')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Plot Purchase Voucher</p></a></li>@endif
 @if($financeView('draft'))<li class="nav-item"><a href="{{ route('finance.voucher.draft') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Draft Vouchers</p></a></li>@endif
 @if($financeView('jv') && $voucherVisible('JV'))<li class="nav-item"><a href="{{ route('journal.voucher.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Journal Vouchers</p></a></li>@endif
 @if($financeView('sv') && $voucherVisible('SV'))<li class="nav-item"><a href="{{ route('sales.voucher.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Sales Vouchers</p></a></li>@endif
 @if($financeView('cv') && $voucherVisible('CV'))<li class="nav-item"><a href="{{ route('commision.voucher.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Commission Vouchers</p></a></li>@endif
 @if($financeView('extra-charge') && ($voucherVisible('EC') || $voucherVisible('ECP')))<li class="nav-item"><a href="{{ route('payment_schedule.extra_charge') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Extra Charge</p></a></li>@endif
</ul></li>
@endif

@if(auth()->user()->canAny(['read user','read role','read permission','read activity audit','read landing page','filemanager','read accounting']) || $canLeadApprovals || $canFinanceApprovals)
<li class="nav-item {{ $tree(['user.*','role.*','permission.*','approvals.*'])?'menu-open':'' }}"><a href="#" class="nav-link"><i class="nav-icon fas fa-user-shield"></i><p>Administration<i class="right fas fa-angle-left"></i></p></a><ul class="nav nav-treeview">
 @can('read user')<li class="nav-item"><a href="{{ route('user.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Users</p></a></li>@endcan @can('read role')<li class="nav-item"><a href="{{ route('role.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Roles</p></a></li>@endcan @can('read permission')<li class="nav-item"><a href="{{ route('permission.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Permissions</p></a></li>@endcan @can('read activity audit')<li class="nav-item"><a href="{{ route('activity-audit.index') }}" class="nav-link {{ request()->routeIs('activity-audit.*') ? 'active' : '' }}"><i class="far fa-circle nav-icon"></i><p>Activity Audit</p></a></li>@endcan
 @can('read landing page')<li class="nav-item"><a href="{{ route('landing-page.admin.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Landing Page Manager</p></a></li>@endcan
 @can('filemanager')<li class="nav-item"><a href="{{ route('filemanager') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>File Manager</p></a></li>@endcan
 @can('read accounting')<li class="nav-item"><a href="{{ route('accounting.Accountant') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Accountant</p></a></li>@endcan
 @if($canLeadApprovals)<li class="nav-item"><a href="{{ route('approvals.leads.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Lead Approvals</p></a></li>@endif @if($canFinanceApprovals)<li class="nav-item"><a href="{{ route('approvals.finance.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Finance Change Approvals</p></a></li>@endif
</ul></li>
@endif

@if(auth()->user()->canAny(['report party_report','report cashbook','report party_ledger','cheque report','view inventory','read booking','view booking report','read employee task']) || (auth()->user()->can('lead report') && auth()->user()->can('read lead')))
<li class="nav-item {{ $tree(['finance.reports.*','report.*','booking.*report*','booking.financial-dashboard','booking.plot.inventory','booking.plot.recovery_list','booking.customer.report.form'])?'menu-open':'' }}"><a href="#" class="nav-link"><i class="nav-icon fas fa-chart-bar"></i><p>Reports<i class="right fas fa-angle-left"></i></p></a><ul class="nav nav-treeview">
 @canany(['report party_report','report cashbook','report party_ledger','cheque report'])
 <li class="nav-header bm-report-heading">FINANCIAL</li>
 @can('report party_ledger')<li class="nav-item"><a href="{{ route('finance.reports.details_index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Party Ledger</p></a></li>@endcan @can('report cashbook')<li class="nav-item"><a href="{{ route('finance.reports.show_ledger') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Cash Book</p></a></li>@endcan @can('report party_report')<li class="nav-item"><a href="{{ route('finance.reports.bank_book') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Bank Book</p></a></li>@endcan
 @can('report party_report')<li class="nav-item"><a href="{{ route('finance.reports.trial_balance') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Trial Balance</p></a></li><li class="nav-item"><a href="{{ route('finance.reports.show_ledger_party') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Party Wise</p></a></li>@endcan
 @can('report party_report')<li class="nav-item"><a href="{{ route('finance.reports.show_ledger_head', ['name'=>'Head Wise','type'=>'Head']) }}" class="nav-link {{ request()->routeIs('finance.reports.show_ledger_head') && request('type')==='Head'?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Head Wise</p></a></li><li class="nav-item"><a href="{{ route('finance.reports.show_ledger_head', ['name'=>'Account type Balance Ledger','type'=>'account']) }}" class="nav-link {{ request()->routeIs('finance.reports.show_ledger_head') && request('type')==='account'?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Account Type Balance</p></a></li>@endcan
 @can('cheque report')<li class="nav-item"><a href="{{ route('report.check') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Cheque Report</p></a></li>@endcan
 @endcanany
 @canany(['view inventory','read booking','view booking report'])
 <li class="nav-header bm-report-heading">SALES &amp; BOOKING</li>
 @endcanany
 @can('view booking report')<li class="nav-item"><a href="{{ route('booking.customer.report.form') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Customer Report</p></a></li>@endcan
 @can('view inventory')<li class="nav-item"><a href="{{ route('booking.plot.inventory') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Plot Inventory</p></a></li>@endcan
 @can('read booking')<li class="nav-item"><a href="{{ route('booking.plot.recovery_list') }}" class="nav-link {{ request()->routeIs('booking.plot.recovery_list')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Project Recovery</p></a></li>@endcan
 @if(auth()->user()->can('read booking') && auth()->user()->can('view booking report') && auth()->user()->can('read dealer') && auth()->user()->can('read accounting'))
 <li class="nav-item"><a href="{{ route('booking.financial-dashboard') }}" class="nav-link {{ request()->routeIs('booking.financial-dashboard')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Booking &amp; Dealer Financial Dashboard</p></a></li>
 <li class="nav-item"><a href="{{ route('booking.dealer-wise-report') }}" class="nav-link {{ request()->routeIs('booking.dealer-wise-report')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Dealer-wise Report</p></a></li>
 <li class="nav-item"><a href="{{ route('booking.customer-wise-report') }}" class="nav-link {{ request()->routeIs('booking.customer-wise-report')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Customer-wise Report</p></a></li>
 <li class="nav-item"><a href="{{ route('booking.plot-sale-report') }}" class="nav-link {{ request()->routeIs('booking.plot-sale-report')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Plot &amp; Sale Report</p></a></li>
 @can('read dealer agreement revision')<li class="nav-item"><a href="{{ route('booking.revision-amendment-report') }}" class="nav-link {{ request()->routeIs('booking.revision-amendment-report')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Revision &amp; Amendment Report</p></a></li>@endcan
 @can('finance cv view')<li class="nav-item"><a href="{{ route('booking.commission-voucher-report') }}" class="nav-link {{ request()->routeIs('booking.commission-voucher-report')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Commission Voucher Report</p></a></li>@endcan
 @if(auth()->user()->can('finance cv view') && auth()->user()->can('finance dr view') && auth()->user()->can('finance bop view'))<li class="nav-item"><a href="{{ route('booking.payment-outstanding-report') }}" class="nav-link {{ request()->routeIs('booking.payment-outstanding-report')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Payment &amp; Outstanding Report</p></a></li>@endif
 @endif
 @if(auth()->user()->can('lead report') && auth()->user()->can('read lead'))
 <li class="nav-header bm-report-heading">CRM</li>
 <li class="nav-item"><a href="{{ route('report.lead.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>CRM Leads Report</p></a></li>
 <li class="nav-item"><a href="{{ route('report.users') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Leads by Users</p></a></li>
 <li class="nav-item"><a href="{{ route('report.crm-insights.index') }}" class="nav-link {{ request()->routeIs('report.crm-insights.*')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>CRM Operational Reports</p></a></li>
 @endif
 @can('read employee task')
 <li class="nav-header bm-report-heading">EMPLOYEE TASKS</li>
 @foreach(\App\Services\Tasks\EmployeeTaskReport::TITLES as $key=>$label)
 <li class="nav-item"><a href="{{ route('report.employee-tasks.index',['report'=>$key]) }}" class="nav-link {{ request()->routeIs('report.employee-tasks.index') && request()->route('report')===$key?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>{{ $label }}</p></a></li>
 @endforeach
 @endcan
</ul></li>
@endif

@can('read lead')<li class="nav-item {{ $tree(['crm.*','lead.*'])?'menu-open':'' }}"><a href="#" class="nav-link"><i class="nav-icon fas fa-hands-helping"></i><p>CRM<i class="right fas fa-angle-left"></i></p></a><ul class="nav nav-treeview"><li class="nav-item"><a href="{{ route('crm.lead.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>All Leads</p></a></li><li class="nav-item"><a href="{{ route('crm.customers.index') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Customers</p></a></li><li class="nav-item"><a href="{{ route('lead.work') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Start Work</p></a></li></ul></li>@endcan

@canany(['read plot','read booking','read booking proposal','view booking report','view inventory','read dealer commission policy','read dealer agreement revision','read dealer commission eligibility'])<li class="nav-item {{ $tree(['project.plot.*','booking.workspace','booking.plot.*','booking.customer.*','booking.drafts*','booking.proposals.*','booking.commission-policy.*','booking.dealer-revisions.*','booking.dealer-eligibility.*'])?'menu-open':'' }}"><a href="#" class="nav-link"><i class="nav-icon fas fa-building"></i><p>Sales & Plot Management<i class="right fas fa-angle-left"></i></p></a><ul class="nav nav-treeview">@can('read plot')<li class="nav-item"><a href="{{ route('project.plot.hold_plot') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Hold Plots</p></a></li>@endcan @canany(['read booking','read booking proposal'])<li class="nav-item"><a href="{{ route('booking.workspace',['tab'=>auth()->user()->can('read booking proposal')?'proposal':'sale']) }}" class="nav-link {{ request()->routeIs('booking.workspace','booking.plot.index','booking.proposals.index','booking.drafts')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Plot Management</p></a></li>@endcanany @can('read dealer commission eligibility')<li class="nav-item"><a href="{{ route('booking.dealer-eligibility.index') }}" class="nav-link {{ request()->routeIs('booking.dealer-eligibility.*')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Dealer Commission Eligibility</p></a></li>@endcan @can('read dealer agreement revision')<li class="nav-item"><a href="{{ route('booking.dealer-revisions.index') }}" class="nav-link {{ request()->routeIs('booking.dealer-revisions.*')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Dealer Agreement Revisions</p></a></li>@endcan @can('read dealer commission policy')<li class="nav-item"><a href="{{ route('booking.commission-policy.index') }}" class="nav-link {{ request()->routeIs('booking.commission-policy.*')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Dealer Commission Policy</p></a></li>@endcan @can('view booking report')<li class="nav-item"><a href="{{ route('booking.customer.report.form') }}" class="nav-link"><i class="far fa-circle nav-icon"></i><p>Customer Report</p></a></li>@endcan @can('view inventory')<li class="nav-item"><a href="{{ route('booking.plot.inventory') }}" class="nav-link {{ request()->routeIs('booking.plot.inventory')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Plot Inventory</p></a></li>@endcan</ul></li>@endcanany

@if(\App\Support\Stock\StockAbility::allows(auth()->user(),'workspace','view'))<li class="nav-item"><a href="{{ route('stocks.index') }}" class="nav-link {{ request()->routeIs('stocks.*')?'active':'' }}"><i class="nav-icon fas fa-boxes"></i><p>Store & Inventory</p></a></li>@endif
@can('read labour')<li class="nav-item"><a href="{{ route('labours.index') }}" class="nav-link {{ request()->routeIs('labours.*','labour.*')?'active':'' }}"><i class="nav-icon fas fa-hard-hat"></i><p>Labour Management</p></a></li>@endcan
@can('read employee task')<li class="nav-item"><a href="{{ route('employee-tasks.index') }}" class="nav-link {{ request()->routeIs('employee-tasks.*')?'active':'' }}"><i class="nav-icon fas fa-tasks"></i><p>Employee Task Management</p></a></li>@endcan
@can('read attendance')<li class="nav-item"><a href="{{ route('attendance.index') }}" class="nav-link {{ request()->routeIs('attendance.*','employee-attendance.*','employee-payroll.*')?'active':'' }}"><i class="nav-icon fas fa-user-clock"></i><p>Employee Attendance</p></a></li><li class="nav-item"><a href="{{ route('employee-attendance.index') }}" class="nav-link {{ request()->routeIs('employee-attendance.*')?'active':'' }}"><i class="nav-icon fas fa-clipboard-check"></i><p>Attendance Review</p></a></li>@endcan @canany(['read attendance','request employee leave'])<li class="nav-item"><a href="{{ route('employee-leave.index') }}" class="nav-link {{ request()->routeIs('employee-leave.*')?'active':'' }}"><i class="nav-icon fas fa-calendar-check"></i><p>Leave Requests</p></a></li>@endcanany

@if(config('correspondence.enabled') && auth()->user()->canAny(['correspondence template view','correspondence profile view','correspondence letter print','correspondence letter view','correspondence notice view']))
<li class="nav-item {{ request()->routeIs('correspondence.*')?'menu-open':'' }}"><a href="#" class="nav-link"><i class="nav-icon fas fa-envelope-open-text"></i><p>Correspondence<i class="right fas fa-angle-left"></i></p></a><ul class="nav nav-treeview">@if(auth()->user()->canAny(['correspondence template view','correspondence profile view','correspondence letter print']))<li class="nav-item"><a href="{{ route('correspondence.prototype') }}" class="nav-link {{ request()->routeIs('correspondence.prototype')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Letterhead Editor</p></a></li>@endif @can('correspondence letter view')<li class="nav-item"><a href="{{ route('correspondence.letters.page') }}" class="nav-link {{ request()->routeIs('correspondence.letters.*')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Dispatch Register</p></a></li>@endcan
@if(auth()->user()->can('correspondence notice view') && auth()->user()->can('read plot') && auth()->user()->can('view booking report'))
<li class="nav-item"><a href="{{ route('correspondence.notices.page') }}" class="nav-link {{ request()->routeIs('correspondence.notices.page')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Automatic Notices &amp; Circulars</p></a></li><li class="nav-item"><a href="{{ route('correspondence.notices.register') }}" class="nav-link {{ request()->routeIs('correspondence.notices.register')?'active':'' }}"><i class="far fa-circle nav-icon"></i><p>Notice Register</p></a></li>
@endif
</ul></li>
@endif

<li class="nav-header"></li><li class="nav-item"><a href="#" class="nav-link bg-danger" data-toggle="modal" data-target="#modal-logout" data-backdrop="static" data-keyboard="false"><i class="fas fa-sign-out-alt nav-icon"></i><p>Sign Out</p></a></li>
