<?php

namespace App\Services\Assistant;

use App\Http\Controllers\Finance\VoucherController;
use App\Models\User;
use App\Services\Communication\LeadApprovalNotifications;
use App\Services\Finance\VoucherApproverAccess;
use App\Services\Finance\VoucherAvailability;
use App\Support\Crm\AiMonitoring;
use App\Support\Crm\Automation;
use App\Support\Finance\FinanceActionPermission;
use App\Support\Stock\StockAbility;
use Illuminate\Http\Request;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;

/**
 * The assistant can navigate only to explicitly reviewed human-facing ERP
 * pages. Keys are stable named routes (with fixed suffixes for shared pages).
 * No model-supplied paths, query parameters, record IDs or controller calls.
 *
 * Named-route middleware stays authoritative and is checked before returning
 * a destination. Extra guards below mirror existing controller/sidebar
 * requirements which are not expressed as route permissions.
 */
final class ErpModuleCatalog
{
    public function catalog(): array
    {
        $page = static fn(string $label, array $aliases = [], array $params = [],
            array $checks = [], ?string $route = null): array =>
            compact('label', 'aliases', 'params', 'checks', 'route');

        $catalog = [
            // Dashboard and project-scoped personal workspace.
            'dashboard' => $page('Dashboard', ['home dashboard', 'home page', 'main dashboard']),
            'my-profile.edit' => $page('My Profile', ['profile', 'personal profile']),
            'notifications.center' => $page('Notification Center', ['notifications', 'notification inbox', 'all notifications']),

            // Correspondence (opt-in module).
            'correspondence.prototype' => $page('Letterhead Editor', ['letterhead', 'correspondence editor'], [], ['correspondence']),
            'correspondence.letters.page' => $page('Dispatch Register', ['correspondence letters', 'letters', 'letter register'], [], ['correspondence']),
            'correspondence.notices.page' => $page('Automatic Notices and Circulars', ['notices', 'notice generator', 'automatic notices', 'circulars'], [], ['correspondence']),
            'correspondence.notices.register' => $page('Notice Register', ['notice history'], [], ['correspondence']),

            // Finance: existing module-specific view permissions and project voucher flags.
            'finance.online.index' => $page('Online Transactions', ['online transaction management', 'online payments']),
            'finance.cheques.index' => $page('Cheque Management', ['cheques', 'check management', 'bank cheques']),
            'finance.daily-vouchers.index' => $page('Voucher Directory', ['daily voucher directory', 'daily entries', 'daily vouchers']),
            'finance.daily-vouchers.index.CR' => $page('Credit Voucher (CR)', ['credit voucher', 'cr voucher', 'cr'], ['type'=>'CR'], ['voucher:CR'], 'finance.daily-vouchers.index'),
            'finance.daily-vouchers.index.DR' => $page('Debit Voucher (DR)', ['debit voucher', 'dr voucher', 'dr', 'cp voucher'], ['type'=>'DR'], ['voucher:DR'], 'finance.daily-vouchers.index'),
            'finance.daily-vouchers.index.CCR' => $page('Cash Receive Voucher (CCR)', ['cash receive voucher', 'cash receipt voucher', 'ccr voucher', 'ccr'], ['type'=>'CCR'], ['voucher:CCR'], 'finance.daily-vouchers.index'),
            'finance.daily-vouchers.index.CDR' => $page('Cash Payment Voucher (CDR)', ['cash payment voucher', 'cdr voucher', 'cdr'], ['type'=>'CDR'], ['voucher:CDR'], 'finance.daily-vouchers.index'),
            'finance.daily-vouchers.index.BOR' => $page('Bank Receipt Voucher (BOR)', ['bank receipt voucher', 'bor voucher', 'bor'], ['type'=>'BOR'], ['voucher:BOR'], 'finance.daily-vouchers.index'),
            'finance.daily-vouchers.index.BOP' => $page('Bank Payment Voucher (BOP)', ['bank payment voucher', 'bop voucher', 'bop'], ['type'=>'BOP'], ['voucher:BOP'], 'finance.daily-vouchers.index'),
            'finance.daily-vouchers.approvals.index' => $page('Voucher Approvals', ['daily voucher approvals', 'daily voucher approval queue'], [], ['voucher-approver']),
            'finance.voucher.transfer.workspace.deposit' => $page('Bank Deposit', ['bank deposit voucher', 'bd voucher'], ['kind'=>'deposit'], ['voucher:BD'], 'finance.voucher.transfer.workspace'),
            'finance.voucher.transfer.workspace.withdrawal' => $page('Bank Withdrawal', ['bank withdrawal voucher', 'bw voucher'], ['kind'=>'withdrawal'], ['voucher:BW'], 'finance.voucher.transfer.workspace'),
            'finance.voucher.bank.workspace.receipt' => $page('Bank Receipt Workspace', ['bank receipt workspace'], ['direction'=>'receipt'], ['voucher:BOR'], 'finance.voucher.bank.workspace'),
            'finance.voucher.bank.workspace.payment' => $page('Bank Payment Workspace', ['bank payment workspace'], ['direction'=>'payment'], ['voucher:BOP'], 'finance.voucher.bank.workspace'),
            'finance.voucher.plot-receipt.workspace' => $page('Plot Receive Payment (PPR)', ['plot receive payment', 'plot receipt', 'ppr voucher', 'ppr', 'receive payment', 'receive plot payment register', 'receive payment register'], [], ['voucher:PPR']),
            'finance.voucher.plot-purchase.workspace' => $page('Plot Purchase Voucher (PP)', ['plot purchase', 'pp voucher'], [], ['voucher:PP']),
            'finance.voucher.draft' => $page('Draft Vouchers', ['voucher drafts', 'pending draft vouchers']),
            'journal.voucher.index' => $page('Journal Vouchers', ['journal voucher', 'jv voucher', 'jv'], [], ['voucher:JV']),
            'sales.voucher.index' => $page('Sales Vouchers', ['sales voucher', 'sv voucher', 'sv'], [], ['voucher:SV']),
            'commision.voucher.index' => $page('Commission Vouchers', ['commission voucher', 'commision vouchers', 'cv voucher', 'cv'], [], ['voucher:CV']),
            'payment_schedule.extra_charge' => $page('Extra Charge', ['extra charges', 'extra charge voucher', 'ec voucher', 'ecp voucher'], [], ['extra-charge']),
            'finance.payment_clearance.index' => $page('Payment Clearance Register', ['payment clearance', 'payment clearances'], [], ['permission:finance cr view|finance ppr view|finance plot-receipt view']),
            // These GETs are real form pages; creation permission is checked by
            // the named route/finance middleware. Opening them does not save.
            'journal.voucher.create' => $page('New Journal Voucher Form', ['journal voucher form'], [], ['voucher:JV']),
            'sales.voucher.create' => $page('New Sales Voucher Form', ['sales voucher form'], [], ['voucher:SV']),
            'commision.voucher.create' => $page('New Commission Voucher Form', ['commission voucher form'], [], ['voucher:CV']),

            // All menu report pages, never direct PDF / unscoped export endpoints.
            'finance.reports.details_index' => $page('Party Ledger', ['party account ledger', 'party ledgers']),
            'finance.reports.show_ledger' => $page('Cash Book', ['cashbook']),
            'finance.reports.bank_book' => $page('Bank Book', ['bankbook']),
            'finance.reports.trial_balance' => $page('Trial Balance', ['trial balance report']),
            'finance.reports.show_ledger_party' => $page('Party Wise Report', ['party wise', 'party wise ledger']),
            'finance.reports.show_ledger_head.Head' => $page('Head Wise Report', ['head wise', 'head wise ledger'], ['name'=>'Head Wise','type'=>'Head'], [], 'finance.reports.show_ledger_head'),
            'finance.reports.show_ledger_head.account' => $page('Account Type Balance', ['account type balance ledger', 'account type balance report'], ['name'=>'Account type Balance Ledger','type'=>'account'], [], 'finance.reports.show_ledger_head'),
            'report.lead.index' => $page('CRM Leads Report', ['lead report', 'crm lead report', 'leads report'], [], ['permission:read lead']),
            'report.users' => $page('Leads by Users', ['agent leads report', 'users report', 'agent report'], [], ['permission:read lead']),
            'report.check' => $page('Cheque Report', ['check report', 'bank cheque report']),
            'booking.plot.inventory' => $page('Plot Inventory', ['plots inventory', 'plot stock']),
            'booking.plot.recovery_list' => $page('Project Recovery', ['project recovery report', 'plot recovery']),
            'booking.financial-dashboard' => $page('Booking and Dealer Financial Dashboard', ['booking financial dashboard', 'dealer finance dashboard']),
            'booking.dealer-wise-report' => $page('Dealer-wise Report', ['dealer wise report', 'dealer report']),
            'booking.customer-wise-report' => $page('Customer-wise Report', ['customer wise financial report', 'customer wise report']),
            'booking.plot-sale-report' => $page('Plot and Sale Report', ['plot sale report', 'plot sales report']),
            'booking.revision-amendment-report' => $page('Revision and Amendment Report', ['revision report', 'amendment report']),
            'booking.commission-voucher-report' => $page('Commission Voucher Report', ['commission report']),
            'booking.payment-outstanding-report' => $page('Payment and Outstanding Report', ['outstanding payment report', 'outstanding report']),

            // CRM list pages and full-page workspaces.
            'crm.lead.index' => $page('All Leads', ['crm leads', 'lead list', 'leads', 'lead management', 'crm']),
            'crm.customers.index' => $page('CRM Customers', ['customers', 'customer list', 'customer management']),
            'lead.work' => $page('Start Work', ['lead work', 'crm work']),
            'approvals.leads.index' => $page('Lead Approvals', ['lead approval queue'], [], ['lead-approver']),
            'crm.dashboard' => $page('CRM Dashboard', ['lead dashboard']),
            'crm.pipeline' => $page('Sales Pipeline', ['crm pipeline']),
            'crm.management.index' => $page('CRM Management Q&A', ['management questions', 'crm management']),
            'crm.monitor.index' => $page('CRM AI Monitoring', ['ai monitoring', 'lead monitoring'], [], ['crm-ai-monitor']),
            'crm.kpi.index' => $page('CRM KPI Reports', ['kpi reports', 'crm kpi']),
            'crm.billing.index' => $page('CRM Recurring Billing', ['recurring billing']),
            'crm.automation.index' => $page('CRM Automation', ['automation rules'], [], ['crm-automation']),
            'crm.campaigns.index' => $page('Campaigns and Segmentation', ['crm campaigns', 'campaigns', 'segmentation']),
            'crm.tickets.index' => $page('CRM Tickets', ['tickets', 'support tickets']),
            'crm.whatsapp.review' => $page('WhatsApp Reviews', ['whatsapp inbox reviews'], [], ['permission:read lead', 'role:superadmin']),
            'crm.todayLeadWorkReport' => $page('Today Follow-ups Report', ['today lead work report', 'today follow ups'], [], ['permission:read lead']),

            // Plot, booking and dealer workspaces.
            'project.plot.hold_plot' => $page('Hold Plots', ['held plots', 'plot hold']),
            'booking.plot.index' => $page('Plot Sales', ['booking', 'bookings', 'plot bookings', 'plot sale list', 'sales and plot management', 'plot management'], ['tab'=>'sale'], ['permission:read booking'], 'booking.workspace'),
            'booking.plot.sale' => $page('New Booking Form', ['booking form', 'plot booking form']),
            'booking.proposals.index' => $page('Booking Proposals', ['proposal directory', 'booking proposal list'], ['tab'=>'proposal'], ['permission:read booking proposal'], 'booking.workspace'),
            'booking.proposals.create' => $page('New Booking Proposal Form', ['booking proposal form']),
            'booking.drafts' => $page('Draft Bookings and Approval', ['booking drafts', 'draft booking approvals'], ['tab'=>'draft'], ['booking-lifecycle','permission:read booking'], 'booking.workspace'),
            'booking.dealer-eligibility.index' => $page('Dealer Commission Eligibility', ['dealer eligibility']),
            'booking.dealer-revisions.index' => $page('Dealer Agreement Revisions', ['dealer agreement revisions', 'dealer revision']),
            'booking.commission-policy.index' => $page('Dealer Commission Policy', ['commission policy']),
            'booking.customer.report.form' => $page('Customer Report', ['booking customer report', 'customer booking report']),
            'booking.documents.settings' => $page('Booking Print Settings', ['booking document settings'], [], ['permission:manage booking print settings']),
            'project.plot.map' => $page('Interactive Plot Map', ['plot map', 'master map']),

            // Definition/settings menu.
            'project.index' => $page('Projects', ['project list', 'project definition']),
            'project.zone.index' => $page('Sectors', ['zones', 'sector list', 'sector definition', 'zone definition']),
            'area.index' => $page('Areas', ['area list', 'area definition']),
            'setting.index' => $page('System Settings', ['settings', 'system setting', 'application settings']),
            'setting.index.bank-accounts' => $page('Cash and Bank Accounts', ['bank accounts', 'cash accounts', 'bank account settings'], ['tab'=>'bank-accounts'], [], 'setting.index'),
            'setting.index.attendance-machine' => $page('Attendance Machine Settings', ['biometric settings', 'attendance machine', 'attendance device settings'], ['tab'=>'attendance-machine'], ['role:admin|superadmin'], 'setting.index'),
            'setting.index.financial-account-mapping' => $page('Financial Account Mapping', ['financial mapping', 'finance account mapping'], ['tab'=>'financial-account-mapping'], [], 'setting.index'),
            'setting.index.voucher-settings' => $page('Voucher Display Settings', ['voucher display', 'voucher prefix settings'], ['tab'=>'voucher-settings'], [], 'setting.index'),
            'setting.index.plot-settings' => $page('Plot Settings', ['plot classification settings'], ['tab'=>'plot-settings'], [], 'setting.index'),
            'setting.index.employee-app-icon' => $page('Employee App Customization', ['app customization', 'employee app icon', 'mobile app branding'], ['tab'=>'employee-app-icon'], ['role:superadmin'], 'setting.index'),
            'setting.index.service-integrations' => $page('Service Integrations', ['integrations settings', 'service integration settings'], ['tab'=>'service-integrations'], ['role:superadmin'], 'setting.index'),
            'setting.index.erp-assistant-settings' => $page('ERP AI Assistant Settings', ['ai assistant settings', 'robin settings', 'chatbot settings'], ['tab'=>'erp-assistant-settings'], ['role:superadmin'], 'setting.index'),
            'dealers.index' => $page('Dealer Definition', ['dealer directory', 'dealers']),
            'project.plot.index' => $page('Add Plots / Plot Definition', ['add plots', 'plot definition', 'plot list', 'all plots']),
            'accounting.head_index' => $page('Main Accounts', ['head accounts', 'account heads', 'main account list']),
            'accounting.subhead_index' => $page('Party Accounts', ['party account list', 'subhead accounts', 'child accounts']),
            'accounting.category_index' => $page('Joint Accounts', ['joint account list']),
            'accounting.groups' => $page('Account Groups', ['account group list']),
            'finance.voucher-settings.index' => $page('Vouchers Settings', ['voucher settings', 'voucher approval settings'], [], ['voucher-settings']),
            'staff.index' => $page('Staff and Employees', ['staff', 'employees', 'employee directory', 'staff employee', 'staff and employee']),
            'employee-definitions.index' => $page('Departments', ['designation', 'designations', 'employee definitions', 'employee departments', 'departments and designations']),
            'employee-task-recurrences.index' => $page('Task Name and Repeat Setting', ['repeat task settings', 'scheduled tasks', 'task schedules', 'repeat setting', 'task recurrence'], [], ['recurrence-manager']),
            'labours.index' => $page('Labour Management', ['labor management', 'labour', 'labor']),
            'labours.index.sites' => $page('Site List', ['sites', 'site definition', 'labour sites'], ['definition'=>'sites'], [], 'labours.index'),
            'labours.index.addLabour' => $page('Labour List', ['add labour', 'labour definition', 'labourers'], ['definition'=>'addLabour'], [], 'labours.index'),
            'labours.index.contractorTab' => $page('Contractors', ['contractor directory', 'contractor definition'], ['definition'=>'contractorTab'], [], 'labours.index'),
            'labours.index.attendance' => $page('Labour Attendance', ['labor attendance', 'labour attendance register'], ['definition'=>'attendance'], ['permission:read attendance'], 'labours.index'),
            'labours.index.siteReport' => $page('Site Vouchers', ['site voucher', 'labour site report'], ['definition'=>'siteReport'], ['permission:read attendance'], 'labours.index'),
            'labours.index.personReport' => $page('Labour Payment', ['labor payment', 'labour payment report', 'person wise labour report'], ['definition'=>'personReport'], ['permission:read attendance'], 'labours.index'),
            'stocks.index' => $page('Store and Inventory', ['stock', 'inventory', 'stock management', 'store inventory']),
            'stocks.index.items' => $page('Items Definition', ['stock items', 'items', 'item definition'], ['definition'=>'items'], ['stock:items'], 'stocks.index'),
            'stocks.index.parties' => $page('Stock Parties', ['parties', 'stock suppliers', 'supplier definition'], ['definition'=>'parties'], ['stock:parties'], 'stocks.index'),
            'stocks.index.entries' => $page('Stock Entries', ['stock entry', 'material entries'], ['definition'=>'entry'], ['stock:entries'], 'stocks.index'),
            'stocks.index.billing' => $page('Stock Billing', ['stock bills', 'inventory billing'], ['definition'=>'billing'], ['stock:billing'], 'stocks.index'),
            'stocks.index.stock' => $page('Stock Report', ['material stock report', 'stock balance'], ['definition'=>'stock'], ['stock:entries'], 'stocks.index'),

            // Administration.
            'user.index' => $page('Users', ['user management', 'user directory']),
            'role.index' => $page('Roles', ['role management', 'user roles']),
            'permission.index' => $page('Permissions', ['permission management', 'user permissions']),
            'module.index' => $page('Modules', ['module list', 'module definitions']),
            'activity-audit.index' => $page('Activity Audit', ['audit log', 'activity logs']),
            'landing-page.admin.index' => $page('Landing Page Manager', ['website manager', 'landing page']),
            'filemanager' => $page('File Manager', ['files']),
            'accounting.Accountant' => $page('Accountant', ['accountant workspace']),
            'approvals.finance.index' => $page('Finance Change Approvals', ['finance approvals'], [], ['finance-approver']),

            // Employee management and machine attendance views.
            'employee-tasks.index' => $page('Employee Task Management', ['task management', 'employee tasks', 'tasks', 'task list']),
            'attendance.index' => $page('Employee Attendance', ['attendance', 'attendance records', 'attendance register']),
            'employee-attendance.index' => $page('Attendance Review', ['attendance review', 'attendance snapshots']),
            'employee-payroll.preview' => $page('Payroll Preview', ['payroll', 'employee payroll']),
        ];

        // The new reports are real authorized GET routes. Each slug is
        // server-owned; no model-supplied path, project or arbitrary ID.
        foreach (\App\Support\Crm\OperationalReports::REPORTS as $slug => $label) {
            $catalog['report.crm-insights.index.'.$slug] = $page('CRM '.$label.' Report',
                [$label.' report', 'CRM '.$label], ['report'=>$slug], [], 'report.crm-insights.index');
        }
        foreach (\App\Services\Tasks\EmployeeTaskReport::TITLES as $slug => $label) {
            $catalog['report.employee-tasks.index.'.$slug] = $page($label,
                ['Employee task '.$slug.' report', 'task '.$label], ['report'=>$slug], [], 'report.employee-tasks.index');
        }

        foreach ($catalog as $key => &$item) {
            $item['route'] ??= $key;
        }
        unset($item);
        return $catalog;
    }

