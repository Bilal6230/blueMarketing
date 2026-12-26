<?php

namespace App\Services\Assistant;

use App\Models\User;
use App\Support\PlotClassification;

/**
 * Static create-form adapters for the real definition/master-data UI.
 * No URLs, hidden inputs, credentials, identities, or selectors are accepted
 * from the language model. In particular employee login linkage, dealer CRM
 * and accounting mapping, and site accounts use real visible option labels;
 * unavailable or ambiguous options must be chosen by the operator.
 */
final class DefinitionActionCatalog
{
    public static function entries(): array
    {
        $field = static fn (string $label, string $name, string $type = 'text', bool $required = false): array =>
            ['label'=>$label, 'name'=>$name, 'type'=>$type, 'required'=>$required];

        $actions = [
            'create-project' => [
                'module'=>'project.index', 'label'=>'Create Project', 'aliases'=>['add project','new project','define project'],
                'permissions'=>['create project'], 'open'=>'#projectAdd', 'form'=>'#projectForm', 'route'=>'project.store',
                'fields'=>[
                    'name'=>$field('Project Name','project','text',true),
                    'address'=>$field('Address','address','text',true),
                    'location'=>$field('Location / Details','location'),
                    'opening_date'=>$field('Opening Date','opening_date','date'),
                    'closing_date'=>$field('Closing Date','closing_date','date'),
                    'corner_charge_percent'=>$field('Corner Charge (%)','corner_charge_percent','number'),
                    'facing_charge_percent'=>$field('Facing Charge (%)','facing_charge_percent','number'),
                    'status'=>$field('Status','is_active','select'),
                ],
            ],
            'create-sector' => [
                'module'=>'project.zone.index', 'label'=>'Create Sector', 'aliases'=>['add sector','new sector','add zone','create zone'],
                'permissions'=>['create sector'], 'open'=>'#sectorAdd', 'form'=>'#sectorForm', 'route'=>'project.zone.store',
                'fields'=>[
                    'name'=>$field('Sector Name','zone_name','text',true),
                    'status'=>$field('Status','is_active','select'),
                ],
            ],
            'create-area' => [
                'module'=>'area.index', 'label'=>'Create Area', 'aliases'=>['add area','new area'],
                'permissions'=>['create area'], 'open'=>'#areaAdd', 'form'=>'#areaForm', 'route'=>'area.store',
                'fields'=>[
                    'name'=>$field('Area Name','name','text',true),
                    'status'=>$field('Status','is_active','select'),
                ],
            ],
            'create-plot' => [
                'module'=>'project.plot.index', 'label'=>'Create Plot', 'aliases'=>['add plot','new plot','register plot'],
                'permissions'=>['create plot'], 'open'=>'a.btn-add-plot[data-target="#modal-tambah"]',
                'form'=>'#modal-tambah form', 'route'=>'project.plot.store',
                // The form's hidden selected project is deliberately not accepted.
                // Sector/Block controls exist only if enabled in project settings.
                'fields'=>[
                    'plot_type'=>$field('Plot Type','type','select'),
                    'plot_number'=>$field('Plot Number','name','text',true),
                    'size'=>$field('Plot Size','size','number',true),
                    'unit'=>$field('Size Unit','unit','select'),
                    'rate'=>$field('Rate per Unit','amount','number'),
                    'corner'=>$field('Corner','is_corner','select'),
                    'sector'=>$field('Sector (Optional)','sector_id','select'),
                    'block'=>$field('Block Name (Optional)','block_id','select'),
                    'road_size'=>$field('Road Size','road_id','select'),
                    'front_facing'=>$field('Front Facing','facing_id','select'),
                    'description'=>$field('Description / Notes','description','textarea'),
                    'status'=>$field('Status','is_active','select'),
                ],
            ],
            'create-block' => [
                'module'=>'project.plot.index', 'label'=>'Create Plot Block', 'aliases'=>['add block','new block','create block'],
                'permissions'=>['create plot'],
                'guard'=>static fn (User $actor,int $project): bool => PlotClassification::flags($project)['block'],
                'open'=>'button.bm-manage-plot-blocks','form'=>'#bm-plot-block-form','route'=>'project.plot.blocks.store',
                'fields'=>[
                    'name'=>$field('Block Name','name','text',true),
                    'status'=>$field('Status','is_active','select'),
                ],
            ],
            'create-employee' => [
                'module'=>'staff.index', 'label'=>'Create Employee Profile', 'aliases'=>['add employee','new employee','add staff','register employee'],
                'permissions'=>['create employee'], 'open'=>'#staff-add', 'form'=>'#staff-form', 'route'=>'staff.save',
                // New profile requires an eligible existing login, populating the
                // readonly name through existing UI; no username/password/role grant.
                'fields'=>[
                    'login_user'=>$field('Login User','user_id','select',true),
                    'joining_date'=>$field('Joining Date','joining_date','date'),
                    'department'=>$field('Department','department_definition_id','select'),
                    'designation'=>$field('Designation','designation_definition_id','select'),
                    'category'=>$field('Category','employee_category_definition_id','select'),
                    'status'=>$field('Status','is_active','select'),
                    'save_employment_terms'=>$field('Save effective-dated employment terms','save_employment_terms','checkbox'),
                    'effective_from'=>$field('Effective From','effective_from','date'),
                    'basic_salary'=>$field('Basic Monthly Salary','basic_salary','number'),
                    'payment_method'=>$field('Payment Method','payment_method','select'),
                    'salary_status'=>$field('Salary Status','salary_status','select'),
                    'break_minutes'=>$field('Break Minutes','break_minutes','number'),
                    'daily_hours'=>$field('Daily Hours','daily_hours','number'),
                    'working_days_per_week'=>$field('Days / Week','working_days_per_week','number'),
                ],
            ],
            'create-labour' => [
                'module'=>'labours.index.addLabour', 'label'=>'Create Labour', 'aliases'=>['add labour','new labour','add worker','create worker'],
                'permissions'=>['create labour'], 'open'=>'button.blue-definition-add[data-definition-modal="#new-labour-modal"]',
                'form'=>'#addLabourForm', 'route'=>'labours.store', 'prepare_only'=>true,
                // CNIC is required by the real form but can only be entered in
                // the existing browser UI. Do not send worker identity numbers
                // to the assistant provider through this adapter.
                'fields'=>[
                    'name'=>$field('Name','name','text',true),
                    'father_name'=>$field('Father Name','father_name','text',true),
                    'designation'=>$field('Designation','role'),
                    'daily_wage'=>$field('Rate (per 8 hours)','daily_wage','number',true),
                    'site'=>$field('Project Site','site_id','select',true),
                ],
            ],
            'create-site' => [
                'module'=>'labours.index.sites', 'label'=>'Create Site', 'aliases'=>['add site','new site','add labour site'],
                'permissions'=>['create labour'], 'open'=>'button.blue-definition-add[data-definition-modal="#new-site-modal"]',
                'form'=>'#new-site-modal form.addSiteForm', 'route'=>'labours.sitestore', 'prepare_only'=>true,
                'fields'=>[
                    // Populate parent before child; the real UI owns the
                    // dependent list query and selected-project validation.
                    'head_account'=>$field('Head Accounts','accounts_id','select',true),
                    'subhead_account'=>$field('Sub Head Accounts','subaccounts_id','select',true),
                    'name'=>$field('Site Name','site_name','text',true),
                    'address'=>$field('Address','site_address','text',true),
                ],
            ],
            'create-contractor' => [
                'module'=>'labours.index.contractorTab', 'label'=>'Create Contractor', 'aliases'=>['add contractor','new contractor'],
                'permissions'=>['create labour'], 'open'=>'#addContractor', 'form'=>'#contractorForm',
                // JS-only: openContractor(null) resets the record; submit handler
                // calls the fixed contractors.store route, never a model URL.
                // An existing ledger link is a sensitive financial association;
                // prepare only and require review using the existing Save control.
                'route'=>null, 'prepare_only'=>true,
                'fields'=>[
                    'code'=>$field('Code','code','text',true),
                    'name'=>$field('Name','name','text',true),
                    'phone'=>$field('Phone','phone'),
                    'ledger_account'=>$field('Ledger account','project_head_subhead_id','select',true),
                    'address'=>$field('Address','address','textarea'),
                ],
            ],
            'create-main-account' => [
                'module'=>'accounting.head_index', 'label'=>'Create Main Account', 'aliases'=>['add main account','new head account','create head account'],
                'permissions'=>['create accounting'], 'open'=>'.bm-modern-accounts[data-account-kind="head"] button.bm-account-new',
                'form'=>'#bmAccountCreateModal form', 'route'=>'accounting.head_store', 'prepare_only'=>true,
                'fields'=>[
                    'name'=>$field('Head Account Name','name','text',true),
                    'account_type'=>$field('Type','acct_type','select'),
                    'status'=>$field('Status','is_active','select'),
                ],
            ],
            'create-party-account' => [
                'module'=>'accounting.subhead_index', 'label'=>'Create Party Account', 'aliases'=>['add party account','new party account','create subhead account'],
                'permissions'=>['create accounting'], 'open'=>'.bm-modern-accounts[data-account-kind="subhead"] button.bm-account-new',
                'form'=>'#bmAccountCreateModal form', 'route'=>'accounting.subhead_store', 'prepare_only'=>true,
                'fields'=>[
                    'name'=>$field('Party Account Name','name','text',true),
                    'urdu_name'=>$field('Party Account Name (Urdu)','urdu_name'),
                    'status'=>$field('Status','is_active','select'),
                    'phone'=>$field('Phone Number (optional)','phone'),
                    'head_account'=>$field('Head Account (optional)','head_accounting_id','select'),
                ],
            ],
            'create-joint-account' => [
                'module'=>'accounting.category_index', 'label'=>'Create Joint Account', 'aliases'=>['add joint account','new joint account','join accounts'],
                'permissions'=>['create accounting'], 'open'=>'.bm-modern-accounts[data-account-kind="joint"] button.bm-account-new',
                'form'=>'#bmAccountCreateModal form', 'route'=>'accounting.category_store', 'prepare_only'=>true,
                'fields'=>[
                    'head_account'=>$field('Head Accounts','accounts_id','select',true),
                    'party_account'=>$field('Sub Head Accounts','subaccounts_id','select',true),
                ],
            ],
            'create-account-group' => [
                'module'=>'accounting.groups', 'label'=>'Create Account Group', 'aliases'=>['add account group','new account group'],
                'permissions'=>['create accounting'],
                'guard'=>static fn (User $actor,int $project): bool => \Illuminate\Support\Facades\Schema::hasTable('account_groups')
                    && \Illuminate\Support\Facades\Schema::hasTable('project_head_account_groups')
                    && \Illuminate\Support\Facades\Schema::hasTable('account_group_audits'),
                'open'=>null, 'form'=>'.card.card-primary > form', 'route'=>'accounting.group_store', 'prepare_only'=>true,
                'fields'=>[
                    'code'=>$field('Code','code','text',true),
                    'name'=>$field('Name','name','text',true),
                    'parent_group'=>$field('Parent group','parent_id','select'),
                    'description'=>$field('Description','description'),
                ],
            ],
            'create-account-type' => [
                'module'=>'accounting.head_index', 'label'=>'Create Project Account Type', 'aliases'=>['add account type','new account type','create account type'],
                'permissions'=>['create accounting'], 'open'=>'#bm-manage-account-types', 'form'=>'#bm-type-form',
                // JS-only: opening clears the current hidden type ID and
                // the existing submit handler chooses accounting.types.store.
                // Editing shared/global types remains manual and is not exposed.
                'route'=>null, 'prepare_only'=>true,
                'fields'=>[
                    'name'=>$field('Type Name','name','text',true),
                    'status'=>$field('Status','status','select'),
                ],
            ],
            'create-dealer' => [
                'module'=>'dealers.index', 'label'=>'Create Dealer', 'aliases'=>['add dealer','new dealer','register dealer'],
                'permissions'=>['read dealer','create dealer','dealer link'],
                'open'=>'button[data-target="#dealer-add"]', 'form'=>'#dealer-add form.dealer-form', 'route'=>'dealers.store', 'prepare_only'=>true,
                // The CRM/account options load through the existing page's
                // authorised TomSelect search. Manual choices are required if
                // an exact eligible displayed option isn't already available.
                'fields'=>[
                    'name'=>$field('Dealer Name','name','text',true),
                    'agency'=>$field('Agency Name','agency_name'),
                    'phone'=>$field('Phone Number','phone','text',true),
                    'whatsapp'=>$field('WhatsApp Number','whatsapp'),
                    'address'=>$field('Address','address','textarea'),
                    'remarks'=>$field('Remarks','remarks','textarea'),
                    'account_mode'=>$field('Permanent Account','account_mode','select'),
                    'existing_account'=>$field('Existing Account','account_id','select'),
                    'crm_account'=>$field('CRM Account','lead_id','select',true),
                ],
            ],
        ];

        foreach (['department'=>'Department','designation'=>'Designation','category'=>'Employee Category'] as $kind=>$title) {
            $actions['create-'.$kind] = [
                'module'=>'employee-definitions.index','label'=>'Create '.$title,
                'aliases'=>['add '.strtolower($title),'new '.strtolower($title)],
                // Match the exact existing route middleware and button @canany.
                'permissions'=>[],
                'guard'=>static fn (User $actor,int $project): bool => $actor->canAny(['create user','create employee']),
                'open'=>'button.definition-add[data-kind="'.$kind.'"]', 'form'=>'#definitionEditorForm',
                // The actual openDefinition click handler assigns this route
                // plus hidden definition kind; neither may be provided by AI.
                'route'=>'employee-definitions.store',
                'fields'=>['name'=>$field($title.' Name','name','text',true)],
            ];
        }
        return $actions;
    }
}
