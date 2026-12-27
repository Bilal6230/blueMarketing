<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Assistant\DefinitionActionCatalog;
use Illuminate\Support\Facades\{Route,Schema,DB};
use Illuminate\Database\Schema\Blueprint;
use Mockery;
use Tests\TestCase;

/** The AI adapter contract must agree with the actual authorized page/form, never invented DOM controls. */
final class DefinitionActionCatalogTest extends TestCase
{
    private function source(string $view): string
    {
        return file_get_contents(resource_path('views/admin/'.$view.'.blade.php'));
    }

    private function form(string $source,string $marker): string
    {
        $start=strpos($source,$marker);
        self::assertNotFalse($start,'Form marker missing: '.$marker);
        // For form ID markers, rewind to the opening tag. For a modal marker,
        // the caller supplies the source beginning at the desired actual form.
        $formStart=strrpos(substr($source,0,$start+1),'<form');
        if ($formStart===false || strpos($source,'>', $formStart)<$start) {
            $formStart=strpos($source,'<form',$start);
        }
        self::assertNotFalse($formStart,'Create form missing: '.$marker);
        $end=strpos($source,'</form>',$formStart);
        self::assertNotFalse($end);
        return substr($source,$formStart,$end+7-$formStart);
    }

    public function test_create_routes_exist_and_enforce_actual_create_permissions(): void
    {
        $entries=DefinitionActionCatalog::entries();
        self::assertCount(18,$entries);
        foreach($entries as $key=>$action) {
            self::assertStringStartsWith('create-',$key);
            $realRoute=$action['route']??match($key){
                'create-contractor'=>'contractors.store',
                'create-account-type'=>'accounting.types.store',
            };
            if(!$action['route']) self::assertTrue($action['prepare_only'],$key.' JS-only form must stay manual');
            $route=Route::getRoutes()->getByName($realRoute);
            self::assertNotNull($route,$key);
            self::assertSame(['POST'],$route->methods(),$key.' must not point to a delete/update/read action');
            $middleware=implode('|',$route->gatherMiddleware());
            foreach($action['permissions'] as $permission) self::assertStringContainsString($permission,$middleware,$key);
            self::assertFalse(in_array('password',array_column($action['fields'],'name'),true));
            self::assertFalse(in_array('role',array_column($action['fields'],'name'),true)&&$key==='create-employee');
            self::assertFalse(in_array('project_id',array_column($action['fields'],'name'),true));
            self::assertFalse(in_array('_method',array_column($action['fields'],'name'),true));
            self::assertFalse(in_array('id',array_column($action['fields'],'name'),true));
        }
        self::assertSame(['read dealer','create dealer','dealer link'],$entries['create-dealer']['permissions']);
        self::assertStringContainsString('permission:create user|create employee',
            implode('|',Route::getRoutes()->getByName('employee-definitions.store')->gatherMiddleware()));
        self::assertArrayNotHasKey('create-user',$entries,'Credential/grant mutations remain in the manual interface');
        self::assertArrayNotHasKey('create-role',$entries,'Role/grant mutations remain in the manual interface');
    }