    /** No URLs, account data, user IDs, permissions or DB records reach the model. */
    public function modelLabels(): array
    {
        return array_map(static fn(array $entry) => $entry['label'], $this->catalog());
    }

    /** Stable ERP vocabulary for multilingual semantic interpretation, not execution data. */
    public function semanticLabels(): array
    {
        return array_map(static fn(array $entry) => implode(' | ',array_unique([$entry['label'],...array_slice($entry['aliases'],0,2)])), $this->catalog());
    }

    /** The browser-selected project is authoritative, never a command/model ID. */
    public function project(User $actor): int
    {
        $project = (int) getSelectedTown();
        abort_unless($actor->exists && (int) $actor->status_id === 1 && $actor->deleted_at === null,
            403, 'Your account is not authorized to use the ERP assistant.');
        abort_unless($project > 0 && ((int)$actor->project_id === $project || $actor->hasAnyRole(['superadmin','super-admin']))
            && DB::table('projects')->where('id',$project)->where('is_active',1)->whereNull('deleted_at')->exists(),
            403, 'Select an authorized active project before using the ERP assistant.');
        return $project;
    }

    private function deny(string $label): never
    {
        abort(403, 'You do not have permission to open '.$label.'.');
    }

    /** Require the same permission/policy used by the real destination. */
    public function resolve(User $actor, int $project, string $key): array
    {
        $selected = $this->project($actor);
        abort_unless($selected === $project, 403, 'You do not have permission to open a page in another project.');
        $catalog = $this->catalog();
        // A unique exact friendly label/key is also accepted, never a URL.
        if (!isset($catalog[$key])) {
            $key = $this->aliasKey($key) ?? '';
        }
        abort_unless(isset($catalog[$key]), 422, 'This ERP page is not supported. Please specify a module name.');
        $entry = $catalog[$key];
        $label = $entry['label'];
        // The legacy super-admin spelling is deliberately preserved for the
        // existing task and voucher approval paths. Most other controllers
        // accept only the installed superadmin role for cross-project reads.
        if ((int)$actor->project_id!==$project && !$actor->hasRole('superadmin')
            && !in_array($key,['employee-tasks.index','employee-task-recurrences.index','finance.daily-vouchers.approvals.index'],true)) {
            $this->deny($label);
        }
        $route = app('router')->getRoutes()->getByName($entry['route']);
        if (!$route || !in_array('GET',$route->methods(),true) || !str_starts_with($route->uri(),'admin/')) {
            $this->deny($label);
        }

        // All dynamic path parameters are fixed literals in this allowlist.
        foreach ($route->parameterNames() as $parameter) {
            if (!array_key_exists($parameter,$entry['params'])) $this->deny($label);
        }

        $url = route($entry['route'],$entry['params'],false);
        if (!str_starts_with($url,'/admin/') || str_contains($url,'\\') || parse_url($url,PHP_URL_HOST)!==null) {
            $this->deny($label);
        }

        $this->authorizeRoute($actor,$route,$url,$label);
        foreach ($entry['checks'] as $check) {
            $this->authorizeExtra($actor,$project,$check,$label);
        }

        return ['key'=>$key,'label'=>$label,'route'=>$entry['route'],'url'=>$url,'params'=>$entry['params']];
    }

