<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use App\Services\Communication\NotificationInbox;
use App\Support\Crm\ManagerObservation;
use App\Support\Crm\OverdueFollowUpNotifications;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class CrmOverdueFollowUpNotificationsTest extends TestCase
{
    public function test_overdue_alert_once_for_authorized_owner_collaborator_and_monitor_not_foreign_or_closed():void
    {
        config(['broadcasting.default'=>'null','cache.default'=>'array']);
        $this->travelTo(\Carbon\Carbon::parse('2026-12-22 08:08:00','Asia/Karachi'));
        Schema::create('projects',function(Blueprint $t){$t->id();$t->boolean('is_active');$t->softDeletes();});
        Schema::create('users',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('status_id');$t->string('department')->nullable();$t->softDeletes();});
        Schema::create('roles',function(Blueprint $t){$t->id();$t->string('name');$t->string('guard_name');});
        Schema::create('model_has_roles',function(Blueprint $t){$t->integer('role_id');$t->string('model_type');$t->integer('model_id');});
        Schema::create('leads',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->boolean('is_active');$t->integer('follow_status');$t->dateTime('follow_up')->nullable();
            $t->integer('primary_owner_id');$t->integer('follow_id')->nullable();$t->string('crm_stage')->nullable();
            $t->string('crm_priority')->nullable();$t->string('crm_business_type')->nullable();
        });
        Schema::create('lead_user',function(Blueprint $t){$t->integer('lead_id');$t->integer('user_id');$t->string('crm_access_level')->nullable();$t->softDeletes();});
        Schema::create('pending_updates',function(Blueprint $t){$t->id();$t->string('table_name');$t->integer('record_id');$t->string('status');$t->text('new_values');$t->timestamps();});
        Schema::create('notifications',function(Blueprint $t){$t->uuid('id')->primary();$t->string('type');$t->morphs('notifiable');$t->text('data');$t->timestamp('read_at')->nullable();$t->timestamps();});
        DB::table('projects')->insert([['id'=>1,'is_active'=>1],['id'=>2,'is_active'=>1]]);
        foreach([1,2,3,4,5] as $id)DB::table('users')->insert(['id'=>$id,'project_id'=>$id===4?2:1,'status_id'=>1]);
        $gate=new \Illuminate\Auth\Access\Gate($this->app,fn()=>User::find(1));
        $gate->before(fn($user,$ability)=>$ability==='read lead');
        $this->app->instance(\Illuminate\Contracts\Auth\Access\Gate::class,$gate);
        Gate::clearResolvedInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
        foreach([[1,3,'2026-12-16 08:05:00'],[2,5,'2026-12-22 07:00:00'],[3,3,'2026-12-22 09:00:00']] as [$id,$status,$due]){
            DB::table('leads')->insert(['id'=>$id,'project_id'=>1,'primary_owner_id'=>1,'follow_id'=>3,'is_active'=>1,'follow_status'=>$status,'follow_up'=>$due,'crm_priority'=>'normal']);
            foreach([[1,'full'],[2,'follow_up'],[4,'full']] as [$user,$level]){
                DB::table('lead_user')->insert(['lead_id'=>$id,'user_id'=>$user,'crm_access_level'=>$level]);
            }
        }
        DB::table('pending_updates')->insert(['table_name'=>ManagerObservation::TYPE,'record_id'=>1,'status'=>'approved','new_values'=>json_encode(['employee_id'=>3,'project_id'=>1,'employees'=>[1]])]);
        $service=app(OverdueFollowUpNotifications::class);
        self::assertSame(3,$service->scan());
        self::assertSame(0,$service->scan());
        self::assertSame([1,2,3],DB::table('notifications')->distinct()->orderBy('notifiable_id')->pluck('notifiable_id')->all());
        $inbox=app(NotificationInbox::class);
        self::assertSame(1,$inbox->unreadCount(User::find(3),1));
        $backlog=$inbox->listing(User::find(3),1,1,10,'unread')['data'];
        self::assertCount(1,$backlog);
        self::assertFalse($backlog[0]['alert_eligible']);
        self::assertSame('2026-12-16T03:05:00.000000Z',$backlog[0]['activity_at']);
        self::assertSame([],$inbox->listing(User::find(3),1,1,10,'unread')['recent_alerts']);
        self::assertNull($inbox->latestPushCandidate(User::find(3),1));
        // Earlier releases did not tag stale backfill. The actual due time
        // still makes those already-created rows silent.
        foreach (DB::table('notifications')->get() as $row) {
            $data=json_decode($row->data,true);unset($data['silent_backfill']);
            DB::table('notifications')->where('id',$row->id)->update(['data'=>json_encode($data)]);
        }
        self::assertNull($inbox->latestPushCandidate(User::find(3),1));
        self::assertSame([],$inbox->listing(User::find(3),1,1,10,'unread')['recent_alerts']);
        self::assertFalse(OverdueFollowUpNotifications::mayRead(User::find(4),Lead::find(1),'2026-12-16 08:05:00'));
        self::assertFalse(OverdueFollowUpNotifications::mayRead(User::find(5),Lead::find(1),'2026-12-16 08:05:00'));
        DB::table('leads')->where('id',1)->update(['follow_up'=>'2026-12-22 09:00:00']);
        self::assertSame(0,app(NotificationInbox::class)->unreadCount(User::find(3),1));
        self::assertSame(0,$service->scan());
        DB::table('leads')->where('id',1)->update(['follow_up'=>'2026-12-22 08:07:00']);
        self::assertSame(3,$service->scan());
        self::assertSame(0,$service->scan());
        self::assertCount(1,$inbox->listing(User::find(3),1,1,10,'unread')['recent_alerts']);
        self::assertNotNull($inbox->latestPushCandidate(User::find(3),1));
        $this->travel(6)->minutes();
        self::assertNull($inbox->latestPushCandidate(User::find(3),1));
        self::assertSame(1,$inbox->unreadCount(User::find(3),1));

        // Model the staging backlog scale without visiting all 13,180 leads.
        $history=[];
        for($i=100;$i<13280;$i++){
            $history[]=['id'=>$i,'project_id'=>1,'primary_owner_id'=>1,'follow_id'=>1,
                'is_active'=>1,'follow_status'=>3,'follow_up'=>'2026-12-01 08:00:00','crm_priority'=>'normal'];
            if(count($history)===100){DB::table('leads')->insert($history);$history=[];}
        }
        if($history) DB::table('leads')->insert($history);
        DB::table('leads')->insert(['id'=>20000,'project_id'=>1,'primary_owner_id'=>1,'follow_id'=>1,
            'is_active'=>1,'follow_status'=>3,'follow_up'=>now()->subMinute()->toDateTimeString(),'crm_priority'=>'urgent']);
        $newIds=function():array {
            return DB::table('notifications')->pluck('data')->map(fn($raw)=>json_decode($raw,true)['lead_id'])
                ->filter(fn($id)=>$id>=100)->unique()->sort()->values()->all();
        };
        $service->scan();
        $first=$newIds();
        self::assertContains(20000,$first,'Fresh high-ID lead must not wait behind backlog.');
        self::assertGreaterThan(1,count($first));
        self::assertLessThanOrEqual(26,count($first));
        $service->scan();
        $second=$newIds();
        self::assertGreaterThan(count($first),count($second),'Historical cursor must make forward progress.');
        self::assertLessThanOrEqual(51,count($second));
        self::assertContains(20000,$second);
        self::assertSame(DB::table('notifications')->count(),DB::table('notifications')->distinct()->count('id'));
    }
}
