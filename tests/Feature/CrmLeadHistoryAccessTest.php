<?php

namespace Tests\Feature;

use App\Http\Controllers\LeadController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class CrmLeadHistoryAccessTest extends TestCase
{
    public function test_direct_history_scope_and_assignment_queue(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->boolean('is_active');
            $table->timestamp('follow_up')->nullable();
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->softDeletes();
        });
        Schema::create('lead_user', function (Blueprint $table) {
            $table->unsignedBigInteger('lead_id');
            $table->unsignedBigInteger('user_id');
            $table->softDeletes();
        });
        DB::table('users')->insert(['id' => 20]);
        DB::table('leads')->insert([
            ['id'=>1,'project_id'=>1,'is_active'=>1,'follow_up'=>null],
            ['id'=>2,'project_id'=>1,'is_active'=>1,'follow_up'=>null],
            ['id'=>3,'project_id'=>2,'is_active'=>1,'follow_up'=>null],
            ['id'=>4,'project_id'=>1,'is_active'=>0,'follow_up'=>null],
        ]);
        DB::table('lead_user')->insert(['lead_id'=>2,'user_id'=>20]);
        $controller = new class extends LeadController {
            public function scoped(User $actor, array $input, bool $allStatuses = true) {
                return $this->leadDetailsQuery($actor, 1, $input, $allStatuses);
            }
        };
        $admin = Mockery::mock(User::class)->makePartial();
        $admin->forceFill(['id'=>10]);
        $admin->shouldReceive('hasRole')->with('superadmin')->andReturn(true);
        $employee = Mockery::mock(User::class)->makePartial();
        $employee->forceFill(['id'=>20]);
        $employee->shouldReceive('hasRole')->with('superadmin')->andReturn(false);
        $this->assertSame(1, $controller->scoped($admin,['id'=>1])->firstOrFail()->id);
        $this->assertNull($controller->scoped($admin,['id'=>3])->first());
        $this->assertNull($controller->scoped($admin,['id'=>4])->first());
        $this->assertSame([1], $controller->scoped($admin,[])->pluck('id')->all());
        $this->assertNull($controller->scoped($admin,[],false)->first());
        DB::table('leads')->where('id',1)->update(['follow_up'=>'2000-01-01 00:00:00']);
        DB::table('leads')->where('id',2)->update(['follow_up'=>'2000-01-01 00:00:00']);
        DB::table('leads')->where('id',3)->update(['follow_up'=>'2000-01-01 00:00:00']);
        DB::table('leads')->where('id',4)->update(['follow_up'=>'2000-01-01 00:00:00']);
        $this->assertSame([1], $controller->scoped($admin,[],false)->pluck('id')->all());
        $this->assertSame([2], $controller->scoped($admin,['user'=>20],false)->pluck('id')->all());
        $this->assertSame([2], $controller->scoped($employee,[],false)->pluck('id')->all());
        DB::table('leads')->where('id',1)->update(['follow_up'=>'2999-01-01 00:00:00']);
        $this->assertNull($controller->scoped($admin,[],false)->first());
        $this->assertNull($controller->scoped($employee,['id'=>1])->first());
        $this->assertSame(2, $controller->scoped($employee,['id'=>2])->firstOrFail()->id);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $controller->scoped($employee,['id'=>2,'user'=>10]);
    }
}
