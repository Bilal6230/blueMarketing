<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class BookingApiSecurityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        Schema::create('users',function(Blueprint $t){
            $t->id();$t->string('name');$t->string('email')->unique();$t->string('password');
            $t->timestamp('email_verified_at')->nullable();$t->rememberToken();$t->integer('status_id');
            $t->integer('project_id');$t->timestamps();$t->softDeletes();
        });
        Schema::create('personal_access_tokens',function(Blueprint $t){
            $t->id();$t->morphs('tokenable');$t->string('name');$t->string('token',64)->unique();
            $t->text('abilities')->nullable();$t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable();$t->timestamps();$t->softDeletes();
        });
        Schema::create('projects',function(Blueprint $t){$t->id();$t->string('project');$t->boolean('is_active');});
        DB::table('projects')->insert([['id'=>10,'project'=>'A','is_active'=>1],['id'=>20,'project'=>'B','is_active'=>1]]);
        Schema::create('permissions',function(Blueprint $t){$t->id();$t->string('name');$t->string('guard_name');$t->timestamps();});
        Schema::create('roles',function(Blueprint $t){$t->id();$t->string('name');$t->string('guard_name');$t->timestamps();});
        Schema::create('model_has_permissions',function(Blueprint $t){$t->unsignedBigInteger('permission_id');$t->string('model_type');$t->unsignedBigInteger('model_id');});
        Schema::create('model_has_roles',function(Blueprint $t){$t->unsignedBigInteger('role_id');$t->string('model_type');$t->unsignedBigInteger('model_id');});
        Schema::create('role_has_permissions',function(Blueprint $t){$t->unsignedBigInteger('role_id');$t->unsignedBigInteger('permission_id');});
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private function credentials(bool $permission=true,int $status=1): array
    {
        $id=DB::table('users')->insertGetId(['name'=>'Test','email'=>uniqid().'@example.test','password'=>'unused','status_id'=>$status,'project_id'=>10]);
        $user=User::findOrFail($id);
        if($permission)$user->givePermissionTo(Permission::findOrCreate('view booking report','web'));
        $tokenId=DB::table('personal_access_tokens')->insertGetId(['tokenable_type'=>$user->getMorphClass(),'tokenable_id'=>$id,'name'=>'test','token'=>hash('sha256','test-secret-'.$id)]);
        return ['app_user'=>$id,'token'=>$tokenId.'|test-secret-'.$id];
    }

    private function requestBooking(string $endpoint,array $data=[])
    {
        return $this->postJson('/api/project/booking/'.$endpoint,$data+['project_id'=>10,'booking_id'=>1,'searchvalue'=>'A']);
    }

    public function test_all_legacy_booking_reads_require_authentication(): void
    {
        foreach(['list','detail','summary'] as $endpoint)$this->requestBooking($endpoint)->assertUnauthorized();
    }

    public function test_all_legacy_booking_reads_reject_foreign_project(): void
    {
        $credentials=$this->credentials();
        foreach(['list','detail','summary'] as $endpoint)$this->requestBooking($endpoint,$credentials+['project_id'=>20])->assertForbidden();
    }

    public function test_all_legacy_booking_reads_require_report_permission(): void
    {
        $credentials=$this->credentials(false);
        foreach(['list','detail','summary'] as $endpoint)$this->requestBooking($endpoint,$credentials)->assertForbidden();
    }

    public function test_expired_revoked_and_inactive_credentials_are_rejected(): void
    {
        $credentials=$this->credentials();
        DB::table('personal_access_tokens')->update(['expires_at'=>now()->subDay()]);
        $this->requestBooking('list',$credentials)->assertUnauthorized();
        DB::table('personal_access_tokens')->update(['expires_at'=>null,'deleted_at'=>now()]);
        $this->requestBooking('list',$credentials)->assertUnauthorized();
        $this->requestBooking('list',$this->credentials(true,0))->assertUnauthorized();
    }

    public function test_token_cannot_be_reassigned_to_another_user_or_token_id(): void
    {
        $first=$this->credentials();
        $second=$this->credentials();
        $this->requestBooking('list',['app_user'=>$second['app_user'],'token'=>$first['token']])->assertUnauthorized();
        $this->requestBooking('list',['app_user'=>$first['app_user'],'token'=>'999|test-secret-'.$first['app_user']])->assertUnauthorized();
    }
}
