<?php

namespace App\Services\Communication;

use App\Models\Lead;
use App\Models\PendingUpdate;
use App\Models\Permission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

final class LeadApprovalNotifications
{
    public static function projectAccess(User $user, int $project): bool
    {
        return $project > 0 && (int)$user->status_id===1 && $user->deleted_at===null
            && ((int)$user->project_id===$project || $user->hasRole('superadmin'))
            && DB::table('projects')->where('id',$project)->where('is_active',1)->whereNull('deleted_at')->exists();
    }

    public static function mayApprove(User $user, int $project): bool
    {
        if (!self::projectAccess($user,$project)) return false;
        if ($user->hasRole('superadmin')) return true;
        return Permission::where('name','assign lead')->exists()
            ? $user->can('assign lead')
            : $user->can('update lead') && $user->hasAnyRole(['admin','superadmin','super-admin']);
    }

    public static function pipelineRecipient(User $user, PendingUpdate $pending, Lead $lead, int $project, string $event): bool
    {
        if ($pending->table_name!==\App\Support\Crm\SalesPipeline::REQUEST
            || (int)$pending->record_id!==(int)$lead->id || (int)($pending->new_values['project_id']??0)!==$project
            || (int)$lead->project_id!==$project || (int)$lead->is_active!==1
            || !self::projectAccess($user,$project) || !$user->can('read lead')) return false;
        if (!$user->hasRole('superadmin') && !$lead->users()->where('users.id',$user->id)->exists()) return false;
        if ($event==='request') return (int)$pending->submitted_by!==(int)$user->id
            && app(\App\Support\Crm\SalesPipeline::class)->mayApprove($user,$project);
        return in_array($event,['approved','rejected'],true) && $pending->status===$event
            && (int)$pending->submitted_by===(int)$user->id;
    }

