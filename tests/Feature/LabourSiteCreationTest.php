<?php

namespace Tests\Feature;

use App\Http\Controllers\LabourController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class LabourSiteCreationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('sqlite', DB::getDefaultConnection());
        self::assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('projects', fn(Blueprint $t) => $t->id());
        DB::table('projects')->insert([['id'=>1],['id'=>2]]);
        foreach (['head_accountings','subhead_accountings'] as $table) {
            Schema::create($table, function(Blueprint $t) {
                $t->id(); $t->string('name'); $t->boolean('is_active')->default(true);
            });
            DB::table($table)->insert(['id'=>1,'name'=>'Active']);
        }
        Schema::create('project_head_subheads', function(Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('head_accounting_id');
            $t->unsignedBigInteger('subhead_accounting_id'); $t->softDeletes();
        });
        DB::table('project_head_subheads')->insert(['id'=>10,'project_id'=>1,'head_accounting_id'=>1,'subhead_accounting_id'=>1]);
        Schema::create('ledger_voucher_counters', function (Blueprint $t) {
            $t->unsignedBigInteger('project_id'); $t->string('voucher_type',16); $t->unsignedBigInteger('last_number')->default(0);
            $t->timestamps(); $t->primary(['project_id','voucher_type']);
        });
        Schema::create('sites', function(Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('project_id');
            $t->unsignedBigInteger('head_accounting_id'); $t->unsignedBigInteger('subhead_accounting_id');
            $t->foreign('subhead_accounting_id')->references('id')->on('subhead_accountings');
            $t->unsignedBigInteger('project_head_subhead_id'); $t->string('site_name'); $t->string('site_address');
            $t->string('site_code')->unique(); $t->boolean('is_active')->default(true); $t->timestamps();
        });
    }

    private function save(array $overrides = [], int $project=1)
    {
        $request=Request::create('/admin/labours/sitestore','POST',array_merge([
            'site_name'=>'Qa Site','site_address'=>'Street, City','accounts_id'=>1,'subaccounts_id'=>1,
        ],$overrides),['selected_action'=>(string)$project]);
        $this->app->instance('request',$request);
        return app(LabourController::class)->siteStore($request);
    }

    public function test_new_site_persists_master_and_project_account_mapping_and_generated_code(): void
    {
        $response=$this->save();
        $this->assertSame(200,$response->getStatusCode());
        $this->assertStringContainsString('Qa Site',$response->getData(true)['view']);
        $this->assertDatabaseHas('sites',['id'=>1,'project_id'=>1,'subhead_accounting_id'=>1,
            'project_head_subhead_id'=>10,'site_code'=>'SITE-1-000001','is_active'=>1]);
    }

    public function test_site_serial_starts_at_one_in_each_project(): void
    {
        DB::table('project_head_subheads')->insert(['id'=>20,'project_id'=>2,'head_accounting_id'=>1,'subhead_accounting_id'=>1]);
        $this->save();
        $this->save(['site_name'=>'Other project site'],2);
        $this->save(['site_name'=>'Second site'],1);
        $this->assertDatabaseHas('sites',['id'=>2,'project_id'=>2,'site_code'=>'SITE-2-000001']);
        $this->assertDatabaseHas('sites',['id'=>3,'project_id'=>1,'site_code'=>'SITE-1-000002']);
    }

    public function test_invalid_mapping_and_oversize_address_fail_validation_before_write(): void
    {
        foreach ([[$this->save(...),['site_address'=>str_repeat('x',256)],1,'site_address'],
                  [$this->save(...),[],2,'subaccounts_id']] as [$save,$data,$project,$field]) {
            try {
                $save($data,$project);
                $this->fail('Invalid site saved.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($field,$e->errors());
            }
        }
        $this->assertDatabaseCount('sites',0);
    }
}