    /** Recheck the existing named mutation route's middleware before preparing a form. */
    public function authorizeActionRoute(User $actor,Route $route,string $url,string $label,string $method='POST'): void
    {
        abort_unless(str_starts_with($route->uri(),'admin/')&&in_array($method,['POST','PUT'],true)&&in_array($method,$route->methods(),true),403,'You do not have permission to '.$label.'.');
        $this->authorizeRoute($actor,$route,$url,$label,$method);
    }

    private function authorizeRoute(User $actor, Route $route, string $url, string $label,string $method='GET'): void
    {
        // Use actual route middleware as source of truth, including permission
        // OR clauses. No middleware is dispatched; the eventual normal browser
        // navigation also executes the full original route/controller stack.
        $middleware = app('router')->gatherRouteMiddleware($route);
        $safe = [
            'web', 'auth',
            \App\Http\Middleware\Authenticate::class, \Illuminate\Auth\Middleware\Authenticate::class,
            \App\Http\Middleware\CheckUserStatus::class,
            \App\Http\Middleware\RecordActivityAudit::class,
            \App\Http\Middleware\EnforceVoucherAvailability::class,
            \App\Http\Middleware\EnforceRobinRequest::class,
            \App\Http\Middleware\EncryptCookies::class, \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
            \Illuminate\Session\Middleware\StartSession::class,
            \Illuminate\View\Middleware\ShareErrorsFromSession::class,
            \App\Http\Middleware\VerifyCsrfToken::class, \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class,
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class,
            \Illuminate\Routing\Middleware\SubstituteBindings::class,
            \Illuminate\Routing\Middleware\ThrottleRequests::class,
            \Illuminate\Routing\Middleware\ThrottleRequestsWithRedis::class,
        ];
        $finance = false;
        foreach ($middleware as $item) {
            if (!is_string($item)) $this->deny($label);
            [$class,$arguments] = array_pad(explode(':',$item,2),2,'');
            if ($class===\Spatie\Permission\Middleware\PermissionMiddleware::class || $class==='permission') {
                [$abilities,$guard] = array_pad(explode(',',$arguments,2),2,'');
                if (($guard!=='' && $guard!=='web') || !$actor->canAny(explode('|',$abilities))) $this->deny($label);
            } elseif ($class===\Spatie\Permission\Middleware\RoleMiddleware::class || $class==='role') {
                [$roles,$guard] = array_pad(explode(',',$arguments,2),2,'');
                if (($guard!=='' && $guard!=='web') || !$actor->hasAnyRole(explode('|',$roles))) $this->deny($label);
            } elseif ($class===\Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class || $class==='role_or_permission') {
                [$roles,$guard] = array_pad(explode(',',$arguments,2),2,'');
                $choices=explode('|',$roles);
                if (($guard!=='' && $guard!=='web') || (!$actor->hasAnyRole($choices)&&!$actor->canAny($choices))) $this->deny($label);
            } elseif ($class===\App\Http\Middleware\AuthorizeStockAbility::class) {
                [$module,$action] = array_pad(explode(',',$arguments,2),2,'');
                if (!StockAbility::allows($actor,$module,$action)) $this->deny($label);
            } elseif ($class===\App\Http\Middleware\AuthorizeFinanceAction::class) {
                $finance = true;
            } elseif (!in_array($class,$safe,true)) {
                // A newly introduced gate must be reviewed before the
                // assistant advertises or requests this destination.
                $this->deny($label);
            }
        }

        if ($finance) {
            // Bound synthetic GET uses only fixed catalog parameters. It does
            // not dispatch a route, read record IDs, or mutate the real request.
            $probe = Request::create($url,$method);
            $bound = clone $route;
            $bound->bind($probe);
            $probe->setRouteResolver(static fn()=>$bound);
            $ability = FinanceActionPermission::forRequest($probe);
            if ($ability!==null && !$actor->can(FinanceActionPermission::name($ability[0],$ability[1]))) {
                $this->deny($label);
            }
        }
    }

