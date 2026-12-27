<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Assistant\ErpModuleActionRegistry;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class ErpModuleActionAuthorizationTest extends TestCase
{
    public function test_actual_module_read_does_not_imply_create_and_action_is_project_bound(): void
    {
        self::assertSame('sqlite',config('database.default'));
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        Schema::create('projects',fn(Blueprint $t)=>[$t->id(),$t->string('project'),$t->boolean('is_active'),$t->softDeletes()]);
        Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');$t->string('email');$t->unsignedBigInteger('project_id');$t->integer('status_id');$t->timestamps();$t->softDeletes();});
        Schema::create('roles',fn(Blueprint $t)=>[$t->id(),$t->string('name'),$t->string('guard_name')]);
        Schema::create('model_has_roles',fn(Blueprint $t)=>[$t->unsignedBigInteger('role_id'),$t->string('model_type'),$t->unsignedBigInteger('model_id')]);
        Schema::create('permissions',fn(Blueprint $t)=>[$t->id(),$t->string('name'),$t->string('guard_name')]);
        Schema::create('model_has_permissions',fn(Blueprint $t)=>[$t->unsignedBigInteger('permission_id'),$t->string('model_type'),$t->unsignedBigInteger('model_id')]);
        Schema::create('role_has_permissions',fn(Blueprint $t)=>[$t->unsignedBigInteger('permission_id'),$t->unsignedBigInteger('role_id')]);
        DB::table('projects')->insert([
            ['id'=>1,'project'=>'Fixture A','is_active'=>1],['id'=>2,'project'=>'Fixture B','is_active'=>1],
        ]);
        DB::table('users')->insert([
            ['id'=>1,'name'=>'Creator','email'=>'creator@example.test','project_id'=>1,'status_id'=>1],
            ['id'=>2,'name'=>'Reader','email'=>'reader@example.test','project_id'=>1,'status_id'=>1],
        ]);
        $creator=User::findOrFail(1);$reader=User::findOrFail(2);
        $gate=new \Illuminate\Auth\Access\Gate($this->app,fn()=>$creator);
        $gate->before(fn($actor,$ability)=>$ability==='read project'||($actor->id===1&&$ability==='create project'));
        $this->app->instance(\Illuminate\Contracts\Auth\Access\Gate::class,$gate);
        Gate::clearResolvedInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
        request()->cookies->set('selected_action','1');
        $registry=app(ErpModuleActionRegistry::class);
        $this->assertSame('create-project',$registry->matchDirect('Add project'));
        foreach (['I want to add a new plot.','Please create a plot','Mujhy aik naya plot add karo'] as $message) {
            $this->assertSame('create-plot',$registry->matchDirect($message),$message);
        }
        foreach (['Do not add a new plot','Add a new plot with number A-12','Add plot then save','Should I add or edit a plot?','add plot and create booking'] as $message) {
            $this->assertNull($registry->matchDirect($message),$message);
        }
        $labels=$registry->modelLabels();
        $this->assertArrayNotHasKey('url',$labels['create-project']);
        $this->assertArrayNotHasKey('adapter',$labels['create-project']);
        $this->assertArrayNotHasKey('route',$labels['create-project']);
        $this->assertSame('Project Name',$labels['create-project']['fields']['name']['label']);
        $plan=$registry->resolve($creator,1,'create-project',['name'=>'QA New','address'=>'Local test']);
        $this->assertSame('/admin/project',$plan['url']);
        $this->assertSame('#projectForm',$plan['adapter']['form']);
        $this->assertTrue($plan['ready']);
        $this->assertDatabaseCount('projects',2);
        foreach ([[$reader,1,'permission'],[$creator,2,'project']] as [$actor,$project,$text]) {
            try {
                $registry->resolve($actor,$project,'create-project',['name'=>'Not allowed']);
                $this->fail('Denied form must not return an actionable plan.');
            } catch(HttpExceptionInterface $e) {
                $this->assertSame(403,$e->getStatusCode());
                $this->assertStringContainsString($text,$e->getMessage());
            }
        }
        $this->assertDatabaseCount('projects',2);
    }
}