    public function pipelineRecorded(PendingUpdate $pending,int $project,string $event): void
    {
        if (!in_array($event,['request','approved','rejected','changed'],true)) return;
        $id=(int)$pending->id;
        $deliver=function()use($id,$project,$event): void {
            try {
                $current=PendingUpdate::query()->whereKey($id)->where('table_name',\App\Support\Crm\SalesPipeline::REQUEST)->first();
                if (!$current || (int)($current->new_values['project_id']??0)!==$project
                    || $current->status!==($event==='request'?'pending':($event==='changed'?'approved':$event))) return;
                $lead=Lead::query()->whereKey($current->record_id)->where('project_id',$project)->where('is_active',1)->first();
                if (!$lead) return;
                $owners=$lead->users()->pluck('users.id')->map(fn($id)=>(int)$id)->all();
                $owners[]=(int)$current->submitted_by;
                app(NotificationRealtime::class)->leadChanged($project,array_values(array_unique($owners)));
                if ($event==='changed'||!Schema::hasTable('notifications')) return;
                $title=match($event){
                    'request'=>'Opportunity closure approval requested',
                    'approved'=>'Opportunity closure approved',
                    default=>'Opportunity closure rejected',
                };
                foreach(User::query()->where('status_id',1)->whereNull('deleted_at')->lazyById(100) as $user){
                    if (!self::pipelineRecipient($user,$current,$lead,$project,$event)) continue;
                    $uuid=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,
                        'pipeline-approval:'.$project.':'.$id.':'.$event.':'.$user->id);
                    $inserted=DB::table('notifications')->insertOrIgnore([
                        'id'=>$uuid,'type'=>'App\\Notifications\\PipelineApprovalRecorded',
                        'notifiable_type'=>$user->getMorphClass(),'notifiable_id'=>$user->id,
                        'data'=>json_encode(['project_id'=>$project,'pending_id'=>$id,'event'=>$event,
                            'title'=>$title,'message'=>$title.' (Lead #'.$lead->id.').',
                            'priority'=>$event==='rejected'?'high':'medium'],JSON_THROW_ON_ERROR),
                        'created_at'=>now(),'updated_at'=>now(),
                    ]);
                    if ($inserted) app(NotificationRealtime::class)->changed($user);
                }
            } catch (\Throwable) {
                Log::warning('Pipeline approval notification unavailable.');
            }
        };
        $connection=$pending->getConnection();
        if ($connection->transactionLevel()>0) $connection->afterCommit($deliver);
        else $deliver();
    }

    public static function creationRoles(User $user, Lead $lead, bool $monitoring): array
    {
        if ((int)$lead->is_active!==1 || !self::projectAccess($user,(int)$lead->project_id)) return [];
        $roles=[];
        if ($user->can('read lead') && $lead->users()->where('users.id',$user->id)->exists())
            $roles[]=(int)$lead->primary_owner_id===(int)$user->id?'primary':'assigned';
        if ($monitoring && (int)$lead->follow_id===(int)$user->id && $user->can('read lead')) $roles[]='monitor';
        return $roles;
    }

    // Invoked only in the successful new-lead callback, never on repeat intake.
    public function created(Lead $lead, User $actor, bool $monitoring): void
    {
        $project=(int)$lead->project_id;
        $ids=$lead->users()->pluck('users.id')->map(fn($id)=>(int)$id)->all();
        if($monitoring && (int)$lead->follow_id>0)$ids[]=(int)$lead->follow_id;
        $ids=array_values(array_unique($ids));
        $realtime=app(NotificationRealtime::class);
        if(Schema::hasTable('notifications')){
            foreach(User::query()->whereIn('id',$ids)->get() as $user){
                $roles=self::creationRoles($user,$lead,$monitoring);
                if(!$roles || (int)$user->id===(int)$actor->id)continue;
                $title=in_array('primary',$roles,true)?'Primary lead ownership assigned':(in_array('assigned',$roles,true)?'New lead assigned':'Lead monitoring assigned');
                $message=$title.' (Lead #'.$lead->id.').';
                if(count($roles)>1)$message.=' You are also responsible for monitoring.';
                $uuid=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,'lead-created-assignment:'.$project.':'.$lead->id.':'.$user->id);
                $inserted=DB::table('notifications')->insertOrIgnore([
                    'id'=>$uuid,'type'=>'App\\Notifications\\LeadCreationAssigned','notifiable_type'=>$user->getMorphClass(),'notifiable_id'=>$user->id,
                    'data'=>json_encode(['project_id'=>$project,'lead_id'=>(int)$lead->id,'roles'=>$roles,
                        'title'=>$title,'message'=>$message,'priority'=>'medium'],JSON_THROW_ON_ERROR),
                    'created_at'=>now(),'updated_at'=>now(),
                ]);
                if($inserted)$realtime->changed($user);
            }
        }
        $realtime->leadChanged($project,$ids);
    }

    public function recorded(PendingUpdate $pending, int $project, string $event): void
    {
        if (!in_array($event,['request','approved','rejected'],true)) return;
        $id=(int)$pending->id;
        $deliver=function() use ($id,$project,$event): void {
            try {
                $current=PendingUpdate::query()->whereKey($id)->where('table_name','leads')->first();
                if (!$current || $current->status!==($event==='request'?'pending':$event)) return;
                $lead=Lead::query()->whereKey($current->record_id)->where('project_id',$project)->where('is_active',1)->first();
                if (!$lead) return;
                $owners=$lead->users()->pluck('users.id')->map(fn($id)=>(int)$id)->all();
                $owners[]=(int)$current->submitted_by;
                app(NotificationRealtime::class)->leadChanged($project,array_values(array_unique($owners)));
                if (!Schema::hasTable('notifications')) return;
                $title=match($event) {
                    'request'=>'Lead assignment requested',
                    'approved'=>'Lead assignment approved',
                    default=>'Lead assignment rejected',
                };
                foreach (User::query()->where('status_id',1)->whereNull('deleted_at')->lazyById(100) as $user) {
                    if ($event==='request' ? !self::mayApprove($user,$project)
                        : ((int)$user->id!==(int)$current->submitted_by || !self::projectAccess($user,$project) || !$user->can('lead search'))) continue;
                    $uuid=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,
                        'lead-approval:'.$project.':'.$id.':'.$event.':'.$user->id);
                    $inserted=DB::table('notifications')->insertOrIgnore([
                        'id'=>$uuid,'type'=>'App\\Notifications\\LeadApprovalRecorded',
                        'notifiable_type'=>$user->getMorphClass(),'notifiable_id'=>$user->id,
                        'data'=>json_encode(['project_id'=>$project,'pending_id'=>$id,'event'=>'lead.'.$event,
                            'title'=>$title,'message'=>$title.' (#'.$current->record_id.').',
                            'priority'=>$event==='rejected'?'high':'medium'],JSON_THROW_ON_ERROR),
                        'created_at'=>now(),'updated_at'=>now(),
                    ]);
                    if ($inserted) app(NotificationRealtime::class)->changed($user);
                }
            } catch (\Throwable) {
                Log::warning('Lead approval notification unavailable.');
            }
        };
        $connection=$pending->getConnection();
        if ($connection->transactionLevel()>0) $connection->afterCommit($deliver);
        else $deliver();
    }
}