    private function authorizeExtra(User $actor, int $project, string $check, string $label): void
    {
        [$kind,$value] = array_pad(explode(':',$check,2),2,'');
        $allowed = match ($kind) {
            'permission' => $actor->canAny(explode('|',$value)),
            'role' => $actor->hasAnyRole(explode('|',$value)),
            'voucher' => VoucherAvailability::enabled($project,$value),
            'extra-charge' => VoucherAvailability::enabled($project,'EC') || VoucherAvailability::enabled($project,'ECP'),
            'stock' => StockAbility::allows($actor,$value,'view'),
            'voucher-approver' => VoucherApproverAccess::mayApprove($actor),
            'voucher-settings' => VoucherApproverAccess::isSuperAdmin($actor),
            'finance-approver' => VoucherController::canAccessFinanceApprovalsForUser($actor),
            'lead-approver' => LeadApprovalNotifications::mayApprove($actor,$project),
            'crm-ai-monitor' => AiMonitoring::allowed($actor,$project),
            'crm-automation' => Automation::manages($actor,$project),
            'correspondence' => (bool)config('correspondence.enabled'),
            'booking-lifecycle' => (bool)config('booking.lifecycle_enabled',false),
            'recurrence-manager' => \App\Models\EmployeeTask::canManageFor($actor)
                && ($actor->can('create employee task') || $actor->can('update employee task')),
            default => false,
        };
        if (!$allowed) $this->deny($label);
    }