    public function test_real_create_form_openers_fields_and_target_survive_contract(): void
    {
        $entries=DefinitionActionCatalog::entries();
        $cases=[
            'create-project'=>['projects/index','id="projectAdd"','id="projectForm"'],
            'create-sector'=>['zone/index','id="sectorAdd"','id="sectorForm"'],
            'create-area'=>['area/index','id="areaAdd"','id="areaForm"'],
            'create-plot'=>['plots/index','btn-add-plot" data-toggle="modal" data-target="#modal-tambah"','id="modal-tambah"'],
            'create-block'=>['plots/block-manager',null,'id="bm-plot-block-form"'],
            'create-employee'=>['employees/staff-directory','id="staff-add"','id="staff-form"'],
            'create-labour'=>['labours/index','data-definition-modal="#new-labour-modal"','id="addLabourForm"'],
            'create-site'=>['labours/index','data-definition-modal="#new-site-modal"','id="new-site-modal" aria-hidden="true"'],
        ];
        foreach($cases as $key=>[$view,$opener,$marker]) {
            $source=$this->source($view);
            if($opener) self::assertStringContainsString($opener,$source,$key);
            $form=$this->form($source,$marker);
            if($key==='create-plot') $form.=$this->source('plots/classification-fields');
            self::assertStringContainsString("route('".$entries[$key]['route']."')",$form,$key);
            foreach($entries[$key]['fields'] as $field) {
                self::assertMatchesRegularExpression('/<(?:input|select|textarea)\b[^>]*\bname="'.preg_quote($field['name'],'/').'"/s',$form,$key.' '.$field['name']);
                // No field adapter may point to a hidden or credential field.
                self::assertDoesNotMatchRegularExpression('/<input\b(?=[^>]*\btype="(?:hidden|password|file)")(?=[^>]*\bname="'.preg_quote($field['name'],'/').'")[^>]*>/s',$form);
            }
        }
        self::assertStringContainsString('button type="button" class="btn btn-sm btn-outline-primary bm-manage-plot-blocks"',$this->source('plots/index'));
        self::assertStringContainsString("$('#staff-add').on('click',function(){openFreshForm(null,this);})",$this->source('employees/staff-directory'));
        $staff=$this->source('employees/staff-directory');
        self::assertStringContainsString(".prop('required',!item)",$staff);
        self::assertStringContainsString('Select an existing login user',$staff);
        self::assertArrayNotHasKey('cnic',$entries['create-labour']['fields']);
        self::assertStringContainsString('name="cnic"',$this->form($this->source('labours/index'),'id="addLabourForm"'));
    }

    public function test_feature_guards_fail_closed_without_required_project_configuration(): void
    {
        self::assertSame('sqlite',config('database.default'));
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        $entries=DefinitionActionCatalog::entries();
        $actor=new User();
        self::assertFalse($entries['create-block']['guard']($actor,1));
        self::assertFalse($entries['create-account-group']['guard']($actor,1));
        Schema::create('projects',fn(Blueprint $t)=>[$t->id(),$t->boolean('plot_sector_enabled'),$t->boolean('plot_block_enabled')]);
        Schema::create('plots',fn(Blueprint $t)=>[$t->id(),$t->unsignedBigInteger('sector_id')->nullable(),$t->unsignedBigInteger('block_id')->nullable()]);
        Schema::create('blocks',fn(Blueprint $t)=>$t->id());
        DB::table('projects')->insert([
            ['id'=>1,'plot_sector_enabled'=>1,'plot_block_enabled'=>1],
            ['id'=>2,'plot_sector_enabled'=>1,'plot_block_enabled'=>0],
        ]);
        self::assertTrue($entries['create-block']['guard']($actor,1));
        self::assertFalse($entries['create-block']['guard']($actor,2));
        foreach(['account_groups','project_head_account_groups','account_group_audits'] as $table)
            Schema::create($table,fn(Blueprint $t)=>$t->id());
        self::assertTrue($entries['create-account-group']['guard']($actor,1));
    }

