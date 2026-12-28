<?php

namespace Tests\Feature\Attendance;

use App\Http\Controllers\AttendanceController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class AttendanceMappingConflictTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('attendance_devices',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->string('name');$t->timestamps();
        });
        Schema::create('employee_profiles',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->integer('user_id')->nullable();
            $t->string('name')->nullable();$t->string('employee_code');$t->boolean('is_active');$t->timestamps();
        });
        Schema::create('attendance_device_user_mappings',function(Blueprint $t){
            $t->id();$t->integer('attendance_device_id');$t->integer('employee_profile_id')->nullable();
            $t->integer('user_id')->nullable();$t->string('device_user_id');$t->timestamps();
            $t->unique(['attendance_device_id','device_user_id']);
            $t->unique(['attendance_device_id','employee_profile_id']);
        });
        Schema::create('users',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->string('name');$t->softDeletes();
        });
        DB::table('attendance_devices')->insert([['id'=>1,'project_id'=>9,'name'=>'Test reader'],['id'=>2,'project_id'=>10,'name'=>'Other reader']]);
        DB::table('employee_profiles')->insert([
            ['id'=>1,'project_id'=>9,'user_id'=>20,'name'=>'Agent One','employee_code'=>'EMP-001','is_active'=>1],
            ['id'=>2,'project_id'=>9,'user_id'=>21,'name'=>'Agent Two','employee_code'=>'EMP-002','is_active'=>1],
            ['id'=>3,'project_id'=>10,'user_id'=>22,'name'=>'Private employee','employee_code'=>'EMP-003','is_active'=>1],
        ]);
        DB::table('users')->insert([
            ['id'=>20,'project_id'=>9,'name'=>'Legacy Agent One'],
            ['id'=>21,'project_id'=>9,'name'=>'Agent Two Login'],
            ['id'=>22,'project_id'=>10,'name'=>'Private login'],
        ]);
        DB::table('attendance_device_user_mappings')->insert([
            'id'=>1,'attendance_device_id'=>1,'employee_profile_id'=>1,'user_id'=>null,'device_user_id'=>'1001',
        ]);
    }

    private function request(array $data): Request
    {
        $request=Request::create('/admin/attendance/mapping','POST',$data,['selected_action'=>'9'],[],['HTTP_ACCEPT'=>'application/json']);
        $actor=\Mockery::mock(User::class)->makePartial();
        $actor->forceFill(['id'=>99,'project_id'=>9]);
        $actor->shouldReceive('hasRole')->with('superadmin')->andReturn(false);
        $actor->shouldReceive('hasAnyRole')->with(['admin','superadmin'])->andReturn(true);
        $actor->shouldReceive('can')->with('update setting')->andReturn(true);
        $request->setUserResolver(fn ()=>$actor);
        auth()->setUser($actor);$this->app->instance('request',$request);
        return $request;
    }

    public function test_existing_machine_id_blocks_other_employee_even_with_old_replace_flag(): void
    {
        $controller=app(AttendanceController::class);
        foreach ([false,true] as $replace) {
            try {
                $controller->saveMapping($this->request([
                    'device_id'=>1,'employee_profile_id'=>2,'device_user_id'=>'1001','replace_existing'=>$replace,
                ]));
                self::fail('Duplicate mapping accepted');
            } catch (ValidationException $e) {
                self::assertStringContainsString('Agent One (EMP-001)',$e->errors()['device_user_id'][0]);
                self::assertStringContainsString('Remove the existing mapping explicitly',$e->errors()['device_user_id'][0]);
            }
        }
        $this->assertDatabaseHas('attendance_device_user_mappings',['id'=>1,'employee_profile_id'=>1,'device_user_id'=>'1001']);
        $this->assertDatabaseCount('attendance_device_user_mappings',1);
    }

    public function test_same_identity_replay_retains_mapping_and_new_unique_id_works_after_explicit_unlink(): void
    {
        $controller=app(AttendanceController::class);
        $response=$controller->saveMapping($this->request(['device_id'=>1,'employee_profile_id'=>1,'device_user_id'=>'1001']));
        self::assertTrue($response->getData(true)['success']);
        $this->assertDatabaseCount('attendance_device_user_mappings',1);
        // Explicit delete endpoint remains available. It leaves historical attendance unchanged.
        $controller->deleteMapping($this->request([]),\App\Models\AttendanceDeviceUserMapping::findOrFail(1));
        $response=$controller->saveMapping($this->request(['device_id'=>1,'employee_profile_id'=>2,'device_user_id'=>'1001']));
        self::assertTrue($response->getData(true)['success']);
        $this->assertDatabaseHas('attendance_device_user_mappings',['attendance_device_id'=>1,'employee_profile_id'=>2,'device_user_id'=>'1001']);
        $this->assertDatabaseCount('attendance_device_user_mappings',1);
    }

    public function test_legacy_identity_only_converts_to_own_staff_profile(): void
    {
        DB::table('attendance_device_user_mappings')->where('id',1)->update(['employee_profile_id'=>null,'user_id'=>20]);
        $controller=app(AttendanceController::class);
        try {
            $controller->saveMapping($this->request(['device_id'=>1,'employee_profile_id'=>2,'device_user_id'=>'1001','replace_existing'=>1]));
            self::fail('Legacy mapping incorrectly transferred to another employee');
        } catch (ValidationException $e) {
            self::assertStringContainsString('Legacy Agent One',$e->errors()['device_user_id'][0]);
        }
        $controller->saveMapping($this->request(['device_id'=>1,'employee_profile_id'=>1,'device_user_id'=>'1001']));
        $this->assertDatabaseHas('attendance_device_user_mappings',['id'=>1,'employee_profile_id'=>1,'user_id'=>null]);
    }

    public function test_other_project_owner_not_disclosed_on_inconsistent_legacy_mapping(): void
    {
        DB::table('attendance_device_user_mappings')->where('id',1)->update(['employee_profile_id'=>3]);
        try {
            app(AttendanceController::class)->saveMapping($this->request(['device_id'=>1,'employee_profile_id'=>2,'device_user_id'=>'1001']));
            self::fail('Duplicate mapping accepted');
        } catch (ValidationException $e) {
            self::assertStringContainsString('an existing employee',$e->errors()['device_user_id'][0]);
            self::assertStringNotContainsString('Private employee',$e->errors()['device_user_id'][0]);
        }
        $this->assertDatabaseHas('attendance_device_user_mappings',['id'=>1,'employee_profile_id'=>3]);
    }
}
