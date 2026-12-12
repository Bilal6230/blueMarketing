<?php
namespace Tests\Feature;

use App\Http\Controllers\StaffDirectoryController;
use App\Models\EmployeeProfile;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class StaffLoginLinkTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite',config('database.default'));
        $this->assertSame(':memory:',DB::connection()->getDatabaseName());
        Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');$t->unsignedBigInteger('project_id');$t->integer('status_id');$t->softDeletes();});
        Schema::create('employee_profiles',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id');$t->unsignedBigInteger('user_id')->nullable();$t->string('name');});
        DB::table('users')->insert([
            ['id'=>1,'name'=>'Local user','project_id'=>1,'status_id'=>1],
            ['id'=>2,'name'=>'Foreign user','project_id'=>2,'status_id'=>1],
            ['id'=>3,'name'=>'Inactive user','project_id'=>1,'status_id'=>0],
            ['id'=>4,'name'=>'Second user','project_id'=>1,'status_id'=>1],
        ]);
    }

    private function resolve(EmployeeProfile $person,array $data): array
    {
        return DB::transaction(fn() => (new \ReflectionMethod(StaffDirectoryController::class,'resolveLogin'))
            ->invoke(new StaffDirectoryController(),$person,1,$data));
    }

    public function test_new_employee_uses_server_user_name(): void
    {
        $result=$this->resolve(new EmployeeProfile(),['user_id'=>1,'name'=>'Forged']);
        $this->assertSame(1,$result['user_id']);
        $this->assertSame('Local user',$result['name']);
    }

    public function test_new_employee_requires_login(): void
    {
        $this->expectException(ValidationException::class);
        $this->resolve(new EmployeeProfile(),['name'=>'Standalone']);
    }

    public function test_foreign_inactive_and_duplicate_users_are_rejected(): void
    {
        DB::table('employee_profiles')->insert(['project_id'=>1,'user_id'=>1,'name'=>'Existing']);
        foreach ([1,2,3,999] as $id) {
            try {$this->resolve(new EmployeeProfile(),['user_id'=>$id,'name'=>'Test']);$this->fail('Expected rejection');}
            catch(ValidationException $e){$this->assertArrayHasKey('user_id',$e->errors());}
        }
    }

    public function test_existing_unlinked_employee_can_be_linked_or_edited(): void
    {
        $id=DB::table('employee_profiles')->insertGetId(['project_id'=>1,'name'=>'Legacy']);
        $person=EmployeeProfile::findOrFail($id);
        $this->assertSame('Legacy',$this->resolve($person,['name'=>'Legacy'])['name']);
        $this->assertSame(4,$this->resolve($person,['user_id'=>4,'name'=>'Legacy'])['user_id']);
        $this->assertNull($person->fresh()->user_id);
    }

    public function test_existing_link_is_not_reassigned(): void
    {
        $person=new EmployeeProfile(['user_id'=>1,'name'=>'Existing']);
        $this->assertSame(1,$this->resolve($person,['name'=>'Forged'])['user_id']);
        $this->assertSame('Existing',$this->resolve($person,['name'=>'Forged'])['name']);
        $this->expectException(ValidationException::class);
        $this->resolve($person,['user_id'=>4,'name'=>'Existing']);
    }
}
