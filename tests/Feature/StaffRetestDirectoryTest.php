<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class StaffRetestDirectoryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('permissions',function(Blueprint $t){$t->id();$t->string('name');$t->string('guard_name');});
        Schema::create('projects',fn(Blueprint $t)=>$t->id());
        DB::table('projects')->insert([['id'=>9],['id'=>10]]);
        Schema::create('users',function(Blueprint $t){
            $t->id();$t->string('name');$t->unsignedBigInteger('project_id');$t->boolean('status_id');$t->softDeletes();
        });
        Schema::create('employee_profiles',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('project_id');$t->unsignedBigInteger('user_id')->nullable();
            $t->string('employee_code');$t->string('name');$t->boolean('is_active')->default(true);
            foreach(['phone','email','cnic','address','emergency_contact','joining_date','department_definition_id','designation_definition_id','employee_category_definition_id'] as $field)$t->string($field)->nullable();
            $t->timestamps();
        });
        Schema::create('employee_definitions',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('project_id');$t->string('kind');$t->string('name');$t->boolean('is_active');
        });
        Schema::create('employee_employment_revisions',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('employee_profile_id');$t->date('effective_from');
        });
        Schema::create('employee_profile_audits',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('project_id');$t->unsignedBigInteger('employee_profile_id');
            $t->text('old_values')->nullable();$t->text('new_values');$t->string('reason');$t->unsignedBigInteger('actor_id');$t->timestamp('created_at');
        });
        DB::table('users')->insert([
            ['id'=>1,'name'=>'Other project login','project_id'=>9,'status_id'=>1],
            ['id'=>2,'name'=>'Inactive login','project_id'=>10,'status_id'=>0],
            ['id'=>3,'name'=>'Already linked','project_id'=>10,'status_id'=>1],
            ['id'=>4,'name'=>'Foreign-linked login','project_id'=>10,'status_id'=>1],
        ]);
        DB::table('employee_profiles')->insert([
            ['project_id'=>10,'user_id'=>3,'employee_code'=>'STF-0001','name'=>'Existing'],
            ['project_id'=>9,'user_id'=>4,'employee_code'=>'STF-0004','name'=>'Foreign existing'],
        ]);
        $actor=new User();$actor->id=7;$actor->project_id=9;
        $actor->setRelation('roles',collect([new Role(['name'=>'superadmin','guard_name'=>'web'])]));
        $this->actingAs($actor)->withoutMiddleware()->withCredentials()->withUnencryptedCookie('selected_action','10');
    }

    public function test_fresh_staff_editor_lists_new_active_unlinked_project_user_and_saves_project_local_code():void
    {
        // Simulate an open staff directory before a new login exists.
        $url=route('staff.index',['directory_rows'=>1]);
        $this->getJson($url)->assertOk()->assertJsonPath('projectId',10)->assertJsonCount(0,'availableUsers');
        DB::table('users')->insert(['id'=>5,'name'=>'New QA Lead Officer','project_id'=>10,'status_id'=>1]);
        DB::table('users')->insert(['id'=>6,'name'=>'Archived user','project_id'=>10,'status_id'=>1,'deleted_at'=>now()]);
        $this->getJson($url)->assertOk()->assertJsonCount(1,'availableUsers')
            ->assertJsonPath('availableUsers.0.id',5)->assertJsonPath('availableUsers.0.name','New QA Lead Officer');
        $this->postJson(route('staff.save'),['user_id'=>5,'is_active'=>1,'name'=>'Client spoof'])
            ->assertOk()->assertJsonPath('success',true);
        $this->assertDatabaseHas('employee_profiles',['project_id'=>10,'user_id'=>5,'employee_code'=>'STF-0002','name'=>'New QA Lead Officer']);
        $this->getJson($url)->assertOk()->assertJsonCount(0,'availableUsers');
        $this->postJson(route('staff.save'),['user_id'=>1,'is_active'=>1])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->postJson(route('staff.save'),['user_id'=>4,'is_active'=>1])->assertUnprocessable()->assertJsonValidationErrors('user_id');
        $this->assertDatabaseHas('employee_profiles',['project_id'=>9,'user_id'=>4,'employee_code'=>'STF-0004']);
        $this->assertDatabaseCount('employee_profile_audits',1);
    }
}