    private function normalize(string $text): string
    {
        $text=mb_strtolower($text);
        $text=preg_replace('/[&]+/u',' and ',$text)??$text;
        $text=preg_replace('/[^\pL\pN]+/u',' ',$text)??$text;
        return trim(preg_replace('/\s+/u',' ',$text)??$text);
    }

    private function aliasKey(string $label): ?string
    {
        // Reject anything that looks like an arbitrary path or query, rather
        // than interpreting it as a friendly name.
        if (str_contains($label,'/') || str_contains($label,'?') || str_contains($label,'=') || str_contains($label,'\\')) return null;
        $name=$this->normalize($label);
        if ($name==='') return null;
        $matches=[];
        foreach ($this->catalog() as $key=>$entry) {
            foreach ([$entry['label'], $key, ...$entry['aliases']] as $alias) {
                if ($name===$this->normalize($alias)) $matches[$key]=true;
            }
        }
        return count($matches)===1?array_key_first($matches):null;
    }

    /** A whole known destination plus explicit navigation wording, no broad keyword matching. */
    public function matchDirect(string $message,bool $allowBare=false): ?string
    {
        if (strlen($message)>300 || str_contains($message,'/') || str_contains($message,'?') ||
            preg_match('/\b(?:not|don.t|never|nahi|nhi|nai|mat|delete|remove|cancel|edit|update|save|submit|approve|reject|create|new|add|change|transfer)\b/iu',$message)) {
            // Canonical label "Add Plots" is a navigation label, not a command.
            if (!preg_match('/^\s*(?:open|show|view)\s+add\s+plots\s*(?:page|module|please)?\s*[.!]?\s*$/iu',$message)) return null;
        }
        $text=$this->normalize($message);
        // Safe whole-command speech repairs: only the navigation grammar below
        // can use these replacements, never a record name or an approval.
        $text=preg_replace('/\btask manag(?:ment|emant)\b/u','task management',$text)??$text;
        $text=preg_replace('/\bopenguru\b/u','open karo',$text)??$text;
        $assistantName=preg_quote($this->normalize(app(AssistantSettings::class)->displayName()),'/');
        $text=preg_replace('/^(?:(?:hi|hello|hey|salam)\s+)?(?:'.$assistantName.'|robin)\s+/u','',$text)??$text;
        $text=preg_replace('/^(?:(?:please|kindly|mujhy|mujhe|mujhay|mujhey)\s+)+/u','',$text)??$text;
        $text=preg_replace('/^(?:i (?:want|would like|need) to |can you |could you |would you |may i |let me )/u','',$text)??$text;
        $text=preg_replace('/^(?:please |kindly )+/u','',$text)??$text;
        // Compose read intent and module vocabulary, not a list of complete
        // sentences. Anything with extra fields or uncertain meaning goes
        // to the multilingual model instead of discarding the details.
        $verbTail='(?:\s+(?:kar(?:o|u|en|ain|na| do| dena| dein)?|kr(?:o|u|en| do|wao|wa do)?|karwa(?:o| do| dein)|kardo|krdo|karwao|krwao))?';
        $look='(?:dekh(?:a|an|na|ana|ao|a do|a dena|na hai|na chahta hun)|dikh(?:a|ana|ao|a do|a dena|a dein|aye?n?)|khol(?:o|na| do| dena| dein)?)';
        $prefix='(?:open|show(?: me)?|display(?: me)?|view|go to|navigate to|take me to|bring up|'.$look.')';
        $suffix='(?:(?:open|show(?: me)?|display|view|load)'.$verbTail.'|'.$look.')';
        $candidate=null;
        if (preg_match('/^'.$prefix.'\s+(.+?)(?:\s+(?:please|page|module))*$/uD',$text,$m)) {
            $candidate=preg_replace('/^the /u','',$m[1])??$m[1];
        } elseif (preg_match('/^(.+?)(?:\s+(?:page|module|ko))*\s+'.$suffix.'(?:\s+(?:please|mujhe|mujhy|mujhay|mujhey))*$/uD',$text,$m)) {
            $candidate=$m[1];
        }
        return $candidate===null?($allowBare?$this->aliasKey($text):null):$this->aliasKey($candidate);
    }
}