    public function test_finance_definition_forms_prepare_only_and_keep_existing_review(): void
    {
        $entries=DefinitionActionCatalog::entries();
        foreach([
            'create-main-account'=>['head_accounts','head'],
            'create-party-account'=>['child_accounts','subhead'],
            'create-joint-account'=>['category_index','joint'],
        ] as $key=>[$view,$kind]) {
            $action=$entries[$key];
            $source=$this->source('finance/accounting/'.$view);
            self::assertStringContainsString('data-account-kind="'.$kind.'"',$source);
            self::assertSame('.bm-modern-accounts[data-account-kind="'.$kind.'"] button.bm-account-new',$action['open']);
            self::assertTrue($action['prepare_only']);
            $form=$this->form($source,"route('".$action['route']."')");
            foreach($action['fields'] as $field)
                self::assertMatchesRegularExpression('/<(?:input|select|textarea)\b[^>]*\bname="'.preg_quote($field['name'],'/').'"/s',$form);
        }
        $directory=file_get_contents(public_path('js/modern-account-directory.js'));
        self::assertStringContainsString("id:'bmAccountCreateModal'",$directory);
        self::assertStringContainsString("$"."form.appendTo($"."modalBody)",$directory);
        self::assertStringContainsString('bm-account-create-modal form',$directory);

        $groups=$this->source('finance/accounting/account_groups');
        $group=$this->form($groups,"route('accounting.group_store')");
        self::assertTrue($entries['create-account-group']['prepare_only']);
        self::assertStringContainsString('<div class="card card-primary">',$groups);
        foreach($entries['create-account-group']['fields'] as $field)
            self::assertMatchesRegularExpression('/<(?:input|select|textarea)\b[^>]*\bname="'.preg_quote($field['name'],'/').'"/s',$group);

        $types=$this->source('finance/accounting/head_accounts');
        self::assertTrue($entries['create-account-type']['prepare_only']);
        self::assertStringContainsString('id="bm-manage-account-types"',$types);
        self::assertStringContainsString("createUrl=@json(route('accounting.types.store'))",$types);
        self::assertStringContainsString("method:id?'PUT':'POST'",$types);
        $typeForm=$this->form($types,'id="bm-type-form"');
        foreach($entries['create-account-type']['fields'] as $field)
            self::assertMatchesRegularExpression('/<(?:input|select|textarea)\b[^>]*\bname="'.preg_quote($field['name'],'/').'"/s',$typeForm);

        $contractors=$this->source('labours/index');
        self::assertTrue($entries['create-contractor']['prepare_only']);
        self::assertSame('labours.index.contractorTab',$entries['create-contractor']['module']);
        self::assertStringContainsString('id="addContractor"',$contractors);
        self::assertStringContainsString("$('#addContractor').on('click',()=>openContractor(null))",$contractors);
        self::assertStringContainsString("route('contractors.store')",$contractors);
        $contractorForm=$this->form($contractors,'id="contractorForm"');
        foreach($entries['create-contractor']['fields'] as $field)
            self::assertMatchesRegularExpression('/<(?:input|select|textarea)\b[^>]*\bname="'.preg_quote($field['name'],'/').'"/s',$contractorForm);
    }

    public function test_employee_definition_variants_and_dealer_modal_use_fixed_existing_controls(): void
    {
        $entries=DefinitionActionCatalog::entries();
        $definition=$this->source('employees/definitions');
        $form=$this->form($definition,'id="definitionEditorForm"');
        self::assertStringContainsString("createUrl=@json(route('employee-definitions.store'))",$definition);
        self::assertStringContainsString("$('#definition-kind').val(item?.kind||'')",$definition);
        self::assertStringContainsString('data-kind="{{ $kind }}"',$definition);
        self::assertStringContainsString("@canany(['create user','create employee'])",$definition);
        foreach(['department','designation','category'] as $kind) {
            $action=$entries['create-'.$kind];
            self::assertSame('button.definition-add[data-kind="'.$kind.'"]',$action['open']);
            self::assertSame(['name'],array_keys($action['fields']));
            self::assertStringContainsString('name="name" required',$form);
            $actor=Mockery::mock(User::class);
            $actor->shouldReceive('canAny')->once()->with(['create user','create employee'])->andReturn(true);
            self::assertTrue($action['guard']($actor,1));
            $blocked=Mockery::mock(User::class);
            $blocked->shouldReceive('canAny')->once()->with(['create user','create employee'])->andReturn(false);
            self::assertFalse($action['guard']($blocked,1));
        }

        $dealerPage=$this->source('dealers/index');
        self::assertStringContainsString('data-target="#dealer-add"',$dealerPage);
        self::assertStringContainsString("'modalId'=>'dealer-add'",$dealerPage);
        // Render the actual dealer form partial, expanding the Blade foreach fields.
        $dealerForm=view('admin.dealers.form',['dealer'=>null,'modalId'=>'dealer-add'])->render();
        self::assertStringContainsString('id="dealer-add"',$dealerForm);
        self::assertStringContainsString('action="'.route('dealers.store').'"',$dealerForm);
        foreach($entries['create-dealer']['fields'] as $field) {
            self::assertMatchesRegularExpression('/<(?:input|select|textarea)\b[^>]*\bname="'.preg_quote($field['name'],'/').'"/s',$dealerForm);
        }
        self::assertStringContainsString('data-dealer-options="crm" required',$dealerForm);
    }
}
