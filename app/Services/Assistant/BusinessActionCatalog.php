<?php

namespace App\Services\Assistant;

use App\Models\User;
use App\Support\Crm\Automation;
use App\Support\Crm\Campaigns;
use App\Support\Crm\ManagementQuestions;
use App\Support\Crm\RecurringBilling;
use App\Support\Stock\StockAbility;

/**
 * Existing, user-facing create editors only. The reusable bridge never creates
 * records itself; every submitted operation goes through the existing page's
 * normal validated handler and confirmation.
 *
 * Financially sensitive, record-dependent and rich text workflows are prepared
 * for manual review only. No arbitrary row selection, attachments, hidden IDs,
 * credential changes, approvals, reversals, postings or issue/dispatch actions.
 */
final class BusinessActionCatalog
{
    private static function field(string $label, string $name, string $type = 'text', bool $required = false): array
    {
        return compact('label','name','type','required');
    }

    public static function entries(): array
    {
        $f = self::field(...);
        // Stock forms are JS-only forms using the fixed endpoint names in admin.stock.index.
        $stock = static fn(string $module): array => [
            'permissions' => [],
            'guard' => static fn(User $user, int $project): bool =>
                StockAbility::allows($user, $module, 'view') && StockAbility::allows($user, $module, 'create'),
            'route' => null,
        ];
        $bankTransfer = static fn(string $kind): array => [
            'module'=>'finance.voucher.transfer.workspace.'.$kind,
            'label'=>'Prepare bank '.$kind.' voucher',
            'permissions'=>['finance bank-'.$kind.' create'],
            'aliases'=>['new bank '.$kind.' voucher','bank '.$kind.' voucher'],
            'open'=>'#openTransferCreate','form'=>'#bankTransferCreateForm',
            'route'=>null,'prepare_only'=>true,
            // JS posts to the server-generated fixed transfer route for this workspace.
            // Human must choose/verify bank/cash accounts, source, method and amount.
            'fields'=>[
                'date'=>$f('Date','date','date',true),
                'reference'=>$f('Reference number','reference'),
                'narration'=>$f('Description / narration','description','textarea',true),
            ],
        ];
        return [
            'create-lead' => [
                'module'=>'crm.lead.index', 'label'=>'Create CRM lead',
                'permissions'=>['create lead'], 'route'=>'crm.lead.store',
                'aliases'=>['new lead','add lead','add customer lead','new customer lead'],
                'open'=>'button[data-target="#modal-tambah"].bm-account-new', 'form'=>'#lead-create-form',
                'fields'=>[
                    'first_name'=>$f('First name','first_name','text',true),
                    'last_name'=>$f('Last name','last_name','text',true),
                    'relation'=>$f('Relation','relate','select'),
                    'father_name'=>$f('Father name','father_name'),
                    'gender'=>$f('Gender','gender','select',true),
                    'type'=>$f('Lead type (Dealer / Sub Dealer / Customer)','type','select',true),
                    'phone'=>$f('First phone number','phone_number','text',true),
                    'mobile'=>$f('Second phone number','mobile_number'),
                    'sector'=>$f('Sector','zone_id','select'),
                    'area'=>$f('Business area','area_id','select',true),
                    'business'=>$f('Business','business'),
                    'designation'=>$f('Designation','designation'),
                    'home_address'=>$f('Home address','home_address','textarea'),
                    'office_address'=>$f('Office address','office_address','textarea'),
                    'source'=>$f('Lead source','crm_source','select',true),
                    'business_type'=>$f('Business type','crm_business_type','select'),
                    'category'=>$f('Customer category','crm_category','select'),
                    'product'=>$f('Interested product / service','crm_product','select'),
                    'campaign'=>$f('Campaign','crm_campaign','select'),
                    'priority'=>$f('Priority','crm_priority','select'),
                    'email'=>$f('Email','email','email'),
                    'whatsapp'=>$f('WhatsApp number','whatsapp_number'),
                    'city'=>$f('City','city'),
                    'expected_value'=>$f('Expected value','crm_expected_value'),
                    'notes'=>$f('Customer notes','customer_notes','textarea'),
                    // Assign To is a multi-select available only to the owner role.
                    // Non-owner assignments are immutable hidden controls; never fill them.
                ],
            ],
            'create-crm-ticket' => [
                'module'=>'crm.tickets.index', 'label'=>'Create CRM ticket',
                'permissions'=>['update lead'], 'route'=>'crm.tickets.store',
                'aliases'=>['new ticket','create ticket','new support ticket'],
                'open'=>'#crm-ticket-new', 'form'=>'#crm-ticket-create form',
                'fields'=>[
                    'employee'=>$f('Assigned employee','assigned_to','select',true),
                    'category'=>$f('Category','category','select',true),
                    'priority'=>$f('Priority','priority','select',true),
                    'due_date'=>$f('Due date','due_date','date'),
                    'subject'=>$f('Subject','subject','text',true),
                    'description'=>$f('Details','description','textarea',true),
                    // The existing lead number must be entered/verified in the editor,
                    // never fabricated from a model's interpretation.
                ],
            ],
            'create-crm-campaign' => [
                'module'=>'crm.campaigns.index', 'label'=>'Prepare CRM campaign configuration',
                'permissions'=>['update setting'], 'route'=>'crm.campaigns.store',
                'guard'=>static fn(User $u,int $p): bool => app(Campaigns::class)->manage($u,$p),
                'open'=>'#campaign-pane button[data-new-kind="campaign"]','form'=>'#crm-campaign-editor form',
                'aliases'=>['new campaign','create campaign','add campaign'],
                'prepare_only'=>true,
                'fields'=>[
                    'campaign_code'=>$f('Existing campaign code','campaign_code','select',true),
                    'name'=>$f('Name','name','text',true),
                    'platform'=>$f('Platform','platform','text',true),
                    'source'=>$f('Source','source','select',true),
                    'manager'=>$f('Manager','manager_id','select'),
                    'start_date'=>$f('Start date','start_date','date',true),
                    'end_date'=>$f('End date','end_date','date'),
                    'audience'=>$f('Audience description','audience','textarea'),
                ],
            ],
            'create-crm-automation-rule' => [
                'module'=>'crm.automation.index','label'=>'Prepare CRM automation rule',
                'permissions'=>['read lead','update setting'],'route'=>'crm.automation.store',
                'guard'=>static fn(User $u,int $p): bool => Automation::manages($u,$p),
                'open'=>'#automation-new','form'=>'#crm-automation-editor form',
                'aliases'=>['new automation rule','create automation rule'],
                'prepare_only'=>true,
                'fields'=>[
                    'name'=>$f('Name','name','text',true),
                    'trigger'=>$f('Trigger','trigger','select',true),
                    'condition'=>$f('Condition','condition','select'),
                    'condition_value'=>$f('Condition value','condition_value','select'),
                    'recipient'=>$f('Recipient','recipient','select',true),
                    'template'=>$f('Internal notification template','template','textarea',true),
                    // Keep disabled by default; the user explicitly reviews activation.
                ],
            ],
            'create-crm-billing-schedule' => [
                'module'=>'crm.billing.index','label'=>'Prepare recurring billing schedule',
                'permissions'=>['read lead','read accounting','update setting','update lead'],
                'guard'=>static fn(User $u,int $p): bool => RecurringBilling::allowed($u,$p,true),
                'route'=>'crm.billing.store','open'=>'#billing-new','form'=>'#crm-billing-editor form',
                'aliases'=>['new billing schedule','create recurring billing'],
                'prepare_only'=>true,
                'fields'=>[
                    'service'=>$f('Service','service','select',true),
                    'frequency'=>$f('Frequency','frequency','select',true),
                    'start_date'=>$f('Start date','start_date','date',true),
                    // Actual agency lead number and fee/status are reviewed/entered manually.
                ],
            ],
            'create-crm-internal-note' => [
                'module'=>'crm.management.index','label'=>'Prepare CRM accountability note',
                'permissions'=>['read lead'],'route'=>'crm.management.note',
                'guard'=>static fn(User $u,int $p): bool => ManagementQuestions::manages($u,$p),
                'open'=>'button[data-target="#qa-note-editor"]','form'=>'#qa-note-editor form',
                'aliases'=>['new accountability note','add internal note'],
                'fields'=>['note'=>$f('Internal note','note','textarea',true)],
                'prepare_only'=>true,
            ],
            'create-booking' => [
                'module'=>'booking.plot.sale','label'=>'Prepare new plot booking / draft booking',
                'permissions'=>['create booking'],'route'=>'bookings.store',
                'open'=>null,'form'=>'#bm-booking-create-form',
                'aliases'=>['new booking','create plot booking','new draft booking'],
                'prepare_only'=>true,
                'fields'=>[
                    'reference'=>$f('Booking reference','reference'),
                    'customer'=>$f('CRM customer (exact loaded label)','customer_id','select',true),
                    'plot_type'=>$f('Plot type','plot_type','select',true),
                    'plot'=>$f('Available plot (exact loaded label)','plot_id','select',true),
                    'details'=>$f('Details','details','textarea'),
                    // Customer/plot search, booking date widget, pricing, custom
                    // fields, dealer agreements and payment schedule remain manual.
                    // Legacy immediate-sale mode may post, so never submit.
                ],
            ],
            'create-booking-proposal' => [
                'module'=>'booking.proposals.index','label'=>'Prepare nonbinding booking proposal',
                'permissions'=>['create booking proposal'],'route'=>'booking.proposals.store',
                'open'=>'button.btn-success.bm-proposal-edit','form'=>'#proposal-editor-modal form[data-editing="0"]',
                'aliases'=>['new proposal','create booking proposal','plot sales proposal'],
                'prepare_only'=>true,
                'fields'=>[
                    'customer'=>$f('Customer (exact displayed label)','customer_id','select',true),
                    'plot'=>$f('Available plot (exact displayed label)','plot_id','select',true),
                    'valid_until'=>$f('Valid until','valid_until','date',true),
                    'terms'=>$f('Proposal terms','proposal_terms','textarea'),
                    // Existing AJAX lookup requires manual search if not preloaded. Pricing,
                    // discounts, generated schedules and transition actions remain manual.
                ],
            ],
            'create-stock-item' => array_merge($stock('items'),[
                'module'=>'stocks.index.items','label'=>'Create stock item / material',
                'aliases'=>['new stock item','add material','add stock item'],
                'open'=>'#stockNewItem','form'=>'#itemForm',
                'fields'=>[
                    'name'=>$f('Item name','name','text',true),
                    'unit'=>$f('Unit','unit','text',true),
                    'default_rate'=>$f('Default rate (PKR)','default_rate'),
                ],
            ]),
            'create-stock-party' => array_merge($stock('parties'),[
                'module'=>'stocks.index.parties','label'=>'Prepare stock supplier / consumer / site',
                'aliases'=>['new stock party','new supplier','add stock supplier','create stock party'],
                'open'=>'#stockNewParty','form'=>'#partyForm','prepare_only'=>true,
                'fields'=>[
                    'name'=>$f('Party name','name','text',true),
                    'type'=>$f('Supplier / Consumer / Site','type','select',true),
                    'mobile'=>$f('Mobile','mobile'),
                    'address'=>$f('Address','address'),
                    // Account mapping is deliberately selected manually in the existing editor.
                ],
            ]),
            'create-stock-entry' => array_merge($stock('entries'),[
                'module'=>'stocks.index.entries','label'=>'Prepare stock purchase entry',
                'aliases'=>['new stock entry','stock purchase entry','new purchase entry'],
                'open'=>'#stockNewEntry','form'=>'#entryForm','prepare_only'=>true,
                'fields'=>[
                    'date'=>$f('Date','date','date',true),
                    'vehicle'=>$f('Vehicle number','vehicle'),
                    'driver'=>$f('Driver','driver'),
                    'party'=>$f('Party / supplier','party_id','select',true),
                    'reason'=>$f('Reason','reason','textarea'),
                    // Actual item line arrays, stock-out mode and authoritative totals remain manual.
                ],
            ]),
            'create-stock-bill' => array_merge($stock('billing'),[
                'module'=>'stocks.index.billing','label'=>'Prepare stock purchase / sale bill',
                'aliases'=>['new stock bill','create stock bill','new purchase bill'],
                'open'=>'#stockNewBill','form'=>'#billForm','prepare_only'=>true,
                'fields'=>[
                    'type'=>$f('Bill type','type','select',true),
                    'date'=>$f('Date','date','date',true),
                    'party'=>$f('Supplier / site','party_id','select',true),
                    'entry_number'=>$f('Existing Stock Entry slip number','entry_no'),
                    'narration'=>$f('Narration','narration','textarea'),
                ],
            ]),
            'create-letter-category' => [
                'module'=>'correspondence.letters.page','label'=>'Create dispatch register letter category',
                'permissions'=>['correspondence category manage'],'route'=>null,
                'guard'=>static fn(User $u,int $p): bool => (bool)config('correspondence.enabled'),
                'open'=>'#letterCategoryAdd','form'=>'#letterCategoryForm',
                'aliases'=>['add letter category','new letter category','new dispatch category'],
                // JS handler POSTs fixed correspondence/letters/categories URL.
                'fields'=>['name'=>$f('Category name','name','text',true)],
            ],
            'create-letter-draft' => [
                'module'=>'correspondence.letters.page','label'=>'Prepare official letter draft',
                'permissions'=>['correspondence letter create'],'route'=>null,
                'guard'=>static fn(User $u,int $p): bool => (bool)config('correspondence.enabled'),
                'open'=>'#letterNew','form'=>'#letterForm',
                'aliases'=>['new letter','draft letter','new dispatch letter'],
                'prepare_only'=>true,
                'fields'=>[
                    'recipient'=>$f('Recipient / company','recipient','text',true),
                    'subject'=>$f('Subject','subject','text',true),
                    'contact'=>$f('Contact','contact'),
                    'manual_number'=>$f('Printed letterhead number','manual_no'),
                    'date'=>$f('Issue date','issue_date','date',true),
                    'category'=>$f('Category','category','select',true),
                    'address'=>$f('Address','address','textarea'),
                    // User must review letterhead profile and rich text body; never issue or dispatch.
                ],
            ],
            'create-bank-deposit'=>$bankTransfer('deposit'),
            'create-bank-withdrawal'=>$bankTransfer('withdrawal'),
            'create-plot-receipt' => [
                'module'=>'finance.voucher.plot-receipt.workspace','label'=>'Prepare plot receive payment voucher (PPR)',
                'permissions'=>['finance plot-receipt create'],'route'=>'booking.customer.deposit',
                'open'=>'#prNewVoucher','form'=>'#prOriginalForm',
                'aliases'=>['new PPR','new plot receipt','plot receive payment voucher'],
                'prepare_only'=>true,
                'fields'=>[
                    'date'=>$f('Date','date','date',true),
                    'reference'=>$f('Reference / slip number','reference','text',true),
                    'narration'=>$f('Description / narration','detail','textarea',true),
                    // AI must not choose verified payment source, account, amount, booking or post.
                ],
            ],
        ];
    }
}
